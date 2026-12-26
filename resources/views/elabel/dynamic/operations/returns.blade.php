@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-box-arrow-in-left me-2 text-primary" aria-hidden="true"></i>Pengembalian Arsip Fisik</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'services'])

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" data-responsive-list="returns">
        <div class="d-none d-lg-flex align-items-center bg-light border-bottom px-3 py-2 small fw-semibold text-secondary">
            <div class="flex-grow-1 pe-2">Dokumen</div>
            <div style="width: 140px;" class="pe-2">Box Asal</div>
            <div style="width: 160px;" class="pe-2">Pemohon</div>
            <div style="width: 160px;" class="pe-2">Tenggat</div>
            <div style="width: 280px;" class="text-end">Catat Pengembalian</div>
        </div>

        <div class="p-3 p-lg-0 d-flex flex-column gap-2 gap-lg-0">
            @forelse($activeLoans as $loan)
                <div class="arsip-card-item border-lg-0 rounded-lg-0 border-bottom px-lg-3 py-lg-2 d-flex flex-column flex-lg-row align-items-lg-center gap-2 small">
                    <div class="flex-grow-1 pe-lg-2 arsip-break-anywhere">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="font-monospace fw-bold text-navy">{{ $loan->item?->register_no ?: '-' }}</span>
                            @if($loan->isOverdue())
                                <span class="badge bg-danger d-lg-none flex-shrink-0">Terlambat</span>
                            @endif
                        </div>
                        <div class="fw-semibold text-navy">{{ $loan->item?->nama_dokumen ?? '-' }}</div>
                    </div>
                    <div class="text-secondary font-monospace" style="min-width: 140px;">
                        <span class="d-lg-none text-body-secondary font-sans">Box Asal: </span>{{ $loan->item?->box?->nomor_box ?? '-' }}
                    </div>
                    <div class="text-secondary" style="min-width: 160px;">
                        <span class="d-lg-none text-body-secondary">Pemohon: </span>{{ $loan->requester_name }}
                    </div>
                    <div class="text-secondary text-nowrap" style="min-width: 160px;">
                        <span class="d-lg-none text-body-secondary">Tenggat: </span>{{ $loan->due_on?->format('d/m/Y') ?? '-' }}
                        @if($loan->isOverdue())
                            <span class="badge bg-danger ms-1 d-none d-lg-inline-block">Terlambat</span>
                        @endif
                    </div>
                    <div style="min-width: 280px;" class="text-lg-end">
                        <form method="POST" action="{{ route('elabel.dynamic.services.returned', $loan) }}" class="d-flex flex-column flex-sm-row gap-2 align-items-stretch align-items-sm-center justify-content-lg-end">
                            @csrf
                            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                            <label for="return-cond-{{ $loan->id }}" class="visually-hidden">Kondisi pengembalian untuk {{ $loan->item?->register_no }}</label>
                            <select id="return-cond-{{ $loan->id }}" name="return_condition" class="form-select form-select-sm arsip-touch-btn">
                                <option value="baik">Kondisi Baik</option>
                                <option value="rusak_ringan">Rusak Ringan</option>
                                <option value="rusak_berat">Rusak Berat</option>
                            </select>
                            <button type="submit" class="btn btn-sm btn-primary text-nowrap arsip-touch-btn">Terima Kembali</button>
                        </form>
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-4">Tidak ada pinjaman fisik aktif yang menunggu pengembalian.</div>
            @endforelse
        </div>

        @if($activeLoans->hasPages())
            <div class="card-footer bg-white border-0">{{ $activeLoans->links() }}</div>
        @endif
    </div>
</div>
@endsection
