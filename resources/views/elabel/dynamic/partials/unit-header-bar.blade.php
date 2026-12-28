@php
    $headerUser = auth()->user();
    $headerUnitContext = app(\App\Services\Elabel\Dynamic\ArchiveUnitContext::class);
    $headerAccessibleUnits = $headerUser ? $headerUnitContext->accessibleUnits($headerUser, operationalOnly: true) : collect();
    $headerActiveUnit = request()->attributes->get('archive_unit');
    if (! $headerActiveUnit && $headerUser) {
        $headerActiveUnit = $headerUnitContext->resolveActiveUnit(request(), $headerUser, operationalOnly: true);
    }
    $headerReselectRequired = $headerUser ? $headerUnitContext->isReselectRequired(request(), $headerUser) : false;
    $showUnitSwitcher = $headerAccessibleUnits->count() > 1
        || ($headerAccessibleUnits->count() === 1 && ($headerReselectRequired || ! $headerActiveUnit));
    $headerHomeUrl = ($headerUser && $headerUser->role === \App\Enums\UserRole::ADMIN_ARSIP)
        ? route('elabel.dashboard')
        : route('elabel.dynamic.dashboard');
@endphp

@if($headerAccessibleUnits->isNotEmpty())
<div class="container-fluid pt-2 pb-0 arsip-bidang-scope" data-arsip-unit-header="1">
    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 bg-body border rounded-3 px-3 py-2 shadow-sm small">
        <div class="d-flex flex-wrap align-items-center gap-2 min-w-0 flex-grow-1">
            <a href="{{ $headerHomeUrl }}" class="btn btn-sm btn-outline-secondary text-nowrap flex-shrink-0" data-arsip-home-link="1">
                <i class="bi bi-house-door me-1" aria-hidden="true"></i>Beranda Arsip Bidang
            </a>
            <span class="text-body-tertiary d-none d-sm-inline" aria-hidden="true">|</span>
            <i class="bi bi-diagram-3-fill text-primary flex-shrink-0" aria-hidden="true"></i>
            <span class="text-secondary text-nowrap">Unit Arsip Aktif:</span>
            @if($headerActiveUnit)
                <strong class="text-navy text-break">{{ $headerActiveUnit->kode }} — {{ $headerActiveUnit->nama }}</strong>
            @else
                <span class="text-warning-emphasis fw-semibold">Belum dipilih</span>
            @endif
        </div>

        @if($showUnitSwitcher)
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
                <button type="submit"
                        id="headerArchiveUnitSubmit"
                        class="btn btn-sm btn-outline-primary text-nowrap"
                        @disabled($headerActiveUnit !== null)>
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Ganti Unit
                </button>
            </form>
        @endif
    </div>
</div>

@if($showUnitSwitcher)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const switcherForm = document.querySelector('.js-arsip-unit-switcher-form');
    if (!switcherForm) return;

    const select = switcherForm.querySelector('select[name="unit_id"]');
    const submitBtn = switcherForm.querySelector('button[type="submit"]');
    const currentId = switcherForm.dataset.currentUnitId || '';

    const updateSubmitState = function () {
        if (!select || !submitBtn) return;
        const isUnchangedOrEmpty = !select.value || (currentId !== '' && select.value === currentId);
        submitBtn.disabled = isUnchangedOrEmpty;
    };
    updateSubmitState();
    if (select) {
        select.addEventListener('change', updateSubmitState);
        select.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter' && (!select.value || (currentId !== '' && select.value === currentId))) {
                ev.preventDefault();
                updateSubmitState();
            }
        });
    }

    const dirtyForms = new Set();
    const inFlightForms = new Set();

    const trackableForms = Array.from(document.querySelectorAll('main form')).filter(function (f) {
        if (f === switcherForm) return false;
        const method = (f.getAttribute('method') || 'GET').toUpperCase();
        return method !== 'GET';
    });
    const trackableSet = new Set(trackableForms);

    const resolveTrackedForm = function (ev) {
        const candidate = (ev.detail && ev.detail.form) ? ev.detail.form : ev.target;
        if (!candidate || candidate === switcherForm) return null;
        if (trackableSet.has(candidate)) return candidate;
        if (candidate.tagName === 'FORM' && candidate.closest('main')) {
            const method = (candidate.getAttribute('method') || 'GET').toUpperCase();
            if (method !== 'GET') {
                trackableSet.add(candidate);
                return candidate;
            }
        }
        return null;
    };

    trackableForms.forEach(function (f) {
        const markDirty = function () { dirtyForms.add(f); };
        f.addEventListener('input', markDirty);
        f.addEventListener('change', markDirty);
        f.addEventListener('reset', function () {
            dirtyForms.delete(f);
            inFlightForms.delete(f);
        });
    });

    document.addEventListener('arsip:form-dirty', function (ev) {
        const form = resolveTrackedForm(ev);
        if (form) dirtyForms.add(form);
    });

    document.addEventListener('arsip:form-submitting', function (ev) {
        const form = resolveTrackedForm(ev);
        if (form) {
            dirtyForms.add(form);
            inFlightForms.add(form);
        }
    });

    document.addEventListener('arsip:form-submit-failed', function (ev) {
        const form = resolveTrackedForm(ev);
        if (form) {
            inFlightForms.delete(form);
            dirtyForms.add(form);
        }
    });

    document.addEventListener('arsip:form-clean', function (ev) {
        const form = resolveTrackedForm(ev);
        if (form) {
            inFlightForms.delete(form);
            dirtyForms.delete(form);
        }
    });

    window.addEventListener('submit', function (ev) {
        const form = resolveTrackedForm(ev);
        if (!form) return;
        if (form.dataset.arsipAsyncForm === '1') return;
        if (!ev.defaultPrevented) {
            dirtyForms.delete(form);
        }
    });

    switcherForm.addEventListener('submit', function (e) {
        if (!select || !select.value || (currentId !== '' && select.value === currentId)) {
            e.preventDefault();
            updateSubmitState();
            return;
        }
        if (inFlightForms.size > 0 || dirtyForms.size > 0) {
            const message = inFlightForms.size > 0
                ? 'Unggahan atau pengiriman formulir sedang berlangsung. Yakin ingin berganti unit pengelola arsip?'
                : 'Ada perubahan formulir yang belum disimpan. Yakin ingin berganti unit pengelola arsip?';
            const ok = window.confirm(message);
            if (!ok) {
                e.preventDefault();
                if (currentId !== '') {
                    select.value = currentId;
                }
                updateSubmitState();
            }
        }
    });
});
</script>
@endif
@endif
