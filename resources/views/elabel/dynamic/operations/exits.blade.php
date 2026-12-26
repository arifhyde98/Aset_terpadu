@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1">
            <i class="bi bi-box-arrow-up-right me-2 text-primary" aria-hidden="true"></i>
            {{ $state === 'open' ? 'Pemulihan Arsip Keluar' : 'Dokumen Keluar' }}
        </h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> (Berkas dan riwayat tetap tersimpan).</p>
    </div>

    <nav aria-label="Filter riwayat arsip keluar" class="mb-3">
        <ul class="nav nav-pills gap-2">
            <li class="nav-item">
                <a class="nav-link py-1 px-3 small {{ $state === 'open' ? 'active' : 'bg-body border text-body' }}"
                   href="{{ route('elabel.dynamic.exits.index', ['state' => 'open']) }}"
                   @if($state === 'open') aria-current="page" @endif>
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Masih keluar
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link py-1 px-3 small {{ $state !== 'open' ? 'active' : 'bg-body border text-body' }}"
                   href="{{ route('elabel.dynamic.exits.index') }}"
                   @if($state !== 'open') aria-current="page" @endif>
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Semua riwayat
                </a>
            </li>
        </ul>
    </nav>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" data-responsive-list="exits">
        <div class="d-none d-lg-flex align-items-center bg-light border-bottom px-3 py-2 small fw-semibold text-secondary">
            <div style="width: 140px;" class="pe-2">Waktu Keluar (WITA)</div>
            <div class="flex-grow-1 pe-2">Dokumen &amp; Alasan</div>
            <div style="width: 150px;" class="pe-2">Lokasi Asal</div>
            <div style="width: 280px;" class="text-end">Pemulihan</div>
        </div>

        <div class="p-3 p-lg-0 d-flex flex-column gap-2 gap-lg-0">
            @forelse($exits as $exit)
                <div class="arsip-card-item border-lg-0 rounded-lg-0 border-bottom px-lg-3 py-lg-2 d-flex flex-column flex-lg-row align-items-lg-center gap-2 small">
                    <div class="text-secondary text-nowrap" style="min-width: 140px;">
                        <span class="d-lg-none text-body-secondary">Keluar: </span>{{ $exit->exited_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}
                    </div>
                    <div class="flex-grow-1 pe-lg-2 arsip-break-anywhere">
                        <div class="fw-semibold text-navy">
                            <span class="font-monospace">{{ $exit->item?->register_no ?: '-' }}</span> — {{ $exit->item?->nama_dokumen ?? '-' }}
                        </div>
                        <div class="text-secondary mt-1">{{ $exit->reason }}</div>
                    </div>
                    <div class="font-monospace text-secondary" style="min-width: 150px;">
                        <span class="d-lg-none text-body-secondary font-sans">Asal: </span>{{ $exit->location_snapshot['nomor_box'] ?? 'Elektronik' }}
                    </div>
                    <div style="min-width: 280px;" class="text-lg-end">
                        @if($exit->restored_at === null)
                            <form method="POST" action="{{ route('elabel.dynamic.exits.restore', $exit) }}" class="d-flex flex-column flex-sm-row gap-2 align-items-stretch align-items-sm-center justify-content-lg-end">
                                @csrf
                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                @if($exit->item?->medium !== 'elektronik')
                                    <label for="restore-box-{{ $exit->id }}" class="visually-hidden">Box pemulihan untuk {{ $exit->item?->register_no }}</label>
                                    <select id="restore-box-{{ $exit->id }}" name="archive_box_id" class="form-select form-select-sm arsip-touch-btn">
                                        @foreach($boxes as $box)
                                            <option value="{{ $box->id }}" @selected(($exit->location_snapshot['archive_box_id'] ?? null) == $box->id)>{{ $box->nomor_box }}</option>
                                        @endforeach
                                    </select>
                                @endif
                                <button type="submit" class="btn btn-sm btn-outline-success text-nowrap arsip-touch-btn">Pulihkan</button>
                            </form>
                        @else
                            <span class="badge bg-success-subtle text-success-emphasis">Dipulihkan {{ $exit->restored_at->timezone('Asia/Makassar')->format('d/m/Y') }}</span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-4">Belum ada catatan arsip keluar.</div>
            @endforelse
        </div>

        @if($exits->hasPages())
            <div class="card-footer bg-white border-0">{{ $exits->links() }}</div>
        @endif
    </div>
</div>
@endsection
