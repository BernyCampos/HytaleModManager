<?php

namespace HytaleTools\HytaleModManager\Services;

use HytaleTools\HytaleModManager\Domain\Failure;
use GuzzleHttp\Psr7\Uri;
use GuzzleHttp\Psr7\UriResolver;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\File;
use Symfony\Component\Filesystem\Exception\IOExceptionInterface;
use Symfony\Component\Filesystem\Filesystem;
use Throwable;

class Downloader
{
    public function endpoint(string $url): array
    {
        $parts = parse_url($url);
        $host = strtolower($parts['host'] ?? '');
        if (($parts['scheme'] ?? '') !== 'https' || !preg_match('/^[a-z0-9-]+\.forgecdn\.net$/D', $host)
            || isset($parts['user']) || isset($parts['pass']) || isset($parts['port']) || isset($parts['fragment'])) {
            throw new Failure('unsafe_download_url');
        }
        $records = dns_get_record($host, DNS_A);
        if (!$records) {
            throw new Failure('download_dns_failed', ['stage' => 'cdn_dns']);
        }
        foreach ($records as $record) {
            if (!filter_var($record['ip'] ?? '', FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                throw new Failure('unsafe_download_url');
            }
        }
        return [$host, $records[0]['ip']];
    }

    public function download(string $url, int $maxBytes): string
    {
        try {
            $path = (new Filesystem())->tempnam(sys_get_temp_dir(), 'hmm-');
        } catch (IOExceptionInterface) {
            throw new Failure('temporary_storage');
        }
        try {
            $deadline = microtime(true) + 90;
            for ($hop = 0; $hop <= 3; $hop++) {

                [$host, $ip] = $this->endpoint($url);
                $remaining = $deadline - microtime(true);
                if ($remaining <= 0) {
                    throw new Failure('download_timeout');
                }
                if (File::put($path, '') !== 0) {
                    throw new Failure('temporary_storage');
                }
                $response = Http::connectTimeout(min(10, $remaining))->timeout($remaining)->withoutRedirecting()->withOptions([
                    'sink' => $path, 'proxy' => '', 'verify' => true,
                    'force_ip_resolve' => 'v4',
                    'curl' => [CURLOPT_RESOLVE => ["$host:443:$ip"]],
                    'progress' => function ($total, $downloaded) use ($maxBytes) {
                        if ($total > $maxBytes || $downloaded > $maxBytes) {
                            throw new Failure('download_limit');
                        }
                    },
                ])->get($url);
                if (!$response->redirect()) {
                    break;
                }
                $location = $response->header('Location');
                if ($hop === 3 || !in_array($response->status(), [301, 302, 303, 307, 308], true)
                    || !is_string($location) || $location === '' || strlen($location) > 8192) {
                    throw new Failure('redirect_blocked');
                }
                try {
                    $url = (string) UriResolver::resolve(new Uri($url), new Uri($location));
                } catch (\InvalidArgumentException) {
                    throw new Failure('unsafe_download_url');
                }
            }
            if (!$response->successful()) {
                throw new Failure($response->redirect() ? 'redirect_blocked' : 'download_blocked');
            }
            clearstatcache(true, $path);
            if (filesize($path) > $maxBytes) {
                throw new Failure('download_limit');
            }
            return $path;
        } catch (Throwable $error) {
            File::delete($path);
            throw NetworkDiagnostics::failure($error, 'cdn_download');
        }
    }
}
