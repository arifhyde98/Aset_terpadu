@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">
                <i class="bi bi-collection-fill me-2 text-primary"></i>
                {{ ($filters['digital'] ?? null) === 'missing' ? 'Dokumen Belum Digitalisasi' : 'Seluruh Arsip Unit' }}
            </h4>
            <p class="text-secondary small mb-0">
                {{ ($filters['digital'] ?? null) === 'missing' ? 'Antrean Digitalisasi' : 'Daftar Dokumen' }} · Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(file_exists(public_path('docs/panduan-pengguna-admin-arsip.pdf')))
                <a href="{{ asset('docs/panduan-pengguna-admin-arsip.pdf') }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-book me-1"></i>Panduan PDF
                </a>
            @endif
            @if(auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN && file_exists(resource_path('docs/panduan-pengguna-superadmin.pdf')))
                <a href="{{ route('elabel.dynamic.manual.superadmin') }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">
                    <i class="bi bi-shield-lock me-1"></i>Panduan Superadmin
                </a>
            @endif
            <a href="{{ route('elabel.dynamic.catalog.export', $filters) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-download me-1"></i>Ekspor CSV
            </a>
            <a href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1"></i>Tambah Arsip
            </a>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'catalog'])

    <form method="GET" action="{{ route('elabel.dynamic.catalog.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label for="filterCatalogQ" class="form-label small fw-semibold mb-1">Pencarian</label>
                <input id="filterCatalogQ" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Nomor Register / No. Dokumen / Nama">
            </div>
            <div class="col-6 col-md-2">
                <label for="filterCatalogType" class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select id="filterCatalogType" name="type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected(($filters['type_id'] ?? '') == $t->id)>{{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filterCatalogMedium" class="form-label small fw-semibold mb-1">Bentuk</label>
                <select id="filterCatalogMedium" name="medium" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::MEDIUMS as $m)
                        <option value="{{ $m }}" @selected(($filters['medium'] ?? '') === $m)>{{ $m === 'keduanya' ? 'Fisik & Digital' : ucfirst($m) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filterCatalogTahun" class="form-label small fw-semibold mb-1">Tahun</label>
                <input id="filterCatalogTahun" type="number" name="tahun" value="{{ $filters['tahun'] ?? '' }}" class="form-control form-control-sm" placeholder="2026">
            </div>
            <div class="col-6 col-md-3 d-flex gap-2">
                @if(($filters['digital'] ?? null) === 'missing')
                    <input type="hidden" name="digital" value="missing">
                @endif
                <button type="submit" class="btn btn-primary btn-sm">Terapkan</button>
                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Reset</a>
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Nomor Register</th>
                        <th>Nomor &amp; Nama Dokumen</th>
                        <th>Jenis</th>
                        <th>Bentuk &amp; Status</th>
                        <th>Kondisi Digital</th>
                        <th>Lokasi</th>
                        <th class="text-end pe-3">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $cond = $catalogQuery->digitalCondition($item);
                            $lifecycleMeta = $catalogQuery->lifecycleMeta($item);
                            $locationLabel = $catalogQuery->locationLabel($item);
                            $quickScanState = $catalogQuery->quickScanState($item);
                            $canQuickScan = ($filters['digital'] ?? null) === 'missing'
                                && $quickScanState === 'eligible'
                                && auth()->user()?->can('edit', $item);
                            $detailParams = array_filter(array_merge($filters, [
                                'page' => $items->currentPage() > 1 ? $items->currentPage() : null,
                            ]), static fn ($v) => $v !== null && $v !== '');
                        @endphp
                        <tr id="catalog-item-{{ $item->id }}" tabindex="-1">
                            <td class="ps-3 font-monospace small fw-semibold arsip-break-anywhere">{{ $item->register_no ?: '-' }}</td>
                            <td class="arsip-break-anywhere">
                                <div class="fw-semibold text-navy">{{ $item->nama_dokumen }}</div>
                                <small class="text-secondary">{{ $item->nomor_dokumen }} @if($item->tahun_dokumen) · {{ $item->tahun_dokumen }} @endif</small>
                            </td>
                            <td>{{ $item->archiveType?->nama ?? '-' }}</td>
                            <td>
                                <div class="d-flex flex-wrap gap-1">
                                    <span class="badge bg-light text-dark border">{{ $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst($item->medium) }}</span>
                                    <span class="badge {{ $lifecycleMeta['badge'] }}">{{ $lifecycleMeta['label'] }}</span>
                                </div>
                            </td>
                            <td>
                                @if($cond === 'lengkap')
                                    <span class="badge bg-success-subtle text-success-emphasis">Lengkap</span>
                                @elseif($cond === 'berkas_rusak')
                                    <span class="badge bg-danger-subtle text-danger-emphasis">Berkas Rusak</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Belum Dipindai</span>
                                @endif
                                @if(($filters['digital'] ?? null) === 'missing' && $quickScanState === 'needs_review')
                                    <span class="badge bg-info-subtle text-info-emphasis ms-1">Perlu Tinjau</span>
                                @endif
                            </td>
                            <td class="small {{ ($item->lifecycle ?? 'aktif') === 'keluar' ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace' : 'text-secondary') }}">
                                {{ $locationLabel }}
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    @if($canQuickScan)
                                        <button type="button"
                                                class="btn btn-sm btn-primary js-quick-scan-btn"
                                                data-upload-url="{{ route('elabel.dynamic.items.versions.store', $item) }}"
                                                data-detail-upload-url="{{ route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams)) }}#uploadNewVersionFile"
                                                data-register-no="{{ $item->register_no }}"
                                                data-item-name="{{ $item->nama_dokumen }}">
                                            <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Scan
                                        </button>
                                    @endif
                                    <a href="{{ route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams)) }}" class="btn btn-sm btn-outline-primary">Buka</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">Tidak ada dokumen yang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-lg-none p-3 d-flex flex-column gap-2" data-mobile-list="catalog">
            @forelse($items as $item)
                    @php
                        $cond = $catalogQuery->digitalCondition($item);
                        $lifecycleMeta = $catalogQuery->lifecycleMeta($item);
                        $locationLabel = $catalogQuery->locationLabel($item);
                        $quickScanState = $catalogQuery->quickScanState($item);
                        $canQuickScanMobile = ($filters['digital'] ?? null) === 'missing'
                            && $quickScanState === 'eligible'
                            && auth()->user()?->can('edit', $item);
                        $detailParams = array_filter(array_merge($filters, [
                            'page' => $items->currentPage() > 1 ? $items->currentPage() : null,
                        ]), static fn ($v) => $v !== null && $v !== '');
                    @endphp
                <div class="arsip-card-item small" data-catalog-row="{{ $item->id }}" tabindex="-1">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $item->register_no ?: '-' }}</span>
                        <div class="d-flex flex-wrap gap-1 justify-content-end flex-shrink-0">
                            @if($cond === 'lengkap')
                                <span class="badge bg-success-subtle text-success-emphasis">Lengkap</span>
                            @elseif($cond === 'berkas_rusak')
                                <span class="badge bg-danger-subtle text-danger-emphasis">Berkas Rusak</span>
                            @else
                                <span class="badge bg-warning-subtle text-warning-emphasis">Belum Dipindai</span>
                            @endif
                            @if(($filters['digital'] ?? null) === 'missing' && $quickScanState === 'needs_review')
                                <span class="badge bg-info-subtle text-info-emphasis">Perlu Tinjau</span>
                            @endif
                        </div>
                    </div>
                    <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $item->nama_dokumen }}</div>
                    <div class="text-secondary arsip-break-anywhere mb-2">
                        {{ $item->nomor_dokumen }}@if($item->tahun_dokumen) · {{ $item->tahun_dokumen }}@endif · {{ $item->archiveType?->nama ?? '-' }}
                    </div>
                    <div class="d-flex flex-wrap align-items-center gap-2 mb-2 text-secondary">
                        <span class="badge bg-light text-dark border">{{ $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst($item->medium) }}</span>
                        <span class="badge {{ $lifecycleMeta['badge'] }}">{{ $lifecycleMeta['label'] }}</span>
                        <span class="{{ ($item->lifecycle ?? 'aktif') === 'keluar' ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace' : '') }}">
                            <i class="bi bi-box-seam me-1" aria-hidden="true"></i>{{ $locationLabel }}
                        </span>
                    </div>
                    <div class="d-grid gap-2">
                        @if($canQuickScanMobile)
                            <button type="button"
                                    class="btn btn-primary btn-sm arsip-touch-btn js-quick-scan-btn"
                                    data-upload-url="{{ route('elabel.dynamic.items.versions.store', $item) }}"
                                    data-detail-upload-url="{{ route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams)) }}#uploadNewVersionFile"
                                    data-register-no="{{ $item->register_no }}"
                                    data-item-name="{{ $item->nama_dokumen }}">
                                <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Scan
                            </button>
                        @endif
                        <a href="{{ route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams)) }}" class="btn btn-outline-primary btn-sm arsip-touch-btn">Buka Detail</a>
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Tidak ada dokumen yang sesuai filter.</div>
            @endforelse
        </div>

        @if($items->hasPages())
            <div class="card-footer bg-white border-0">{{ $items->links() }}</div>
        @endif
    </div>
