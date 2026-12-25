@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">
                <i class="bi bi-collection-fill me-2 text-primary"></i>
                {{ ($filters['digital'] ?? null) === 'missing' ? 'Dokumen Belum Digitalisasi' : 'Seluruh Arsip Unit' }}
            </h4>
            <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(file_exists(public_path('docs/panduan-pengguna-admin-arsip.pdf')))
                <a href="{{ asset('docs/panduan-pengguna-admin-arsip.pdf') }}" target="_blank" rel="noopener" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-book me-1"></i>Panduan PDF
                </a>
            @endif
            @if(auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN && file_exists(public_path('docs/panduan-pengguna-superadmin.pdf')))
                <a href="{{ asset('docs/panduan-pengguna-superadmin.pdf') }}" target="_blank" rel="noopener" class="btn btn-outline-dark btn-sm">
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

    @if(($dossierEnabled ?? false) && ($filters['digital'] ?? null) !== 'missing')
        <ul class="nav nav-tabs mb-3" role="tablist">
            <li class="nav-item" role="presentation">
                <a class="nav-link active fw-semibold" href="{{ route('elabel.dynamic.catalog.index') }}" aria-current="page">
                    <i class="bi bi-file-earmark-text me-1"></i>Daftar Dokumen
                </a>
            </li>
            <li class="nav-item" role="presentation">
                <a class="nav-link fw-semibold text-secondary" href="{{ route('elabel.dynamic.dossiers.index') }}">
                    <i class="bi bi-folder2-open me-1"></i>Berkas Kegiatan
                </a>
            </li>
        </ul>
    @endif

    <form method="GET" action="{{ route('elabel.dynamic.catalog.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Pencarian</label>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Register / No. Dokumen / Nama">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select name="type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected(($filters['type_id'] ?? '') == $t->id)>{{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Bentuk</label>
                <select name="medium" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::MEDIUMS as $m)
                        <option value="{{ $m }}" @selected(($filters['medium'] ?? '') === $m)>{{ ucfirst($m) }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tahun</label>
                <input type="number" name="tahun" value="{{ $filters['tahun'] ?? '' }}" class="form-control form-control-sm" placeholder="2026">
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
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">No. Register</th>
                        <th>Nomor & Nama Dokumen</th>
                        <th>Jenis</th>
                        <th>Bentuk</th>
                        <th>Kondisi Digital</th>
                        <th>Lokasi</th>
                        <th class="text-end pe-3">Detail</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $item)
                        @php($cond = $catalogQuery->digitalCondition($item))
                        <tr>
                            <td class="ps-3 font-monospace small fw-semibold">{{ $item->register_no ?: '-' }}</td>
                            <td>
                                <div class="fw-semibold text-navy">{{ $item->nama_dokumen }}</div>
                                <small class="text-secondary">{{ $item->nomor_dokumen }} @if($item->tahun_dokumen) · {{ $item->tahun_dokumen }} @endif</small>
                            </td>
                            <td>{{ $item->archiveType?->nama ?? '-' }}</td>
                            <td><span class="badge bg-light text-dark border">{{ ucfirst($item->medium) }}</span></td>
                            <td>
                                @if($cond === 'lengkap')
                                    <span class="badge bg-success-subtle text-success">Lengkap</span>
                                @elseif($cond === 'berkas_rusak')
                                    <span class="badge bg-danger-subtle text-danger">Berkas Rusak</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning">Belum Dipindai</span>
                                @endif
                            </td>
                            <td class="small font-monospace">{{ $item->box?->nomor_box ?? 'Digital' }}</td>
                            <td class="text-end pe-3">
                                <a href="{{ route('elabel.dynamic.catalog.show', $item) }}" class="btn btn-sm btn-outline-primary">Buka</a>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="7" class="text-center text-secondary py-4">Tidak ada dokumen yang sesuai filter.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($items->hasPages())
            <div class="card-footer bg-white border-0">{{ $items->links() }}</div>
        @endif
    </div>
</div>
@endsection
