@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1">
            <i class="bi bi-box-arrow-up-right me-2 text-primary"></i>
            {{ $state === 'open' ? 'Pemulihan Arsip Keluar' : 'Dokumen Keluar' }}
        </h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> (Berkas dan riwayat tetap tersimpan).</p>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Waktu Keluar (WITA)</th>
                        <th>Dokumen</th>
                        <th>Alasan</th>
                        <th>Lokasi Asal</th>
                        <th class="text-end pe-3">Pemulihan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($exits as $exit)
                        <tr>
                            <td class="ps-3 small">{{ $exit->exited_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}</td>
                            <td class="small fw-semibold">{{ $exit->item?->register_no }} — {{ $exit->item?->nama_dokumen }}</td>
                            <td class="small">{{ $exit->reason }}</td>
                            <td class="small font-monospace">{{ $exit->location_snapshot['nomor_box'] ?? 'Elektronik' }}</td>
                            <td class="text-end pe-3">
                                @if($exit->restored_at === null)
                                    <form method="POST" action="{{ route('elabel.dynamic.exits.restore', $exit) }}" class="d-inline-flex gap-1 align-items-center">
                                        @csrf
                                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                        @if($exit->item?->medium !== 'elektronik')
                                            <select name="archive_box_id" class="form-select form-select-sm" style="width: auto;">
                                                @foreach($boxes as $box)
                                                    <option value="{{ $box->id }}" @selected(($exit->location_snapshot['archive_box_id'] ?? null) == $box->id)>{{ $box->nomor_box }}</option>
                                                @endforeach
                                            </select>
                                        @endif
                                        <button type="submit" class="btn btn-sm btn-outline-success">Pulihkan</button>
                                    </form>
                                @else
                                    <span class="badge bg-success-subtle text-success">Dipulihkan {{ $exit->restored_at->timezone('Asia/Makassar')->format('d/m/Y') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada catatan arsip keluar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($exits->hasPages())
            <div class="card-footer bg-white border-0">{{ $exits->links() }}</div>
        @endif
    </div>
</div>
@endsection
