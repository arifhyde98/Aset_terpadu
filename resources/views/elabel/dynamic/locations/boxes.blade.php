@extends('layouts.app')

@section('content')
@php
    $preservedBox = session('location_modal_preserve', []);
    $isBoxReopen = session('location_modal_reopen') === 'boxes';
    $shouldAutoOpenBoxModal = $errors->any() || $isBoxReopen;
    $selectedTypeId = (string) old('archive_type_id', $isBoxReopen ? ($preservedBox['archive_type_id'] ?? '') : '');
    $selectedRackId = (string) old('rack_id', $isBoxReopen ? ($preservedBox['rack_id'] ?? '') : '');
    $selectedShelfNo = old('shelf_no', $isBoxReopen ? ($preservedBox['shelf_no'] ?? 1) : 1);
    $selectedCapacity = old('kapasitas_maksimal', $isBoxReopen ? ($preservedBox['kapasitas_maksimal'] ?? $setting->capacity_default) : $setting->capacity_default);
    $selectedTahun = old('tahun', $isBoxReopen ? ($preservedBox['tahun'] ?? date('Y')) : date('Y'));
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-box-seam-fill me-2 text-primary" aria-hidden="true"></i>Box Arsip Unit &amp; Rak</h4>
            <p class="text-body-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('elabel.dynamic.labels.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Cetak Label QR Box
            </a>
            <button type="button"
                    id="btnOpenCreateBoxModal"
                    class="btn btn-primary btn-sm"
                    data-bs-toggle="modal"
                    data-bs-target="#modalCreateBox">
                <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Box
            </button>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 js-location-fallback-container">
        <summary class="fw-semibold small text-navy">Formulir Tambah Box (tanpa skrip modal)</summary>
        <form method="POST" action="{{ route('elabel.dynamic.unit-boxes.store') }}" class="row g-2 mt-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Jenis Arsip Unit</label>
                <select name="archive_type_id" class="form-select form-select-sm" required>
                    <option value="">-- Pilih Jenis Arsip --</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected($selectedTypeId === (string) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Rak Penyimpanan</label>
                <select name="rack_id" class="form-select form-select-sm">
                    <option value="">-- Tanpa Rak --</option>
                    @foreach($racks as $rack)
                        <option value="{{ $rack->id }}" @selected($selectedRackId === (string) $rack->id)>{{ $rack->room?->kode }} / {{ $rack->kode }} ({{ $rack->levels }} tingkat)</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold">Nomor Box</label>
                <input type="text" name="nomor_box" value="{{ old('nomor_box') }}" class="form-control form-control-sm font-monospace" placeholder="BOX-ASET-001" required maxlength="100">
            </div>
            <div class="col-4 col-md-3">
                <label class="form-label small fw-semibold">Tingkat Rak</label>
                <input type="number" name="shelf_no" value="{{ $selectedShelfNo }}" class="form-control form-control-sm" min="1" max="20">
            </div>
            <div class="col-4 col-md-3">
                <label class="form-label small fw-semibold">Kapasitas Maks</label>
                <input type="number" name="kapasitas_maksimal" value="{{ $selectedCapacity }}" class="form-control form-control-sm" min="1" max="5000">
            </div>
            <div class="col-4 col-md-3">
                <label class="form-label small fw-semibold">Tahun</label>
                <input type="number" name="tahun" value="{{ $selectedTahun }}" class="form-control form-control-sm" min="1900" max="2100">
            </div>
            <div class="col-12 col-md-3">
                <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Box</button>
            </div>
        </form>
    </details>

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-shield-check me-1" aria-hidden="true"></i>
        Kolom <strong>Dokumen dalam Izin Anda</strong> hanya menampilkan jumlah dokumen yang berhak Anda lihat sesuai kewenangan metadata. Validasi batas penyimpanan fisik saat registrasi atau pemindahan tetap memperhitungkan seluruh isi aktual box di server.
    </div>

    <div class="card border-0 shadow-sm rounded-4 bg-body">
        @if($boxes->isEmpty())
            <div class="card-body text-center text-body-secondary py-5 small">
                Belum ada box pada unit ini. Klik <strong>Tambah Box</strong> untuk menambahkan box pertama.
            </div>
        @else
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Nomor Box</th>
                            <th>Jenis Arsip</th>
                            <th>Lokasi Rak</th>
                            <th>Dokumen dalam Izin Anda</th>
                            <th class="text-end pe-3">Label</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($boxes as $box)
                            @php($printable = (bool) ($box->qr_printable ?? true))
                            @php($qrIssue = $box->qr_issue ?? null)
                            <tr>
                                <td class="ps-3 font-monospace fw-semibold text-break">
                                    {{ $box->nomor_box }}
                                    @if(! $printable && $qrIssue)
                                        <div class="small fw-normal font-sans text-warning-emphasis mt-1">
                                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $qrIssue }}
                                        </div>
                                    @endif
                                </td>
                                <td class="small">{{ $box->archiveType?->nama ?? '-' }}</td>
                                <td class="small font-monospace">
                                    @if($box->rack)
                                        {{ $box->rack->room?->kode }} / {{ $box->rack->kode }} / T{{ $box->shelf_no ?? 1 }}
                                    @else
                                        {{ $box->lokasi_rak ?? '-' }}
                                    @endif
                                </td>
                                <td class="small">{{ (int) ($box->visible_items_count ?? 0) }} dokumen</td>
                                <td class="text-end pe-3 text-nowrap">
                                    @if($printable)
                                        <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Label
                                        </a>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                            <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>Label
                                        </button>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-2 d-flex flex-column gap-2">
                @foreach($boxes as $box)
                    @php($printable = (bool) ($box->qr_printable ?? true))
                    @php($qrIssue = $box->qr_issue ?? null)
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="font-monospace fw-bold text-break">{{ $box->nomor_box }}</span>
                            @if($printable)
                                <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary flex-shrink-0">
                                    <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Label
                                </a>
                            @else
                                <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                    <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>Label
                                </button>
                            @endif
                        </div>
                        @if(! $printable && $qrIssue)
                            <div class="small text-warning-emphasis mb-1">
                                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $qrIssue }}
                            </div>
                        @endif
                        <div class="small text-body-secondary">{{ $box->archiveType?->nama ?? '-' }}</div>
                        <div class="small text-body-secondary">
                            @if($box->rack)
                                {{ $box->rack->room?->kode }} / {{ $box->rack->kode }} / T{{ $box->shelf_no ?? 1 }}
                            @else
                                {{ $box->lokasi_rak ?? '-' }}
                            @endif
                            · {{ (int) ($box->visible_items_count ?? 0) }} dokumen dalam izin Anda
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="modal fade" id="modalCreateBox" tabindex="-1" aria-labelledby="modalCreateBoxTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom flex-shrink-0">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalCreateBoxTitle">
                    <i class="bi bi-box-seam me-1 text-primary" aria-hidden="true"></i>Tambah Box Baru
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="createBoxForm"
                  method="POST"
                  action="{{ route('elabel.dynamic.unit-boxes.store') }}"
                  class="d-flex flex-column flex-grow-1 overflow-hidden"
                  style="min-height: 0;">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="save_and_add" value="0">
                <div class="modal-body overflow-y-auto flex-grow-1">
                    @if($isBoxReopen && session('success'))
                        <div class="alert alert-success border-0 bg-success-subtle text-success-emphasis small py-2 mb-3">
                            <i class="bi bi-check-circle me-1" aria-hidden="true"></i>{{ session('success') }} Pilihan jenis arsip, rak, dan kapasitas dipertahankan.
                        </div>
                    @endif
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <label for="boxArchiveTypeSelect" class="form-label small fw-semibold">Jenis Arsip Unit <span class="text-danger">*</span></label>
                            <select id="boxArchiveTypeSelect" name="archive_type_id" class="form-select form-select-sm @error('archive_type_id') is-invalid @enderror" required>
                                <option value="">-- Pilih Jenis Arsip --</option>
                                @foreach($types as $t)
                                    <option value="{{ $t->id }}" @selected($selectedTypeId === (string) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                                @endforeach
                            </select>
                            @error('archive_type_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="boxRackSelect" class="form-label small fw-semibold">Rak Penyimpanan</label>
                            <select id="boxRackSelect" name="rack_id" class="form-select form-select-sm @error('rack_id') is-invalid @enderror">
                                <option value="">-- Tanpa Rak --</option>
                                @foreach($racks as $rack)
                                    <option value="{{ $rack->id }}" @selected($selectedRackId === (string) $rack->id)>
                                        {{ $rack->room?->kode }} / {{ $rack->kode }} ({{ $rack->levels }} tingkat)
                                    </option>
                                @endforeach
                            </select>
                            @error('rack_id')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="boxNomorInput" class="form-label small fw-semibold">Nomor Box <span class="text-danger">*</span></label>
                            <input id="boxNomorInput"
                                   type="text"
                                   name="nomor_box"
                                   class="form-control form-control-sm font-monospace @error('nomor_box') is-invalid @enderror"
                                   value="{{ old('nomor_box') }}"
                                   placeholder="BOX-ASET-001"
                                   required
                                   maxlength="100">
                            @error('nomor_box')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text small">Digunakan juga sebagai kode identifikasi QR box (maks. 100 karakter / 128 byte UTF-8, tanpa karakter kontrol).</div>
                        </div>
                        <div class="col-4 col-md-2">
                            <label for="boxShelfNoInput" class="form-label small fw-semibold">Tingkat Rak</label>
                            <input id="boxShelfNoInput"
                                   type="number"
                                   name="shelf_no"
                                   class="form-control form-control-sm @error('shelf_no') is-invalid @enderror"
                                   value="{{ $selectedShelfNo }}"
                                   min="1"
                                   max="20">
                            @error('shelf_no')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-4 col-md-2">
                            <label for="boxCapacityInput" class="form-label small fw-semibold">Kapasitas Maks</label>
                            <input id="boxCapacityInput"
                                   type="number"
                                   name="kapasitas_maksimal"
                                   class="form-control form-control-sm @error('kapasitas_maksimal') is-invalid @enderror"
                                   value="{{ $selectedCapacity }}"
                                   min="1"
                                   max="5000">
                            @error('kapasitas_maksimal')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="col-4 col-md-2">
                            <label for="boxTahunInput" class="form-label small fw-semibold">Tahun</label>
                            <input id="boxTahunInput"
                                   type="number"
                                   name="tahun"
                                   class="form-control form-control-sm @error('tahun') is-invalid @enderror"
                                   value="{{ $selectedTahun }}"
                                   min="1900"
                                   max="2100">
                            @error('tahun')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-top flex-shrink-0 d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-outline-primary btn-sm" data-save-mode="add_another">
                            <i class="bi bi-plus-circle me-1" aria-hidden="true"></i>Simpan &amp; Tambah Lagi
                        </button>
                        <button type="submit" class="btn btn-primary btn-sm" data-save-mode="single">Simpan Box</button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.locations.partials.create-modal-script', [
    'modalId' => 'modalCreateBox',
    'formId' => 'createBoxForm',
    'triggerId' => 'btnOpenCreateBoxModal',
    'focusInputId' => $isBoxReopen ? 'boxNomorInput' : 'boxArchiveTypeSelect',
    'shouldAutoOpen' => $shouldAutoOpenBoxModal,
    'hasValidationErrors' => $errors->any(),
    'cleanDefaults' => [
        'archive_type_id' => $isBoxReopen ? ($preservedBox['archive_type_id'] ?? '') : '',
        'rack_id' => $isBoxReopen ? ($preservedBox['rack_id'] ?? '') : '',
        'shelf_no' => $isBoxReopen ? ($preservedBox['shelf_no'] ?? 1) : 1,
        'kapasitas_maksimal' => $isBoxReopen ? ($preservedBox['kapasitas_maksimal'] ?? $setting->capacity_default) : $setting->capacity_default,
        'tahun' => $isBoxReopen ? ($preservedBox['tahun'] ?? date('Y')) : date('Y'),
        'nomor_box' => '',
    ],
])
@endsection
