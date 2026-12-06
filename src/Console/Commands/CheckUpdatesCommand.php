<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use HytaleTools\HytaleModManager\Jobs\CheckUpdates;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Services\Operations;
use Illuminate\Console\Command;

class CheckUpdatesCommand extends Command
{
    protected $signature = 'hmm:check-updates {--server= : Limit checks to a server ID}';
    protected $description = 'Queue compatible Hytale update checks; never installs updates';

    public function handle(): int
    {
        if (!Operations::supportsQueue()) {
            $this->error('Configure an asynchronous queue first.');
            return self::FAILURE;
        }
        $query = Installation::query()->select('server_id')->distinct();
        if ($this->option('server')) {
            $query->where('server_id', (int) $this->option('server'));
        }
        foreach ($query->pluck('server_id') as $id) {
            CheckUpdates::dispatch($id);
        }
        $this->info('Update checks queued.');
        return self::SUCCESS;
    }
}
