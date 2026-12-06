<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use App\Models\User;
use HytaleTools\HytaleModManager\Models\Operation;

class History
{
    public function __construct(private ServerContext $context) {}

    public function clear(User $user, Server $server): int
    {
        $this->context->authorize($user, $server, 'manage');
        return Operation::where('server_id', $server->id)
            ->whereIn('status', ['installed', 'failed'])
            ->whereNull('active_server')->whereNotNull('finished_at')->delete();
    }
}
