@php
    $localNavData = app(\App\Services\Elabel\ArchiveLocalNavigation::class)->forSection(
        $section ?? '',
        request(),
        $unitId ?? ($unit->id ?? null),
        $context ?? []
    );
    $localTabs = $localNavData['tabs'] ?? [];
@endphp

@if(!empty($localTabs))
<nav aria-label="{{ $localNavData['label'] }}" class="mb-3" data-arsip-local-nav="{{ $section }}">
    <ul class="nav nav-tabs flex-wrap gap-1 border-bottom">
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
