{{-- Menu ponsel dan menu horizontal memerlukan JavaScript. Gunakan tujuan dari submenu yang sama. --}}
@php
    $settingsLinks = app(\App\Services\Elabel\ArchiveNavigation::class)
        ->groups(request(), [], $unit->id ?? null)['settings']['links'] ?? [];
@endphp
@if(count($settingsLinks) > 1)
    <noscript>
        <details class="mb-3">
            <summary>Pengaturan arsip lainnya</summary>
            <nav aria-label="Pengaturan arsip lainnya" class="d-flex flex-column gap-2 mt-2">
                @foreach($settingsLinks as $link)
                    @unless($link['active'])
                        <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                    @endunless
                @endforeach
            </nav>
        </details>
    </noscript>
@endif
