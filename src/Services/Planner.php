<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use HytaleTools\HytaleModManager\Domain\Compatibility;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Models\Installation;

class Planner
{
    public function __construct(private CurseForge $api, private Settings $settings, private ServerContext $context) {}

    public function install(Server $server, int $modId, ?int $fileId = null): array
    {
        $context = $this->context->resolve($server);
        $installed = Installation::where('server_id', $server->id)->get()->keyBy('mod_id');
        $nodes = [];
        $visiting = [];
        $walk = function (int $id, ?int $selected = null) use (&$walk, &$nodes, &$visiting, $installed, $context, $modId) {
            if (isset($visiting[$id])) {
                throw new Failure('dependency_cycle');
            }
            if (isset($nodes[$id])) {
                return;
            }
            if (count($nodes) + count($visiting) >= 20) {
                throw new Failure('dependency_limit');
            }
            $project = $this->api->project($id);
            $this->assertStandard($project);
            $file = $selected ? $this->api->file($id, $selected) : Compatibility::latest($this->api->compatible($id, $context['version']));
            if (!$file) {
                throw new Failure($id === $modId ? 'no_compatible_file' : 'dependency_no_compatible_file', [
                    'project' => $project['name'], 'project_id' => $id, 'version' => $context['version'],
                ]);
            }
            $this->assertFile($file, $id, $context['version']);
            $visiting[$id] = true;
            foreach ($file['dependencies'] ?? [] as $dependency) {
                if (($dependency['relationType'] ?? 0) === 3) {
                    $existing = $installed->get($dependency['modId']);
                    if ($existing && $existing->enabled) {
                        $this->assertFile($this->api->file($existing->mod_id, $existing->file_id), $existing->mod_id, $context['version']);
                        continue;
                    }
                    $walk($dependency['modId']);
                }
            }
            unset($visiting[$id]);
            $nodes[$id] = ['project' => $project, 'file' => $file, 'previous' => $installed->get($id)?->only(['id', 'file_id', 'sha256', 'path', 'enabled'])];
        };
        $walk($modId, $fileId);
        $this->conflicts(array_values($nodes), $installed->filter(fn ($row) => $row->enabled)->pluck('mod_id')->all());
        return ['context' => $context, 'nodes' => array_values($nodes)];
    }

    public function assertFile(array $file, int $modId, string $version): void
    {
        $options = $this->settings->options();
        Compatibility::assertFile($file, $this->api->gameId(), $modId, $version, $options['allow_beta'], $options['max_mib'] * 1048576);
    }

    public function assertStandard(array $project): void
    {
        if (($project['allowModDistribution'] ?? null) === false) {
            throw new Failure('download_blocked');
        }
        foreach ($project['categories'] ?? [] as $category) {
            if (preg_match('/early[ -]?plugins?|bootstrap/i', ($category['name'] ?? '').' '.($category['slug'] ?? ''))) {
                throw new Failure('early_plugins_unsupported');
            }
        }
    }

    public function conflicts(array $nodes, array $installedIds): void
    {
        $all = array_unique(array_merge($installedIds, array_column(array_column($nodes, 'project'), 'id')));
        foreach ($nodes as $node) {
            foreach ($node['file']['dependencies'] ?? [] as $dependency) {
                if (($dependency['relationType'] ?? 0) === 5 && in_array($dependency['modId'], $all, true)) {
                    throw new Failure('dependency_conflict');
                }
            }
        }
    }
}
