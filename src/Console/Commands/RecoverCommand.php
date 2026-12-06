<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use App\Models\Server;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\FileTransaction;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RecoverCommand extends Command
{
    protected $signature = 'hmm:recover {operation} {--worker-stopped : Attest the operation worker is stopped}';
    protected $description = 'Reverse an interrupted operation using its persisted checksum journal';

    public function handle(FileTransaction $transaction): int
    {
        $operation = Operation::find($this->argument('operation'));
        if (!$operation || !$operation->active_server || !$this->option('worker-stopped')) {
            $this->error('An active operation and --worker-stopped are required. Stop its worker before recovery.');
            return self::FAILURE;
        }
        if ($operation->status === 'queued' && $operation->started_at === null) {
            $this->error('The operation has not started. Use hmm:cancel-queued instead.');
            return self::FAILURE;
        }
        $lock = Cache::lock('hmm:recover:'.$operation->id, 3900);
        if (!$lock->get()) {
            $this->error('Recovery already in progress.');
            return self::FAILURE;
        }
        try {
            $operation->update(['status' => 'recovery_required']);
            $transaction->rollback($operation, Server::findOrFail($operation->server_id));
            $operation->update(['status' => 'failed', 'active_server' => null, 'error_code' => 'recovered', 'finished_at' => now()]);
            $this->info('Rollback verified. Staged archives remain for administrator review.');
            return self::SUCCESS;
        } catch (Throwable) {
            $this->error('Recovery could not be verified. Keep the server offline and inspect its journal and files.');
            return self::FAILURE;
        } finally {
            $lock->release();
        }
    }
}
