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
                        <th>Aktivitas</th>
                        <th>Dilakukan oleh</th>
                        <th>Rincian</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($rows as $row)
                        <tr>
                            <td class="ps-3 small text-nowrap">{{ $row['time'] }}</td>
                            <td><span class="fw-semibold text-navy">{{ $row['label'] }}</span></td>
                            <td class="small">{{ $row['actor'] }}</td>
                            <td class="small arsip-break-anywhere">{{ $row['detail'] ?: '—' }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada aktivitas tercatat pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="d-lg-none p-3 d-flex flex-column gap-2" data-mobile-list="activity">
            @forelse($rows as $row)
                <div class="arsip-card-item small">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-1">
                        <span class="fw-semibold text-navy arsip-break-anywhere text-wrap text-start">{{ $row['label'] }}</span>
                        <span class="text-secondary text-nowrap flex-shrink-0" style="font-size: 0.74rem;">
                            {{ $row['time'] }} WITA
                        </span>
                    </div>
                    <div class="arsip-break-anywhere">Oleh {{ $row['actor'] }}</div>
                    @if($row['detail'])
                        <div class="text-secondary arsip-break-anywhere">{{ $row['detail'] }}</div>
                    @endif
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
