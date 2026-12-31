@extends('layouts.app')

@section('title', 'Riwayat Aktivitas Terpadu')

@section('content')
@php
    $tabStyles = [
        'all' => ['active' => 'btn-primary shadow-sm', 'badge' => 'bg-white text-primary', 'icon' => null],
        'erandis' => ['active' => 'btn-warning text-dark shadow-sm', 'badge' => 'bg-dark text-white', 'icon' => 'bi-car-front'],
        'sipat' => ['active' => 'btn-primary shadow-sm', 'badge' => 'bg-white text-primary', 'icon' => 'bi-geo-alt'],
        'elabel' => ['active' => 'btn-info text-dark shadow-sm', 'badge' => 'bg-dark text-white', 'icon' => 'bi-archive'],
        'pemanfaatan' => ['active' => 'btn-success shadow-sm', 'badge' => 'bg-white text-success', 'icon' => 'bi-building-check'],
        'other' => ['active' => 'btn-secondary shadow-sm', 'badge' => 'bg-white text-secondary', 'icon' => 'bi-layers'],
    ];

    $buildTabUrl = static function (string $moduleKey) use ($search): string {
        $params = ['module' => $moduleKey];
        if (!empty($search)) {
            $params['search'] = $search;
        }
        return route('activities.index', $params);
    };
@endphp

