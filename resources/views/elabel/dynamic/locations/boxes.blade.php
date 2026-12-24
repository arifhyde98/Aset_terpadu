@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1"><i class="bi bi-box-seam-fill me-2 text-primary"></i>Box Arsip Unit &amp; Rak</h4>
            <p class="text-body-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
        <a href="{{ route('elabel.dynamic.labels.index') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-qr-code me-1"></i>Cetak Label QR Box
        </a>
    </div>

    @if($inventoryTabAvailable ?? false)
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link active fw-semibold" aria-current="page" href="{{ route('elabel.dynamic.unit-boxes.index') }}">
                    <i class="bi bi-box-seam me-1"></i>Daftar Box
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link fw-semibold" href="{{ route('elabel.dynamic.inventories.index') }}">
                    <i class="bi bi-clipboard2-check me-1"></i>Stock Opname
                </a>
            </li>
        </ul>
    @endif

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-shield-check me-1"></i>
        Kolom <strong>Dokumen dalam Izin Anda</strong> hanya menampilkan jumlah dokumen yang berhak Anda lihat sesuai kewenangan metadata. Validasi batas penyimpanan fisik saat registrasi atau pemindahan tetap memperhitungkan seluruh isi aktual box di server.
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form method="POST" action="{{ route('elabel.dynamic.unit-boxes.store') }}" class="card border-0 shadow-sm rounded-4 p-3 bg-body">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold mb-3">Tambah Box Baru</h6>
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
                    <div class="form-text small">Digunakan juga sebagai kode identifikasi QR box (maks. 100 karakter / 128 byte UTF-8, tanpa karakter kontrol).</div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Tahun (opsional)</label>
                    <input type="number" name="tahun" class="form-control form-control-sm" value="{{ old('tahun', date('Y')) }}" min="1900" max="2100">
                </div>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Box</button>
            </form>
        </div>
        <div class="col-12 col-lg-8">
            <div class="card border-0 shadow-sm rounded-4 bg-body">
                @if($boxes->isEmpty())
                    <div class="card-body text-center text-body-secondary py-5 small">
                        Belum ada box pada unit ini. Tambahkan box pertama menggunakan formulir di samping.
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
                                                    <i class="bi bi-exclamation-triangle me-1"></i>{{ $qrIssue }}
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
                                                    <i class="bi bi-qr-code me-1"></i>Label
                                                </a>
                                            @else
                                                <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                                    <i class="bi bi-slash-circle me-1"></i>Label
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
                                            <i class="bi bi-qr-code me-1"></i>Label
                                        </a>
                                    @else
                                        <button type="button" class="btn btn-sm btn-outline-secondary flex-shrink-0" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                            <i class="bi bi-slash-circle me-1"></i>Label
                                        </button>
                                    @endif
                                </div>
                                @if(! $printable && $qrIssue)
                                    <div class="small text-warning-emphasis mb-1">
                                        <i class="bi bi-exclamation-triangle me-1"></i>{{ $qrIssue }}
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
    </div>
</div>
@endsection
