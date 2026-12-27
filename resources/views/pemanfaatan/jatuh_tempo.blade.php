@extends('layouts.app')

@section('title', 'Monitoring Jatuh Tempo Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-danger">
                <i class="bi bi-clock-history me-2"></i>Monitoring Jatuh Tempo Pemanfaatan BMD
            </h4>
            <p class="text-muted small mb-0">Pengawasan kontrak aktif yang telah melewati atau mendekati tanggal berakhirnya perjanjian</p>
        </div>
        <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Katalog
        </a>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <a href="{{ route('pemanfaatan.jatuh-tempo', ['mode' => 'overdue']) }}" class="text-decoration-none">
                <div class="card border-0 shadow-sm border-start border-danger border-4 hover-elevate">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">LEWAT JATUH TEMPO (OVERDUE)</div>
                        <div class="fs-3 fw-bold text-danger">{{ number_format($counts['overdue']) }}</div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="{{ route('pemanfaatan.jatuh-tempo', ['mode' => 'segera', 'hari' => 30]) }}" class="text-decoration-none">
                <div class="card border-0 shadow-sm border-start border-warning border-4 hover-elevate">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">BERAKHIR &le; 30 HARI</div>
                        <div class="fs-3 fw-bold text-warning">{{ number_format($counts['30_hari']) }}</div>
                    </div>
                </div>
            </a>
        </div>
        <div class="col-md-4">
            <a href="{{ route('pemanfaatan.jatuh-tempo', ['mode' => 'segera', 'hari' => 90]) }}" class="text-decoration-none">
                <div class="card border-0 shadow-sm border-start border-info border-4 hover-elevate">
                    <div class="card-body py-3">
                        <div class="small text-muted fw-semibold">BERAKHIR &le; 90 HARI</div>
                        <div class="fs-3 fw-bold text-info">{{ number_format($counts['90_hari']) }}</div>
                    </div>
                </div>
            </a>
        </div>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('pemanfaatan.jatuh-tempo') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Tampilkan</label>
                    <select name="mode" class="form-select form-select-sm">
                        <option value="semua" @selected($mode === 'semua')>Lewat Tempo &amp; Mendekati Berakhir</option>
                        <option value="overdue" @selected($mode === 'overdue')>Hanya Lewat Jatuh Tempo</option>
                        <option value="segera" @selected($mode === 'segera')>Hanya Mendekati Berakhir</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Rentang Hari</label>
                    <select name="hari" class="form-select form-select-sm">
                        @foreach([30, 60, 90, 180, 365] as $h)
                            <option value="{{ $h }}" @selected($hari === $h)>{{ $h }} Hari</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Bentuk Pemanfaatan</label>
                    <select name="bentuk_pemanfaatan" class="form-select form-select-sm">
                        <option value="">Semua Bentuk</option>
                        @foreach($bentukList as $b)
                            <option value="{{ $b->value }}" @selected(request('bentuk_pemanfaatan') === $b->value)>{{ $b->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-funnel me-1"></i> Terapkan</button>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Kode &amp; Peruntukan</th>
                            <th>Bentuk</th>
                            <th>OPD &amp; Mitra</th>
                            <th>Tanggal Selesai</th>
                            <th>Sisa Waktu</th>
                            <th>Opsi Perpanjangan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $item)
                            <tr>
                                <td>
                                    <a href="{{ route('pemanfaatan.show', $item) }}" class="fw-bold text-decoration-none font-monospace">{{ $item->kode_pemanfaatan }}</a>
                                    <div class="text-muted">{{ $item->judul_peruntukan }}</div>
                                </td>
                                <td><span class="badge bg-{{ $item->bentuk_pemanfaatan->badgeColor() }}">{{ $item->bentuk_pemanfaatan->shortLabel() }}</span></td>
                                <td>
                                    <div class="fw-semibold">{{ $item->opd?->nama ?? '-' }}</div>
                                    <div class="text-muted">{{ $item->mitra?->nama_mitra ?? '-' }}</div>
                                </td>
                                <td class="text-nowrap fw-semibold">{{ $item->tanggal_selesai?->format('d/m/Y') }}</td>
                                <td class="text-nowrap">
                                    @if($item->is_overdue)
                                        <span class="badge bg-danger">Lewat {{ abs($item->sisa_hari) }} hari</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Sisa {{ $item->sisa_hari }} hari</span>
                                    @endif
                                </td>
                                <td>
                                    @if($item->dapatDiperpanjang())
                                        <span class="badge bg-success-subtle text-success">Dapat Diperpanjang</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Tidak Dapat Diperpanjang</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <a href="{{ route('pemanfaatan.show', $item) }}" class="btn btn-sm btn-outline-primary">Tindak Lanjut</a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="text-center text-muted py-5">Tidak ada kontrak yang memenuhi kriteria jatuh tempo.</td>
                            </tr>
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
