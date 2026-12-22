@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-box-arrow-in-left me-2 text-primary"></i>Pengembalian Arsip Fisik</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Dokumen</th>
                        <th>Box Asal</th>
                        <th>Pemohon</th>
                        <th>Tenggat</th>
                        <th class="text-end pe-3">Catat Pengembalian</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($activeLoans as $loan)
                        <tr>
                            <td class="ps-3 small fw-semibold">{{ $loan->item?->register_no }} — {{ $loan->item?->nama_dokumen }}</td>
                            <td class="small font-monospace">{{ $loan->item?->box?->nomor_box ?? '-' }}</td>
                            <td class="small">{{ $loan->requester_name }}</td>
                            <td class="small">
                                {{ $loan->due_on?->format('d/m/Y') ?? '-' }}
                                @if($loan->isOverdue())
                                    <span class="badge bg-danger ms-1">Terlambat</span>
                                @endif
                            </td>
                            <td class="text-end pe-3">
                                <form method="POST" action="{{ route('elabel.dynamic.services.returned', $loan) }}" class="d-inline-flex gap-1 align-items-center">
                                    @csrf
                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                    <select name="return_condition" class="form-select form-select-sm" style="width: auto;">
                                        <option value="baik">Baik</option>
                                        <option value="rusak_ringan">Rusak Ringan</option>
                                        <option value="rusak_berat">Rusak Berat</option>
                                    </select>
                                    <button type="submit" class="btn btn-sm btn-primary">Terima Kembali</button>
                                </form>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Tidak ada pinjaman fisik aktif yang menunggu pengembalian.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($activeLoans->hasPages())
            <div class="card-footer bg-white border-0">{{ $activeLoans->links() }}</div>
        @endif
    </div>
</div>
@endsection
