@extends('layouts.app')

@section('content')
@php
    $oldToBoxId = (string) old('to_box_id', '');
    $oldToFolderId = (string) old('to_folder_id', '');
    $foldersByBox = $boxes->mapWithKeys(static fn ($b) => [
        $b->id => $b->activeFolders->map(static fn ($f) => ['id' => $f->id, 'label' => "{$f->kode} — {$f->nama}"])->values()->all(),
    ]);
    $boxMeta = $boxes->mapWithKeys(static fn ($b) => [
        $b->id => [
            'nomor_box' => $b->nomor_box,
            'visible_count' => (int) ($b->visible_active_count ?? 0),
            'kapasitas' => (int) $b->kapasitas_maksimal,
        ],
    ]);
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-arrow-left-right me-2 text-primary" aria-hidden="true"></i>Pemindahan Arsip</h4>
            @unless($unitHeaderShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        <a href="#riwayat-pemindahan" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Riwayat Pemindahan
        </a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-xxl-4" id="catat-pemindahan">
            <form id="archiveMovementForm" method="POST" action="{{ route('elabel.dynamic.movements.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Catat Pemindahan</h6>

                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="movementArchiveItem" class="form-label small fw-semibold mb-0">Dokumen Fisik <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" data-bs-toggle="collapse" data-bs-target="#movementSearchFilters" aria-expanded="false" aria-controls="movementSearchFilters">
                            <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter Pencarian
                            <span id="movementSearchFilterBadge" class="badge bg-primary ms-1 d-none">0 aktif</span>
                        </button>
                    </div>
                    <div class="collapse mb-2" id="movementSearchFilters">
                        <div class="border rounded-3 p-2 bg-body-tertiary">
                            <div class="row g-2">
                                <div class="col-5">
                                    <label for="movementSearchTahun" class="form-label small mb-1">Tahun</label>
                                    <input id="movementSearchTahun" type="number" min="1900" max="2100" class="form-control form-control-sm" placeholder="2026">
                                </div>
                                <div class="col-7">
                                    <label for="movementSearchBox" class="form-label small mb-1">Box Asal</label>
                                    <select id="movementSearchBox" class="form-select form-select-sm">
                                        <option value="">Semua Box</option>
                                        @foreach($boxes as $bx)
                                            <option value="{{ $bx->id }}">{{ $bx->nomor_box }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mt-2 text-end">
                                <button type="button" id="movementSearchFilterReset" class="btn btn-outline-secondary btn-sm py-0 px-2">Reset Filter</button>
                            </div>
                        </div>
                    </div>
                    <select id="movementArchiveItem"
                            name="archive_item_id"
                            class="form-select form-select-sm @error('archive_item_id') is-invalid @enderror"
                            data-remote-archive-select="movement"
                            data-search-url="{{ route('elabel.dynamic.catalog.search') }}"
                            data-unit-id="{{ $unit->id }}"
                            data-status-target="movementItemSearchStatus"
                            placeholder="Ketik nomor register, nomor, atau nama dokumen..."
                            required
                            @error('archive_item_id') aria-invalid="true" aria-describedby="err-movement-item movementItemSearchStatus" @else aria-describedby="movementItemSearchStatus" @enderror>
                        <option value="">-- Cari dan Pilih Dokumen Fisik --</option>
                        @if(!empty($selectedItem))
                            <option value="{{ $selectedItem->id }}"
                                    data-id="{{ $selectedItem->id }}"
                                    data-register-no="{{ $selectedItem->register_no }}"
                                    data-nomor-dokumen="{{ $selectedItem->nomor_dokumen }}"
                                    data-nama-dokumen="{{ $selectedItem->nama_dokumen }}"
                                    data-box-nomor="{{ $selectedItem->box?->nomor_box ?? '-' }}"
                                    data-folder-label="{{ $selectedItem->folder ? $selectedItem->folder->kode.' — '.$selectedItem->folder->nama : '' }}"
                                    selected>
                                {{ $selectedItem->register_no }} — {{ $selectedItem->nama_dokumen }}
                            </option>
                        @endif
                    </select>
                    <div id="movementItemSearchStatus" class="form-text small text-secondary" aria-live="polite">Hanya menampilkan dokumen fisik aktif dalam izin Anda.</div>
                    @error('archive_item_id')
                        <div id="err-movement-item" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div id="movementOriginInfo" class="bg-body-tertiary border rounded-3 p-2 mb-2 small {{ !empty($selectedItem) ? '' : 'd-none' }}">
                    <div class="text-secondary" style="font-size: 0.72rem;">Lokasi Asal Dokumen</div>
                    <div class="font-monospace fw-semibold text-navy" id="movementOriginLabel">
                        @if(!empty($selectedItem))
                            {{ $selectedItem->box?->nomor_box ?? '-' }}@if($selectedItem->folder) / {{ $selectedItem->folder->kode }} — {{ $selectedItem->folder->nama }}@endif
                        @else
                            -
                        @endif
                    </div>
                </div>

                <div class="mb-2">
                    <label for="movementToBox" class="form-label small fw-semibold">Box Tujuan <span class="text-danger">*</span></label>
                    <select id="movementToBox" name="to_box_id" class="form-select form-select-sm @error('to_box_id') is-invalid @enderror" required @error('to_box_id') aria-invalid="true" aria-describedby="err-movement-box" @enderror>
                        <option value="">-- Pilih Box Tujuan --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}" @selected($oldToBoxId === (string) $box->id)>
                                {{ $box->nomor_box }} (Terlihat: {{ (int) ($box->visible_active_count ?? 0) }} / Maks: {{ (int) $box->kapasitas_maksimal }})
                            </option>
                        @endforeach
                    </select>
                    <div class="form-text" style="font-size: 0.72rem;">Kapasitas aktual termasuk dokumen sensitif tetap divalidasi ulang saat disimpan.</div>
                    @error('to_box_id')
                        <div id="err-movement-box" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div class="mb-2">
                    <label for="movementToFolder" class="form-label small fw-semibold">Map Tujuan (opsional)</label>
                    <select id="movementToFolder" name="to_folder_id" class="form-select form-select-sm @error('to_folder_id') is-invalid @enderror" data-initial-folder="{{ $oldToFolderId }}" @error('to_folder_id') aria-invalid="true" aria-describedby="err-movement-folder" @enderror>
                        <option value="">-- Tanpa Map --</option>
                        @if($oldToBoxId !== '' && isset($foldersByBox[(int) $oldToBoxId]))
                            @foreach($foldersByBox[(int) $oldToBoxId] as $fItem)
                                <option value="{{ $fItem['id'] }}" @selected($oldToFolderId === (string) $fItem['id'])>{{ $fItem['label'] }}</option>
                            @endforeach
                        @endif
                    </select>
                    @error('to_folder_id')
                        <div id="err-movement-folder" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div id="movementSummaryPreview" class="bg-primary-subtle text-primary-emphasis border border-primary-subtle rounded-3 p-2 mb-2 small d-none">
                    <div class="fw-semibold" style="font-size: 0.75rem;">Ringkasan Pemindahan</div>
                    <div class="font-monospace arsip-break-anywhere" id="movementSummaryText">-</div>
                </div>

                <div class="mb-3">
                    <label for="movementReason" class="form-label small fw-semibold">Alasan Pemindahan <span class="text-danger">*</span></label>
                    <textarea id="movementReason" name="reason" rows="2" class="form-control form-control-sm @error('reason') is-invalid @enderror" required maxlength="1000" placeholder="Contoh: Penataan ulang rak berdasarkan tahun 2026" @error('reason') aria-invalid="true" aria-describedby="err-movement-reason" @enderror>{{ old('reason') }}</textarea>
                    @error('reason')
                        <div id="err-movement-reason" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <button type="submit" id="movementSubmitBtn" class="btn btn-primary btn-sm arsip-touch-btn">Simpan Pemindahan</button>

                <details class="arsip-help-details mt-3">
                    <summary class="small fw-semibold text-secondary">
                        <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Prasyarat &amp; hasil pemindahan</span>
                    </summary>
                    <ul class="small text-secondary mb-0 ps-3 mt-2">
                        <li><strong>Prasyarat:</strong> hanya dokumen fisik atau gabungan berstatus aktif dalam izin kelola Anda (dokumen elektronik dan arsip keluar tidak dapat dipindahkan). Box tujuan harus berada di unit yang sama dan masih memiliki slot.</li>
                        <li><strong>Hasil setelah simpan:</strong> lokasi box/map dokumen diperbarui, slot box asal dilepas otomatis, dan catatan riwayat pemindahan tersimpan permanen.</li>
                    </ul>
                </details>
            </form>
        </div>

        <div class="col-12 col-xxl-8" id="riwayat-pemindahan">
            <div class="card border-0 shadow-sm rounded-4 arsip-adaptive-panel" data-adaptive-panel="movements">
                <div class="card-header bg-transparent border-bottom px-3 py-2 d-flex justify-content-between align-items-center gap-2">
                    <h6 class="fw-bold text-navy mb-0 small"><i class="bi bi-clock-history me-1 text-primary" aria-hidden="true"></i>Riwayat Pemindahan</h6>
                    <a href="#catat-pemindahan" class="small text-decoration-none fw-semibold">Catat Pemindahan <i class="bi bi-arrow-up-short" aria-hidden="true"></i></a>
                </div>
                <div class="table-responsive arsip-panel-table">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Waktu (WITA)</th>
                                <th>Dokumen</th>
                                <th>Asal → Tujuan</th>
                                <th>Petugas &amp; Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $m)
                                <tr>
                                    <td class="ps-3 small text-nowrap">{{ $m->moved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}</td>
                                    <td class="small fw-semibold arsip-break-anywhere">{{ $m->item?->register_no }} — {{ $m->item?->nama_dokumen }}</td>
                                    <td class="small font-monospace arsip-break-anywhere">
                                        {{ $m->fromBox?->nomor_box ?? '-' }}@if($m->fromFolder) / {{ $m->fromFolder->kode }}@endif
                                        →
                                        {{ $m->toBox?->nomor_box ?? '-' }}@if($m->toFolder) / {{ $m->toFolder->kode }}@endif
                                    </td>
                                    <td class="small arsip-break-anywhere">{{ $m->actor?->name ?? '-' }}: {{ $m->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada riwayat pemindahan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="arsip-panel-cards p-3 flex-column gap-2" data-mobile-list="movements">
                    @forelse($records as $m)
                        <div class="arsip-card-item small">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $m->item?->register_no ?: '-' }}</span>
                                <span class="text-secondary flex-shrink-0">{{ $m->moved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</span>
                            </div>
                            <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $m->item?->nama_dokumen ?? '-' }}</div>
                            <div class="font-monospace text-primary arsip-break-anywhere mb-1">
                                {{ $m->fromBox?->nomor_box ?? '-' }}@if($m->fromFolder) / {{ $m->fromFolder->kode }}@endif
                                →
                                {{ $m->toBox?->nomor_box ?? '-' }}@if($m->toFolder) / {{ $m->toFolder->kode }}@endif
                            </div>
                            <div class="text-secondary arsip-break-anywhere">{{ $m->actor?->name ?? '-' }}: {{ $m->reason }}</div>
                        </div>
                    @empty
                        <div class="text-center text-secondary py-3">Belum ada riwayat pemindahan.</div>
                    @endforelse
                </div>
                @if($records->hasPages())
                    <div class="card-footer bg-white border-0">{{ $records->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const foldersByBox = @json($foldersByBox);
    const boxMeta = @json($boxMeta);
    const itemSelect = document.getElementById('movementArchiveItem');
    const toBoxSelect = document.getElementById('movementToBox');
    const toFolderSelect = document.getElementById('movementToFolder');
    const originBox = document.getElementById('movementOriginInfo');
    const originLabel = document.getElementById('movementOriginLabel');
    const summaryBox = document.getElementById('movementSummaryPreview');
    const summaryText = document.getElementById('movementSummaryText');

    let currentOriginText = originLabel ? originLabel.textContent.trim() : '-';

    const updateSummary = function () {
        if (!summaryBox || !summaryText) return;
        const hasItem = itemSelect && itemSelect.value !== '';
        const boxId = toBoxSelect ? toBoxSelect.value : '';
        if (!hasItem || !boxId || !boxMeta[boxId]) {
            summaryBox.classList.add('d-none');
            return;
        }
        const destBox = boxMeta[boxId].nomor_box;
        const folderOpt = toFolderSelect && toFolderSelect.selectedIndex > 0 ? toFolderSelect.options[toFolderSelect.selectedIndex] : null;
        const destText = folderOpt && folderOpt.value ? (destBox + ' / ' + folderOpt.textContent) : destBox;
        summaryText.textContent = currentOriginText + ' → ' + destText;
        summaryBox.classList.remove('d-none');
    };

    const rebuildTargetFolders = function (boxId, preferredId) {
        if (!toFolderSelect) return;
        const list = foldersByBox[boxId] || [];
        toFolderSelect.innerHTML = '';
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '-- Tanpa Map --';
        toFolderSelect.appendChild(emptyOpt);
        list.forEach(function (f) {
            const o = document.createElement('option');
            o.value = String(f.id);
            o.textContent = f.label;
            if (preferredId && String(f.id) === String(preferredId)) {
                o.selected = true;
            }
            toFolderSelect.appendChild(o);
        });
    };

    const movTahunFilter = document.getElementById('movementSearchTahun');
    const movBoxFilter = document.getElementById('movementSearchBox');
    const movFilterBadge = document.getElementById('movementSearchFilterBadge');
    const movFilterReset = document.getElementById('movementSearchFilterReset');

    const syncMovFilterBadge = function () {
        if (!movFilterBadge) return;
        const count = (movTahunFilter && movTahunFilter.value.trim() !== '' ? 1 : 0)
            + (movBoxFilter && movBoxFilter.value !== '' ? 1 : 0);
        movFilterBadge.textContent = count + ' aktif';
        movFilterBadge.classList.toggle('d-none', count === 0);
    };

    let movRemoteTs = null;
    if (itemSelect && typeof window.initArchiveRemoteSelect === 'function') {
        movRemoteTs = window.initArchiveRemoteSelect(itemSelect, {
            getExtraParams: function () {
                return {
                    tahun: movTahunFilter ? movTahunFilter.value.trim() : '',
                    box_id: movBoxFilter ? movBoxFilter.value : '',
                };
            },
            onSelect: function (item) {
                if (item) {
                    currentOriginText = (item.box_nomor || '-') + (item.folder_label ? ' / ' + item.folder_label : '');
                    if (originLabel) originLabel.textContent = currentOriginText;
                    if (originBox) originBox.classList.remove('d-none');
                } else {
                    currentOriginText = '-';
                    if (originBox) originBox.classList.add('d-none');
                }
                updateSummary();
            },
        });
    }

    const onMovFilterChanged = function () {
        syncMovFilterBadge();
        if (movRemoteTs && typeof movRemoteTs.reloadArchiveSearch === 'function') {
            movRemoteTs.reloadArchiveSearch();
        }
    };
    if (movTahunFilter) movTahunFilter.addEventListener('change', onMovFilterChanged);
    if (movBoxFilter) movBoxFilter.addEventListener('change', onMovFilterChanged);
    if (movFilterReset) {
        movFilterReset.addEventListener('click', function () {
            if (movTahunFilter) movTahunFilter.value = '';
            if (movBoxFilter) movBoxFilter.value = '';
            onMovFilterChanged();
        });
    }
    syncMovFilterBadge();

    if (toBoxSelect) {
        toBoxSelect.addEventListener('change', function () {
            rebuildTargetFolders(this.value, '');
            updateSummary();
        });
    }
    if (toFolderSelect) {
        toFolderSelect.addEventListener('change', updateSummary);
    }

    if (toBoxSelect && toBoxSelect.value) {
        rebuildTargetFolders(toBoxSelect.value, toFolderSelect ? toFolderSelect.dataset.initialFolder : '');
    }
    updateSummary();

    const movementForm = document.getElementById('archiveMovementForm');
    const movementSubmitBtn = document.getElementById('movementSubmitBtn');
    let isSubmittingMovement = false;
    if (movementForm) {
        movementForm.addEventListener('submit', function (ev) {
            if (isSubmittingMovement) {
                ev.preventDefault();
                return;
            }
            isSubmittingMovement = true;
            if (movementSubmitBtn) {
                movementSubmitBtn.disabled = true;
                movementSubmitBtn.textContent = 'Menyimpan...';
            }
        });
    }
});
</script>
@endsection
