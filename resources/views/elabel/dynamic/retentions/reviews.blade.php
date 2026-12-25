@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1">
                <i class="bi bi-list-check me-2 text-primary"></i>Tinjauan Penyusutan Arsip (JRA)
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalRetentionGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ route('elabel.dynamic.retention-rules.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-calendar-check me-1"></i>Aturan Retensi
            </a>
            <form method="POST" action="{{ route('elabel.dynamic.retention-reviews.evaluate') }}">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-arrow-repeat me-1"></i>Evaluasi Daftar Tinjau
                </button>
            </form>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link fw-semibold" href="{{ route('elabel.dynamic.reports.items') }}">
                <i class="bi bi-file-earmark-bar-graph me-1"></i>Rekapitulasi Arsip
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active fw-semibold" aria-current="page" href="{{ route('elabel.dynamic.retention-reviews.index') }}">
                <i class="bi bi-list-check me-1"></i>Tinjauan Retensi
            </a>
        </li>
    </ul>

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-shield-check me-1"></i>
        Daftar ini hanya menampilkan dokumen yang berhak Anda lihat. Penahanan (<em>Hold</em>) memblokir pencatatan keputusan hingga penahanan dilepas secara eksplisit. Tidak ada penghapusan otomatis.
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small" role="status">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 5 Kartu Ringkasan Status --}}
    <div class="row g-2 mb-3">
        <div class="col-6 col-md">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3 h-100">
                <div class="text-body-secondary small">Aktif</div>
                <div class="fs-4 fw-bold text-primary">{{ $counts['aktif'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3 h-100">
                <div class="text-body-secondary small">Inaktif</div>
                <div class="fs-4 fw-bold text-secondary">{{ $counts['inaktif'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3 h-100">
                <div class="text-body-secondary small">Ditahan (Hold)</div>
                <div class="fs-4 fw-bold text-danger">{{ $counts['ditahan'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3 h-100">
                <div class="text-body-secondary small">Usulan Penyusutan</div>
                <div class="fs-4 fw-bold text-warning">{{ $counts['usulan'] }}</div>
            </div>
        </div>
        <div class="col-12 col-md">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3 h-100">
                <div class="text-body-secondary small">Diputuskan</div>
                <div class="fs-4 fw-bold text-success">{{ $counts['diputuskan'] }}</div>
            </div>
        </div>
    </div>

    {{-- Filter --}}
    <form method="GET" action="{{ route('elabel.dynamic.retention-reviews.index') }}" class="card border-0 shadow-sm rounded-4 bg-body p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label class="form-label small fw-semibold mb-1">Cari Dokumen</label>
                <input type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="No. register, nomor, atau nama dokumen...">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Status Tinjauan</label>
                <select name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="aktif" @selected(($filters['status'] ?? '') === 'aktif')>Aktif</option>
                    <option value="inaktif" @selected(($filters['status'] ?? '') === 'inaktif')>Inaktif</option>
                    <option value="ditahan" @selected(($filters['status'] ?? '') === 'ditahan')>Ditahan (Hold)</option>
                    <option value="usulan" @selected(($filters['status'] ?? '') === 'usulan')>Usulan Penyusutan</option>
                    <option value="diputuskan" @selected(($filters['status'] ?? '') === 'diputuskan')>Diputuskan</option>
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select name="archive_type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected((int) ($filters['archive_type_id'] ?? 0) === (int) $t->id)>{{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Filter</button>
                <a href="{{ route('elabel.dynamic.retention-reviews.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>

    {{-- Tabel & Kartu Responsif --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-body p-0">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Dokumen</th>
                            <th>Aturan &amp; Jadwal</th>
                            <th>Status</th>
                            <th>Keputusan / Penahanan</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($reviews as $rev)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $rev->item?->nama_dokumen ?? '-' }}</div>
                                    <div class="text-body-secondary font-monospace">{{ $rev->item?->register_no }} · {{ $rev->item?->nomor_dokumen }}</div>
                                </td>
                                <td>
                                    <div>{{ $rev->item?->archiveType?->nama ?? '-' }} (v{{ $rev->rule?->version ?? '-' }})</div>
                                    <div class="text-body-secondary">Inaktif: {{ $rev->inactive_on?->format('d/m/Y') }} · Jatuh Tempo: {{ $rev->due_on?->format('d/m/Y') }}</div>
                                </td>
                                <td>
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $rev->statusLabel() }}</span>
                                </td>
                                <td>
                                    @if($rev->isHeld())
                                        <div class="text-danger fw-semibold">Ditahan: {{ $rev->hold_reason }}</div>
                                    @elseif($rev->isDecided())
                                        <div class="fw-semibold text-success">{{ $rev->decisionLabel() }}</div>
                                        <div class="text-body-secondary" style="font-size: 0.72rem;">
                                            {{ $rev->decidedBy?->name ?? '-' }} · {{ $rev->decided_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                                        </div>
                                        @if($rev->evidence_path)
                                            <a href="{{ route('elabel.dynamic.retention-reviews.evidence', $rev) }}" class="btn btn-link btn-sm p-0 text-decoration-none">Unduh Bukti</a>
                                        @endif
                                    @else
                                        <span class="text-body-secondary">Menunggu tinjauan</span>
                                    @endif
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex gap-1">
                                        @if($rev->isHeld())
                                            <form method="POST" action="{{ route('elabel.dynamic.retention-reviews.release-hold', $rev) }}">
                                                @csrf
                                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                                <input type="hidden" name="lock_version" value="{{ $rev->lock_version }}">
                                                <button type="submit" class="btn btn-outline-warning btn-sm">Lepas Tahan</button>
                                            </form>
                                        @elseif(! $rev->isDecided())
                                            <button type="button" class="btn btn-outline-danger btn-sm js-btn-hold"
                                                data-action="{{ route('elabel.dynamic.retention-reviews.hold', $rev) }}"
                                                data-lock="{{ $rev->lock_version }}"
                                                data-title="{{ $rev->item?->nama_dokumen }}">Tahan</button>
                                            <button type="button" class="btn btn-primary btn-sm js-btn-decision"
                                                data-action="{{ route('elabel.dynamic.retention-reviews.decision', $rev) }}"
                                                data-lock="{{ $rev->lock_version }}"
                                                data-title="{{ $rev->item?->nama_dokumen }}">Keputusan</button>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-center text-body-secondary py-4">Belum ada daftar tinjau retensi. Klik <strong>Evaluasi Daftar Tinjau</strong> untuk memulai.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-3 d-flex flex-column gap-2">
                @forelse($reviews as $rev)
                    <div class="border rounded-3 p-3 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold">{{ $rev->item?->register_no }}</span>
                            <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ $rev->statusLabel() }}</span>
                        </div>
                        <div class="fw-semibold">{{ $rev->item?->nama_dokumen ?? '-' }}</div>
                        <div class="text-body-secondary mb-2">Jatuh Tempo: {{ $rev->due_on?->format('d/m/Y') }}</div>
                        @if($rev->isHeld())
                            <div class="text-danger mb-2">Ditahan: {{ $rev->hold_reason }}</div>
                            <form method="POST" action="{{ route('elabel.dynamic.retention-reviews.release-hold', $rev) }}">
                                @csrf
                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                <input type="hidden" name="lock_version" value="{{ $rev->lock_version }}">
                                <button type="submit" class="btn btn-outline-warning btn-sm w-100">Lepas Tahan</button>
                            </form>
                        @elseif(! $rev->isDecided())
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-outline-danger btn-sm flex-fill js-btn-hold"
                                    data-action="{{ route('elabel.dynamic.retention-reviews.hold', $rev) }}"
                                    data-lock="{{ $rev->lock_version }}"
                                    data-title="{{ $rev->item?->nama_dokumen }}">Tahan</button>
                                <button type="button" class="btn btn-primary btn-sm flex-fill js-btn-decision"
                                    data-action="{{ route('elabel.dynamic.retention-reviews.decision', $rev) }}"
                                    data-lock="{{ $rev->lock_version }}"
                                    data-title="{{ $rev->item?->nama_dokumen }}">Keputusan</button>
                            </div>
                        @elseif($rev->evidence_path)
                            <a href="{{ route('elabel.dynamic.retention-reviews.evidence', $rev) }}" class="btn btn-outline-primary btn-sm w-100">Unduh Bukti</a>
                        @endif
                    </div>
                @empty
                    <div class="text-center text-body-secondary py-3">Belum ada daftar tinjau retensi.</div>
                @endforelse
            </div>
        </div>
        @if($reviews->hasPages())
            <div class="card-footer bg-transparent border-top">
                {{ $reviews->links() }}
            </div>
        @endif
    </div>
</div>

{{-- Modal Hold --}}
<div class="modal fade" id="modalHoldReview" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="formHoldReview" class="modal-content border-0 shadow rounded-4 bg-body text-body">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <input type="hidden" name="lock_version" id="holdLockVersion">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">Tahan Penyusutan (Hold)</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="fw-semibold mb-2" id="holdDocTitle">-</div>
                <label class="form-label fw-semibold">Alasan Penahanan</label>
                <textarea name="hold_reason" rows="3" class="form-control form-control-sm" required placeholder="Contoh: Sedang dalam pemeriksaan BPK / sengketa hukum..."></textarea>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-danger btn-sm">Simpan Penahanan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Catat Keputusan --}}
<div class="modal fade" id="modalDecisionReview" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" id="formDecisionReview" enctype="multipart/form-data" class="modal-content border-0 shadow rounded-4 bg-body text-body">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <input type="hidden" name="lock_version" id="decisionLockVersion">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold">Catat Keputusan Penyusutan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small d-flex flex-column gap-2">
                <div class="fw-semibold" id="decisionDocTitle">-</div>
                <div>
                    <label class="form-label fw-semibold mb-1">Keputusan</label>
                    <select name="decision" class="form-select form-select-sm" required>
                        <option value="pertahankan">Pertahankan</option>
                        <option value="permanen">Permanen</option>
                        <option value="usulkan_musnah">Usulkan Musnah</option>
                        <option value="dinilai_kembali">Dinilai Kembali</option>
                    </select>
                </div>
                <div>
                    <label class="form-label fw-semibold mb-1">Catatan Keputusan (Opsional)</label>
                    <textarea name="decision_notes" rows="2" class="form-control form-control-sm"></textarea>
                </div>
                <div>
                    <label class="form-label fw-semibold mb-1">Berkas Bukti / Berita Acara (Opsional, PDF/JPG/PNG)</label>
                    <input type="file" name="evidence" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Keputusan</button>
            </div>
        </form>
    </div>
</div>

@include('elabel.dynamic.retentions._guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const holdModalEl = document.getElementById('modalHoldReview');
    const holdForm = document.getElementById('formHoldReview');
    const holdLock = document.getElementById('holdLockVersion');
    const holdTitle = document.getElementById('holdDocTitle');

    document.querySelectorAll('.js-btn-hold').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!holdForm || !holdModalEl) return;
            holdForm.action = btn.dataset.action || '';
            if (holdLock) holdLock.value = btn.dataset.lock || '1';
            if (holdTitle) holdTitle.textContent = btn.dataset.title || '-';
            if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(holdModalEl).show();
        });
    });

    const decModalEl = document.getElementById('modalDecisionReview');
    const decForm = document.getElementById('formDecisionReview');
    const decLock = document.getElementById('decisionLockVersion');
    const decTitle = document.getElementById('decisionDocTitle');

    document.querySelectorAll('.js-btn-decision').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!decForm || !decModalEl) return;
            decForm.action = btn.dataset.action || '';
            if (decLock) decLock.value = btn.dataset.lock || '1';
            if (decTitle) decTitle.textContent = btn.dataset.title || '-';
            if (window.bootstrap) window.bootstrap.Modal.getOrCreateInstance(decModalEl).show();
        });
    });
});
</script>
@endpush
@endsection
