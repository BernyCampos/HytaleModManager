<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Server;
use App\Models\User;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\History;

class HistoryTest extends TestCase
{
    private function entry(Server $server, string $status, bool $finished = true, bool $active = false): Operation
    {
        return Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id,
            'active_server' => $active ? $server->id : null, 'action' => 'install', 'status' => $status,
            'plan' => [], 'journal' => [], 'finished_at' => $finished ? now() : null]);
    }

    public function test_clearing_history_preserves_active_recovery_and_other_server_entries(): void
    {
        $server = $this->serverFixture();
        $other = $this->serverFixture();
        $completed = $this->entry($server, 'installed');
        $failed = $this->entry($server, 'failed');
        $kept = [
            $this->entry($server, 'queued', false),
            $this->entry($server, 'installing', false, true),
            $this->entry($server, 'recovery_required'),
            $this->entry($server, 'failed', false),
            $this->entry($other, 'installed'),
        ];
        $files = $this->fakeFiles();
        $files->bytes[$server->id]['mods/BetterMap.jar'] = 'installed mod';
        $files->bytes[$server->id]['.hytale-mod-manager/operations/1/backup.jar'] = 'backup';
        $before = $files->bytes;
        $this->assertSame(2, app(History::class)->clear(User::findOrFail($server->owner_id), $server));
        $this->assertNull($completed->fresh());
        $this->assertNull($failed->fresh());
        foreach ($kept as $row) { $this->assertNotNull($row->fresh()); }
        $this->assertSame($before, $files->bytes);
        $this->assertSame(0, app(History::class)->clear(User::findOrFail($server->owner_id), $server));
    }

    public function test_another_user_cannot_clear_a_servers_history(): void
    {
        $server = $this->serverFixture();
        $entry = $this->entry($server, 'installed');
        try {
            app(History::class)->clear(User::factory()->create(), $server);
            $this->fail('Unauthorized history deletion was permitted.');
        } catch (\HytaleTools\HytaleModManager\Domain\Failure $error) {
            $this->assertSame('permission_denied', $error->reason);
        }
        $this->assertNotNull($entry->fresh());
    }
}
