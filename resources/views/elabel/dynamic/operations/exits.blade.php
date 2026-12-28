@extends('layouts.app')

@section('content')
@php
    $restoreBoxesPayload = $boxes->map(static function ($b): array {
        return [
            'id' => (int) $b->id,
            'archive_type_id' => (int) $b->archive_type_id,
            'nomor_box' => (string) $b->nomor_box,
            'visible_count' => (int) ($b->visible_active_count ?? 0),
            'kapasitas' => (int) $b->kapasitas_maksimal,
            'folders' => $b->activeFolders->map(static fn ($f): array => [
                'id' => (int) $f->id,
                'label' => "{$f->kode} — {$f->nama}",
            ])->values()->all(),
        ];
    })->values()->all();

    $oldRestoreExitId = (string) old('restore_exit_id', '');
    $oldRestoreBoxId = (string) old('archive_box_id', '');
    $oldRestoreFolderId = (string) old('folder_id', '');
    $shouldReopenRestoreModal = $errors->any() && $oldRestoreExitId !== '';
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
    $isOpenState = $state === 'open';
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="mb-2">
        <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4">
            <i class="bi bi-box-arrow-up-right me-2 text-primary" aria-hidden="true"></i>Arsip Keluar
        </h4>
        <p class="text-secondary small mb-0 mt-1">
            @unless($unitHeaderShown)
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> ·
            @endunless
            Berkas dan riwayat tetap tersimpan dan dapat dipulihkan ke katalog aktif.
        </p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'catalog'])

    <div class="d-flex flex-wrap align-items-center gap-1 mb-3" role="group" aria-label="Filter status arsip keluar">
        <a href="{{ route('elabel.dynamic.exits.index', ['state' => 'open']) }}"
           class="btn btn-sm {{ $isOpenState ? 'btn-primary' : 'btn-outline-secondary' }}"
           @if($isOpenState) data-filter-active="1" aria-current="true" @endif>
            Masih keluar
        </a>
        <a href="{{ route('elabel.dynamic.exits.index') }}"
           class="btn btn-sm {{ ! $isOpenState ? 'btn-primary' : 'btn-outline-secondary' }}"
           @if(! $isOpenState) data-filter-active="1" aria-current="true" @endif>
            Semua riwayat
        </a>
    </div>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" data-responsive-list="exits">
        <div class="d-none d-lg-flex align-items-center bg-light border-bottom px-3 py-2 small fw-semibold text-secondary">
            <div style="width: 145px;" class="pe-2">Waktu Keluar (WITA)</div>
            <div class="flex-grow-1 pe-2">Dokumen &amp; Alasan</div>
            <div style="width: 170px;" class="pe-2">Lokasi Asal</div>
            <div style="width: 170px;" class="text-end">Pemulihan</div>
        </div>

        <div class="p-3 p-lg-0 d-flex flex-column gap-2 gap-lg-0">
            @forelse($exits as $exit)
                @php
                    $item = $exit->item;
                    $isElectronic = ($item?->medium ?? '') === 'elektronik';
                    $originBoxId = $exit->location_snapshot['archive_box_id'] ?? null;
                    $originBoxLabel = $exit->location_snapshot['nomor_box'] ?? ($isElectronic ? 'Elektronik' : 'Tidak tercatat');
                    $originFolderId = $exit->location_snapshot['folder_id'] ?? null;
                    $originFolderKode = $exit->location_snapshot['folder_kode'] ?? null;
                    $originFullLabel = $isElectronic
                        ? 'Elektronik (Tanpa Box Fisik)'
                        : trim($originBoxLabel.($originFolderKode ? ' / '.$originFolderKode : ''));
                @endphp
                <div class="arsip-card-item border-lg-0 rounded-lg-0 border-bottom px-lg-3 py-lg-2 d-flex flex-column flex-lg-row align-items-lg-center gap-2 small">
                    <div class="text-secondary text-nowrap" style="min-width: 145px;">
                        <span class="d-lg-none text-body-secondary">Keluar: </span>{{ $exit->exited_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}
                    </div>
                    <div class="flex-grow-1 pe-lg-2 arsip-break-anywhere">
                        <div class="fw-semibold text-navy">
                            <span class="font-monospace">{{ $item?->register_no ?: '-' }}</span> — {{ $item?->nama_dokumen ?? '-' }}
                            @if($isElectronic)
                                <span class="badge bg-info-subtle text-info-emphasis ms-1">Elektronik</span>
                            @endif
                        </div>
                        <div class="text-secondary mt-1">{{ $exit->reason }}</div>
                    </div>
                    <div class="font-monospace text-secondary" style="min-width: 170px;">
                        <span class="d-lg-none text-body-secondary font-sans">Asal: </span>{{ $originFullLabel }}
                    </div>
                    <div style="min-width: 170px;" class="text-lg-end">
                        @if($exit->restored_at === null)
                            <button type="button"
                                    class="btn btn-sm btn-outline-success text-nowrap arsip-touch-btn js-open-restore-exit-btn"
                                    data-exit-id="{{ $exit->id }}"
                                    data-restore-url="{{ route('elabel.dynamic.exits.restore', $exit) }}"
                                    data-register-no="{{ $item?->register_no ?: '-' }}"
                                    data-item-name="{{ $item?->nama_dokumen ?? '-' }}"
                                    data-medium="{{ $item?->medium ?? 'fisik' }}"
                                    data-archive-type-id="{{ $item?->archive_type_id ?? '' }}"
                                    data-origin-box-id="{{ $originBoxId ?? '' }}"
                                    data-origin-folder-id="{{ $originFolderId ?? '' }}"
                                    data-origin-label="{{ $originFullLabel }}"
                                    data-exit-reason="{{ $exit->reason }}">
                                <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Pulihkan
                            </button>
                            <form method="POST" action="{{ route('elabel.dynamic.exits.restore', $exit) }}" class="mt-2 d-flex flex-column gap-1 text-start js-exit-fallback-form">
                                @csrf
                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                @if(! $isElectronic)
                                    <select name="archive_box_id" class="form-select form-select-sm" required>
                                        <option value="">-- Pilih Box Tujuan --</option>
                                        @foreach($boxes->where('archive_type_id', $item?->archive_type_id) as $bx)
                                            <option value="{{ $bx->id }}" @selected((int) $originBoxId === (int) $bx->id)>{{ $bx->nomor_box }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="submit" class="btn btn-sm btn-success">Pulihkan (Langsung)</button>
                            </form>
                        @else
                            <span class="badge bg-success-subtle text-success-emphasis">Dipulihkan {{ $exit->restored_at->timezone('Asia/Makassar')->format('d/m/Y') }}</span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-4">Belum ada catatan arsip keluar.</div>
            @endforelse
        </div>

        @if($exits->hasPages())
            <div class="card-footer bg-white border-0">{{ $exits->links() }}</div>
        @endif
    </div>
</div>

<div class="modal fade" id="modalRestoreExit" tabindex="-1" aria-labelledby="modalRestoreExitTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom flex-shrink-0">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalRestoreExitTitle">
                    <i class="bi bi-arrow-counterclockwise me-1 text-success" aria-hidden="true"></i>Pulihkan Arsip ke Katalog Aktif
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="restoreExitForm"
                  method="POST"
                  action="#"
                  class="d-flex flex-column flex-grow-1 overflow-hidden"
                  style="min-height: 0;">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" id="restoreExitIdInput" name="restore_exit_id" value="{{ $oldRestoreExitId }}">
                <div class="modal-body overflow-y-auto flex-grow-1">
                    <div class="bg-body-tertiary border rounded-3 p-3 mb-3 small">
                        <div class="text-secondary" style="font-size: 0.72rem; text-transform: uppercase; font-weight: 700;">Identitas Dokumen</div>
                        <div class="font-monospace fw-bold text-navy mt-1" id="restoreDocRegister">-</div>
                        <div class="fw-semibold text-body text-break" id="restoreDocName">-</div>
                        <div class="text-secondary mt-2 pt-2 border-top">
                            <div><strong>Lokasi Asal:</strong> <span class="font-monospace" id="restoreOriginLabel">-</span></div>
                            <div class="mt-1"><strong>Alasan Keluar:</strong> <span id="restoreExitReason">-</span></div>
                        </div>
                    </div>

                    <div id="restoreElectronicNotice" class="alert alert-info border-0 bg-info-subtle text-info-emphasis rounded-3 small mb-0 d-none">
                        <i class="bi bi-cloud-check me-1" aria-hidden="true"></i>
                        Dokumen ini berbentuk <strong>Elektronik</strong>. Pemulihan akan mengaktifkan kembali dokumen tanpa menetapkan box atau map fisik.
                    </div>

                    <div id="restorePhysicalFields">
                        <div id="restoreOriginMissingAlert" class="alert alert-warning border-0 bg-warning-subtle text-warning-emphasis rounded-3 small py-2 mb-3 d-none">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>
                            Box asal sudah tidak tersedia atau nonaktif. Pilih box tujuan yang sah secara manual.
                        </div>

                        <div class="mb-3">
                            <label for="restoreBoxSelect" class="form-label small fw-semibold">Box Tujuan Pemulihan <span class="text-danger">*</span></label>
                            <select id="restoreBoxSelect"
                                    name="archive_box_id"
                                    class="form-select form-select-sm @error('archive_box_id') is-invalid @enderror">
                                <option value="">-- Pilih Box Tujuan --</option>
                            </select>
                            <div class="form-text small">Hanya box aktif pada unit ini dengan jenis arsip yang sesuai. Kapasitas aktual box diperiksa ulang di server.</div>
                            @error('archive_box_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>

                        <div class="mb-2">
                            <label for="restoreFolderSelect" class="form-label small fw-semibold">Map Tujuan (opsional)</label>
                            <select id="restoreFolderSelect"
                                    name="folder_id"
                                    class="form-select form-select-sm @error('folder_id') is-invalid @enderror">
                                <option value="">-- Tanpa Map --</option>
                            </select>
                            @error('folder_id')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top flex-shrink-0 d-flex justify-content-between gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="restoreExitSubmitBtn" class="btn btn-success btn-sm">
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Konfirmasi Pulihkan
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const allBoxes = @json($restoreBoxesPayload);
    const shouldReopen = @json($shouldReopenRestoreModal);
    const reopenExitId = @json($oldRestoreExitId);
    const reopenBoxId = @json($oldRestoreBoxId);
    const reopenFolderId = @json($oldRestoreFolderId);

    const modalEl = document.getElementById('modalRestoreExit');
    const formEl = document.getElementById('restoreExitForm');
    const exitIdInput = document.getElementById('restoreExitIdInput');
    const docRegisterEl = document.getElementById('restoreDocRegister');
    const docNameEl = document.getElementById('restoreDocName');
    const originLabelEl = document.getElementById('restoreOriginLabel');
    const exitReasonEl = document.getElementById('restoreExitReason');
    const electronicNoticeEl = document.getElementById('restoreElectronicNotice');
    const physicalFieldsEl = document.getElementById('restorePhysicalFields');
    const originMissingAlertEl = document.getElementById('restoreOriginMissingAlert');
    const boxSelect = document.getElementById('restoreBoxSelect');
    const folderSelect = document.getElementById('restoreFolderSelect');
    const submitBtn = document.getElementById('restoreExitSubmitBtn');

    if (!modalEl || !formEl || !boxSelect || !folderSelect || typeof window.bootstrap === 'undefined' || !window.bootstrap.Modal) return;

    // Sembunyikan formulir cadangan HTML hanya jika modal JS berhasil siap
    document.querySelectorAll('.js-exit-fallback-form').forEach(function (el) {
        el.classList.add('d-none');
    });

    let lastTriggerBtn = null;
    let isSubmitting = false;
    let initialBoxVal = '';
    let initialFolderVal = '';
    let hasValidationDraft = false;

    const clearValidationUi = function () {
        formEl.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
        });
        formEl.querySelectorAll('.invalid-feedback').forEach(function (el) {
            el.classList.add('d-none');
        });
    };

    const hasDraftChanges = function () {
        if (hasValidationDraft) return true;
        if (boxSelect.disabled) return false;
        return String(boxSelect.value || '') !== initialBoxVal || String(folderSelect.value || '') !== initialFolderVal;
    };

    const resetRestoreSelection = function () {
        boxSelect.value = '';
        folderSelect.innerHTML = '<option value="">-- Tanpa Map --</option>';
        initialBoxVal = '';
        initialFolderVal = '';
        hasValidationDraft = false;
        clearValidationUi();
    };

    const populateFoldersForBox = function (boxId, preferredFolderId) {
        folderSelect.innerHTML = '<option value="">-- Tanpa Map --</option>';
        if (!boxId) return;
        const foundBox = allBoxes.find(function (b) { return String(b.id) === String(boxId); });
        if (!foundBox || !Array.isArray(foundBox.folders)) return;
        foundBox.folders.forEach(function (f) {
            const opt = document.createElement('option');
            opt.value = String(f.id);
            opt.textContent = f.label;
            if (preferredFolderId && String(f.id) === String(preferredFolderId)) {
                opt.selected = true;
            }
            folderSelect.appendChild(opt);
        });
    };

    const openRestoreModalForButton = function (btn, overrideBoxId, overrideFolderId) {
        lastTriggerBtn = btn;
        isSubmitting = false;
        if (submitBtn) submitBtn.disabled = false;

        const exitId = btn.dataset.exitId || '';
        const restoreUrl = btn.dataset.restoreUrl || '#';
        const medium = btn.dataset.medium || 'fisik';
        const isElectronic = medium === 'elektronik';
        const archiveTypeId = btn.dataset.archiveTypeId || '';
        const originBoxId = btn.dataset.originBoxId || '';
        const originFolderId = btn.dataset.originFolderId || '';

        formEl.setAttribute('action', restoreUrl);
        if (exitIdInput) exitIdInput.value = exitId;
        if (docRegisterEl) docRegisterEl.textContent = btn.dataset.registerNo || '-';
        if (docNameEl) docNameEl.textContent = btn.dataset.itemName || '-';
        if (originLabelEl) originLabelEl.textContent = btn.dataset.originLabel || '-';
        if (exitReasonEl) exitReasonEl.textContent = btn.dataset.exitReason || '-';

        if (isElectronic) {
            electronicNoticeEl.classList.remove('d-none');
            physicalFieldsEl.classList.add('d-none');
            originMissingAlertEl.classList.add('d-none');
            boxSelect.disabled = true;
            boxSelect.required = false;
            boxSelect.value = '';
            folderSelect.disabled = true;
            folderSelect.value = '';
        } else {
            electronicNoticeEl.classList.add('d-none');
            physicalFieldsEl.classList.remove('d-none');
            boxSelect.disabled = false;
            boxSelect.required = true;
            folderSelect.disabled = false;

            const eligibleBoxes = allBoxes.filter(function (b) {
                return archiveTypeId === '' || String(b.archive_type_id) === String(archiveTypeId);
            });

            boxSelect.innerHTML = '<option value="">-- Pilih Box Tujuan --</option>';
            eligibleBoxes.forEach(function (b) {
                const opt = document.createElement('option');
                opt.value = String(b.id);
                opt.textContent = b.nomor_box + ' (Terlihat: ' + b.visible_count + ' / Maks: ' + b.kapasitas + ')';
                boxSelect.appendChild(opt);
            });

            const originAvailable = originBoxId !== '' && eligibleBoxes.some(function (b) {
                return String(b.id) === String(originBoxId);
            });

            let targetBoxId = '';
            let targetFolderId = '';

            if (overrideBoxId !== undefined && overrideBoxId !== null && overrideBoxId !== '') {
                targetBoxId = String(overrideBoxId);
                targetFolderId = overrideFolderId ? String(overrideFolderId) : '';
            } else if (originAvailable) {
                targetBoxId = String(originBoxId);
                targetFolderId = originFolderId ? String(originFolderId) : '';
            }

            // Jangan memilih otomatis box lain jika box asal sudah tidak tersedia.
            if (!originAvailable && originBoxId !== '') {
                originMissingAlertEl.classList.remove('d-none');
            } else {
                originMissingAlertEl.classList.add('d-none');
            }

            boxSelect.value = targetBoxId;
            populateFoldersForBox(targetBoxId, targetFolderId);
            initialBoxVal = String(boxSelect.value || '');
            initialFolderVal = String(folderSelect.value || '');
            hasValidationDraft = overrideBoxId !== undefined && overrideBoxId !== null && overrideBoxId !== '';
        }

        if (isElectronic) {
            initialBoxVal = '';
            initialFolderVal = '';
            hasValidationDraft = false;
        }

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    boxSelect.addEventListener('change', function () {
        populateFoldersForBox(boxSelect.value, '');
    });

    document.querySelectorAll('.js-open-restore-exit-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            openRestoreModalForButton(btn, null, null);
        });
    });

    formEl.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        isSubmitting = true;
        if (submitBtn) submitBtn.disabled = true;
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        if (!boxSelect.disabled) {
            boxSelect.focus();
        } else if (submitBtn) {
            submitBtn.focus();
        }
    });

    modalEl.addEventListener('hide.bs.modal', function (ev) {
        if (isSubmitting) return;
        if (hasDraftChanges()) {
            const ok = window.confirm('Ada pilihan tujuan pemulihan yang belum disimpan. Tutup dialog dan buang perubahan?');
            if (!ok) {
                ev.preventDefault();
                return;
            }
        }
        resetRestoreSelection();
        document.dispatchEvent(new CustomEvent('arsip:form-clean', { detail: { form: formEl } }));
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        isSubmitting = false;
        if (submitBtn) submitBtn.disabled = false;
        if (lastTriggerBtn && document.body.contains(lastTriggerBtn) && typeof lastTriggerBtn.focus === 'function') {
            lastTriggerBtn.focus({ preventScroll: true });
        }
    });

    if (shouldReopen && reopenExitId) {
        const targetBtn = document.querySelector('.js-open-restore-exit-btn[data-exit-id="' + CSS.escape(reopenExitId) + '"]');
        if (targetBtn) {
            openRestoreModalForButton(targetBtn, reopenBoxId, reopenFolderId);
        }
    }
});
</script>
@endsection
