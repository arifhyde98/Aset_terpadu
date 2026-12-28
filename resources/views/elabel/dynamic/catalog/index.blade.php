@extends('layouts.app')

@section('content')
<style>
    .arsip-quick-view-scope .arsip-qv-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.04em;
        color: var(--bs-secondary-color, #64748b);
        font-weight: 700;
        margin-bottom: 0.2rem;
    }
    .arsip-quick-view-scope .arsip-qv-value {
        font-size: 0.92rem;
        font-weight: 600;
        color: var(--bs-body-color);
    }
    .arsip-quick-view-scope .arsip-qv-tabs .nav-link {
        font-size: 0.85rem;
        font-weight: 600;
        border: none;
        border-bottom: 2px solid transparent;
        padding: 0.65rem 0.9rem;
        background: transparent;
        color: var(--bs-secondary-color, #64748b);
    }
    .arsip-quick-view-scope .arsip-qv-tabs .nav-link:hover,
    .arsip-quick-view-scope .arsip-qv-tabs .nav-link.active {
        color: var(--bs-primary, #0d6efd);
        border-bottom-color: var(--bs-primary, #0d6efd);
        background: transparent;
    }
    .arsip-quick-view-scope .arsip-qv-timeline {
        position: relative;
        padding-left: 1.5rem;
        list-style: none;
        margin-bottom: 0;
    }
    .arsip-quick-view-scope .arsip-qv-timeline::before {
        content: '';
        position: absolute;
        top: 0;
        bottom: 0;
        left: 0.4rem;
        width: 2px;
        background: var(--bs-border-color, rgba(148, 163, 184, 0.35));
    }
    .arsip-quick-view-scope .arsip-qv-timeline-item {
        position: relative;
        padding-bottom: 1rem;
    }
    .arsip-quick-view-scope .arsip-qv-timeline-item:last-child {
        padding-bottom: 0;
    }
    .arsip-quick-view-scope .arsip-qv-timeline-node {
        position: absolute;
        left: -1.5rem;
        top: 0.25rem;
        width: 14px;
        height: 14px;
        border-radius: 50%;
        border: 2px solid var(--bs-body-bg, #fff);
        box-shadow: 0 0 0 2px rgba(13, 110, 253, 0.25);
    }
    .arsip-qv-title-trigger {
        color: inherit;
        text-decoration: none;
    }
    .arsip-qv-title-trigger:hover,
    .arsip-qv-title-trigger:focus-visible {
        color: var(--bs-primary, #0d6efd);
        text-decoration: underline;
    }
</style>
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
    $isMissingDigital = ($filters['digital'] ?? null) === 'missing';
    $catalogPreservedFilters = array_filter([
        'q' => $filters['q'] ?? null,
        'type_id' => $filters['type_id'] ?? null,
        'medium' => $filters['medium'] ?? null,
        'tahun' => $filters['tahun'] ?? null,
        'access_level' => $filters['access_level'] ?? null,
    ], static fn ($v): bool => $v !== null && $v !== '');
    $catalogAllUrl = route('elabel.dynamic.catalog.index', $catalogPreservedFilters);
    $catalogMissingUrl = route('elabel.dynamic.catalog.index', array_merge($catalogPreservedFilters, ['digital' => 'missing']));
    $dossierReady = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isDossierUnitEnabled($unit->id)
        && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isDossierReady();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="min-w-0">
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4">
                <i class="bi bi-collection-fill me-2 text-primary" aria-hidden="true"></i>{{ $isMissingDigital ? 'Dokumen Belum Digitalisasi' : 'Katalog Arsip' }}
            </h4>
            @unless($unitHeaderShown)
                <p class="text-secondary small mb-0 mt-1">
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
                </p>
            @endunless
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a id="openArchiveRegister" data-unit-id="{{ $unit->id }}" href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Arsip
            </a>
            <a href="{{ route('elabel.dynamic.catalog.export', $filters) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-download me-1" aria-hidden="true"></i>Ekspor CSV
            </a>
            @if(file_exists(public_path('docs/panduan-pengguna-admin-arsip.pdf')))
                <a href="{{ asset('docs/panduan-pengguna-admin-arsip.pdf') }}" target="_blank" rel="noopener" class="btn btn-outline-secondary btn-sm d-none d-sm-inline-flex align-items-center">
                    <i class="bi bi-book me-1" aria-hidden="true"></i>Panduan PDF
                </a>
            @endif
            @if(auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN && file_exists(resource_path('docs/panduan-pengguna-superadmin.pdf')))
                <a href="{{ route('elabel.dynamic.manual.superadmin') }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm d-none d-sm-inline-flex align-items-center">
                    <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>Panduan Superadmin
                </a>
            @endif
        </div>
    </div>

    @include('elabel.dynamic.partials.documents-nojs')

    <form method="GET" action="{{ route('elabel.dynamic.catalog.index') }}" class="card border-0 shadow-sm rounded-4 p-2 p-md-3 mb-2 mb-md-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-6 col-xl-3">
                <label for="filterCatalogQ" class="form-label small fw-semibold mb-1">Cari Dokumen</label>
                <input id="filterCatalogQ" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Perihal, Nomor Dokumen, atau Nomor Register">
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="filterCatalogType" class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select id="filterCatalogType" name="type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected(($filters['type_id'] ?? '') == $t->id)>{{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="filterCatalogMedium" class="form-label small fw-semibold mb-1">Bentuk</label>
                <select id="filterCatalogMedium" name="medium" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::MEDIUMS as $m)
                        <option value="{{ $m }}" @selected(($filters['medium'] ?? '') === $m)>{{ $m === 'keduanya' ? 'Fisik & Digital' : ucfirst($m) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3 col-xl-2">
                <label for="filterCatalogTahun" class="form-label small fw-semibold mb-1">Tahun</label>
                <input id="filterCatalogTahun" type="number" name="tahun" value="{{ $filters['tahun'] ?? '' }}" class="form-control form-control-sm" placeholder="2026">
            </div>
            <div class="col-12 col-sm-6 col-md-4 col-xl-3 d-flex flex-wrap gap-2">
                @if(in_array($filters['access_level'] ?? null, \App\Models\Elabel\Dynamic\ArchiveItem::ACCESS_LEVELS, true))
                    <input type="hidden" name="access_level" value="{{ $filters['access_level'] }}">
                    <span class="small align-self-center">Akses {{ str_replace('_', ' ', $filters['access_level']) }}</span>
                @endif
                @if($isMissingDigital)
                    <input type="hidden" name="digital" value="missing">
                @endif
                <button type="submit" class="btn btn-primary btn-sm flex-fill">Terapkan</button>
                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Reset</a>
            </div>
        </div>

        <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
            <div class="d-flex flex-wrap align-items-center gap-1" role="group" aria-label="Filter cepat katalog">
                <a href="{{ $catalogAllUrl }}"
                   class="btn btn-sm {{ ! $isMissingDigital ? 'btn-primary' : 'btn-outline-secondary' }}"
                   @if(! $isMissingDigital) data-filter-active="1" aria-current="true" @endif>
                    Semua Dokumen
                </a>
                <a href="{{ $catalogMissingUrl }}"
                   class="btn btn-sm {{ $isMissingDigital ? 'btn-primary' : 'btn-outline-secondary' }}"
                   @if($isMissingDigital) data-filter-active="1" aria-current="true" @endif>
                    <i class="bi bi-file-earmark-excel me-1" aria-hidden="true"></i>Belum Digitalisasi
                </a>
            </div>
            <div class="d-flex flex-wrap align-items-center gap-3">
                <a href="{{ route('elabel.dynamic.categories.index') }}" class="text-decoration-none fw-semibold">
                    <i class="bi bi-tags me-1" aria-hidden="true"></i>Jelajahi per jenis
                </a>
                @if($dossierReady)
                    <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="text-decoration-none fw-semibold">
                        <i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Berkas Kegiatan
                    </a>
                @endif
            </div>
        </div>

        <details class="arsip-help-details mt-2 pt-2 border-top">
            <summary class="small fw-semibold text-secondary">
                <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Tips pencarian &amp; penjelasan visibilitas dokumen</span>
            </summary>
            <ul class="small text-secondary mb-0 ps-3 mt-2">
                <li><strong>Contoh pencarian:</strong> ketik potongan nomor (<code>ST-2026</code>), nomor register (<code>REG-...</code>), atau kata kunci perihal lalu klik <em>Terapkan</em>.</li>
                <li><strong>Hak akses:</strong> katalog hanya menampilkan dokumen internal unit aktif dan dokumen sensitif yang telah diberi izin lihat metadata kepada Anda.</li>
                <li><strong>Langkah berikut:</strong> klik judul atau <em>Ringkas</em> untuk melihat ringkasan cepat, atau klik <em>Buka</em> untuk mengelola layanan, pemindahan, dan berkas.</li>
            </ul>
        </details>
    </form>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-xl-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Perihal &amp; Nomor Dokumen</th>
                        <th>Lokasi Penyimpanan</th>
                        <th>Bentuk &amp; Ketersediaan Fisik</th>
                        <th>Kondisi File</th>
                        <th class="text-end pe-3">Tindakan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php
                            $meta = $itemViewMeta[$item->id];
                            $cond = $meta['digital_condition'];
                            $lifecycleMeta = $meta['lifecycle_meta'];
                            $locationLabel = $meta['location_label'];
                            $quickScanState = $meta['quick_scan_state'];
                            $canQuickScan = $meta['can_quick_scan'];
                            $isExited = ($item->lifecycle ?? 'aktif') === 'keluar';
                            $isElectronic = $item->medium === 'elektronik';
                            $physicalStatusText = $isElectronic
                                ? 'Non-fisik (elektronik)'
                                : ($isExited ? 'Keluar dari penyimpanan' : 'Status pinjam: lihat detail');
                            $detailParams = array_filter(array_merge($filters, [
                                'page' => $items->currentPage() > 1 ? $items->currentPage() : null,
                            ]), static fn ($v) => $v !== null && $v !== '');
                            $detailUrl = route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams));
                            $quickViewUrl = route('elabel.dynamic.catalog.show', array_merge(['item' => $item, 'format' => 'quick_view'], $detailParams));
                        @endphp
                        <tr id="catalog-item-{{ $item->id }}" tabindex="-1">
                            <td class="ps-3 arsip-break-anywhere">
                                <button type="button"
                                        class="btn btn-link p-0 text-start fw-semibold text-navy arsip-qv-title-trigger js-catalog-quick-view-btn"
                                        data-quick-view-url="{{ $quickViewUrl }}"
                                        data-detail-url="{{ $detailUrl }}"
                                        data-item-id="{{ $item->id }}"
                                        data-qv-register-no="{{ $item->register_no ?: '-' }}">
                                    {{ $item->nama_dokumen }}
                                </button>
                                <div class="small text-secondary mt-1">
                                    <span>{{ $item->nomor_dokumen }}</span>
                                    @if($item->tahun_dokumen) · {{ $item->tahun_dokumen }} @endif
                                    · {{ $item->archiveType?->nama ?? '-' }}
                                </div>
                                @if($item->register_no)
                                    <div class="font-monospace text-secondary" style="font-size: 0.74rem;">{{ $item->register_no }}</div>
                                @endif
                            </td>
                            <td class="small">
                                <div class="{{ $isExited ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace fw-semibold text-navy' : 'text-secondary') }}">
                                    {{ $locationLabel }}
                                </div>
                                @if(! $isExited && $item->folder)
                                    <div class="text-secondary" style="font-size: 0.76rem;">Map: {{ $item->folder->kode }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="d-flex flex-wrap gap-1 mb-1">
                                    <span class="badge bg-light text-dark border">{{ $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst($item->medium) }}</span>
                                    <span class="badge {{ $lifecycleMeta['badge'] }}">{{ $lifecycleMeta['label'] }}</span>
                                </div>
                                <div class="text-secondary" style="font-size: 0.76rem;">{{ $physicalStatusText }}</div>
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
                            <td class="text-end pe-3 text-nowrap">
                                <div class="d-inline-flex gap-1">
                                    @if($canQuickScan)
                                        <button type="button"
                                                class="btn btn-sm btn-primary js-quick-scan-btn"
                                                data-upload-url="{{ route('elabel.dynamic.items.versions.store', $item) }}"
                                                data-detail-upload-url="{{ $detailUrl }}#uploadNewVersionFile"
                                                data-register-no="{{ $item->register_no }}"
                                                data-item-name="{{ $item->nama_dokumen }}">
                                            <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Scan
                                        </button>
                                    @endif
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary js-catalog-quick-view-btn"
                                            data-quick-view-url="{{ $quickViewUrl }}"
                                            data-detail-url="{{ $detailUrl }}"
                                            data-item-id="{{ $item->id }}"
                                            data-qv-register-no="{{ $item->register_no ?: '-' }}">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Ringkas
                                    </button>
                                    <a href="{{ $detailUrl }}" class="btn btn-sm btn-outline-primary">Buka</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Tidak ada dokumen yang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-xl-none p-3 d-flex flex-column gap-2" data-mobile-list="catalog">
            @forelse($items as $item)
                @php
                    $meta = $itemViewMeta[$item->id];
                    $cond = $meta['digital_condition'];
                    $lifecycleMeta = $meta['lifecycle_meta'];
                    $locationLabel = $meta['location_label'];
                    $quickScanState = $meta['quick_scan_state'];
                    $canQuickScanMobile = $meta['can_quick_scan'];
                    $isExitedMobile = ($item->lifecycle ?? 'aktif') === 'keluar';
                    $isElectronicMobile = $item->medium === 'elektronik';
                    $physicalStatusMobile = $isElectronicMobile
                        ? 'Non-fisik (elektronik)'
                        : ($isExitedMobile ? 'Keluar dari penyimpanan' : 'Status pinjam: lihat detail');
                    $detailParams = array_filter(array_merge($filters, [
                        'page' => $items->currentPage() > 1 ? $items->currentPage() : null,
                    ]), static fn ($v) => $v !== null && $v !== '');
                    $detailUrl = route('elabel.dynamic.catalog.show', array_merge(['item' => $item], $detailParams));
                    $quickViewUrl = route('elabel.dynamic.catalog.show', array_merge(['item' => $item, 'format' => 'quick_view'], $detailParams));
                @endphp
                <div class="arsip-card-item small" data-catalog-row="{{ $item->id }}" tabindex="-1">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <button type="button"
                                class="btn btn-link p-0 text-start fw-semibold text-navy arsip-break-anywhere arsip-qv-title-trigger js-catalog-quick-view-btn"
                                data-quick-view-url="{{ $quickViewUrl }}"
                                data-detail-url="{{ $detailUrl }}"
                                data-item-id="{{ $item->id }}"
                                data-qv-register-no="{{ $item->register_no ?: '-' }}">
                            {{ $item->nama_dokumen }}
                        </button>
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
                    <div class="text-secondary arsip-break-anywhere mb-2">
                        {{ $item->nomor_dokumen }}@if($item->tahun_dokumen) · {{ $item->tahun_dokumen }}@endif · {{ $item->archiveType?->nama ?? '-' }}
                    </div>
                    <div class="border rounded-3 px-2 py-1 mb-2 bg-body-tertiary">
                        <div class="{{ $isExitedMobile ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace fw-semibold text-navy' : 'text-secondary') }}">
                            <i class="bi bi-box-seam me-1" aria-hidden="true"></i>{{ $locationLabel }}@if(! $isExitedMobile && $item->folder) · Map {{ $item->folder->kode }}@endif
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-1 mt-1 text-secondary">
                            <span class="badge bg-light text-dark border">{{ $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst($item->medium) }}</span>
                            <span class="badge {{ $lifecycleMeta['badge'] }}">{{ $lifecycleMeta['label'] }}</span>
                            <span style="font-size: 0.74rem;">{{ $physicalStatusMobile }}</span>
                        </div>
                    </div>
                    <div class="d-grid gap-2">
                        @if($canQuickScanMobile)
                            <button type="button"
                                    class="btn btn-primary btn-sm arsip-touch-btn js-quick-scan-btn"
                                    data-upload-url="{{ route('elabel.dynamic.items.versions.store', $item) }}"
                                    data-detail-upload-url="{{ $detailUrl }}#uploadNewVersionFile"
                                    data-register-no="{{ $item->register_no }}"
                                    data-item-name="{{ $item->nama_dokumen }}">
                                <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Scan
                            </button>
                        @endif
                        <div class="d-flex gap-2">
                            <button type="button"
                                    class="btn btn-outline-secondary btn-sm arsip-touch-btn flex-fill js-catalog-quick-view-btn"
                                    data-quick-view-url="{{ $quickViewUrl }}"
                                    data-detail-url="{{ $detailUrl }}"
                                    data-item-id="{{ $item->id }}"
                                    data-qv-register-no="{{ $item->register_no ?: '-' }}">
                                <i class="bi bi-eye me-1" aria-hidden="true"></i>Lihat Ringkas
                            </button>
                            <a href="{{ $detailUrl }}" class="btn btn-outline-primary btn-sm arsip-touch-btn flex-fill">Buka Detail</a>
                        </div>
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

@include('elabel.dynamic.catalog.partials.register-modal')

<div class="modal fade" id="modalCatalogQuickView" tabindex="-1" aria-labelledby="modalCatalogQuickViewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable modal-fullscreen-md-down">
        <div class="modal-content border-0 shadow rounded-4" id="catalogQuickViewContent">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCatalogQuickViewTitle">Ringkasan Dokumen</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body py-5 text-center text-secondary">
                <div class="spinner-border spinner-border-sm text-primary me-2" role="status" aria-hidden="true"></div>
                Memuat ringkasan dokumen...
            </div>
        </div>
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

    const quickViewModalEl = document.getElementById('modalCatalogQuickView');
    const quickViewContentEl = document.getElementById('catalogQuickViewContent');
    let quickViewController = null;
    let quickViewSeq = 0;
    let lastQuickViewTrigger = null;

    const escapeHtml = function (str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    };

    const renderQuickViewLoading = function (regNo) {
        if (!quickViewContentEl) return;
        quickViewContentEl.innerHTML =
            '<div class="modal-header border-bottom px-4 py-3">' +
                '<div>' +
                    '<div class="small text-secondary font-monospace">' + escapeHtml(regNo || '-') + '</div>' +
                    '<h5 class="modal-title fw-bold text-navy fs-6 mb-0" id="modalCatalogQuickViewTitle">Memuat Ringkasan Dokumen...</h5>' +
                '</div>' +
                '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>' +
            '</div>' +
            '<div class="modal-body py-5 text-center text-secondary">' +
                '<div class="spinner-border text-primary mb-2" role="status" aria-hidden="true"></div>' +
                '<div class="small">Mengambil rincian dokumen dari server...</div>' +
            '</div>';
    };

    const renderQuickViewError = function (title, message, detailUrl) {
        if (!quickViewContentEl) return;
        const safeDetailBtn = detailUrl
            ? '<a href="' + escapeHtml(detailUrl) + '" class="btn btn-outline-primary btn-sm">Buka Halaman Detail</a>'
            : '';
        quickViewContentEl.innerHTML =
            '<div class="modal-header border-bottom px-4 py-3">' +
                '<h5 class="modal-title fw-bold text-danger fs-6 mb-0" id="modalCatalogQuickViewTitle">' + escapeHtml(title) + '</h5>' +
                '<button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>' +
            '</div>' +
            '<div class="modal-body p-4">' +
                '<div class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis rounded-3 small mb-0">' +
                    '<i class="bi bi-exclamation-triangle-fill me-2" aria-hidden="true"></i>' + escapeHtml(message) +
                '</div>' +
            '</div>' +
            '<div class="modal-footer border-top">' +
                safeDetailBtn +
                '<button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Tutup</button>' +
            '</div>';
    };

    if (quickViewModalEl && quickViewContentEl) {
        document.querySelectorAll('.js-catalog-quick-view-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                const url = btn.dataset.quickViewUrl || '';
                const detailUrl = btn.dataset.detailUrl || '';
                const regNo = btn.dataset.qvRegisterNo || '';
                if (!url) return;

                if (modalEl) {
                    const existingScanModal = bootstrap.Modal.getInstance(modalEl);
                    if (existingScanModal) existingScanModal.hide();
                }

                lastQuickViewTrigger = btn;
                if (quickViewController) {
                    quickViewController.abort();
                }
                quickViewController = new AbortController();
                const currentSeq = ++quickViewSeq;

                renderQuickViewLoading(regNo);
                bootstrap.Modal.getOrCreateInstance(quickViewModalEl).show();

                fetch(url, {
                    method: 'GET',
                    headers: {
                        'X-Requested-With': 'XMLHttpRequest',
                        'Accept': 'text/html'
                    },
                    credentials: 'same-origin',
                    signal: quickViewController.signal
                }).then(function (resp) {
                    if (currentSeq !== quickViewSeq) return null;
                    if (!resp.ok) {
                        if (resp.status === 401 || resp.status === 403) {
                            renderQuickViewError(
                                'Akses Ditolak',
                                'Anda tidak memiliki izin untuk melihat rincian dokumen ini pada unit aktif saat ini.',
                                ''
                            );
                        } else if (resp.status === 404) {
                            renderQuickViewError(
                                'Dokumen Tidak Ditemukan',
                                'Dokumen sudah tidak tersedia atau telah berpindah.',
                                ''
                            );
                        } else {
                            renderQuickViewError(
                                'Gagal Memuat Ringkasan',
                                'Server tidak dapat menampilkan ringkasan dokumen saat ini (HTTP ' + resp.status + ').',
                                detailUrl
                            );
                        }
                        return null;
                    }
                    return resp.text();
                }).then(function (html) {
                    if (html === null || currentSeq !== quickViewSeq) return;
                    quickViewContentEl.innerHTML = html;
                }).catch(function (err) {
                    if (err && err.name === 'AbortError') return;
                    if (currentSeq !== quickViewSeq) return;
                    renderQuickViewError(
                        'Koneksi Terputus',
                        'Gagal menghubungi server. Periksa koneksi jaringan Anda lalu coba lagi.',
                        detailUrl
                    );
                });
            });
        });

        quickViewContentEl.addEventListener('click', function (ev) {
            const copyBtn = ev.target.closest('.js-qv-copy-register');
            if (!copyBtn) return;
            const text = copyBtn.getAttribute('data-copy-text') || '';
            if (!text || !navigator.clipboard) return;
            navigator.clipboard.writeText(text).then(function () {
                const icon = copyBtn.querySelector('i');
                if (icon) {
                    icon.className = 'bi bi-check2';
                    window.setTimeout(function () {
                        icon.className = 'bi bi-clipboard';
                    }, 1500);
                }
            }).catch(function () {});
        });

        quickViewModalEl.addEventListener('hidden.bs.modal', function () {
            if (quickViewController) {
                quickViewController.abort();
                quickViewController = null;
            }
            quickViewSeq++;
            quickViewContentEl.innerHTML = '';
            if (lastQuickViewTrigger && document.body.contains(lastQuickViewTrigger) && typeof lastQuickViewTrigger.focus === 'function') {
                lastQuickViewTrigger.focus({ preventScroll: true });
            } else {
                const fallbackHeading = document.querySelector('h4');
                if (fallbackHeading) {
                    fallbackHeading.setAttribute('tabindex', '-1');
                    fallbackHeading.focus({ preventScroll: true });
                }
            }
        });
    }

    if (modalEl && formEl && fileInput) {
        let isQuickScanSubmitting = false;

        document.querySelectorAll('.js-quick-scan-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                if (quickViewModalEl) {
                    const existingQvModal = bootstrap.Modal.getInstance(quickViewModalEl);
                    if (existingQvModal) existingQvModal.hide();
                }
                lastTriggerBtn = btn;
                isQuickScanSubmitting = false;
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
            isQuickScanSubmitting = false;
            fileInput.value = '';
            if (submitBtn) submitBtn.disabled = false;
            if (lastTriggerBtn && typeof lastTriggerBtn.focus === 'function') {
                lastTriggerBtn.focus();
            }
        });

        formEl.addEventListener('submit', function (ev) {
            if (isQuickScanSubmitting) {
                ev.preventDefault();
                return;
            }
            isQuickScanSubmitting = true;
            if (submitBtn) submitBtn.disabled = true;
        });
    }
});
</script>
@endsection
