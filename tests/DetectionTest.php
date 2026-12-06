<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Server;
use HytaleTools\HytaleModManager\Models\Setting;
use HytaleTools\HytaleModManager\Services\ServerContext;

class DetectionTest extends TestCase
{
    private function officialServer(): Server
    {
        $server = Server::factory()->create(['image' => 'ghcr.io/pelican-eggs/games:hytale']);
        $server->egg->update(['uuid' => '6dfb0986-d542-47a4-aea6-c89255926d64']);
        return $server->fresh();
    }

    public function test_known_egg_reads_installed_metadata_without_manual_configuration(): void
    {
        $server = $this->officialServer();
        $files = $this->fakeFiles();
        $files->bytes[$server->id] = ['Server/HytaleServer.jar' => 'test-only-placeholder', 'Server/.version' => "0.7.5\n"];
        $context = app(ServerContext::class)->resolve($server);
        $this->assertSame('0.7.5', $context['version']);
        $this->assertSame('Server/mods', $context['mods']);
        $this->assertSame([], Setting::find(1)->options['eggs'] ?? []);
    }

    public function test_known_egg_does_not_treat_latest_as_an_installed_version(): void
    {
        $server = $this->officialServer();
        $files = $this->fakeFiles();
        $files->bytes[$server->id] = ['Server/HytaleServer.jar' => 'test-only-placeholder', 'Server/.version' => 'latest'];
        $this->expectExceptionMessage('autodetection_invalid');
        app(ServerContext::class)->resolve($server);
    }

    public function test_known_uuid_with_different_image_is_not_automatically_approved(): void
    {
        $server = $this->officialServer();
        $server->update(['image' => 'custom/image:latest']);
        $this->expectExceptionMessage('unsupported_egg');
        app(ServerContext::class)->egg($server);
    }

    public function test_metadata_updates_are_read_again(): void
    {
        $server = $this->officialServer();
        $files = $this->fakeFiles();
        $files->bytes[$server->id] = ['Server/HytaleServer.jar' => 'test-only-placeholder', 'Server/.version' => '0.7.5'];
        $context = app(ServerContext::class);
        $this->assertSame('0.7.5', $context->resolve($server)['version']);
        $files->bytes[$server->id]['Server/.version'] = '0.7.6';
        $this->assertSame('0.7.6', $context->resolve($server)['version']);
    }
}
