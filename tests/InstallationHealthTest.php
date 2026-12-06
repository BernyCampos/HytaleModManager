<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Server;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Services\InstallationHealth;
use PHPUnit\Framework\TestCase;

class InstallationHealthTest extends TestCase
{
    public function test_next_inspection_reflects_manual_deletion_and_restoration(): void
    {
        $server = new Server();
        $server->id = 103;
        $other = new Server();
        $other->id = 104;
        $files = new FakeFiles();
        $files->bytes[103]['Server/mods/BetterMap.jar'] = 'archive';
        $files->bytes[104]['Server/mods/BetterMap.jar'] = 'another server';
        $rows = [(object) ['id' => 1, 'path' => 'Server/mods/BetterMap.jar']];
        $health = new InstallationHealth($files);
        $this->assertSame([1 => 'present'], $health->inspect($server, $rows));
        unset($files->bytes[103]['Server/mods/BetterMap.jar']);
        $snapshot = $health->inspect($server, $rows);
        $this->assertSame([1 => 'missing'], $snapshot);
        $this->assertCount(0, array_filter($snapshot, fn ($state) => $state === 'present'));
        $this->assertSame([1 => 'present'], $health->inspect($other, $rows));
        $files->bytes[103]['Server/mods/BetterMap.jar'] = 'restored archive';
        $this->assertSame([1 => 'present'], $health->inspect($server, $rows));
    }

    public function test_missing_files_are_distinguished_from_unreachable_directories(): void
    {
        $server = new Server();
        $files = \Mockery::mock(ServerFiles::class);
        $files->shouldReceive('listing')->once()->with($server, 'Server/mods')
            ->andReturn([['name' => 'BetterMap.jar']]);
        $files->shouldReceive('listing')->once()->with($server, '.hytale-mod-manager/disabled')
            ->andThrow(new \RuntimeException('unreachable node'));
        try {
            $result = (new InstallationHealth($files))->inspect($server, [
                (object) ['id' => 1, 'path' => 'Server/mods/BetterMap.jar'],
                (object) ['id' => 2, 'path' => 'Server/mods/Deleted.jar'],
                (object) ['id' => 3, 'path' => '.hytale-mod-manager/disabled/Other.jar'],
            ]);
            $this->assertSame([1 => 'present', 2 => 'missing', 3 => 'unknown'], $result);
        } finally {
            \Mockery::close();
        }
    }
}
