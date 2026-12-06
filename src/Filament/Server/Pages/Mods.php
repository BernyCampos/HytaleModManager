<?php

namespace HytaleTools\HytaleModManager\Filament\Server\Pages;

use App\Models\Server;
use BackedEnum;
use Filament\Facades\Filament;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use HytaleTools\HytaleModManager\Contracts\ServerFiles;
use HytaleTools\HytaleModManager\Domain\Failure;
use HytaleTools\HytaleModManager\Jobs\CheckUpdates;
use HytaleTools\HytaleModManager\Models\Installation;
use HytaleTools\HytaleModManager\Models\Operation;
use HytaleTools\HytaleModManager\Services\CurseForge;
use HytaleTools\HytaleModManager\Services\Operations;
use HytaleTools\HytaleModManager\Services\Planner;
use HytaleTools\HytaleModManager\Services\ServerContext;
use HytaleTools\HytaleModManager\Services\Settings;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Locked;
use Throwable;

class Mods extends Page
{
    protected static string|BackedEnum|null $navigationIcon = 'tabler-puzzle';
    protected static ?string $slug = 'hytale-mods';
    protected static ?int $navigationSort = 8;
    protected string $view = 'hytale-mod-manager::mods';

    public string $tab = 'discover';
    public string $search = '';
    public int $category = 0;
    public string $gameVersion = '';
    public int $sort = 2;
    public int $page = 1;
    public int $historyPage = 1;
    public array $selected = [];
    public string $selectedFile = '';
    public string $manualName = '';
    public int $manualProject = 0;
    public int $manualFile = 0;
    public bool $stopApproved = false;
    #[Locked]
    public ?array $detail = null;
    #[Locked]
    public int $filePage = 1;
    #[Locked]
    public ?array $preview = null;
    #[Locked]
    public array $unmanaged = [];
    #[Locked]
    public ?string $scanError = null;

    public static function canAccess(): bool
    {
        try {
            $server = Filament::getTenant();
            if (!$server instanceof Server || !auth()->user()) {
                return false;
            }
            app(ServerContext::class)->authorize(auth()->user(), $server);
            return true;
        } catch (Throwable) {
            return false;
        }
    }

    public static function getNavigationLabel(): string
    {
        return trans('hytale-mod-manager::messages.title', [], 'en');
    }

    public function getTitle(): string
    {
        return static::getNavigationLabel();
    }

    public function mount(): void
    {
        $this->server();
    }

    private function server(string $ability = 'read'): Server
    {
        $server = Filament::getTenant();
        abort_unless($server instanceof Server && auth()->user(), 403);
        app(ServerContext::class)->authorize(auth()->user(), $server, $ability);
        return $server;
    }

    public function changeTab(string $tab): void
    {
        $this->server();
        abort_unless(in_array($tab, ['discover', 'installed', 'updates', 'history'], true), 422);
        $this->tab = $tab;
        $this->selected = [];
    }

    public function clearHistoryAction(): Action
    {
        return Action::make('clearHistory')->label($this->t('clear_history'))->color('danger')
            ->requiresConfirmation()->modalHeading($this->t('clear_history_title'))
            ->modalDescription($this->t('clear_history_help'))
            ->modalSubmitActionLabel($this->t('clear_history'))
            ->action(function () {
                $this->safe(function () {
                    $server = $this->server('manage');
                    $count = app(\HytaleTools\HytaleModManager\Services\History::class)->clear(auth()->user(), $server);
                    $this->historyPage = 1;
                    Notification::make()->title($this->t('history_cleared', ['count' => $count]))->success()->send();
                });
            });
    }

    public function updated(string $name): void
    {
        $this->server();
        if (in_array($name, ['search', 'category', 'gameVersion', 'sort'], true)) {
            $this->page = 1;
        }
    }

    public function nextPage(int $delta): void
    {
        $this->server();
        $this->page = min(416, max(1, $this->page + ($delta > 0 ? 1 : -1)));
    }

    public function historyMove(int $delta): void
    {
        $this->server();
        $this->historyPage = max(1, $this->historyPage + ($delta > 0 ? 1 : -1));
    }

    public function showDetails(int $modId, int $page = 1): void
    {
        $this->safe(function () use ($modId, $page) {
            $server = $this->server();
            $api = app(CurseForge::class);
            $context = app(ServerContext::class)->resolve($server);
            $files = $api->files($modId, $page);
            foreach ($files['data'] as &$file) {
                try {
                    app(Planner::class)->assertFile($file, $modId, $context['version']);
                    $file['compatible'] = true;
                    $file['compatibility_match'] = \HytaleTools\HytaleModManager\Domain\Compatibility::matchVersion($context['version'], $file['gameVersions'] ?? []);
                } catch (Failure $error) {
                    $file['compatible'] = false;
                    $file['eligibility_reason'] = $error->reason;
                }
            }
            unset($file);
            $this->detail = ['project' => $api->project($modId), 'description' => $api->description($modId), 'files' => $files['data']];
            $this->filePage = $page;
            $this->selectedFile = '';
            $this->dispatch('open-modal', id: 'hmm-details');
        });
    }

    public function filePageMove(int $delta): void
    {
        $this->server();
        if ($this->detail) {
            $this->showDetails($this->detail['project']['id'], min(200, max(1, $this->filePage + ($delta > 0 ? 1 : -1))));
        }
    }

    public function viewChangelog(): void
    {
        $this->safe(function () {
            $this->server();
            if ($this->detail && ctype_digit($this->selectedFile)) {
                $detail = $this->detail;
                $detail['changelog'] = app(CurseForge::class)->changelog($detail['project']['id'], (int) $this->selectedFile);
                $this->detail = $detail;
            }
        });
    }

