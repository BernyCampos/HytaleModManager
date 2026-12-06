<?php

namespace HytaleTools\HytaleModManager\Contracts;

use App\Models\Server;

interface ServerFiles
{
    public function listing(Server $server, string $directory): array;
    public function read(Server $server, string $path, int $maxBytes): string;
    public function write(Server $server, string $path, string $bytes): void;
    public function move(Server $server, string $from, string $to): void;
    public function directory(Server $server, string $path): void;
    public function exists(Server $server, string $path): bool;
    public function details(Server $server): array;
    public function stop(Server $server): void;
}
