<?php
namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Services\{CurseForge,Planner,Installer,Downloader,Operations,ServerContext};
use App\Models\User;
use Illuminate\Support\Facades\Http;

class IntegrationTest extends TestCase
{
    public static function missingArchiveCases(): array
    {
        return [['reinstall', false], ['remove', false], ['reinstall', true], ['remove', true], ['forget', false], ['forget', true]];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('missingArchiveCases')]
    public function test_manually_deleted_archives_can_be_restored_or_forgotten_but_modified_files_are_preserved(string $action, bool $modified): void
    {
        $server = $this->serverFixture();
        $files = $this->fakeFiles();
        $archive = Fixture::archive();
        $bytes = file_get_contents($archive);
        $file = Fixture::file(archive: $archive);
        $this->apiFixture([100 => Fixture::project()], [200 => $file]);
        $download = \Mockery::mock(Downloader::class);
        $download->shouldReceive('download')->andReturn($archive);
        $this->app->instance(Downloader::class, $download);
        $legacyPath = 'mods/cf-100-200.jar';
        $row = Installation::create(['server_id' => $server->id, 'mod_id' => 100, 'file_id' => 200,
            'path' => $legacyPath, 'sha256' => hash('sha256', $bytes), 'size' => strlen($bytes), 'enabled' => true,
            'metadata' => ['name' => 'Fixture', 'version' => 'Fixture 200', 'dependencies' => []]]);
        if ($modified) { $files->bytes[$server->id][$legacyPath] = 'manually modified content'; }
        $plan = $action === 'reinstall' ? app(Planner::class)->install($server, 100, 200)
            : ['context' => app(ServerContext::class)->resolve($server), 'nodes' => [['installation' => $row->toArray()]]];
        if ($action === 'forget') {
            $preview = app(Operations::class)->prepare(User::findOrFail($server->owner_id), $server, 'forget', [['id' => $row->id]]);
            $plan = \Illuminate\Support\Facades\Cache::get('hmm:plan:'.$preview['token'])['plan'];
        }
        $op = Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id,
            'active_server' => $server->id, 'action' => $action, 'status' => 'validating', 'plan' => $plan, 'journal' => []]);
        try {
            app(Installer::class)->run($op);
            $this->assertSame($modified ? 'failed' : 'installed', $op->fresh()->status);
            if ($modified) {
                $this->assertSame($action === 'forget' ? 'plan_changed' : 'file_changed', $op->fresh()->error_code);
                $this->assertSame('manually modified content', $files->bytes[$server->id][$legacyPath]);
                $this->assertSame($legacyPath, $row->fresh()->path);
            } elseif ($action === 'reinstall') {
                $this->assertSame('mods/'.$file['fileName'], $row->fresh()->path);
                $this->assertSame($bytes, $files->bytes[$server->id][$row->fresh()->path]);
            } else {
                $this->assertSame(0, Installation::count());
                $this->assertSame([], $op->fresh()->journal);
            }
        } finally {
            if (is_file($archive)) { unlink($archive); }
        }
    }

    public function test_original_filename_collision_preserves_the_existing_file(): void
    {
        $server = $this->serverFixture();
        $files = $this->fakeFiles();
        $archive = Fixture::archive();
        $file = Fixture::file(archive: $archive);
        $file['fileName'] = 'BetterMap-1.3.10.jar';
        $this->apiFixture([100 => Fixture::project()], [200 => $file]);
        $download = \Mockery::mock(Downloader::class);
        $download->shouldReceive('download')->once()->andReturn($archive);
        $this->app->instance(Downloader::class, $download);
        $destination = 'mods/'.$file['fileName'];
        $files->bytes[$server->id][$destination] = 'existing unmanaged archive';
        $plan = app(Planner::class)->install($server, 100, 200);
        $op = Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id,
            'active_server' => $server->id, 'action' => 'install', 'status' => 'validating', 'plan' => $plan, 'journal' => []]);
        app(Installer::class)->run($op);
        $this->assertSame('failed', $op->fresh()->status);
        $this->assertSame('destination_exists', $op->fresh()->error_code);
        $this->assertSame('existing unmanaged archive', $files->bytes[$server->id][$destination]);
        $this->assertSame(0, Installation::count());
    }

    public function test_missing_main_candidate_is_not_reported_as_a_dependency(): void
    {
        $server = $this->serverFixture();
        $file = Fixture::file();
        $file['gameVersions'] = ['different-version'];
        $this->apiFixture([100 => Fixture::project()], [200 => $file]);
        try {
            app(Planner::class)->install($server, 100);
            $this->fail('Expected an incompatible main project');
        } catch (\HytaleTools\HytaleModManager\Domain\Failure $error) {
            $this->assertSame('no_compatible_file', $error->reason);
            $this->assertSame(100, $error->context['project_id']);
            $this->assertSame('2026.10-test', $error->context['version']);
        }
        $this->assertSame(0, Operation::count());
    }

    public function test_missing_dependency_candidate_identifies_the_dependency(): void
    {
        $server = $this->serverFixture();
        $dependency = Fixture::file(201, 101);
        $dependency['gameVersions'] = ['different-version'];
        $this->apiFixture([100 => Fixture::project(), 101 => Fixture::project(101)], [
            200 => Fixture::file(dependencies: [['modId' => 101, 'relationType' => 3]]), 201 => $dependency,
        ]);
        try {
            app(Planner::class)->install($server, 100);
            $this->fail('Expected an incompatible dependency');
        } catch (\HytaleTools\HytaleModManager\Domain\Failure $error) {
            $this->assertSame('dependency_no_compatible_file', $error->reason);
            $this->assertSame(101, $error->context['project_id']);
        }
    }

    public function test_read_only_mod_inspection_reports_actual_version_tags(): void
    {
        $server = $this->serverFixture();
        $this->apiFixture([100 => Fixture::project()], [200 => Fixture::file()]);
        $this->app->make(\Illuminate\Contracts\Console\Kernel::class)->registerCommand(
            $this->app->make(\HytaleTools\HytaleModManager\Console\Commands\InspectModCommand::class)
        );
        $this->artisan('hmm:inspect-mod', ['server' => (string) $server->id, 'project' => '100'])
            ->expectsOutputToContain('Configured server version: 2026.10-test')->assertExitCode(0);
        $this->assertSame(0, Operation::count());
        $this->assertSame(0, Installation::count());
    }

    public function test_authentication_search_and_pagination(): void
    {
        Http::fake(fn ($request) => Http::response(str_contains($request->url(), '/games')
            ? ['data' => [['id' => 42, 'slug' => 'hytale']]]
            : ['data' => [Fixture::project()], 'pagination' => ['totalCount' => 60]]));
        $result = app(CurseForge::class)->search('fixture', 2);
        $this->assertSame(60, $result['pagination']['totalCount']);
        Http::assertSent(fn ($r) => $r->hasHeader('x-api-key', 'test-only-key') && ($r['index'] ?? null) === 24);
    }

    public function test_blocked_download_is_not_bypassed(): void
    {
        $project = Fixture::project();
        $project['allowModDistribution'] = false;
        $this->apiFixture([100 => $project], []);
        $this->expectExceptionMessage('download_blocked');
        app(CurseForge::class)->downloadUrl(100, 200);
    }

    public function test_server_permissions_are_isolated(): void
    {
        $server = $this->serverFixture();
        app(ServerContext::class)->authorize(User::findOrFail($server->owner_id), $server, 'manage');
        $this->expectExceptionMessage('permission_denied');
        app(ServerContext::class)->authorize(User::factory()->create(), $server, 'manage');
    }

    public static function lifecycleFilenames(): array
    {
        return [
            ['fixture-200.jar', 'fixture-201.jar'],
            ['Extended Backpacks (v.4.3.1).jar', 'Example [v4.3.2]+release,1.jar'],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('lifecycleFilenames')]
    public function test_install_disable_enable_remove_and_backups(string $originalName, string $updatedName): void
    {
        $server = $this->serverFixture();
        \Illuminate\Support\Facades\DB::table('server_variables')->where('server_id', $server->id)->update(['variable_value' => '0.7.5']);
        $files = $this->fakeFiles();
        $path = Fixture::archive();
        $bytes = file_get_contents($path);
        $file = Fixture::file(archive: $path);
        $file['fileName'] = $originalName;
        $file['gameVersions'] = ['0.7'];
        unlink($path);
        $new = $file;
        $new['id'] = 201;
        $new['fileName'] = $updatedName;
        $new['fileDate'] = '2026-10-30T00:00:00Z';
        $this->apiFixture([100 => Fixture::project()], [200 => $file, 201 => $new]);
        $download = \Mockery::mock(Downloader::class);
        $download->shouldReceive('download')->andReturnUsing(function () use ($bytes) {
            $path = tempnam(sys_get_temp_dir(), 'hmm-test-'); file_put_contents($path, $bytes); return $path;
        });
        $this->app->instance(Downloader::class, $download);
        $plan = app(Planner::class)->install($server, 100, 200);
        $run = function ($action, $plan) use ($server) {
            $op = Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id, 'active_server' => $server->id,
                'action' => $action, 'status' => 'validating', 'plan' => $plan, 'journal' => []]);
            app(Installer::class)->run($op);
            $this->assertSame('installed', $op->fresh()->status, $op->fresh()->error_code ?? '');
        };
        $run('install', $plan);
        $row = Installation::firstOrFail();
        $this->assertSame('mods/'.$file['fileName'], $row->path);
        $this->assertSame('family', $row->metadata['compatibility_match']);
        $this->assertSame($bytes, $files->bytes[$server->id][$row->path]);

        $legacyPath = 'mods/cf-100-200.jar';
        $files->move($server, $row->path, $legacyPath);
        $row->update(['path' => $legacyPath]);
        $run('update', app(Planner::class)->install($server, 100, 201));
        $row->refresh();
        $this->assertSame(201, $row->file_id);
        $this->assertSame('mods/'.$new['fileName'], $row->path);
        $this->assertFalse($files->exists($server, $legacyPath));
        $this->assertNotEmpty(array_filter(array_keys($files->bytes[$server->id]), fn ($p) => str_contains($p, 'backup-')));
        $run('reinstall', app(Planner::class)->install($server, 100, 201));
        $this->assertSame('mods/'.$new['fileName'], $row->fresh()->path);
        foreach (['disable', 'enable', 'remove'] as $action) {
            $row->refresh();
            $run($action, ['context' => $plan['context'], 'nodes' => [['installation' => $row->only(['id','mod_id','file_id','sha256','path','size','enabled','metadata'])]]]);
            if ($action !== 'remove') {
                $expected = ($action === 'disable' ? '.hytale-mod-manager/disabled/' : 'mods/').$new['fileName'];
                $this->assertSame($expected, $row->fresh()->path);
            }
        }
        $this->assertSame(0, Installation::count());
        $this->assertNotEmpty(array_filter(array_keys($files->bytes[$server->id]), fn ($p) => str_contains($p, 'removed-')));
    }

    public function test_concurrent_operations_are_rejected(): void
    {
        $server = $this->serverFixture();
        Operation::create(['server_id'=>$server->id,'user_id'=>$server->owner_id,'active_server'=>$server->id,'action'=>'install','status'=>'queued','plan'=>[],'journal'=>[]]);
        $this->apiFixture([100=>Fixture::project()], [200=>Fixture::file()]);
        $preview = app(Operations::class)->prepare(User::findOrFail($server->owner_id), $server, 'install', [['mod_id'=>100,'file_id'=>200]]);
        $this->expectExceptionMessage('server_busy');
        app(Operations::class)->confirm(User::findOrFail($server->owner_id),$server,$preview['token'],false);
    }

    public function test_required_dependencies_are_in_the_confirmation_plan(): void
    {
        $server=$this->serverFixture();
        $this->apiFixture([100=>Fixture::project(),101=>Fixture::project(101)], [200=>Fixture::file(dependencies:[['modId'=>101,'relationType'=>3]]),201=>Fixture::file(201,101)]);
        $plan=app(Planner::class)->install($server,100,200);
        $this->assertSame([101,100],array_column(array_column($plan['nodes'],'project'),'id'));
        $this->assertSame(0,Operation::count());
        $this->assertSame(0,Installation::count());
    }

    public function test_server_name_cannot_enable_an_unapproved_egg(): void
    {
        $server=\App\Models\Server::factory()->create(['name'=>'Hytale Server']);
        $this->expectExceptionMessage('unsupported_egg');
        app(ServerContext::class)->resolve($server);
    }

    public function test_network_server_errors_have_bounded_retries(): void
    {
        Http::fake(fn () => Http::response([],503));
        try { app(CurseForge::class)->gameId(); $this->fail('Expected network failure'); }
        catch (\HytaleTools\HytaleModManager\Domain\Failure $error) { $this->assertSame('api_http_failed',$error->reason); }
        Http::assertSentCount(3);
    }

    public function test_api_file_selection_does_not_filter_out_declared_families(): void
    {
        $file = Fixture::file();
        $file['gameVersions'] = ['0.7'];
        $this->apiFixture([100 => Fixture::project()], [200 => $file]);
        $this->assertCount(1, app(CurseForge::class)->compatible(100, '0.7.5'));
        Http::assertSent(fn ($request) => str_contains($request->url(), '/mods/100/files') && !isset($request['gameVersion']));
    }
}
