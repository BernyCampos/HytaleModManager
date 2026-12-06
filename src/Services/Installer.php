<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use App\Models\User;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Models\Operation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

class Installer
{
    public function __construct(
        private ServerFiles $files, private FileTransaction $transaction, private ServerContext $context,
        private CurseForge $api, private Planner $planner, private Downloader $downloader, private ArchiveValidator $validator,
    ) {}

    public function run(Operation $operation): void
    {
        $server = Server::findOrFail($operation->server_id);
        try {
            $user = User::find($operation->user_id);
            if (!$user) {
                throw new Failure('permission_denied');
            }
            $this->context->authorize($user, $server, 'manage');
            if ($this->context->resolve($server) !== $operation->plan['context']) {
                throw new Failure('plan_changed');
            }
            $this->stopIfApproved($operation, $server, $user);
            $state = $this->transaction->offline($server);
            $nodes = $operation->plan['nodes'];
            $this->validateSnapshot($server, $nodes);
            $this->validateDependencies($server, $operation);
            $this->files->directory($server, $operation->plan['context']['mods']);
            $base = '.hytale-mod-manager/operations/'.$operation->id;
            $this->files->directory($server, $base);
            $this->files->directory($server, '.hytale-mod-manager/disabled');
            $changes = [];
            $required = array_sum(array_map(fn ($node) => $node['file']['fileLength'] ?? 0, $nodes));
            $used = $state['utilization']['disk_bytes'] ?? null;
            if (!is_numeric($used) || ($server->disk > 0 && $used + $required + 1048576 > $server->disk * 1048576)) {
                throw new Failure('disk_quota');
            }
            foreach ($nodes as $node) {
                $this->context->authorize($user, $server, 'manage');
                $changes[] = isset($node['file'])
                    ? $this->installNode($operation, $server, $node, $base)
                    : $this->manageNode($operation, $server, $node['installation'], $base);
            }
            DB::transaction(function () use ($operation, $server, $changes) {
                foreach ($changes as $change) {
                    if ($change['delete'] ?? false) {
                        Installation::where('server_id', $server->id)->where('mod_id', $change['mod_id'])->delete();
                    } else {
                        Installation::updateOrCreate(['server_id' => $server->id, 'mod_id' => $change['mod_id']], $change);
                    }
                }
                $operation->update(['status' => 'installed', 'active_server' => null, 'finished_at' => now(), 'error_code' => null]);
            });
        } catch (Throwable $error) {
            $code = $error instanceof Failure ? $error->reason : 'operation_failed';
            \Illuminate\Support\Facades\Log::warning('Hytale Mod Manager operation failed', [
                'operation_id' => $operation->id, 'server_id' => $server->id, 'reason' => $code,
                'diagnostics' => $error instanceof Failure ? array_intersect_key($error->context, array_flip(['stage', 'exception_class', 'curl_code', 'http_status'])) : ['exception_class' => get_class($error)],
            ]);
            try {
                if ($operation->fresh()->journal) {
                    $this->transaction->rollback($operation->fresh(), $server);
                }
                $operation->update(['status' => 'failed', 'error_code' => $code, 'active_server' => null, 'finished_at' => now()]);
            } catch (Throwable) {
                $operation->update(['status' => 'recovery_required', 'error_code' => 'recovery_required']);
            }
        }
    }

    private function installNode(Operation $operation, Server $server, array $node, string $base): array
    {
        $project = $this->api->project($node['project']['id'], true);
        $this->planner->assertStandard($project);
        $file = $this->api->file($project['id'], $node['file']['id'], true);
        $this->planner->assertFile($file, $project['id'], $operation->plan['context']['version']);
        if (($file['dependencies'] ?? []) !== ($node['file']['dependencies'] ?? []) || $file['fileLength'] !== $node['file']['fileLength']) {
            throw new Failure('plan_changed');
        }
        $path = null;
        try {
            if (isset($node['adopt_name'])) {
                $destination = $operation->plan['context']['mods'].'/'.$node['adopt_name'];
                $bytes = $this->files->read($server, $destination, $file['fileLength']);
                try {
                    $path = (new Filesystem())->tempnam(sys_get_temp_dir(), 'hmm-adopt-');
                } catch (IOExceptionInterface) {
                    throw new Failure('temporary_storage');
                }
                if (File::put($path, $bytes) !== strlen($bytes)) {
                    throw new Failure('temporary_storage');
                }
            } else {
                $operation->update(['status' => 'downloading']);
                $path = $this->downloader->download($this->api->downloadUrl($project['id'], $file['id']), $file['fileLength']);
            }
            $operation->update(['status' => 'validating']);
            $hash = $this->validator->validate($path, $file);
            $enabled = $node['previous']['enabled'] ?? true;
            if (!isset($node['adopt_name'])) {
                $filename = \HytaleTools\HytaleModManager\Domain\Paths::archive($file['fileName']);
                $destination = ($enabled ? $operation->plan['context']['mods'] : '.hytale-mod-manager/disabled').'/'.$filename;
                $stage = $base.'/stage-'.$project['id'].'-'.$file['id'];
                $this->transaction->offline($server);
                $this->files->write($server, $stage, file_get_contents($path));
                $this->transaction->verified($server, $stage, $hash, $file['fileLength']);
                $operation->update(['status' => 'installing']);
                if ($previous = $node['previous']) {
                    $old = Installation::where('server_id', $server->id)->findOrFail($previous['id']);
                    if ($this->files->exists($server, $old->path)) {
                        $this->transaction->move($operation, $server, $old->path, $base.'/backup-'.$old->mod_id.'-'.basename($old->path), $old->sha256, $old->size);
                    }
                }
                $this->transaction->move($operation, $server, $stage, $destination, $hash, $file['fileLength']);
            } else {
                $this->transaction->offline($server);
                $this->transaction->verified($server, $destination, $hash, $file['fileLength']);
            }
            return [
                'mod_id' => $project['id'], 'file_id' => $file['id'], 'path' => $destination, 'sha256' => $hash,
                'size' => $file['fileLength'], 'enabled' => $enabled, 'available' => null, 'checked_at' => null,
                'metadata' => ['name' => $project['name'], 'version' => $file['displayName'], 'file_date' => $file['fileDate'],
                    'icon' => $project['logo']['thumbnailUrl'] ?? null, 'url' => $project['links']['websiteUrl'] ?? null,
                    'type' => strtolower(pathinfo($file['fileName'], PATHINFO_EXTENSION)), 'dependencies' => $file['dependencies'] ?? [],
                    'game_version' => $operation->plan['context']['version'],
                    'compatibility_match' => \HytaleTools\HytaleModManager\Domain\Compatibility::matchVersion($operation->plan['context']['version'], $file['gameVersions'] ?? []),
                    'declared_game_versions' => $file['gameVersions'] ?? []],
            ];
        } finally {
            if (is_string($path) && is_file($path)) {
                File::delete($path);
            }
        }
    }

