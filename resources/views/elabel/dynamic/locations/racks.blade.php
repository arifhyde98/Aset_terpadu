@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-bookshelf me-2 text-primary"></i>Manajemen Rak</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.racks.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Tambah Rak</h6>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Ruangan</label>
                    <select name="room_id" class="form-select form-select-sm" required>
                        <option value="">-- Pilih Ruangan --</option>
                        @foreach($rooms as $room)
                            <option value="{{ $room->id }}">{{ $room->kode }} — {{ $room->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Kode Rak</label>
                    <input type="text" name="kode" class="form-control form-control-sm font-monospace" placeholder="RAK-A" required maxlength="50">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Jumlah Tingkat</label>
                    <input type="number" name="levels" class="form-control form-control-sm" value="4" min="1" max="20" required>
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Rak</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Ruangan</th>
                                <th>Kode Rak</th>
                                <th>Tingkat</th>
                                <th>Box</th>
                                <th>Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($racks as $rack)
                                <tr>
                                    <td class="ps-3">{{ $rack->room?->kode }} — {{ $rack->room?->nama }}</td>
                                    <td class="font-monospace fw-semibold">{{ $rack->kode }}</td>
                                    <td>{{ $rack->levels }} tingkat</td>
                                    <td>{{ $rack->boxes_count }}</td>
                                    <td>
                                        <span class="badge {{ $rack->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                            {{ $rack->active ? 'Aktif' : 'Nonaktif' }}
                                        </span>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada rak.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection
