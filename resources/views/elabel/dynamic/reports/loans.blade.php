@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 overflow-hidden arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div class="min-w-0">
            <h4 class="fw-bold mb-0 fs-5 fs-md-4">
                <i class="bi bi-journal-check me-2 text-primary" aria-hidden="true"></i>Laporan Peminjaman &amp; Keterlambatan
            </h4>
            <p class="text-body-secondary small mb-0 mt-1">
                @unless($unitHeaderShown)
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> ·
                @endunless
                Diperbarui: {{ $report['printed_at_wita'] }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalReportGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ route('elabel.dynamic.reports.loans.export', array_merge($filters, ['format' => 'csv'])) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-filetype-csv me-1"></i>Unduh CSV
            </a>
            <a href="{{ route('elabel.dynamic.reports.loans.export', array_merge($filters, ['format' => 'xlsx'])) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
            </a>
            <a href="{{ route('elabel.dynamic.reports.loans.export', array_merge($filters, ['format' => 'pdf'])) }}" target="_blank" class="btn btn-primary btn-sm">
                <i class="bi bi-printer me-1"></i>Cetak PDF
            </a>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'reports'])

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-info-circle-fill me-1"></i>
        Status <strong>Terlambat (Overdue)</strong> dihitung berdasarkan tanggal jatuh tempo terhadap tanggal berjalan zona waktu <strong>WITA (Asia/Makassar)</strong>.
    </div>

    <form method="GET" action="{{ route('elabel.dynamic.reports.loans') }}" class="card border-0 shadow-sm rounded-4 bg-body p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-6 col-md-2">
                <label for="reportLoansJenis" class="form-label small fw-semibold mb-1">Layanan</label>
                <select id="reportLoansJenis" name="jenis_layanan" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="pinjam_fisik" @selected(($filters['jenis_layanan'] ?? '') === 'pinjam_fisik')>Pinjam Fisik</option>
                    <option value="scan_digital" @selected(($filters['jenis_layanan'] ?? '') === 'scan_digital')>Permintaan Scan Digital</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="reportLoansStatus" class="form-label small fw-semibold mb-1">Persetujuan</label>
                <select id="reportLoansStatus" name="status_persetujuan" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="pending" @selected(($filters['status_persetujuan'] ?? '') === 'pending')>Menunggu Persetujuan</option>
                    <option value="approved" @selected(($filters['status_persetujuan'] ?? '') === 'approved')>Disetujui</option>
                    <option value="rejected" @selected(($filters['status_persetujuan'] ?? '') === 'rejected')>Ditolak</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="reportLoansState" class="form-label small fw-semibold mb-1">Kondisi</label>
                <select id="reportLoansState" name="state" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="active" @selected(($filters['state'] ?? '') === 'active')>Sedang Dipinjam</option>
                    <option value="overdue" @selected(($filters['state'] ?? '') === 'overdue')>Terlambat (WITA)</option>
                    <option value="returned" @selected(($filters['state'] ?? '') === 'returned')>Dikembalikan</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="reportLoansDateFrom" class="form-label small fw-semibold mb-1">Dari Tanggal</label>
                <input id="reportLoansDateFrom" type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <label for="reportLoansDateTo" class="form-label small fw-semibold mb-1">Sampai Tanggal</label>
                <input id="reportLoansDateTo" type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                <a href="{{ route('elabel.dynamic.reports.loans') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>

    @php $tot = $report['totals']; @endphp
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Total Transaksi</div>
                <div class="fs-4 fw-bold">{{ $tot['total'] }}</div>
                <div class="text-body-secondary" style="font-size: 0.75rem;">Fisik: {{ $tot['pinjam_fisik'] }} · Scan: {{ $tot['scan_digital'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Disetujui Aktif</div>
                <div class="fs-4 fw-bold text-primary">{{ $tot['approved_active'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Terlambat (Overdue)</div>
                <div class="fs-4 fw-bold text-danger">{{ $tot['overdue'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Sudah Kembali</div>
                <div class="fs-4 fw-bold text-success">{{ $tot['returned'] }}</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-body p-0">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>No. Register &amp; Dokumen</th>
                            <th>Layanan</th>
                            <th>Pemohon</th>
                            <th>Tgl Pinjam / Jatuh Tempo</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $r)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $r['nama_dokumen'] }}</div>
                                    <div class="text-body-secondary font-monospace">{{ $r['register_no'] }} · {{ $r['nomor_dokumen'] }}</div>
                                </td>
                                <td>{{ $r['jenis_layanan'] }}</td>
                                <td>{{ $r['requester_name'] }} <span class="text-body-secondary">({{ $r['requester_org'] ?? '-' }})</span></td>
                                <td>{{ $r['tanggal_pinjam'] }} / {{ $r['due_on'] }}</td>
                                <td>
                                    @if($r['is_overdue'])
                                        <span class="badge bg-danger-subtle text-danger-emphasis">Terlambat</span>
                                    @elseif($r['returned_at_wita'] !== '')
                                        <span class="badge bg-success-subtle text-success-emphasis">Dikembalikan</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ ucfirst($r['status_persetujuan']) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-body-secondary py-4">Tidak ada transaksi peminjaman yang sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-3 d-flex flex-column gap-2">
                @forelse($report['rows'] as $r)
                    <div class="border rounded-3 p-3 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold">{{ $r['register_no'] }}</span>
                            @if($r['is_overdue'])
                                <span class="badge bg-danger-subtle text-danger-emphasis">Terlambat</span>
                            @else
                                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ ucfirst($r['status_persetujuan']) }}</span>
                            @endif
                        </div>
                        <div class="fw-semibold">{{ $r['nama_dokumen'] }}</div>
                        <div class="text-body-secondary">{{ $r['requester_name'] }} · Jatuh tempo: {{ $r['due_on'] }}</div>
                    </div>
                @empty
                    <div class="text-center text-body-secondary py-3">Tidak ada transaksi peminjaman yang sesuai filter.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

@include('elabel.dynamic.reports._guide-modal')
@endsection
