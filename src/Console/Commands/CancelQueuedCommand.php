<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use HytaleTools\HytaleModManager\Models\Operation;
use Illuminate\Console\Command;

class CancelQueuedCommand extends Command
{
    protected $signature = 'hmm:cancel-queued {operation : Numeric operation ID}';
    protected $description = 'Cancel an operation before any worker has claimed it';

    public function handle(): int
    {
        $id = (string) $this->argument('operation');
        if (!ctype_digit($id) || Operation::waitingToStart()->whereKey($id)->update([
            'status' => 'failed',
            'error_code' => 'queue_cancelled',
            'active_server' => null,
            'finished_at' => now(),
        ]) !== 1) {
            $this->error('Operation is missing, already started, or cannot be safely cancelled.');
            return self::FAILURE;
        }

        $this->info('Queued operation cancelled. Mod files were untouched. Confirm a new operation from Hytale Mods.');
        return self::SUCCESS;
    }
}
