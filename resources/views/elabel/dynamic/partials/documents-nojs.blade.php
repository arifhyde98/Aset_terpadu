{{-- Submenu ponsel dan horizontal membutuhkan JS. Pakai daftar tujuan yang sama. --}}
<noscript>
    <details class="mb-3">
        <summary>Menu Dokumen Arsip</summary>
        <nav aria-label="Dokumen Arsip" class="d-flex flex-column gap-2 mt-2">
            @foreach(app(\App\Services\Elabel\ArchiveNavigation::class)->groups(request(), [], $unit->id)['catalog']['links'] ?? [] as $link)
                @unless($link['active'])
                    <a href="{{ $link['url'] }}">{{ $link['label'] }}</a>
                @endunless
            @endforeach
        </nav>
    </details>
</noscript>
