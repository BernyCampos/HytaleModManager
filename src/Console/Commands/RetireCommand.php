<?php

namespace HytaleTools\HytaleModManager\Console\Commands;

use App\Models\Plugin;
use App\Services\Helpers\PluginService;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Models\Setting;
use Illuminate\Console\Command;
use Throwable;

class RetireCommand extends Command
{
    protected $signature = 'hmm:retire';
    protected $description = 'Disable this plugin without native uninstall, Composer reconciliation or deleting server files';

    public function handle(PluginService $plugins): int
    {
        if (Operation::whereNotNull('active_server')->exists()) {
            $this->error('An operation is still active or needs recovery. Resolve it before retirement.');
            return self::FAILURE;
        }
        Plugin::refreshRows();
        $plugin = Plugin::find('hytale-mod-manager');
        if (!$plugin) {
            $this->error('The installed plugin manifest was not found.');
            return self::FAILURE;
        }
        try {
            $setting = Setting::find(1);
            if ($setting) {
                $options = $setting->options;
                $options['enabled'] = false;
                $setting->update(['options' => $options]);
            }
            $plugins->disablePlugin($plugin);
            $this->info('Hytale Mod Manager is disabled. Composer and server files were not changed.');
            $this->line('Plugin files, API key and ownership/history records are retained. This is not a native uninstall.');
            return self::SUCCESS;
        } catch (Throwable $error) {
            $this->error('Retirement did not complete. Exception class: '.get_class($error));
            return self::FAILURE;
        }
    }
}
