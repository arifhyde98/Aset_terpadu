@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-file-earmark-arrow-up me-2 text-primary"></i>Import Massal Metadata Arsip
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalImportGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Penggunaan
            </button>
            <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-folder2-open me-1"></i>Katalog Dokumen
            </a>
        </div>
    </div>

    {{-- Panduan Ringkas Non-.alert --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <i class="bi bi-info-circle-fill me-1"></i>
                <strong>Import Massal</strong> memvalidasi metadata dokumen fisik per versi formulir dalam tahap pratinjau sebelum disimpan ke katalog.
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-info-emphasis" data-bs-toggle="modal" data-bs-target="#modalImportGuide">
                Lihat Panduan Lengkap <i class="bi bi-arrow-right-short"></i>
            </button>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 fw-semibold">
            <span class="badge bg-body text-body border">1. Unduh Templat Versi</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">2. Isi CSV/XLSX</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">3. Unggah Pratinjau</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">4. Commit Batch</span>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small" role="status">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-octagon me-1"></i>Validasi gagal:</div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3 mb-4">
        {{-- Kartu 1: Unduh Templat Per Versi --}}
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-download me-1 text-primary"></i>1. Unduh Templat Per Versi Jenis Arsip</h6>
                    <p class="text-body-secondary small mb-3">
                        Templat otomatis menyertakan kolom inti dan kolom metadata (<code>meta_*</code>) sesuai versi formulir terbit terbaru.
                    </p>
                    <form method="GET" action="{{ route('elabel.dynamic.imports.template') }}" class="d-flex flex-column gap-2">
                        <div>
                            <label for="templateTypeId" class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                            <select id="templateTypeId" name="archive_type_id" class="form-select form-select-sm" required>
                                <option value="">-- Pilih Jenis Arsip --</option>
                                @foreach($types as $t)
                                    <option value="{{ $t->id }}">
                                        {{ $t->kode }} — {{ $t->nama }} (v{{ $t->latestVersion?->version ?? 1 }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="templateFormat" class="form-label small fw-semibold mb-1">Format Berkas</label>
                            <select id="templateFormat" name="format" class="form-select form-select-sm">
                                <option value="csv">CSV (UTF-8 BOM)</option>
                                <option value="xlsx">Excel (.xlsx)</option>
                            </select>
                        </div>
                        <div class="pt-1">
                            <button type="submit" class="btn btn-outline-primary btn-sm w-100" @disabled($types->isEmpty())>
                                <i class="bi bi-file-earmark-spreadsheet me-1"></i>Unduh Templat
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>

        {{-- Kartu 2: Unggah Pratinjau Impor --}}
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body">
                    <h6 class="fw-bold mb-2"><i class="bi bi-cloud-upload me-1 text-primary"></i>2. Unggah Berkas untuk Pratinjau</h6>
                    <p class="text-body-secondary small mb-3">
                        Maksimal 500 baris per batch. Contoh pemerintahan: <code>900/SP2D-045/2026</code> · <code>SP2D Belanja Modal Triwulan I</code> · <code>2026</code> · <code>fisik</code> · <code>BOX-01</code>.
                    </p>
                    <form method="POST" action="{{ route('elabel.dynamic.imports.preview') }}" enctype="multipart/form-data" class="d-flex flex-column gap-2" id="formImportPreview">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="idempotency_key" id="importIdempotencyKey" value="{{ (string) \Illuminate\Support\Str::uuid() }}">
                        <div class="row g-2">
                            <div class="col-12 col-md-6">
                                <label for="previewTypeId" class="form-label small fw-semibold mb-1">Jenis Arsip Tujuan</label>
                                <select id="previewTypeId" name="archive_type_id" class="form-select form-select-sm" required>
                                    <option value="">-- Pilih Jenis Arsip --</option>
                                    @foreach($types as $t)
                                        <option value="{{ $t->id }}" @selected((int) old('archive_type_id') === (int) $t->id)>
                                            {{ $t->kode }} — {{ $t->nama }} (v{{ $t->latestVersion?->version ?? 1 }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-12 col-md-6">
                                <label for="previewFile" class="form-label small fw-semibold mb-1">Berkas (.csv / .xlsx)</label>
                                <input type="file" id="previewFile" name="file" class="form-control form-control-sm" accept=".csv,.xlsx" required>
                            </div>
                        </div>
                        <div class="pt-1">
                            <button type="submit" class="btn btn-primary btn-sm" @disabled($types->isEmpty())>
                                <i class="bi bi-search me-1"></i>Periksa &amp; Buat Pratinjau
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    {{-- Riwayat Batch Impor --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-1 text-primary"></i>Riwayat Batch Impor</h6>
            <form method="GET" action="{{ route('elabel.dynamic.imports.index') }}" class="d-flex flex-wrap gap-2">
                <input type="text" name="q" value="{{ $filters['q'] }}" class="form-control form-control-sm" placeholder="Cari kode batch / nama file..." style="min-width: 180px;">
                <select name="state" class="form-select form-select-sm" style="width: auto;">
                    <option value="">Semua Status</option>
                    <option value="previewed" @selected($filters['state'] === 'previewed')>Pratinjau</option>
                    <option value="completed" @selected($filters['state'] === 'completed')>Selesai</option>
                    <option value="completed_with_errors" @selected($filters['state'] === 'completed_with_errors')>Selesai Sebagian</option>
                    <option value="failed" @selected($filters['state'] === 'failed')>Gagal</option>
                </select>
                <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
            </form>
        </div>
        <div class="card-body p-0">
            @if($batches->isEmpty())
                <div class="p-4 text-center text-body-secondary small">
                    Belum ada batch impor pada unit ini. Mulai dengan mengunduh templat lalu unggah berkas untuk pratinjau.
                </div>
            @else
                {{-- Desktop Table (>= 992px) --}}
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0 small">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Batch</th>
                                <th>Jenis &amp; Versi</th>
                                <th>Berkas Sumber</th>
                                <th>Ringkasan Baris</th>
                                <th>Status</th>
                                <th>Petugas</th>
                                <th class="text-end">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($batches as $b)
                                <tr>
                                    <td class="font-monospace fw-semibold">{{ $b->kode }}</td>
                                    <td>{{ $b->archiveType?->nama ?? '-' }} <span class="badge bg-body-secondary text-body">v{{ $b->typeVersion?->version ?? 1 }}</span></td>
                                    <td class="text-truncate" style="max-width: 200px;" title="{{ $b->source_filename }}">{{ $b->source_filename ?? '-' }}</td>
                                    <td>
                                        <span class="badge bg-body-secondary text-body">Total: {{ $b->total_rows }}</span>
                                        <span class="badge bg-success-subtle text-success-emphasis">Valid: {{ $b->valid_rows }}</span>
                                        @if($b->invalid_rows > 0)
                                            <span class="badge bg-danger-subtle text-danger-emphasis">Invalid: {{ $b->invalid_rows }}</span>
                                        @endif
                                        @if($b->processed_rows > 0)
                                            <span class="badge bg-primary-subtle text-primary-emphasis">Tersimpan: {{ $b->processed_rows }}</span>
                                        @endif
                                    </td>
                                    <td><span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $b->stateLabel() }}</span></td>
                                    <td>{{ $b->actor?->name ?? '-' }}</td>
                                    <td class="text-end">
                                        <a href="{{ route('elabel.dynamic.batches.show', $b) }}" class="btn btn-outline-primary btn-sm">Detail</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Mobile / Tablet Cards (< 992px) --}}
                <div class="d-lg-none p-3 d-flex flex-column gap-2">
                    @foreach($batches as $b)
                        <div class="border rounded-3 p-3 bg-body-tertiary small">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="font-monospace fw-bold">{{ $b->kode }}</span>
                                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $b->stateLabel() }}</span>
                            </div>
                            <div class="text-body-secondary mb-2">
                                {{ $b->archiveType?->nama ?? '-' }} (v{{ $b->typeVersion?->version ?? 1 }}) · {{ $b->source_filename ?? '-' }}
                            </div>
                            <div class="d-flex flex-wrap gap-1 mb-2">
                                <span class="badge bg-body text-body border">Total: {{ $b->total_rows }}</span>
                                <span class="badge bg-success-subtle text-success-emphasis">Valid: {{ $b->valid_rows }}</span>
                                @if($b->invalid_rows > 0)
                                    <span class="badge bg-danger-subtle text-danger-emphasis">Invalid: {{ $b->invalid_rows }}</span>
                                @endif
                            </div>
                            <a href="{{ route('elabel.dynamic.batches.show', $b) }}" class="btn btn-outline-primary btn-sm w-100">Lihat Detail Batch</a>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>
        @if($batches->hasPages())
            <div class="card-footer bg-transparent border-top">
                {{ $batches->links() }}
            </div>
        @endif
    </div>
</div>

@include('elabel.dynamic.imports._guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const fileInput = document.getElementById('previewFile');
    const idemInput = document.getElementById('importIdempotencyKey');
    if (fileInput && idemInput) {
        fileInput.addEventListener('change', function () {
            if (window.crypto && typeof window.crypto.randomUUID === 'function') {
                idemInput.value = window.crypto.randomUUID();
            } else {
                idemInput.value = 'imp-' + Date.now() + '-' + Math.random().toString(36).slice(2, 10);
            }
        });
    }
});
</script>
@endpush
@endsection
