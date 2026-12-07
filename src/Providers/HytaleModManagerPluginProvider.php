<?php

namespace HytaleTools\HytaleModManager\Providers;

use App\Models\Subuser;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Services\WingsFiles;
use HytaleTools\HytaleModManager\Services\CurseForge;
use HytaleTools\HytaleModManager\Services\Settings;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\ServiceProvider;

class HytaleModManagerPluginProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(ServerFiles::class, WingsFiles::class);
        // One instance per request/job: avoids re-querying settings and the Hytale game ID many times per render.
        $this->app->scoped(Settings::class);
        $this->app->scoped(CurseForge::class);
        $connection = config('queue.default');
        if (in_array(config('queue.connections.'.$connection.'.driver'), ['database', 'redis', 'beanstalkd'], true)) {
            $key = 'queue.connections.'.$connection.'.retry_after';
            config([$key => max(4200, (int) config($key, 0))]);
        }
        Subuser::registerCustomPermissions('hytale-mods', ['read', 'manage'], 'hytale-mod-manager::messages.permissions', 'tabler-puzzle', false);
    }

    public function boot(): void
    {
        $this->app->afterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('hmm:check-updates')->daily()->withoutOverlapping(65)
                ->when(function () {
                    $options = app(Settings::class)->options();
                    return $options['enabled'] && $options['check_updates'];
                });
        });
    }
}
