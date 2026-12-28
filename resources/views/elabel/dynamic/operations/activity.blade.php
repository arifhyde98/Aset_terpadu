@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="mb-2">
        <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-activity me-2 text-primary" aria-hidden="true"></i>Riwayat Aktivitas Arsip Unit</h4>
        @unless($unitHeaderShown)
            <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        @endunless
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'reports'])

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Waktu (WITA)</th>
                        <th>Aksi</th>
                        <th>Petugas</th>
                        <th>Objek</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($events as $ev)
                        <tr>
                            <td class="ps-3 small text-nowrap">{{ $ev->occurred_at?->timezone('Asia/Makassar')->format('d/m/Y H:i:s') }}</td>
                            <td><span class="badge bg-light text-dark border font-monospace">{{ $ev->action }}</span></td>
                            <td class="small">{{ $ev->actor?->name ?? 'Sistem' }}</td>
                            <td class="small font-monospace">{{ class_basename($ev->subject_type) }} #{{ $ev->subject_id ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada aktivitas tercatat pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-lg-none p-3 d-flex flex-column gap-2" data-mobile-list="activity">
            @forelse($events as $ev)
                <div class="arsip-card-item small">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                        <span class="badge bg-light text-dark border font-monospace arsip-break-anywhere text-wrap text-start">{{ $ev->action }}</span>
                        <span class="text-secondary text-nowrap flex-shrink-0" style="font-size: 0.74rem;">
                            {{ $ev->occurred_at?->timezone('Asia/Makassar')->format('d/m/Y H:i:s') }}
                        </span>
                    </div>
                    <div class="text-navy fw-semibold arsip-break-anywhere">{{ $ev->actor?->name ?? 'Sistem' }}</div>
                    <div class="text-secondary font-monospace arsip-break-anywhere">{{ class_basename($ev->subject_type) }} #{{ $ev->subject_id ?? '-' }}</div>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Belum ada aktivitas tercatat pada unit ini.</div>
            @endforelse
        </div>

        @if($events->hasPages())
            <div class="card-footer bg-white border-0">{{ $events->links() }}</div>
        @endif
    </div>
</div>
@endsection
