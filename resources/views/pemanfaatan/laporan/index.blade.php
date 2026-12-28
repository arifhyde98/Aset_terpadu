@extends('layouts.app')

@section('title', 'Pusat Laporan Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-file-earmark-bar-graph me-2"></i>Pusat Laporan Pemanfaatan BMD</h4>
            <p class="text-muted small mb-0">Ekspor laporan resmi daftar Pemanfaatan BMD &amp; realisasi penerimaan RKUD (Excel &amp; PDF)</p>
        </div>
        <div class="d-flex gap-2">
            <a href="{{ route('pemanfaatan.laporan.exportXlsx', request()->query()) }}" class="btn btn-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Ekspor Excel (.xlsx)
            </a>
            <a href="{{ route('pemanfaatan.laporan.downloadPdf', request()->query()) }}" target="_blank" class="btn btn-danger btn-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i> Cetak PDF Resmi
            </a>
        </div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-lg-8">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body">
                    <form method="GET" action="{{ route('pemanfaatan.laporan.index') }}" class="row g-2 align-items-end">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Bentuk Pemanfaatan</label>
                            <select name="bentuk_pemanfaatan" class="form-select form-select-sm">
                                <option value="">Semua Bentuk</option>
                                @foreach($bentukList as $b)
                                    <option value="{{ $b->value }}" @selected(request('bentuk_pemanfaatan') === $b->value)>{{ $b->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Status</label>
                            <select name="status" class="form-select form-select-sm">
                                <option value="">Semua Status</option>
                                @foreach($statusList as $s)
                                    <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Tahun Kontrak</label>
                            <input type="number" name="tahun_kontrak" value="{{ request('tahun_kontrak') }}" class="form-control form-control-sm" placeholder="Contoh: 2026">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Tahun Kewajiban</label>
                            <input type="number" name="tahun_kewajiban" value="{{ request('tahun_kewajiban') }}" class="form-control form-control-sm" placeholder="Periode tagihan">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">Tahun Penerimaan Kas (RKUD)</label>
                            <input type="number" name="tahun_kas" value="{{ request('tahun_kas', request('tahun')) }}" class="form-control form-control-sm" placeholder="Realisasi kas">
                        </div>
                        @if(in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold mb-1">OPD / Pengguna Barang</label>
                            <select name="opd_id" class="form-select form-select-sm">
                                <option value="">Semua OPD</option>
                                @foreach($opds as $opd)
                                    <option value="{{ $opd->id }}" @selected((string) request('opd_id') === (string) $opd->id)>{{ $opd->nama }}</option>
                                @endforeach
                            </select>
                        </div>
                        @endif
                        <div class="col-md-4 d-flex gap-1">
                            <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-funnel me-1"></i> Filter</button>
                            <a href="{{ route('pemanfaatan.laporan.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-4">
            <div class="card border-0 shadow-sm h-100 bg-primary-subtle">
                <div class="card-body small">
                    <div class="fw-bold text-primary mb-2">Ringkasan Hasil Filter</div>
                    <div class="d-flex justify-content-between mb-1"><span>Jumlah Perjanjian</span><strong>{{ number_format($summary['total']) }} ({{ $summary['aktif'] }} aktif)</strong></div>
                    <div class="d-flex justify-content-between mb-1"><span>Total Nilai Kontrak</span><strong class="font-monospace">Rp {{ number_format($summary['nilai_kontrak'], 0, ',', '.') }}</strong></div>
                    <div class="d-flex justify-content-between"><span>Realisasi RKUD</span><strong class="font-monospace text-success">Rp {{ number_format($summary['total_terbayar'], 0, ',', '.') }}</strong></div>
                </div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>No</th>
                            <th>Kode &amp; Bentuk</th>
                            <th>OPD &amp; Mitra</th>
                            <th>Peruntukan &amp; Objek</th>
                            <th>Masa Berlaku</th>
                            <th class="text-end">Nilai Kontrak</th>
                            <th class="text-end">Realisasi RKUD</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $i => $item)
                            <tr>
                                <td>{{ $items->firstItem() + $i }}</td>
                                <td class="text-nowrap">
                                    <div class="font-monospace fw-bold">{{ $item->kode_pemanfaatan }}</div>
                                    <span class="badge bg-{{ $item->bentuk_pemanfaatan->badgeColor() }}">{{ $item->bentuk_pemanfaatan->shortLabel() }}</span>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $item->opd?->nama ?? '-' }}</div>
                                    <div class="text-muted">{{ $item->mitra?->nama_mitra ?? '-' }}</div>
                                </td>
                                <td>
                                    <div>{{ $item->judul_peruntukan }}</div>
                                    <div class="text-muted">{{ $item->objek->pluck('nama_objek_snapshot')->implode(', ') ?: '-' }}</div>
                                </td>
                                <td class="text-nowrap">{{ $item->tanggal_mulai?->format('d/m/Y') ?? '-' }} &ndash; {{ $item->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td>
                                <td class="text-end font-monospace">Rp {{ number_format((float) $item->nilai_sewa_atau_kontribusi, 0, ',', '.') }}</td>
                                <td class="text-end font-monospace text-success">Rp {{ number_format((float) ($item->total_terbayar ?? 0), 0, ',', '.') }}</td>
                                <td><span class="badge bg-{{ $item->status->badgeColor() }}">{{ $item->status->label() }}</span></td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Tidak ada data untuk dilaporkan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($items->hasPages())
        <div class="card-footer bg-transparent py-2">{{ $items->links() }}</div>
        @endif
    </div>
</div>
@endsection
