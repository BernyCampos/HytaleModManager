<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use App\Models\Server;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Services\CurseForge;
use HytaleTools\HytaleModManager\Services\Planner;
use HytaleTools\HytaleModManager\Services\ServerContext;
use Illuminate\Console\Command;
use Throwable;

class InspectModCommand extends Command
{
    protected $signature = 'hmm:inspect-mod {server : Server ID, UUID or exact name} {project : CurseForge project ID or exact project name}';
    protected $description = 'Read-only inspection of mod version tags and eligibility; does not download or install files';

    public function handle(CurseForge $api, ServerContext $context, Planner $planner): int
    {
        try {
            $identifier = (string) $this->argument('server');
            $servers = ctype_digit($identifier) ? Server::whereKey((int) $identifier)->get()
                : Server::where('uuid', $identifier)->orWhere('uuid_short', $identifier)->orWhere('name', $identifier)->get();
            if ($servers->count() !== 1) {
                $this->error('Server not found or name is ambiguous. Use its numeric ID.');
                return self::FAILURE;
            }
            $server = $servers->first();
            $resolved = $context->resolve($server);
            $input = (string) $this->argument('project');
            if (ctype_digit($input)) {
                $project = $api->project((int) $input);
            } else {
                $matches = array_values(array_filter($api->search($input)['data'], fn ($item) => strcasecmp($item['name'], $input) === 0));
                if (count($matches) !== 1) {
                    $this->error('No unique exact project-name match. Use the CurseForge project ID.');
                    return self::FAILURE;
                }
                $project = $matches[0];
            }
            $this->line('Configured server version: '.$resolved['version']);
            $this->line('Mod directory: '.$resolved['mods']);
            $this->line('Project: '.$project['name'].' (#'.$project['id'].')');
            $this->line('First 50 published files; eligibility includes release, size and hash policies.');
            $rows = [];
            foreach ($api->files($project['id'])['data'] as $file) {
                try {
                    $planner->assertStandard($project);
                    $planner->assertFile($file, $project['id'], $resolved['version']);
                    $reason = 'eligible_'.\HytaleTools\HytaleModManager\Domain\Compatibility::matchVersion($resolved['version'], $file['gameVersions'] ?? []);
                } catch (Failure $error) {
                    $reason = $error->reason;
                }
                $rows[] = [$file['id'] ?? '?', $file['displayName'] ?? '?', implode(', ', $file['gameVersions'] ?? []), $file['releaseType'] ?? '?', $reason];
            }
            $this->table(['File ID', 'File version', 'Declared game versions', 'Release type', 'Eligibility'], $rows);
            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error($error instanceof Failure ? $error->reason : 'Inspection failed. Check administrator diagnostics.');
            return self::FAILURE;
        }
    }
}
