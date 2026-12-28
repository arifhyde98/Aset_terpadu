@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 overflow-hidden arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div class="min-w-0 flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h4 class="fw-bold mb-0 font-monospace text-break">{{ $batch->kode }}</h4>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $batch->stateLabel() }}</span>
            </div>
            <p class="text-body-secondary small mb-0 text-break">
                @unless($unitHeaderShown)
                    Unit: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> ·
                @endunless
                @if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_IMPORT_ITEMS)
                    Jenis: <strong>{{ $batch->archiveType?->nama ?? '-' }} (v{{ $batch->typeVersion?->version ?? 1 }})</strong>
                    · Berkas: <span class="font-monospace">{{ $batch->source_filename ?? '-' }}</span>
                @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_UPLOAD_FILES)
                    Jenis Batch: <strong>Upload Massal Berkas</strong>
                    · Berkas: <span class="font-monospace">{{ $batch->source_filename ?? '-' }}</span>
                @else
                    Jenis Batch: <strong>Ekspor Katalog Privat</strong>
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

    @include('elabel.dynamic.partials.local-nav', ['section' => 'registration', 'context' => ['batch' => $batch]])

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
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && in_array($batch->state, [\App\Models\Elabel\Dynamic\ArchiveBatch::STATE_QUEUED, \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_PROCESSING], true))
        <div id="exportStatusPanel"
             class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small"
             data-poll-url="{{ route('elabel.dynamic.batches.show', $batch) }}"
             data-unit-id="{{ $unit->id }}"
             data-initial-state="{{ $batch->state }}"
             role="status"
             aria-live="polite">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
                <div>
                    <span class="spinner-border spinner-border-sm me-2" id="exportStatusSpinner" aria-hidden="true"></span>
                    <strong id="exportStatusText">{{ $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_QUEUED ? 'Ekspor masuk antrean pemrosesan...' : 'Ekspor sedang diproses oleh server...' }}</strong>
                    <div class="mt-1 text-body-secondary">
                        Pembaruan terakhir: <span id="exportLastCheckedAt">baru saja</span>
                    </div>
                </div>
                <button type="button" id="btnCheckExportStatus" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i>Periksa kembali
                </button>
            </div>
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_COMPLETED && $batch->expires_at && $batch->expires_at->isPast())
        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-clock-history me-1" aria-hidden="true"></i>
            <strong>Hasil Ekspor Kedaluwarsa:</strong> Berkas ekspor privat hanya berlaku 24 jam dan sudah melewati masa berlaku. Buat ekspor baru dari halaman Upload &amp; Ekspor bila masih diperlukan.
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_COMPLETED)
        <div class="bg-success-subtle text-success-emphasis border border-success-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-check-circle-fill me-1" aria-hidden="true"></i>
            <strong>Ekspor Selesai:</strong> Berkas siap diunduh oleh pemohon ekspor sebelum masa berlaku berakhir.
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_COMPLETED_WITH_ERRORS)
        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>
            <strong>Ekspor Selesai Sebagian:</strong> Beberapa baris tidak dapat disertakan. Periksa rincian baris atau laporan error.
        </div>
    @elseif($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && $batch->state === \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_FAILED)
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>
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

