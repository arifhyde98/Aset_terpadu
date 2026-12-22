@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-arrow-left-right me-2 text-primary"></i>Pemindahan Arsip</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.movements.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Catat Pemindahan</h6>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Dokumen Fisik</label>
                    <select name="archive_item_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Dokumen --</option>
                        @foreach($items as $it)
                            <option value="{{ $it->id }}">{{ $it->register_no }} — {{ $it->nama_dokumen }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Box Tujuan</label>
                    <select name="to_box_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Box Tujuan --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}">{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Alasan Pemindahan</label>
                    <textarea name="reason" rows="2" class="form-control form-control-sm" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Pemindahan</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Waktu (WITA)</th>
                                <th>Dokumen</th>
                                <th>Asal → Tujuan</th>
                                <th>Petugas & Alasan</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($records as $m)
                                <tr>
                                    <td class="ps-3 small">{{ $m->moved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }}</td>
                                    <td class="small fw-semibold">{{ $m->item?->register_no }} — {{ $m->item?->nama_dokumen }}</td>
                                    <td class="small font-monospace">{{ $m->fromBox?->nomor_box }} → {{ $m->toBox?->nomor_box }}</td>
                                    <td class="small">{{ $m->actor?->name ?? '-' }}: {{ $m->reason }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada riwayat pemindahan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                @if($records->hasPages())
                    <div class="card-footer bg-white border-0">{{ $records->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>
@endsection
