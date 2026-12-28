@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h4 class="fw-bold mb-0 fs-5 fs-md-4">
                <i class="bi bi-cloud-arrow-up me-2 text-primary" aria-hidden="true"></i>Upload Massal Berkas &amp; Ekspor Privat
            </h4>
            @unless($unitHeaderShown)
                <p class="text-body-secondary small mb-0 mt-1">
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
                </p>
            @endunless
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalUploadGuide">
                <i class="bi bi-question-circle me-1" aria-hidden="true"></i>Panduan Penggunaan
            </button>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'registration'])

    {{-- Panduan Ringkas Non-.alert --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-info-circle-fill me-1"></i>
        <strong>Upload Massal Non-Overwrite:</strong> Beri nama berkas sesuai nomor register (contoh: <code>REG-UNIT-20261225-XXXXXX.pdf</code>). Setiap unggahan selalu menambah versi baru tanpa menimpa berkas lama.
    </div>

    <div class="row g-3 mb-4">
        {{-- Kartu 1: Upload Massal Non-Overwrite --}}
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-files me-1 text-primary" aria-hidden="true"></i>Unggah Massal Lampiran Dokumen</h6>
                    <p class="text-body-secondary small mb-3">
                        Pilih 1 hingga 50 berkas (PDF/JPG/PNG). Nama berkas tanpa ekstensi digunakan sebagai <code>register_no</code> tujuan.
                    </p>
                    <form id="bulkUploadForm" method="POST" action="{{ route('elabel.dynamic.uploads.store') }}" enctype="multipart/form-data" class="d-flex flex-column gap-2" data-unit-id="{{ $unit->id }}" data-batch-base-url="{{ url('elabel/dynamic/batches') }}" data-arsip-async-form="1">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="idempotency_key" id="uploadIdempotencyKey" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <div>
                            <label for="bulkUploadFiles" class="form-label small fw-semibold mb-1">Berkas Lampiran (PDF / JPG / PNG)</label>
                            <input type="file" id="bulkUploadFiles" name="files[]" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" multiple required>
                        </div>
                        <div id="bulkUploadSummary" class="d-none border rounded-3 p-2 bg-body-tertiary small" aria-live="polite"></div>
                        <div id="bulkFileMappingContainer" class="d-none border rounded-3 p-2 bg-body-tertiary">
                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                <div class="small fw-semibold">
                                    <i class="bi bi-link-45deg me-1 text-primary" aria-hidden="true"></i>Pasangkan Berkas dengan Dokumen Tujuan (Opsional jika nama file sudah memakai Nomor Register)
                                </div>
                                <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" data-bs-toggle="collapse" data-bs-target="#uploadSearchFilters" aria-expanded="false" aria-controls="uploadSearchFilters">
                                    <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter Pencarian
                                    <span id="uploadSearchFilterBadge" class="badge bg-primary ms-1 d-none">0 aktif</span>
                                </button>
                            </div>
                            <div class="collapse mb-2" id="uploadSearchFilters">
                                <div class="border rounded-3 p-2 bg-body">
                                    <div class="row g-2 align-items-end">
                                        <div class="col-5 col-sm-4">
                                            <label for="uploadSearchTahun" class="form-label small mb-1">Tahun</label>
                                            <input id="uploadSearchTahun" type="number" min="1900" max="2100" class="form-control form-control-sm" placeholder="2026">
                                        </div>
                                        <div class="col-7 col-sm-5">
                                            <label for="uploadSearchBox" class="form-label small mb-1">Box Arsip</label>
                                            <select id="uploadSearchBox" class="form-select form-select-sm">
                                                <option value="">Semua Box</option>
                                                @foreach(($boxes ?? []) as $bx)
                                                    <option value="{{ $bx->id }}">{{ $bx->nomor_box }}</option>
                                                @endforeach
                                            </select>
                                        </div>
                                        <div class="col-12 col-sm-3 text-sm-end">
                                            <button type="button" id="uploadSearchFilterReset" class="btn btn-outline-secondary btn-sm w-100">Reset Filter</button>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <div id="bulkFileMappingList" class="d-flex flex-column gap-2"></div>
                        </div>
                        <div id="bulkUploadProgressBox" class="d-none border rounded-3 p-2 bg-info-subtle text-info-emphasis small" role="status" aria-live="polite">
                            <div id="bulkUploadPhaseText" class="fw-semibold mb-1">Mengirim berkas...</div>
                            <div id="bulkUploadProgressBarWrap" class="progress d-none" style="height: 8px;">
                                <div id="bulkUploadProgressBar" class="progress-bar" role="progressbar" style="width: 0%;" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        </div>
                        <div id="bulkUploadErrorBox" class="d-none border border-danger-subtle rounded-3 p-2 bg-danger-subtle text-danger-emphasis small" role="alert"></div>
                        <div class="pt-1">
                            <button id="bulkUploadSubmitBtn" type="submit" class="btn btn-primary btn-sm">
                                <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Proses Unggah Massal
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Kartu 2: Ekspor Katalog Privat --}}
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-file-earmark-arrow-down me-1 text-primary" aria-hidden="true"></i>Ekspor Katalog Privat (Mandiri)</h6>
                    <p class="text-body-secondary small mb-3">
                        Hasil ekspor hanya memuat dokumen yang berhak Anda lihat, disanitasi anti-formula, dan berlaku 24 jam khusus untuk akun Anda.
                    </p>
                    <form method="POST" action="{{ route('elabel.dynamic.exports.store') }}" class="d-flex flex-column gap-2">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <div>
                            <label for="exportTypeId" class="form-label small fw-semibold mb-1">Jenis Arsip (Opsional)</label>
                            <select id="exportTypeId" name="archive_type_id" class="form-select form-select-sm">
                                <option value="">Semua Jenis Arsip</option>
                                @foreach($types as $t)
                                    <option value="{{ $t->id }}">{{ $t->kode }} — {{ $t->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="exportFormat" class="form-label small fw-semibold mb-1">Format Berkas</label>
                            <select id="exportFormat" name="format" class="form-select form-select-sm">
                                <option value="csv">CSV (UTF-8 BOM)</option>
                                <option value="xlsx">Excel (.xlsx)</option>
                            </select>
                        </div>
                        <div class="pt-1">
                            <button type="submit" class="btn btn-outline-primary btn-sm w-100">
                                <i class="bi bi-download me-1"></i>Buat Ekspor Privat
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Panel Lipat: Daftar Cepat Nomor Register (1-Klik Salin) --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body mb-4">
        <div class="card-header bg-transparent border-bottom py-2 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <button class="btn btn-link btn-sm text-decoration-none fw-bold p-0 text-start" type="button" data-bs-toggle="collapse" data-bs-target="#collapseQuickRegister" aria-expanded="false" aria-controls="collapseQuickRegister">
                <i class="bi bi-clipboard-check me-1 text-primary"></i>Daftar Cepat Nomor Register (Klik Salin untuk Rename File)
                <span class="badge bg-body-secondary text-body ms-1">{{ $candidateItems->count() }}</span>
            </button>
            <span class="text-body-secondary small">Prioritas dokumen yang belum memiliki berkas digital</span>
        </div>
        <div class="collapse" id="collapseQuickRegister">
            <div class="card-body p-3">
                @if($candidateItems->isEmpty())
                    <div class="text-body-secondary small">Belum ada dokumen aktif yang dapat diakses pada unit ini.</div>
                @else
                    <div class="row g-2" style="max-height: 280px; overflow-y: auto;">
                        @foreach($candidateItems as $ci)
                            <div class="col-12 col-md-6 col-xl-4">
                                <div class="border rounded-3 p-2 bg-body-tertiary d-flex justify-content-between align-items-center gap-2 small h-100">
                                    <div class="min-w-0">
                                        <div class="font-monospace fw-semibold text-truncate">{{ $ci->register_no }}</div>
                                        <div class="text-body-secondary text-truncate" title="{{ $ci->nama_dokumen }}">{{ $ci->nama_dokumen }}</div>
                                        @if(empty($ci->file_scan_pdf))
                                            <span class="badge bg-warning-subtle text-warning-emphasis" style="font-size: 0.68rem;">Belum Ada Berkas</span>
                                        @endif
                                    </div>
                                    <button type="button" class="btn btn-outline-primary btn-sm flex-shrink-0 js-copy-register" data-copy-reg="{{ $ci->register_no }}">
                                        <i class="bi bi-clipboard me-1"></i>Salin
                                    </button>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Riwayat Batch Upload & Ekspor --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1 text-primary"></i>Riwayat Upload Massal &amp; Ekspor Privat</h6>
            <form method="GET" action="{{ route('elabel.dynamic.uploads.index') }}" class="d-flex flex-wrap gap-2">
                <label for="filterUploadBatchQ" class="visually-hidden">Cari kode batch unggah atau ekspor</label>
                <input id="filterUploadBatchQ" type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Cari kode batch..." style="min-width: 160px;">
                <label for="filterUploadBatchKind" class="visually-hidden">Filter jenis batch unggah atau ekspor</label>
                <select id="filterUploadBatchKind" name="kind" class="form-select form-select-sm" style="width: auto;">
                    <option value="">Semua Jenis Batch</option>
                    <option value="upload_files" @selected($filters['kind'] === 'upload_files')>Upload Massal</option>
                    <option value="export_catalog" @selected($filters['kind'] === 'export_catalog')>Ekspor Katalog</option>
                </select>
                <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
            </form>
        </div>
        <div class="card-body p-0">
            @if($batches->isEmpty())
                <div class="p-4 text-center text-body-secondary small">
                    Belum ada riwayat unggah massal atau ekspor privat pada unit ini.
                </div>
            @else
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Batch</th>
                                <th>Jenis</th>
                                <th>Ringkasan</th>
                                <th>Status</th>
                                <th>Petugas</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($batches as $b)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $b->kode }}</td>
                                    <td>{{ $b->kind === 'upload_files' ? 'Upload Massal' : 'Ekspor Katalog' }}</td>
                                    <td>
                                        <span class="badge bg-body-secondary text-body">Total: {{ $b->total_rows }}</span>
                                        <span class="badge bg-success-subtle text-success-emphasis">Berhasil: {{ $b->processed_rows }}</span>
                                        @if($b->invalid_rows > 0)
                                            <span class="badge bg-danger-subtle text-danger-emphasis">Gagal: {{ $b->invalid_rows }}</span>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $b->stateLabel() }}</span></td>
                                    <td>{{ $b->actor?->name ?? '-' }}</td>
                                    <td class="text-end">
                                        @if($b->kind === 'export_catalog' && $b->state === 'completed' && (int) $b->actor_id === (int) auth()->id() && (! $b->expires_at || ! $b->expires_at->isPast()))
                                            <a href="{{ route('elabel.dynamic.exports.download', $b) }}" class="btn btn-primary btn-sm">Unduh</a>
                                        @endif
                                        <a href="{{ route('elabel.dynamic.batches.show', $b) }}" class="btn btn-outline-primary btn-sm">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="d-lg-none p-3 d-flex flex-column gap-2">
                    @foreach($batches as $b)
                        <div class="border rounded-3 p-3 bg-body-tertiary small">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="font-monospace fw-bold">{{ $b->kode }}</span>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $b->stateLabel() }}</span>
                            </div>
                            <div class="text-body-secondary mb-2">
                                {{ $b->kind === 'upload_files' ? 'Upload Massal' : 'Ekspor Katalog' }} · Total: {{ $b->total_rows }} · Berhasil: {{ $b->processed_rows }}
                            </div>
                            <div class="d-flex gap-2">
                                @if($b->kind === 'export_catalog' && $b->state === 'completed' && (int) $b->actor_id === (int) auth()->id() && (! $b->expires_at || ! $b->expires_at->isPast()))
                                    <a href="{{ route('elabel.dynamic.exports.download', $b) }}" class="btn btn-primary btn-sm flex-fill">Unduh</a>
                                @endif
                                <a href="{{ route('elabel.dynamic.batches.show', $b) }}" class="btn btn-outline-primary btn-sm flex-fill">Detail</a>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        @if($batches->hasPages())
            <div class="card-footer bg-transparent border-top">
                {{ $batches->links() }}
            </div>
        @endif
    </div>
