@extends('layouts.app')

@section('content')
@php
    $preservedFolder = session('location_modal_preserve', []);
    $isFolderReopen = session('location_modal_reopen') === 'folders';
    $shouldAutoOpenFolderModal = $errors->any() || $isFolderReopen;
    $selectedBoxId = (string) old('archive_box_id', $isFolderReopen ? ($preservedFolder['archive_box_id'] ?? '') : '');
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-navy mb-1"><i class="bi bi-folder-fill me-2 text-primary" aria-hidden="true"></i>Manajemen Map</h4>
            <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
        <button type="button"
                id="btnOpenCreateFolderModal"
                class="btn btn-primary btn-sm"
                data-bs-toggle="modal"
                data-bs-target="#modalCreateFolder">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Map
        </button>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 js-location-fallback-container">
        <summary class="fw-semibold small text-navy">Formulir Tambah Map (tanpa skrip modal)</summary>
        <form method="POST" action="{{ route('elabel.dynamic.folders.store') }}" class="row g-2 mt-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Box Arsip</label>
                <select name="archive_box_id" class="form-select form-select-sm" required>
                    <option value="">-- Pilih Box --</option>
                    @foreach($boxes as $box)
                        <option value="{{ $box->id }}" @selected($selectedBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold">Kode Map</label>
                <input type="text" name="kode" value="{{ old('kode') }}" class="form-control form-control-sm font-monospace" placeholder="MAP-01" required maxlength="50">
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Nama Map</label>
                <input type="text" name="nama" value="{{ old('nama') }}" class="form-control form-control-sm" placeholder="Map Surat Tugas Q1" required maxlength="255">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Map</button>
            </div>
        </form>
    </details>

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
                        <tr><td colspan="4" class="text-center text-secondary py-4">Belum ada map. Klik <strong>Tambah Map</strong> untuk menambahkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal fade" id="modalCreateFolder" tabindex="-1" aria-labelledby="modalCreateFolderTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCreateFolderTitle">
                    <i class="bi bi-folder-plus me-1 text-primary" aria-hidden="true"></i>Tambah Map
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="createFolderForm" method="POST" action="{{ route('elabel.dynamic.folders.store') }}">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="save_and_add" value="0">
                <div class="modal-body">
                    @if($isFolderReopen && session('success'))
                        <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis small py-2 mb-3">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ session('success') }} Pilihan box arsip dipertahankan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="folderBoxSelect" class="form-label small fw-semibold">Box Arsip <span class="text-danger">*</span></label>
                        <select id="folderBoxSelect" name="archive_box_id" class="form-select form-select-sm @error('archive_box_id') is-invalid @enderror" required>
                            <option value="">-- Pilih Box --</option>
                            @foreach($boxes as $box)
                                <option value="{{ $box->id }}" @selected($selectedBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                            @endforeach
                        </select>
                        @error('archive_box_id')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-3">
                        <label for="folderKodeInput" class="form-label small fw-semibold">Kode Map <span class="text-danger">*</span></label>
                        <input id="folderKodeInput"
                               type="text"
                               name="kode"
                               value="{{ old('kode') }}"
                               class="form-control form-control-sm font-monospace @error('kode') is-invalid @enderror"
                               placeholder="MAP-01"
                               required
                               maxlength="50">
                        @error('kode')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>
                    <div class="mb-2">
                        <label for="folderNamaInput" class="form-label small fw-semibold">Nama Map <span class="text-danger">*</span></label>
                        <input id="folderNamaInput"
                               type="text"
                               name="nama"
                               value="{{ old('nama') }}"
                               class="form-control form-control-sm @error('nama') is-invalid @enderror"
                               placeholder="Map Surat Tugas Q1"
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
                        <button type="submit" class="btn btn-primary btn-sm" data-save-mode="single">Simpan Map</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.locations.partials.create-modal-script', [
    'modalId' => 'modalCreateFolder',
    'formId' => 'createFolderForm',
    'triggerId' => 'btnOpenCreateFolderModal',
    'focusInputId' => $isFolderReopen ? 'folderKodeInput' : 'folderBoxSelect',
    'shouldAutoOpen' => $shouldAutoOpenFolderModal,
    'hasValidationErrors' => $errors->any(),
    'cleanDefaults' => [
        'archive_box_id' => $isFolderReopen ? ($preservedFolder['archive_box_id'] ?? '') : '',
        'kode' => '',
        'nama' => '',
    ],
])
@endsection