    public function prepareInstall(int $modId, ?int $fileId = null): void
    {
        $this->prepare('install', [['mod_id' => $modId, 'file_id' => $fileId]]);
    }

    public function installSelected(): void
    {
        $this->server('manage');
        if ($this->detail && ctype_digit($this->selectedFile)) {
            $this->prepareInstall($this->detail['project']['id'], (int) $this->selectedFile);
        }
    }

    public function prepareManaged(string $action, ?int $id = null): void
    {
        $this->server('manage');
        $ids = $id ? [$id] : array_slice($this->selected, 0, 20);
        $this->prepare($action, array_map(fn ($value) => ['id' => (int) $value], $ids));
    }

    public function prepareAllUpdates(): void
    {
        $server = $this->server('manage');
        $targets = Installation::where('server_id', $server->id)->whereNotNull('available')->limit(20)->get()->map(fn ($row) => ['id' => $row->id, 'file_id' => $row->available['id']])->all();
        $this->prepare('update', $targets);
    }

    public function prepareAdoption(): void
    {
        $this->prepare('adopt', [['mod_id' => $this->manualProject, 'file_id' => $this->manualFile, 'name' => $this->manualName]]);
    }

    private function prepare(string $action, array $targets): void
    {
        $this->safe(function () use ($action, $targets) {
            $server = $this->server('manage');
            $this->preview = app(Operations::class)->prepare(auth()->user(), $server, $action, $targets);
            $this->preview['server_state'] = app(ServerFiles::class)->details($server)['state'] ?? 'unknown';
            $this->preview['can_stop'] = auth()->user()->can('control.stop', $server);
            $this->stopApproved = false;
            $this->dispatch('close-modal', id: 'hmm-details');
            $this->dispatch('open-modal', id: 'hmm-confirm');
        });
    }

    public function confirmOperation(): void
    {
        $this->safe(function () {
            $server = $this->server('manage');
            if (!$this->preview) {
                throw new Failure('plan_expired');
            }
            app(Operations::class)->confirm(auth()->user(), $server, $this->preview['token'], $this->stopApproved);
            $action = $this->preview['action'];
            $this->preview = null;
            $this->selected = [];
            $this->tab = 'history';
            $this->dispatch('close-modal', id: 'hmm-confirm');
            Notification::make()->title($this->t('queued_titles.'.$action))->body($this->t('queued_help'))->success()->send();
        });
    }

    public function checkUpdates(): void
    {
        $this->safe(function () {
            $server = $this->server();
            if (!Operations::supportsQueue()) {
                throw new Failure('queue_required');
            }
            CheckUpdates::dispatch($server->id);
            Notification::make()->title($this->t('queued'))->success()->send();
        });
    }

    public function scan(): void
    {
        $this->safe(function () {
            $server = $this->server();
            $context = app(ServerContext::class)->resolve($server);
            $managed = Installation::where('server_id', $server->id)->pluck('path')->all();
            $this->unmanaged = array_values(array_filter(app(ServerFiles::class)->listing($server, $context['mods']),
                fn ($entry) => ($entry['file'] ?? false) && !($entry['symlink'] ?? true)
                    && in_array(strtolower(pathinfo($entry['name'], PATHINFO_EXTENSION)), ['jar', 'zip'], true)
                    && !in_array($context['mods'].'/'.$entry['name'], $managed, true)));
            $this->scanError = $this->unmanaged ? null : $this->t('no_unmanaged');
        });
    }

    protected function getViewData(): array
    {
        $server = $this->server();
        $data = ['t' => fn ($key, $replace = []) => $this->t($key, $replace), 'error' => null, 'catalog' => [], 'total' => 0,
            'categories' => [], 'versions' => [], 'serverVersion' => null, 'canManage' => false, 'fileHealth' => [],
            'rows' => Installation::where('server_id', $server->id)->orderBy('id')->get(),
            'history' => Operation::where('server_id', $server->id)->latest('id')->offset((max(1, $this->historyPage) - 1) * 25)->limit(25)->get(),
            'checkStatus' => Cache::get('hmm:check-status:'.$server->id)];
        try {
            app(ServerContext::class)->authorize(auth()->user(), $server, 'manage');
            $data['canManage'] = true;
        } catch (Failure) {
            $data['canManage'] = false;
        }
        try {
            $data['serverVersion'] = app(ServerContext::class)->resolve($server)['version'];
            $data['fileHealth'] = app(\HytaleTools\HytaleModManager\Services\InstallationHealth::class)->inspect($server, $data['rows']);
            if ($this->tab === 'discover') {
                $api = app(CurseForge::class);
                $result = $api->search($this->search, $this->page, $this->category, $this->gameVersion, $this->sort);
                $data['catalog'] = $result['data'];
                $data['total'] = min($result['pagination']['totalCount'], 9984);
                $data['categories'] = $api->categories();
                $data['versions'] = $api->versions();
            }
        } catch (Throwable $error) {
            $data['error'] = $this->t('errors.'.($error instanceof Failure ? $error->reason : 'operation_failed'));
        }
        return $data;
    }

    private function safe(callable $action): void
    {
        try {
            $action();
        } catch (Throwable $error) {
            Notification::make()->title($this->t('errors.'.($error instanceof Failure ? $error->reason : 'operation_failed'), $error instanceof Failure ? $error->context : []))->danger()->send();
        }
    }

    private function t(string $key, array $replace = []): string
    {
        return trans('hytale-mod-manager::messages.'.$key, $replace, 'en');
    }
}
