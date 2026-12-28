@extends('layouts.app')

@section('title', 'Data Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-primary">
                <i class="bi bi-journal-check me-2"></i>Data Pemanfaatan BMD
            </h4>
            <p class="text-muted small mb-0">Katalog usulan &amp; perjanjian Pemanfaatan BMD sesuai Permendagri 19/2016 jo. 7/2024</p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('pemanfaatan.laporan.exportXlsx', request()->query()) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i> Excel
            </a>
            <a href="{{ route('pemanfaatan.laporan.downloadPdf', request()->query()) }}" target="_blank" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-file-earmark-pdf me-1"></i> PDF
            </a>
            <a href="{{ route('pemanfaatan.create') }}" class="btn btn-primary btn-sm btn-premium-glow">
                <i class="bi bi-plus-lg me-1"></i> Tambah Pemanfaatan
            </a>
        </div>
    </div>

    <!-- Ringkasan Filter -->
    <div class="row g-2 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Data Sesuai Filter</span>
                    <span class="fw-bold text-primary fs-5">{{ number_format($summary['total']) }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Status Aktif</span>
                    <span class="fw-bold text-success fs-5">{{ number_format($summary['aktif']) }}</span>
                </div>
            </div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm">
                <div class="card-body py-2 px-3 d-flex justify-content-between align-items-center">
                    <span class="small text-muted">Total Nilai Sewa/Kontribusi</span>
                    <span class="fw-bold text-dark font-monospace">Rp {{ number_format($summary['nilai_kontrak'], 0, ',', '.') }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('pemanfaatan.index') }}" class="row g-2 align-items-end">
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">Pencarian</label>
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Kode, peruntukan, no. perjanjian, mitra...">
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Bentuk Pemanfaatan</label>
                    <select name="bentuk_pemanfaatan" class="form-select form-select-sm">
                        <option value="">Semua Bentuk</option>
                        @foreach($bentukList as $b)
                            <option value="{{ $b->value }}" @selected(request('bentuk_pemanfaatan') === $b->value)>{{ $b->shortLabel() }} - {{ $b->label() }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label small fw-semibold mb-1">Status</label>
                    <select name="status" class="form-select form-select-sm">
                        <option value="">Semua Status</option>
                        @foreach($statusList as $s)
                            <option value="{{ $s->value }}" @selected(request('status') === $s->value)>{{ $s->label() }}</option>
                        @endforeach
                    </select>
                </div>
                @if(in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                <div class="col-md-3">
                    <label class="form-label small fw-semibold mb-1">OPD / Pengguna Barang</label>
                    <select name="opd_id" class="form-select form-select-sm">
                        <option value="">Semua OPD</option>
                        @foreach($opds as $opd)
                            <option value="{{ $opd->id }}" @selected((string) request('opd_id') === (string) $opd->id)>{{ $opd->nama }}</option>
                        @endforeach
                    </select>
                </div>
                @endif
                <div class="col-md-2 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill"><i class="bi bi-search me-1"></i> Filter</button>
                    <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-secondary btn-sm" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Katalog -->
    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th style="width: 45px;">No</th>
                            <th>Kode &amp; Bentuk</th>
                            <th>Peruntukan &amp; Objek Aset</th>
                            <th>OPD &amp; Mitra</th>
                            <th>Masa Berlaku</th>
                            <th class="text-end">Nilai &amp; Realisasi</th>
                            <th>Status</th>
                            <th class="text-end text-nowrap">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($items as $idx => $item)
                            <tr>
                                <td>{{ $items->firstItem() + $idx }}</td>
                                <td class="text-nowrap">
                                    <div class="fw-bold font-monospace text-primary">{{ $item->kode_pemanfaatan }}</div>
                                    <span class="badge bg-{{ $item->bentuk_pemanfaatan->badgeColor() }}">{{ $item->bentuk_pemanfaatan->shortLabel() }}</span>
                                    @if($item->perpanjangan_ke > 0)
                                        <span class="badge bg-info-subtle text-info">Ext #{{ $item->perpanjangan_ke }}</span>
                                    @endif
                                </td>
                                <td>
                                    <a href="{{ route('pemanfaatan.show', $item) }}" class="fw-semibold text-decoration-none text-body">
                                        {{ $item->judul_peruntukan }}
                                    </a>
                                    <div class="text-muted mt-1" style="font-size: 0.78rem;">
                                        @foreach($item->objek->take(2) as $obj)
                                            <span class="badge bg-light text-dark border me-1">
                                                {{ strtoupper($obj->jenis_aset) }}: {{ \Illuminate\Support\Str::limit($obj->nama_objek_snapshot, 28) }}
                                            </span>
                                        @endforeach
                                        @if($item->objek->count() > 2)
                                            <span class="text-muted">+{{ $item->objek->count() - 2 }} lainnya</span>
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <div class="fw-semibold">{{ $item->opd?->nama ?? '-' }}</div>
                                    <div class="text-muted"><i class="bi bi-person-badge me-1"></i>{{ $item->mitra?->nama_mitra ?? '-' }}</div>
                                </td>
                                <td class="text-nowrap">
                                    @if($item->tanggal_mulai && $item->tanggal_selesai)
                                        <div>{{ $item->tanggal_mulai->format('d/m/Y') }} &ndash; {{ $item->tanggal_selesai->format('d/m/Y') }}</div>
                                        @if($item->is_overdue)
                                            <span class="badge bg-danger">Lewat {{ abs($item->sisa_hari) }} hari</span>
                                        @elseif($item->isExpiringWithin(90))
                                            <span class="badge bg-warning text-dark">Sisa {{ $item->sisa_hari }} hari</span>
                                        @else
                                            <span class="text-muted">{{ $item->jangka_waktu_bulan }} bulan</span>
                                        @endif
                                    @else
                                        <span class="text-muted">Belum ditetapkan</span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap font-monospace">
                                    @if($item->bentuk_pemanfaatan->hasImbalan())
                                        <div class="fw-semibold">Rp {{ number_format((float) $item->nilai_sewa_atau_kontribusi, 0, ',', '.') }}</div>
                                        <div class="text-success" style="font-size: 0.75rem;">
                                            RKUD: Rp {{ number_format((float) ($item->total_terbayar ?? 0), 0, ',', '.') }}
                                        </div>
                                    @else
                                        <span class="text-muted">Tanpa Imbalan</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-{{ $item->status->badgeColor() }}">{{ $item->status->label() }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <div class="btn-group btn-group-sm">
                                        <button type="button" class="btn btn-outline-info btn-quick-view" data-url="{{ route('pemanfaatan.modal', $item) }}" title="Lihat Ringkas">
                                            <i class="bi bi-eye"></i>
                                        </button>
                                        <a href="{{ route('pemanfaatan.show', $item) }}" class="btn btn-outline-primary" title="Detail Lengkap">
                                            <i class="bi bi-box-arrow-up-right"></i>
                                        </a>
                                        @php
                                            $isAdminRow = in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true);
                                            $canDeleteRow = $isAdminRow
                                                && !$item->isCancelled()
                                                && !in_array($item->status, [
                                                    \App\Enums\Pemanfaatan\StatusPemanfaatan::AKTIF,
                                                    \App\Enums\Pemanfaatan\StatusPemanfaatan::BERAKHIR,
                                                    \App\Enums\Pemanfaatan\StatusPemanfaatan::DIPERPANJANG,
                                                ], true);
                                        @endphp
                                        @if(!$item->isCancelled() && ($isAdminRow || $item->isEditableByTenant()))
                                        <a href="{{ route('pemanfaatan.edit', $item) }}" class="btn btn-outline-warning" title="Edit">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        @endif
                                        @if($canDeleteRow)
                                        <form action="{{ route('pemanfaatan.destroy', $item) }}" method="POST" class="d-inline form-delete-pemanfaatan">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-outline-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="text-center text-muted py-5">
                                    <i class="bi bi-inbox fs-2 d-block mb-2"></i>
                                    Belum ada data Pemanfaatan BMD sesuai filter yang dipilih.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($items->hasPages())
        <div class="card-footer bg-transparent py-2">
            {{ $items->links() }}
        </div>
        @endif
    </div>
</div>

<!-- Modal Quick View -->
<div class="modal fade" id="modalQuickViewPemanfaatan" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold"><i class="bi bi-briefcase me-2 text-primary"></i>Ringkasan Pemanfaatan BMD</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body" id="modalQuickViewBody">
                <div class="text-center py-4 text-muted">Memuat data...</div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalQuickViewPemanfaatan');
    const modalBody = document.getElementById('modalQuickViewBody');
    const bsModal = modalEl ? new bootstrap.Modal(modalEl) : null;

    document.querySelectorAll('.btn-quick-view').forEach(btn => {
        btn.addEventListener('click', function () {
            if (!bsModal) return;
            modalBody.innerHTML = '<div class="text-center py-4 text-muted"><div class="spinner-border spinner-border-sm me-2"></div>Memuat ringkasan...</div>';
            bsModal.show();
            fetch(this.dataset.url, { headers: { 'X-Requested-With': 'XMLHttpRequest' } })
                .then(r => r.text())
                .then(html => { modalBody.innerHTML = html; })
                .catch(() => { modalBody.innerHTML = '<div class="alert alert-danger mb-0">Gagal memuat data ringkasan.</div>'; });
        });
    });

    document.querySelectorAll('.form-delete-pemanfaatan').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (typeof Swal !== 'undefined') {
                Swal.fire({
                    title: 'Hapus data pemanfaatan ini?',
                    text: 'Data akan diarsipkan (soft delete) dan tercatat di audit log.',
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc3545',
                    confirmButtonText: 'Ya, Hapus',
                    cancelButtonText: 'Batal'
                }).then(res => { if (res.isConfirmed) form.submit(); });
            } else if (confirm('Hapus data pemanfaatan ini?')) {
                form.submit();
            }
        });
    });
});
</script>
@endpush