<div class="container-fluid px-0">
    <!-- Header Halaman -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom gap-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge bg-primary-subtle text-primary fw-semibold px-2.5 py-1 rounded-pill small">
                    <i class="bi bi-shield-check me-1"></i> PENGAWASAN
                </span>
                <span class="text-body-secondary small">&bull;</span>
                <span class="text-body-secondary small">Rekam Jejak Lintas Modul</span>
            </div>
            <h3 class="fw-bold text-navy mb-1">Riwayat Aktivitas Sistem</h3>
            <p class="text-body-secondary mb-0 small">Pilih aktivitas untuk melihat siapa yang melakukannya, kapan, dan data apa yang berubah.</p>
        </div>
        <div class="d-flex align-items-center gap-2">
            <span class="badge bg-body-tertiary text-body-secondary border rounded-pill px-3 py-2 fw-medium small">
                <i class="bi bi-lock-fill me-1 text-success"></i> Hanya dapat dilihat
            </span>
        </div>
    </div>

    @if(!empty($unavailableSources))
        <div class="alert alert-info border-0 border-start border-info border-4 shadow-sm rounded-3 py-2.5 px-3 mb-3 d-flex align-items-start gap-2" role="status">
            <i class="bi bi-info-circle-fill text-info mt-0.5 flex-shrink-0"></i>
            <div class="small">
                <strong>Sebagian riwayat belum tersedia.</strong> Riwayat yang belum dapat dimuat
                <span class="font-monospace">{{ implode(', ', array_intersect_key(\App\Services\ActivityLogService::SOURCE_LABELS, array_flip($unavailableSources))) }}</span>.
                Daftar menampilkan aktivitas dari sumber yang tersedia.
            </div>
        </div>
    @endif

    @if(!empty($searchWarning))
        <div class="alert alert-warning border-0 border-start border-warning border-4 shadow-sm rounded-3 py-2.5 px-3 mb-3 d-flex align-items-start gap-2" role="alert">
            <i class="bi bi-exclamation-triangle-fill text-warning mt-0.5 flex-shrink-0"></i>
            <div class="small">
                <strong>Pencarian Tidak Dapat Diverifikasi:</strong> {{ $searchWarning }}
            </div>
        </div>
    @endif

    <!-- Filter Toolbar: Tab Modul & Pencarian Cepat -->
    <div class="admin-card p-3 mb-3">
        <div class="d-flex flex-column flex-xl-row justify-content-between align-items-xl-center gap-3">
            <!-- Navigasi Tab Modul Cepat (reset page, pertahankan search) -->
            <nav aria-label="Filter modul aktivitas" class="d-flex flex-wrap gap-1.5 align-items-center">
                @foreach($modules as $moduleKey => $moduleLabel)
                    @php
                        $style = $tabStyles[$moduleKey] ?? $tabStyles['other'];
                        $isActive = $selectedModule === $moduleKey;
                    @endphp
                    <a href="{{ $buildTabUrl($moduleKey) }}"
                       class="btn btn-sm rounded-pill px-3 fw-medium {{ $isActive ? $style['active'] : 'btn-outline-secondary' }}"
                       @if($isActive) aria-current="page" @endif>
                        @if(!empty($style['icon']))
                            <i class="bi {{ $style['icon'] }} me-1" aria-hidden="true"></i>
                        @endif
                        <span>{{ $moduleLabel }}</span>
                        <span class="badge {{ $isActive ? $style['badge'] : 'bg-secondary-subtle text-body-secondary' }} rounded-pill ms-1">{{ number_format($counts[$moduleKey] ?? 0) }}</span>
                    </a>
                @endforeach
            </nav>

            <!-- Pencarian Cepat Teks -->
            <form method="GET" action="{{ route('activities.index') }}" class="d-flex align-items-center gap-2 m-0" style="min-width: 280px;">
                <input type="hidden" name="module" value="{{ $selectedModule }}">
                <div class="input-group input-group-sm">
                    <span class="input-group-text bg-body-tertiary border-end-0 text-body-secondary">
                        <i class="bi bi-search" aria-hidden="true"></i>
                    </span>
                    <input type="text"
                           name="search"
                           value="{{ $search ?? '' }}"
                           maxlength="200"
                           class="form-control border-start-0 ps-0"
                           aria-label="Cari aktivitas, nama, atau email pengguna"
                           placeholder="Cari aktivitas, nama, atau email...">
                    @if(!empty($search))
                        <a href="{{ route('activities.index', ['module' => $selectedModule]) }}" class="btn btn-outline-secondary" title="Hapus Pencarian" aria-label="Hapus Pencarian">
                            <i class="bi bi-x-lg" aria-hidden="true"></i>
                        </a>
                    @endif
                    <button type="submit" class="btn btn-primary px-3">Cari</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Tabel Aktivitas Ramping & Informatif -->
    <div class="admin-card overflow-hidden shadow-sm">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 activity-table">
                <thead class="bg-body-tertiary text-body-secondary small">
                    <tr>
                        <th class="py-3 px-3" style="width: 175px;">Modul</th>
                        <th class="py-3 px-3">Aktivitas &amp; Perubahan Data</th>
                        <th class="py-3 px-3" style="width: 210px;">Dilakukan oleh</th>
                        <th class="py-3 px-3" style="width: 180px;">Waktu</th>
                        <th class="py-3 pe-3 text-end" style="width: 50px;"><span class="visually-hidden">Detail</span></th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($activities as $activity)
                        @php
                            $hasBefore = (bool) ($activity->has_before ?? false);
                            $hasAfter = (bool) ($activity->has_after ?? false);
                            $actorStatus = $activity->actor['status'] ?? 'unknown';
                            $actorName = $activity->actor['name'] ?? 'Pelaku tidak diketahui';
                            $actorEmail = $activity->actor['email'] ?? null;

                            $moduleStyle = match($activity->module_key) {
                                'sipat' => ['badge' => 'bg-primary-subtle text-primary border-primary-subtle', 'icon' => 'bi-geo-alt-fill'],
                                'elabel' => ['badge' => 'bg-info-subtle text-info-emphasis border-info-subtle', 'icon' => 'bi-archive-fill'],
                                'pemanfaatan' => ['badge' => 'bg-success-subtle text-success border-success-subtle', 'icon' => 'bi-building-check'],
                                'other' => ['badge' => 'bg-secondary-subtle text-body-secondary border-secondary-subtle', 'icon' => 'bi-layers-fill'],
                                default => ['badge' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle', 'icon' => 'bi-car-front-fill'],
                            };

                            $actionDot = match($activity->type) {
                                'success' => 'text-success',
                                'danger' => 'text-danger',
                                'warning' => 'text-warning',
                                default => 'text-info',
                            };
                        @endphp
                        <tr class="activity-row"
                            tabindex="0"
                            role="button"
                            aria-label="Lihat detail aktivitas {{ $activity->module_label }} nomor {{ $activity->id }}"
                            data-detail-url="{{ route('activities.show', ['source' => $activity->source, 'id' => $activity->id]) }}"
                            data-source="{{ $activity->source }}"
                            data-id="{{ $activity->id }}"
                        >
                            <!-- Kolom 1: Modul & Aksi Terpadu -->
                            <td class="px-3">
                                <span class="badge border rounded-pill px-2.5 py-1.5 d-inline-flex align-items-center gap-1.5 font-monospace {{ $moduleStyle['badge'] }}" style="font-size: 0.72rem;">
                                    <i class="bi bi-circle-fill {{ $actionDot }}" style="font-size: 0.45rem;" aria-hidden="true"></i>
                                    <i class="bi {{ $moduleStyle['icon'] }}" aria-hidden="true"></i>
                                    <span>{{ $activity->module_label }}</span>
                                </span>
                            </td>

                            <!-- Kolom 2: Aktivitas + Indikator Payload Perubahan -->
                            <td class="px-3 py-2.5">
                                <div class="fw-semibold text-body mb-1 text-break" style="font-size: 0.88rem; line-height: 1.35;">
                                    {{ $activity->description }}
                                </div>
                                <div class="d-flex flex-wrap align-items-center gap-1.5">
                                    @php
                                        $actionLabel = $activity->action_label ?? null;
                                        $actionBadgeStyle = match($activity->action_badge ?? 'secondary') {
                                            'success' => 'bg-success-subtle text-success border-success-subtle',
                                            'danger' => 'bg-danger-subtle text-danger border-danger-subtle',
                                            'warning' => 'bg-warning-subtle text-warning-emphasis border-warning-subtle',
                                            'info' => 'bg-info-subtle text-info-emphasis border-info-subtle',
                                            default => 'bg-secondary-subtle text-body-secondary border-secondary-subtle',
                                        };
                                        $actionIcon = match($activity->action_key ?? '') {
                                            'create', 'import', 'restore', 'approve' => 'bi-plus-circle',
                                            'delete', 'reject' => 'bi-dash-circle',
                                            'update', 'merge', 'split' => 'bi-pencil-square',
                                            default => 'bi-tag',
                                        };
                                        $payloadLabel = $activity->payload_label ?? 'Catatan';
                                    @endphp
                                    @if(!empty($actionLabel))
                                        <span class="badge border rounded-pill py-0.5 px-2 {{ $actionBadgeStyle }}" style="font-size: 0.68rem;">
                                            <i class="bi {{ $actionIcon }} me-1" aria-hidden="true"></i>{{ $actionLabel }}
                                        </span>
                                    @endif
                                    @if($hasBefore || $hasAfter)
                                        <span class="badge bg-body-tertiary text-body-secondary border rounded-pill py-0.5 px-2" style="font-size: 0.68rem;">
                                            <i class="bi {{ ($hasBefore && $hasAfter) ? 'bi-arrow-left-right' : 'bi-file-earmark-diff' }} me-1" aria-hidden="true"></i>{{ $payloadLabel }}
                                        </span>
                                    @elseif(empty($actionLabel))
                                        <span class="text-body-secondary opacity-75" style="font-size: 0.68rem;">
                                            <i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Catatan
                                        </span>
                                    @endif
                                    <span class="text-body-secondary font-monospace opacity-75" style="font-size: 0.66rem;">
                                        {{ $activity->source_label }} · No. {{ $activity->id }}
                                    </span>
                                </div>
                            </td>

                            <!-- Kolom 3: Pengguna Ringkas -->
                            <td class="px-3">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="rounded-circle bg-body-tertiary border d-flex align-items-center justify-content-center text-body-secondary flex-shrink-0" style="width: 28px; height: 28px; font-size: 0.75rem;">
                                        @if(in_array($actorStatus, ['found', 'historical'], true))
                                            <i class="bi bi-person-fill" aria-hidden="true"></i>
                                        @elseif($actorStatus === 'system')
                                            <i class="bi bi-gear" aria-hidden="true"></i>
                                        @elseif($actorStatus === 'deleted')
                                            <i class="bi bi-person-x" aria-hidden="true"></i>
                                        @else
                                            <i class="bi bi-question-lg" aria-hidden="true"></i>
                                        @endif
                                    </div>
                                    <div class="overflow-hidden" style="max-width: 155px;">
                                        <div class="small text-truncate {{ in_array($actorStatus, ['found', 'historical'], true) ? 'fw-semibold text-body' : 'fst-italic text-body-secondary' }}" title="{{ $actorName }}">
                                            {{ $actorName }}
                                        </div>
                                        <div class="small text-body-secondary">{{ $activity->actor['note'] }}</div>
                                        @if(!empty($actorEmail))
                                            <div class="text-body-secondary text-truncate font-monospace" style="font-size: 0.7rem;" title="{{ $actorEmail }}">{{ $actorEmail }}</div>
                                        @endif
                                    </div>
                                </div>
                            </td>

                            <!-- Kolom 4: Waktu Terformat -->
                            <td class="px-3">
                                @if($activity->created_at)
                                    <div class="fw-medium text-body font-monospace" style="font-size: 0.78rem;">
                                        {{ $activity->created_at->translatedFormat('d M Y, H:i') }}
                                    </div>
                                    <div class="text-body-secondary" style="font-size: 0.72rem;">
                                        {{ $activity->created_at->diffForHumans() }}
                                    </div>
                                @else
                                    <div class="text-body-secondary fst-italic small">Waktu tidak tersedia</div>
                                @endif
                            </td>

                            <!-- Kolom 5: Aksi Panah Minimalis -->
                            <td class="pe-3 text-end">
                                <span class="btn btn-sm btn-outline-secondary rounded-circle p-0 d-inline-flex align-items-center justify-content-center shadow-none" style="width: 30px; height: 30px;" aria-hidden="true">
                                    <i class="bi bi-chevron-right small"></i>
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center py-5">
                                <div class="py-4">
                                    <i class="bi bi-journal-x fs-1 text-body-secondary opacity-50" aria-hidden="true"></i>
                                    <p class="text-body-secondary mt-2 mb-0">Belum ada riwayat aktivitas yang tercatat untuk filter ini.</p>
                                    @if(!empty($search) || $selectedModule !== 'all')
                                        <a href="{{ route('activities.index') }}" class="btn btn-sm btn-outline-primary rounded-pill mt-3 px-3">
                                            <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Reset Seluruh Filter
                                        </a>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($activities->hasPages())
            <div class="px-4 py-3 bg-body-tertiary border-top d-flex justify-content-between align-items-center flex-wrap gap-2">
                <span class="small text-body-secondary">
                    Menampilkan <strong>{{ $activities->firstItem() ?? 0 }}</strong> sampai <strong>{{ $activities->lastItem() ?? 0 }}</strong> dari <strong>{{ number_format($activities->total()) }}</strong> aktivitas
                </span>
                <div>
                    {{ $activities->links() }}
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Modal Detail Aktivitas dengan Dual-Mode (Tabel Diff & Raw JSON) -->
<div class="modal fade" id="activityDetailModal" tabindex="-1" aria-labelledby="activityDetailModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg rounded-4 overflow-hidden">
            <div class="modal-header border-bottom px-4 py-3 bg-body-tertiary">
                <div class="pe-3">
                    <h5 class="modal-title fw-bold text-body mb-0" id="activityDetailModalLabel">Detail Jejak Aktivitas</h5>
                    <small class="text-body-secondary font-monospace" id="activityDetailMeta"></small>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4" id="activityModalBody" aria-busy="false">
                <!-- Loading State -->
                <div id="activityLoadingState" class="text-center py-5 d-none" aria-live="polite">
                    <div class="spinner-border text-primary mb-3" role="status">
                        <span class="visually-hidden">Memuat detail aktivitas...</span>
                    </div>
                    <div class="text-body-secondary small fw-medium">Memuat rincian aktivitas…</div>
                </div>

                <!-- Error State -->
                <div id="activityErrorState" class="alert alert-danger border-0 rounded-3 d-none mb-0" role="alert" aria-live="assertive">
                    <div class="d-flex align-items-start gap-2">
                        <i class="bi bi-exclamation-triangle-fill fs-5 flex-shrink-0 mt-0.5" aria-hidden="true"></i>
                        <div class="flex-grow-1">
                            <div class="fw-semibold mb-1">Gagal Memuat Detail Aktivitas</div>
                            <p class="small mb-3" id="activityErrorMessage">Terjadi kendala saat mengambil data. Silakan coba lagi.</p>
                            <button type="button" class="btn btn-sm btn-outline-danger rounded-pill px-3" id="activityRetryBtn">
                                <i class="bi bi-arrow-clockwise me-1" aria-hidden="true"></i> Coba Lagi
                            </button>
                        </div>
                    </div>
                </div>

                <!-- Content State -->
                <div id="activityContentState" class="d-none">
                    <!-- Deskripsi Utama -->
                    <div class="p-3 bg-body-tertiary rounded-3 border mb-3">
                        <div class="text-body-secondary small fw-semibold text-uppercase mb-1" style="font-size: 0.7rem; letter-spacing: 0.5px;">Deskripsi Aktivitas</div>
                        <div class="fw-semibold text-body fs-6 text-break" id="activityDetailDescription">-</div>
                    </div>

                    <!-- Metadata Singkat -->
                    <div class="row g-3 mb-4">
                        <div class="col-sm-4">
                            <small class="text-body-secondary d-block fw-semibold" style="font-size: 0.72rem;">MODUL</small>
                            <span class="fw-bold text-body" id="activityDetailModule">-</span>
                        </div>
                        <div class="col-sm-4">
                            <small class="text-body-secondary d-block fw-semibold" style="font-size: 0.72rem;">DILAKUKAN OLEH</small>
                            <span class="fw-bold text-body d-block text-break" id="activityDetailUser">-</span>
                            <small class="text-body-secondary font-monospace d-block text-break" id="activityDetailUserEmail"></small>
                        </div>
                        <div class="col-sm-4">
                            <small class="text-body-secondary d-block fw-semibold" style="font-size: 0.72rem;">WAKTU KEJADIAN</small>
                            <span class="fw-bold text-body font-monospace small d-block" id="activityDetailTime">-</span>
                            <small class="text-body-secondary d-block" id="activityDetailTimeHuman"></small>
                        </div>
                    </div>

                    <!-- Peringatan JSON Rusak (jika ada) -->
                    <div id="activityInvalidJsonWarning" class="alert alert-warning border-0 rounded-3 small py-2 px-3 mb-3 d-none" role="status"></div>

                    <!-- Tabs Mode Tampilan: Perbandingan vs Rincian teknis -->
                    <ul class="nav nav-pills mb-3 p-1 bg-body-tertiary rounded-pill border d-inline-flex" id="payloadTab" role="tablist">
                        <li class="nav-item" role="presentation">
                            <button class="nav-link active rounded-pill px-3 py-1 small fw-medium" id="diff-tab" data-bs-toggle="pill" data-bs-target="#diff-tab-pane" type="button" role="tab" aria-controls="diff-tab-pane" aria-selected="true">
                                <i class="bi bi-table me-1" aria-hidden="true"></i> Perbandingan
                            </button>
                        </li>
                        <li class="nav-item" role="presentation">
                            <button class="nav-link rounded-pill px-3 py-1 small fw-medium" id="json-tab" data-bs-toggle="pill" data-bs-target="#json-tab-pane" type="button" role="tab" aria-controls="json-tab-pane" aria-selected="false">
                                <i class="bi bi-code-slash me-1" aria-hidden="true"></i> Rincian teknis
                            </button>
                        </li>
                    </ul>

                    <div class="tab-content" id="payloadTabContent">
                        <!-- Tab 1: Visual Table Diff -->
                        <div class="tab-pane fade show active" id="diff-tab-pane" role="tabpanel" aria-labelledby="diff-tab" tabindex="0">
                            <div id="diffTableContainer" class="border rounded-3 overflow-hidden table-responsive"></div>
                        </div>

                        <!-- Tab 2: Raw JSON Dual Columns -->
                        <div class="tab-pane fade" id="json-tab-pane" role="tabpanel" aria-labelledby="json-tab" tabindex="0">
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold text-danger small"><i class="bi bi-arrow-left-circle me-1" aria-hidden="true"></i> Data Sebelum</span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary text-decoration-none small js-copy-json" data-copy-target="activityDetailBefore">
                                                <i class="bi bi-clipboard me-1" aria-hidden="true"></i>Salin
                                            </button>
                                        </div>
                                        <pre class="mb-0 text-body activity-detail-code" id="activityDetailBefore">(Tidak ada data)</pre>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                                        <div class="d-flex justify-content-between align-items-center mb-2">
                                            <span class="fw-semibold text-success small"><i class="bi bi-arrow-right-circle me-1" aria-hidden="true"></i> Data Sesudah</span>
                                            <button type="button" class="btn btn-link btn-sm p-0 text-body-secondary text-decoration-none small js-copy-json" data-copy-target="activityDetailAfter">
                                                <i class="bi bi-clipboard me-1" aria-hidden="true"></i>Salin
                                            </button>
                                        </div>
                                        <pre class="mb-0 text-body activity-detail-code" id="activityDetailAfter">(Tidak ada data)</pre>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer border-top px-4 py-2.5 bg-body-tertiary">
                <button type="button" class="btn btn-secondary rounded-pill px-4 btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<style>
.activity-row {
    cursor: pointer;
    transition: background-color 0.15s ease-in-out;
}
.activity-row:hover {
    background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.05) !important;
}
.activity-row:focus-visible {
    outline: 2px solid var(--bs-primary);
    outline-offset: -2px;
    background-color: rgba(var(--bs-primary-rgb, 13, 110, 253), 0.07) !important;
}
.activity-detail-code,
.activity-nested-value {
    white-space: pre-wrap;
    word-break: break-word;
    font-family: var(--bs-font-monospace, monospace);
    font-size: 0.78rem;
    line-height: 1.45;
}
.activity-detail-code {
    max-height: 280px;
    overflow-y: auto;
}
.activity-nested-value {
    max-height: 180px;
    overflow-y: auto;
}
</style>
@endsection

