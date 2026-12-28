@extends('layouts.app')

@section('content')
@php
    $preservedRack = session('location_modal_preserve', []);
    $isRackReopen = session('location_modal_reopen') === 'racks';
    $shouldAutoOpenRackModal = $errors->any() || $isRackReopen;
    $selectedRoomId = (string) old('room_id', $isRackReopen ? ($preservedRack['room_id'] ?? '') : '');
    $selectedLevels = old('levels', $isRackReopen ? ($preservedRack['levels'] ?? 4) : 4);
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-bookshelf me-2 text-primary" aria-hidden="true"></i>Manajemen Rak</h4>
            @unless($unitHeaderShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        <button type="button"
                id="btnOpenCreateRackModal"
                class="btn btn-primary btn-sm"
                data-bs-toggle="modal"
                data-bs-target="#modalCreateRack">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Rak
        </button>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 js-location-fallback-container">
        <summary class="fw-semibold small text-navy">Formulir Tambah Rak (tanpa skrip modal)</summary>
        <form method="POST" action="{{ route('elabel.dynamic.racks.store') }}" class="row g-2 mt-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Ruangan</label>
                <select name="room_id" class="form-select form-select-sm" required>
                    <option value="">-- Pilih Ruangan --</option>
                    @foreach($rooms as $room)
                        <option value="{{ $room->id }}" @selected($selectedRoomId === (string) $room->id)>{{ $room->kode }} — {{ $room->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold">Kode Rak</label>
                <input type="text" name="kode" value="{{ old('kode') }}" class="form-control form-control-sm font-monospace" placeholder="RAK-A" required maxlength="50">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold">Tingkat</label>
                <input type="number" name="levels" value="{{ $selectedLevels }}" class="form-control form-control-sm" min="1" max="20" required>
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Rak</button>
            </div>
        </form>
    </details>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive d-none d-lg-block">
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
                            <td class="ps-3 arsip-break-anywhere">{{ $rack->room?->kode }} — {{ $rack->room?->nama }}</td>
                            <td class="font-monospace fw-semibold arsip-break-anywhere">{{ $rack->kode }}</td>
                            <td>{{ $rack->levels }} tingkat</td>
                            <td>{{ $rack->boxes_count }}</td>
                            <td>
                                <span class="badge {{ $rack->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">
                                    {{ $rack->active ? 'Aktif' : 'Nonaktif' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada rak. Klik <strong>Tambah Rak</strong> untuk menambahkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="d-lg-none p-3 d-flex flex-column gap-2" data-mobile-list="racks">
            @forelse($racks as $rack)
                <div class="arsip-card-item small">
                    <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                        <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $rack->kode }}</span>
                        <span class="badge {{ $rack->active ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }} flex-shrink-0">
                            {{ $rack->active ? 'Aktif' : 'Nonaktif' }}
                        </span>
                    </div>
                    <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $rack->room?->kode }} — {{ $rack->room?->nama }}</div>
                    <div class="d-flex flex-wrap gap-3 text-secondary">
                        <span>Tingkat: <strong>{{ $rack->levels }}</strong></span>
                        <span>Box: <strong>{{ $rack->boxes_count }}</strong></span>
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-3">Belum ada rak. Klik <strong>Tambah Rak</strong> untuk menambahkan.</div>
            @endforelse
        </div>
    </div>
</div>

<div class="modal fade" id="modalCreateRack" tabindex="-1" aria-labelledby="modalCreateRackTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCreateRackTitle">
                    <i class="bi bi-bookshelf me-1 text-primary" aria-hidden="true"></i>Tambah Rak
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="createRackForm" method="POST" action="{{ route('elabel.dynamic.racks.store') }}">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="save_and_add" value="0">
                <div class="modal-body">
                    @if($isRackReopen && session('success'))
                        <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis small py-2 mb-3">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ session('success') }} Pilihan ruangan dipertahankan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="rackRoomSelect" class="form-label small fw-semibold">Ruangan <span class="text-danger">*</span></label>
                        <select id="rackRoomSelect" name="room_id" class="form-select form-select-sm @error('room_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Ruangan --</option>
                            @foreach($rooms as $room)
                                <option value="{{ $room->id }}" @selected($selectedRoomId === (string) $room->id)>{{ $room->kode }} — {{ $room->nama }}</option>
                            @endforeach
                        </select>
                        @error('room_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="rackKodeInput" class="form-label small fw-semibold">Kode Rak <span class="text-danger">*</span></label>
                        <input id="rackKodeInput"
                               type="text"
                               name="kode"
                               value="{{ old('kode') }}"
                               class="form-control form-control-sm font-monospace @error('kode') is-invalid @enderror"
                               placeholder="RAK-A"
                               required
                               maxlength="50">
                        @error('kode')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-2">
                        <label for="rackLevelsInput" class="form-label small fw-semibold">Jumlah Tingkat <span class="text-danger">*</span></label>
                        <input id="rackLevelsInput"
                               type="number"
                               name="levels"
                               class="form-control form-control-sm @error('levels') is-invalid @enderror"
                               value="{{ $selectedLevels }}"
                               min="1"
                               max="20"
                               required>
                        @error('levels')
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
                        <button type="submit" class="btn btn-primary btn-sm" data-save-mode="single">Simpan Rak</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.locations.partials.create-modal-script', [
    'modalId' => 'modalCreateRack',
    'formId' => 'createRackForm',
    'triggerId' => 'btnOpenCreateRackModal',
    'focusInputId' => $isRackReopen ? 'rackKodeInput' : 'rackRoomSelect',
    'shouldAutoOpen' => $shouldAutoOpenRackModal,
    'hasValidationErrors' => $errors->any(),
    'cleanDefaults' => [
        'room_id' => $isRackReopen ? ($preservedRack['room_id'] ?? '') : '',
        'kode' => '',
        'levels' => $isRackReopen ? ($preservedRack['levels'] ?? 4) : 4,
    ],
])
@endsection
