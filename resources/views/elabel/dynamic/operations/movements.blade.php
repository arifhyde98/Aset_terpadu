@extends('layouts.app')

@section('content')
@php
    $oldItemId = (string) old('archive_item_id', '');
    $oldToBoxId = (string) old('to_box_id', '');
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-arrow-left-right me-2 text-primary" aria-hidden="true"></i>Pemindahan Arsip</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.movements.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Catat Pemindahan</h6>
                <div class="mb-2">
                    <label for="movementArchiveItem" class="form-label small fw-semibold">Dokumen Fisik <span class="text-danger">*</span></label>
                    <select id="movementArchiveItem" name="archive_item_id" class="form-select form-select-sm @error('archive_item_id') is-invalid @enderror" required @error('archive_item_id') aria-invalid="true" aria-describedby="err-movement-item" @enderror>
                        <option value="">-- Pilih Dokumen --</option>
                        @foreach($items as $it)
                            <option value="{{ $it->id }}" @selected($oldItemId === (string) $it->id)>{{ $it->register_no }} — {{ $it->nama_dokumen }}</option>
                        @endforeach
                    </select>
                    @error('archive_item_id')
                        <div id="err-movement-item" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-2">
                    <label for="movementToBox" class="form-label small fw-semibold">Box Tujuan <span class="text-danger">*</span></label>
                    <select id="movementToBox" name="to_box_id" class="form-select form-select-sm @error('to_box_id') is-invalid @enderror" required @error('to_box_id') aria-invalid="true" aria-describedby="err-movement-box" @enderror>
                        <option value="">-- Pilih Box Tujuan --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}" @selected($oldToBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                    @error('to_box_id')
                        <div id="err-movement-box" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-3">
                    <label for="movementReason" class="form-label small fw-semibold">Alasan Pemindahan <span class="text-danger">*</span></label>
                    <textarea id="movementReason" name="reason" rows="2" class="form-control form-control-sm @error('reason') is-invalid @enderror" required maxlength="1000" @error('reason') aria-invalid="true" aria-describedby="err-movement-reason" @enderror>{{ old('reason') }}</textarea>
                    @error('reason')
                        <div id="err-movement-reason" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Pemindahan</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive d-none d-xl-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Waktu (WITA)</th>
                                <th>Dokumen</th>
                                <th>Asal → Tujuan</th>
                                <th>Petugas &amp; Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $m)
                                <tr>
                                    <td class="ps-3 small text-nowrap">{{ $m->moved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}</td>
                                    <td class="small fw-semibold arsip-break-anywhere">{{ $m->item?->register_no }} — {{ $m->item?->nama_dokumen }}</td>
                                    <td class="small font-monospace arsip-break-anywhere">{{ $m->fromBox?->nomor_box ?? '-' }} → {{ $m->toBox?->nomor_box ?? '-' }}</td>
                                    <td class="small arsip-break-anywhere">{{ $m->actor?->name ?? '-' }}: {{ $m->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada riwayat pemindahan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-xl-none p-3 d-flex flex-column gap-2" data-mobile-list="movements">
                    @forelse($records as $m)
                        <div class="arsip-card-item small">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $m->item?->register_no ?: '-' }}</span>
                                <span class="text-secondary flex-shrink-0">{{ $m->moved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</span>
                            </div>
                            <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $m->item?->nama_dokumen ?? '-' }}</div>
                            <div class="font-monospace text-primary arsip-break-anywhere mb-1">
                                {{ $m->fromBox?->nomor_box ?? '-' }} → {{ $m->toBox?->nomor_box ?? '-' }}
                            </div>
                            <div class="text-secondary arsip-break-anywhere">{{ $m->actor?->name ?? '-' }}: {{ $m->reason }}</div>
                        </div>
                    @empty
                        <div class="text-center text-secondary py-3">Belum ada riwayat pemindahan.</div>
                    @endforelse
                </div>
                @if($records->hasPages())
                    <div class="card-footer bg-white border-0">{{ $records->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
