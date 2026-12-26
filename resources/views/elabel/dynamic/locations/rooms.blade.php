@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1"><i class="bi bi-door-open-fill me-2 text-primary"></i>Manajemen Ruangan</h4>
            <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.rooms.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Tambah Ruangan</h6>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Kode Ruangan</label>
                    <input type="text" name="kode" class="form-control form-control-sm font-monospace" placeholder="R-01" required maxlength="50">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Ruangan</label>
                    <input type="text" name="nama" class="form-control form-control-sm" placeholder="Ruang Arsip Aset" required maxlength="255">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Ruangan</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Kode</th>
                                <th>Nama Ruangan</th>
                                <th>Rak</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($rooms as $room)
                                <tr>
                                    <td class="ps-3 font-monospace fw-semibold">{{ $room->kode }}</td>
                                    <td>{{ $room->nama }}</td>
                                    <td>{{ $room->racks_count }}</td>
                                    <td>
                                        <span class="badge {{ $room->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                            {{ $room->active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada ruangan.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
