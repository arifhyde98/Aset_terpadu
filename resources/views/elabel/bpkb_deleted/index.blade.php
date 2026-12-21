@extends('layouts.app')

@section('title', 'BPKB Keluar / Soft Delete - eLABEL')

@section('content')
<div class="container-fluid px-0">

    <!-- PAGE HEADER -->
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3 flex-wrap">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-secondary">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dashboard') }}" class="text-decoration-none text-secondary">eLABEL</a></li>
                    <li class="breadcrumb-item active text-navy fw-medium" aria-current="page">BPKB Keluar</li>
                </ol>
            </nav>
            <h4 class="fw-bold text-navy mb-0">Daftar BPKB Keluar (Soft Delete)</h4>
        </div>
        <div class="action-toolbar d-flex flex-wrap gap-2">
            <a href="{{ route('elabel.bpkb-deleted.export', ['status' => $statusFilter ?? 'active']) }}" class="btn btn-outline-success shadow-sm fw-medium d-flex align-items-center gap-2">
                <i class="bi bi-file-earmark-excel"></i> Export Excel
            </a>
            <a href="{{ route('elabel.bpkb.index') }}" class="btn btn-light border fw-medium">
                <i class="bi bi-arrow-left me-1"></i> Kembali ke Katalog BPKB
            </a>
        </div>
    </div>
    <!-- TABLE CARD -->
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header bg-white border-0 py-3 px-4">
            <form action="{{ route('elabel.bpkb-deleted.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-4">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-secondary"></i></span>
                        <input type="text" name="q" value="{{ request('q') }}" class="form-control border-start-0 shadow-none" placeholder="Cari no. polisi, no. BPKB, alasan...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="reason" class="form-select">
                        <option value="">-- Semua Alasan --</option>
                        <option value="Di pinjam" {{ request('reason') === 'Di pinjam' ? 'selected' : '' }}>Di pinjam (Riwayat Lama)</option>
                        <option value="Penjualan" {{ request('reason') === 'Penjualan' ? 'selected' : '' }}>Penjualan</option>
                        <option value="Dihibahkan" {{ request('reason') === 'Dihibahkan' ? 'selected' : '' }}>Dihibahkan</option>
                        <option value="Kendaraan hilang" {{ request('reason') === 'Kendaraan hilang' ? 'selected' : '' }}>Kendaraan hilang</option>
                        <option value="Kendaraan tidak ditemukan" {{ request('reason') === 'Kendaraan tidak ditemukan' ? 'selected' : '' }}>Kendaraan tidak ditemukan</option>
                        <option value="Lainnya" {{ request('reason') === 'Lainnya' ? 'selected' : '' }}>Lainnya</option>
                    </select>
                </div>
                <div class="col-md-3">
                    <select name="status" class="form-select">
                        <option value="active" {{ ($statusFilter ?? 'active') === 'active' ? 'selected' : '' }}>Aktif Keluar</option>
                        <option value="restored" {{ ($statusFilter ?? 'active') === 'restored' ? 'selected' : '' }}>Riwayat Sudah Dikembalikan</option>
                        <option value="all" {{ ($statusFilter ?? 'active') === 'all' ? 'selected' : '' }}>Semua Riwayat</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100 fw-medium">Filter</button>
                    <a href="{{ route('elabel.bpkb-deleted.index') }}" class="btn btn-light border bg-white" title="Reset"><i class="bi bi-arrow-clockwise"></i></a>
                </div>
            </form>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="py-3 px-4 text-center" style="width: 50px;">No.</th>
                        <th class="py-3">No. Polisi / Tahun</th>
                        <th class="py-3">Identitas BPKB</th>
                        <th class="py-3">Alasan Keluar</th>
                        <th class="py-3">Diproses Oleh</th>
                        <th class="py-3 px-4 text-center" style="width: 170px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        <tr>
                            <td class="px-4 text-center fw-medium text-secondary">{{ $loop->iteration }}</td>
                            <td>
                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-3 py-2 fs-6 rounded-3 fw-bold">{{ $item->plate_number }}</span>
                                <div class="small text-secondary mt-1"><i class="bi bi-calendar3 me-1"></i> Tahun {{ $item->year ?: '-' }}</div>
                            </td>
                            <td>
                                <div class="fw-semibold text-navy">{{ $item->no_bpkb ?: '-' }}</div>
                                <div class="small text-secondary">NIBAR: {{ $item->nibar ?: '-' }}</div>
                                @if($item->opd)
                                    <div class="small text-muted">{{ $item->opd->nama }}</div>
                                @endif
                            </td>
                            <td>
                                <span class="badge bg-warning bg-opacity-25 text-dark border border-warning px-2 py-1 fs-7 fw-semibold">{{ $item->reason }}</span>
                                @if($item->isRestored())
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-2 py-1 ms-1">Sudah Dikembalikan</span>
                                @endif
                                @if($item->reason_detail)
                                    <div class="small text-secondary mt-1">{{ Str::limit($item->reason_detail, 40) }}</div>
                                @endif
                            </td>
                            <td>
                                <div class="fw-medium text-dark"><i class="bi bi-person-fill text-secondary me-1"></i> {{ $item->deleter->name ?? 'User #' . $item->deleted_by }}</div>
                                <div class="small text-secondary">{{ $item->deleted_at ? $item->deleted_at->format('d M Y H:i') : '-' }}</div>
                                @if($item->isRestored())
                                    <div class="small text-success mt-1">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i> Restore: {{ $item->restored_at->format('d M Y H:i') }}
                                    </div>
                                @endif
                            </td>
                            <td class="px-4 text-center">
                                <div class="d-flex justify-content-center gap-1">
                                    <a href="{{ route('elabel.bpkb-deleted.show', $item->id) }}" class="btn btn-sm btn-light border text-primary" title="Detail Riwayat">
                                        <i class="bi bi-eye"></i>
                                    </a>

                                    @if($item->pdf_path && !$item->isRestored())
                                        <a href="{{ route('elabel.bpkb-deleted.view-pdf', $item->id) }}" 
                                           data-pdf-preview="true"
                                           data-pdf-url="{{ route('elabel.bpkb-deleted.view-pdf', $item->id) }}"
                                           data-pdf-title="Scan BPKB {{ $item->plate_number }} (Keluar)"
                                           data-pdf-subtitle="No. BPKB: {{ $item->no_bpkb ?: '-' }} | Status: Dikeluarkan"
                                           data-pdf-badge="{{ $item->vehicle_type }}"
                                           class="btn btn-sm btn-light border text-danger" 
                                           title="Lihat Scan BPKB">
                                            <i class="bi bi-file-earmark-pdf"></i>
                                        </a>
                                    @endif

                                    @if($item->support_doc_path)
                                        <a href="{{ route('elabel.bpkb-deleted.view-doc', $item->id) }}" target="_blank" class="btn btn-sm btn-light border text-info" title="Lihat Dokumen Pendukung">
                                            <i class="bi bi-paperclip"></i>
                                        </a>
                                    @endif

                                    @if(!$item->isRestored())
                                        <form action="{{ route('elabel.bpkb-deleted.restore', $item->id) }}" method="POST" class="d-inline" onsubmit="return confirm('Kembalikan BPKB {{ $item->plate_number }} ke katalog aktif?')">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-light border text-success" title="Kembalikan ke Katalog BPKB">
                                                <i class="bi bi-arrow-counterclockwise"></i>
                                            </button>
                                        </form>
                                    @endif

                                    @if(auth()->user()->role === \App\Enums\UserRole::SUPERADMIN && !$item->isRestored())
                                    <form action="{{ route('elabel.bpkb-deleted.destroy', $item->id) }}" method="POST" class="d-inline delete-confirm">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn btn-sm btn-light border text-danger" title="Hapus Permanen">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="bi bi-check-circle fs-2 d-block mb-2 text-success"></i> Tidak ada data BPKB keluar pada filter ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection
