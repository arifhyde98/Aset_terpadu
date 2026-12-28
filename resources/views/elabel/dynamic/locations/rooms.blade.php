@extends('layouts.app')

@section('content')
@php
    $shouldAutoOpenRoomModal = $errors->any() || session('location_modal_reopen') === 'rooms';
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-door-open-fill me-2 text-primary" aria-hidden="true"></i>Manajemen Ruangan</h4>
            @unless($unitHeaderShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        <button type="button"
                id="btnOpenCreateRoomModal"
                class="btn btn-primary btn-sm"
                data-bs-toggle="modal"
                data-bs-target="#modalCreateRoom">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Ruangan
        </button>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 js-location-fallback-container">
        <summary class="fw-semibold small text-navy">Formulir Tambah Ruangan (tanpa skrip modal)</summary>
        <form method="POST" action="{{ route('elabel.dynamic.rooms.store') }}" class="row g-2 mt-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Kode Ruangan</label>
                <input type="text" name="kode" value="{{ old('kode') }}" class="form-control form-control-sm font-monospace" placeholder="R-01" required maxlength="50">
            </div>
            <div class="col-12 col-md-5">
                <label class="form-label small fw-semibold">Nama Ruangan</label>
                <input type="text" name="nama" value="{{ old('nama') }}" class="form-control form-control-sm" placeholder="Ruang Arsip Aset" required maxlength="255">
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Ruangan</button>
            </div>
        </form>
    </details>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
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
                            <td class="ps-3 font-monospace fw-semibold arsip-break-anywhere">{{ $room->kode }}</td>
                            <td class="arsip-break-anywhere">{{ $room->nama }}</td>
                            <td>{{ $room->racks_count }}</td>
                            <td>
                                <span class="badge {{ $room->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $room->active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada ruangan. Klik <strong>Tambah Ruangan</strong> untuk menambahkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none p-3 d-flex flex-column gap-2" data-mobile-list="rooms">
            @forelse($rooms as $room)
                <div class="arsip-card-item small">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $room->kode }}</span>
                        <span class="badge {{ $room->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} flex-shrink-0">
                            {{ $room->active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $room->nama }}</div>
                    <div class="text-secondary">Jumlah rak: <strong>{{ $room->racks_count }}</strong></div>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Belum ada ruangan. Klik <strong>Tambah Ruangan</strong> untuk menambahkan.</div>
            @endforelse
        </div>
    </div>
</div>

<div class="modal fade" id="modalCreateRoom" tabindex="-1" aria-labelledby="modalCreateRoomTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCreateRoomTitle">
                    <i class="bi bi-door-open me-1 text-primary" aria-hidden="true"></i>Tambah Ruangan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="createRoomForm" method="POST" action="{{ route('elabel.dynamic.rooms.store') }}">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="save_and_add" value="0">
                <div class="modal-body">
                    @if(session('location_modal_reopen') === 'rooms' && session('success'))
                        <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis small py-2 mb-3">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ session('success') }} Silakan tambahkan ruangan berikutnya.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="roomKodeInput" class="form-label small fw-semibold">Kode Ruangan <span class="text-danger">*</span></label>
                        <input id="roomKodeInput"
                               type="text"
                               name="kode"
                               value="{{ old('kode') }}"
                               class="form-control form-control-sm font-monospace @error('kode') is-invalid @enderror"
                               placeholder="R-01"
                               required
                               maxlength="50">
                        @error('kode')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-2">
                        <label for="roomNamaInput" class="form-label small fw-semibold">Nama Ruangan <span class="text-danger">*</span></label>
                        <input id="roomNamaInput"
                               type="text"
                               name="nama"
                               value="{{ old('nama') }}"
                               class="form-control form-control-sm @error('nama') is-invalid @enderror"
                               placeholder="Ruang Arsip Aset"
                               required
                               maxlength="255">
                        @error('nama')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                </div>
                <div class="modal-footer border-top d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-outline-primary btn-sm" data-save-mode="add_another">
                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Simpan &amp; Tambah Lagi
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm" data-save-mode="single">Simpan Ruangan</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.locations.partials.create-modal-script', [
    'modalId' => 'modalCreateRoom',
    'formId' => 'createRoomForm',
    'triggerId' => 'btnOpenCreateRoomModal',
    'focusInputId' => 'roomKodeInput',
    'shouldAutoOpen' => $shouldAutoOpenRoomModal,
    'hasValidationErrors' => $errors->any(),
    'cleanDefaults' => [
        'kode' => '',
        'nama' => '',
    ],
])
@endsection
