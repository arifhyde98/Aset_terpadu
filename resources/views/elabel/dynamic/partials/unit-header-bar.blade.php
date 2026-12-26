@php
    $headerUser = auth()->user();
    $headerUnitContext = app(\App\Services\Elabel\Dynamic\ArchiveUnitContext::class);
    $headerAccessibleUnits = $headerUser ? $headerUnitContext->accessibleUnits($headerUser) : collect();
    $headerActiveUnit = request()->attributes->get('archive_unit');
    if (! $headerActiveUnit && $headerAccessibleUnits->count() === 1) {
        $headerActiveUnit = $headerAccessibleUnits->first();
    }
@endphp

@if($headerAccessibleUnits->isNotEmpty())
<div class="container-fluid pt-2 pb-0 arsip-bidang-scope" data-arsip-unit-header="1">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 bg-body border rounded-3 px-3 py-2 shadow-sm small">
        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0 flex-grow-1">
            <i class="bi bi-diagram-3-fill text-primary flex-shrink-0" aria-hidden="true"></i>
            <span class="text-secondary text-nowrap">Unit Arsip Aktif:</span>
            @if($headerActiveUnit)
                <strong class="text-navy text-break">{{ $headerActiveUnit->kode }} — {{ $headerActiveUnit->nama }}</strong>
            @else
                <span class="text-warning-emphasis fw-semibold">Belum dipilih</span>
            @endif
        </div>

        @if($headerAccessibleUnits->count() > 1)
            <form method="POST"
                  action="{{ route('elabel.dynamic.active-unit') }}"
                  class="d-flex flex-wrap align-items-center gap-2 js-arsip-unit-switcher-form w-100 w-md-auto"
                  style="max-width: 380px;"
                  data-current-unit-id="{{ $headerActiveUnit?->id ?? '' }}">
                @csrf
                <label for="headerArchiveUnitSelect" class="visually-hidden">Pilih Unit Pengelola Arsip Aktif</label>
                <select id="headerArchiveUnitSelect" name="unit_id" class="form-select form-select-sm flex-grow-1" style="min-width: 0;">
                    @if(! $headerActiveUnit)
                        <option value="">-- Pilih Unit Pengelola --</option>
                    @endif
                    @foreach($headerAccessibleUnits as $u)
                        <option value="{{ $u->id }}" @selected($headerActiveUnit && (int) $headerActiveUnit->id === (int) $u->id)>
                            {{ $u->kode }} — {{ $u->nama }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap">
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Ganti Unit
                </button>
            </form>
        @endif
    </div>
</div>

@if($headerAccessibleUnits->count() > 1)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const switcherForm = document.querySelector('.js-arsip-unit-switcher-form');
    if (!switcherForm) return;

    let hasUnsavedChanges = false;

    const trackableForms = Array.from(document.querySelectorAll('main form')).filter(function (f) {
        if (f === switcherForm) return false;
        const method = (f.getAttribute('method') || 'GET').toUpperCase();
        return method !== 'GET';
    });

    trackableForms.forEach(function (f) {
        const markDirty = function () { hasUnsavedChanges = true; };
        f.addEventListener('input', markDirty);
        f.addEventListener('change', markDirty);
        f.addEventListener('submit', function () { hasUnsavedChanges = false; });
    });

    switcherForm.addEventListener('submit', function (e) {
        const select = switcherForm.querySelector('select[name="unit_id"]');
        const currentId = switcherForm.dataset.currentUnitId || '';
        if (select && select.value === currentId) {
            return;
        }
        if (hasUnsavedChanges) {
            const ok = window.confirm('Ada perubahan formulir yang belum disimpan. Yakin ingin berganti unit pengelola arsip?');
            if (!ok) {
                e.preventDefault();
                if (select && currentId) {
                    select.value = currentId;
                }
            }
        }
    });
});
</script>
@endif
@endif
