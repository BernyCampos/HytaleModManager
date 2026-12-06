<?php

namespace HytaleTools\HytaleModManager\Tests;

class QueueConfigurationTest extends TestCase
{
    public function test_default_queue_visibility_covers_the_long_running_jobs(): void
    {
        config(['queue.default' => 'database', 'queue.connections.database.driver' => 'database', 'queue.connections.database.retry_after' => 90]);
        (new \HytaleTools\HytaleModManager\Providers\HytaleModManagerPluginProvider($this->app))->register();
        $this->assertSame(4200, config('queue.connections.database.retry_after'));
    }

    public function test_forget_is_dispatched_to_the_existing_panel_queue(): void
    {
        $server = $this->serverFixture();
        $row = \HytaleTools\HytaleModManager\Models\Installation::create([
            'server_id' => $server->id, 'mod_id' => 100, 'file_id' => 200,
            'path' => 'mods/fixture.jar', 'sha256' => str_repeat('a', 64), 'size' => 100,
            'enabled' => true, 'metadata' => ['name' => 'Fixture', 'version' => '1.0'],
        ]);
        $user = \App\Models\User::findOrFail($server->owner_id);
        $operations = app(\HytaleTools\HytaleModManager\Services\Operations::class);
        $preview = $operations->prepare($user, $server, 'forget', [['id' => $row->id]]);
        $operations->confirm($user, $server, $preview['token'], false);
        $this->assertSame('default', \Illuminate\Support\Facades\DB::table('jobs')->value('queue'));
    }
}
