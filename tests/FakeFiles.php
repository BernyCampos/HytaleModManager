<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Server;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;

class FakeFiles implements ServerFiles
{
    public array $bytes = [];
    public array $directories = [];
    public string $state = 'offline';
    public int $used = 0;
    public int $moves = 0;
    public ?int $failMove = null;
    public bool $afterMove = false;
    public bool $stopCalled = false;

    public function listing(Server $server, string $directory): array
    {
        $result = [];
        foreach ($this->bytes[$server->id] ?? [] as $path => $bytes) {
            if (dirname($path) === $directory) {
                $result[] = ['name' => basename($path), 'size' => strlen($bytes), 'file' => true, 'directory' => false, 'symlink' => false];
            }
        }
        return $result;
    }

    public function read(Server $server, string $path, int $maxBytes): string
    {
        if (!isset($this->bytes[$server->id][$path]) || strlen($this->bytes[$server->id][$path]) > $maxBytes) {
            throw new Failure('file_changed');
        }
        return $this->bytes[$server->id][$path];
    }

    public function write(Server $server, string $path, string $bytes): void
    {
        if ($this->exists($server, $path)) {
            throw new Failure('destination_exists');
        }
        $this->bytes[$server->id][$path] = $bytes;
    }

    public function move(Server $server, string $from, string $to): void
    {
        $this->moves++;
        if ($this->moves === $this->failMove && !$this->afterMove) {
            throw new Failure('move_failed');
        }
        $this->write($server, $to, $this->read($server, $from, PHP_INT_MAX));
        unset($this->bytes[$server->id][$from]);
        if ($this->moves === $this->failMove && $this->afterMove) {
            throw new Failure('move_failed');
        }
    }

    public function directory(Server $server, string $path): void
    {
        $this->directories[$server->id][] = $path;
    }

    public function exists(Server $server, string $path): bool
    {
        return isset($this->bytes[$server->id][$path]);
    }

    public function details(Server $server): array
    {
        return ['state' => $this->state, 'is_suspended' => false, 'utilization' => ['disk_bytes' => $this->used]];
    }

    public function stop(Server $server): void
    {
        $this->stopCalled = true;
        $this->state = 'offline';
    }
}
