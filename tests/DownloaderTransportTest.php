<?php

namespace HytaleTools\HytaleModManager\Tests;

use GuzzleHttp\Handler\CurlFactory;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use HytaleTools\HytaleModManager\Services\Downloader;
use Illuminate\Http\Client\Factory;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use HytaleTools\HytaleModManager\Domain\Failure;

class DownloaderTransportTest extends TestCase
{
    public static function redirectCases(): array
    {
        return [
            'relative CDN path' => ['/final.jar', null, 2],
            'another approved CDN host' => ['https://media.forgecdn.net/final.jar', null, 2],
            'external host' => ['https://example.org/file.jar', 'unsafe_download_url', 1],
            'HTTP downgrade' => ['http://edge.forgecdn.net/file.jar', 'unsafe_download_url', 1],
            'private destination' => ['https://private.forgecdn.net/file.jar', 'unsafe_download_url', 1],
            'redirect loop' => ['/loop.jar', 'redirect_blocked', 4],
            'missing location' => ['', 'redirect_blocked', 1],
        ];
    }

    #[DataProvider('redirectCases')]
    public function test_redirect_destinations_are_validated_before_connection(string $location, ?string $reason, int $expectedCalls): void
    {
        $previous = Http::getFacadeRoot();
        $calls = 0;
        $sink = null;
        $handler = function ($request, $options) use (&$calls, &$sink, $location) {
            $factory = new CurlFactory(0);
            $easy = $factory->create($request, $options);
            try {
                $calls++;
                $sink = $options['sink'];
                $this->assertFalse($options['allow_redirects']);
                $this->assertSame([$request->getUri()->getHost().':443:1.1.1.1'], $options['curl'][CURLOPT_RESOLVE]);
                if ($calls === 1 || $location === '/loop.jar') {
                    file_put_contents($sink, 'redirect body');
                    return Create::promiseFor(new Response(302, ['Location' => $location]));
                }
                file_put_contents($sink, 'final archive');
                return Create::promiseFor(new Response(200));
            } finally {
                $factory->release($easy);
            }
        };
        Http::swap(new class($handler) extends Factory {
            public function __construct(private $transport) { parent::__construct(); }
            protected function newPendingRequest()
            {
                return parent::newPendingRequest()->setHandler($this->transport);
            }
        });
        $downloader = new class extends Downloader {
            public function endpoint(string $url): array
            {
                $host = parse_url($url, PHP_URL_HOST);
                if ($host === 'private.forgecdn.net') { throw new Failure('unsafe_download_url'); }
                if (!in_array($host, ['edge.forgecdn.net', 'media.forgecdn.net'], true)
                    || parse_url($url, PHP_URL_SCHEME) !== 'https') {
                    return parent::endpoint($url);
                }
                return [$host, '1.1.1.1'];
            }
        };
        $path = null;
        try {
            try {
                $path = $downloader->download('https://edge.forgecdn.net/start.jar', 1024);
                $this->assertNull($reason);
                $this->assertSame('final archive', file_get_contents($path));
            } catch (Failure $error) {
                $this->assertSame($reason, $error->reason);
                $this->assertFileDoesNotExist($sink);
            }
            $this->assertSame($expectedCalls, $calls);
        } finally {
            if ($path !== null) { unlink($path); }
            Http::swap($previous);
        }
    }

    public function test_download_options_are_accepted_by_the_real_curl_factory(): void
    {
        $previous = Http::getFacadeRoot();
        $calls = 0;
        $handler = function ($request, $options) use (&$calls) {

            $factory = new CurlFactory(0);
            $easy = $factory->create($request, $options);
            try {
                $this->assertSame('v4', $options['force_ip_resolve']);
                $this->assertSame(['edge.forgecdn.net:443:1.1.1.1'], $options['curl'][CURLOPT_RESOLVE]);
                $this->assertTrue($options['verify']);
                $this->assertFalse($options['allow_redirects']);
                $this->assertSame('', $options['proxy']);
                file_put_contents($options['sink'], 'test archive');
                $calls++;
                return Create::promiseFor(new Response(200));
            } finally {
                $factory->release($easy);
            }
        };
        Http::swap(new class($handler) extends Factory {
            public function __construct(private $transport) { parent::__construct(); }
            protected function newPendingRequest()
            {
                return parent::newPendingRequest()->setHandler($this->transport);
            }
        });
        $downloader = new class extends Downloader {
            public function endpoint(string $url): array { return ['edge.forgecdn.net', '1.1.1.1']; }
        };
        $path = null;
        try {
            $path = $downloader->download('https://edge.forgecdn.net/test.jar', 1024);
            $this->assertSame('test archive', file_get_contents($path));
            $this->assertSame(1, $calls);
        } finally {
            if ($path !== null) { unlink($path); }
            Http::swap($previous);
        }
    }
}
