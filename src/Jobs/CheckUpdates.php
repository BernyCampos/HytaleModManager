<?php

namespace HytaleTools\HytaleModManager\Jobs;

use App\Models\Server;
use HytaleTools\HytaleModManager\Services\UpdateChecker;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Support\Facades\Cache;
use HytaleTools\HytaleModManager\Domain\Failure;
use Throwable;

class CheckUpdates implements ShouldQueue, ShouldBeUnique
{
    use Dispatchable, Queueable;

    public int $tries = 1;
    public int $timeout = 3600;
    public int $uniqueFor = 3900;

    public function __construct(public int $serverId) {}

    public function uniqueId(): string
    {
        return 'hmm:check:'.$this->serverId;
    }

    public function handle(UpdateChecker $checker): void
    {
        try {
            $checker->check(Server::findOrFail($this->serverId));
            Cache::put('hmm:check-status:'.$this->serverId, 'checked', 3600);
        } catch (Throwable $error) {
            Cache::put('hmm:check-status:'.$this->serverId, $error instanceof Failure ? $error->reason : 'operation_failed', 3600);
        }
    }
}
