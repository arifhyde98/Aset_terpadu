@extends('layouts.app')

@section('title', 'Detail BPKB Keluar - eLABEL')

@section('content')
<div class="container-fluid px-0">
    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3 flex-wrap">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-secondary">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dashboard') }}" class="text-decoration-none text-secondary">eLABEL</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.bpkb-deleted.index') }}" class="text-decoration-none text-secondary">BPKB Keluar</a></li>
                    <li class="breadcrumb-item active text-navy fw-medium" aria-current="page">{{ $item->plate_number }}</li>
                </ol>
            </nav>
            <h4 class="fw-bold text-navy mb-0">Detail Arsip BPKB Keluar: {{ $item->plate_number }}</h4>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            @if(!$item->isRestored())
                <form action="{{ route('elabel.bpkb-deleted.restore', $item->id) }}" method="POST" onsubmit="return confirm('Kembalikan BPKB {{ $item->plate_number }} ke katalog aktif?')">
                    @csrf
                    <button type="submit" class="btn btn-success fw-semibold">
                        <i class="bi bi-arrow-counterclockwise me-1"></i> Kembalikan ke Katalog Aktif
                    </button>
                </form>
            @endif
            <a href="{{ route('elabel.bpkb-deleted.index') }}" class="btn btn-light border fw-medium">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 py-3 px-4">
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-card-heading text-primary me-2"></i> Identitas BPKB & Kendaraan</h6>
                </div>
                <div class="card-body px-4 pb-4 pt-0">
                    <table class="table table-borderless table-sm mb-0">
                        <tr><th class="text-secondary" style="width: 38%;">No. Polisi</th><td class="fw-bold text-navy">{{ $item->plate_number ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">No. BPKB</th><td>{{ $item->no_bpkb ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">NIBAR</th><td>{{ $item->nibar ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">OPD</th><td>{{ $item->opd->nama ?? '-' }}</td></tr>
                        <tr><th class="text-secondary">Jenis / Tahun</th><td>{{ $item->vehicle_type ?: '-' }} / {{ $item->year ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">Merek / Tipe</th><td>{{ trim(($item->merek ?? '') . ' ' . ($item->tipe ?? '')) ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">No. Rangka</th><td>{{ $item->no_rangka ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">No. Mesin</th><td>{{ $item->no_mesin ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">Isi Silinder / Warna</th><td>{{ $item->isi_silinder ?: '-' }} / {{ $item->warna ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">Pengguna</th><td>{{ $item->pengguna ?: '-' }}</td></tr>
                        <tr><th class="text-secondary">Box Asal</th><td>{{ $item->box_code ?: ('Box #' . ($item->box_id ?: '-')) }}</td></tr>
                    </table>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-header bg-white border-0 py-3 px-4">
                    <h6 class="fw-bold text-navy mb-0"><i class="bi bi-clock-history text-warning me-2"></i> Informasi Keluar & Pemulihan</h6>
                </div>
                <div class="card-body px-4 pb-4 pt-0">
                    <div class="mb-3">
                        <div class="small text-secondary mb-1">Status Arsip</div>
                        @if($item->isRestored())
                            <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-2">Sudah Dikembalikan ke Katalog Aktif</span>
                        @else
                            <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-3 py-2">Aktif Keluar</span>
                        @endif
                    </div>

                    <div class="mb-3">
                        <div class="small text-secondary">Alasan Keluar</div>
                        <div class="fw-semibold text-dark">{{ $item->reason }}</div>
                        @if($item->reason_detail)
                            <div class="small text-muted mt-1">{{ $item->reason_detail }}</div>
                        @endif
                    </div>

                    <div class="mb-3">
                        <div class="small text-secondary">Diproses Keluar Oleh</div>
                        <div class="fw-medium">{{ $item->deleter->name ?? ('User #' . $item->deleted_by) }}</div>
                        <div class="small text-secondary">{{ $item->deleted_at ? $item->deleted_at->format('d M Y H:i') : '-' }}</div>
                    </div>

                    @if($item->isRestored())
                        <div class="mb-3 p-3 rounded-3 bg-success bg-opacity-10 border border-success border-opacity-25">
                            <div class="small text-success fw-semibold">Riwayat Pemulihan (Restore)</div>
                            <div class="small text-dark mt-1">Oleh: {{ $item->restorer->name ?? ('User #' . $item->restored_by) }}</div>
                            <div class="small text-secondary">Waktu: {{ $item->restored_at->format('d M Y H:i') }}</div>
                            @if($item->restore_note)
                                <div class="small text-muted mt-1">Catatan: {{ $item->restore_note }}</div>
                            @endif
                        </div>
                    @endif

                    <div class="d-flex flex-wrap gap-2 mt-3">
                        @if($item->pdf_path && !$item->isRestored())
                            <a href="{{ route('elabel.bpkb-deleted.view-pdf', $item->id) }}" target="_blank" class="btn btn-sm btn-outline-danger fw-medium">
                                <i class="bi bi-file-earmark-pdf me-1"></i> Lihat Scan BPKB
                            </a>
                        @endif
                        @if($item->support_doc_path)
                            <a href="{{ route('elabel.bpkb-deleted.view-doc', $item->id) }}" target="_blank" class="btn btn-sm btn-outline-info fw-medium">
                                <i class="bi bi-paperclip me-1"></i> Lihat Dokumen Pendukung
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
