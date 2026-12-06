<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\User;
use HytaleTools\HytaleModManager\Console\Commands\CancelQueuedCommand;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Jobs\RunOperation;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\Installer;
use HytaleTools\HytaleModManager\Services\Operations;
use Illuminate\Contracts\Bus\Dispatcher;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Mockery;
use RuntimeException;

class QueueResilienceTest extends TestCase
{
    private function pending(): Operation
    {
        $server = $this->serverFixture();

        return Operation::create([
            'server_id' => $server->id, 'user_id' => $server->owner_id, 'active_server' => $server->id,
            'action' => 'install', 'status' => 'queued', 'plan' => [], 'journal' => [],
        ]);
    }

    private function confirmation(): array
    {
        $server = $this->serverFixture();
        $user = User::findOrFail($server->owner_id);
        Cache::put('hmm:plan:fixture', ['user' => $user->id, 'server' => $server->id, 'action' => 'install', 'plan' => []], 60);

        return [$user, $server, 'fixture', false];
    }

    public function test_driver_that_discards_jobs_is_rejected_before_creating_an_operation(): void
    {
        config(['queue.default' => 'alias', 'queue.connections.alias.driver' => 'null']);
        try {
            app(Operations::class)->confirm(...$this->confirmation());
            $this->fail('Expected queue rejection');
        } catch (Failure $error) {
            $this->assertSame('queue_required', $error->reason);
        }
        $this->assertSame(0, Operation::count());
    }

    public function test_dispatch_exception_preserves_a_claim_made_before_the_error(): void
    {
        $dispatcher = Mockery::mock(Dispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once()->andReturnUsing(function (RunOperation $job) {
            Operation::whereKey($job->operationId)->update(['status' => 'validating', 'started_at' => now()]);
            throw new RuntimeException('Queue accepted the job before the error');
        });
        $this->app->instance(Dispatcher::class, $dispatcher);
        $operation = app(Operations::class)->confirm(...$this->confirmation());
        $this->assertSame('validating', $operation->status);
        $this->assertEquals($operation->server_id, $operation->active_server);
    }

    public function test_dispatch_exception_before_claim_releases_the_server(): void
    {
        $dispatcher = Mockery::mock(Dispatcher::class);
        $dispatcher->shouldReceive('dispatch')->once()->andThrow(new RuntimeException('Broker unavailable'));
        $this->app->instance(Dispatcher::class, $dispatcher);
        try {
            app(Operations::class)->confirm(...$this->confirmation());
            $this->fail('Expected dispatch failure');
        } catch (Failure $error) {
            $this->assertSame('queue_unavailable', $error->reason);
        }
        $operation = Operation::sole();
        $this->assertSame('failed', $operation->status);
        $this->assertNull($operation->active_server);
        $this->assertNotNull($operation->finished_at);
    }

    public function test_failed_unclaimed_job_does_not_require_rollback(): void
    {
        $operation = $this->pending();
        (new RunOperation($operation->id))->failed(new RuntimeException('Queue retries exhausted'));
        $operation->refresh();
        $this->assertSame('queue_failed_before_start', $operation->error_code);
        $this->assertSame('failed', $operation->status);
        $this->assertNull($operation->active_server);
    }

    public function test_real_database_worker_marks_unexpected_error_after_claim_for_recovery(): void
    {
        $operation = $this->pending();
        $installer = Mockery::mock(Installer::class);
        $installer->shouldReceive('run')->once()->withArgs(fn (Operation $row) => $row->status === 'validating')
            ->andThrow(new RuntimeException('Unexpected installer error'));
        $this->app->instance(Installer::class, $installer);
        RunOperation::dispatch($operation->id);
        $this->assertSame(1, DB::table('jobs')->count());
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--tries' => 3])->assertExitCode(0);
        $this->assertSame(0, DB::table('jobs')->count());
        $operation->refresh();
        $this->assertSame('recovery_required', $operation->status);
        $this->assertEquals($operation->server_id, $operation->active_server);
    }

    public function test_cancellation_is_scoped_to_unclaimed_operations_and_old_messages_do_nothing(): void
    {
        $operation = $this->pending();
        $started = $this->pending();
        $started->update(['status' => 'validating', 'started_at' => now()]);
        $this->app->make(Kernel::class)->registerCommand($this->app->make(CancelQueuedCommand::class));
        $this->artisan('hmm:cancel-queued', ['operation' => $started->id])->assertExitCode(1);
        $this->artisan('hmm:cancel-queued', ['operation' => $operation->id])->assertExitCode(0);
        $installer = Mockery::mock(Installer::class);
        $installer->shouldNotReceive('run');
        $this->app->instance(Installer::class, $installer);
        $job = new RunOperation($operation->id);
        $this->app->call([$job, 'handle']);
        $job->failed(new RuntimeException('Old delivery'));
        $operation->refresh();
        $this->assertSame('queue_cancelled', $operation->error_code);
        $this->assertNull($operation->active_server);
        $this->assertSame('validating', $started->fresh()->status);
    }
}
