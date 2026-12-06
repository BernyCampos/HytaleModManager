<?php

namespace HytaleTools\HytaleModManager\Tests;

use HytaleTools\HytaleModManager\Console\Commands\QueueStatusCommand;
use HytaleTools\HytaleModManager\Models\Operation;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class QueueStatusCommandTest extends TestCase
{
    private function registerCommand(): void
    {
        $this->app->make(Kernel::class)->registerCommand($this->app->make(QueueStatusCommand::class));
    }

    public function test_custom_database_connection_name_and_queue_are_inspected_without_mutation(): void
    {
        config(['queue.default' => 'panel-jobs', 'queue.connections.panel-jobs' => [
            'driver' => 'database', 'connection' => 'sqlite', 'table' => 'jobs', 'queue' => 'panel-priority',
        ]]);
        $now = time();
        foreach ([['panel-priority', null, $now - 10], ['panel-priority', $now - 5, $now - 10], ['panel-priority', null, $now + 300], ['hytale-mods', null, $now - 10], ['unrelated', null, $now]] as [$queue, $reserved, $available]) {
            DB::table('jobs')->insert(['queue' => $queue, 'payload' => '{"secret":"DO_NOT_PRINT"}', 'attempts' => 0, 'reserved_at' => $reserved, 'available_at' => $available, 'created_at' => $now]);
        }
        $server = $this->serverFixture();
        $operation = Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id, 'active_server' => $server->id,
            'action' => 'install', 'status' => 'queued', 'plan' => ['secret' => 'DO_NOT_PRINT'], 'journal' => []]);
        $beforeJobs = DB::table('jobs')->orderBy('id')->get()->toJson();
        $beforeOperation = $operation->fresh()->getRawOriginal();
        $this->registerCommand();
        $this->artisan('hmm:queue-status', ['operation' => (string) $operation->id])
            ->expectsOutput('Connection: panel-jobs')->expectsOutput('Driver: database')->expectsOutput('Queue: panel-priority')
            ->expectsOutput('Status: queued')->expectsOutput('Started: not claimed')
            ->expectsOutput('Queue panel-priority: total=3, ready=1, delayed=1, reserved=1')
            ->expectsOutput('Queue hytale-mods: total=1, ready=1, delayed=0, reserved=0')
            ->doesntExpectOutputToContain('DO_NOT_PRINT')->assertExitCode(0);
        $this->assertSame($beforeJobs, DB::table('jobs')->orderBy('id')->get()->toJson());
        $this->assertSame($beforeOperation, $operation->fresh()->getRawOriginal());
        Http::assertNothingSent();
    }

    public function test_redis_backend_does_not_claim_worker_health_or_probe_queue(): void
    {
        config(['queue.default' => 'background', 'queue.connections.background' => ['driver' => 'redis', 'queue' => 'mods']]);
        $this->registerCommand();
        $this->artisan('hmm:queue-status')->expectsOutput('Driver: redis')
            ->expectsOutput('Worker health: unknown. Queue counts do not prove that a worker is running.')
            ->expectsOutputToContain('Queue storage inspection: unavailable for driver redis.')
            ->doesntExpectOutputToContain('total=')->assertExitCode(0);
        Http::assertNothingSent();
    }

    public function test_missing_operation_returns_failure_without_mutation(): void
    {
        $this->registerCommand();
        $this->artisan('hmm:queue-status', ['operation' => '999999'])
            ->expectsOutput('Operation not found. Use its numeric ID.')->assertExitCode(1);
        $this->assertSame(0, Operation::count());
    }

    public function test_missing_database_table_reports_sanitized_failure(): void
    {
        config(['queue.connections.database.table' => 'missing_queue_table']);
        $this->registerCommand();
        $this->artisan('hmm:queue-status')
            ->expectsOutput('Queue inspection failed. Check the configured database/queue availability and permissions. No exception text or payloads are displayed.')
            ->doesntExpectOutputToContain('SQLSTATE')->assertExitCode(1);
    }

    public function test_sync_alias_is_rejected_by_driver_not_connection_name(): void
    {
        config(['queue.default' => 'background', 'queue.connections.background' => ['driver' => 'sync']]);
        $this->registerCommand();
        $this->artisan('hmm:queue-status')->expectsOutput('A configured asynchronous queue driver is required.')->assertExitCode(1);
    }
}
