<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use Throwable;

class InstallationHealth
{
    public function __construct(private ServerFiles $files) {}

    public function inspect(Server $server, iterable $rows): array
    {
        $directories = [];
        $result = [];
        foreach ($rows as $row) {
            $directory = dirname($row->path);
            if (!array_key_exists($directory, $directories)) {
                try {
                    $directories[$directory] = array_column($this->files->listing($server, $directory), 'name');
                } catch (Throwable) {
                    $directories[$directory] = null;
                }
            }
            $entries = $directories[$directory];
            $result[$row->id] = $entries === null ? 'unknown'
                : (in_array(basename($row->path), $entries, true) ? 'present' : 'missing');
        }
        return $result;
    }
}
