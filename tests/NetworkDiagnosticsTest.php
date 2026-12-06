<?php

namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Services\NetworkDiagnostics;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NetworkDiagnosticsTest extends TestCase
{
    public static function transportErrors(): array
    {
        return [[6, 'download_dns_failed'], [7, 'download_connect_failed'], [28, 'download_timeout'], [60, 'download_tls_failed']];
    }

    #[DataProvider('transportErrors')]
    public function test_transport_diagnostics_exclude_sensitive_messages(int $code, string $reason): void
    {
        $failure = NetworkDiagnostics::failure(new \RuntimeException('cURL error '.$code.': https://example.invalid/?token=secret'), 'cdn_download');
        $this->assertSame($reason, $failure->reason);
        $this->assertSame($code, $failure->context['curl_code']);
        $this->assertStringNotContainsString('secret', json_encode($failure->context));
    }

    public function test_programming_errors_are_not_reported_as_network_outages(): void
    {
        $failure = NetworkDiagnostics::failure(new \TypeError('test-only error'), 'cdn_download');
        $this->assertSame('download_internal_error', $failure->reason);
        $this->assertSame(\TypeError::class, $failure->context['exception_class']);
    }

    public function test_existing_policy_failures_are_preserved(): void
    {
        $failure = new Failure('download_limit');
        $this->assertSame($failure, NetworkDiagnostics::failure($failure, 'cdn_download'));
    }
}
