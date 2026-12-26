@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-activity me-2 text-primary"></i>Riwayat Aktivitas Arsip Unit</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'reports'])

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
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
                            <td class="ps-3 small">{{ $ev->occurred_at?->timezone('Asia/Makassar')->format('d/m/Y H:i:s') }}</td>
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
        @if($events->hasPages())
            <div class="card-footer bg-white border-0">{{ $events->links() }}</div>
        @endif
    </div>
</div>
@endsection
