<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\EggVariable;
use App\Models\Server;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Models\Setting;
use HytaleTools\HytaleModManager\Providers\HytaleModManagerPluginProvider;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\TestCase as LaravelTestCase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

abstract class TestCase extends LaravelTestCase
{
    use RefreshDatabase;

    public function createApplication()
    {
        $app = require HMM_TEST_PANEL.'/bootstrap/app.php';
        $app->make(Kernel::class)->bootstrap();
        $app->register(HytaleModManagerPluginProvider::class);
        $app->make('migrator')->path(dirname(__DIR__).'/database/migrations');
        $app->make('view')->addNamespace('hytale-mod-manager', dirname(__DIR__).'/resources/views');
        $app->make('translator')->addNamespace('hytale-mod-manager', dirname(__DIR__).'/lang');
        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        $this->withoutVite();
        config(['queue.default' => 'database']);
        Setting::updateOrCreate(['id' => 1], ['api_key' => 'test-only-key', 'options' => ['enabled' => true]]);
    }

    protected function serverFixture(): Server
    {
        $server = Server::factory()->create();
        $variable = EggVariable::forceCreate([
            'egg_id' => $server->egg_id, 'name' => 'Version', 'description' => '', 'env_variable' => 'HYTALE_VERSION',
            'default_value' => '2026.10-test', 'user_viewable' => false, 'user_editable' => false, 'rules' => 'required|string',
        ]);
        DB::table('server_variables')->insert(['server_id' => $server->id, 'variable_id' => $variable->id, 'variable_value' => '2026.10-test']);
        $settings = Setting::find(1);
        $options = $settings->options;
        $options['eggs'][] = ['egg_id' => $server->egg_id, 'root' => '', 'version_variable' => 'HYTALE_VERSION'];
        $settings->update(['options' => $options]);
        return $server;
    }

    protected function fakeFiles(): FakeFiles
    {
        $fake = new FakeFiles();
        $this->app->instance(ServerFiles::class, $fake);
        return $fake;
    }

    protected function apiFixture(array $projects, array $files): void
    {
        Http::fake(function ($request) use ($projects, $files) {
            $path = parse_url($request->url(), PHP_URL_PATH);
            if ($path === '/v1/games') {
                return Http::response(['data' => [['id' => 42, 'slug' => 'hytale', 'name' => 'Hytale']]]);
            }
            if (preg_match('~/mods/(\d+)$~', $path, $match)) {
                return Http::response(['data' => $projects[(int) $match[1]]], isset($projects[(int) $match[1]]) ? 200 : 404);
            }
            if (preg_match('~/mods/(\d+)/files/(\d+)/download-url$~', $path, $match)) {
                return Http::response(['data' => 'https://edge.forgecdn.net/test/'.$match[2].'.jar']);
            }
            if (preg_match('~/mods/(\d+)/files/(\d+)$~', $path, $match)) {
                return Http::response(['data' => $files[(int) $match[2]]], isset($files[(int) $match[2]]) ? 200 : 404);
            }
            if (preg_match('~/mods/(\d+)/files$~', $path, $match)) {
                return Http::response(['data' => array_values(array_filter($files, fn ($file) => $file['modId'] === (int) $match[1]))]);
            }
            return Http::response(['data' => []], 404);
        });
    }
}
