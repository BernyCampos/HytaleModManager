<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Enums\PluginStatus;
use App\Models\Plugin;
use App\Services\Helpers\PluginService;
use HytaleTools\HytaleModManager\Console\Commands\RetireCommand;
use HytaleTools\HytaleModManager\Models\Setting;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Spatie\TemporaryDirectory\TemporaryDirectory;

class LifecycleTest extends TestCase
{
    private TemporaryDirectory $temporary;
    private string $originalBase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->originalBase = $this->app->basePath();
        $this->temporary = TemporaryDirectory::make();
        File::ensureDirectoryExists($this->temporary->path('plugins/hytale-mod-manager'));
        $manifest = json_decode(file_get_contents(dirname(__DIR__).'/plugin.json'), true);
        $manifest['meta'] = ['status' => 'enabled'];
        File::put($this->temporary->path('plugins/hytale-mod-manager/plugin.json'), json_encode($manifest));
        File::put($this->temporary->path('composer.json'), '{"name":"fixture/panel"}');
        File::put($this->temporary->path('composer.lock'), '{"fixture":true}');
        $this->app->setBasePath($this->temporary->path());
        Plugin::refreshRows();
        Process::fake();
    }

    protected function tearDown(): void
    {
        $this->app->setBasePath($this->originalBase);
        Plugin::refreshRows();
        $this->temporary->delete();
        parent::tearDown();
    }

    private function addOtherPlugin(): void
    {
        File::ensureDirectoryExists($this->temporary->path('plugins/fixture-other'));
        File::put($this->temporary->path('plugins/fixture-other/plugin.json'), json_encode([
            'id' => 'fixture-other', 'name' => 'Fixture only', 'author' => 'Tests', 'version' => '1.0.0',
            'category' => 'plugin', 'namespace' => 'FixtureOnly', 'class' => 'FixturePlugin',
            'composer_packages' => ['fixture/dependency' => '^1.0'], 'meta' => ['status' => 'enabled'],
        ]));
        Plugin::refreshRows();
    }

    public function test_native_uninstall_can_reconcile_another_plugins_dependencies(): void
    {
        $this->addOtherPlugin();
        $plugin = Plugin::findOrFail('hytale-mod-manager');
        $this->assertSame([], json_decode($plugin->composer_packages, true));
        app(PluginService::class)->uninstallPlugin($plugin);
        Process::assertRan(fn ($process) => is_array($process->command)
            && $process->command === ['composer', 'require', '--update-no-dev', 'fixture/dependency:^1.0']);
    }

    public function test_hytale_alone_contributes_no_composer_commands(): void
    {
        app(PluginService::class)->manageComposerPackages(oldPackages: []);
        Process::assertNothingRan();
    }

    public function test_rc4_zip_import_preserves_existing_status_and_composer_files(): void
    {
        $zipPath = $this->temporary->path('release.zip');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE));
        $zip->addFile(dirname(__DIR__).'/plugin.json', 'hytale-mod-manager/plugin.json');
        $zip->addFile(dirname(__DIR__).'/src/HytaleModManagerPlugin.php', 'hytale-mod-manager/src/HytaleModManagerPlugin.php');
        $zip->close();
        $upload = new \Illuminate\Http\UploadedFile($zipPath, 'release.zip', 'application/zip', null, true);
        $this->assertSame('hytale-mod-manager', app(PluginService::class)->downloadPluginFromFile($upload));
        Plugin::refreshRows();
        $plugin = Plugin::findOrFail('hytale-mod-manager');
        $this->assertSame(PluginStatus::Enabled, $plugin->status);
        $this->assertSame('1.0.0-rc.4', $plugin->panel_version);
        $this->assertSame('{"name":"fixture/panel"}', File::get($this->temporary->path('composer.json')));
        $this->assertSame('{"fixture":true}', File::get($this->temporary->path('composer.lock')));
        Process::assertNothingRan();
    }

    public function test_import_retains_previous_failure_until_native_install_succeeds_without_a_seeder(): void
    {
        $manifest = $this->temporary->path('plugins/hytale-mod-manager/plugin.json');
        $data = json_decode(File::get($manifest), true);
        $data['meta'] = ['status' => 'not_installed', 'status_message' => 'Could not run seeder: Permission denied'];
        File::put($manifest, json_encode($data));
        $zipPath = $this->temporary->path('replacement.zip');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($zipPath, \ZipArchive::CREATE));
        $zip->addFile(dirname(__DIR__).'/plugin.json', 'hytale-mod-manager/plugin.json');
        $zip->close();
        $upload = new \Illuminate\Http\UploadedFile($zipPath, 'replacement.zip', 'application/zip', null, true);
        $plugins = app(PluginService::class);
        $this->assertSame('hytale-mod-manager', $plugins->downloadPluginFromFile($upload));
        $this->assertFalse($plugins->isInstalled('hytale-mod-manager'));
        Plugin::refreshRows();
        $plugin = Plugin::findOrFail('hytale-mod-manager');
        $this->assertSame(PluginStatus::NotInstalled, $plugin->status);
        $this->assertSame('Could not run seeder: Permission denied', $plugin->status_message);
        $this->assertNull($plugin->getSeeder());
        \Illuminate\Support\Facades\Cache::partialMock()->shouldReceive('forever')
            ->with('illuminate:queue:restart', \Mockery::any())->never();

        $plugins->installPlugin($plugin);
        Plugin::refreshRows();
        $plugin = Plugin::findOrFail('hytale-mod-manager');
        $this->assertSame(PluginStatus::Enabled, $plugin->status);
        $this->assertNull($plugin->status_message);
        $this->assertSame('test-only-key', Setting::findOrFail(1)->api_key);
    }

    public function test_retirement_disables_only_this_plugin_without_processes_or_data_deletion(): void
    {
        $this->addOtherPlugin();
        $this->app->make(Kernel::class)->registerCommand($this->app->make(RetireCommand::class));
        $this->artisan('hmm:retire')->assertExitCode(0);
        Process::assertNothingRan();
        $setting = Setting::findOrFail(1);
        $this->assertFalse($setting->options['enabled']);
        $this->assertSame('test-only-key', $setting->api_key);
        Plugin::refreshRows();
        $this->assertSame(PluginStatus::Disabled, Plugin::findOrFail('hytale-mod-manager')->status);
        $this->assertSame(PluginStatus::Enabled, Plugin::findOrFail('fixture-other')->status);
        $this->assertSame('{"name":"fixture/panel"}', File::get($this->temporary->path('composer.json')));
        $this->assertSame('{"fixture":true}', File::get($this->temporary->path('composer.lock')));
        $this->assertFileExists($this->temporary->path('plugins/hytale-mod-manager/plugin.json'));
    }
}