</div>

@if(($filters['digital'] ?? null) === 'missing')
<div class="modal fade" id="modalQuickScanUpload" tabindex="-1" aria-labelledby="modalQuickScanUploadTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalQuickScanUploadTitle">
                    <i class="bi bi-cloud-arrow-up me-1 text-primary" aria-hidden="true"></i>Unggah Scan Cepat
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="quickScanUploadForm" method="POST" action="#" enctype="multipart/form-data">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="kind" value="primary">
                <input type="hidden" name="logical_key" value="main">
                <input type="hidden" name="quick_scan" value="1">
                <input type="hidden" name="return_q" value="{{ $filters['q'] ?? '' }}">
                <input type="hidden" name="return_type_id" value="{{ $filters['type_id'] ?? '' }}">
                <input type="hidden" name="return_tahun" value="{{ $filters['tahun'] ?? '' }}">
                <input type="hidden" name="return_medium" value="{{ $filters['medium'] ?? '' }}">
                <input type="hidden" name="return_access_level" value="{{ $filters['access_level'] ?? '' }}">
                <input type="hidden" name="return_digital" value="missing">
                <input type="hidden" name="return_page" value="{{ $items->currentPage() }}">
                <div class="modal-body">
                    <div class="bg-body-tertiary border rounded-3 p-2 mb-3 small">
                        <div class="text-secondary">Dokumen Tujuan:</div>
                        <div class="fw-bold text-navy font-monospace" id="quickScanRegNo">-</div>
                        <div class="text-body" id="quickScanItemName">-</div>
                    </div>
                    <div class="mb-2">
                        <label for="quickScanFileInput" class="form-label small fw-semibold">Pilih Berkas Scan (PDF / JPG / PNG) <span class="text-danger">*</span></label>
                        <input id="quickScanFileInput" type="file" name="file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>
                        <div class="form-text">Server akan memeriksa ulang izin, status keluar, dan mencegah unggahan ganda.</div>
                    </div>
                </div>
                <div class="modal-footer border-top d-flex justify-content-between">
                    <a id="quickScanDetailLink" href="#" class="btn btn-link btn-sm text-decoration-none px-0">Buka halaman detail</a>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" id="quickScanSubmitBtn" class="btn btn-primary btn-sm">Unggah Berkas</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>
