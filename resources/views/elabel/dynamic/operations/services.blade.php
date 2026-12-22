@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-inbox-fill me-2 text-primary"></i>Layanan Arsip</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Dokumen</th>
                        <th>Pemohon</th>
                        <th>Jenis Layanan</th>
                        <th>Tenggat</th>
                        <th>Status</th>
                        <th class="text-end pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($loans as $loan)
                        <tr>
                            <td class="ps-3 small fw-semibold">{{ $loan->item?->register_no }} — {{ $loan->item?->nama_dokumen }}</td>
                            <td class="small">{{ $loan->requester_name }}</td>
                            <td><span class="badge bg-light text-dark border">{{ $loan->jenis_layanan }}</span></td>
                            <td class="small">
                                {{ $loan->due_on?->format('d/m/Y') ?? '-' }}
                                @if($loan->isOverdue())
                                    <span class="badge bg-danger ms-1">Terlambat</span>
                                @endif
                            </td>
                            <td><span class="badge bg-primary-subtle text-primary">{{ strtoupper($loan->status_persetujuan) }}</span></td>
                            <td class="text-end pe-3">
                                @if($loan->status_persetujuan === 'pending')
                                    <form method="POST" action="{{ route('elabel.dynamic.services.approve', $loan) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                        <button type="submit" class="btn btn-sm btn-success">Setujui</button>
                                    </form>
                                    <form method="POST" action="{{ route('elabel.dynamic.services.reject', $loan) }}" class="d-inline">
                                        @csrf
                                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">Tolak</button>
                                    </form>
                                @else
                                    <span class="small text-muted">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada data layanan arsip.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($loans->hasPages())
            <div class="card-footer bg-white border-0">{{ $loans->links() }}</div>
        @endif
    </div>
</div>
@endsection
