<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use App\Models\User;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Jobs\RunOperation;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Models\Operation;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

class Operations
{
    public function __construct(private ServerContext $context, private Planner $planner) {}

    public static function supportsQueue(): bool
    {
        $connection = config('queue.default');

        return in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis', 'beanstalkd', 'sqs'], true);
    }

    public function prepare(User $user, Server $server, string $action, array $targets): array
    {
        $this->context->authorize($user, $server, 'manage');
        if (count($targets) < 1 || count($targets) > 20 || !in_array($action, ['install', 'update', 'reinstall', 'remove', 'forget', 'disable', 'enable', 'adopt'], true)) {
            throw new Failure('invalid_request');
        }
        $plan = ['context' => $this->context->resolve($server), 'nodes' => []];
        foreach ($targets as $target) {
            if (in_array($action, ['install', 'adopt'], true)) {
                $part = $this->planner->install($server, (int) ($target['mod_id'] ?? 0), isset($target['file_id']) ? (int) $target['file_id'] : null);
                if ($action === 'adopt') {
                    if (count($targets) !== 1 || count($part['nodes']) !== 1 || $part['nodes'][0]['previous']) {
                        throw new Failure('adoption_dependencies');
                    }
                    $part['nodes'][0]['adopt_name'] = \HytaleTools\HytaleModManager\Domain\Paths::archive($target['name'] ?? '');
                }
                $plan['nodes'] = array_merge($plan['nodes'], $part['nodes']);
            } else {
                $row = Installation::where('server_id', $server->id)->find($target['id'] ?? 0);
                if (!$row) {
                    throw new Failure('permission_denied');
                }
                if (in_array($action, ['update', 'reinstall'], true)) {
                    $file = $action === 'reinstall' ? $row->file_id : (isset($target['file_id']) ? (int) $target['file_id'] : null);
                    $part = $this->planner->install($server, $row->mod_id, $file);
                    $plan['nodes'] = array_merge($plan['nodes'], $part['nodes']);
                } else {
                    $plan['nodes'][] = ['installation' => $row->only(['id', 'mod_id', 'file_id', 'sha256', 'path', 'size', 'enabled', 'metadata'])];
                }
            }
        }
        $unique = [];
        foreach ($plan['nodes'] as $node) {
            $id = $node['project']['id'] ?? $node['installation']['mod_id'];
            if (isset($unique[$id]) && ($unique[$id]['file']['id'] ?? null) !== ($node['file']['id'] ?? null)) {
                throw new Failure('dependency_conflict');
            }
            $unique[$id] = $node;
        }
        $plan['nodes'] = array_values($unique);
        if (count($plan['nodes']) > 20) {
            throw new Failure('dependency_limit');
        }
        $token = (string) Str::uuid();
        Cache::put('hmm:plan:'.$token, compact('plan', 'action') + ['user' => $user->id, 'server' => $server->id], 600);
        return ['token' => $token, 'action' => $action, 'items' => array_map(fn ($node) => [
            'name' => $node['project']['name'] ?? $node['installation']['metadata']['name'],
            'version' => $node['file']['displayName'] ?? $node['installation']['metadata']['version'],
            'id' => $node['project']['id'] ?? $node['installation']['mod_id'],
            'compatibility_match' => isset($node['file']) ? \HytaleTools\HytaleModManager\Domain\Compatibility::matchVersion($plan['context']['version'], $node['file']['gameVersions'] ?? []) : null,
        ], $plan['nodes'])];
    }

    public function confirm(User $user, Server $server, string $token, bool $stopApproved): Operation
    {
        $this->context->authorize($user, $server, 'manage');
        if (!self::supportsQueue()) {
            throw new Failure('queue_required');
        }
        $cached = Cache::get('hmm:plan:'.$token);
        if (!$cached || $cached['user'] !== $user->id || $cached['server'] !== $server->id) {
            throw new Failure('plan_expired');
        }
        if ($stopApproved && !$user->can('control.stop', $server)) {
            throw new Failure('permission_denied');
        }
        try {
            $operation = Operation::create([
                'server_id' => $server->id, 'user_id' => $user->id, 'active_server' => $server->id,
                'action' => $cached['action'], 'plan' => $cached['plan'], 'journal' => [],
                'status' => 'queued', 'stop_approved' => $stopApproved,
            ]);
        } catch (QueryException) {
            throw new Failure('server_busy');
        }
        try {
            Cache::forget('hmm:plan:'.$token);
            app(Dispatcher::class)->dispatch(new RunOperation($operation->id));
        } catch (Throwable $error) {
            $failed = Operation::waitingToStart()->whereKey($operation->id)
                ->update(['status' => 'failed', 'active_server' => null, 'error_code' => 'queue_unavailable', 'finished_at' => now()]);
            \Illuminate\Support\Facades\Log::warning('Hytale Mod Manager queue submission failed', [
                'operation_id' => $operation->id, 'exception_class' => get_class($error),
            ]);
            if ($failed === 1) {
                throw new Failure('queue_unavailable');
            }

            return $operation->refresh();
        }
        return $operation;
    }
}
