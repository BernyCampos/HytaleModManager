<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Plugin;
use App\Services\Helpers\ThemeService;
use Filament\Facades\Filament;
use Filament\Panel;
use HytaleTools\HytaleModManager\HytaleModManagerPlugin;
use HytaleTools\HytaleModManager\Services\WingsFiles;
use Illuminate\Support\Facades\Http;

class PanelRc4Test extends TestCase
{
    public function test_native_manifest_accepts_only_the_reviewed_release_and_api(): void
    {
        $manifest = json_decode(file_get_contents(dirname(__DIR__).'/plugin.json'), true);
        $plugin = new Plugin();
        $plugin->forceFill($manifest);
        $this->assertTrue($plugin->isCompatible('1.0.0-rc.4'));
        foreach (['1.0.0-rc.2', '1.0.0-rc.3', '1.0.0-rc.5', '1.0.0'] as $version) {
            $this->assertFalse($plugin->isCompatible($version));
        }
        $this->assertSame(1, $plugin->effectiveApiVersion());
        $this->assertTrue($plugin->isApiVersionSupported());
        $this->assertFalse($plugin->isTheme());
        $this->assertFalse($plugin->isSwitchableTheme());
    }

    public function test_functional_plugin_preserves_the_selected_and_forced_theme(): void
    {
        $theme = new class implements \App\Contracts\Plugins\HasTheme {
            public function getId(): string { return 'fixture-theme'; }
            public function register(Panel $panel): void {}
            public function boot(Panel $panel): void {}
            public function getThemeColors(): array { return []; }
            public function getThemeFont(): ?string { return null; }
            public function getThemeViteEntry(): string|array|null { return null; }
            public function getThemeRenderHooks(): array { return []; }
        };
        $panel = Panel::make()->id('server')->font('Fixture Font')->plugins([$theme]);
        Filament::setCurrentPanel($panel);
        config(['panel.filament.default-theme' => 'fixture-theme', 'panel.filament.force-theme' => false]);
        $colors = $panel->getColors();
        $panel->plugin(new HytaleModManagerPlugin());
        app(ThemeService::class)->registerThemes($panel);
        $this->assertSame('Fixture Font', $panel->getFontFamily());
        $this->assertSame($colors, $panel->getColors());
        $this->assertSame('fixture-theme', app(ThemeService::class)->getActiveThemeId());
        $this->assertNotInstanceOf(\App\Contracts\Plugins\HasTheme::class, $panel->getPlugin('hytale-mod-manager'));
        config(['panel.filament.force-theme' => true]);
        $this->assertSame('fixture-theme', app(ThemeService::class)->getActiveThemeId());
        $this->assertFalse(app(ThemeService::class)->canChooseTheme());
        config(['panel.filament.default-theme' => 'none']);
        $this->assertNull(app(ThemeService::class)->getActiveThemeId());
        $this->assertContains(\HytaleTools\HytaleModManager\Filament\Server\Pages\Mods::class, $panel->getPages());
    }

    public function test_unreachable_wings_uses_rc4_nullable_details_and_fails_closed(): void
    {
        $server = $this->serverFixture();
        Http::fake(['*' => Http::failedConnection()]);
        $this->expectExceptionMessage('server_unavailable');
        app(WingsFiles::class)->details($server);
    }

    public function test_real_rc4_wings_repository_preserves_offline_state_and_stop_request(): void
    {
        $server = $this->serverFixture();
        Http::fake(['*' => Http::response(['state' => 'offline'], 200, [
            'User-Agent' => 'Pelican Wings/v1.0.0 (id:'.$server->node->daemon_token_id.')',
        ])]);
        $adapter = app(WingsFiles::class);
        $this->assertSame('offline', $adapter->details($server)['state']);
        $adapter->stop($server);
        Http::assertSent(fn ($request) => $request->method() === 'POST'
            && str_ends_with($request->url(), '/api/servers/'.$server->uuid.'/power')
            && $request['action'] === 'stop');
    }
}
