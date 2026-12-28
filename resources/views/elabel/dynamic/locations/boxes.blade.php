@extends('layouts.app')

@section('content')
@php
    $preservedBox = session('location_modal_preserve', []);
    $isBoxReopen = session('location_modal_reopen') === 'boxes';
    $defaultErrors = $errors->getBag('default');
    $locationErrors = $errors->getBag('boxLocation');
    $shouldAutoOpenBoxModal = $defaultErrors->any() || $isBoxReopen;
    $reopenLocationBoxId = (int) session('location_edit_box_id', 0);
    $shouldAutoOpenLocationModal = $locationErrors->any() && $reopenLocationBoxId > 0;

    // F03 & F03-R1: Pulihkan old() pada formulir Tambah Box HANYA bila validasi Tambah Box (default bag) gagal.
    // Tingkat awal box baru selalu kosong (tidak otomatis T1), kecuali dipulihkan dari Simpan & Tambah Lagi yang sah.
    $useCreateOld = $defaultErrors->any();
    $selectedTypeId = (string) ($useCreateOld ? old('archive_type_id', '') : ($isBoxReopen ? ($preservedBox['archive_type_id'] ?? '') : ''));
    $selectedRackId = (string) ($useCreateOld ? old('rack_id', '') : ($isBoxReopen ? ($preservedBox['rack_id'] ?? '') : ''));
    $selectedShelfNo = $useCreateOld
        ? old('shelf_no', '')
        : ($isBoxReopen && $selectedRackId !== '' ? ($preservedBox['shelf_no'] ?? '') : '');
    $selectedCapacity = $useCreateOld ? old('kapasitas_maksimal', $setting->capacity_default) : ($isBoxReopen ? ($preservedBox['kapasitas_maksimal'] ?? $setting->capacity_default) : $setting->capacity_default);
    $selectedTahun = $useCreateOld ? old('tahun', date('Y')) : ($isBoxReopen ? ($preservedBox['tahun'] ?? date('Y')) : date('Y'));
    $createNomorBox = $useCreateOld ? old('nomor_box', '') : '';

    $roomsPayload = $rooms->map(static function ($room): array {
        return [
            'id' => (int) $room->id,
            'kode' => (string) $room->kode,
            'nama' => (string) $room->nama,
            'racks' => $room->racks->map(static function ($rack): array {
                return [
                    'id' => (int) $rack->id,
                    'room_id' => (int) $rack->room_id,
                    'kode' => (string) $rack->kode,
                    'levels' => (int) $rack->levels,
                ];
            })->values()->all(),
        ];
    })->values()->all();

    $boxesLocationPayload = $boxes->mapWithKeys(static function ($box) use ($openInventoryBoxIds): array {
        $loc = $box->verified_location ?? [
            'status' => 'unplaced',
            'has_verified_rack' => false,
            'room_id' => null,
            'rack_id' => null,
            'shelf_no' => null,
            'previous_label' => 'Belum ditempatkan',
        ];
        $hasVerifiedRack = (bool) ($loc['has_verified_rack'] ?? false);

        $verifiedType = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'];

        return [
            (int) $box->id => [
                'id' => (int) $box->id,
                'action' => route('elabel.dynamic.unit-boxes.location', $box->id),
                'nomor_box' => (string) $box->nomor_box,
                'archive_type' => (string) ($verifiedType['nama'] ?? 'Jenis arsip perlu ditinjau'),
                'active' => (bool) $box->active,
                'has_label' => (bool) ($box->qr_printable ?? false) || trim((string) ($box->barcode_code ?? '')) !== '',
                'has_open_inventory' => isset($openInventoryBoxIds[(int) $box->id]),
                'room_id' => $hasVerifiedRack ? $loc['room_id'] : null,
                'rack_id' => $hasVerifiedRack ? $loc['rack_id'] : null,
                'shelf_no' => $hasVerifiedRack ? $loc['shelf_no'] : null,
                'location_token' => (string) ($box->location_snapshot_token ?? ''),
                'previous_label' => (string) ($loc['previous_label'] ?? 'Belum ditempatkan'),
            ],
        ];
    })->all();

    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
    $inventoryReady = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isInventoryUnitEnabled($unit->id)
        && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isInventoryReady();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h4 class="fw-bold mb-0 fs-5 fs-md-4"><i class="bi bi-box-seam-fill me-2 text-primary" aria-hidden="true"></i>Box Arsip Unit &amp; Rak</h4>
            @unless($unitHeaderShown)
                <p class="text-body-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($inventoryReady)
                <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>Cek Fisik Arsip
                </a>
            @endif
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
                <input type="text" name="nomor_box" value="{{ $createNomorBox }}" class="form-control form-control-sm font-monospace" placeholder="BOX-ASET-001" required maxlength="100">
            </div>
            <div class="col-4 col-md-3">
                <label class="form-label small fw-semibold">Tingkat Rak (wajib jika memilih rak)</label>
                <input type="number" name="shelf_no" value="{{ $selectedShelfNo }}" class="form-control form-control-sm" min="1" max="20" placeholder="Pilih tingkat">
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

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 arsip-help-details">
        <summary class="small fw-semibold text-secondary">
            <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Prasyarat &amp; langkah setelah simpan box</span>
        </summary>
        <ul class="small text-secondary mb-0 ps-3 mt-2">
            <li><strong>Prasyarat:</strong> siapkan <em>Jenis Arsip</em> terlebih dahulu; bila box akan ditempatkan di rak, pastikan <em>Ruangan</em> dan <em>Rak</em> sudah aktif dan isi tingkat rak (contoh: Box <code>BOX-ASET-001</code> pada Tingkat <code>1</code>).</li>
            <li><strong>Setelah disimpan:</strong> box langsung tersedia pada formulir Tambah Arsip dan Pemindahan. Gunakan tombol <em>Atur Lokasi</em> untuk memindahkan posisi rak box atau <em>Label</em> untuk mencetak QR.</li>
        </ul>
    </details>

    @if($boxes->isNotEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-3 mb-3 bg-body" data-box-quick-filter="1">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="boxListSearchInput" class="form-label small fw-semibold mb-1">Cari Cepat Box di Daftar Ini</label>
                    <input id="boxListSearchInput" type="search" class="form-control form-control-sm" placeholder="Ketik nomor box, jenis arsip, atau kode rak...">
                </div>
                <div class="col-8 col-md-4">
                    <label for="boxListLocationFilter" class="form-label small fw-semibold mb-1">Status Penempatan</label>
                    <select id="boxListLocationFilter" class="form-select form-select-sm">
                        <option value="">Semua Penempatan</option>
                        <option value="verified">Terpasang di Rak</option>
                        <option value="unplaced">Belum Ditempatkan</option>
                        <option value="inconsistent">Perlu Diatur Ulang</option>
                    </select>
                </div>
                <div class="col-4 col-md-2 d-flex align-items-center justify-content-end gap-2">
                    <span id="boxListFilterCount" class="small text-secondary text-nowrap">{{ $boxes->count() }} box</span>
                    <button type="button" id="boxListFilterReset" class="btn btn-outline-secondary btn-sm d-none">Reset</button>
                </div>
            </div>
        </div>
    @endif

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
                            <th scope="col" class="ps-3">Nomor Box</th>
                            <th scope="col">Jenis Arsip</th>
                            <th scope="col">Lokasi Rak</th>
                            <th scope="col">Dokumen dalam Izin Anda</th>
                            <th scope="col" class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($boxes as $box)
                            @php($printable = (bool) ($box->qr_printable ?? true))
                            @php($qrIssue = $box->qr_issue ?? null)
                            @php($hasOpenInventory = isset($openInventoryBoxIds[(int) $box->id]))
                            @php($loc = $box->verified_location ?? ['status' => 'unplaced', 'summary' => 'Belum ditempatkan'])
                            @php($boxTypeMeta = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                            <tr data-box-filter-item="1"
                                data-box-search="{{ strtolower(trim($box->nomor_box.' '.($boxTypeMeta['nama'] ?? '').' '.($loc['summary'] ?? ''))) }}"
                                data-box-loc-status="{{ $loc['status'] ?? 'unplaced' }}">
                                <td class="ps-3 font-monospace fw-semibold text-break">
                                    {{ $box->nomor_box }}
                                    @if(! $box->active)
                                        <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1 font-sans">Nonaktif</span>
                                    @endif
                                    @if($hasOpenInventory)
                                        <div class="small fw-normal font-sans text-warning-emphasis mt-1">
                                            <i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>Sedang dalam sesi Stock Opname terbuka
                                        </div>
                                    @endif
                                    @if(! $printable && $qrIssue)
                                        <div class="small fw-normal font-sans text-warning-emphasis mt-1">
                                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $qrIssue }}
                                        </div>
                                    @endif
                                </td>
                                <td class="small">
                                    @php($boxTypeMeta = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                                    @if(! empty($boxTypeMeta['valid']))
                                        {{ $boxTypeMeta['nama'] }}
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">{{ $boxTypeMeta['nama'] }}</span>
                                    @endif
                                </td>
                                <td class="small font-monospace">
                                    @if(($loc['status'] ?? '') === 'verified')
                                        {{ $loc['summary'] }}
                                    @elseif(($loc['status'] ?? '') === 'inconsistent')
                                        <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle font-sans">
                                            <i class="bi bi-exclamation-circle me-1" aria-hidden="true"></i>Lokasi perlu diatur ulang
                                        </span>
                                    @elseif(($loc['status'] ?? '') === 'legacy')
                                        <span>{{ $loc['summary'] }}</span>
                                        <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle ms-1 font-sans">Belum di rak</span>
                                    @else
                                        <span class="text-body-secondary font-sans">Belum ditempatkan</span>
                                    @endif
                                </td>
                                <td class="small">{{ (int) ($box->visible_items_count ?? 0) }} dokumen</td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                        @if($box->active && ! $hasOpenInventory)
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary js-open-box-location-modal"
                                                    data-box-id="{{ $box->id }}"
                                                    aria-label="Atur lokasi box {{ $box->nomor_box }}">
                                                <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Atur Lokasi
                                            </button>
                                        @else
                                            <button type="button"
                                                    class="btn btn-sm btn-outline-secondary"
                                                    disabled
                                                    title="{{ ! $box->active ? 'Box nonaktif tidak dapat diatur lokasinya.' : 'Lokasi box ditunda selama sesi Stock Opname terbuka.' }}"
                                                    aria-label="Atur lokasi box {{ $box->nomor_box }} tidak tersedia">
                                                <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Atur Lokasi
                                            </button>
                                        @endif

                                        @if($printable)
                                            <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary" aria-label="Cetak label box {{ $box->nomor_box }}">
                                                <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Label
                                            </a>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                                <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>Label
                                            </button>
                                        @endif
                                    </div>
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
                    @php($hasOpenInventory = isset($openInventoryBoxIds[(int) $box->id]))
                    @php($loc = $box->verified_location ?? ['status' => 'unplaced', 'summary' => 'Belum ditempatkan'])
                    @php($boxTypeMetaMobile = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                    <div class="border rounded-3 p-3 bg-body-tertiary"
                         data-box-filter-item="1"
                         data-box-search="{{ strtolower(trim($box->nomor_box.' '.($boxTypeMetaMobile['nama'] ?? '').' '.($loc['summary'] ?? ''))) }}"
                         data-box-loc-status="{{ $loc['status'] ?? 'unplaced' }}">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <span class="font-monospace fw-bold text-break">{{ $box->nomor_box }}</span>
                                @if(! $box->active)
                                    <span class="badge bg-secondary-subtle text-secondary-emphasis ms-1">Nonaktif</span>
                                @endif
                            </div>
                            <div class="d-flex flex-wrap justify-content-end gap-1 flex-shrink-0">
                                @if($box->active && ! $hasOpenInventory)
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary js-open-box-location-modal"
                                            data-box-id="{{ $box->id }}"
                                            aria-label="Atur lokasi box {{ $box->nomor_box }}">
                                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Atur Lokasi
                                    </button>
                                @else
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary"
                                            disabled
                                            title="{{ ! $box->active ? 'Box nonaktif tidak dapat diatur lokasinya.' : 'Lokasi box ditunda selama sesi Stock Opname terbuka.' }}">
                                        <i class="bi bi-geo-alt me-1" aria-hidden="true"></i>Atur Lokasi
                                    </button>
                                @endif

                                @if($printable)
                                    <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Label
                                    </a>
                                @else
                                    <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                        <i class="bi bi-slash-circle me-1" aria-hidden="true"></i>Label
                                    </button>
                                @endif
                            </div>
                        </div>
                        @if($hasOpenInventory)
                            <div class="small text-warning-emphasis mb-1">
                                <i class="bi bi-clipboard2-check me-1" aria-hidden="true"></i>Sedang dalam sesi Stock Opname terbuka
                            </div>
                        @endif
                        @if(! $printable && $qrIssue)
                            <div class="small text-warning-emphasis mb-1">
                                <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>{{ $qrIssue }}
                            </div>
                        @endif
                        @php($boxTypeMeta = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                        <div class="small text-body-secondary">{{ $boxTypeMeta['nama'] }}</div>
                        <div class="small text-body-secondary">
                            @if(($loc['status'] ?? '') === 'verified')
                                {{ $loc['summary'] }}
                            @elseif(($loc['status'] ?? '') === 'inconsistent')
                                <span class="text-danger-emphasis fw-semibold">Lokasi perlu diatur ulang</span>
                            @elseif(($loc['status'] ?? '') === 'legacy')
                                {{ $loc['summary'] }} (belum di rak)
                            @else
                                Belum ditempatkan
                            @endif
                            · {{ (int) ($box->visible_items_count ?? 0) }} dokumen dalam izin Anda
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Jalur cadangan HTML tanpa JavaScript untuk Atur Lokasi Box --}}
    @if($boxes->isNotEmpty())
        <details class="card border-0 shadow-sm rounded-4 p-3 mt-3 js-location-fallback-container" @if($shouldAutoOpenLocationModal) open @endif>
            <summary class="fw-semibold small text-navy">Atur Lokasi Box (tanpa skrip modal)</summary>
            @if($locationErrors->any())
                <div class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis small py-2 mt-2 mb-2" role="alert">
                    <ul class="mb-0 ps-3">
                        @foreach($locationErrors->all() as $err)
                            <li>{{ $err }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif
            <div class="d-flex flex-column gap-3 mt-2">
                @foreach($boxes as $box)
                    @if($box->active && ! isset($openInventoryBoxIds[(int) $box->id]))
                        @php($isTargetFallback = $reopenLocationBoxId === (int) $box->id)
                        @php($fbLoc = $box->verified_location ?? ['status' => 'unplaced', 'has_verified_rack' => false, 'rack_id' => null, 'shelf_no' => null, 'previous_label' => 'Belum ditempatkan'])
                        @php($fbRackVal = $isTargetFallback ? old('rack_id', $fbLoc['rack_id']) : $fbLoc['rack_id'])
                        @php($fbShelfVal = $isTargetFallback ? old('shelf_no', $fbLoc['shelf_no']) : $fbLoc['shelf_no'])
                        <form method="POST" action="{{ route('elabel.dynamic.unit-boxes.location', $box->id) }}" class="border rounded-3 p-3 bg-body-tertiary">
                            @csrf
                            @method('PATCH')
                            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                            <input type="hidden" name="expected_location_token" value="{{ $box->location_snapshot_token ?? '' }}">
                            @php($fbTypeMeta = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                            <div class="small fw-semibold mb-2">
                                <span class="font-monospace">{{ $box->nomor_box }}</span> · {{ $fbTypeMeta['nama'] }}
                                <span class="text-body-secondary fw-normal">
                                    (Sebelumnya: {{ $fbLoc['previous_label'] ?? 'Belum ditempatkan' }})
                                </span>
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-md-3">
                                    <label for="fbMode-{{ $box->id }}" class="form-label small fw-semibold">Tindakan</label>
                                    <select id="fbMode-{{ $box->id }}" name="placement_mode" class="form-select form-select-sm">
                                        <option value="rack" @selected(($isTargetFallback ? old('placement_mode', 'rack') : 'rack') === 'rack')>Tempatkan di Rak / Loker</option>
                                        <option value="detach" @selected(($isTargetFallback ? old('placement_mode') : '') === 'detach')>Tanpa rak (lepas penempatan)</option>
                                    </select>
                                </div>
                                <div class="col-12 col-md-4">
                                    <label for="fbRack-{{ $box->id }}" class="form-label small fw-semibold">Rak / Loker</label>
                                    <select id="fbRack-{{ $box->id }}" name="rack_id" class="form-select form-select-sm">
                                        <option value="">-- Pilih Rak / Loker --</option>
                                        @foreach($racks as $rack)
                                            <option value="{{ $rack->id }}" @selected((string) $fbRackVal === (string) $rack->id)>
                                                {{ $rack->room?->kode }} / {{ $rack->kode }} (1–{{ $rack->levels }} tingkat)
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="col-6 col-md-2">
                                    <label for="fbShelf-{{ $box->id }}" class="form-label small fw-semibold">Tingkat</label>
                                    <input id="fbShelf-{{ $box->id }}" type="number" name="shelf_no" value="{{ $fbShelfVal }}" class="form-control form-control-sm" min="1" max="20" placeholder="1–20">
                                </div>
                                <div class="col-6 col-md-3">
                                    <div class="form-check small mb-1">
                                        <input id="fbDetach-{{ $box->id }}" type="checkbox" name="confirm_detach" value="1" class="form-check-input" @checked($isTargetFallback && old('confirm_detach'))>
                                        <label for="fbDetach-{{ $box->id }}" class="form-check-label">Konfirmasi lepas rak</label>
                                    </div>
                                    <button type="submit" class="btn btn-primary btn-sm w-100">Simpan Lokasi</button>
                                </div>
                            </div>
                        </form>
                    @endif
                @endforeach
            </div>
        </details>
    @endif
</div>

{{-- Modal Tambah Box Baru --}}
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
                                    <option value="{{ $rack->id }}" data-levels="{{ (int) $rack->levels }}" @selected($selectedRackId === (string) $rack->id)>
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
                                   value="{{ $createNomorBox }}"
                                   placeholder="BOX-ASET-001"
                                   required
                                   maxlength="100">
                            @error('nomor_box')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div class="form-text small">Digunakan juga sebagai kode identifikasi QR box (maks. 100 karakter / 128 byte UTF-8, tanpa karakter kontrol).</div>
                        </div>
                        <div class="col-4 col-md-2">
                            <label for="boxShelfNoInput" class="form-label small fw-semibold">
                                Tingkat Rak <span id="createBoxShelfReqMark" class="text-danger {{ $selectedRackId !== '' ? '' : 'd-none' }}">*</span>
                            </label>
                            <input id="boxShelfNoInput"
                                   type="number"
                                   name="shelf_no"
                                   class="form-control form-control-sm @error('shelf_no') is-invalid @enderror"
                                   value="{{ $selectedShelfNo }}"
                                   min="1"
                                   max="20"
                                   placeholder="Pilih tingkat"
                                   @required($selectedRackId !== '')>
                            @error('shelf_no')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                            <div id="createBoxShelfHint" class="form-text small">Wajib jika memilih rak.</div>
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

{{-- Modal Atur Lokasi Box (P1) --}}
<div class="modal fade" id="modalBoxLocation" tabindex="-1" aria-labelledby="modalBoxLocationTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom flex-shrink-0">
                <h5 class="modal-title fw-bold text-navy fs-6" id="modalBoxLocationTitle">
                    <i class="bi bi-geo-alt-fill me-1 text-primary" aria-hidden="true"></i>Atur Lokasi Box
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <form id="boxLocationForm"
                  method="POST"
                  action=""
                  class="d-flex flex-column flex-grow-1 overflow-hidden"
                  style="min-height: 0;">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" id="locExpectedToken" name="expected_location_token" value="">

                <div class="modal-body overflow-y-auto flex-grow-1">
                    @if($locationErrors->any())
                        <div id="locErrorSummary" class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis small py-2 mb-3" role="alert">
                            <ul class="mb-0 ps-3">
                                @foreach($locationErrors->all() as $err)
                                    <li>{{ $err }}</li>
                                @endforeach
                            </ul>
                        </div>
                    @endif

                    {{-- Identitas box terkunci (tidak dapat diubah dari dialog ini) --}}
                    <div class="border rounded-3 p-3 bg-body-tertiary mb-3">
                        <div class="row g-2 small">
                            <div class="col-12 col-md-4">
                                <div class="text-body-secondary">Nomor Box (terkunci)</div>
                                <div id="locBoxNumber" class="font-monospace fw-bold text-break">-</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="text-body-secondary">Jenis Arsip (terkunci)</div>
                                <div id="locBoxType" class="fw-semibold">-</div>
                            </div>
                            <div class="col-12 col-md-4">
                                <div class="text-body-secondary">Lokasi Sebelumnya</div>
                                <div id="locPreviousLabel" class="font-monospace">-</div>
                            </div>
                        </div>
                    </div>

                    <fieldset class="mb-3">
                        <legend class="form-label small fw-semibold mb-2">Pilihan Penempatan Fisik</legend>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="placement_mode" id="locModeRack" value="rack" checked>
                                <label class="form-check-label small fw-semibold" for="locModeRack">Tempatkan di Rak / Loker</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input" type="radio" name="placement_mode" id="locModeDetach" value="detach">
                                <label class="form-check-label small fw-semibold" for="locModeDetach">Tanpa rak (lepas penempatan)</label>
                            </div>
                        </div>
                    </fieldset>

                    <div id="locRackFields" class="row g-3 mb-3">
                        <div class="col-12 col-md-4">
                            <label for="locRoomSelect" class="form-label small fw-semibold">Ruangan <span class="text-danger">*</span></label>
                            <select id="locRoomSelect" name="room_id" class="form-select form-select-sm @if($locationErrors->has('room_id')) is-invalid @endif">
                                <option value="">-- Pilih Ruangan --</option>
                                @foreach($rooms as $room)
                                    <option value="{{ $room->id }}">{{ $room->kode }} — {{ $room->nama }}</option>
                                @endforeach
                            </select>
                            @if($locationErrors->has('room_id'))
                                <div class="invalid-feedback">{{ $locationErrors->first('room_id') }}</div>
                            @endif
                        </div>

                        <div class="col-12 col-md-5">
                            <label for="locRackSelect" class="form-label small fw-semibold">Rak / Loker <span class="text-danger">*</span></label>
                            <select id="locRackSelect" name="rack_id" class="form-select form-select-sm @if($locationErrors->has('rack_id')) is-invalid @endif" disabled>
                                <option value="">-- Pilih Ruangan terlebih dahulu --</option>
                            </select>
                            @if($locationErrors->has('rack_id'))
                                <div class="invalid-feedback">{{ $locationErrors->first('rack_id') }}</div>
                            @endif
                            <div id="locNoRackNotice" class="form-text text-warning-emphasis d-none" role="status">
                                Ruangan terpilih belum memiliki rak aktif. Tambahkan rak terlebih dahulu atau pilih ruangan lain.
                            </div>
                        </div>

                        <div class="col-12 col-md-3">
                            <label for="locShelfSelect" class="form-label small fw-semibold">Tingkat <span class="text-danger">*</span></label>
                            <select id="locShelfSelect" name="shelf_no" class="form-select form-select-sm @if($locationErrors->has('shelf_no')) is-invalid @endif" disabled>
                                <option value="">-- Pilih Tingkat --</option>
                            </select>
                            @if($locationErrors->has('shelf_no'))
                                <div class="invalid-feedback">{{ $locationErrors->first('shelf_no') }}</div>
                            @endif
                        </div>
                    </div>

                    <div id="locDetachFields" class="border border-warning-subtle bg-warning-subtle text-warning-emphasis rounded-3 p-3 mb-3 d-none">
                        <div class="small fw-semibold mb-2">
                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Konfirmasi Pelepasan Penempatan Rak
                        </div>
                        <p class="small mb-2">
                            Melepas penempatan akan mengosongkan relasi rak, tingkat, dan salinan keterangan lokasi rak pada box ini. Dokumen di dalam box tetap berada di box yang sama.
                        </p>
                        <div class="form-check">
                            <input id="locConfirmDetach"
                                   type="checkbox"
                                   name="confirm_detach"
                                   value="1"
                                   class="form-check-input @if($locationErrors->has('confirm_detach')) is-invalid @endif">
                            <label for="locConfirmDetach" class="form-check-label small fw-semibold">
                                Ya, saya yakin melepas penempatan rak box ini (Tanpa rak)
                            </label>
                            @if($locationErrors->has('confirm_detach'))
                                <div class="invalid-feedback d-block">{{ $locationErrors->first('confirm_detach') }}</div>
                            @endif
                        </div>
                    </div>

                    {{-- Ringkasan sebelum menyimpan --}}
                    <div class="border rounded-3 p-3 bg-body-tertiary small" aria-live="polite">
                        <div class="fw-semibold text-navy mb-2">Ringkasan Perubahan Lokasi</div>
                        <div class="row g-2 mb-2">
                            <div class="col-12 col-md-6">
                                <span class="text-body-secondary d-block">Lokasi Sebelumnya</span>
                                <span id="locSummaryOld" class="font-monospace fw-semibold">-</span>
                            </div>
                            <div class="col-12 col-md-6">
                                <span class="text-body-secondary d-block">Lokasi Baru</span>
                                <span id="locSummaryNew" class="font-monospace fw-semibold text-primary">Pilih tujuan lokasi</span>
                            </div>
                        </div>
                        <p class="text-body-secondary mb-1">
                            <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Seluruh dokumen di dalam box otomatis mengikuti posisi box. Riwayat pemindahan per dokumen tidak dibuat, dan kode QR box tetap sama.
                        </p>
                        <p id="locLabelReprintNotice" class="text-info-emphasis mb-0 d-none">
                            <i class="bi bi-qr-code me-1" aria-hidden="true"></i>Box ini sudah memiliki label QR. Jika label fisik sudah ditempel, cetak ulang label agar keterangan lokasi terbaru tercetak — identitas QR tetap sama.
                        </p>
                    </div>
                </div>

                <div class="modal-footer border-top flex-shrink-0 d-flex flex-wrap justify-content-between gap-2">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" id="btnSaveBoxLocation" class="btn btn-primary btn-sm">
                        <i class="bi bi-check-lg me-1" aria-hidden="true"></i>Simpan Lokasi Box
                    </button>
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
    'hasValidationErrors' => $defaultErrors->any(),
    'cleanDefaults' => [
        'archive_type_id' => $isBoxReopen ? ($preservedBox['archive_type_id'] ?? '') : '',
        'rack_id' => $isBoxReopen ? ($preservedBox['rack_id'] ?? '') : '',
        'shelf_no' => ($isBoxReopen && ! empty($preservedBox['rack_id'])) ? ($preservedBox['shelf_no'] ?? '') : '',
        'kapasitas_maksimal' => $isBoxReopen ? ($preservedBox['kapasitas_maksimal'] ?? $setting->capacity_default) : $setting->capacity_default,
        'tahun' => $isBoxReopen ? ($preservedBox['tahun'] ?? date('Y')) : date('Y'),
        'nomor_box' => '',
    ],
])

<script>
document.addEventListener('DOMContentLoaded', function () {
    // P5.3: Filter cepat lokal pada daftar box (hanya memakai data yang sudah diizinkan di DOM)
    const boxSearchInput = document.getElementById('boxListSearchInput');
    const boxLocFilter = document.getElementById('boxListLocationFilter');
    const boxCountEl = document.getElementById('boxListFilterCount');
    const boxResetBtn = document.getElementById('boxListFilterReset');
    if (boxSearchInput && boxLocFilter) {
        const applyBoxFilter = function () {
            const q = (boxSearchInput.value || '').trim().toLowerCase();
            const locStatus = boxLocFilter.value || '';
            const items = document.querySelectorAll('[data-box-filter-item="1"]');
            let visibleDesktop = 0;
            let visibleAny = 0;
            items.forEach(function (el) {
                const hay = el.getAttribute('data-box-search') || '';
                const st = el.getAttribute('data-box-loc-status') || '';
                const match = (q === '' || hay.indexOf(q) !== -1) && (locStatus === '' || st === locStatus);
                el.classList.toggle('d-none', !match);
                if (match) {
                    visibleAny++;
                    if (el.tagName === 'TR') visibleDesktop++;
                }
            });
            const displayCount = visibleDesktop > 0 || items.length === 0 ? visibleDesktop : Math.ceil(visibleAny / 2);
            if (boxCountEl) boxCountEl.textContent = displayCount + ' box';
            if (boxResetBtn) boxResetBtn.classList.toggle('d-none', q === '' && locStatus === '');
        };
        boxSearchInput.addEventListener('input', applyBoxFilter);
        boxLocFilter.addEventListener('change', applyBoxFilter);
        if (boxResetBtn) {
            boxResetBtn.addEventListener('click', function () {
                boxSearchInput.value = '';
                boxLocFilter.value = '';
                applyBoxFilter();
                boxSearchInput.focus();
            });
        }
    }

    // F03-R1: Tingkat pada Tambah Box wajib diisi eksplisit saat rak dipilih dan kosong saat Tanpa Rak / ganti rak
    const createModalEl = document.getElementById('modalCreateBox');
    const createRackSelect = document.getElementById('boxRackSelect');
    const createShelfInput = document.getElementById('boxShelfNoInput');
    const createShelfReqMark = document.getElementById('createBoxShelfReqMark');
    const createShelfHint = document.getElementById('createBoxShelfHint');

    const syncCreateBoxShelfState = function (clearValue) {
        if (!createRackSelect || !createShelfInput) return;
        const selectedOpt = createRackSelect.options[createRackSelect.selectedIndex];
        const hasRack = Boolean(createRackSelect.value);
        const maxLevels = hasRack && selectedOpt ? Number(selectedOpt.dataset.levels || '20') : 20;

        if (clearValue || !hasRack) {
            createShelfInput.value = '';
        }

        createShelfInput.disabled = !hasRack;
        createShelfInput.required = hasRack;
        createShelfInput.max = String(maxLevels > 0 ? maxLevels : 20);
        createShelfInput.placeholder = hasRack ? ('1–' + maxLevels) : 'Tanpa rak';

        if (createShelfReqMark) {
            createShelfReqMark.classList.toggle('d-none', !hasRack);
        }
        if (createShelfHint) {
            createShelfHint.textContent = hasRack ? ('Wajib (1–' + maxLevels + ').') : 'Kosong untuk Tanpa rak.';
        }
    };

    if (createRackSelect && createShelfInput) {
        createRackSelect.addEventListener('change', function () {
            syncCreateBoxShelfState(true);
        });
        if (createModalEl) {
            createModalEl.addEventListener('show.bs.modal', function () {
                syncCreateBoxShelfState(false);
            });
        }
        document.addEventListener('arsip:form-clean', function () {
            syncCreateBoxShelfState(false);
        });
        syncCreateBoxShelfState(false);
    }
});
</script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalBoxLocation');
    const formEl = document.getElementById('boxLocationForm');
    if (!modalEl || !formEl || typeof window.bootstrap === 'undefined' || !window.bootstrap.Modal) {
        return;
    }

    const roomsData = @json($roomsPayload);
    const boxesData = @json($boxesLocationPayload);
    const reopenState = {
        shouldAutoOpen: @json($shouldAutoOpenLocationModal),
        boxId: @json($reopenLocationBoxId),
        placementMode: @json((string) old('placement_mode', 'rack')),
        roomId: @json((string) old('room_id', '')),
        rackId: @json((string) old('rack_id', '')),
        shelfNo: @json((string) old('shelf_no', '')),
        confirmDetach: @json((bool) old('confirm_detach', false)),
    };

    const roomsById = new Map();
    const racksById = new Map();
    roomsData.forEach(function (room) {
        roomsById.set(String(room.id), room);
        (room.racks || []).forEach(function (rack) {
            racksById.set(String(rack.id), Object.assign({}, rack, { room_kode: room.kode, room_nama: room.nama }));
        });
    });

    const boxNumberEl = document.getElementById('locBoxNumber');
    const boxTypeEl = document.getElementById('locBoxType');
    const prevLabelEl = document.getElementById('locPreviousLabel');
    const summaryOldEl = document.getElementById('locSummaryOld');
    const summaryNewEl = document.getElementById('locSummaryNew');
    const labelReprintNotice = document.getElementById('locLabelReprintNotice');

    const expectedTokenInput = document.getElementById('locExpectedToken');

    const modeRackRadio = document.getElementById('locModeRack');
    const modeDetachRadio = document.getElementById('locModeDetach');
    const rackFieldsWrap = document.getElementById('locRackFields');
    const detachFieldsWrap = document.getElementById('locDetachFields');

    const roomSelect = document.getElementById('locRoomSelect');
    const rackSelect = document.getElementById('locRackSelect');
    const shelfSelect = document.getElementById('locShelfSelect');
    const noRackNotice = document.getElementById('locNoRackNotice');
    const confirmDetachCheckbox = document.getElementById('locConfirmDetach');
    const saveBtn = document.getElementById('btnSaveBoxLocation');

    let activeTriggerBtn = null;
    let isSubmitting = false;

    const resetShelfOptions = function (maxLevels, selectedShelf) {
        shelfSelect.innerHTML = '';
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = maxLevels > 0 ? '-- Pilih Tingkat (1–' + maxLevels + ') --' : '-- Pilih Tingkat --';
        shelfSelect.appendChild(placeholder);

        if (maxLevels > 0) {
            for (let i = 1; i <= maxLevels; i++) {
                const opt = document.createElement('option');
                opt.value = String(i);
                opt.textContent = 'Tingkat ' + i;
                if (selectedShelf && String(selectedShelf) === String(i)) {
                    opt.selected = true;
                }
                shelfSelect.appendChild(opt);
            }
            shelfSelect.disabled = false;
        } else {
            shelfSelect.disabled = true;
        }
    };

    const populateRacksForRoom = function (roomId, selectedRackId, selectedShelfNo) {
        rackSelect.innerHTML = '';
        const room = roomsById.get(String(roomId));
        const racks = room ? (room.racks || []) : [];

        if (!room) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Pilih Ruangan terlebih dahulu --';
            rackSelect.appendChild(opt);
            rackSelect.disabled = true;
            noRackNotice.classList.add('d-none');
            resetShelfOptions(0, '');
            return;
        }

        if (racks.length === 0) {
            const opt = document.createElement('option');
            opt.value = '';
            opt.textContent = '-- Belum ada rak aktif --';
            rackSelect.appendChild(opt);
            rackSelect.disabled = true;
            noRackNotice.classList.remove('d-none');
            resetShelfOptions(0, '');
            return;
        }

        noRackNotice.classList.add('d-none');
        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = '-- Pilih Rak / Loker --';
        rackSelect.appendChild(placeholder);

        let matchedRack = null;
        racks.forEach(function (rack) {
            const opt = document.createElement('option');
            opt.value = String(rack.id);
            opt.textContent = rack.kode + ' (' + rack.levels + ' tingkat)';
            if (selectedRackId && String(rack.id) === String(selectedRackId)) {
                opt.selected = true;
                matchedRack = rack;
            }
            rackSelect.appendChild(opt);
        });
        rackSelect.disabled = false;

        if (matchedRack) {
            resetShelfOptions(matchedRack.levels, selectedShelfNo || '');
        } else {
            resetShelfOptions(0, '');
        }
    };

    const updateSummary = function () {
        const isDetach = modeDetachRadio.checked;
        if (isDetach) {
            summaryNewEl.textContent = 'Tanpa rak (penempatan dilepas)';
            summaryNewEl.classList.remove('text-primary');
            summaryNewEl.classList.add('text-warning-emphasis');
            return;
        }

        summaryNewEl.classList.remove('text-warning-emphasis');
        summaryNewEl.classList.add('text-primary');

        const room = roomsById.get(String(roomSelect.value));
        const rack = racksById.get(String(rackSelect.value));
        const shelf = shelfSelect.value;

        if (room && rack && shelf) {
            summaryNewEl.textContent = room.kode + ' → ' + rack.kode + ' → Tingkat ' + shelf;
        } else if (room && rack) {
            summaryNewEl.textContent = room.kode + ' → ' + rack.kode + ' → (pilih tingkat)';
        } else if (room) {
            summaryNewEl.textContent = room.kode + ' → (pilih rak & tingkat)';
        } else {
            summaryNewEl.textContent = 'Pilih ruangan, rak, dan tingkat';
        }
    };

    const syncModeUi = function () {
        const isDetach = modeDetachRadio.checked;
        rackFieldsWrap.classList.toggle('d-none', isDetach);
        detachFieldsWrap.classList.toggle('d-none', !isDetach);

        roomSelect.required = !isDetach;
        rackSelect.required = !isDetach;
        shelfSelect.required = !isDetach;
        confirmDetachCheckbox.required = isDetach;

        if (isDetach) {
            roomSelect.disabled = true;
            rackSelect.disabled = true;
            shelfSelect.disabled = true;
            confirmDetachCheckbox.disabled = false;
        } else {
            roomSelect.disabled = false;
            confirmDetachCheckbox.disabled = true;
            confirmDetachCheckbox.checked = false;
            populateRacksForRoom(roomSelect.value, rackSelect.value, shelfSelect.value);
        }

        updateSummary();
    };

    const clearValidationUi = function () {
        const errSum = document.getElementById('locErrorSummary');
        if (errSum) errSum.classList.add('d-none');
        formEl.querySelectorAll('.is-invalid').forEach(function (el) {
            el.classList.remove('is-invalid');
        });
    };

    const openForBox = function (boxId, restoreOld) {
        const info = boxesData[String(boxId)];
        if (!info) return;

        if (!restoreOld) {
            clearValidationUi();
        }

        formEl.action = info.action;
        boxNumberEl.textContent = info.nomor_box;
        boxTypeEl.textContent = info.archive_type;
        prevLabelEl.textContent = info.previous_label;
        summaryOldEl.textContent = info.previous_label;
        labelReprintNotice.classList.toggle('d-none', !info.has_label);

        expectedTokenInput.value = info.location_token || '';

        const targetMode = restoreOld ? reopenState.placementMode : 'rack';
        modeRackRadio.checked = targetMode !== 'detach';
        modeDetachRadio.checked = targetMode === 'detach';
        confirmDetachCheckbox.checked = restoreOld ? Boolean(reopenState.confirmDetach) : false;

        let initialRoomId = '';
        let initialRackId = '';
        let initialShelfNo = '';

        if (restoreOld) {
            initialRoomId = reopenState.roomId || '';
            initialRackId = reopenState.rackId || '';
            initialShelfNo = reopenState.shelfNo || '';
            if (!initialRoomId && initialRackId && racksById.has(String(initialRackId))) {
                initialRoomId = String(racksById.get(String(initialRackId)).room_id);
            }
        } else if (info.rack_id !== null && info.room_id !== null) {
            initialRoomId = String(info.room_id);
            initialRackId = String(info.rack_id);
            initialShelfNo = info.shelf_no !== null ? String(info.shelf_no) : '';
        }

        roomSelect.value = initialRoomId;
        populateRacksForRoom(initialRoomId, initialRackId, initialShelfNo);
        syncModeUi();

        bootstrap.Modal.getOrCreateInstance(modalEl).show();
    };

    document.querySelectorAll('.js-open-box-location-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            activeTriggerBtn = btn;
            openForBox(btn.dataset.boxId, false);
        });
    });

    modeRackRadio.addEventListener('change', syncModeUi);
    modeDetachRadio.addEventListener('change', syncModeUi);

    roomSelect.addEventListener('change', function () {
        // Kosongkan rak dan tingkat lama saat ruangan berubah
        populateRacksForRoom(roomSelect.value, '', '');
        updateSummary();
    });

    rackSelect.addEventListener('change', function () {
        // Kosongkan tingkat lama saat rak berubah (jangan auto-pilih tingkat 1)
        const rack = racksById.get(String(rackSelect.value));
        resetShelfOptions(rack ? rack.levels : 0, '');
        updateSummary();
    });

    shelfSelect.addEventListener('change', updateSummary);

    formEl.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        isSubmitting = true;
        if (saveBtn) saveBtn.disabled = true;
    });

    modalEl.addEventListener('shown.bs.modal', function () {
        const targetFocus = modeDetachRadio.checked ? confirmDetachCheckbox : roomSelect;
        if (targetFocus && !targetFocus.disabled && typeof targetFocus.focus === 'function') {
            targetFocus.focus();
        }
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        isSubmitting = false;
        if (saveBtn) saveBtn.disabled = false;
        if (activeTriggerBtn && document.body.contains(activeTriggerBtn)) {
            activeTriggerBtn.focus({ preventScroll: true });
        }
    });

    if (reopenState.shouldAutoOpen && reopenState.boxId) {
        openForBox(reopenState.boxId, true);
    }
});
</script>
@endsection
