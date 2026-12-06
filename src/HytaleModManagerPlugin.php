<?php

namespace HytaleTools\HytaleModManager;

use App\Contracts\Plugins\HasPluginSettings;
use App\Models\Egg;
use Filament\Actions\Action;
use Filament\Contracts\Plugin;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Panel;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\Text;
use HytaleTools\HytaleModManager\Filament\Server\Pages\Mods;
use HytaleTools\HytaleModManager\Services\CurseForge;
use HytaleTools\HytaleModManager\Services\Settings;
use HytaleTools\HytaleModManager\Domain\Failure;

class HytaleModManagerPlugin implements Plugin, HasPluginSettings
{
    public function getId(): string
    {
        return 'hytale-mod-manager';
    }

    public function register(Panel $panel): void
    {
        if ($panel->getId() === 'server') {
            $panel->pages([Mods::class]);
        }
    }

    public function boot(Panel $panel): void
    {
        app('translator')->addNamespace($this->getId(), __DIR__.'/../lang');
    }

    public function getSettingsFormData(): array
    {
        abort_unless(!config('panel.demo') && auth()->user()?->can('update plugin'), 403);
        return app(Settings::class)->options() + ['api_key' => '', 'clear_key' => false];
    }

    public function getSettingsForm(): array
    {
        abort_unless(!config('panel.demo') && auth()->user()?->can('update plugin'), 403);
        $t = fn ($key) => trans('hytale-mod-manager::messages.'.$key, [], 'en');
        return [
            TextInput::make('api_key')->label($t('api_key'))->password()->autocomplete('new-password')->helperText($t('key_help')),
            Toggle::make('clear_key')->label($t('clear_key')),
            Actions::make([Action::make('test_connection')->label($t('test_connection'))->action(function () {
                abort_unless(!config('panel.demo') && auth()->user()?->can('update plugin'), 403);
                try {
                    $id = app(CurseForge::class)->gameId();
                    Notification::make()->title(trans('hytale-mod-manager::messages.connection_ok', ['id' => $id], 'en'))->success()->send();
                } catch (Failure $error) {
                    Notification::make()->title(trans('hytale-mod-manager::messages.errors.'.$error->reason, [], 'en'))->danger()->send();
                }
            })]),
            Toggle::make('enabled')->label($t('plugin_enabled'))->required(),
            Repeater::make('eggs')->label($t('eggs'))->schema([
                Select::make('egg_id')->label($t('egg'))->options(fn () => Egg::pluck('name', 'id'))->searchable()->required(),
                TextInput::make('root')->label($t('root'))->helperText($t('root_help'))->maxLength(100),
                TextInput::make('version_variable')->label($t('version_variable'))->helperText($t('version_help')),
            ])->defaultItems(0)->maxItems(50),
            TextInput::make('max_mib')->label($t('max_mib'))->numeric()->minValue(1)->maxValue(128)->required(),
            Toggle::make('allow_beta')->label($t('allow_beta'))->required(),
            Text::make($t('early_unsupported')),
            TextInput::make('cache_seconds')->label($t('cache_seconds'))->numeric()->minValue(30)->maxValue(3600)->required(),
            Toggle::make('check_updates')->label($t('scheduled_checks'))->required(),
            TextInput::make('max_concurrent')->label($t('max_concurrent'))->numeric()->minValue(1)->maxValue(8)->required(),
            Hidden::make('locale')->default('en'),
        ];
    }

    public function saveSettings(array $data): void
    {
        app(Settings::class)->save($data);
        Notification::make()->title(trans('hytale-mod-manager::messages.saved', [], 'en'))->success()->send();
    }
}
