<?php

namespace HytaleTools\HytaleModManager\Tests;

use App\Models\Subuser;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Panel;
use HytaleTools\HytaleModManager\Filament\Server\Pages\Mods;
use HytaleTools\HytaleModManager\Models\Operation;
use Livewire\Livewire;

class QueueHistoryPageTest extends TestCase
{
    public function test_waiting_hint_is_limited_to_old_unstarted_queued_rows(): void
    {
        $this->freezeTime();
        $server = $this->serverFixture();
        $this->fakeFiles();
        $this->apiFixture([], []);
        $this->actingAs(User::findOrFail($server->owner_id));
        Filament::setCurrentPanel(Panel::make()->id('server'));
        Filament::setTenant($server, isQuiet: true);
        $base = ['server_id' => $server->id, 'user_id' => $server->owner_id, 'action' => 'install', 'plan' => ['nodes' => []], 'journal' => []];
        $old = Operation::create($base + ['status' => 'queued', 'created_at' => now()->subMinutes(2)]);
        $fresh = Operation::create($base + ['status' => 'queued', 'created_at' => now()->subSeconds(119)]);
        $finished = Operation::create($base + ['status' => 'installed', 'created_at' => now()->subMinutes(5), 'finished_at' => now()]);
        $started = Operation::create($base + ['status' => 'downloading', 'created_at' => now()->subMinutes(5), 'started_at' => now()->subMinute()]);
        $page = Livewire::test(Mods::class)->set('tab', 'history');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $xpath = new \DOMXPath($document);
        $hint = 'No worker progress recorded for at least two minutes.';
        foreach ([$old, $fresh, $finished, $started] as $row) {
            $nodes = $xpath->query('//tr[td[1]="#'.$row->id.'"]');
            $this->assertCount(1, $nodes);
            $this->assertSame($row->id === $old->id, str_contains($nodes->item(0)->textContent, $hint));
        }
        $this->assertSame('queued', $old->fresh()->status);
        $this->assertStringNotContainsString('wire:poll', $page->html());
    }

    public function test_read_only_user_sees_waiting_guidance_without_new_mutation_permissions(): void
    {
        $server = $this->serverFixture();
        $this->fakeFiles();
        $this->apiFixture([], []);
        $reader = User::factory()->create();
        Subuser::create(['server_id' => $server->id, 'user_id' => $reader->id, 'permissions' => ['hytale-mods.read']]);
        $this->actingAs($reader);
        Filament::setCurrentPanel(Panel::make()->id('server'));
        Filament::setTenant($server, isQuiet: true);
        Operation::create(['server_id' => $server->id, 'user_id' => $server->owner_id, 'action' => 'install',
            'status' => 'queued', 'plan' => ['nodes' => []], 'journal' => [], 'created_at' => now()->subMinutes(3)]);
        $page = Livewire::test(Mods::class)->set('tab', 'history')->assertSee('No worker progress recorded');
        $document = new \DOMDocument();
        @$document->loadHTML('<?xml encoding="UTF-8">'.$page->html());
        $buttons = (new \DOMXPath($document))->query('//button[@*[name()="wire:click"]="mountAction(\'clearHistory\')"]');
        $this->assertCount(1, $buttons);
        $this->assertTrue($buttons->item(0)->hasAttribute('disabled'));
    }
}
