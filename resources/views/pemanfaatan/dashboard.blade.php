@extends('layouts.app')

@section('title', 'Dashboard Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-primary">
                <i class="bi bi-briefcase-fill me-2"></i>Dashboard Pemanfaatan BMD
            </h4>
            <p class="text-muted small mb-0">
                Pengelolaan Sewa, Pinjam Pakai, KSP, BGS/BSG, KSPI, &amp; KETUPI sesuai Permendagri No. 19/2016 jo. No. 7/2024
            </p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-table me-1"></i> Data Pemanfaatan
            </a>
            <a href="{{ route('pemanfaatan.create') }}" class="btn btn-primary btn-sm btn-premium-glow">
                <i class="bi bi-plus-lg me-1"></i> Tambah Pemanfaatan
            </a>
        </div>
    </div>

    <!-- KPI Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm hover-elevate h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted small fw-semibold text-uppercase">Total Pemanfaatan</div>
                            <div class="fs-3 fw-bold text-primary mt-1">{{ number_format($stats['total']) }}</div>
                            <div class="small text-muted mt-1">
                                <span class="badge bg-success-subtle text-success">{{ $stats['aktif'] }} Aktif</span>
                                <span class="badge bg-info-subtle text-info">{{ $stats['usulan_proses'] }} Proses</span>
                            </div>
                        </div>
                        <div class="rounded-3 bg-primary-subtle text-primary p-2">
                            <i class="bi bi-journal-check fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm hover-elevate h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted small fw-semibold text-uppercase">Nilai Kontrak Aktif</div>
                            <div class="fs-4 fw-bold text-success mt-1">Rp {{ number_format($stats['nilai_kontrak_aktif'], 0, ',', '.') }}</div>
                            <div class="small text-muted mt-1">Total potensi sewa &amp; kontribusi aktif</div>
                        </div>
                        <div class="rounded-3 bg-success-subtle text-success p-2">
                            <i class="bi bi-cash-stack fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <div class="card border-0 shadow-sm hover-elevate h-100">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="text-muted small fw-semibold text-uppercase">Realisasi RKUD ({{ now()->year }})</div>
                            <div class="fs-4 fw-bold text-primary mt-1">Rp {{ number_format($stats['realisasi_tahun_ini'], 0, ',', '.') }}</div>
                            <div class="small text-muted mt-1">Total akumulasi: Rp {{ number_format($stats['total_terbayar'], 0, ',', '.') }}</div>
                        </div>
                        <div class="rounded-3 bg-info-subtle text-info p-2">
                            <i class="bi bi-bank fs-4"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-6 col-xl-3">
            <a href="{{ route('pemanfaatan.jatuh-tempo') }}" class="text-decoration-none">
                <div class="card border-0 shadow-sm hover-elevate h-100 {{ $stats['overdue'] > 0 ? 'border-start border-danger border-4' : '' }}">
                    <div class="card-body">
                        <div class="d-flex justify-content-between align-items-start">
                            <div>
                                <div class="text-muted small fw-semibold text-uppercase">Perlu Perhatian</div>
                                <div class="fs-3 fw-bold text-danger mt-1">{{ number_format($stats['overdue'] + $stats['akan_berakhir']) }}</div>
                                <div class="small mt-1">
                                    <span class="badge bg-danger">{{ $stats['overdue'] }} Lewat Tempo</span>
                                    <span class="badge bg-warning text-dark">{{ $stats['akan_berakhir'] }} &le; 90 Hari</span>
                                </div>
                            </div>
                            <div class="rounded-3 bg-danger-subtle text-danger p-2">
                                <i class="bi bi-exclamation-triangle-fill fs-4"></i>
                            </div>
                        </div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <!-- Distribusi per Bentuk Pemanfaatan -->
    <div class="row g-3 mb-4">
        <div class="col-lg-5">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-pie-chart-fill text-primary me-2"></i>Rekap per Bentuk Pemanfaatan</h6>
                    <span class="badge bg-light text-dark border">Permendagri 7/2024</span>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Bentuk Pemanfaatan</th>
                                    <th class="text-center">Jumlah</th>
                                    <th class="text-end">Total Nilai</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($bentukList as $b)
                                    @php $row = $stats['per_bentuk']->get($b->value); @endphp
                                    <tr>
                                        <td>
                                            <a href="{{ route('pemanfaatan.index', ['bentuk_pemanfaatan' => $b->value]) }}" class="text-decoration-none fw-semibold">
                                                <span class="badge bg-{{ $b->badgeColor() }} me-1">{{ $b->shortLabel() }}</span>
                                                <span class="text-body">{{ $b->label() }}</span>
                                            </a>
                                        </td>
                                        <td class="text-center fw-bold">{{ $row ? number_format($row->jumlah) : 0 }}</td>
                                        <td class="text-end font-monospace">Rp {{ number_format($row ? (float) $row->total_nilai : 0, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Kontrak Segera Berakhir / Overdue -->
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
                    <h6 class="fw-bold mb-0"><i class="bi bi-clock-history text-danger me-2"></i>Kontrak Aktif Menjelang / Lewat Jatuh Tempo</h6>
                    <a href="{{ route('pemanfaatan.jatuh-tempo') }}" class="btn btn-sm btn-outline-danger">Lihat Semua</a>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Kode &amp; Peruntukan</th>
                                    <th>Mitra</th>
                                    <th>Berakhir</th>
                                    <th class="text-end">Status Tempo</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($segeraBerakhir as $item)
                                    <tr>
                                        <td>
                                            <a href="{{ route('pemanfaatan.show', $item) }}" class="fw-semibold text-decoration-none">
                                                <span class="font-monospace">{{ $item->kode_pemanfaatan }}</span>
                                            </a>
                                            <div class="text-muted text-truncate" style="max-width: 240px;">{{ $item->judul_peruntukan }}</div>
                                        </td>
                                        <td>{{ $item->mitra?->nama_mitra ?? '-' }}</td>
                                        <td class="text-nowrap">{{ $item->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td>
                                        <td class="text-end text-nowrap">
                                            @if($item->is_overdue)
                                                <span class="badge bg-danger">Lewat {{ abs($item->sisa_hari) }} hari</span>
                                            @else
                                                <span class="badge bg-warning text-dark">Sisa {{ $item->sisa_hari }} hari</span>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr>
                                        <td colspan="4" class="text-center text-muted py-4">
                                            <i class="bi bi-check-circle text-success fs-4 d-block mb-1"></i>
                                            Tidak ada kontrak aktif yang mendekati jatuh tempo dalam 90 hari.
                                        </td>
                                    </tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Sebaran per OPD -->
    <div class="card border-0 shadow-sm">
        <div class="card-header bg-transparent border-bottom py-3 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-building text-primary me-2"></i>Sebaran Pemanfaatan BMD per OPD</h6>
            <a href="{{ route('pemanfaatan.laporan.index') }}" class="btn btn-sm btn-outline-primary">
                <i class="bi bi-file-earmark-bar-graph me-1"></i> Pusat Laporan
            </a>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 50px;">No</th>
                            <th>Nama OPD / Pengguna Barang</th>
                            <th class="text-center">Total Pemanfaatan</th>
                            <th class="text-center">Aktif</th>
                            <th class="text-end">Total Nilai Kontrak</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($stats['per_opd'] as $i => $opdRow)
                            <tr>
                                <td>{{ $i + 1 }}</td>
                                <td>
                                    <a href="{{ route('pemanfaatan.index', ['opd_id' => $opdRow->opd_id]) }}" class="text-decoration-none fw-semibold">
                                        {{ $opdRow->opd_nama }}
                                    </a>
                                </td>
                                <td class="text-center fw-bold">{{ number_format($opdRow->total) }}</td>
                                <td class="text-center"><span class="badge bg-success-subtle text-success">{{ number_format($opdRow->aktif) }}</span></td>
                                <td class="text-end font-monospace">Rp {{ number_format((float) $opdRow->total_nilai, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-muted py-4">Belum ada data pemanfaatan BMD tercatat.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
@endsection
