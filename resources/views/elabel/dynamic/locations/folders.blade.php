@extends('layouts.app')

@section('content')
@php
    $preservedFolder = session('location_modal_preserve', []);
    $isFolderReopen = session('location_modal_reopen') === 'folders';
    $shouldAutoOpenFolderModal = $errors->any() || $isFolderReopen;
    $selectedBoxId = (string) old('archive_box_id', $isFolderReopen ? ($preservedFolder['archive_box_id'] ?? '') : '');
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-folder-fill me-2 text-primary" aria-hidden="true"></i>Manajemen Map</h4>
            @unless($unitHeaderShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        <button type="button"
                id="btnOpenCreateFolderModal"
                class="btn btn-primary btn-sm"
                data-bs-toggle="modal"
                data-bs-target="#modalCreateFolder">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Map
        </button>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 arsip-help-details">
        <summary class="small fw-semibold text-secondary">
            <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Prasyarat &amp; penggunaan map</span>
        </summary>
        <ul class="small text-secondary mb-0 ps-3 mt-2">
            <li><strong>Prasyarat:</strong> buat minimal satu <em>Box Arsip</em> aktif terlebih dahulu sebelum menambahkan map (contoh: kode <code>MAP-01</code>, nama <em>Map Surat Tugas Triwulan I</em>).</li>
            <li><strong>Setelah disimpan:</strong> map dapat dipilih secara opsional saat menambah arsip baru atau mencatat pemindahan fisik ke box tujuan.</li>
        </ul>
    </details>

    @if($folders->isNotEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-3 mb-3 bg-body" data-folder-quick-filter="1">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="folderListSearchInput" class="form-label small fw-semibold mb-1">Cari Cepat Map di Daftar Ini</label>
                    <input id="folderListSearchInput" type="search" class="form-control form-control-sm" placeholder="Ketik kode map, nama map, atau nomor box...">
                </div>
                <div class="col-8 col-md-4">
                    <label for="folderListBoxFilter" class="form-label small fw-semibold mb-1">Filter Box</label>
                    <select id="folderListBoxFilter" class="form-select form-select-sm">
                        <option value="">Semua Box</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}">{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-4 col-md-2 d-flex align-items-center justify-content-end gap-2">
                    <span id="folderListFilterCount" class="small text-secondary text-nowrap">{{ $folders->count() }} map</span>
                    <button type="button" id="folderListFilterReset" class="btn btn-outline-secondary btn-sm d-none">Reset</button>
                </div>
            </div>
        </div>
    @endif

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 js-location-fallback-container">
        <summary class="fw-semibold small text-navy">Formulir Tambah Map (tanpa skrip modal)</summary>
        <form method="POST" action="{{ route('elabel.dynamic.folders.store') }}" class="row g-2 mt-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Box Arsip</label>
                <select name="archive_box_id" class="form-select form-select-sm" required>
                    <option value="">-- Pilih Box --</option>
                    @foreach($boxes as $box)
                        <option value="{{ $box->id }}" @selected($selectedBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Kode Map</label>
                <input type="text" name="kode" value="{{ old('kode') }}" class="form-control form-control-sm font-monospace" placeholder="MAP-01" required maxlength="50">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Nama Map</label>
                <input type="text" name="nama" value="{{ old('nama') }}" class="form-control form-control-sm" placeholder="Map Surat Tugas Q1" required maxlength="255">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Map</button>
            </div>
        </form>
    </details>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Box</th>
                        <th>Kode Map</th>
                        <th>Nama Map</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($folders as $folder)
                        <tr data-folder-filter-item="1"
                            data-folder-box-id="{{ $folder->archive_box_id }}"
                            data-folder-search="{{ strtolower(trim(($folder->box?->nomor_box ?? '').' '.$folder->kode.' '.$folder->nama)) }}">
                            <td class="ps-3 font-monospace">{{ $folder->box?->nomor_box }}</td>
                            <td class="font-monospace fw-semibold">{{ $folder->kode }}</td>
                            <td>{{ $folder->nama }}</td>
                            <td>
                                <span class="badge {{ $folder->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $folder->active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada map. Klik <strong>Tambah Map</strong> untuk menambahkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none p-2 d-flex flex-column gap-2">
            @forelse($folders as $folder)
                <div class="arsip-card-item small"
                     data-folder-filter-item="1"
                     data-folder-box-id="{{ $folder->archive_box_id }}"
                     data-folder-search="{{ strtolower(trim(($folder->box?->nomor_box ?? '').' '.$folder->kode.' '.$folder->nama)) }}">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <span class="font-monospace fw-bold text-navy">{{ $folder->kode }}</span>
                        <span class="badge {{ $folder->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                            {{ $folder->active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $folder->nama }}</div>
                    <div class="text-secondary font-monospace">Box: {{ $folder->box?->nomor_box ?? '-' }}</div>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Belum ada map. Klik <strong>Tambah Map</strong> untuk menambahkan.</div>
            @endforelse
        </div>
    </div>
</div>

<div class="modal fade" id="modalCreateFolder" tabindex="-1" aria-labelledby="modalCreateFolderTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCreateFolderTitle">
                    <i class="bi bi-folder-plus me-1 text-primary" aria-hidden="true"></i>Tambah Map
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="createFolderForm" method="POST" action="{{ route('elabel.dynamic.folders.store') }}">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="save_and_add" value="0">
                <div class="modal-body">
                    @if($isFolderReopen && session('success'))
                        <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis small py-2 mb-3">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ session('success') }} Pilihan box arsip dipertahankan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="folderBoxSelect" class="form-label small fw-semibold">Box Arsip <span class="text-danger">*</span></label>
                        <select id="folderBoxSelect" name="archive_box_id" class="form-select form-select-sm @error('archive_box_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Box --</option>
                            @foreach($boxes as $box)
                                <option value="{{ $box->id }}" @selected($selectedBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                            @endforeach
                        </select>
                        @error('archive_box_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="folderKodeInput" class="form-label small fw-semibold">Kode Map <span class="text-danger">*</span></label>
                        <input id="folderKodeInput"
                               type="text"
                               name="kode"
                               value="{{ old('kode') }}"
                               class="form-control form-control-sm font-monospace @error('kode') is-invalid @enderror"
                               placeholder="MAP-01"
                               required
                               maxlength="50">
                        @error('kode')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-2">
                        <label for="folderNamaInput" class="form-label small fw-semibold">Nama Map <span class="text-danger">*</span></label>
                        <input id="folderNamaInput"
                               type="text"
                               name="nama"
                               value="{{ old('nama') }}"
                               class="form-control form-control-sm @error('nama') is-invalid @enderror"
                               placeholder="Map Surat Tugas Q1"
                               required
                               maxlength="255">
                        @error('nama')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="modal-footer border-top d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-outline-primary btn-sm" data-save-mode="add_another">
                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Simpan &amp; Tambah Lagi
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm" data-save-mode="single">Simpan Map</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.locations.partials.create-modal-script', [
    'modalId' => 'modalCreateFolder',
    'formId' => 'createFolderForm',
    'triggerId' => 'btnOpenCreateFolderModal',
    'focusInputId' => $isFolderReopen ? 'folderKodeInput' : 'folderBoxSelect',
    'shouldAutoOpen' => $shouldAutoOpenFolderModal,
    'hasValidationErrors' => $errors->any(),
    'cleanDefaults' => [
        'archive_box_id' => $isFolderReopen ? ($preservedFolder['archive_box_id'] ?? '') : '',
        'kode' => '',
        'nama' => '',
    ],
])
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchIn = document.getElementById('folderListSearchInput');
    const boxSel = document.getElementById('folderListBoxFilter');
    const countEl = document.getElementById('folderListFilterCount');
    const resetBtn = document.getElementById('folderListFilterReset');
    if (!searchIn || !boxSel) return;

    const applyFolderFilter = function () {
        const q = (searchIn.value || '').trim().toLowerCase();
        const boxId = boxSel.value || '';
        const items = document.querySelectorAll('[data-folder-filter-item="1"]');
        let visibleDesktop = 0;
        let visibleAny = 0;
        items.forEach(function (el) {
            const hay = el.getAttribute('data-folder-search') || '';
            const bid = el.getAttribute('data-folder-box-id') || '';
            const match = (q === '' || hay.indexOf(q) !== -1) && (boxId === '' || bid === boxId);
            el.classList.toggle('d-none', !match);
            if (match) {
                visibleAny++;
                if (el.tagName === 'TR') visibleDesktop++;
            }
        });
        const displayCount = visibleDesktop > 0 || items.length === 0 ? visibleDesktop : Math.ceil(visibleAny / 2);
        if (countEl) countEl.textContent = displayCount + ' map';
        if (resetBtn) resetBtn.classList.toggle('d-none', q === '' && boxId === '');
    };

    searchIn.addEventListener('input', applyFolderFilter);
    boxSel.addEventListener('change', applyFolderFilter);
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            searchIn.value = '';
            boxSel.value = '';
            applyFolderFilter();
            searchIn.focus();
        });
    }
});
</script>
@endsection