</div>

@include('elabel.dynamic.uploads._guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const uploadForm = document.getElementById('bulkUploadForm');
    const fileInput = document.getElementById('bulkUploadFiles');
    const idemInput = document.getElementById('uploadIdempotencyKey');
    const mappingContainer = document.getElementById('bulkFileMappingContainer');
    const mappingList = document.getElementById('bulkFileMappingList');
    const summaryEl = document.getElementById('bulkUploadSummary');
    const progressBox = document.getElementById('bulkUploadProgressBox');
    const phaseText = document.getElementById('bulkUploadPhaseText');
    const progressBarWrap = document.getElementById('bulkUploadProgressBarWrap');
    const progressBar = document.getElementById('bulkUploadProgressBar');
    const errorBox = document.getElementById('bulkUploadErrorBox');
    const submitBtn = document.getElementById('bulkUploadSubmitBtn');

    const updateUploadSummary = function () {
        if (!summaryEl || !mappingList) return;
        const selects = Array.from(mappingList.querySelectorAll('select[name="register_nos[]"]'));
        if (selects.length === 0) {
            summaryEl.classList.add('d-none');
            return;
        }
        let unconfirmed = 0;
        const seen = new Map();
        const conflicts = [];
        selects.forEach(function (sel) {
            const val = (sel.value || '').trim();
            if (!val) {
                unconfirmed++;
            } else {
                const key = val.toLowerCase();
                seen.set(key, (seen.get(key) || 0) + 1);
                if (seen.get(key) === 2) conflicts.push(val);
            }
        });
        summaryEl.classList.remove('d-none');
        const parts = [
            `<strong>${selects.length}</strong> berkas dipilih`,
            unconfirmed > 0 ? `<span class="text-warning-emphasis"><strong>${unconfirmed}</strong> belum dipasangkan manual (akan dicocokkan dari nama file)</span>` : '<span class="text-success-emphasis">Semua berkas telah dipasangkan</span>',
        ];
        if (conflicts.length > 0) {
            parts.push(`<span class="text-danger-emphasis fw-semibold">Konflik register ganda: ${conflicts.map((c) => c.replace(/</g, '&lt;')).join(', ')}</span>`);
        }
        summaryEl.innerHTML = parts.join(' · ');
    };

    @php
        $candidateItemsPayload = $candidateItems->map(static fn ($c): array => [
            'register_no' => $c->register_no,
            'label' => $c->register_no.' — '.\Illuminate\Support\Str::limit((string) $c->nama_dokumen, 55),
        ])->values()->all();
    @endphp
    const candidateItems = @json($candidateItemsPayload);

    const uploadTahunFilter = document.getElementById('uploadSearchTahun');
    const uploadBoxFilter = document.getElementById('uploadSearchBox');
    const uploadFilterBadge = document.getElementById('uploadSearchFilterBadge');
    const uploadFilterReset = document.getElementById('uploadSearchFilterReset');
    const uploadRemoteInstances = [];

    const syncUploadFilterBadge = function () {
        if (!uploadFilterBadge) return;
        const count = (uploadTahunFilter && uploadTahunFilter.value.trim() !== '' ? 1 : 0)
            + (uploadBoxFilter && uploadBoxFilter.value !== '' ? 1 : 0);
        uploadFilterBadge.textContent = count + ' aktif';
        uploadFilterBadge.classList.toggle('d-none', count === 0);
    };

    const onUploadFilterChanged = function () {
        syncUploadFilterBadge();
        uploadRemoteInstances.forEach(function (inst) {
            if (inst && typeof inst.reloadArchiveSearch === 'function') {
                inst.reloadArchiveSearch();
            }
        });
    };

    if (uploadTahunFilter) uploadTahunFilter.addEventListener('change', onUploadFilterChanged);
    if (uploadBoxFilter) uploadBoxFilter.addEventListener('change', onUploadFilterChanged);
    if (uploadFilterReset) {
        uploadFilterReset.addEventListener('click', function () {
            if (uploadTahunFilter) uploadTahunFilter.value = '';
            if (uploadBoxFilter) uploadBoxFilter.value = '';
            onUploadFilterChanged();
        });
    }
    syncUploadFilterBadge();

    if (fileInput && idemInput) {
        fileInput.addEventListener('change', function () {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                idemInput.value = window.crypto.randomUUID();
            } else {
                idemInput.value = 'upl-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
            }

            if (!mappingContainer || !mappingList) return;
            uploadRemoteInstances.length = 0;
            mappingList.innerHTML = '';

            const files = Array.from(fileInput.files || []);
            if (files.length === 0) {
                mappingContainer.classList.add('d-none');
                return;
            }

            mappingContainer.classList.remove('d-none');
            const searchUrl = @json(route('elabel.dynamic.catalog.search'));
            const activeUnitId = @json((string) $unit->id);

            files.forEach(function (f, idx) {
                const baseName = f.name.replace(/\.[^/.]+$/, '').trim().toLowerCase();
                const row = document.createElement('div');
                row.className = 'd-flex flex-column flex-md-row align-items-md-center gap-2 border rounded-2 p-2 bg-body';

                const fileLabel = document.createElement('label');
                fileLabel.className = 'small font-monospace text-truncate flex-grow-1 min-w-0 mb-0';
                fileLabel.setAttribute('for', 'bulkUploadTarget-' + idx);
                fileLabel.textContent = f.name;

                const selWrap = document.createElement('div');
                selWrap.className = 'flex-shrink-0';
                selWrap.style.minWidth = '260px';
                selWrap.style.maxWidth = '100%';

                const sel = document.createElement('select');
                sel.id = 'bulkUploadTarget-' + idx;
                sel.name = 'register_nos[]';
                sel.className = 'form-select form-select-sm';
                sel.dataset.remoteArchiveSelect = 'upload';
                sel.dataset.searchUrl = searchUrl;
                sel.dataset.unitId = activeUnitId;
                sel.dataset.valueField = 'register_no';

                const emptyOpt = document.createElement('option');
                emptyOpt.value = '';
                emptyOpt.textContent = '-- Ketik Register / Nama Dokumen --';
                sel.appendChild(emptyOpt);

                let autoMatchedReg = '';
                candidateItems.forEach(function (ci) {
                    const opt = document.createElement('option');
                    opt.value = ci.register_no;
                    opt.textContent = ci.label;
                    if (ci.register_no.toLowerCase() === baseName) {
                        opt.selected = true;
                        autoMatchedReg = ci.register_no;
                    }
                    sel.appendChild(opt);
                });

                selWrap.appendChild(sel);
                row.appendChild(fileLabel);
                row.appendChild(selWrap);
                mappingList.appendChild(row);
                sel.addEventListener('change', updateUploadSummary);

                if (typeof window.initArchiveRemoteSelect === 'function') {
                    const ts = window.initArchiveRemoteSelect(sel, {
                        searchUrl: searchUrl,
                        context: 'upload',
                        unitId: activeUnitId,
                        valueField: 'register_no',
                        placeholder: 'Cari nomor register atau nama dokumen...',
                        getExtraParams: function () {
                            return {
                                tahun: uploadTahunFilter ? uploadTahunFilter.value.trim() : '',
                                box_id: uploadBoxFilter ? uploadBoxFilter.value : '',
                            };
                        },
                    });
                    if (ts) uploadRemoteInstances.push(ts);
                    // Jika nama file belum cocok di 100 pertama, coba cocokkan persis ke server
                    if (!autoMatchedReg && baseName.length >= 4 && ts) {
                        const lookupUrl = new URL(searchUrl, window.location.origin);
                        lookupUrl.searchParams.set('context', 'upload');
                        lookupUrl.searchParams.set('q', baseName);
                        lookupUrl.searchParams.set('per_page', '5');
                        fetch(lookupUrl.toString(), {
                            headers: { 'Accept': 'application/json', 'X-Archive-Unit-Id': activeUnitId },
                        })
                            .then((r) => (r.ok ? r.json() : null))
                            .then((payload) => {
                                if (!payload || String(payload.unit_id || '') !== activeUnitId) return;
                                const exact = (payload.data || []).find(
                                    (item) => String(item.register_no || '').toLowerCase() === baseName
                                );
                                if (exact && !ts.getValue()) {
                                    const enriched = {
                                        ...exact,
                                        id: String(exact.id),
                                        _label: `${exact.register_no} — ${exact.nama_dokumen}`,
                                    };
                                    ts.addOption(enriched);
                                    ts.setValue(exact.register_no, true);
                                    updateUploadSummary();
                                }
                            })
                            .catch(() => {});
                    }
                }
            });
            updateUploadSummary();
        });
    }

    if (uploadForm && typeof window.XMLHttpRequest !== 'undefined' && typeof window.FormData !== 'undefined') {
        const notifyUploadFormState = function (eventName) {
            uploadForm.dispatchEvent(new CustomEvent(eventName, {
                bubbles: true,
                detail: { form: uploadForm },
            }));
        };

        uploadForm.addEventListener('submit', function (e) {
            if (!fileInput || !fileInput.files || fileInput.files.length === 0) return;
            e.preventDefault();
            notifyUploadFormState('arsip:form-submitting');

            if (errorBox) {
                errorBox.classList.add('d-none');
                errorBox.textContent = '';
            }
            if (progressBox) progressBox.classList.remove('d-none');
            if (phaseText) phaseText.textContent = 'Mengirim berkas ke server...';
            if (progressBarWrap) progressBarWrap.classList.add('d-none');
            if (progressBar) {
                progressBar.style.width = '0%';
                progressBar.setAttribute('aria-valuenow', '0');
            }
            if (submitBtn) submitBtn.disabled = true;

            const xhr = new XMLHttpRequest();
            xhr.open('POST', uploadForm.getAttribute('action'), true);
            xhr.setRequestHeader('Accept', 'application/json');
            xhr.setRequestHeader('X-Requested-With', 'XMLHttpRequest');
            if (uploadForm.dataset.unitId) {
                xhr.setRequestHeader('X-Archive-Unit-Id', uploadForm.dataset.unitId);
            }

            xhr.upload.addEventListener('progress', function (ev) {
                if (ev.lengthComputable && ev.total > 0) {
                    const pct = Math.min(100, Math.round((ev.loaded / ev.total) * 100));
                    if (progressBarWrap) progressBarWrap.classList.remove('d-none');
                    if (progressBar) {
                        progressBar.style.width = pct + '%';
                        progressBar.setAttribute('aria-valuenow', String(pct));
                    }
                    if (phaseText) {
                        phaseText.textContent = pct < 100
                            ? `Mengirim berkas (${pct}%)...`
                            : 'Berkas terkirim. Memproses dan memverifikasi di server...';
                    }
                } else if (phaseText) {
                    phaseText.textContent = 'Mengirim berkas ke server...';
                }
            });

            xhr.upload.addEventListener('load', function () {
                if (phaseText) phaseText.textContent = 'Berkas terkirim. Memproses dan memverifikasi di server...';
            });

            const restoreOnFailure = function (msg) {
                notifyUploadFormState('arsip:form-submit-failed');
                if (progressBox) progressBox.classList.add('d-none');
                if (errorBox) {
                    errorBox.textContent = msg;
                    errorBox.classList.remove('d-none');
                }
                if (submitBtn) submitBtn.disabled = false;
            };

            xhr.addEventListener('load', function () {
                let payload = null;
                try {
                    payload = JSON.parse(xhr.responseText || '{}');
                } catch (_) {}

                if (xhr.status >= 200 && xhr.status < 300 && payload && payload.data && payload.data.id) {
                    notifyUploadFormState('arsip:form-clean');
                    if (phaseText) phaseText.textContent = 'Selesai diproses. Membuka detail batch...';
                    window.location.href = (uploadForm.dataset.batchBaseUrl || '/elabel/dynamic/batches') + '/' + payload.data.id;
                    return;
                }

                const firstErr = payload && payload.errors
                    ? Object.values(payload.errors).flat()[0]
                    : (payload && payload.message ? payload.message : 'Unggah massal gagal diproses. Silakan periksa berkas lalu coba lagi.');
                restoreOnFailure(String(firstErr));
            });

            xhr.addEventListener('error', function () {
                restoreOnFailure('Gangguan jaringan saat mengunggah berkas. Kunci idempotensi dipertahankan—Anda dapat mencoba lagi tanpa duplikasi.');
            });

            xhr.addEventListener('abort', function () {
                restoreOnFailure('Pengunggahan berkas dibatalkan. Kunci idempotensi dipertahankan—Anda dapat mencoba lagi tanpa duplikasi.');
            });

            xhr.addEventListener('timeout', function () {
                restoreOnFailure('Waktu unggah berkas habis. Kunci idempotensi dipertahankan—Anda dapat mencoba lagi tanpa duplikasi.');
            });

            xhr.send(new FormData(uploadForm));
        });
    }

    document.querySelectorAll('.js-copy-register').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const regNo = btn.dataset.copyReg || '';
            if (!regNo) return;
            const markCopied = function () {
                const orig = btn.innerHTML;
                btn.innerHTML = '<i class="bi bi-check2 me-1"></i>Tersalin!';
                setTimeout(function () {
                    btn.innerHTML = orig;
                }, 1500);
            };
            if (navigator.clipboard && typeof navigator.clipboard.writeText === 'function') {
                navigator.clipboard.writeText(regNo).then(markCopied);
            } else {
                const ta = document.createElement('textarea');
                ta.value = regNo;
                document.body.appendChild(ta);
                ta.select();
                document.execCommand('copy');
                document.body.removeChild(ta);
                markCopied();
            }
        });
    });
});
</script>
@endpush
@endsection
