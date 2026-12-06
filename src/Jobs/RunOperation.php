<?php

namespace HytaleTools\HytaleModManager\Jobs;

use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\Installer;
use HytaleTools\HytaleModManager\Services\Settings;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Cache;
use Throwable;

class RunOperation implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $timeout = 3600;
    public int $tries = 180;
    public int $maxExceptions = 1;
    public bool $failOnTimeout = true;

    public function __construct(public int $operationId) {}

    public function handle(Installer $installer, Settings $settings): void
    {
        if (!Operation::waitingToStart()->whereKey($this->operationId)->exists()) {
            return;
        }
        $slot = null;
        for ($i = 0; $i < $settings->options()['max_concurrent']; $i++) {
            $candidate = Cache::lock('hmm:worker:'.$i, 3900);
            if ($candidate->get()) {
                $slot = $candidate;
                break;
            }
        }
        if (!$slot) {
            $this->release(30);
            return;
        }
        try {
            $claimed = Operation::waitingToStart()->whereKey($this->operationId)
                ->update(['status' => 'validating', 'started_at' => now()]);
            if ($claimed === 1) {
                $installer->run(Operation::findOrFail($this->operationId));
            }
        } finally {
            $slot->release();
        }
    }

    public function failed(?Throwable $error): void
    {
        if (Operation::waitingToStart()->whereKey($this->operationId)->update([
            'status' => 'failed', 'error_code' => 'queue_failed_before_start',
            'active_server' => null, 'finished_at' => now(),
        ]) === 1) {
            return;
        }
        Operation::whereKey($this->operationId)->whereNotNull('active_server')->whereNotNull('started_at')
            ->whereIn('status', ['validating', 'downloading', 'installing'])->update([
            'status' => 'recovery_required', 'error_code' => 'worker_interrupted',
        ]);
    }
}