@endif

<script>
document.addEventListener('DOMContentLoaded', function () {
    const focusReturnedCatalogRow = function () {
        const match = window.location.hash.match(/^#catalog-item-(\d+)$/);
        if (!match) return;
        const itemId = match[1];
        const desktopRow = document.getElementById('catalog-item-' + itemId);
        const mobileCard = document.querySelector('[data-catalog-row="' + itemId + '"]');
        const target = (desktopRow && desktopRow.offsetParent !== null) ? desktopRow : mobileCard;
        if (!target) return;
        target.scrollIntoView({ behavior: 'smooth', block: 'center' });
        if (typeof target.focus === 'function') {
            target.focus({ preventScroll: true });
        }
    };

    focusReturnedCatalogRow();
    window.addEventListener('hashchange', focusReturnedCatalogRow);

    const modalEl = document.getElementById('modalQuickScanUpload');
    const formEl = document.getElementById('quickScanUploadForm');
    const fileInput = document.getElementById('quickScanFileInput');
    const regNoEl = document.getElementById('quickScanRegNo');
    const itemNameEl = document.getElementById('quickScanItemName');
    const detailLinkEl = document.getElementById('quickScanDetailLink');
    const submitBtn = document.getElementById('quickScanSubmitBtn');
    let lastTriggerBtn = null;

    if (modalEl && formEl && fileInput) {
        document.querySelectorAll('.js-quick-scan-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                lastTriggerBtn = btn;
                formEl.setAttribute('action', btn.dataset.uploadUrl || '#');
                fileInput.value = '';
                if (regNoEl) regNoEl.textContent = btn.dataset.registerNo || '-';
                if (itemNameEl) itemNameEl.textContent = btn.dataset.itemName || '-';
                if (detailLinkEl) detailLinkEl.setAttribute('href', btn.dataset.detailUploadUrl || '#');
                if (submitBtn) submitBtn.disabled = false;
                bootstrap.Modal.getOrCreateInstance(modalEl).show();
            });
        });

        modalEl.addEventListener('shown.bs.modal', function () {
            fileInput.focus();
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            fileInput.value = '';
            if (lastTriggerBtn && typeof lastTriggerBtn.focus === 'function') {
                lastTriggerBtn.focus();
            }
        });

        formEl.addEventListener('submit', function () {
            if (submitBtn) submitBtn.disabled = true;
        });
    }
});
</script>
@endsection