    private function manageNode(Operation $operation, Server $server, array $row, string $base): array
    {
        $action = $operation->action;
        if ($action === 'forget') {
            $this->transaction->offline($server);
            if ($this->files->exists($server, $row['path'])) {
                throw new Failure('plan_changed');
            }
            return ['delete' => true, 'mod_id' => $row['mod_id']];
        }
        if ($action === 'remove' && !$this->files->exists($server, $row['path'])) {
            $this->transaction->offline($server);
            return ['delete' => true, 'mod_id' => $row['mod_id']];
        }
        if (($action === 'enable' && $row['enabled']) || ($action === 'disable' && !$row['enabled'])) {
            throw new Failure('plan_changed');
        }
        $destination = match ($action) {
            'remove' => $base.'/removed-'.$row['mod_id'].'-'.basename($row['path']),
            'disable' => '.hytale-mod-manager/disabled/'.basename($row['path']),
            'enable' => $operation->plan['context']['mods'].'/'.basename($row['path']),
            default => throw new Failure('invalid_request'),
        };
        $operation->update(['status' => 'installing']);
        $this->transaction->move($operation, $server, $row['path'], $destination, $row['sha256'], $row['size']);
        if ($action === 'remove') {
            return ['delete' => true, 'mod_id' => $row['mod_id']];
        }
        return ['mod_id' => $row['mod_id'], 'path' => $destination, 'enabled' => $action === 'enable'];
    }

    private function validateSnapshot(Server $server, array $nodes): void
    {
        foreach ($nodes as $node) {
            $expected = $node['previous'] ?? $node['installation'] ?? null;
            $current = Installation::where('server_id', $server->id)->where('mod_id', $node['project']['id'] ?? $node['installation']['mod_id'])->first();
            if (($expected === null) !== ($current === null)) {
                throw new Failure('plan_changed');
            }
            if ($expected && ($expected['file_id'] != $current->file_id || $expected['sha256'] !== $current->sha256
                || $expected['path'] !== $current->path || $expected['enabled'] !== $current->enabled)) {
                throw new Failure('plan_changed');
            }
        }
    }

    private function validateDependencies(Server $server, Operation $operation): void
    {
        $active = Installation::where('server_id', $server->id)->where('enabled', true)->get()->keyBy('mod_id');
        $final = [];
        foreach ($active as $row) {
            $final[$row->mod_id] = ['project' => ['id' => $row->mod_id], 'file' => ['dependencies' => $row->metadata['dependencies'] ?? []], 'row' => $row];
        }
        foreach ($operation->plan['nodes'] as $node) {
            $id = $node['project']['id'] ?? $node['installation']['mod_id'];
            if (in_array($operation->action, ['remove', 'forget', 'disable'], true)) {
                unset($final[$id]);
            } elseif (isset($node['file'])) {
                if ($node['previous']['enabled'] ?? true) {
                    $final[$id] = $node;
                }
            } else {
                $file = $this->api->file($id, $node['installation']['file_id'], true);
                $this->planner->assertFile($file, $id, $operation->plan['context']['version']);
                $final[$id] = ['project' => ['id' => $id], 'file' => $file];
            }
        }
        $this->planner->conflicts(array_values($final), []);
        foreach ($final as $node) {
            foreach ($node['file']['dependencies'] ?? [] as $dependency) {
                if (($dependency['relationType'] ?? 0) === 3) {
                    $required = $final[$dependency['modId']] ?? null;
                    if (!$required) {
                        throw new Failure('dependency_unresolved');
                    }
                    if (isset($required['row'])) {
                        $row = $required['row'];
                        $this->transaction->verified($server, $row->path, $row->sha256, $row->size);
                        $this->planner->assertFile($this->api->file($row->mod_id, $row->file_id, true), $row->mod_id, $operation->plan['context']['version']);
                    }
                }
            }
        }
    }

    private function stopIfApproved(Operation $operation, Server $server, User $user): void
    {
        $state = $this->files->details($server)['state'] ?? '';
        if ($state === 'offline') {
            return;
        }
        if (!$operation->stop_approved || !$user->can('control.stop', $server) || !in_array($state, ['running', 'starting', 'stopping'], true)) {
            throw new Failure('server_must_be_offline');
        }
        $operation->update(['status' => 'stopping']);
        $this->files->stop($server);
        for ($i = 0; $i < 15; $i++) {
            sleep(2);
            if (($this->files->details($server)['state'] ?? '') === 'offline') {
                return;
            }
        }
        throw new Failure('stop_timeout');
    }
}
