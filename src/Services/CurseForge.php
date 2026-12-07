<?php

namespace HytaleTools\HytaleModManager\Services;

use HytaleTools\HytaleModManager\Domain\Compatibility;
use HytaleTools\HytaleModManager\Domain\Failure;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class CurseForge
{
    private ?int $gameId = null;

    public function __construct(private Settings $settings) {}

    public function request(string $path, array $query = [], bool $cache = true): array
    {
        $key = $this->settings->key();
        $namespace = 'hmm:cf:'.hash('sha256', $key);
        $fetch = function () use ($path, $query, $key, $namespace) {
            if (Cache::has($namespace.':cooldown')) {
                throw new Failure('rate_limited');
            }
            for ($attempt = 0; $attempt < 3; $attempt++) {
                try {
                    $response = Http::baseUrl('https://api.curseforge.com/v1')->acceptJson()
                        ->withHeaders(['x-api-key' => $key])->connectTimeout(5)->timeout(20)
                        ->withoutRedirecting()->get($path, $query);
                } catch (ConnectionException $error) {
                    if ($attempt === 2) {
                        throw NetworkDiagnostics::failure($error, 'api');
                    }
                    usleep(250000 * (2 ** $attempt));
                    continue;
                }
                if ($response->status() === 429) {
                    Cache::put($namespace.':cooldown', true, min(300, max(10, (int) $response->header('Retry-After'))));
                    throw new Failure('rate_limited');
                }
                if ($response->serverError() && $attempt < 2) {
                    usleep(250000 * (2 ** $attempt));
                    continue;
                }
                if (!$response->successful()) {
                    throw new Failure(match ($response->status()) {
                        401 => 'api_unauthorized', 403 => 'download_blocked', 404 => 'unavailable_file', default => 'api_http_failed',
                    }, ['stage' => 'api', 'http_status' => $response->status()]);
                }
                $body = $response->json();
                if (!is_array($body) || !array_key_exists('data', $body)) {
                    throw new Failure('invalid_response');
                }
                return $body;
            }
            throw new Failure('network_error');
        };
        return $cache ? Cache::remember($namespace.':'.hash('sha256', $path.json_encode($query)), $this->settings->options()['cache_seconds'], $fetch) : $fetch();
    }

    public function gameId(): int
    {
        return $this->gameId ??= $this->findGameId();
    }

    private function findGameId(): int
    {
        for ($index = 0; $index < 10000; $index += 50) {
            $page = $this->request('/games', ['index' => $index, 'pageSize' => 50]);
            foreach ($this->listData($page) as $game) {
                if (strtolower($game['slug'] ?? '') === 'hytale' && is_int($game['id'] ?? null) && $game['id'] > 0) {
                    return $game['id'];
                }
            }
            if (count($page['data']) < 50) {
                break;
            }
        }
        throw new Failure('hytale_not_available');
    }

    public function categories(): array
    {
        return $this->listData($this->request('/categories', ['gameId' => $this->gameId()]));
    }

    public function versions(): array
    {
        $groups = $this->listData($this->request('/games/'.$this->gameId().'/versions'));
        $versions = [];
        foreach ($groups as $group) {
            foreach ($group['versions'] ?? [] as $version) {
                if (is_string($version)) {
                    $versions[] = $version;
                }
            }
        }
        return array_values(array_unique($versions));
    }

    public function search(string $query, int $page = 1, int $category = 0, string $version = '', int $sort = 2): array
    {
        if ($page < 1 || $page > 416 || strlen($query) > 200 || !in_array($sort, [1, 2, 3, 4, 6], true) || $category < 0) {
            throw new Failure('invalid_request');
        }
        $result = $this->request('/mods/search', array_filter([
            'gameId' => $this->gameId(), 'searchFilter' => $query, 'index' => ($page - 1) * 24,
            'pageSize' => 24, 'categoryId' => $category ?: null, 'gameVersion' => $version ?: null,
            'sortField' => $sort, 'sortOrder' => $sort === 4 ? 'asc' : 'desc',
        ], fn ($value) => $value !== null));
        $this->listData($result);
        if (!is_array($result['pagination'] ?? null) || !is_int($result['pagination']['totalCount'] ?? null)) {
            throw new Failure('invalid_response');
        }
        foreach ($result['data'] as $mod) {
            $this->assertProject($mod);
        }
        return $result;
    }

    public function project(int $id, bool $fresh = false): array
    {
        $this->positive($id);
        $project = $this->request('/mods/'.$id, cache: !$fresh)['data'];
        if (!is_array($project) || ($project['id'] ?? null) !== $id) {
            throw new Failure('invalid_response');
        }
        $this->assertProject($project);
        return $project;
    }

    public function description(int $id): string
    {
        $this->project($id);
        return $this->plain($this->request('/mods/'.$id.'/description')['data']);
    }

    public function changelog(int $modId, int $fileId): string
    {
        $this->file($modId, $fileId);
        return $this->plain($this->request("/mods/$modId/files/$fileId/changelog")['data']);
    }

    public function file(int $modId, int $fileId, bool $fresh = false): array
    {
        $this->positive($modId);
        $this->positive($fileId);
        $file = $this->request("/mods/$modId/files/$fileId", cache: !$fresh)['data'];
        if (!is_array($file) || ($file['id'] ?? null) !== $fileId || ($file['modId'] ?? null) !== $modId || ($file['gameId'] ?? null) !== $this->gameId()) {
            throw new Failure('invalid_response');
        }
        return $file;
    }

    public function files(int $modId, int $page = 1, string $version = ''): array
    {
        $this->positive($modId);
        if ($page < 1 || $page > 200) {
            throw new Failure('invalid_request');
        }
        $result = $this->request("/mods/$modId/files", array_filter([
            'index' => ($page - 1) * 50, 'pageSize' => 50, 'gameVersion' => $version ?: null,
        ], fn ($value) => $value !== null));
        $this->listData($result);
        return $result;
    }

    public function compatible(int $modId, string $version): array
    {
        $options = $this->settings->options();
        $result = [];
        for ($page = 1; $page <= 200; $page++) {
            $response = $this->files($modId, $page);
            foreach ($response['data'] as $file) {
                try {
                    Compatibility::assertFile($file, $this->gameId(), $modId, $version, $options['allow_beta'], $options['max_mib'] * 1048576);
                    $result[] = $file;
                } catch (Failure) {
                    continue;
                }
            }
            if (count($response['data']) < 50) {
                return $result;
            }
        }
        throw new Failure('catalog_limit');
    }

    public function downloadUrl(int $modId, int $fileId): string
    {
        $project = $this->project($modId, true);
        if (($project['allowModDistribution'] ?? null) === false) {
            throw new Failure('download_blocked');
        }
        $url = $this->request("/mods/$modId/files/$fileId/download-url", cache: false)['data'];
        if (!is_string($url) || $url === '') {
            throw new Failure('download_blocked');
        }
        return $url;
    }

    private function assertProject(array $project): void
    {
        if (($project['gameId'] ?? null) !== $this->gameId() || !is_int($project['id'] ?? null) || !is_string($project['name'] ?? null)) {
            throw new Failure('invalid_response');
        }
    }

    private function listData(array $body): array
    {
        if (!is_array($body['data']) || !array_is_list($body['data'])) {
            throw new Failure('invalid_response');
        }
        return $body['data'];
    }

    private function positive(int $id): void
    {
        if ($id < 1) {
            throw new Failure('invalid_request');
        }
    }

    private function plain(mixed $html): string
    {
        if (!is_string($html)) {
            throw new Failure('invalid_response');
        }
        return html_entity_decode(strip_tags(preg_replace('~</(?:p|div|li|h[1-6])>|<br\s*/?>~i', "\n", $html)), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
}
