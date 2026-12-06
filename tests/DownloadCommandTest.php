<?php

namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Console\Commands\InspectDownloadCommand;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Services\Downloader;
use Illuminate\Contracts\Console\Kernel;

class DownloadCommandTest extends TestCase
{
    private function registerCommand(): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(InspectDownloadCommand::class));
    }

    public function test_diagnostic_reports_download_stage_and_sanitized_curl_code(): void
    {
        $this->apiFixture([100 => Fixture::project()], [200 => Fixture::file()]);
        $downloader = \Mockery::mock(Downloader::class);
        $downloader->shouldReceive('download')->once()->andThrow(new Failure('download_tls_failed', ['curl_code' => 60]));
        $this->app->instance(Downloader::class, $downloader);
        $this->registerCommand();
        $this->artisan('hmm:inspect-download', ['project' => '100', 'file' => '200'])
            ->expectsOutput('File metadata: OK')->expectsOutput('Download authorization: OK')
            ->expectsOutput('Stage: cdn_download')->expectsOutput('Reason: download_tls_failed')
            ->expectsOutput('curl_code: 60')->assertExitCode(1);
    }

    public function test_successful_diagnostic_cleans_temporary_archive_without_installing(): void
    {
        $path = Fixture::archive();
        $this->apiFixture([100 => Fixture::project()], [200 => Fixture::file(archive: $path)]);
        $downloader = \Mockery::mock(Downloader::class);
        $downloader->shouldReceive('download')->once()->andReturn($path);
        $this->app->instance(Downloader::class, $downloader);
        $this->registerCommand();
        try {
            $this->artisan('hmm:inspect-download', ['project' => '100', 'file' => '200'])
                ->expectsOutput('Integrity and archive validation: OK. No server files were changed.')->assertExitCode(0);
            $this->assertFileDoesNotExist($path);
            $this->assertSame(0, Installation::count());
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}
