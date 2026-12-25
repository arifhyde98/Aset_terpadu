@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0 flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h4 class="fw-bold mb-0 font-monospace text-break">{{ $batch->kode }}</h4>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $batch->stateLabel() }}</span>
            </div>
            <p class="text-body-secondary small mb-0 text-break">
                Unit: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
                @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS)
                    · Jenis: <strong>{{ $batch->archiveType?->nama ?? '-' }} (v{{ $batch->typeVersion?->version ?? 1 }})</strong>
                    · Berkas: <span class="font-monospace">{{ $batch->source_filename ?? '-' }}</span>
                @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_UPLOAD_FILES)
                    · Jenis Batch: <strong>Upload Massal Berkas</strong>
                    · Berkas: <span class="font-monospace">{{ $batch->source_filename ?? '-' }}</span>
                @else
                    · Jenis Batch: <strong>Ekspor Katalog Privat</strong>
                @endif
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2 flex-shrink-0">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#{{ $batch->kind === 'import_items' ? 'modalImportGuide' : 'modalUploadGuide' }}">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ $batch->kind === 'import_items' ? route('elabel.dynamic.imports.index') : route('elabel.dynamic.uploads.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar
            </a>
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

    {{-- Panduan Langkah Berikutnya Kontekstual (non-.alert) --}}
    @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS && $batch->isPreviewed())
        <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-info-circle-fill me-1"></i>
            <strong>Pratinjau Siap:</strong>
            @if($batch->valid_rows > 0)
                Terdapat <strong>{{ $batch->valid_rows }}</strong> baris valid yang siap didaftarkan ke Katalog Arsip. Baris tidak valid tidak akan disimpan.
            @else
                Tidak ada baris valid pada berkas ini. Unduh laporan error CSV, perbaiki berkas Anda, lalu buat pratinjau baru.
            @endif
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS && $batch->canRetry())
        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Sebagian Baris Gagal Disimpan:</strong> Baris yang sudah tersimpan aman dan tidak akan diduplikasi. Perbaiki kendala (mis. kapasitas box) lalu klik <strong>Ulangi Baris Gagal</strong>.
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_UPLOAD_FILES && in_array($batch->state, [\App\Models\Elabel\Dynamic\ArchiveBatch::STATE_FAILED, \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_COMPLETED_WITH_ERRORS], true))
        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            Sebagian atau seluruh berkas gagal dipasangkan. Anda dapat langsung memilih dokumen tujuan (tanpa perlu rename file) atau menyalin Nomor Register pada halaman Upload Massal, lalu unggah ulang berkas yang gagal.
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_FAILED)
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-exclamation-octagon-fill me-1"></i>
            {{ $batch->payload_meta['failure_reason'] ?? 'Ekspor katalog gagal diproses.' }}
        </div>
    @endif

    {{-- Ringkasan Angka Batch --}}
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Total Baris</div>
                <div class="fs-4 fw-bold">{{ $batch->total_rows }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Baris Valid</div>
                <div class="fs-4 fw-bold text-success">{{ $batch->valid_rows }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Baris Invalid</div>
                <div class="fs-4 fw-bold text-danger">{{ $batch->invalid_rows }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Tersimpan</div>
                <div class="fs-4 fw-bold text-primary">{{ $batch->processed_rows }}</div>
                @if($batch->committed_at)
                    <div class="text-body-secondary" style="font-size: 0.72rem;">
                        {{ $batch->committed_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Panel Aksi --}}
    <div class="d-flex flex-wrap gap-2 mb-3">
        @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS && $batch->canCommit())
            <form method="POST" action="{{ route('elabel.dynamic.imports.commit', $batch) }}" onsubmit="return confirm('Simpan {{ $batch->valid_rows }} baris valid ke Katalog Arsip?');">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="lock_version" value="{{ $batch->lock_version }}">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check2-circle me-1"></i>Commit Impor ({{ $batch->valid_rows }} Baris Valid)
                </button>
            </form>
        @endif

        @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS && $batch->canRetry())
            <form method="POST" action="{{ route('elabel.dynamic.batches.retry', $batch) }}" onsubmit="return confirm('Ulangi hanya baris yang gagal pada batch ini?');">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="lock_version" value="{{ $batch->lock_version }}">
                <button type="submit" class="btn btn-warning btn-sm">
                    <i class="bi bi-arrow-repeat me-1"></i>Ulangi Baris Gagal
                </button>
            </form>
        @endif

        @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_UPLOAD_FILES && in_array($batch->state, [\App\Models\Elabel\Dynamic\ArchiveBatch::STATE_FAILED, \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_COMPLETED_WITH_ERRORS], true))
            <a href="{{ route('elabel.dynamic.uploads.index') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-cloud-arrow-up me-1"></i>Kembali ke Upload Massal
            </a>
        @endif

        @if($batch->kind === 'export_catalog' && $batch->state === 'completed' && (int) $batch->actor_id === (int) auth()->id() && (! $batch->expires_at || ! $batch->expires_at->isPast()))
            <a href="{{ route('elabel.dynamic.exports.download', $batch) }}" class="btn btn-primary btn-sm">
                <i class="bi bi-download me-1"></i>Unduh Hasil Ekspor
            </a>
        @endif

        @if($batch->invalid_rows > 0 || $batch->rows()->where('state', 'failed')->exists())
            <a href="{{ route('elabel.dynamic.batches.errors', $batch) }}" class="btn btn-outline-danger btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Unduh Laporan Error CSV
            </a>
        @endif
    </div>

    {{-- Daftar Baris Batch --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-transparent border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0 min-w-0">Rincian Baris Pratinjau &amp; Eksekusi</h6>
            <form method="GET" action="{{ route('elabel.dynamic.batches.show', $batch) }}" class="d-flex flex-wrap gap-2">
                <select name="row_state" class="form-select form-select-sm" onchange="this.form.submit()">
                    <option value="">Semua Status Baris</option>
                    <option value="valid" @selected($rowStateFilter === 'valid')>Valid</option>
                    <option value="invalid" @selected($rowStateFilter === 'invalid')>Tidak Valid</option>
                    <option value="committed" @selected($rowStateFilter === 'committed')>Berhasil Disimpan</option>
                    <option value="failed" @selected($rowStateFilter === 'failed')>Gagal Saat Simpan</option>
                </select>
            </form>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Baris</th>
                            <th>Nomor &amp; Nama Dokumen</th>
                            <th>Tahun / Box</th>
                            <th>Status</th>
                            <th>Nomor Register / Keterangan Error</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($rows as $r)
                            @php
                                $raw = is_array($r->raw_payload) ? $r->raw_payload : [];
                                $canView = $rowVisibility[$r->id] ?? true;
                            @endphp
                            <tr>
                                <td class="font-monospace">#{{ $r->row_no }}</td>
                                <td>
                                    @if($canView)
                                        <div class="fw-semibold">{{ $raw['nama_dokumen'] ?? '-' }}</div>
                                        <div class="text-body-secondary font-monospace">{{ $raw['nomor_dokumen'] ?? '-' }}</div>
                                    @else
                                        <div class="text-body-secondary fst-italic">Dokumen dibatasi sesuai izin akses</div>
                                    @endif
                                </td>
                                <td>
                                    @if($canView)
                                        {{ $raw['tahun_dokumen'] ?? '-' }} / <span class="font-monospace">{{ $raw['nomor_box'] ?? '-' }}</span>
                                    @else
                                        <span class="text-body-secondary">-</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge {{ $r->state === 'committed' || $r->state === 'valid' ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">
                                        {{ $r->stateLabel() }}
                                    </span>
                                </td>
                                <td>
                                    @if(! $canView)
                                        <span class="text-body-secondary fst-italic">Dokumen dibatasi sesuai izin akses</span>
                                    @elseif($r->item)
                                        <span class="font-monospace text-primary">{{ $r->item->register_no }}</span>
                                        @if(!empty($r->normalized_payload['version']))
                                            <span class="badge bg-info-subtle text-info-emphasis ms-1">v{{ $r->normalized_payload['version'] }}</span>
                                        @endif
                                    @elseif(!empty($r->errors))
                                        <ul class="mb-0 ps-3 text-danger">
                                            @foreach($r->errors as $err)
                                                <li>{{ $err }}</li>
                                            @endforeach
                                        </ul>
                                    @else
                                        <span class="text-body-secondary">Siap disimpan</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="text-center text-body-secondary py-4">Tidak ada baris yang sesuai dengan filter.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-3 d-flex flex-column gap-2">
                @forelse($rows as $r)
                    @php
                        $raw = is_array($r->raw_payload) ? $r->raw_payload : [];
                        $canView = $rowVisibility[$r->id] ?? true;
                    @endphp
                    <div class="border rounded-3 p-3 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold">Baris #{{ $r->row_no }}</span>
                            <span class="badge {{ $r->state === 'committed' || $r->state === 'valid' ? 'bg-success-subtle text-success-emphasis' : 'bg-danger-subtle text-danger-emphasis' }}">
                                {{ $r->stateLabel() }}
                            </span>
                        </div>
                        @if($canView)
                            <div class="fw-semibold">{{ $raw['nama_dokumen'] ?? '-' }}</div>
                            <div class="text-body-secondary mb-1">{{ $raw['nomor_dokumen'] ?? '-' }} · {{ $raw['tahun_dokumen'] ?? '-' }} · Box {{ $raw['nomor_box'] ?? '-' }}</div>
                            @if($r->item)
                                <div class="font-monospace text-primary">Register: {{ $r->item->register_no }}</div>
                            @elseif(!empty($r->errors))
                                <ul class="mb-0 ps-3 text-danger">
                                    @foreach($r->errors as $err)
                                        <li>{{ $err }}</li>
                                    @endforeach
                                </ul>
                            @endif
                        @else
                            <div class="text-body-secondary fst-italic">Dokumen dibatasi sesuai izin akses</div>
                        @endif
                    </div>
                @empty
                    <div class="text-center text-body-secondary py-3">Tidak ada baris yang sesuai dengan filter.</div>
                @endforelse
            </div>
        </div>
        @if($rows->hasPages())
            <div class="card-footer bg-transparent border-top">
                {{ $rows->links() }}
            </div>
        @endif
    </div>
</div>

@if($batch->kind === 'import_items')
    @include('elabel.dynamic.imports._guide-modal')
@else
    @include('elabel.dynamic.uploads._guide-modal')
@endif
@endsection