@if($batch->kind === \App\Models\Elabel\Dynamic\ArchiveBatch::KIND_EXPORT_CATALOG && in_array($batch->state, [\App\Models\Elabel\Dynamic\ArchiveBatch::STATE_QUEUED, \App\Models\Elabel\Dynamic\ArchiveBatch::STATE_PROCESSING], true))
@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const panel = document.getElementById('exportStatusPanel');
    if (!panel) return;

    const pollUrl = panel.dataset.pollUrl;
    const unitId = panel.dataset.unitId || '';
    const statusTextEl = document.getElementById('exportStatusText');
    const lastCheckedEl = document.getElementById('exportLastCheckedAt');
    const spinnerEl = document.getElementById('exportStatusSpinner');
    const checkBtn = document.getElementById('btnCheckExportStatus');

    const POLL_INTERVAL_MS = 5000;
    const MAX_AUTO_MS = 120000;
    const startedAt = Date.now();
    let timerId = null;
    let inFlight = false;
    let stopped = false;
    let lastAnnouncedState = panel.dataset.initialState || '';

    const formatTimeNow = function () {
        try {
            return new Date().toLocaleTimeString('id-ID', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
        } catch (e) {
            return 'baru saja';
        }
    };

    const stopAutoPolling = function (reasonMsg, keepManual = true) {
        stopped = true;
        if (timerId) {
            clearTimeout(timerId);
            timerId = null;
        }
        if (spinnerEl) spinnerEl.classList.add('d-none');
        if (reasonMsg && statusTextEl) statusTextEl.textContent = reasonMsg;
        if (checkBtn) checkBtn.disabled = !keepManual;
    };

    const scheduleNext = function () {
        if (stopped) return;
        if (Date.now() - startedAt >= MAX_AUTO_MS) {
            stopAutoPolling('Pemantauan otomatis dihentikan setelah 2 menit. Pekerjaan mungkin masih berjalan di antrean—klik Periksa kembali untuk melihat status terbaru.', true);
            return;
        }
        if (document.hidden) return;
        timerId = setTimeout(function () {
            checkStatus(false);
        }, POLL_INTERVAL_MS);
    };

    const checkStatus = function (isManual) {
        if (inFlight) return;
        if (!isManual && (stopped || document.hidden)) return;

        inFlight = true;
        if (checkBtn) checkBtn.disabled = true;

        fetch(pollUrl, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
                ...(unitId ? { 'X-Archive-Unit-Id': unitId } : {}),
            },
        })
            .then(function (res) {
                if (res.status === 401 || res.status === 403 || res.redirected) {
                    stopAutoPolling('Sesi atau hak akses berubah. Silakan muat ulang halaman atau masuk kembali.', false);
                    return null;
                }
                const ct = res.headers.get('content-type') || '';
                if (!ct.includes('application/json')) {
                    stopAutoPolling('Respons tidak terduga dari server. Silakan muat ulang halaman.', true);
                    return null;
                }
                if (!res.ok) throw new Error('HTTP ' + res.status);
                return res.json();
            })
            .then(function (payload) {
                if (!payload || !payload.data) return;
                if (lastCheckedEl) lastCheckedEl.textContent = formatTimeNow();

                const state = String(payload.data.state || '');
                if (state === 'queued' || state === 'processing') {
                    if (state !== lastAnnouncedState && statusTextEl) {
                        statusTextEl.textContent = state === 'queued'
                            ? 'Ekspor masuk antrean pemrosesan...'
                            : 'Ekspor sedang diproses oleh server...';
                        lastAnnouncedState = state;
                    }
                    if (!stopped) scheduleNext();
                    return;
                }

                // Status akhir (completed, failed, completed_with_errors, expired) -> muat ulang 1 kali
                stopAutoPolling('Status akhir diterima. Memuat ulang tampilan...', false);
                window.location.reload();
            })
            .catch(function () {
                if (lastCheckedEl) lastCheckedEl.textContent = formatTimeNow() + ' (gangguan koneksi)';
                if (statusTextEl) {
                    statusTextEl.textContent = 'Gangguan jaringan saat memeriksa status. Klik Periksa kembali untuk mencoba lagi.';
                }
                if (!stopped) scheduleNext();
            })
            .finally(function () {
                inFlight = false;
                if (checkBtn && !stopped) {
                    checkBtn.disabled = false;
                } else if (checkBtn && stopped && (!spinnerEl || spinnerEl.classList.contains('d-none'))) {
                    checkBtn.disabled = false;
                }
            });
    };

    if (checkBtn) {
        checkBtn.addEventListener('click', function () {
            checkStatus(true);
        });
    }

    document.addEventListener('visibilitychange', function () {
        if (!document.hidden && !stopped) {
            if (Date.now() - startedAt >= MAX_AUTO_MS) {
                stopAutoPolling('Pemantauan otomatis dihentikan setelah 2 menit. Klik Periksa kembali untuk melihat status terbaru.', true);
            } else {
                checkStatus(false);
            }
        } else if (document.hidden && timerId) {
            clearTimeout(timerId);
            timerId = null;
        }
    });

    window.addEventListener('pagehide', function () {
        stopped = true;
        if (timerId) clearTimeout(timerId);
    });

    scheduleNext();
});
</script>
@endpush
@endif

@if($batch->kind === 'import_items')
    @include('elabel.dynamic.imports._guide-modal')
@else
    @include('elabel.dynamic.uploads._guide-modal')
@endif
@endsection
