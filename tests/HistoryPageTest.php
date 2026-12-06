<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use HytaleTools\HytaleModManager\Filament\Server\Pages\Mods;
use Livewire\Livewire;

class HistoryPageTest extends TestCase
{
    public function test_read_only_user_sees_a_disabled_clear_history_button(): void
    {
        $server = $this->serverFixture();
        $this->fakeFiles();
        $this->apiFixture([], []);
        $reader = User::factory()->create();
        \App\Models\Subuser::create(['server_id' => $server->id, 'user_id' => $reader->id, 'permissions' => ['hytale-mods.read']]);
        $this->actingAs($reader);
        Filament::setCurrentPanel(Panel::make()->id('server'));
        Filament::setTenant($server, isQuiet: true);
        $page = Livewire::test(Mods::class)->set('tab', 'history')->assertSee('Clear history');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $buttons = (new \DOMXPath($document))->query('//button[@*[name()="wire:click"]="mountAction(\'clearHistory\')"]');
        $this->assertCount(1, $buttons);
        $this->assertTrue($buttons->item(0)->hasAttribute('disabled'));
    }

    public function test_manager_can_see_the_clear_history_control(): void
    {
        $server = $this->serverFixture();
        $this->fakeFiles();
        $this->apiFixture([], []);
        $this->actingAs(User::findOrFail($server->owner_id));
        Filament::setCurrentPanel(Panel::make()->id('server'));
        Filament::setTenant($server, isQuiet: true);
        $entry = \HytaleTools\HytaleModManager\Models\Operation::create([
            'server_id' => $server->id, 'user_id' => $server->owner_id, 'action' => 'install',
            'status' => 'installed', 'plan' => ['nodes' => []], 'journal' => [], 'finished_at' => now(),
        ]);
        $page = Livewire::test(Mods::class)->set('tab', 'history')->assertSee('Clear history');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $buttons = (new \DOMXPath($document))->query('//button[@*[name()="wire:click"]="mountAction(\'clearHistory\')"]');
        $this->assertCount(1, $buttons);
        $this->assertFalse($buttons->item(0)->hasAttribute('disabled'));
        $page->call('mountAction', 'clearHistory')->assertSet('mountedActions.0.name', 'clearHistory');
        $this->assertSame('Clear installation history?', $page->instance()->getMountedAction()->getModalHeading());
        $this->assertNotNull($entry->fresh());
        $page->call('callMountedAction');
        $this->assertNull($entry->fresh());
    }
}
