@extends('layouts.app')

@section('content')
@php
    $features = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class);
    $schema = app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class);
    $isSchemaReady = (bool) ($schemaReady ?? $schema->isOperationalReady());
    $isReselectRequired = (bool) ($reselectRequired ?? false);
    $unitId = $activeUnit?->id;
    $batchReady = $activeUnit && $features->isBatchUnitEnabled($unitId) && $schema->isBatchReady();
    $dossierReady = $activeUnit && $features->isDossierUnitEnabled($unitId) && $schema->isDossierReady();
    $inventoryReady = $activeUnit && $features->isInventoryUnitEnabled($unitId) && $schema->isInventoryReady();
    $reportsReady = $activeUnit && $features->isReportsUnitEnabled($unitId) && $schema->isOperationalReady();
    $showSwitcherInHeader = $isSchemaReady && $activeUnit && ($accessibleUnits->count() > 1 || $isReselectRequired);

    $readNullableInt = static function (array $source, string $key): ?int {
        if (! array_key_exists($key, $source) || $source[$key] === null) {
            return null;
        }

        return (int) $source[$key];
    };

    $overdueCount = $readNullableInt($summary, 'overdue_loans_count');
    $pendingPhysicalCount = $readNullableInt($summary, 'pending_physical_loans_count');
    $pendingScanCount = $readNullableInt($summary, 'pending_scan_requests_count');
    $openInventoriesCount = $inventoryReady ? $readNullableInt($summary, 'open_inventories_count') : null;

    $queueTasks = [
        [
            'key' => 'overdue',
            'label' => 'Pinjaman Terlambat (WITA)',
            'short_label' => 'Terlambat',
            'desc' => 'Pinjaman fisik aktif melewati jatuh tempo hari ini',
            'count' => $overdueCount,
            'url' => route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => 1]),
            'accent' => 'text-danger',
        ],
        [
            'key' => 'pending_physical',
            'label' => 'Pengajuan Pinjam Menunggu',
            'short_label' => 'Pinjam menunggu',
            'desc' => 'Permohonan pinjam fisik menunggu persetujuan',
            'count' => $pendingPhysicalCount,
            'url' => route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']),
            'accent' => 'text-primary',
        ],
        [
            'key' => 'pending_scan',
            'label' => 'Permintaan Scan Menunggu',
            'short_label' => 'Scan menunggu',
            'desc' => 'Permohonan salinan digital menunggu persetujuan',
            'count' => $pendingScanCount,
            'url' => route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital', 'status' => 'pending']),
            'accent' => 'text-primary',
        ],
    ];

    if ($inventoryReady) {
        $queueTasks[] = [
            'key' => 'open_inventories',
            'label' => 'Cek Fisik Berjalan',
            'short_label' => 'Cek Fisik Berjalan',
            'desc' => 'Sesi pemeriksaan fisik arsip yang masih terbuka',
            'count' => $openInventoriesCount,
            'url' => route('elabel.dynamic.inventories.index', ['state' => 'open']),
            'accent' => 'text-primary',
        ];
    }

    $positiveTasks = array_values(array_filter($queueTasks, static fn (array $t): bool => $t['count'] !== null && $t['count'] > 0));
    $zeroTasks = array_values(array_filter($queueTasks, static fn (array $t): bool => $t['count'] === 0));
    $unavailableTasks = array_values(array_filter($queueTasks, static fn (array $t): bool => $t['count'] === null));

    $allQueueSourcesLoaded = (bool) ($summary['has_unit'] ?? false) && empty($unavailableTasks);
    $isQueueEmpty = $allQueueSourcesLoaded && empty($positiveTasks);
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    {{-- 1. Kepala Beranda: Identitas Unit & Ganti Unit (ringkas untuk ponsel) --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2 mb-md-3">
        <div class="min-w-0">
            <h4 class="fw-bold text-navy mb-1 fs-5 fs-md-4">
                <i class="bi bi-archive-fill me-2 text-primary" aria-hidden="true"></i>Beranda Arsip Bidang
            </h4>
            @if($isSchemaReady && $activeUnit)
                <div class="d-flex flex-wrap align-items-center gap-2 small">
                    <span class="badge bg-primary">{{ $activeUnit->kode }}</span>
                    <strong class="text-navy">{{ $activeUnit->nama }}</strong>
                    @if($activeUnit->opd)
                        <span class="text-secondary d-none d-sm-inline">({{ $activeUnit->opd->nama }})</span>
                    @endif
                </div>
            @else
                <p class="text-secondary small mb-0">
                    Kelola pencarian, pencatatan, dan layanan arsip berdasarkan unit kerja Anda.
                </p>
            @endif
        </div>

        @if($showSwitcherInHeader)
            <form method="POST" action="{{ route('elabel.dynamic.active-unit') }}" class="d-flex flex-wrap align-items-center gap-2 w-100" style="max-width: 440px;">
                @csrf
                <label for="activeUnitSelect" class="small fw-semibold text-secondary mb-0 text-nowrap">Ganti Unit:</label>
                <select id="activeUnitSelect" name="unit_id" class="form-select form-select-sm flex-grow-1" style="min-width: 160px;">
                    @foreach($accessibleUnits as $unit)
                        <option value="{{ $unit->id }}" @selected($activeUnit && $activeUnit->id === $unit->id)>
                            {{ $unit->kode }} — {{ $unit->nama }}
                        </option>
                    @endforeach
                </select>
                <button type="submit" class="btn btn-sm btn-outline-primary text-nowrap flex-shrink-0">
                    <i class="bi bi-arrow-repeat me-1" aria-hidden="true"></i>Ganti
                </button>
            </form>
        @endif
    </div>

    @if(! $isSchemaReady)
        {{-- Kondisi 1: Sistem / Skema Belum Siap --}}
        <div class="card border-0 shadow-sm rounded-4" data-home-state="schema-not-ready">
            <div class="card-body p-4 p-md-5 text-center">
                <i class="bi bi-tools text-warning display-5 d-block mb-3" aria-hidden="true"></i>
                <h5 class="fw-bold text-navy mb-2">Layanan Arsip Belum Siap</h5>
                <p class="text-secondary mb-0">
                    Layanan arsip belum siap. Hubungi pengelola aplikasi untuk menyelesaikan kesiapan sistem sebelum memulai pekerjaan.
                </p>
            </div>
        </div>
    @elseif($accessibleUnits->isEmpty())
        {{-- Kondisi 2: Tidak Ada Unit Operasional yang Dapat Diakses --}}
        <div class="card border-0 shadow-sm rounded-4" data-home-state="no-unit">
            <div class="card-body p-4 p-md-5 text-center">
                <i class="bi bi-shield-lock text-secondary display-5 d-block mb-3" aria-hidden="true"></i>
                <h5 class="fw-bold text-navy mb-2">Belum Ada Unit yang Dapat Digunakan</h5>
                <p class="text-secondary mb-0">
                    Belum ada unit yang dapat Anda gunakan. Minta <strong>Superadmin</strong> memeriksa penugasan dan aktivasi unit pengelola arsip Anda.
                </p>
            </div>
        </div>
    @elseif(! $activeUnit)
        {{-- Kondisi 3: Harus Memilih Unit (Multi-Unit atau Pilih Ulang) --}}
        <div class="card border-0 shadow-sm rounded-4" data-home-state="select-unit">
            <div class="card-body p-4 p-md-5 text-center">
                <i class="bi bi-diagram-3 text-primary display-5 d-block mb-3" aria-hidden="true"></i>
                <h5 class="fw-bold text-navy mb-2">Pilih Unit Pengelola Arsip</h5>
                <p class="text-secondary mb-3">
                    @if($isReselectRequired)
                        Unit aktif Anda sebelumnya berubah atau dicabut. Pilih kembali salah satu unit berikut untuk melanjutkan pekerjaan.
                    @else
                        Anda memiliki akses ke {{ $accessibleUnits->count() }} unit pengelola arsip. Pilih satu unit sebelum mencari atau mencatat dokumen.
                    @endif
                </p>
                <form method="POST" action="{{ route('elabel.dynamic.active-unit') }}" class="d-flex flex-wrap justify-content-center align-items-center gap-2 mx-auto" style="max-width: 480px;">
                    @csrf
                    <label for="activeUnitSelect" class="visually-hidden">Pilih Unit Pengelola Arsip</label>
                    <select id="activeUnitSelect" name="unit_id" class="form-select flex-grow-1" style="min-width: 220px;" required>
                        <option value="">-- Pilih Unit Pengelola Arsip --</option>
                        @foreach($accessibleUnits as $unit)
                            <option value="{{ $unit->id }}">{{ $unit->kode }} — {{ $unit->nama }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="btn btn-primary text-nowrap">
                        <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Mulai Bekerja
                    </button>
                </form>
            </div>
        </div>
    @else
        {{-- Kondisi 4: Unit Aktif --}}
        {{-- 2. Pencarian Utama & Tombol Pekerjaan Inti (ringkas agar tugas pertama terlihat di atas bilah bawah 360x800) --}}
        <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body" data-home-state="active-unit">
            <div class="card-body p-3">
                <form method="GET" action="{{ route('elabel.dynamic.catalog.index') }}" class="mb-2">
                    <label for="dashboardCatalogSearch" class="form-label small fw-semibold text-secondary mb-1">
                        Cari Dokumen Arsip
                    </label>
                    <div class="d-flex gap-2">
                        <input id="dashboardCatalogSearch"
                               type="search"
                               name="q"
                               class="form-control"
                               placeholder="Nomor atau perihal">
                        <button type="submit" class="btn btn-primary text-nowrap arsip-touch-btn px-3">
                            <i class="bi bi-search me-1" aria-hidden="true"></i>Cari
                        </button>
                    </div>
                </form>

                <div class="d-flex flex-wrap gap-2">
                    <a href="{{ route('elabel.dynamic.register.create') }}" class="btn btn-primary btn-sm arsip-touch-btn">
                        <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Arsip
                    </a>
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik']) }}" class="btn btn-outline-secondary btn-sm arsip-touch-btn">
                        <i class="bi bi-box-arrow-right me-1" aria-hidden="true"></i>Peminjaman
                    </a>
                    <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-outline-secondary btn-sm arsip-touch-btn">
                        <i class="bi bi-box-arrow-in-left me-1" aria-hidden="true"></i>Catat Pengembalian
                    </a>
                </div>
            </div>
        </div>

        {{-- 3. Perlu Ditindaklanjuti (Tugas bernilai positif didahulukan dalam DOM; antrean kosong ringkas) --}}
        <section aria-labelledby="homeQueueHeading" class="mb-3 mb-md-4" data-home-queue-section="1">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <h6 id="homeQueueHeading" class="fw-bold text-navy mb-0">Perlu Ditindaklanjuti</h6>
                <a href="{{ route('elabel.dynamic.services.index') }}" class="small text-decoration-none fw-semibold">
                    Semua layanan <i class="bi bi-arrow-right" aria-hidden="true"></i>
                </a>
            </div>

            @if(! $allQueueSourcesLoaded)
                <div class="card border-0 shadow-sm rounded-4 mb-2 bg-warning-subtle" data-home-queue-incomplete="1">
                    <div class="card-body py-2 px-3 d-flex align-items-center gap-2 text-warning-emphasis small fw-semibold">
                        <i class="bi bi-exclamation-circle-fill" aria-hidden="true"></i>
                        <span>Sebagian informasi antrean tidak tersedia saat ini. Periksa daftar layanan secara langsung.</span>
                    </div>
                </div>
            @endif

            @if($isQueueEmpty)
                <div class="card border-0 shadow-sm rounded-4 mb-2 bg-success-subtle" data-home-queue-empty="1">
                    <div class="card-body py-2 px-3 d-flex align-items-center gap-2 text-success-emphasis small fw-semibold">
                        <i class="bi bi-check-circle-fill fs-6" aria-hidden="true"></i>
                        <span>Tidak ada tugas tertunda yang terlihat untuk Anda.</span>
                    </div>
                </div>
            @endif

            @if(! empty($positiveTasks))
                <div class="row g-2 g-md-3 mb-2" data-home-positive-tasks="1">
                    @foreach($positiveTasks as $task)
                        <div class="col-12 col-sm-6 col-xl-3">
                            <a href="{{ $task['url'] }}"
                               data-queue-task="{{ $task['key'] }}"
                               data-queue-positive="1"
                               class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                                <div class="card-body p-3">
                                    <div class="d-flex justify-content-between align-items-center mb-1">
                                        <span class="text-secondary small fw-semibold">{{ $task['label'] }}</span>
                                        <i class="bi bi-arrow-right {{ $task['accent'] }}" aria-hidden="true"></i>
                                    </div>
                                    <div class="fs-3 fw-bold {{ $task['accent'] }}">{{ number_format($task['count']) }}</div>
                                    <small class="text-muted">{{ $task['desc'] }}</small>
                                </div>
                            </a>
                        </div>
                    @endforeach
                </div>
            @endif

            @if(! empty($zeroTasks) || ! empty($unavailableTasks))
                <div class="d-flex flex-wrap gap-2" data-home-secondary-queue-links="1">
                    @foreach($zeroTasks as $task)
                        <a href="{{ $task['url'] }}"
                           data-queue-task="{{ $task['key'] }}"
                           data-queue-positive="0"
                           class="btn btn-sm btn-outline-secondary">
                            {{ $task['label'] }} <span class="badge text-bg-light border ms-1">0</span>
                        </a>
                    @endforeach
                    @foreach($unavailableTasks as $task)
                        <a href="{{ $task['url'] }}"
                           data-queue-task="{{ $task['key'] }}"
                           data-queue-unavailable="1"
                           class="btn btn-sm btn-outline-secondary">
                            {{ $task['label'] }} <span class="badge text-bg-warning ms-1">—</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>

        {{-- 4. Ringkasan Unit (Setiap angka utama selaras 100% dengan daftar tujuan klik) --}}
        <section aria-labelledby="homeSummaryHeading" class="mb-3 mb-md-4">
            <h6 id="homeSummaryHeading" class="fw-bold text-navy mb-2">Ringkasan Unit</h6>
            <div class="row g-2 g-md-3">
                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="{{ route('elabel.dynamic.catalog.index') }}"
                       data-summary-card="documents"
                       class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Seluruh Dokumen</span>
                                <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-4 fw-bold text-navy">{{ number_format($summary['documents_count']) }}</div>
                            <small class="text-muted d-block">
                                Arsip dalam izin Anda · Sudah punya file: {{ number_format($summary['digital_complete_count']) }}
                            </small>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']) }}"
                       data-summary-card="active_loans"
                       class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Pinjaman Fisik Aktif</span>
                                <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-4 fw-bold text-navy">{{ number_format($summary['active_physical_loans_count'] ?? $summary['active_loans_count']) }}</div>
                            <small class="text-muted">Sedang dipinjam dan belum dikembalikan</small>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-sm-6 col-xl-4">
                    <a href="{{ route('elabel.dynamic.catalog.index', ['digital' => 'missing']) }}"
                       data-summary-card="digital_missing"
                       class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Belum Digitalisasi</span>
                                <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-4 fw-bold text-navy">{{ number_format($summary['digital_missing_count']) }}</div>
                            <small class="text-muted d-block">
                                Untuk arsip fisik, unggah file bersifat opsional saat registrasi.
                            </small>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-sm-6 col-xl-6">
                    <a href="{{ route('elabel.dynamic.unit-boxes.index') }}"
                       data-summary-card="boxes"
                       class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Lokasi &amp; Box</span>
                                <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-4 fw-bold text-navy">{{ number_format($summary['box_count']) }} <span class="fs-6 fw-normal text-secondary">box</span></div>
                            <small class="text-muted">Kapasitas total penyimpanan: {{ number_format($summary['box_capacity_total']) }}</small>
                        </div>
                    </a>
                </div>

                <div class="col-12 col-sm-6 col-xl-6">
                    <a href="{{ route('elabel.dynamic.exits.index', ['state' => 'open']) }}"
                       data-summary-card="exits"
                       class="card border-0 shadow-sm rounded-4 hover-elevate h-100 text-decoration-none text-reset">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary small fw-semibold">Arsip Keluar</span>
                                <i class="bi bi-arrow-right text-secondary" aria-hidden="true"></i>
                            </div>
                            <div class="fs-4 fw-bold text-navy">{{ number_format($summary['exited_documents_count'] ?? 0) }}</div>
                            <small class="text-muted">Arsip yang masih keluar dari penyimpanan</small>
                        </div>
                    </a>
                </div>
            </div>
        </section>

        {{-- 5. Alat & Akses Lainnya (sesuai fitur & izin unit) --}}
        <section aria-labelledby="homeToolsHeading">
            <h6 id="homeToolsHeading" class="fw-bold text-navy mb-2">Alat &amp; Akses Lainnya</h6>
            <div class="d-flex flex-wrap gap-2">
                @if($dossierReady)
                    <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-folder2-open me-1" aria-hidden="true"></i>Berkas Kegiatan
                    </a>
                @endif
                @if($batchReady)
                    <a href="{{ route('elabel.dynamic.imports.index') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-file-earmark-arrow-up me-1" aria-hidden="true"></i>Impor Data
                    </a>
                    <a href="{{ route('elabel.dynamic.uploads.index') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-cloud-arrow-up me-1" aria-hidden="true"></i>Unggah Massal
                    </a>
                @endif
                @if($inventoryReady)
                    <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-sm btn-outline-secondary">
                        <i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>Cek Fisik Arsip
                    </a>
                @endif
                @if($reportsReady)
                    <a href="{{ route('elabel.dynamic.reports.items') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-file-earmark-bar-graph me-1" aria-hidden="true"></i>Rekapitulasi Arsip
                    </a>
                    <a href="{{ route('elabel.dynamic.reports.storage') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-boxes me-1" aria-hidden="true"></i>Laporan Penyimpanan
                    </a>
                    <a href="{{ route('elabel.dynamic.reports.loans') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-journal-check me-1" aria-hidden="true"></i>Laporan Peminjaman
                    </a>
                @endif
                <a href="{{ route('elabel.dynamic.reports.activity') }}" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-activity me-1" aria-hidden="true"></i>Riwayat Aktivitas
                </a>
            </div>
        </section>

        <details class="card border-0 shadow-sm rounded-4 p-3 mt-3 arsip-help-details">
            <summary class="small fw-semibold text-secondary">
                <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Panduan singkat alur kerja &amp; hak akses unit</span>
            </summary>
            <ul class="small text-secondary mb-0 ps-3 mt-2">
                <li><strong>Alur harian:</strong> gunakan <em>Cari Arsip</em> untuk menemukan lokasi box/berkas, <em>Tambah Arsip</em> untuk registrasi baru, dan <em>Permintaan Dokumen</em> untuk memproses pinjaman fisik, scan digital, serta <em>Pengembalian</em>.</li>
                @if($inventoryReady)
                    <li><strong>Cek Fisik Arsip:</strong> bandingkan isi fisik box dengan catatan sistem melalui sesi pemeriksaan berkala tanpa mengubah data dokumen asli.</li>
                @endif
                <li><strong>Batas izin:</strong> angka ringkasan dan daftar hanya menghitung dokumen pada unit aktif yang berada dalam hak akses Anda.</li>
            </ul>
        </details>
    @endif
</div>
@endsection
