@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">
                <i class="bi bi-archive-fill me-2 text-primary"></i>Dashboard Manajemen Arsip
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
                    <i class="bi bi-check2-circle me-1"></i>Terapkan
                </button>
            </form>
        @endif
    </div>

    @if($accessibleUnits->isEmpty())
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-5 text-center">
                <i class="bi bi-shield-lock text-secondary display-5 d-block mb-3"></i>
                <h5 class="fw-bold text-navy mb-2">Belum Ada Penugasan Unit Pengelola Arsip</h5>
                <p class="text-secondary mb-0">
                    Akun Anda belum ditugaskan ke unit pengelola arsip aktif mana pun. Hubungi <strong>Superadmin</strong> untuk penugasan unit.
                </p>
            </div>
        </div>
    @elseif(!$activeUnit)
        <div class="card border-0 shadow-sm rounded-4">
            <div class="card-body p-5 text-center">
                <i class="bi bi-diagram-3 text-primary display-5 d-block mb-3"></i>
                <h5 class="fw-bold text-navy mb-2">Pilih Unit Pengelola Arsip Aktif</h5>
                <p class="text-secondary mb-0">
                    Anda ditugaskan pada {{ $accessibleUnits->count() }} unit. Pilih salah satu unit di pojok kanan atas untuk melihat ringkasan dan mulai bekerja.
                </p>
            </div>
        </div>
    @else
        <div class="bg-body border shadow-sm rounded-3 p-3 d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
            <div>
                <span class="badge bg-primary me-2">{{ $activeUnit->kode }}</span>
                <strong class="text-navy">{{ $activeUnit->nama }}</strong>
                @if($activeUnit->opd)
                    <span class="text-secondary small ms-2">({{ $activeUnit->opd->nama }})</span>
                @endif
            </div>
            <div class="d-flex flex-wrap gap-2">
                <a href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-sm btn-primary">
                    <i class="bi bi-file-earmark-plus me-1"></i>Tambah Arsip
                </a>
                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-folder2-open me-1"></i>Seluruh Arsip
                </a>
                <a href="{{ route('elabel.dynamic.services.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-inbox me-1"></i>Layanan Arsip
                </a>
                <a href="{{ route('elabel.dynamic.movements.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left-right me-1"></i>Pemindahan
                </a>
                <a href="{{ route('elabel.dynamic.forms.index') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-sliders2-vertical me-1"></i>Form Builder
                </a>
            </div>
        </div>

        <div class="row g-3">
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 hover-elevate h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Total Dokumen Unit</div>
                        <div class="fs-3 fw-bold text-navy">{{ number_format($summary['documents_count']) }}</div>
                        <small class="text-muted">Arsip terdaftar pada unit aktif</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 hover-elevate h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Kelengkapan Digital</div>
                        <div class="fs-3 fw-bold text-success">{{ number_format($summary['digital_complete_count']) }}</div>
                        <small class="text-muted">Belum digitalisasi: {{ number_format($summary['digital_missing_count']) }}</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 hover-elevate h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Pinjaman Fisik Aktif</div>
                        <div class="fs-3 fw-bold text-warning">{{ number_format($summary['active_physical_loans_count'] ?? $summary['active_loans_count']) }}</div>
                        <small class="text-muted">Permintaan scan menunggu: {{ number_format($summary['pending_scan_requests_count'] ?? 0) }}</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-6 col-xl-3">
                <div class="card border-0 shadow-sm rounded-4 hover-elevate h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Kapasitas Penyimpanan</div>
                        <div class="fs-3 fw-bold text-info">{{ number_format($summary['box_capacity_total']) }}</div>
                        <small class="text-muted">Total box unit: {{ number_format($summary['box_count']) }}</small>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-3 mt-1">
            <div class="col-12 col-sm-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Pinjaman Terlambat (WITA)</div>
                        <div class="fs-4 fw-bold text-danger">{{ number_format($summary['overdue_loans_count'] ?? 0) }}</div>
                        <small class="text-muted">Pinjaman fisik melewati jatuh tempo</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Dokumen Keluar</div>
                        <div class="fs-4 fw-bold text-secondary">{{ number_format($summary['exited_documents_count'] ?? 0) }}</div>
                        <small class="text-muted">Arsip keluar dari penyimpanan</small>
                    </div>
                </div>
            </div>
            <div class="col-12 col-sm-4">
                <div class="card border-0 shadow-sm rounded-4 h-100">
                    <div class="card-body p-3">
                        <div class="text-secondary small fw-semibold mb-1">Stock Opname Terbuka</div>
                        <div class="fs-4 fw-bold text-primary">{{ number_format($summary['open_inventories_count'] ?? 0) }}</div>
                        <small class="text-muted">Sesi pemeriksaan fisik berjalan</small>
                    </div>
                </div>
            </div>
        </div>

        @if(app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isReportsUnitEnabled($activeUnit->id))
            <div class="d-flex flex-wrap gap-2 mt-3">
                <a href="{{ route('elabel.dynamic.reports.items') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-file-earmark-bar-graph me-1"></i>Rekapitulasi Arsip
                </a>
                <a href="{{ route('elabel.dynamic.reports.storage') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-boxes me-1"></i>Laporan Penyimpanan
                </a>
                <a href="{{ route('elabel.dynamic.reports.loans') }}" class="btn btn-sm btn-outline-primary">
                    <i class="bi bi-journal-check me-1"></i>Laporan Peminjaman
                </a>
            </div>
        @endif
    @endif
</div>
@endsection
