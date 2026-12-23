@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-box-seam-fill me-2 text-primary"></i>Box Arsip Unit & Rak</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.unit-boxes.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Tambah Box Baru</h6>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Jenis Arsip Unit</label>
                    <select name="archive_type_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Jenis Arsip --</option>
                        @foreach($types as $t)
                            <option value="{{ $t->id }}" @selected(old('archive_type_id') == $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Rak Penyimpanan</label>
                    <select name="rack_id" class="form-select form-select-sm">
                        <option value="">-- Tanpa Rak --</option>
                        @foreach($racks as $rack)
                            <option value="{{ $rack->id }}" @selected(old('rack_id') == $rack->id)>
                                {{ $rack->room?->kode }} / {{ $rack->kode }} ({{ $rack->levels }} tingkat)
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Tingkat Rak</label>
                        <input type="number" name="shelf_no" class="form-control form-control-sm" value="{{ old('shelf_no', 1) }}" min="1" max="20">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Kapasitas Maks</label>
                        <input type="number" name="kapasitas_maksimal" class="form-control form-control-sm" value="{{ old('kapasitas_maksimal', $setting->capacity_default) }}" min="1" max="5000">
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Nomor Box</label>
                    <input type="text" name="nomor_box" class="form-control form-control-sm font-monospace" value="{{ old('nomor_box') }}" placeholder="BOX-ASET-001" required maxlength="100">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tahun (opsional)</label>
                    <input type="number" name="tahun" class="form-control form-control-sm" value="{{ old('tahun', date('Y')) }}" min="1900" max="2100">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Box</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Nomor Box</th>
                                <th>Jenis Arsip</th>
                                <th>Lokasi Rak</th>
                                <th>Isi / Kapasitas</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($boxes as $box)
                                <tr>
                                    <td class="ps-3 font-monospace fw-semibold">{{ $box->nomor_box }}</td>
                                    <td class="small">{{ $box->archiveType?->nama ?? '-' }}</td>
                                    <td class="small font-monospace">
                                        @if($box->rack)
                                            {{ $box->rack->room?->kode }} / {{ $box->rack->kode }} / T{{ $box->shelf_no ?? 1 }}
                                        @else
                                            {{ $box->lokasi_rak ?? '-' }}
                                        @endif
                                    </td>
                                    <td class="small">{{ $box->items_count }} / {{ $box->kapasitas_maksimal }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada box pada unit ini.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
