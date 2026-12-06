<?php

namespace HytaleTools\HytaleModManager\Services;

use App\Models\Server;
use App\Repositories\Daemon\DaemonFileRepository;
use App\Repositories\Daemon\DaemonServerRepository;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Domain\Paths;
use Psr\Http\Message\ResponseInterface;

class WingsFiles implements ServerFiles
{
    private function files(Server $server): DaemonFileRepository
    {
        return app(DaemonFileRepository::class)->setServer($server);
    }

    public function listing(Server $server, string $directory): array
    {
        $this->assertParents($server, Paths::relative($directory).'/probe');
        return $this->files($server)->getDirectory('/'.$directory);
    }

    public function read(Server $server, string $path, int $maxBytes): string
    {
        $this->assertParents($server, Paths::relative($path));
        $entry = $this->entry($server, $path);
        if (!$entry || !$entry['file'] || ($entry['symlink'] ?? true) || $entry['size'] > $maxBytes) {
            throw new Failure('file_changed');
        }
        $tooLarge = false;
        $limit = function (int $length) use ($maxBytes, &$tooLarge): void {
            if ($length > $maxBytes) {
                $tooLarge = true;
                throw new Failure('download_limit');
            }
        };
        try {
            // Match rc.5's early size rejection, retaining the longer timeout for mod archives.
            $response = $this->files($server)->getHttpClient()->timeout(90)->withOptions([
                'on_headers' => function (ResponseInterface $response) use ($limit): void {
                    $limit((int) $response->getHeaderLine('Content-Length'));
                },
                'progress' => function ($total, $downloaded) use ($limit): void {
                    $limit((int) $total);
                    $limit((int) $downloaded);
                },
            ])->get('/api/servers/'.$server->uuid.'/files/contents', ['file' => '/'.$path])->throw();
        } catch (\Throwable $error) {
            if ($tooLarge) {
                throw new Failure('download_limit');
            }
            throw $error;
        }
        $bytes = $response->body();
        if (strlen($bytes) > $maxBytes) {
            throw new Failure('download_limit');
        }
        return $bytes;
    }

    public function write(Server $server, string $path, string $bytes): void
    {
        $this->assertParents($server, Paths::relative($path));
        if ($this->exists($server, $path)) {
            throw new Failure('destination_exists');
        }
        $this->files($server)->putContent('/'.$path, $bytes);
    }

    public function move(Server $server, string $from, string $to): void
    {
        $this->assertParents($server, Paths::relative($from));
        $this->assertParents($server, Paths::relative($to));
        $entry = $this->entry($server, $from);
        if (!$entry || ($entry['symlink'] ?? true) || !$entry['file']) {
            throw new Failure('file_changed');
        }
        if ($this->exists($server, $to)) {
            throw new Failure('destination_exists');
        }
        $this->files($server)->renameFiles('/', [['from' => $from, 'to' => $to]]);
        if ($this->exists($server, $from) || !$this->exists($server, $to)) {
            throw new Failure('move_failed');
        }
    }

    public function directory(Server $server, string $path): void
    {
        $parent = '';
        foreach (explode('/', Paths::relative($path)) as $segment) {
            $entries = $this->files($server)->getDirectory('/'.$parent);
            $entry = collect($entries)->firstWhere('name', $segment);
            if ($entry && (($entry['symlink'] ?? true) || !($entry['directory'] ?? false))) {
                throw new Failure('unsafe_path');
            }
            if (!$entry) {
                $this->files($server)->createDirectory($segment, '/'.$parent);
            }
            $parent = ltrim($parent.'/'.$segment, '/');
        }
    }

    public function exists(Server $server, string $path): bool
    {
        $this->assertParents($server, Paths::relative($path));
        return $this->entry($server, $path) !== null;
    }

    public function details(Server $server): array
    {

        return app(DaemonServerRepository::class)->setServer($server)->getDetailsIfAnswered(10)
            ?? throw new Failure('server_unavailable');
    }

    public function stop(Server $server): void
    {
        app(DaemonServerRepository::class)->setServer($server)->power('stop');
    }

    private function entry(Server $server, string $path): ?array
    {
        $directory = dirname($path);
        return collect($this->files($server)->getDirectory($directory === '.' ? '/' : '/'.$directory))->firstWhere('name', basename($path));
    }

    private function assertParents(Server $server, string $path): void
    {
        $segments = explode('/', $path);
        array_pop($segments);
        $parent = '';
        foreach ($segments as $segment) {
            $entry = collect($this->files($server)->getDirectory('/'.$parent))->firstWhere('name', $segment);
            if (!$entry || ($entry['symlink'] ?? true) || !($entry['directory'] ?? false)) {
                throw new Failure('unsafe_path');
            }
            $parent = ltrim($parent.'/'.$segment, '/');
        }
    }
}
