<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Models\Operation;

class FileTransaction
{
    public function __construct(private ServerFiles $files) {}

    public function offline(Server $server): array
    {
        $state = $this->files->details($server);
        if (($state['state'] ?? '') !== 'offline' || ($state['is_suspended'] ?? true)) {
            throw new Failure('server_must_be_offline');
        }
        return $state;
    }

    public function verified(Server $server, string $path, string $hash, int $size): void
    {
        $bytes = $this->files->read($server, $path, $size);
        if (strlen($bytes) !== $size || !hash_equals($hash, hash('sha256', $bytes))) {
            throw new Failure('file_changed');
        }
    }

    public function move(Operation $operation, Server $server, string $from, string $to, string $hash, int $size): void
    {
        $this->offline($server);
        $this->verified($server, $from, $hash, $size);
        if ($this->files->exists($server, $to)) {
            throw new Failure('destination_exists');
        }
        $journal = $operation->journal;
        $journal[] = ['from' => $from, 'to' => $to, 'sha256' => $hash, 'size' => $size];
        $operation->update(['journal' => $journal]);
        $this->files->move($server, $from, $to);
        $this->verified($server, $to, $hash, $size);
    }

    public function rollback(Operation $operation, Server $server): void
    {
        $this->offline($server);
        $journal = $operation->journal;
        while ($step = end($journal)) {
            $source = $this->files->exists($server, $step['from']);
            $destination = $this->files->exists($server, $step['to']);
            if ($source === $destination) {
                throw new Failure('recovery_required');
            }
            if ($destination) {
                $this->verified($server, $step['to'], $step['sha256'], $step['size']);
                $this->files->move($server, $step['to'], $step['from']);
            }
            $this->verified($server, $step['from'], $step['sha256'], $step['size']);
            array_pop($journal);
            $operation->update(['journal' => $journal]);
        }
    }
}
