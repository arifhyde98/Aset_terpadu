@extends('layouts.app')

@section('title', 'Penerimaan & Setoran RKUD (PAD) Pemanfaatan BMD')

@section('content')
@php
    $isAdmin = in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true);
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-success"><i class="bi bi-cash-coin me-2"></i>Penerimaan &amp; Setoran RKUD (PAD)</h4>
            <p class="text-muted small mb-0">Buku bantu tagihan dan realisasi penyetoran sewa/kontribusi Pemanfaatan BMD ke Kas Daerah</p>
        </div>
        <button type="button" class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddSetoran">
            <i class="bi bi-plus-lg me-1"></i> Catat Tagihan / Setoran
        </button>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
                <div class="small text-muted">Total Tagihan</div>
                <div class="fs-5 fw-bold font-monospace">Rp {{ number_format($summary['total_tagihan'], 0, ',', '.') }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
                <div class="small text-muted">Total Masuk RKUD</div>
                <div class="fs-5 fw-bold text-success font-monospace">Rp {{ number_format($summary['total_terbayar'], 0, ',', '.') }}</div>
            </div></div>
        </div>
        <div class="col-md-4">
            <div class="card border-0 shadow-sm"><div class="card-body py-2 px-3">
                <div class="small text-muted">Status Transaksi</div>
                <div class="mt-1">
                    <span class="badge bg-success">{{ $summary['lunas_count'] }} Lunas</span>
                    <span class="badge bg-warning text-dark">{{ $summary['belum_count'] }} Belum/Sebagian</span>
                </div>
            </div></div>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Perjanjian &amp; Mitra</th>
                            <th>Tahun</th>
                            <th>Jenis Setoran</th>
                            <th class="text-end">Tagihan</th>
                            <th class="text-end">Terbayar</th>
                            <th>No. STS / NTPD</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($pembayarans as $b)
                            <tr>
                                <td>
                                    <a href="{{ route('pemanfaatan.show', $b->pemanfaatan_id) }}" class="fw-semibold text-decoration-none font-monospace">
                                        {{ $b->pemanfaatan?->kode_pemanfaatan ?? '-' }}
                                    </a>
                                    <div class="text-muted">{{ $b->pemanfaatan?->mitra?->nama_mitra ?? '-' }}</div>
                                </td>
                                <td class="fw-bold">{{ $b->periode_tahun }}</td>
                                <td>{{ $b->jenis_setoran_label }}</td>
                                <td class="text-end font-monospace">Rp {{ number_format((float) $b->nominal_tagihan, 0, ',', '.') }}</td>
                                <td class="text-end font-monospace text-success fw-semibold">Rp {{ number_format((float) $b->nominal_terbayar, 0, ',', '.') }}</td>
                                <td class="font-monospace">{{ $b->nomor_sts_ntpd ?? '-' }}</td>
                                <td>
                                    <span class="badge bg-{{ $b->status_badge_color }}">{{ $b->status_bayar_label }}</span>
                                    @if($b->verified_at)
                                        <span class="badge bg-primary-subtle text-primary"><i class="bi bi-patch-check-fill"></i></span>
                                    @endif
                                </td>
                                <td class="text-end text-nowrap">
                                    @if($b->file_bukti_path)
                                        <a href="{{ route('pemanfaatan.pembayaran.bukti', $b) }}" target="_blank" class="btn btn-sm btn-outline-info"><i class="bi bi-file-earmark-pdf"></i></a>
                                    @endif
                                    @if($isAdmin && !$b->verified_at && !$b->cancelled_at)
                                        <form method="POST" action="{{ route('pemanfaatan.pembayaran.verify', $b) }}" class="d-inline">
                                            @csrf
                                            <button class="btn btn-sm btn-outline-success" title="Verifikasi Masuk RKUD"><i class="bi bi-check-lg"></i></button>
                                        </form>
                                        <form method="POST" action="{{ route('pemanfaatan.pembayaran.destroy', $b) }}" class="d-inline" onsubmit="return confirm('Hapus draf tagihan belum terverifikasi ini?')">
                                            @csrf @method('DELETE')
                                            <button class="btn btn-sm btn-outline-danger" title="Hapus Draf"><i class="bi bi-trash"></i></button>
                                        </form>
                                    @endif
                                    @if($isAdmin && $b->verified_at && !$b->cancelled_at)
                                        <form method="POST" action="{{ route('pemanfaatan.pembayaran.cancel', $b) }}" class="d-inline" onsubmit="const r = prompt('Masukkan alasan pembatalan setoran terverifikasi (min. 5 karakter):'); if(!r || r.trim().length < 5) return false; this.querySelector('input[name=cancel_reason]').value = r.trim(); return true;">
                                            @csrf
                                            <input type="hidden" name="cancel_reason" value="">
                                            <button class="btn btn-sm btn-outline-secondary" title="Batalkan Setoran (Audit)"><i class="bi bi-x-octagon"></i></button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="8" class="text-center text-muted py-4">Belum ada catatan setoran RKUD.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($pembayarans->hasPages())
        <div class="card-footer bg-transparent py-2">{{ $pembayarans->links() }}</div>
        @endif
    </div>
</div>

<!-- Modal Catat Setoran -->
<div class="modal fade" id="modalAddSetoran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('pemanfaatan.pembayaran.store') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Catat Tagihan / Setoran RKUD</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">Perjanjian Pemanfaatan <span class="text-danger">*</span></label>
                    <select name="pemanfaatan_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Perjanjian --</option>
                        @foreach($pemanfaatanList as $p)
                            <option value="{{ $p->id }}">[{{ $p->kode_pemanfaatan }}] {{ $p->judul_peruntukan }} ({{ $p->mitra?->nama_mitra ?? '-' }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="row g-2">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Jenis Setoran</label>
                        <select name="jenis_setoran" class="form-select form-select-sm" required>
                            @foreach($jenisSetoranList as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Tahun Periode</label>
                        <input type="number" name="periode_tahun" class="form-control form-control-sm" value="{{ now()->year }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Nominal Tagihan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="nominal_tagihan" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Nominal Terbayar (Rp)</label>
                        <input type="number" step="0.01" min="0" name="nominal_terbayar" class="form-control form-control-sm" value="0">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Nomor STS / NTPD</label>
                        <input type="text" name="nomor_sts_ntpd" class="form-control form-control-sm">
                        <div class="form-text">Setoran baru akan berstatus Menunggu Verifikasi hingga disahkan oleh Admin BPKAD.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Bukti Setor (PDF/JPG/PNG)</label>
                        <input type="file" name="file_bukti" class="form-control form-control-sm">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-success">Simpan</button>
            </div>
        </form>
    </div>
</div>
@endsection
