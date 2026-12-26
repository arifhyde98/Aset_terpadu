@extends('layouts.app')

@section('content')
@php
    $features = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class);
    $schema = app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class);
    $unitId = $activeUnit?->id;
    $batchReady = $activeUnit && $features->isBatchUnitEnabled($unitId) && $schema->isBatchReady();
    $inventoryReady = $activeUnit && $features->isInventoryUnitEnabled($unitId) && $schema->isInventoryReady();
    $reportsReady = $activeUnit && $features->isReportsUnitEnabled($unitId) && $schema->isOperationalReady();
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">
                <i class="bi bi-archive-fill me-2 text-primary" aria-hidden="true"></i>Dashboard Manajemen Arsip
                <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle fs-6 fw-semibold ms-1 align-middle">Arsip Bidang</span>
            </h4>
            <p class="text-secondary small mb-0">
                Ringkasan operasional arsip bidang berdasarkan unit pengelola arsip aktif Anda.
            </p>
        </div>

        @if($accessibleUnits->isNotEmpty())
            <form method="POST" action="{{ route('elabel.dynamic.active-unit') }}" class="d-flex flex-wrap align-items-center gap-2 w-100" style="max-width: 440px;">
                @csrf
                <label for="activeUnitSelect" class="small fw-semibold text-secondary mb-0 text-nowrap">Unit Aktif:</label>
                <select id="activeUnitSelect" name="unit_id" class="form-select form-select-sm flex-grow-1" style="min-width: 160px;">
                    @if(!$activeUnit)
                        <option value="">-- Pilih Unit Pengelola Arsip --</option>
                    @endif
                    @foreach($accessibleUnits as $unit)
                        <option value="{{ $unit->id }}" @selected($activeUnit && $activeUnit->id === $unit->id)>
                            {{ $unit->kode }} — {{ $unit->nama }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-primary text-nowrap flex-shrink-0">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Terapkan
                </button>
            </form>
        @endif
    </div>

    @if($accessibleUnits->isEmpty())
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-5 text-center">
                <i class="bi bi-shield-lock text-secondary display-5 d-block mb-3" aria-hidden="true"></i>
                <h5 class="fw-bold text-navy mb-2">Belum Ada Penugasan Unit Pengelola Arsip</h5>
                <p class="text-secondary mb-0">
                    Akun Anda belum ditugaskan ke unit pengelola arsip aktif mana pun. Hubungi <strong>Superadmin</strong> untuk penugasan unit.
                </p>
            </div>
        </div>
    @elseif(!$activeUnit)
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-5 text-center">
                <i class="bi bi-diagram-3 text-primary display-5 d-block mb-3" aria-hidden="true"></i>
                <h5 class="fw-bold text-navy mb-2">Pilih Unit Pengelola Arsip Aktif</h5>
                <p class="text-secondary mb-0">
                    Anda ditugaskan pada {{ $accessibleUnits->count() }} unit. Pilih salah satu unit di pojok kanan atas untuk melihat ringkasan dan mulai bekerja.
                </p>
            </div>
        </div>
    @else
        {{-- 1. Identitas Unit Aktif & Pencarian Katalog Cepat --}}
        <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body">
            <div class="card-body p-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div>
                        <span class="badge bg-primary me-2">{{ $activeUnit->kode }}</span>
                        <strong class="text-navy">{{ $activeUnit->nama }}</strong>
                        @if($activeUnit->opd)
                            <span class="text-secondary small ms-2">({{ $activeUnit->opd->nama }})</span>
                        @endif
                    </div>
                    <form method="GET" action="{{ route('elabel.dynamic.catalog.index') }}" class="d-flex gap-2 w-100" style="max-width: 420px;">
                        <label for="dashboardCatalogSearch" class="visually-hidden">Cari dokumen katalog</label>
                        <input id="dashboardCatalogSearch" type="search" name="q" class="form-control form-control-sm" placeholder="Cari Nomor Register, nomor, atau nama dokumen...">
                        <button type="submit" class="btn btn-sm btn-primary text-nowrap">
                            <i class="bi bi-search me-1" aria-hidden="true"></i>Cari
                        </button>
                    </form>
                </div>

                {{-- 2. Aksi Cepat Sesuai Izin & Sakelar Fitur --}}
                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-sm btn-primary arsip-touch-btn">
                        <i class="bi bi-file-earmark-plus me-1" aria-hidden="true"></i>Tambah Arsip
                    </a>
                    @if($batchReady)
                        <a href="{{ route('elabel.dynamic.imports.index') }}" class="btn btn-sm btn-outline-primary arsip-touch-btn">
                            <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Impor
                        </a>
                        <a href="{{ route('elabel.dynamic.uploads.index') }}" class="btn btn-sm btn-outline-primary arsip-touch-btn">
                            <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Massal
                        </a>
                    @endif
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik']) }}" class="btn btn-sm btn-outline-secondary arsip-touch-btn">
                        <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Peminjaman
                    </a>
                    <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-sm btn-outline-secondary arsip-touch-btn">
                        <i class="bi bi-box-arrow-in-left me-1" aria-hidden="true"></i>Pengembalian
                    </a>
                    @if($inventoryReady)
                        <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-sm btn-outline-secondary arsip-touch-btn">
                            <i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>Stock Opname
                        </a>
                    @endif
                </div>
            </div>
        </div>

        {{-- 3. Daftar Pekerjaan yang Perlu Ditindaklanjuti (Klik langsung ke daftar tujuan) --}}
        <h6 class="fw-bold text-navy mb-2">Pekerjaan Operasional</h6>
        <div class="row g-3 mb-3">
            <div class="col-12 col-sm-6 col-xl-4">
                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Seluruh Dokumen</span>
                            <i class="bi bi-arrow-right text-primary" aria-hidden="true"></i>
                        </div>
                        <div class="fs-3 fw-bold text-navy">{{ number_format($summary['documents_count']) }}</div>
                        <small class="text-muted">Arsip terdaftar dalam izin Anda pada unit aktif</small>
                    </div>
                </a>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <a href="{{ route('elabel.dynamic.catalog.index', ['digital' => 'missing']) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Belum Digitalisasi</span>
                            <i class="bi bi-arrow-right text-warning" aria-hidden="true"></i>
                        </div>
                        <div class="fs-3 fw-bold text-warning">{{ number_format($summary['digital_missing_count']) }}</div>
                        <small class="text-muted">Dokumen fisik/keduanya yang belum punya berkas digital utama</small>
                    </div>
                </a>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital', 'status' => 'pending']) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Permintaan Scan Menunggu</span>
                            <i class="bi bi-arrow-right text-primary" aria-hidden="true"></i>
                        </div>
                        <div class="fs-3 fw-bold text-primary">{{ number_format($summary['pending_scan_requests_count'] ?? 0) }}</div>
                        <small class="text-muted">Menunggu persetujuan petugas</small>
                    </div>
                </a>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Pinjaman Fisik Aktif</span>
                            <i class="bi bi-arrow-right text-warning" aria-hidden="true"></i>
                        </div>
                        <div class="fs-3 fw-bold text-warning">{{ number_format($summary['active_physical_loans_count'] ?? $summary['active_loans_count']) }}</div>
                        <small class="text-muted">Sedang dipinjam dan belum dikembalikan</small>
                    </div>
                </a>
            </div>

            <div class="col-12 col-sm-6 col-xl-4">
                <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => 1]) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Pinjaman Terlambat (WITA)</span>
                            <i class="bi bi-arrow-right text-danger" aria-hidden="true"></i>
                        </div>
                        <div class="fs-3 fw-bold text-danger">{{ number_format($summary['overdue_loans_count'] ?? 0) }}</div>
                        <small class="text-muted">Pinjaman fisik aktif melewati jatuh tempo hari ini (WITA)</small>
                    </div>
                </a>
            </div>

            @if($inventoryReady)
                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="{{ route('elabel.dynamic.inventories.index', ['state' => 'open']) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Stock Opname Berjalan</span>
                                <i class="bi bi-arrow-right text-primary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-3 fw-bold text-primary">{{ number_format($summary['open_inventories_count'] ?? 0) }}</div>
                            <small class="text-muted">Sesi pemeriksaan fisik terbuka</small>
                        </div>
                    </a>
                </div>
            @endif
        </div>

        {{-- 4. Ringkasan Tambahan & Laporan --}}
        <h6 class="fw-bold text-navy mb-2">Ringkasan Penyimpanan &amp; Laporan</h6>
        <div class="row g-3">
            <div class="col-12 col-sm-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Kelengkapan Digital</div>
                        <div class="fs-4 fw-bold text-success">{{ number_format($summary['digital_complete_count']) }}</div>
                        <small class="text-muted">Dokumen dengan berkas digital terisi</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Kapasitas Penyimpanan</div>
                        <div class="fs-4 fw-bold text-info">{{ number_format($summary['box_capacity_total']) }}</div>
                        <small class="text-muted">Total box unit: {{ number_format($summary['box_count']) }}</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <a href="{{ route('elabel.dynamic.exits.index', ['state' => 'open']) }}" class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-secondary small fw-semibold">Dokumen Keluar</span>
                            <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                        </div>
                        <div class="fs-4 fw-bold text-secondary">{{ number_format($summary['exited_documents_count'] ?? 0) }}</div>
                        <small class="text-muted">Arsip yang masih keluar dari penyimpanan</small>
                    </div>
                </a>
            </div>
        </div>

        @if($reportsReady)
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="{{ route('elabel.dynamic.reports.items') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-file-earmark-bar-graph me-1" aria-hidden="true"></i>Rekapitulasi Arsip
                </a>
                <a href="{{ route('elabel.dynamic.reports.storage') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-boxes me-1" aria-hidden="true"></i>Laporan Penyimpanan
                </a>
                <a href="{{ route('elabel.dynamic.reports.loans') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-journal-check me-1" aria-hidden="true"></i>Laporan Peminjaman
                </a>
            </div>
        @endif
    @endif
</div>
@endsection
