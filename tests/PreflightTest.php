<?php

namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Support\Preflight;
use PHPUnit\Framework\TestCase;
use Spatie\TemporaryDirectory\TemporaryDirectory;

class PreflightTest extends TestCase
{
    private TemporaryDirectory $temporary;

    protected function setUp(): void
    {
        $this->temporary = TemporaryDirectory::make();
        foreach (['artisan', 'config/app.php', 'composer.json', 'composer.lock', 'vendor/autoload.php', 'vendor/composer/autoload_files.php', 'app/Contracts/Plugins/HasTheme.php'] as $file) {
            $this->put($file, 'fixture');
        }
        $this->put('config/app.php', "<?php return ['version' => '1.0.0-rc.4'];");

        $this->put('vendor/autoload.php', "<?php throw new RuntimeException('Must not execute panel PHP');");
    }

    protected function tearDown(): void { $this->temporary->delete(); }

    private function put(string $file, string $content): void
    {
        $path = $this->temporary->path().DIRECTORY_SEPARATOR.$file;
        if (!is_dir(dirname($path))) { mkdir(dirname($path), 0700, true); }
        file_put_contents($path, $content);
    }

    private function inspect(): array
    {
        return (new Preflight())->inspect($this->temporary->path(), '1.0.0-rc.4');
    }

    public function test_preflight_reads_only_and_never_loads_panel_php(): void
    {
        $files = iterator_to_array(new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($this->temporary->path(), \FilesystemIterator::SKIP_DOTS)));
        $before = array_map(fn ($file) => hash_file('sha256', $file->getPathname()), $files);
        $this->assertSame([], $this->inspect()['errors']);
        $this->assertSame($before, array_map(fn ($file) => hash_file('sha256', $file->getPathname()), $files));
    }

    public function test_rc2_and_unknown_cached_version_stop_installation(): void
    {
        $this->put('config/app.php', "<?php return ['version' => '1.0.0-rc.2'];");
        $this->assertNotEmpty($this->inspect()['errors']);
        $this->put('config/app.php', "<?php return ['version' => '1.0.0-rc.4'];");
        $this->put('bootstrap/cache/config.php', "<?php return ['app' => ['version' => '1.0.0-rc.2']];");
        $this->assertNotEmpty($this->inspect()['errors']);
        $this->put('bootstrap/cache/config.php', "<?php return ['app' => ['version' => '1.0.0-rc.4']];");
        $this->assertSame([], $this->inspect()['errors']);
    }

    public function test_previous_outage_autoload_and_provider_residues_are_detected(): void
    {
        $this->put('vendor/composer/autoload_files.php', 'tests/Integration/Api/Fixtures/random_int.php');
        $this->put('bootstrap/cache/services.php', 'Barryvdh\\LaravelIdeHelper\\IdeHelperServiceProvider');
        $this->assertCount(2, $this->inspect()['errors']);
    }

    public function test_active_third_party_dependencies_stop_native_installation(): void
    {
        $manifest = ['id' => 'other', 'meta' => ['status' => 'enabled'], 'composer_packages' => ['fixture/package' => '^1']];
        $this->put('plugins/other/plugin.json', json_encode($manifest));
        $this->assertNotEmpty($this->inspect()['errors']);
        $manifest['meta']['status'] = 'disabled';
        $this->put('plugins/other/plugin.json', json_encode($manifest));
        $this->assertSame([], $this->inspect()['errors']);
    }
}
