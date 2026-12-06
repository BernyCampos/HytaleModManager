<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use HytaleTools\HytaleModManager\Domain\Compatibility;
use HytaleTools\HytaleModManager\Models\Installation;

class UpdateChecker
{
    public function __construct(private CurseForge $api, private ServerContext $context) {}

    public function check(Server $server): void
    {
        $context = $this->context->resolve($server);
        foreach (Installation::where('server_id', $server->id)->cursor() as $row) {
            $latest = Compatibility::latest($this->api->compatible($row->mod_id, $context['version']));
            $newer = $latest && $latest['id'] !== $row->file_id
                && strcmp($latest['fileDate'], $row->metadata['file_date'] ?? '') > 0;
            $row->update(['available' => $newer ? [
                'id' => $latest['id'], 'displayName' => $latest['displayName'], 'fileDate' => $latest['fileDate'],
            ] : null, 'checked_at' => now()]);
        }
    }
}
