<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Server;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\Installer;
use HytaleTools\HytaleModManager\Services\ServerContext;

class VersionIsolationTest extends TestCase
{
    private function officialServers(): array
    {
        $first = Server::factory()->create(['image' => 'ghcr.io/pelican-eggs/games:hytale']);
        $first->egg->update(['uuid' => '6dfb0986-d542-47a4-aea6-c89255926d64']);
        $second = Server::factory()->create(['egg_id' => $first->egg_id, 'image' => $first->image]);
        return [$first->fresh(), $second->fresh()];
    }

    public function test_each_server_uses_its_own_installed_version(): void
    {
        [$first, $second] = $this->officialServers();
        $files = $this->fakeFiles();
        $files->bytes[$first->id] = ['Server/HytaleServer.jar' => 'fixture', 'Server/.version' => '0.6.2'];
        $files->bytes[$second->id] = ['Server/HytaleServer.jar' => 'fixture', 'Server/.version' => '0.8.1'];
        $context = app(ServerContext::class);
        $this->assertSame('0.6.2', $context->resolve($first)['version']);
        $this->assertSame('0.8.1', $context->resolve($second)['version']);
        $files->bytes[$first->id]['Server/.version'] = '0.9.3';
        $this->assertSame('0.9.3', $context->resolve($first)['version']);
        $this->assertSame('0.8.1', $context->resolve($second)['version']);
    }

    public function test_version_change_after_confirmation_blocks_queued_install_before_file_changes(): void
    {
        [$server] = $this->officialServers();
        $files = $this->fakeFiles();
        $files->bytes[$server->id] = ['Server/HytaleServer.jar' => 'fixture', 'Server/.version' => '0.7.5'];
        $context = app(ServerContext::class)->resolve($server);
        $operation = Operation::create([
            'server_id' => $server->id, 'user_id' => $server->owner_id, 'active_server' => $server->id,
            'action' => 'install', 'status' => 'validating', 'journal' => [],
            'plan' => ['context' => $context, 'nodes' => []],
        ]);
        $files->bytes[$server->id]['Server/.version'] = '0.8.1';
        app(Installer::class)->run($operation);
        $this->assertSame('failed', $operation->fresh()->status);
        $this->assertSame('plan_changed', $operation->fresh()->error_code);
        $this->assertSame(0, $files->moves);
        $this->assertNull($operation->fresh()->active_server);
    }
}