@push('scripts')
<script>
(function initActivityLogViewer() {
    'use strict';

    const modalEl = document.getElementById('activityDetailModal');
    if (!modalEl) return;

    const modalBody = document.getElementById('activityModalBody');
    const loadingEl = document.getElementById('activityLoadingState');
    const errorEl = document.getElementById('activityErrorState');
    const errorMsgEl = document.getElementById('activityErrorMessage');
    const retryBtn = document.getElementById('activityRetryBtn');
    const contentEl = document.getElementById('activityContentState');
    const metaEl = document.getElementById('activityDetailMeta');
    const descEl = document.getElementById('activityDetailDescription');
    const modEl = document.getElementById('activityDetailModule');
    const userEl = document.getElementById('activityDetailUser');
    const userEmailEl = document.getElementById('activityDetailUserEmail');
    const timeEl = document.getElementById('activityDetailTime');
    const timeHumanEl = document.getElementById('activityDetailTimeHuman');
    const invalidWarnEl = document.getElementById('activityInvalidJsonWarning');
    const diffContainer = document.getElementById('diffTableContainer');
    const beforePre = document.getElementById('activityDetailBefore');
    const afterPre = document.getElementById('activityDetailAfter');
    const diffTabBtn = document.getElementById('diff-tab');

    let activeRequestId = 0;
    let activeAbortController = null;
    let activeDetailUrl = null;
    let lastTriggerEl = null;
    let modalOpenSeq = 0;
    let activeHideSeq = null;

    const KEY_LABELS = Object.freeze({
        guard: 'Jalur masuk',
        merged_opds: 'OPD yang digabung',
        target_opd: 'OPD tujuan',
        target_opd_id: 'Nomor OPD tujuan',
        count: 'Jumlah',
        affected: 'Jumlah data yang berubah',
        status: 'Status',
        remember: 'Ingat saya',
        ip_address: 'Alamat IP',
        target_email: 'Email akun yang dituju',
        target_user_id: 'Nomor akun yang dituju',
        user_id: 'Nomor pengguna',
        role: 'Peran pengguna',
        name: 'Nama',
        email: 'Email',
        opd_id: 'Nomor OPD',
        sub_opd_id: 'Nomor subunit',
        created_at: 'Waktu dibuat',
        updated_at: 'Waktu diperbarui',
        deleted_at: 'Waktu dihapus',
        no_polisi: 'Nomor polisi',
        idempotency_key: 'Penanda pencegah pencatatan ganda',
        correlation_id: 'Nomor penghubung aktivitas',
        nibar: 'NIBAR',
        kode_aset: 'NIBAR (KODE ASET)',
        nama_aset: 'NAMA ASET',
        id_aset: 'ID ASET',
        id_proses: 'ID PROSES',
        id_status: 'ID STATUS',
        tanggal_proses: 'TANGGAL PROSES',
        jenis_dokumen: 'JENIS DOKUMEN',
        status_dokumen: 'STATUS DOKUMEN',
        status_pencatatan: 'STATUS PENCATATAN',
    });

    const isPlainObject = (val) => val !== null && typeof val === 'object' && !Array.isArray(val);
    const hasOwn = (obj, key) => Object.prototype.hasOwnProperty.call(obj, key);

    function createEl(tag, className, text) {
        const el = document.createElement(tag);
        if (className) el.className = className;
        if (text !== undefined && text !== null) el.textContent = String(text);
        return el;
    }

    function clearModalState() {
        if (metaEl) metaEl.textContent = '';
        if (descEl) descEl.textContent = '-';
        if (modEl) modEl.textContent = '-';
        if (userEl) userEl.textContent = '-';
        if (userEmailEl) userEmailEl.textContent = '';
        if (timeEl) timeEl.textContent = '-';
        if (timeHumanEl) timeHumanEl.textContent = '';
        if (invalidWarnEl) {
            invalidWarnEl.textContent = '';
            invalidWarnEl.classList.add('d-none');
        }
        if (diffContainer) diffContainer.replaceChildren();
        if (beforePre) beforePre.textContent = '(Tidak ada data)';
        if (afterPre) afterPre.textContent = '(Tidak ada data)';
        if (diffTabBtn && window.bootstrap && bootstrap.Tab) {
            bootstrap.Tab.getOrCreateInstance(diffTabBtn).show();
        }
    }

    function showLoading() {
        if (modalBody) modalBody.setAttribute('aria-busy', 'true');
        if (loadingEl) loadingEl.classList.remove('d-none');
        if (errorEl) errorEl.classList.add('d-none');
        if (contentEl) contentEl.classList.add('d-none');
    }

    function showError(message) {
        if (modalBody) modalBody.setAttribute('aria-busy', 'false');
        if (loadingEl) loadingEl.classList.add('d-none');
        if (contentEl) contentEl.classList.add('d-none');
        if (errorMsgEl) errorMsgEl.textContent = message;
        if (errorEl) errorEl.classList.remove('d-none');
    }

    function showContent() {
        if (modalBody) modalBody.setAttribute('aria-busy', 'false');
        if (loadingEl) loadingEl.classList.add('d-none');
        if (errorEl) errorEl.classList.add('d-none');
        if (contentEl) contentEl.classList.remove('d-none');
    }

    function formatRawPayload(status, data) {
        if (status === 'invalid_json') {
            return '(Rincian lama tidak dapat dibaca)';
        }
        if (status === 'empty') {
            return '(Tidak ada data)';
        }
        if (data === null) {
            return 'null';
        }
        if (typeof data === 'boolean' || typeof data === 'number') {
            return String(data);
        }
        if (typeof data === 'string') {
            return data === '' ? '""' : data;
        }
        try {
            return JSON.stringify(data, null, 2);
        } catch (e) {
            return '(Data tidak dapat diformat)';
        }
    }

    function fieldLabel(key) {
        return hasOwn(KEY_LABELS, key) ? KEY_LABELS[key] : key.replace(/_/g, ' ');
    }

    function renderTypedCellContent(container, exists, value, colorClass, depth = 0) {
        if (!exists) {
            container.appendChild(createEl('span', 'text-body-secondary opacity-75 fst-italic', '(Tidak ada)'));
            return;
        }

        if (value === null) {
            container.appendChild(createEl('span', 'badge bg-secondary-subtle text-body-secondary border border-secondary-subtle font-monospace', 'Belum diisi'));
            return;
        }

        if (typeof value === 'boolean') {
            const cls = value
                ? 'badge bg-success-subtle text-success border border-success-subtle font-monospace'
                : 'badge bg-danger-subtle text-danger border border-danger-subtle font-monospace';
            container.appendChild(createEl('span', cls, value ? 'Ya' : 'Tidak'));
            return;
        }

        if (typeof value === 'number') {
            container.appendChild(createEl('span', colorClass || 'text-body', String(value)));
            return;
        }

        if (typeof value === 'string') {
            if (value === '') {
                container.appendChild(createEl('span', 'badge bg-secondary-subtle text-body-secondary border border-secondary-subtle font-monospace', 'Kosong'));
                return;
            }
            container.appendChild(createEl('span', colorClass || 'text-body', value));
            return;
        }

        if (typeof value === 'object') {
            const entries = Object.entries(value);
            if (!entries.length || depth >= 2 || entries.length > 30) {
                const summary = entries.length ? entries.length + ' bagian. Buka Rincian teknis untuk melihat semuanya.' : 'Kosong';
                container.appendChild(createEl('span', 'text-body-secondary', summary));
                return;
            }
            const list = createEl('ul', 'mb-0 ps-3');
            entries.forEach(([key, child]) => {
                const item = createEl('li', 'text-break');
                if (!Array.isArray(value)) item.appendChild(createEl('strong', 'me-2', fieldLabel(key)));
                renderTypedCellContent(item, true, child, colorClass, depth + 1);
                list.appendChild(item);
            });
            container.appendChild(list);
            return;
        }

        container.appendChild(createEl('span', colorClass || 'text-body', String(value)));
    }

    function valuesAreEqual(hasA, a, hasB, b) {
        if (hasA !== hasB) return false;
        if (a === b) return true;
        if (typeof a === 'object' && typeof b === 'object' && a !== null && b !== null) {
            try {
                return JSON.stringify(a) === JSON.stringify(b);
            } catch (e) {
                return false;
            }
        }
        return false;
    }

    function renderDiffTable(beforeStatus, beforeData, afterStatus, afterData) {
        if (!diffContainer) return;
        diffContainer.replaceChildren();

        const beforeEmpty = beforeStatus === 'empty' || beforeStatus === 'invalid_json';
        const afterEmpty = afterStatus === 'empty' || afterStatus === 'invalid_json';

        if (beforeEmpty && afterEmpty) {
            const box = createEl('div', 'p-4 text-center text-body-secondary');
            const icon = createEl('i', 'bi bi-chat-square-text fs-2 d-block mb-2 opacity-50');
            icon.setAttribute('aria-hidden', 'true');
            const msg = (beforeStatus === 'invalid_json' || afterStatus === 'invalid_json')
                ? 'Data lama tidak dapat dibaca sehingga perubahan tidak bisa dibandingkan.'
                : 'Tidak ada perubahan data yang tercatat untuk aktivitas ini.';
            box.appendChild(icon);
            box.appendChild(createEl('p', 'mb-0 small fw-medium', msg));
            diffContainer.appendChild(box);
            return;
        }

        const beforeIsObj = isPlainObject(beforeData);
        const afterIsObj = isPlainObject(afterData);

        // Jika salah satu berupa array atau primitif (bukan object key-value), tampilkan berdampingan
        if ((!beforeEmpty && !beforeIsObj) || (!afterEmpty && !afterIsObj)) {
            const table = createEl('table', 'table table-sm table-bordered align-middle mb-0');
            table.style.fontSize = '0.8rem';
            const thead = createEl('thead', 'bg-body-tertiary text-body-secondary');
            const hRow = document.createElement('tr');
            hRow.appendChild(createEl('th', 'ps-3 py-2 text-danger w-50', 'Nilai Sebelum'));
            hRow.appendChild(createEl('th', 'py-2 text-success w-50', 'Nilai Sesudah'));
            thead.appendChild(hRow);
            const tbody = document.createElement('tbody');
            const dRow = document.createElement('tr');
            const tdB = createEl('td', 'ps-3 py-2 text-break font-monospace');
            const tdA = createEl('td', 'py-2 text-break font-monospace');
            renderTypedCellContent(tdB, !beforeEmpty, beforeData, 'text-danger');
            renderTypedCellContent(tdA, !afterEmpty, afterData, 'text-success');
            dRow.appendChild(tdB);
            dRow.appendChild(tdA);
            tbody.appendChild(dRow);
            table.appendChild(thead);
            table.appendChild(tbody);
            diffContainer.appendChild(table);
            return;
        }

        const beforeObj = beforeIsObj ? beforeData : {};
        const afterObj = afterIsObj ? afterData : {};

        if (hasOwn(beforeObj, 'kode_aset') && !hasOwn(beforeObj, 'nibar')) beforeObj.nibar = beforeObj.kode_aset;
        if (hasOwn(afterObj, 'kode_aset') && !hasOwn(afterObj, 'nibar')) afterObj.nibar = afterObj.kode_aset;

        const priorityKeys = ['nibar', 'kode_aset', 'nama_aset', 'id_aset', 'id_proses'];
        const allKeys = Array.from(new Set([...Object.keys(beforeObj), ...Object.keys(afterObj)])).sort((a, b) => {
            const idxA = priorityKeys.indexOf(a);
            const idxB = priorityKeys.indexOf(b);
            if (idxA !== -1 && idxB !== -1) return idxA - idxB;
            if (idxA !== -1) return -1;
            if (idxB !== -1) return 1;
            return a.localeCompare(b);
        });

        if (allKeys.length === 0) {
            diffContainer.appendChild(
                createEl('div', 'p-3 text-center text-body-secondary small', 'Tidak ada data yang dapat dibandingkan.')
            );
            return;
        }

        const table = createEl('table', 'table table-sm table-bordered align-middle mb-0');
        table.style.fontSize = '0.8rem';

        const thead = createEl('thead', 'bg-body-tertiary text-body-secondary');
        const hRow = document.createElement('tr');
        const thKey = createEl('th', 'ps-3 py-2', 'Data');
        thKey.style.width = '28%';
        const thBefore = createEl('th', 'py-2 text-danger', 'Nilai Sebelum');
        thBefore.style.width = '36%';
        const thAfter = createEl('th', 'py-2 text-success', 'Nilai Sesudah');
        thAfter.style.width = '36%';
        hRow.append(thKey, thBefore, thAfter);
        thead.appendChild(hRow);

        const tbody = document.createElement('tbody');
        allKeys.forEach((key) => {
            const hasB = hasOwn(beforeObj, key);
            const hasA = hasOwn(afterObj, key);
            const valB = hasB ? beforeObj[key] : undefined;
            const valA = hasA ? afterObj[key] : undefined;
            const isChanged = !valuesAreEqual(hasB, valB, hasA, valA);
            const isNibarRow = key === 'nibar';

            const tr = document.createElement('tr');
            if (isNibarRow) {
                tr.className = 'bg-primary-subtle bg-opacity-25 border-start border-3 border-primary';
            } else if (isChanged) {
                tr.className = 'bg-warning-subtle bg-opacity-10';
            }

            const tdKey = createEl('td', 'ps-3 py-2 fw-semibold font-monospace text-break ' + (isNibarRow ? 'text-primary fw-bold' : 'text-body'));
            if (isNibarRow) {
                const icon = createEl('i', 'bi bi-qr-code me-1 text-primary');
                icon.setAttribute('aria-hidden', 'true');
                tdKey.appendChild(icon);
            }
            tdKey.appendChild(document.createTextNode(fieldLabel(key)));

            const tdB = createEl('td', 'py-2 text-break font-monospace');
            const colorB = isChanged && hasB ? 'text-danger fw-medium' : (isNibarRow ? 'text-body fw-bold' : 'text-body-secondary');
            renderTypedCellContent(tdB, hasB, valB, colorB);

            const tdA = createEl('td', 'py-2 text-break font-monospace');
            const colorA = isChanged && hasA ? 'text-success fw-bold' : (isNibarRow ? 'text-body fw-bold' : 'text-body-secondary');
            renderTypedCellContent(tdA, hasA, valA, colorA);

            tr.append(tdKey, tdB, tdA);
            tbody.appendChild(tr);
        });

        table.append(thead, tbody);
        diffContainer.appendChild(table);
    }

    function renderDetail(detail) {
        if (!detail) {
            showError('Detail aktivitas tidak tersedia.');
            return;
        }

        const timeLabel = detail.created_at_formatted || 'Waktu tidak tersedia';
        if (metaEl) metaEl.textContent = `${detail.source_label} · No. ${detail.id} • ${timeLabel}`;
        if (descEl) descEl.textContent = detail.description || '-';
        if (modEl) {
            const baseLabel = detail.module_label || '-';
            const actionPart = detail.action_label ? ` • ${detail.action_label}` : '';
            const payloadPart = detail.payload_label && (detail.before_status !== 'empty' || detail.after_status !== 'empty') ? ` (${detail.payload_label})` : '';
            modEl.textContent = `${baseLabel}${actionPart}${payloadPart}`;
        }
        if (userEl) {
            userEl.textContent = (detail.actor && detail.actor.name) ? detail.actor.name : 'Pelaku tidak diketahui';
        }
        if (userEmailEl) {
            const actor = detail.actor || {};
            const note = actor.status === 'found'
                ? 'Profil saat ini. Nama saat kejadian tidak tersedia.'
                : actor.note;
            userEmailEl.textContent = [note, actor.opd, actor.email].filter(Boolean).join(' · ');
        }
        if (timeEl) timeEl.textContent = timeLabel;
        if (timeHumanEl) timeHumanEl.textContent = detail.created_at_human || '';

        const invalidParts = [];
        if (detail.before_status === 'invalid_json') invalidParts.push('Data Sebelum');
        if (detail.after_status === 'invalid_json') invalidParts.push('Data Sesudah');
        if (invalidWarnEl) {
            if (invalidParts.length > 0) {
                invalidWarnEl.textContent = `Rincian lama tidak dapat dibaca pada ${invalidParts.join(' dan ')}.`;
                invalidWarnEl.classList.remove('d-none');
            } else {
                invalidWarnEl.textContent = '';
                invalidWarnEl.classList.add('d-none');
            }
        }

        if (beforePre) beforePre.textContent = formatRawPayload(detail.before_status, detail.before_data);
        if (afterPre) afterPre.textContent = formatRawPayload(detail.after_status, detail.after_data);

        renderDiffTable(detail.before_status, detail.before_data, detail.after_status, detail.after_data);
        showContent();
    }

    async function fetchDetail(url) {
        if (!url) return;

        if (activeAbortController) {
            activeAbortController.abort();
        }
        activeAbortController = new AbortController();
        const requestId = ++activeRequestId;
        activeDetailUrl = url;

        clearModalState();
        showLoading();

        try {
            const response = await fetch(url, {
                method: 'GET',
                credentials: 'same-origin',
                headers: {
                    'Accept': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                },
                signal: activeAbortController.signal,
            });

            if (requestId !== activeRequestId) return;

            let json = null;
            try {
                json = await response.json();
            } catch (e) {
                json = null;
            }

            if (requestId !== activeRequestId) return;

            if (!response.ok) {
                const msg = (json && typeof json.message === 'string' && json.message.trim() !== '')
                    ? json.message
                    : (response.status === 404
                        ? 'Data aktivitas tidak ditemukan.'
                        : (response.status === 403
                            ? 'Anda tidak memiliki hak akses untuk melihat detail aktivitas ini.'
                            : 'Rincian aktivitas belum dapat dimuat.'));
                showError(msg);
                return;
            }

            renderDetail(json ? json.data : null);
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            if (requestId !== activeRequestId) return;
            showError('Tidak dapat terhubung ke server. Periksa koneksi lalu coba lagi.');
        }
    }

    function openRowDetail(row) {
        if (!row || !row.dataset || !row.dataset.detailUrl) return;
        modalOpenSeq++;
        lastTriggerEl = row;
        if (window.bootstrap && bootstrap.Modal) {
            bootstrap.Modal.getOrCreateInstance(modalEl).show(row);
        }
        fetchDetail(row.dataset.detailUrl);
    }

    document.addEventListener('click', function (event) {
        const copyBtn = event.target.closest('.js-copy-json');
        if (copyBtn) {
            const targetId = copyBtn.dataset.copyTarget;
            const targetEl = targetId ? document.getElementById(targetId) : null;
            if (!targetEl || !navigator.clipboard) return;
            navigator.clipboard.writeText(targetEl.textContent || '').then(() => {
                if (typeof Swal !== 'undefined') {
                    Swal.fire({
                        toast: true,
                        position: 'top-end',
                        icon: 'success',
                        title: 'Rincian berhasil disalin',
                        showConfirmButton: false,
                        timer: 1500,
                    });
                }
            }).catch(() => {});
            return;
        }

        const row = event.target.closest('.activity-row');
        if (row) {
            openRowDetail(row);
        }
    });

    document.addEventListener('keydown', function (event) {
        const row = event.target.closest('.activity-row');
        if (!row) return;
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            openRowDetail(row);
        }
    });

    if (retryBtn) {
        retryBtn.addEventListener('click', function () {
            if (activeDetailUrl) {
                fetchDetail(activeDetailUrl);
            }
        });
    }

    modalEl.addEventListener('hide.bs.modal', function () {
        activeHideSeq = modalOpenSeq;
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        // Cegah event hidden.bs.modal terlambat dari penutupan sebelumnya
        // membatalkan fetch atau menghapus state pembukaan modal yang lebih baru.
        const isStaleHide = activeHideSeq !== null && activeHideSeq !== modalOpenSeq;
        if (isStaleHide || modalEl.classList.contains('show')) {
            if (isStaleHide && !modalEl.classList.contains('show') && window.bootstrap && bootstrap.Modal) {
                bootstrap.Modal.getOrCreateInstance(modalEl).show(lastTriggerEl || undefined);
            }
            return;
        }
        activeHideSeq = null;
        if (activeAbortController) {
            activeAbortController.abort();
            activeAbortController = null;
        }
        activeRequestId++;
        clearModalState();
        if (modalBody) modalBody.setAttribute('aria-busy', 'false');
        if (lastTriggerEl && document.body.contains(lastTriggerEl)) {
            lastTriggerEl.focus();
        }
        lastTriggerEl = null;
    });
})();
</script>
@endpush
