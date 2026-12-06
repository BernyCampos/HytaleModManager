<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Jobs\RunOperation;
use HytaleTools\HytaleModManager\Services\Operations;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class QueueStatusCommand extends Command
{
    protected $signature = 'hmm:queue-status {operation? : Optional numeric operation ID}';
    protected $description = 'Read-only queue configuration and operation diagnostics; never runs or retries a job';

    public function handle(): int
    {
        $connection = (string) config('queue.default', '');
        $configuration = config('queue.connections.'.$connection, []);
        $driver = is_array($configuration) ? (string) ($configuration['driver'] ?? '') : '';
        $queue = is_array($configuration) ? (string) ($configuration['queue'] ?? 'default') : 'default';
        $cache = (string) config('cache.default', '');
        $this->line('Connection: '.$this->label($connection));
        $this->line('Driver: '.$this->label($driver));
        $this->line('Queue: '.$this->label($queue));
        $this->line('Cache driver: '.$this->label((string) config('cache.stores.'.$cache.'.driver', 'unknown')));
        $this->line('Worker health: unknown. Queue counts do not prove that a worker is running.');
        $this->line('Job class in this CLI process: '.(class_exists(RunOperation::class) ? 'loadable' : 'missing'));
        $this->line('This command does not start, retry, cancel or delete jobs.');

        try {
            if ($this->argument('operation') !== null) {
                $identifier = (string) $this->argument('operation');
                if (!ctype_digit($identifier) || !($operation = Operation::find($identifier))) {
                    $this->error('Operation not found. Use its numeric ID.');
                    return self::FAILURE;
                }
                $this->line('Operation: #'.$operation->id.' / server #'.$operation->server_id);
                $this->line('Status: '.$this->label($operation->status));
                $this->line('Created: '.($operation->created_at?->toIso8601String() ?? 'unknown'));
                $this->line('Started: '.($operation->started_at?->toIso8601String() ?? 'not claimed'));
                $this->line('Finished: '.($operation->finished_at?->toIso8601String() ?? 'not finished'));
                $this->line('Error code: '.$this->label($operation->error_code ?? 'none'));
                if ($operation->status === 'queued' && $operation->started_at === null) {
                    $this->line('Queued and not claimed: inspect the worker, queue routing and concurrency slots. The mod download has not started.');
                }
            }

            if (!Operations::supportsQueue()) {
                $this->error('A configured asynchronous queue driver is required.');
                return self::FAILURE;
            }
            if ($driver === 'database') {
                $this->line('Database queue counts include all jobs, not only Hytale Mod Manager.');
                $this->databaseCounts($configuration, $queue);
                if ($queue !== 'hytale-mods') {
                    $this->databaseCounts($configuration, 'hytale-mods');
                }
                $this->line('Legacy hytale-mods jobs require a worker consuming that queue; they are not moved automatically.');
            } else {
                $this->line('Queue storage inspection: unavailable for driver '.$this->label($driver).'. Inspect that backend with your normal administrator tools.');
            }
        } catch (Throwable) {
            $this->error('Queue inspection failed. Check the configured database/queue availability and permissions. No exception text or payloads are displayed.');
            return self::FAILURE;
        }
        $this->line('Check supervisor/systemd and confirm the worker connection and --queue match the values above.');
        $this->line('Inspect failed jobs with: php artisan queue:failed');
        $this->line('Use Refresh in Installation history to reload progress; Refresh does not run the queue.');
        return self::SUCCESS;
    }

    private function databaseCounts(array $configuration, string $queue): void
    {
        $now = time();
        $counts = DB::connection($configuration['connection'] ?? null)
            ->table($configuration['table'] ?? 'jobs')->where('queue', $queue)
            ->selectRaw('COUNT(*) AS total, SUM(CASE WHEN reserved_at IS NOT NULL THEN 1 ELSE 0 END) AS reserved, SUM(CASE WHEN reserved_at IS NULL AND available_at <= ? THEN 1 ELSE 0 END) AS ready, SUM(CASE WHEN reserved_at IS NULL AND available_at > ? THEN 1 ELSE 0 END) AS delayed', [$now, $now])
            ->first();
        $this->line('Queue '.$this->label($queue).': total='.(int) $counts->total
            .', ready='.(int) $counts->ready.', delayed='.(int) $counts->delayed.', reserved='.(int) $counts->reserved);
    }

    private function label(string $value): string
    {

        return preg_replace('/[^a-zA-Z0-9_.:-]/', '?', substr($value, 0, 120)) ?: 'unknown';
    }
}
