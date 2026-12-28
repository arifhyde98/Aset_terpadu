@php
    $localNavData = app(\App\Services\Elabel\ArchiveLocalNavigation::class)->forSection(
        $section ?? '',
        request(),
        $unitId ?? ($unit->id ?? null),
        $context ?? []
    );
    $localTabs = $localNavData['tabs'] ?? [];
    $tabCount = count($localTabs);
    $useMobileDrawer = $tabCount > 2 || in_array($section, ['settings', 'retention', 'dossiers'], true);
    $activeTab = null;
    foreach ($localTabs as $t) {
        if (! empty($t['active'])) {
            $activeTab = $t;
            break;
        }
    }
    $activeTab ??= $localTabs[0] ?? null;
    $toggleId = 'arsipLocalNavToggle-'.preg_replace('/[^a-zA-Z0-9_-]/', '-', (string) ($section ?? 'nav'));
@endphp

@if($tabCount > 1)
<nav aria-label="{{ $localNavData['label'] }}" class="mb-2 mb-md-3 arsip-local-nav" data-arsip-local-nav="{{ $section }}">
    @if($useMobileDrawer)
        <input type="checkbox"
               id="{{ $toggleId }}"
               class="visually-hidden d-md-none arsip-local-nav-toggle-input"
               aria-label="Buka atau tutup {{ $localNavData['label'] }}">
        <label for="{{ $toggleId }}" class="arsip-local-nav-toggle-btn d-md-none">
            <span class="d-inline-flex align-items-center gap-2 min-w-0">
                @if(! empty($activeTab['icon']))
                    <i class="bi {{ $activeTab['icon'] }} text-primary flex-shrink-0" aria-hidden="true"></i>
                @endif
                <span class="fw-semibold text-truncate">{{ $activeTab['label'] ?? 'Menu Bagian' }}</span>
                <span class="badge bg-body-secondary text-body-secondary flex-shrink-0">{{ $tabCount }}</span>
            </span>
            <i class="bi bi-chevron-down arsip-local-nav-chevron flex-shrink-0" aria-hidden="true"></i>
        </label>
    @endif

    <ul class="nav nav-tabs arsip-local-nav-tabs {{ $useMobileDrawer ? 'arsip-local-nav-collapsible' : 'flex-nowrap' }} gap-1 border-bottom">
        @foreach($localTabs as $tab)
            <li class="nav-item">
                <a class="nav-link py-2 px-3 small fw-semibold {{ $tab['active'] ? 'active' : 'text-body-secondary' }}"
                   href="{{ $tab['url'] }}"
                   @if($tab['active']) aria-current="page" @endif>
                    <i class="bi {{ $tab['icon'] }} me-1" aria-hidden="true"></i>{{ $tab['label'] }}
                </a>
            </li>
        @endforeach
    </ul>
</nav>
@endif
