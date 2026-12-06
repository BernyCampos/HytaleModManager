<x-filament-panels::page>
    @php
        $url = fn ($value) => \HytaleTools\HytaleModManager\Domain\Paths::publicUrl($value, ['www.curseforge.com', 'curseforge.com']);
        $image = fn ($value) => \HytaleTools\HytaleModManager\Domain\Paths::publicUrl($value, ['media.forgecdn.net']);
        $tracked = $rows->keyBy('mod_id');
        $installed = $rows->filter(fn ($row) => ($fileHealth[$row->id] ?? 'unknown') === 'present')->keyBy('mod_id');
        $missing = $rows->filter(fn ($row) => ($fileHealth[$row->id] ?? 'unknown') === 'missing');
    @endphp
    <div class="hmm">
        @include('hytale-mod-manager::styles')
        <div class="hmm-hero">
            <div><span class="hmm-eyebrow">CURSEFORGE · HYTALE</span><h2>{{ $t('headline') }}</h2><p>{{ $t('intro') }}</p></div>
            <div class="hmm-actions"><x-filament::badge color="gray">{{ $t('server_version') }}: {{ $serverVersion ?? '—' }}</x-filament::badge><x-filament::button color="gray" size="sm" wire:click="$refresh" wire:loading.attr="disabled">{{ $t('refresh') }}</x-filament::button></div>
        </div>
        <nav class="hmm-tabs" aria-label="{{ $t('navigation') }}">
            @foreach (['discover', 'installed', 'updates', 'history'] as $item)
                <button type="button" wire:click="changeTab('{{ $item }}')" @class(['hmm-tab', 'hmm-active' => $tab === $item]) aria-current="{{ $tab === $item ? 'page' : 'false' }}">{{ $t($item) }}@if ($item === 'installed') <span>{{ $installed->count() }}</span>@endif</button>
            @endforeach
        </nav>
        @if ($error)<div class="hmm-notice" role="alert">{{ $error }}</div>@endif
        <div wire:loading.delay class="hmm-loading" role="status">{{ $t('loading') }}<div class="hmm-skeleton"></div></div>
        @if ($tab === 'discover')
            <form class="hmm-filters" wire:submit.prevent="$refresh">
                <label class="hmm-search">{{ $t('search') }}<input type="search" wire:model.live.debounce.500ms="search" maxlength="200" placeholder="{{ $t('search_placeholder') }}"></label>
                <label>{{ $t('category') }}<select wire:model.live="category"><option value="0">{{ $t('all_categories') }}</option>@foreach ($categories as $item)<option value="{{ $item['id'] }}">{{ $item['name'] }}</option>@endforeach</select></label>
                <label>{{ $t('game_version') }}<select wire:model.live="gameVersion"><option value="">{{ $t('all_versions') }}</option>@foreach ($versions as $version)<option value="{{ $version }}">{{ $version }}</option>@endforeach</select></label>
                <label>{{ $t('sort') }}<select wire:model.live="sort">@foreach ([2 => 'popular', 1 => 'featured', 6 => 'downloads', 3 => 'updated', 4 => 'name'] as $key => $label)<option value="{{ $key }}">{{ $t($label) }}</option>@endforeach</select></label>
            </form>
            <div class="hmm-section-head"><h3>{{ $t('discover') }}</h3><span>{{ number_format($total) }} {{ $t('results') }}</span></div>
            <div class="hmm-grid">
                @forelse ($catalog as $mod)
                    <article class="hmm-card" wire:key="mod-{{ $mod['id'] }}">
                        <div class="hmm-card-head">
                            @if ($src = $image($mod['logo']['thumbnailUrl'] ?? null))<img src="{{ $src }}" alt="" loading="lazy" referrerpolicy="no-referrer">@else<div class="hmm-icon">H</div>@endif
                            <div><h3>{{ $mod['name'] }}</h3><p>{{ implode(', ', array_column($mod['authors'] ?? [], 'name')) }}</p></div>
                        </div>
                        <p class="hmm-summary">{{ $mod['summary'] ?? '' }}</p>
                        <div class="hmm-tags">@foreach (array_slice($mod['categories'] ?? [], 0, 3) as $item)<span>{{ $item['name'] }}</span>@endforeach</div>
                        <div class="hmm-meta"><span>{{ number_format($mod['downloadCount'] ?? 0) }} {{ $t('downloads') }}</span><span>{{ substr($mod['dateModified'] ?? '', 0, 10) }}</span></div>
                        <div class="hmm-meta"><x-filament::badge :color="$installed->has($mod['id']) ? 'success' : 'gray'">{{ $installed->has($mod['id']) ? ($installed[$mod['id']]->available ? $t('update_available') : $t('installed')) : ($tracked->has($mod['id']) ? $t(($fileHealth[$tracked[$mod['id']]->id] ?? 'unknown') === 'missing' ? 'file_missing' : 'file_unverified') : $t('available')) }}</x-filament::badge><span>{{ $t('verify_on_install') }}</span></div>
                        <div class="hmm-actions"><x-filament::button color="gray" wire:click="showDetails({{ $mod['id'] }})">{{ $t('details') }}</x-filament::button>@if ($canManage)<x-filament::button wire:click="prepareInstall({{ $mod['id'] }})" wire:loading.attr="disabled">{{ $t('install') }}</x-filament::button>@endif</div>
                    </article>
                @empty
                    <div class="hmm-empty"><h3>{{ $t('no_results') }}</h3><p>{{ $t('no_results_help') }}</p></div>
                @endforelse
            </div>
            <div class="hmm-pagination"><x-filament::button color="gray" wire:click="nextPage(-1)" :disabled="$page <= 1">{{ $t('previous') }}</x-filament::button><span>{{ $t('page') }} {{ $page }}</span><x-filament::button color="gray" wire:click="nextPage(1)" :disabled="$page * 24 >= $total">{{ $t('next') }}</x-filament::button></div>
        @elseif (in_array($tab, ['installed', 'updates']))
            <div class="hmm-section-head"><div><h3>{{ $t($tab) }}</h3><p>{{ $t('managed_help') }}</p></div><div class="hmm-actions"><x-filament::button color="gray" wire:click="checkUpdates">{{ $t('check_updates') }}</x-filament::button>@if ($tab === 'updates' && $canManage)<x-filament::button wire:click="prepareAllUpdates">{{ $t('update_all') }}</x-filament::button>@endif</div></div>
            @if ($checkStatus)<p class="hmm-muted">{{ $checkStatus === 'checked' ? $t('checked') : $t('errors.'.$checkStatus) }}</p>@endif
            @if ($canManage)<div class="hmm-actions hmm-bulk"><span>{{ $t('selected') }}: {{ count($selected) }}/20</span>@foreach (['update', 'enable', 'disable', 'remove'] as $action)<x-filament::button color="gray" wire:click="prepareManaged('{{ $action }}')" :disabled="count($selected) === 0">{{ $t($action) }}</x-filament::button>@endforeach</div>@endif
            <div class="hmm-table-wrap"><table class="hmm-table"><thead><tr><th>{{ $t('select') }}</th><th>{{ $t('name') }}</th><th>{{ $t('version') }}</th><th>{{ $t('status') }}</th><th>{{ $t('actions') }}</th></tr></thead><tbody>
                @forelse ($rows->filter(fn ($row) => ($fileHealth[$row->id] ?? 'unknown') !== 'missing' && ($tab !== 'updates' || $row->available)) as $row)
                    <tr wire:key="installed-{{ $row->id }}"><td>@if ($canManage)<input type="checkbox" wire:model.live="selected" value="{{ $row->id }}" aria-label="{{ $t('select') }} {{ $row->metadata['name'] }}">@endif</td><td><strong>{{ $row->metadata['name'] }}</strong><small>{{ strtoupper($row->metadata['type']) }} · {{ number_format($row->size / 1048576, 2) }} MiB</small><small>{{ $row->created_at->format('Y-m-d') }}</small></td><td>{{ $row->metadata['version'] }}<small>{{ $t('available') }}: {{ $row->available['displayName'] ?? '—' }}</small></td><td>@if (($fileHealth[$row->id] ?? 'unknown') === 'missing')<x-filament::badge color="warning">{{ $t('file_missing') }}</x-filament::badge><small>{{ $t('file_missing_help') }}</small>@elseif (($fileHealth[$row->id] ?? 'unknown') === 'unknown')<x-filament::badge color="gray">{{ $t('file_unverified') }}</x-filament::badge>@else<x-filament::badge :color="$row->enabled ? 'success' : 'gray'">{{ $t($row->enabled ? 'enabled' : 'disabled') }}</x-filament::badge>@endif<small>{{ $t('managed') }}</small></td><td><div class="hmm-actions">
                        @if ($canManage)
                            @if ($row->available)<x-filament::button size="xs" wire:click="prepareManaged('update', {{ $row->id }})">{{ $t('update') }}</x-filament::button>@endif
                            <x-filament::button size="xs" color="gray" wire:click="prepareManaged('{{ $row->enabled ? 'disable' : 'enable' }}', {{ $row->id }})">{{ $t($row->enabled ? 'disable' : 'enable') }}</x-filament::button>
                            <x-filament::button size="xs" color="gray" wire:click="prepareManaged('reinstall', {{ $row->id }})">{{ $t('reinstall') }}</x-filament::button>
                            <x-filament::button size="xs" color="danger" wire:click="prepareManaged('remove', {{ $row->id }})">{{ $t('remove') }}</x-filament::button>
                        @endif
                        <x-filament::button size="xs" color="gray" wire:click="showDetails({{ $row->mod_id }})">{{ $t('versions') }}</x-filament::button>
                        @if ($href = $url($row->metadata['url'] ?? null))<a href="{{ $href }}" target="_blank" rel="noopener noreferrer">CurseForge ↗</a>@endif
                    </div></td></tr>
                @empty<tr><td colspan="5" class="hmm-empty">{{ $t('no_installed') }}</td></tr>@endforelse
            </tbody></table></div>
            @if ($tab === 'installed')
                @if ($missing->isNotEmpty())
                    <section class="hmm-panel">
                        <h3>{{ $t('missing_files') }} · {{ $missing->count() }}</h3>
                        <p>{{ $t('missing_files_help') }}</p>
                        @foreach ($missing as $row)
                            <div class="hmm-section-head" wire:key="missing-{{ $row->id }}">
                                <div><strong>{{ $row->metadata['name'] }}</strong><small>{{ basename($row->path) }}</small></div>
                                @if ($canManage)<div class="hmm-actions">
                                    <x-filament::button size="xs" wire:click="prepareManaged('reinstall', {{ $row->id }})">{{ $t('restore') }}</x-filament::button>
                                    <x-filament::button size="xs" color="gray" wire:click="prepareManaged('forget', {{ $row->id }})">{{ $t('forget') }}</x-filament::button>
                                </div>@endif
                            </div>
                        @endforeach
                    </section>
                @endif
                <section class="hmm-panel"><div class="hmm-section-head"><div><h3>{{ $t('unmanaged') }}</h3><p>{{ $t('unmanaged_help') }}</p></div><x-filament::button color="gray" wire:click="scan">{{ $t('scan') }}</x-filament::button></div>
                    @if ($scanError)<p>{{ $scanError }}</p>@endif
                    @foreach ($unmanaged as $entry)<p>{{ $entry['name'] }} · {{ number_format($entry['size'] / 1048576, 2) }} MiB</p>@endforeach
                    @if ($canManage)<form wire:submit="prepareAdoption" class="hmm-filters"><label>{{ $t('filename') }}<input wire:model="manualName" required></label><label>{{ $t('project_id') }}<input type="number" min="1" wire:model="manualProject" required></label><label>{{ $t('file_id') }}<input type="number" min="1" wire:model="manualFile" required></label><x-filament::button type="submit">{{ $t('verify_link') }}</x-filament::button></form>@endif
                </section>
            @endif
        @elseif ($tab === 'history')
            <div class="hmm-section-head"><div><h3>{{ $t('history') }}</h3><span>{{ $t('history_help') }}</span></div><x-filament::button color="gray" icon="tabler-trash" wire:click="mountAction('clearHistory')" :disabled="!$canManage" :title="$canManage ? $t('clear_history') : $t('history_permission_help')">{{ $t('clear_history') }}</x-filament::button></div>
            <div class="hmm-table-wrap"><table class="hmm-table"><thead><tr><th>ID</th><th>{{ $t('action') }}</th><th>{{ $t('status') }}</th><th>{{ $t('date') }}</th><th>{{ $t('result') }}</th></tr></thead><tbody>
                @forelse ($history as $operation)<tr><td>#{{ $operation->id }}</td><td>{{ $t($operation->action) }}</td><td><x-filament::badge :color="match($operation->status) { 'installed' => 'success', 'failed', 'recovery_required' => 'danger', default => 'warning' }">{{ $t('states.'.$operation->status) }}</x-filament::badge></td><td>{{ $operation->created_at->format('Y-m-d H:i') }}</td><td>{{ $operation->error_code ? $t('errors.'.$operation->error_code) : '—' }}
                    @if ($operation->status === 'queued' && !$operation->started_at && $operation->created_at->lte(now()->subMinutes(2)))
                        <p>{{ $t('queue_waiting_help') }}</p>
                    @endif
                    <small>{{ implode(', ', array_map(fn ($node) => $node['project']['name'] ?? $node['installation']['metadata']['name'], $operation->plan['nodes'])) }}</small></td></tr>@empty<tr><td colspan="5" class="hmm-empty">{{ $t('no_history') }}</td></tr>@endforelse
            </tbody></table></div>
            <div class="hmm-pagination"><x-filament::button color="gray" wire:click="historyMove(-1)" :disabled="$historyPage <= 1">{{ $t('previous') }}</x-filament::button><span>{{ $t('page') }} {{ $historyPage }}</span><x-filament::button color="gray" wire:click="historyMove(1)" :disabled="$history->count() < 25">{{ $t('next') }}</x-filament::button></div>
        @endif
        <p class="hmm-footnote">{{ $t('code_warning') }}</p>
    </div>
    <x-filament::modal id="hmm-details" width="5xl">
        <x-slot name="heading">{{ $detail['project']['name'] ?? $t('details') }}</x-slot>
        @if ($detail)
            <div class="hmm hmm-detail">
                <p>{{ implode(', ', array_column($detail['project']['authors'] ?? [], 'name')) }} · {{ substr($detail['project']['dateModified'] ?? '', 0, 10) }}</p>
                @if ($href = $url($detail['project']['links']['websiteUrl'] ?? null))<a href="{{ $href }}" target="_blank" rel="noopener noreferrer">{{ $t('view_curseforge') }} ↗</a>@endif
                <div class="hmm-description">{{ $detail['description'] }}</div>
                <div class="hmm-shots">@foreach (array_slice($detail['project']['screenshots'] ?? [], 0, 8) as $shot)@if ($src = $image($shot['thumbnailUrl'] ?? null))<img src="{{ $src }}" alt="{{ $shot['title'] ?? '' }}" loading="lazy" referrerpolicy="no-referrer">@endif @endforeach</div>
                <label>{{ $t('select_version') }}<select wire:model.live="selectedFile"><option value="">{{ $t('select_version') }}</option>@foreach ($detail['files'] as $file)<option value="{{ $file['id'] }}" @disabled(!$file['compatible'])>{{ $file['displayName'] }} · {{ implode(', ', $file['gameVersions'] ?? []) }} · {{ $file['compatible'] ? $t('match_'.$file['compatibility_match']) : $t('eligibility_reasons.'.($file['eligibility_reason'] ?? 'invalid_response')) }}</option>@endforeach</select></label>
                @foreach ($detail['files'] as $file)
                    @if ((string) $file['id'] === $selectedFile)<p>{{ $file['fileName'] }} · {{ substr($file['fileDate'], 0, 10) }}</p><h4>{{ $t('dependencies') }}</h4>@forelse ($file['dependencies'] ?? [] as $dependency)<p>#{{ $dependency['modId'] }} · {{ $t('relations.'.($dependency['relationType'] ?? 0)) }}</p>@empty<p>{{ $t('none_declared') }}</p>@endforelse @endif
                @endforeach
                <div class="hmm-actions"><x-filament::button color="gray" wire:click="viewChangelog" :disabled="$selectedFile === ''">{{ $t('changelog') }}</x-filament::button>@if ($canManage)<x-filament::button wire:click="installSelected" :disabled="$selectedFile === ''">{{ $t('install_selected') }}</x-filament::button>@endif</div>
                @if (isset($detail['changelog']))<div class="hmm-description">{{ $detail['changelog'] }}</div>@endif
                <div class="hmm-pagination"><x-filament::button color="gray" wire:click="filePageMove(-1)" :disabled="$filePage <= 1">{{ $t('previous') }}</x-filament::button><span>{{ $t('page') }} {{ $filePage }}</span><x-filament::button color="gray" wire:click="filePageMove(1)" :disabled="count($detail['files']) < 50">{{ $t('next') }}</x-filament::button></div>
            </div>
        @endif
    </x-filament::modal>
    <x-filament::modal id="hmm-confirm" width="2xl">
        <x-slot name="heading">{{ $preview ? $t('confirm_titles.'.$preview['action']) : $t('confirm_title') }}</x-slot>
        @if ($preview)
            <div class="hmm hmm-confirm">
                <p>{{ $t('confirm_descriptions.'.$preview['action']) }}</p>
                <ul class="hmm-plan">
                    @foreach ($preview['items'] as $item)
                        <li><strong>{{ $item['name'] }}</strong><small>{{ $item['version'] }}</small></li>
                    @endforeach
                </ul>
                @if (($preview['server_state'] ?? '') === 'offline')
                    <div class="hmm-confirm-status"><x-filament::badge color="success">{{ $t('server_offline') }}</x-filament::badge><span>{{ $t('start_after_changes') }}</span></div>
                @else
                    @if ($preview['can_stop'] ?? false)<label class="hmm-check"><input type="checkbox" wire:model.live="stopApproved">{{ $t('stop_consent') }}</label><p>{{ $t('stop_help') }}</p>@else<p>{{ $t('stop_required') }}</p>@endif
                @endif
                <details>
                    <summary>{{ $t('operation_details') }}</summary>
                    <p>{{ $t('compatibility_help') }}</p>
                    <p>{{ $t('code_warning') }}</p>
                    <p>{{ $t('backup_help') }}</p>
                    <ul>@foreach ($preview['items'] as $item)<li>{{ $item['name'] }} · #{{ $item['id'] }} @if (!empty($item['compatibility_match'])) · {{ $t('match_'.$item['compatibility_match']) }} @endif</li>@endforeach</ul>
                </details>
            </div>
        @endif
        <x-slot name="footer"><x-filament::button :color="in_array($preview['action'] ?? '', ['remove', 'forget']) ? 'danger' : 'primary'" :disabled="$preview && ($preview['server_state'] ?? '') !== 'offline' && !$stopApproved" wire:click="confirmOperation" wire:loading.attr="disabled">{{ $t($preview['action'] ?? 'confirm_queue') }}</x-filament::button><x-filament::button color="gray" x-on:click="$dispatch('close-modal', {id: 'hmm-confirm'})">{{ $t('cancel') }}</x-filament::button></x-slot>
    </x-filament::modal>
</x-filament-panels::page>
