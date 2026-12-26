@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-folder-fill me-2 text-primary"></i>Manajemen Map</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.folders.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Tambah Map</h6>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Box Arsip</label>
                    <select name="archive_box_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Box --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}">{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Kode Map</label>
                    <input type="text" name="kode" class="form-control form-control-sm font-monospace" placeholder="MAP-01" required maxlength="50">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Map</label>
                    <input type="text" name="nama" class="form-control form-control-sm" placeholder="Map Surat Tugas Q1" required maxlength="255">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Map</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Box</th>
                                <th>Kode Map</th>
                                <th>Nama Map</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($folders as $folder)
                                <tr>
                                    <td class="ps-3 font-monospace">{{ $folder->box?->nomor_box }}</td>
                                    <td class="font-monospace fw-semibold">{{ $folder->kode }}</td>
                                    <td>{{ $folder->nama }}</td>
                                    <td>
                                        <span class="badge {{ $folder->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                            {{ $folder->active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada map.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
