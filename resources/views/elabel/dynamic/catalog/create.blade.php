@extends('layouts.app')

@section('content')
@php
    $selectedTypeId = (int) ($selectedTypeId ?? old('archive_type_id', request('type_id', $types->first()?->id ?? 0)));
    $selectedType = $types->firstWhere('id', $selectedTypeId) ?? $types->first();
    $initialFields = $selectedType?->latestVersion?->schema_fields ?? ($selectedType?->schema_fields ?? []);
    $schemasByType = $types->mapWithKeys(static fn ($t) => [
        $t->id => $t->latestVersion?->schema_fields ?? ($t->schema_fields ?? []),
    ]);
    $oldMedium = old('medium', 'fisik');
    $oldAccessLevel = (string) old('access_level', 'internal');
    $isSensitiveOld = in_array($oldAccessLevel, ['terbatas', 'rahasia', 'sangat_rahasia'], true);
    $rawOldBoxId = (string) old('archive_box_id', '');
    $rawOldFolderId = (string) old('folder_id', '');
    $isElektronik = $oldMedium === 'elektronik';
    $fileRequired = in_array($oldMedium, ['elektronik', 'keduanya'], true);

    // Pulihkan old() box & map hanya jika masih cocok dengan unit aktif, jenis terpilih, dan box aktif
    $matchedOldBox = ($rawOldBoxId !== '' && ! $isElektronik)
        ? collect($boxesPayload ?? [])->first(static fn (array $b): bool => (string) $b['id'] === $rawOldBoxId && ((int) $selectedTypeId === 0 || (int) $b['archive_type_id'] === (int) $selectedTypeId))
        : null;
    $oldBoxId = $matchedOldBox ? (string) $matchedOldBox['id'] : '';
    $matchedOldFolder = ($matchedOldBox && $rawOldFolderId !== '')
        ? collect($matchedOldBox['folders'] ?? [])->first(static fn (array $f): bool => (string) $f['id'] === $rawOldFolderId)
        : null;
    $oldFolderId = $matchedOldFolder ? (string) $matchedOldFolder['id'] : '';

    // P3B: Tentukan tahap pertama yang memiliki kesalahan validasi server
    $step1ErrorKeys = ['archive_type_id', 'medium', 'nomor_dokumen', 'tahun_dokumen', 'nama_dokumen'];
    $step2ErrorKeys = ['archive_box_id', 'folder_id', 'file', 'access_level'];
    $hasStep1ServerError = false;
    $hasStep2ServerError = false;
    if ($errors->any()) {
        foreach ($errors->keys() as $errKey) {
            if (in_array($errKey, $step1ErrorKeys, true) || $errKey === 'metadata' || str_starts_with($errKey, 'metadata.')) {
                $hasStep1ServerError = true;
            } elseif (in_array($errKey, $step2ErrorKeys, true)) {
                $hasStep2ServerError = true;
            }
        }
    }
    $initialErrorStep = $hasStep1ServerError ? 1 : ($hasStep2ServerError ? 2 : ($errors->any() ? 1 : 0));
    $unitHeaderAlreadyShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
    $batchReady = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isBatchUnitEnabled($unit->id)
        && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isBatchReady();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div class="min-w-0">
            <h4 class="fw-bold text-navy mb-0 fs-5"><i class="bi bi-file-earmark-plus-fill me-2 text-primary" aria-hidden="true"></i>Registrasi Arsip Baru</h4>
            @unless($unitHeaderAlreadyShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        @if($batchReady)
            <details class="arsip-other-actions-menu" data-arsip-mass-actions="1">
                <summary class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-layers me-1" aria-hidden="true"></i>Proses massal <i class="bi bi-chevron-down ms-1 small" aria-hidden="true"></i>
                </summary>
                <div class="arsip-other-actions-panel shadow-sm">
                    <a href="{{ route('elabel.dynamic.imports.index') }}" class="arsip-other-actions-link text-body">
                        <i class="bi bi-file-earmark-arrow-up me-2 text-primary" aria-hidden="true"></i>Impor data
                    </a>
                    <a href="{{ route('elabel.dynamic.uploads.index') }}" class="arsip-other-actions-link text-body">
                        <i class="bi bi-cloud-arrow-up me-2 text-primary" aria-hidden="true"></i>Unggah lampiran
                    </a>
                </div>
            </details>
        @endif
    </div>

    @if($types->isEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center">
            <p class="text-secondary mb-2">Belum ada jenis arsip aktif pada unit ini. Tambahkan jenis arsip sebelum mendaftarkan dokumen.</p>
            <a href="{{ route('elabel.dynamic.forms.index') }}" class="btn btn-primary btn-sm">Kelola Jenis Arsip</a>
        </div>
    @else
        <form id="archiveRegisterForm"
              method="POST"
              action="{{ route('elabel.dynamic.register.store') }}"
              enctype="multipart/form-data"
              class="card border-0 shadow-sm rounded-4 p-3 p-md-4 w-100"
              style="max-width: 960px;"
              data-unit-id="{{ $unit->id }}"
              data-unit-label="{{ $unit->kode }} — {{ $unit->nama }}"
              data-refresh-url="{{ route('elabel.dynamic.register.create', ['format' => 'location_options']) }}"
              data-initial-error-step="{{ $initialErrorStep }}"
              novalidate>
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">

            {{-- Ringkasan kesalahan server yang tetap terlihat pada semua tahap (termasuk bila tahap error tidak dikenali) --}}
            @if($errors->any())
                <div id="archiveServerErrorSummary" class="alert alert-danger rounded-3 mb-3" role="alert">
                    <div class="fw-bold mb-1">
                        <i class="bi bi-exclamation-octagon-fill me-1" aria-hidden="true"></i>Pendaftaran belum dapat disimpan. Periksa kembali isian berikut:
                    </div>
                    <ul class="mb-1 ps-3 small">
                        @foreach($errors->all() as $errMessage)
                            <li>{{ $errMessage }}</li>
                        @endforeach
                    </ul>
                    <div class="small fw-medium">
                        Jika sebelumnya Anda sudah memilih berkas digital, silakan pilih ulang berkas tersebut sebelum menyimpan.
                    </div>
                </div>
            @endif

            {{-- Ringkasan kesalahan sisi klien saat berpindah tahap atau sebelum kirim --}}
            <div id="wizardClientErrorSummary" class="alert alert-danger rounded-3 mb-3 d-none" role="alert" aria-live="assertive">
                <div class="fw-bold mb-1">
                    <i class="bi bi-exclamation-triangle-fill me-1" aria-hidden="true"></i>Periksa kembali isian berikut:
                </div>
                <ul id="wizardClientErrorList" class="mb-0 ps-3 small"></ul>
            </div>

            {{-- Indikator 3 Langkah (P3B & P3B.1 R02 — label pendek di layar sempit, nama aksesibel lengkap) --}}
            <nav id="archiveWizardStepper" class="d-none" aria-label="Tahapan registrasi arsip">
                <ol class="arsip-wizard-stepper">
                    <li>
                        <button type="button" id="wizardStepBtn1" class="arsip-wizard-step-btn" aria-current="step" aria-label="Langkah 1: Identitas Dokumen dan Informasi Khusus">
                            <span class="arsip-wizard-step-num" aria-hidden="true">1</span>
                            <span class="arsip-wizard-step-text">
                                <span class="d-sm-none">Identitas</span>
                                <span class="d-none d-sm-inline">Identitas &amp; Info Khusus</span>
                            </span>
                        </button>
                    </li>
                    <li>
                        <button type="button" id="wizardStepBtn2" class="arsip-wizard-step-btn" aria-label="Langkah 2: Penyimpanan dan Akses">
                            <span class="arsip-wizard-step-num" aria-hidden="true">2</span>
                            <span class="arsip-wizard-step-text">
                                <span class="d-sm-none">Lokasi &amp; Akses</span>
                                <span class="d-none d-sm-inline">Penyimpanan &amp; Akses</span>
                            </span>
                        </button>
                    </li>
                    <li>
                        <button type="button" id="wizardStepBtn3" class="arsip-wizard-step-btn" aria-label="Langkah 3: Periksa dan Simpan">
                            <span class="arsip-wizard-step-num" aria-hidden="true">3</span>
                            <span class="arsip-wizard-step-text">
                                <span class="d-sm-none">Periksa</span>
                                <span class="d-none d-sm-inline">Periksa &amp; Simpan</span>
                            </span>
                        </button>
                    </li>
                </ol>
            </nav>

            {{-- TAHAP 1: Identitas Dokumen & Informasi Khusus (terbuka secara default untuk jalur tanpa JS) --}}
            <section id="wizardStep1" class="mb-2 mb-md-3" aria-labelledby="wizardStep1Heading">
                <h6 id="wizardStep1Heading" data-wizard-heading="1" tabindex="-1" class="fw-bold text-navy mb-2 pb-1 border-bottom">
                    <span class="badge bg-primary rounded-pill me-2">1</span>Identitas Dokumen &amp; Informasi Khusus
                </h6>

                <div class="row g-3">
                    <div class="col-12 col-md-6">
                        <label for="archiveTypeSelect" class="form-label small fw-semibold">Jenis Arsip <span class="text-danger">*</span></label>
                        <select id="archiveTypeSelect" name="archive_type_id" class="form-select @error('archive_type_id') is-invalid @enderror" required @error('archive_type_id') aria-invalid="true" aria-describedby="err-archive_type_id" @enderror>
                            <option value="">-- Pilih Jenis Arsip --</option>
                            @foreach($types as $t)
                                <option value="{{ $t->id }}" @selected($selectedTypeId === (int) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                            @endforeach
                        </select>
                        @error('archive_type_id')
                            <div id="err-archive_type_id" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="archiveMediumSelect" class="form-label small fw-semibold">Bentuk Dokumen <span class="text-danger">*</span></label>
                        <select id="archiveMediumSelect" name="medium" class="form-select @error('medium') is-invalid @enderror" required @error('medium') aria-invalid="true" aria-describedby="err-medium" @enderror>
                            <option value="fisik" @selected($oldMedium === 'fisik')>Fisik (Box wajib, berkas opsional)</option>
                            <option value="elektronik" @selected($oldMedium === 'elektronik')>Elektronik (Berkas wajib, tanpa box)</option>
                            <option value="keduanya" @selected($oldMedium === 'keduanya')>Fisik &amp; Digital (Box dan berkas wajib)</option>
                        </select>
                        @error('medium')
                            <div id="err-medium" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="archiveNomorDokumen" class="form-label small fw-semibold">Nomor Dokumen <span class="text-danger">*</span></label>
                        <input id="archiveNomorDokumen" type="text" name="nomor_dokumen" value="{{ old('nomor_dokumen') }}" class="form-control @error('nomor_dokumen') is-invalid @enderror" required maxlength="150" @error('nomor_dokumen') aria-invalid="true" aria-describedby="err-nomor_dokumen" @enderror>
                        @error('nomor_dokumen')
                            <div id="err-nomor_dokumen" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="archiveTahunDokumen" class="form-label small fw-semibold">Tahun Dokumen</label>
                        <input id="archiveTahunDokumen" type="number" name="tahun_dokumen" value="{{ old('tahun_dokumen', date('Y')) }}" class="form-control @error('tahun_dokumen') is-invalid @enderror" min="1900" max="2100" @error('tahun_dokumen') aria-invalid="true" aria-describedby="err-tahun_dokumen" @enderror>
                        @error('tahun_dokumen')
                            <div id="err-tahun_dokumen" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="col-12">
                        <label for="archiveNamaDokumen" class="form-label small fw-semibold">Nama / Perihal Dokumen <span class="text-danger">*</span></label>
                        <input id="archiveNamaDokumen" type="text" name="nama_dokumen" value="{{ old('nama_dokumen') }}" class="form-control @error('nama_dokumen') is-invalid @enderror" required maxlength="255" @error('nama_dokumen') aria-invalid="true" aria-describedby="err-nama_dokumen" @enderror>
                        @error('nama_dokumen')
                            <div id="err-nama_dokumen" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    {{-- Kolom Metadata Dinamis sesuai versi skema jenis arsip terpilih --}}
                    <div class="col-12">
                        <hr class="my-2">
                        <h6 class="fw-bold text-navy mb-2 small">Metadata Tambahan Jenis Arsip</h6>
                        <div id="dynamicMetadataFields" class="row g-3">
                            @foreach($initialFields as $field)
                                @php
                                    $fName = $field['name'] ?? '';
                                    $fLabel = $field['label'] ?? $fName;
                                    $fType = $field['type'] ?? 'text';
                                    $fReq = !empty($field['required']);
                                    $fVal = old("metadata.{$fName}");
                                    $fOptions = $field['options'] ?? [];
                                    $fId = 'meta-field-'.preg_replace('/[^a-zA-Z0-9_-]/', '-', $fName);
                                    $fErrKey = "metadata.{$fName}";
                                    $fHasErr = $errors->has($fErrKey);
                                @endphp
                                @if($fName !== '')
                                    <div class="col-12 col-md-6">
                                        <label for="{{ $fId }}" class="form-label small fw-semibold">
                                            {{ $fLabel }} @if($fReq)<span class="text-danger">*</span>@endif
                                        </label>
                                        @if($fType === 'textarea')
                                            <textarea id="{{ $fId }}" name="metadata[{{ $fName }}]" rows="2" class="form-control form-control-sm @if($fHasErr) is-invalid @endif" @required($fReq) @if($fHasErr) aria-invalid="true" aria-describedby="err-{{ $fId }}" @endif>{{ $fVal }}</textarea>
                                        @elseif($fType === 'select')
                                            <select id="{{ $fId }}" name="metadata[{{ $fName }}]" class="form-select form-select-sm @if($fHasErr) is-invalid @endif" @required($fReq) @if($fHasErr) aria-invalid="true" aria-describedby="err-{{ $fId }}" @endif>
                                                <option value="">-- Pilih {{ $fLabel }} --</option>
                                                @foreach($fOptions as $opt)
                                                    <option value="{{ $opt }}" @selected((string) $fVal === (string) $opt)>{{ $opt }}</option>
                                                @endforeach
                                            </select>
                                        @elseif($fType === 'checkbox')
                                            <div class="form-check mt-1">
                                                <input type="hidden" name="metadata[{{ $fName }}]" value="0">
                                                <input id="{{ $fId }}" type="checkbox" name="metadata[{{ $fName }}]" value="1" class="form-check-input @if($fHasErr) is-invalid @endif" @checked((bool) $fVal) @if($fHasErr) aria-invalid="true" aria-describedby="err-{{ $fId }}" @endif>
                                                <label for="{{ $fId }}" class="form-check-label small">Ya</label>
                                            </div>
                                        @else
                                            <input id="{{ $fId }}"
                                                   type="{{ in_array($fType, ['number', 'date'], true) ? $fType : 'text' }}"
                                                   name="metadata[{{ $fName }}]"
                                                   value="{{ $fVal }}"
                                                   class="form-control form-control-sm @if($fHasErr) is-invalid @endif"
                                                   @required($fReq)
                                                   @if($fHasErr) aria-invalid="true" aria-describedby="err-{{ $fId }}" @endif>
                                        @endif
                                        @if($fHasErr)
                                            <div id="err-{{ $fId }}" class="invalid-feedback d-block">{{ $errors->first($fErrKey) }}</div>
                                        @endif
                                    </div>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </div>

                <div id="wizardStep1Nav" class="d-none d-flex flex-wrap justify-content-end gap-2 mt-3 pt-3 border-top">
                    <button type="button" id="btnWizardStep1Next" class="btn btn-primary btn-sm arsip-touch-btn px-3">
                        <span class="d-sm-none">Lanjut: Lokasi &amp; Akses</span>
                        <span class="d-none d-sm-inline">Lanjut ke Penyimpanan &amp; Akses</span>
                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            {{-- TAHAP 2: Penyimpanan & Akses (terbuka secara default untuk jalur tanpa JS) --}}
            <section id="wizardStep2" class="mb-3" aria-labelledby="wizardStep2Heading">
                <h6 id="wizardStep2Heading" data-wizard-heading="2" tabindex="-1" class="fw-bold text-navy mb-3 pb-2 border-bottom">
                    <span class="badge bg-primary rounded-pill me-2">2</span>Penyimpanan &amp; Akses
                </h6>

                <div class="row g-3">
                    {{-- Pemberitahuan khusus saat Elektronik dipilih (hanya tampil via JS) --}}
                    <div id="archiveElectronicNotice" class="col-12 d-none" role="status">
                        <div class="alert alert-info py-2 px-3 small mb-0">
                            <i class="bi bi-info-circle-fill me-1" aria-hidden="true"></i>
                            <strong>Bentuk Elektronik dipilih:</strong> Penyimpanan fisik (box &amp; map) tidak diperlukan dan disembunyikan. Silakan unggah berkas digital utama di bawah.
                        </div>
                    </div>

                    {{-- Bagian Penyimpanan Fisik (P2): filter lokasi opsional + pilihan box sesuai jenis + pratinjau lokasi --}}
                    {{-- F06: Tanpa JS, bagian ini tetap tampil & aktif agar petugas dapat beralih dari Elektronik ke Fisik dan memilih map --}}
                    <div id="archivePhysicalStorageSection" class="col-12">
                        <fieldset class="border rounded-4 p-3 bg-body-tertiary">
                            <legend class="float-none w-auto px-2 small fw-bold text-navy mb-2">
                                <i class="bi bi-geo-alt-fill me-1 text-primary" aria-hidden="true"></i>Penyimpanan Fisik
                            </legend>

                            {{-- Filter lokasi opsional dalam panel lipat (hanya aktif saat JS berjalan; tidak memblokir pemilihan box langsung) --}}
                            <details id="archiveLocationFilterDetails" class="arsip-filter-details mb-3 d-none">
                                <summary>
                                    <span><i class="bi bi-funnel me-1" aria-hidden="true"></i>Saring berdasarkan Ruangan, Rak, atau Tingkat (opsional)</span>
                                    <span class="small text-secondary fw-normal">Buka / Tutup</span>
                                </summary>
                                <div id="archiveLocationFilterBar" class="row g-2 align-items-end mt-2 pt-2 border-top d-none">
                                    <div class="col-12 col-md-4">
                                        <label for="archiveFilterRoom" class="form-label small fw-semibold mb-1">Cari Ruangan (opsional)</label>
                                        <select id="archiveFilterRoom" class="form-select form-select-sm">
                                            <option value="">Semua lokasi</option>
                                            <option value="__unplaced__">Belum ditempatkan</option>
                                            @foreach($rooms as $room)
                                                <option value="{{ $room->id }}">{{ $room->kode }} — {{ $room->nama }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    <div class="col-12 col-md-4">
                                        <label for="archiveFilterRack" class="form-label small fw-semibold mb-1">Rak / Loker (opsional)</label>
                                        <select id="archiveFilterRack" class="form-select form-select-sm">
                                            <option value="">Semua rak</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-2">
                                        <label for="archiveFilterShelf" class="form-label small fw-semibold mb-1">Tingkat (opsional)</label>
                                        <select id="archiveFilterShelf" class="form-select form-select-sm" disabled>
                                            <option value="">Semua tingkat</option>
                                        </select>
                                    </div>
                                    <div class="col-6 col-md-2 d-flex gap-1">
                                        <button type="button" id="btnResetLocationFilter" class="btn btn-outline-secondary btn-sm flex-grow-1" title="Atur ulang filter lokasi">
                                            Reset
                                        </button>
                                        <button type="button" id="btnRefreshBoxOptions" class="btn btn-outline-primary btn-sm" title="Muat ulang daftar box tanpa menghapus draf" aria-label="Muat ulang daftar box">
                                            <i class="bi bi-arrow-clockwise" aria-hidden="true"></i>
                                        </button>
                                    </div>
                                </div>
                            </details>

                            {{-- P3B.1 R01: Status penyegaran lokasi tampil di luar panel filter lipat agar selalu terlihat --}}
                            <div id="archiveRefreshStatus" class="small text-body-secondary mb-2 d-none" role="status" aria-live="polite"></div>

                            <div class="row g-3">
                                <div id="archiveBoxGroup" class="col-12 col-md-7">
                                    <label for="archiveBoxSelect" class="form-label small fw-semibold">
                                        Box Fisik <span id="archiveBoxReqMark" class="text-danger">*</span>
                                    </label>
                                    <select id="archiveBoxSelect"
                                            name="archive_box_id"
                                            class="form-select @error('archive_box_id') is-invalid @enderror"
                                            data-initial-box="{{ $oldBoxId }}"
                                            @error('archive_box_id') aria-invalid="true" aria-describedby="err-archive_box_id" @enderror>
                                        <option value="">-- Pilih Box Fisik --</option>
                                        @foreach(($boxesPayload ?? []) as $boxItem)
                                            <option value="{{ $boxItem['id'] }}"
                                                    data-type-id="{{ $boxItem['archive_type_id'] }}"
                                                    @selected($oldBoxId === (string) $boxItem['id'])>
                                                {{ $boxItem['nomor_box'] }} · {{ $boxItem['archive_type_nama'] }} · {{ $boxItem['location_short'] }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('archive_box_id')
                                        <div id="err-archive_box_id" class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                    <div class="form-text small">
                                        Wajib dipilih untuk bentuk Fisik serta Fisik &amp; Digital (diabaikan untuk Elektronik). Anda dapat langsung memilih nomor box atau menyaring lewat lokasi di atas.
                                    </div>
                                </div>

                                <div id="archiveFolderGroup" class="col-12 col-md-5">
                                    <label for="archiveFolderSelect" class="form-label small fw-semibold">Map / Folder (opsional)</label>
                                    <select id="archiveFolderSelect"
                                            name="folder_id"
                                            class="form-select @error('folder_id') is-invalid @enderror"
                                            data-initial-folder="{{ $oldFolderId }}"
                                            @error('folder_id') aria-invalid="true" aria-describedby="err-folder_id" @enderror>
                                        <option value="">-- Tanpa Map --</option>
                                        @foreach(($boxesPayload ?? []) as $boxItem)
                                            @foreach(($boxItem['folders'] ?? []) as $folderItem)
                                                <option value="{{ $folderItem['id'] }}"
                                                        data-box-id="{{ $boxItem['id'] }}"
                                                        @selected($oldFolderId === (string) $folderItem['id'])>
                                                    {{ $folderItem['label'] }} (Box: {{ $boxItem['nomor_box'] }} · {{ $boxItem['archive_type_nama'] }})
                                                </option>
                                            @endforeach
                                        @endforeach
                                    </select>
                                    @error('folder_id')
                                        <div id="err-folder_id" class="invalid-feedback">{{ $message }}</div>
                                    @enderror
                                </div>

                                {{-- F02: Peringatan & keputusan eksplisit bila map terpilih hilang setelah muat ulang --}}
                                <div id="archiveLostFolderGate" class="col-12 d-none" role="alert">
                                    <div class="border border-warning-subtle bg-warning-subtle text-warning-emphasis rounded-3 p-2 px-3 small">
                                        <div class="fw-semibold mb-1">
                                            <i class="bi bi-exclamation-triangle me-1" aria-hidden="true"></i>Map yang sebelumnya dipilih tidak lagi tersedia setelah pembaruan daftar.
                                        </div>
                                        <div class="form-check mb-0">
                                            <input id="confirmContinueWithoutLostFolder" type="checkbox" class="form-check-input">
                                            <label for="confirmContinueWithoutLostFolder" class="form-check-label">
                                                Saya mengerti dan ingin melanjutkan pendaftaran tanpa map (atau pilih map lain di atas).
                                            </label>
                                        </div>
                                    </div>
                                </div>

                                {{-- Pesan kosong yang membedakan filter terlalu sempit vs jenis belum punya box --}}
                                <div id="archiveBoxEmptyNotice" class="col-12 d-none" role="status" aria-live="polite">
                                    <div class="border border-warning-subtle bg-warning-subtle text-warning-emphasis rounded-3 p-2 px-3 small d-flex flex-wrap justify-content-between align-items-center gap-2">
                                        <span id="archiveBoxEmptyText"></span>
                                        <div class="d-flex flex-wrap gap-2">
                                            <button type="button" id="btnEmptyResetFilter" class="btn btn-sm btn-outline-secondary d-none">
                                                Reset Filter
                                            </button>
                                            @if($canManageBoxes ?? false)
                                                <a id="linkOpenBoxesTab"
                                                   href="{{ route('elabel.dynamic.unit-boxes.index') }}"
                                                   target="_blank"
                                                   rel="noopener noreferrer"
                                                   class="btn btn-sm btn-outline-primary d-none">
                                                    <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Buka Lokasi &amp; Box
                                                </a>
                                            @endif
                                        </div>
                                    </div>
                                </div>

                                {{-- Pratinjau lokasi terpilih --}}
                                <div class="col-12">
                                    <div id="archiveSelectedLocationPreview"
                                         class="border rounded-3 bg-body px-3 py-2 small"
                                         aria-live="polite">
                                        <span class="text-body-secondary">Lokasi terpilih:</span>
                                        <strong id="archiveSelectedLocationText" class="font-monospace ms-1">
                                            @if($matchedOldBox)
                                                {{ $matchedOldBox['location_path'] }}@if($matchedOldFolder) → {{ $matchedOldFolder['kode'] }}@endif
                                            @else
                                                Belum memilih box fisik
                                            @endif
                                        </strong>
                                    </div>
                                </div>
                            </div>
                        </fieldset>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="archivePrimaryFile" class="form-label small fw-semibold">
                            Berkas Digital Utama (PDF / JPG / PNG)
                            <span id="archiveFileReqMark" class="text-danger {{ $fileRequired ? '' : 'd-none' }}">*</span>
                            <span id="archiveFileOptLabel" class="text-secondary fw-normal {{ $fileRequired ? 'd-none' : '' }}">(opsional)</span>
                        </label>
                        <input id="archivePrimaryFile" type="file" name="file" class="form-control @error('file') is-invalid @enderror" accept=".pdf,.jpg,.jpeg,.png" @required($fileRequired) aria-describedby="{{ $errors->has('file') ? 'help-archive-file err-file' : 'help-archive-file' }}" @error('file') aria-invalid="true" @enderror>
                        @error('file')
                            <div id="err-file" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div id="help-archive-file" class="form-text">
                            @if($errors->any())
                                <span class="text-warning-emphasis fw-medium">Jika sebelumnya Anda sudah memilih berkas digital, silakan pilih ulang berkas tersebut sebelum menyimpan.</span>
                            @else
                                Wajib diisi untuk bentuk Elektronik serta Fisik &amp; Digital.
                            @endif
                        </div>
                    </div>

                    <div class="col-12 col-md-6">
                        <label for="archiveAccessLevel" class="form-label small fw-semibold">Tingkat Akses</label>
                        <select id="archiveAccessLevel" name="access_level" class="form-select @error('access_level') is-invalid @enderror" @error('access_level') aria-invalid="true" aria-describedby="err-access_level" @enderror>
                            @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::ACCESS_LEVELS as $lvl)
                                <option value="{{ $lvl }}" @selected($oldAccessLevel === $lvl)>{{ strtoupper(str_replace('_', ' ', $lvl)) }}</option>
                            @endforeach
                        </select>
                        @error('access_level')
                            <div id="err-access_level" class="invalid-feedback">{{ $message }}</div>
                        @enderror
                        <div id="archiveSensitiveNotice"
                             class="border border-warning-subtle bg-warning-subtle text-warning-emphasis rounded-3 p-2 px-3 small mt-2 {{ $isSensitiveOld ? '' : 'd-none' }}"
                             role="status"
                             aria-live="polite">
                            <div class="fw-semibold mb-1">
                                <i class="bi bi-shield-lock-fill me-1" aria-hidden="true"></i>Perhatian Akses Dokumen Sensitif
                            </div>
                            <div id="archiveSensitiveNoticeText">
                                @if($oldAccessLevel === 'terbatas')
                                    Dokumen berstatus TERBATAS dapat memerlukan izin terpisah untuk membuka detail, membaca berkas, mengunduh, mengubah, atau meminjam sesuai kebijakan unit.
                                @elseif(in_array($oldAccessLevel, ['rahasia', 'sangat_rahasia'], true))
                                    Dokumen berstatus {{ strtoupper(str_replace('_', ' ', $oldAccessLevel)) }} memerlukan izin eksplisit terpisah yang dikelola khusus oleh Superadmin sebelum detail dapat dibuka.
                                @endif
                            </div>
                        </div>
                    </div>
                </div>

                <div id="wizardStep2Nav" class="d-none d-flex flex-wrap justify-content-between gap-2 mt-3 pt-3 border-top">
                    <button type="button" id="btnWizardStep2Back" class="btn btn-outline-secondary btn-sm arsip-touch-btn px-3">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>
                        <span class="d-sm-none">Kembali</span>
                        <span class="d-none d-sm-inline">Kembali ke Identitas</span>
                    </button>
                    <button type="button" id="btnWizardStep2Next" class="btn btn-primary btn-sm arsip-touch-btn px-3">
                        <span class="d-sm-none">Lanjut: Periksa</span>
                        <span class="d-none d-sm-inline">Lanjut ke Periksa &amp; Simpan</span>
                        <i class="bi bi-arrow-right ms-1" aria-hidden="true"></i>
                    </button>
                </div>
            </section>

            {{-- TAHAP 3: Periksa & Simpan (hanya tampil saat wizard JS aktif di tahap 3) --}}
            <section id="wizardStep3" class="mb-3 d-none" aria-labelledby="wizardStep3Heading">
                <h6 id="wizardStep3Heading" data-wizard-heading="3" tabindex="-1" class="fw-bold text-navy mb-2 pb-2 border-bottom">
                    <span class="badge bg-primary rounded-pill me-2">3</span>Periksa Ringkasan &amp; Simpan
                </h6>
                <p class="small text-secondary mb-3">
                    Periksa kembali seluruh data sebelum menyimpan arsip. Gunakan tombol <strong>Ubah</strong> untuk memperbaiki bagian tertentu tanpa menghapus isian maupun pilihan berkas.
                </p>

                <div id="wizardReviewContent" class="row g-3" aria-live="polite"></div>

                <div id="wizardStep3Nav" class="d-none mt-3 pt-3 border-top d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <button type="button" id="btnWizardStep3Back" class="btn btn-outline-secondary btn-sm arsip-touch-btn px-3">
                        <i class="bi bi-arrow-left me-1" aria-hidden="true"></i>Kembali ke Penyimpanan &amp; Akses
                    </button>
                </div>
            </section>

            {{-- Aksi Akhir: selalu tampil tanpa JS; saat wizard aktif hanya tampil di Tahap 3 --}}
            <div id="wizardFinalActions" class="d-flex flex-wrap align-items-center gap-2 pt-2">
                <button id="archiveRegisterSubmitBtn" type="submit" class="btn btn-primary btn-sm arsip-touch-btn px-3">
                    <i class="bi bi-check2-circle me-1" aria-hidden="true"></i>Daftarkan Arsip
                </button>
                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-outline-secondary btn-sm arsip-touch-btn px-3">Kembali ke Katalog</a>
            </div>
        </form>

        <details class="card border-0 shadow-sm rounded-4 p-3 mt-3 arsip-help-details">
            <summary class="small fw-semibold text-secondary">
                <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Contoh isian, hak akses &amp; langkah setelah simpan</span>
            </summary>
            <ul class="small text-secondary mb-0 ps-3 mt-2">
                <li><strong>Contoh isian:</strong> Nomor Dokumen <code>090/123/BPKAD/2026</code>, Perihal <em>Surat Tugas Pemeriksaan Aset Triwulan I</em>, Tahun <code>2026</code>.</li>
                <li><strong>Tingkat akses:</strong> pilih <em>Internal</em> untuk dokumen kerja unit biasa; dokumen <em>Terbatas/Rahasia</em> memerlukan pemberian izin eksplisit agar dapat dibuka petugas lain.</li>
                <li><strong>Perbaikan galat:</strong> bila validasi gagal, kolom yang perlu diperbaiki akan ditandai merah tanpa menghapus isian teks Anda; pilih ulang berkas scan bila diperlukan.</li>
                <li><strong>Setelah disimpan:</strong> nomor register dibuat otomatis dan dokumen langsung terbuka di halaman detail (khusus dokumen sensitif tanpa izin awal akan diarahkan ke daftar izin atau katalog).</li>
            </ul>
        </details>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('archiveRegisterForm');
    if (!form) return;

    const currentUnitId = Number(form.dataset.unitId || '0');
    const currentUnitLabel = form.dataset.unitLabel || '';
    const refreshUrl = form.dataset.refreshUrl || '';
    const initialErrorStep = Number(form.dataset.initialErrorStep || '0');
    const schemas = @json($schemasByType);
    let roomsData = @json($roomsPayload ?? []);
    let boxesData = @json($boxesPayload ?? []);

    const typeSelect = document.getElementById('archiveTypeSelect');
    const mediumSelect = document.getElementById('archiveMediumSelect');
    const nomorInput = document.getElementById('archiveNomorDokumen');
    const tahunInput = document.getElementById('archiveTahunDokumen');
    const namaInput = document.getElementById('archiveNamaDokumen');
    const metaContainer = document.getElementById('dynamicMetadataFields');

    const physicalSection = document.getElementById('archivePhysicalStorageSection');
    const electronicNotice = document.getElementById('archiveElectronicNotice');
    const filterDetails = document.getElementById('archiveLocationFilterDetails');
    const filterBar = document.getElementById('archiveLocationFilterBar');
    const filterRoom = document.getElementById('archiveFilterRoom');
    const filterRack = document.getElementById('archiveFilterRack');
    const filterShelf = document.getElementById('archiveFilterShelf');
    const resetFilterBtn = document.getElementById('btnResetLocationFilter');
    const refreshBtn = document.getElementById('btnRefreshBoxOptions');
    const refreshStatus = document.getElementById('archiveRefreshStatus');

    const boxGroup = document.getElementById('archiveBoxGroup');
    const folderGroup = document.getElementById('archiveFolderGroup');
    const boxSelect = document.getElementById('archiveBoxSelect');
    const folderSelect = document.getElementById('archiveFolderSelect');
    const boxReqMark = document.getElementById('archiveBoxReqMark');
    const emptyNotice = document.getElementById('archiveBoxEmptyNotice');
    const emptyText = document.getElementById('archiveBoxEmptyText');
    const emptyResetBtn = document.getElementById('btnEmptyResetFilter');
    const openBoxesLink = document.getElementById('linkOpenBoxesTab');
    const locationPreviewText = document.getElementById('archiveSelectedLocationText');
    const lostFolderGate = document.getElementById('archiveLostFolderGate');
    const confirmWithoutLostFolder = document.getElementById('confirmContinueWithoutLostFolder');

    const fileInput = document.getElementById('archivePrimaryFile');
    const fileReqMark = document.getElementById('archiveFileReqMark');
    const fileOptLabel = document.getElementById('archiveFileOptLabel');
    const accessSelect = document.getElementById('archiveAccessLevel');
    const sensitiveNotice = document.getElementById('archiveSensitiveNotice');
    const sensitiveNoticeText = document.getElementById('archiveSensitiveNoticeText');
    const submitBtn = document.getElementById('archiveRegisterSubmitBtn');

    // Elemen Wizard P3B
    const wizardStepper = document.getElementById('archiveWizardStepper');
    const wizardClientErrorSummary = document.getElementById('wizardClientErrorSummary');
    const wizardClientErrorList = document.getElementById('wizardClientErrorList');
    const stepSections = {
        1: document.getElementById('wizardStep1'),
        2: document.getElementById('wizardStep2'),
        3: document.getElementById('wizardStep3'),
    };
    const stepButtons = {
        1: document.getElementById('wizardStepBtn1'),
        2: document.getElementById('wizardStepBtn2'),
        3: document.getElementById('wizardStepBtn3'),
    };
    const step1Nav = document.getElementById('wizardStep1Nav');
    const step2Nav = document.getElementById('wizardStep2Nav');
    const step3Nav = document.getElementById('wizardStep3Nav');
    const finalActions = document.getElementById('wizardFinalActions');
    const reviewContent = document.getElementById('wizardReviewContent');
    const btnStep1Next = document.getElementById('btnWizardStep1Next');
    const btnStep2Back = document.getElementById('btnWizardStep2Back');
    const btnStep2Next = document.getElementById('btnWizardStep2Next');
    const btnStep3Back = document.getElementById('btnWizardStep3Back');

    if (filterDetails) filterDetails.classList.remove('d-none');
    if (filterBar) filterBar.classList.remove('d-none');

    let wizardActive = false;
    let currentStep = 1;
    let lastClientErrors = [];
    let confirmedTypeId = typeSelect ? String(typeSelect.value) : '';
    let isDirty = false;
    let isSubmitting = false;
    let isLocationRefreshInFlight = false;
    let refreshSeq = 0;
    let refreshController = null;
    let requiresLostFolderDecision = false;
    let pendingLostFolderBoxId = '';
    let pendingLostFolderId = '';

    const isRelevantRefreshPending = function () {
        const mediumVal = mediumSelect ? String(mediumSelect.value || 'fisik') : 'fisik';
        return isLocationRefreshInFlight && mediumVal !== 'elektronik';
    };

    const notifyRefreshPending = function () {
        if (!refreshStatus) return;
        refreshStatus.classList.remove('d-none', 'text-danger', 'text-success');
        refreshStatus.classList.add('text-warning-emphasis');
        refreshStatus.setAttribute('role', 'alert');
        refreshStatus.textContent = 'Sedang memuat ulang daftar lokasi dan box. Tunggu pembaruan selesai sebelum meninjau atau menyimpan.';
    };

    const fallbackToFullForm = function () {
        wizardActive = false;
        form.removeAttribute('data-wizard-active');
        if (wizardStepper) wizardStepper.classList.add('d-none');
        if (step1Nav) step1Nav.classList.add('d-none');
        if (step2Nav) step2Nav.classList.add('d-none');
        if (step3Nav) step3Nav.classList.add('d-none');
        if (stepSections[1]) stepSections[1].classList.remove('d-none');
        if (stepSections[2]) stepSections[2].classList.remove('d-none');
        if (stepSections[3]) stepSections[3].classList.add('d-none');
        if (finalActions) finalActions.classList.remove('d-none');
    };

    const formatFileSize = function (bytes) {
        if (!bytes || bytes < 1024) return (bytes || 0) + ' B';
        if (bytes < 1024 * 1024) return Math.round(bytes / 1024) + ' KB';
        return (bytes / (1024 * 1024)).toFixed(1) + ' MB';
    };

    const clearLostFolderGate = function () {
        requiresLostFolderDecision = false;
        pendingLostFolderBoxId = '';
        pendingLostFolderId = '';
        if (lostFolderGate) lostFolderGate.classList.add('d-none');
        if (confirmWithoutLostFolder) confirmWithoutLostFolder.checked = false;
    };

    const showLostFolderGate = function (boxId, folderId, preserveCheckState) {
        requiresLostFolderDecision = true;
        pendingLostFolderBoxId = String(boxId || '');
        pendingLostFolderId = String(folderId || '');
        if (lostFolderGate) lostFolderGate.classList.remove('d-none');
        if (confirmWithoutLostFolder && !preserveCheckState) {
            confirmWithoutLostFolder.checked = false;
        }
    };

    const abortPendingRefresh = function () {
        refreshSeq += 1;
        isLocationRefreshInFlight = false;
        if (refreshController) {
            try {
                refreshController.abort();
            } catch (e) {
                // Abaikan galat abort
            }
            refreshController = null;
        }
    };

    const getRoomsMap = function () {
        const map = new Map();
        roomsData.forEach(function (room) {
            map.set(String(room.id), room);
        });
        return map;
    };

    const getRacksMap = function () {
        const map = new Map();
        roomsData.forEach(function (room) {
            (room.racks || []).forEach(function (rack) {
                map.set(String(rack.id), Object.assign({}, rack, { room_kode: room.kode }));
            });
        });
        return map;
    };

    const findBoxById = function (boxId) {
        if (!boxId) return null;
        return boxesData.find(function (b) {
            return String(b.id) === String(boxId);
        }) || null;
    };

    const populateRoomFilter = function (preferredRoomId) {
        if (!filterRoom) return;
        const current = preferredRoomId !== undefined ? String(preferredRoomId) : filterRoom.value;
        filterRoom.innerHTML = '';

        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = 'Semua lokasi';
        filterRoom.appendChild(allOpt);

        const unplacedOpt = document.createElement('option');
        unplacedOpt.value = '__unplaced__';
        unplacedOpt.textContent = 'Belum ditempatkan';
        filterRoom.appendChild(unplacedOpt);

        roomsData.forEach(function (room) {
            const opt = document.createElement('option');
            opt.value = String(room.id);
            opt.textContent = room.kode + ' — ' + room.nama;
            filterRoom.appendChild(opt);
        });

        filterRoom.value = Array.from(filterRoom.options).some(function (o) { return o.value === current; }) ? current : '';
    };

    const populateRackFilter = function (roomVal, preferredRackId) {
        if (!filterRack) return;
        const current = preferredRackId !== undefined ? String(preferredRackId) : filterRack.value;
        filterRack.innerHTML = '';

        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = roomVal === '__unplaced__' ? 'Tidak berlaku' : 'Semua rak';
        filterRack.appendChild(allOpt);

        if (roomVal === '__unplaced__') {
            filterRack.disabled = true;
            populateShelfFilter('', '');
            return;
        }

        const roomsMap = getRoomsMap();
        const racks = roomVal && roomsMap.has(String(roomVal))
            ? (roomsMap.get(String(roomVal)).racks || [])
            : roomsData.reduce(function (acc, room) {
                (room.racks || []).forEach(function (rack) {
                    acc.push(Object.assign({}, rack, { room_kode: room.kode }));
                });
                return acc;
            }, []);

        racks.forEach(function (rack) {
            const opt = document.createElement('option');
            opt.value = String(rack.id);
            opt.textContent = roomVal ? (rack.kode + ' (' + rack.levels + ' tingkat)') : (rack.room_kode + ' / ' + rack.kode);
            filterRack.appendChild(opt);
        });

        filterRack.disabled = (mediumSelect && mediumSelect.value === 'elektronik');
        filterRack.value = Array.from(filterRack.options).some(function (o) { return o.value === current; }) ? current : '';
        populateShelfFilter(filterRack.value, filterShelf ? filterShelf.value : '');
    };

    const populateShelfFilter = function (rackVal, preferredShelf) {
        if (!filterShelf) return;
        const current = preferredShelf !== undefined ? String(preferredShelf) : filterShelf.value;
        filterShelf.innerHTML = '';

        const allOpt = document.createElement('option');
        allOpt.value = '';
        allOpt.textContent = 'Semua tingkat';
        filterShelf.appendChild(allOpt);

        const racksMap = getRacksMap();
        const rack = rackVal ? racksMap.get(String(rackVal)) : null;

        if (!rack || (mediumSelect && mediumSelect.value === 'elektronik')) {
            filterShelf.disabled = true;
            return;
        }

        for (let i = 1; i <= Number(rack.levels || 0); i++) {
            const opt = document.createElement('option');
            opt.value = String(i);
            opt.textContent = 'Tingkat ' + i;
            filterShelf.appendChild(opt);
        }

        filterShelf.disabled = false;
        filterShelf.value = Array.from(filterShelf.options).some(function (o) { return o.value === current; }) ? current : '';
    };

    const updateLocationPreview = function () {
        if (!locationPreviewText) return;
        const box = findBoxById(boxSelect ? boxSelect.value : '');
        if (!box) {
            locationPreviewText.textContent = 'Belum memilih box fisik';
            return;
        }
        let text = box.location_path;
        if (folderSelect && folderSelect.value) {
            const folder = (box.folders || []).find(function (f) {
                return String(f.id) === String(folderSelect.value);
            });
            if (folder) {
                text += ' → ' + folder.kode;
            }
        }
        locationPreviewText.textContent = text;
    };

    const rebuildFolders = function (boxId, preferredFolderId) {
        if (!folderSelect) return;
        const box = findBoxById(boxId);
        const list = box ? (box.folders || []) : [];
        folderSelect.innerHTML = '';
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Tanpa Map --';
        folderSelect.appendChild(defaultOpt);

        let matched = false;
        list.forEach(function (item) {
            const o = document.createElement('option');
            o.value = String(item.id);
            o.textContent = item.label;
            if (preferredFolderId && String(item.id) === String(preferredFolderId)) {
                o.selected = true;
                matched = true;
            }
            folderSelect.appendChild(o);
        });

        if (!matched) {
            folderSelect.value = '';
        }
        updateLocationPreview();
    };

    const rebuildBoxes = function (preferredBoxId, preferredFolderId) {
        if (!boxSelect) return;
        const selectedType = String(confirmedTypeId || '');
        const roomVal = filterRoom ? String(filterRoom.value) : '';
        const rackVal = filterRack ? String(filterRack.value) : '';
        const shelfVal = filterShelf ? String(filterShelf.value) : '';
        const hasLocationFilter = roomVal !== '' || rackVal !== '' || shelfVal !== '';

        const typeBoxes = selectedType
            ? boxesData.filter(function (b) { return String(b.archive_type_id) === selectedType; })
            : [];

        const filteredBoxes = typeBoxes.filter(function (b) {
            if (roomVal === '__unplaced__') {
                return !b.has_verified_rack;
            }
            if (roomVal !== '' && String(b.room_id || '') !== roomVal) {
                return false;
            }
            if (rackVal !== '' && String(b.rack_id || '') !== rackVal) {
                return false;
            }
            if (shelfVal !== '' && String(b.shelf_no || '') !== shelfVal) {
                return false;
            }
            return true;
        });

        const keepBoxId = preferredBoxId !== undefined ? String(preferredBoxId) : String(boxSelect.value || '');
        boxSelect.innerHTML = '';

        const placeholder = document.createElement('option');
        placeholder.value = '';
        placeholder.textContent = selectedType ? '-- Pilih Box Fisik --' : '-- Pilih Jenis Arsip terlebih dahulu --';
        boxSelect.appendChild(placeholder);

        let matchedBox = null;
        filteredBoxes.forEach(function (box) {
            const opt = document.createElement('option');
            opt.value = String(box.id);
            opt.textContent = box.option_label;
            if (keepBoxId && String(box.id) === keepBoxId) {
                opt.selected = true;
                matchedBox = box;
            }
            boxSelect.appendChild(opt);
        });

        if (!matchedBox) {
            boxSelect.value = '';
            clearLostFolderGate();
            rebuildFolders('', '');
        } else {
            if (requiresLostFolderDecision && String(matchedBox.id) !== pendingLostFolderBoxId) {
                clearLostFolderGate();
            }
            const keepFolder = preferredFolderId !== undefined ? preferredFolderId : (folderSelect ? folderSelect.value : '');
            rebuildFolders(String(matchedBox.id), keepFolder);
        }

        if (emptyNotice && emptyText) {
            const isElektronik = mediumSelect && mediumSelect.value === 'elektronik';
            if (isElektronik || !selectedType || filteredBoxes.length > 0) {
                emptyNotice.classList.add('d-none');
            } else if (typeBoxes.length === 0) {
                emptyNotice.classList.remove('d-none');
                emptyText.textContent = 'Jenis arsip ini belum memiliki box aktif pada unit aktif. Tambahkan box terlebih dahulu di menu Lokasi & Box.';
                if (emptyResetBtn) emptyResetBtn.classList.add('d-none');
                if (openBoxesLink) openBoxesLink.classList.remove('d-none');
            } else if (hasLocationFilter) {
                emptyNotice.classList.remove('d-none');
                emptyText.textContent = 'Tidak ada box untuk jenis arsip ini pada filter lokasi yang dipilih.';
                if (emptyResetBtn) emptyResetBtn.classList.remove('d-none');
                if (openBoxesLink) openBoxesLink.classList.add('d-none');
            } else {
                emptyNotice.classList.add('d-none');
            }
        }

        updateLocationPreview();
    };

    const syncSensitiveNotice = function () {
        if (!accessSelect || !sensitiveNotice || !sensitiveNoticeText) return;
        const lvl = String(accessSelect.value || 'internal');
        if (lvl === 'internal') {
            sensitiveNotice.classList.add('d-none');
            sensitiveNoticeText.textContent = '';
            return;
        }
        sensitiveNotice.classList.remove('d-none');
        if (lvl === 'terbatas') {
            sensitiveNoticeText.textContent = 'Dokumen berstatus TERBATAS dapat memerlukan izin terpisah untuk membuka detail, membaca berkas, mengunduh, mengubah, atau meminjam sesuai kebijakan unit.';
        } else {
            sensitiveNoticeText.textContent = 'Dokumen berstatus ' + lvl.toUpperCase().replace('_', ' ') + ' memerlukan izin eksplisit terpisah yang dikelola khusus oleh Superadmin sebelum detail dapat dibuka.';
        }
    };

    const syncMediumRules = function () {
        if (!mediumSelect) return;
        const medium = mediumSelect.value;
        const isElektronik = medium === 'elektronik';
        const needsFile = medium === 'elektronik' || medium === 'keduanya';

        if (physicalSection) physicalSection.classList.toggle('d-none', isElektronik);
        if (electronicNotice) electronicNotice.classList.toggle('d-none', !isElektronik);
        if (boxGroup) boxGroup.classList.toggle('d-none', isElektronik);
        if (folderGroup) folderGroup.classList.toggle('d-none', isElektronik);
        if (boxReqMark) boxReqMark.classList.toggle('d-none', isElektronik);

        [filterRoom, filterRack, filterShelf, resetFilterBtn, refreshBtn].forEach(function (el) {
            if (!el) return;
            if (isElektronik) {
                el.disabled = true;
            }
        });

        if (boxSelect) {
            boxSelect.disabled = isElektronik;
            boxSelect.required = !isElektronik;
            if (isElektronik) {
                boxSelect.value = '';
            }
        }
        if (folderSelect) {
            folderSelect.disabled = isElektronik;
            if (isElektronik) {
                rebuildFolders('', '');
            }
        }

        if (isElektronik) {
            abortPendingRefresh();
            clearLostFolderGate();
            if (refreshStatus) refreshStatus.classList.add('d-none');
        }

        if (!isElektronik) {
            if (filterRoom) filterRoom.disabled = false;
            if (resetFilterBtn) resetFilterBtn.disabled = false;
            if (refreshBtn) refreshBtn.disabled = false;
            populateRackFilter(filterRoom ? filterRoom.value : '', filterRack ? filterRack.value : '');
            const initBox = boxSelect ? (boxSelect.value || boxSelect.dataset.initialBox || '') : '';
            const initFolder = folderSelect ? (folderSelect.value || folderSelect.dataset.initialFolder || '') : '';
            if (boxSelect) boxSelect.dataset.initialBox = '';
            if (folderSelect) folderSelect.dataset.initialFolder = '';
            rebuildBoxes(initBox, initFolder);
        } else if (emptyNotice) {
            emptyNotice.classList.add('d-none');
        }

        if (fileInput) {
            fileInput.required = needsFile;
        }
        if (fileReqMark) fileReqMark.classList.toggle('d-none', !needsFile);
        if (fileOptLabel) fileOptLabel.classList.toggle('d-none', needsFile);
    };

    const hasFilledMetadata = function () {
        if (!metaContainer) return false;
        const inputs = metaContainer.querySelectorAll('input, textarea, select');
        for (let i = 0; i < inputs.length; i++) {
            const el = inputs[i];
            if (el.type === 'hidden') continue;
            if (el.type === 'checkbox') {
                if (el.checked) return true;
            } else if ((el.value || '').trim() !== '') {
                return true;
            }
        }
        return false;
    };

    const renderMetadataFields = function (typeId) {
        if (!metaContainer) return;
        const fields = schemas[typeId] || [];
        metaContainer.innerHTML = '';
        fields.forEach(function (f) {
            if (!f || !f.name) return;
            const col = document.createElement('div');
            col.className = 'col-12 col-md-6';
            const fId = 'meta-field-' + String(f.name).replace(/[^a-zA-Z0-9_-]/g, '-');
            const label = document.createElement('label');
            label.className = 'form-label small fw-semibold';
            label.setAttribute('for', fId);
            label.textContent = f.label || f.name;
            if (f.required) {
                const reqSpan = document.createElement('span');
                reqSpan.className = 'text-danger ms-1';
                reqSpan.textContent = '*';
                label.appendChild(reqSpan);
            }
            col.appendChild(label);

            if (f.type === 'checkbox') {
                const wrap = document.createElement('div');
                wrap.className = 'form-check mt-1';
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'metadata[' + f.name + ']';
                hidden.value = '0';
                const chk = document.createElement('input');
                chk.id = fId;
                chk.type = 'checkbox';
                chk.name = 'metadata[' + f.name + ']';
                chk.value = '1';
                chk.className = 'form-check-input';
                const chkLbl = document.createElement('label');
                chkLbl.setAttribute('for', fId);
                chkLbl.className = 'form-check-label small';
                chkLbl.textContent = 'Ya';
                wrap.appendChild(hidden);
                wrap.appendChild(chk);
                wrap.appendChild(chkLbl);
                col.appendChild(wrap);
            } else {
                let input;
                if (f.type === 'textarea') {
                    input = document.createElement('textarea');
                    input.rows = 2;
                    input.className = 'form-control form-control-sm';
                } else if (f.type === 'select') {
                    input = document.createElement('select');
                    input.className = 'form-select form-select-sm';
                    const emptyOpt = document.createElement('option');
                    emptyOpt.value = '';
                    emptyOpt.textContent = '-- Pilih ' + (f.label || f.name) + ' --';
                    input.appendChild(emptyOpt);
                    (f.options || []).forEach(function (opt) {
                        const o = document.createElement('option');
                        o.value = opt;
                        o.textContent = opt;
                        input.appendChild(o);
                    });
                } else {
                    input = document.createElement('input');
                    input.type = (f.type === 'number' || f.type === 'date') ? f.type : 'text';
                    input.className = 'form-control form-control-sm';
                }
                input.id = fId;
                input.name = 'metadata[' + f.name + ']';
                if (f.required) input.required = true;
                col.appendChild(input);
            }
            metaContainer.appendChild(col);
        });
    };

    // Validasi sisi klien selaras dengan RegisterArchiveItemRequest & ArchiveRegistrationService
    const clearClientErrors = function () {
        lastClientErrors = [];
        if (wizardClientErrorSummary) wizardClientErrorSummary.classList.add('d-none');
        if (wizardClientErrorList) wizardClientErrorList.innerHTML = '';
        form.querySelectorAll('[data-wizard-invalid="1"]').forEach(function (el) {
            el.classList.remove('is-invalid');
            el.removeAttribute('aria-invalid');
            el.removeAttribute('data-wizard-invalid');
        });
        updateWizardUI();
    };

    const validateStep = function (stepNum) {
        const errs = [];
        if (stepNum === 1) {
            if (!typeSelect || !String(typeSelect.value || '').trim()) {
                errs.push({ step: 1, el: typeSelect, message: 'Jenis arsip wajib dipilih.' });
            }
            const mediumVal = mediumSelect ? String(mediumSelect.value || '') : '';
            if (['fisik', 'elektronik', 'keduanya'].indexOf(mediumVal) === -1) {
                errs.push({ step: 1, el: mediumSelect, message: 'Bentuk dokumen wajib dipilih.' });
            }
            const nomorVal = nomorInput ? String(nomorInput.value || '').trim() : '';
            if (!nomorVal) {
                errs.push({ step: 1, el: nomorInput, message: 'Nomor dokumen wajib diisi.' });
            } else if (nomorVal.length > 150) {
                errs.push({ step: 1, el: nomorInput, message: 'Nomor dokumen maksimal 150 karakter.' });
            }
            const tahunRaw = tahunInput ? String(tahunInput.value || '').trim() : '';
            if (tahunRaw !== '') {
                const yr = Number(tahunRaw);
                if (!Number.isInteger(yr) || yr < 1900 || yr > 2100) {
                    errs.push({ step: 1, el: tahunInput, message: 'Tahun dokumen harus berupa angka antara 1900 hingga 2100.' });
                }
            }
            const namaVal = namaInput ? String(namaInput.value || '').trim() : '';
            if (!namaVal) {
                errs.push({ step: 1, el: namaInput, message: 'Nama / perihal dokumen wajib diisi.' });
            } else if (namaVal.length > 255) {
                errs.push({ step: 1, el: namaInput, message: 'Nama / perihal dokumen maksimal 255 karakter.' });
            }

            // Validasi metadata dinamis sesuai skema jenis aktif (mirror ArchiveRegistrationService)
            const fields = schemas[confirmedTypeId] || [];
            fields.forEach(function (f) {
                if (!f || !f.name) return;
                const fId = 'meta-field-' + String(f.name).replace(/[^a-zA-Z0-9_-]/g, '-');
                const inputEl = document.getElementById(fId);
                if (!inputEl) return;
                const fType = String(f.type || 'text');
                const fLabel = String(f.label || f.name);
                if (fType === 'checkbox') return;

                const val = String(inputEl.value || '').trim();
                if (f.required && val === '') {
                    errs.push({ step: 1, el: inputEl, message: "Kolom '" + fLabel + "' wajib diisi." });
                    return;
                }
                if (val !== '') {
                    if (fType === 'number' && Number.isNaN(Number(val))) {
                        errs.push({ step: 1, el: inputEl, message: "Kolom '" + fLabel + "' harus berupa angka." });
                    } else if (val.length > 2000) {
                        errs.push({ step: 1, el: inputEl, message: "Panjang nilai '" + fLabel + "' melebihi 2000 karakter." });
                    }
                }
            });
        } else if (stepNum === 2) {
            const mediumVal = mediumSelect ? String(mediumSelect.value || 'fisik') : 'fisik';
            if (mediumVal !== 'elektronik') {
                const boxVal = boxSelect ? String(boxSelect.value || '') : '';
                if (!boxVal) {
                    errs.push({
                        step: 2,
                        el: boxSelect,
                        message: mediumVal === 'keduanya'
                            ? 'Dokumen fisik dan digital wajib ditempatkan pada box arsip.'
                            : 'Dokumen fisik wajib ditempatkan pada box arsip.',
                    });
                } else {
                    const boxObj = findBoxById(boxVal);
                    if (!boxObj || String(boxObj.archive_type_id) !== String(confirmedTypeId)) {
                        errs.push({ step: 2, el: boxSelect, message: 'Box tidak valid atau berbeda jenis dengan jenis arsip terpilih.' });
                    }
                }
                if (requiresLostFolderDecision && confirmWithoutLostFolder && !confirmWithoutLostFolder.checked) {
                    errs.push({
                        step: 2,
                        el: confirmWithoutLostFolder,
                        message: 'Map yang sebelumnya dipilih tidak lagi tersedia. Pilih map lain atau centang konfirmasi lanjut tanpa map.',
                    });
                }
            }
            if (mediumVal === 'elektronik' || mediumVal === 'keduanya') {
                const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;
                if (!hasFile) {
                    errs.push({
                        step: 2,
                        el: fileInput,
                        message: mediumVal === 'elektronik'
                            ? 'Dokumen elektronik wajib mengunggah berkas digital utama.'
                            : 'Dokumen fisik dan digital wajib mengunggah berkas digital utama.',
                    });
                }
            }
        }
        return errs;
    };

    const validateAllSteps = function () {
        return validateStep(1).concat(validateStep(2));
    };

    const showClientErrors = function (errs, focusFirst) {
        clearClientErrors();
        lastClientErrors = errs || [];
        if (lastClientErrors.length === 0) return;

        if (wizardActive) {
            goToStep(lastClientErrors[0].step || 1, false);
        }

        if (wizardClientErrorSummary && wizardClientErrorList) {
            wizardClientErrorList.innerHTML = '';
            lastClientErrors.forEach(function (err) {
                const li = document.createElement('li');
                if (err.el && err.el.id) {
                    const a = document.createElement('a');
                    a.href = '#' + err.el.id;
                    a.className = 'text-reset fw-semibold';
                    a.textContent = err.message;
                    a.addEventListener('click', function (ev) {
                        ev.preventDefault();
                        if (wizardActive && err.step) goToStep(err.step, false);
                        if (err.el && typeof err.el.focus === 'function') err.el.focus();
                    });
                    li.appendChild(a);
                } else {
                    li.textContent = err.message;
                }
                wizardClientErrorList.appendChild(li);
            });
            wizardClientErrorSummary.classList.remove('d-none');
        }

        lastClientErrors.forEach(function (err) {
            if (err.el) {
                err.el.classList.add('is-invalid');
                err.el.setAttribute('aria-invalid', 'true');
                err.el.setAttribute('data-wizard-invalid', '1');
            }
        });

        updateWizardUI();

        if (focusFirst && lastClientErrors[0] && lastClientErrors[0].el) {
            const target = lastClientErrors[0].el;
            target.focus();
            if (typeof target.scrollIntoView === 'function') {
                target.scrollIntoView({ behavior: 'smooth', block: 'center' });
            }
        }
    };

    // Bangun ringkasan Tahap 3 dengan textContent saja (aman dari XSS)
    const renderReviewSummary = function () {
        if (!reviewContent) return;
        reviewContent.innerHTML = '';

        const makeCard = function (title, rows, editStep) {
            const col = document.createElement('div');
            col.className = 'col-12 col-lg-6';
            const card = document.createElement('div');
            card.className = 'border rounded-4 p-3 bg-body-tertiary h-100';

            const head = document.createElement('div');
            head.className = 'd-flex justify-content-between align-items-center gap-2 mb-2 pb-2 border-bottom';
            const h = document.createElement('h6');
            h.className = 'fw-bold text-navy mb-0 small';
            h.textContent = title;
            head.appendChild(h);

            const editBtn = document.createElement('button');
            editBtn.type = 'button';
            editBtn.className = 'btn btn-outline-primary btn-sm';
            editBtn.setAttribute('data-wizard-edit-step', String(editStep));
            editBtn.textContent = 'Ubah';
            editBtn.addEventListener('click', function () {
                goToStep(editStep, true);
            });
            head.appendChild(editBtn);
            card.appendChild(head);

            const dl = document.createElement('dl');
            dl.className = 'arsip-review-dl';
            rows.forEach(function (r) {
                const row = document.createElement('div');
                row.className = 'arsip-review-row';
                const dt = document.createElement('dt');
                dt.textContent = r.k;
                const dd = document.createElement('dd');
                dd.textContent = r.v;
                if (r.mono) dd.className = 'font-monospace';
                row.appendChild(dt);
                row.appendChild(dd);
                dl.appendChild(row);
            });
            card.appendChild(dl);
            col.appendChild(card);
            return col;
        };

        const selectedTypeText = typeSelect && typeSelect.selectedIndex >= 0 && typeSelect.value
            ? typeSelect.options[typeSelect.selectedIndex].textContent.trim()
            : 'Belum dipilih';
        const selectedMediumText = mediumSelect && mediumSelect.selectedIndex >= 0
            ? mediumSelect.options[mediumSelect.selectedIndex].textContent.trim()
            : '—';

        const step1Rows = [
            { k: 'Unit Pengelola', v: currentUnitLabel || '-' },
            { k: 'Jenis Arsip', v: selectedTypeText },
            { k: 'Bentuk Dokumen', v: selectedMediumText },
            { k: 'Nomor Dokumen', v: (nomorInput && nomorInput.value.trim()) ? nomorInput.value.trim() : 'Belum diisi', mono: true },
            { k: 'Tahun Dokumen', v: (tahunInput && tahunInput.value.trim()) ? tahunInput.value.trim() : '—' },
            { k: 'Nama / Perihal Dokumen', v: (namaInput && namaInput.value.trim()) ? namaInput.value.trim() : 'Belum diisi' },
        ];

        const fields = schemas[confirmedTypeId] || [];
        fields.forEach(function (f) {
            if (!f || !f.name) return;
            const fId = 'meta-field-' + String(f.name).replace(/[^a-zA-Z0-9_-]/g, '-');
            const inputEl = document.getElementById(fId);
            let displayVal = '—';
            if (inputEl) {
                if (f.type === 'checkbox') {
                    displayVal = inputEl.checked ? 'Ya' : 'Tidak';
                } else if (String(inputEl.value || '').trim() !== '') {
                    displayVal = String(inputEl.value).trim();
                }
            }
            step1Rows.push({ k: String(f.label || f.name), v: displayVal });
        });

        const mediumVal = mediumSelect ? String(mediumSelect.value || 'fisik') : 'fisik';
        const step2Rows = [];
        if (mediumVal === 'elektronik') {
            step2Rows.push({ k: 'Penyimpanan Fisik', v: 'Tidak menggunakan box (bentuk Elektronik)' });
        } else {
            const boxObj = findBoxById(boxSelect ? boxSelect.value : '');
            step2Rows.push({
                k: 'Box Fisik',
                v: boxObj ? (boxObj.nomor_box + ' · ' + boxObj.location_short) : 'Belum dipilih',
            });
            let folderLabel = 'Tanpa map';
            if (boxObj && folderSelect && folderSelect.value) {
                const foundFolder = (boxObj.folders || []).find(function (fl) {
                    return String(fl.id) === String(folderSelect.value);
                });
                if (foundFolder) folderLabel = foundFolder.label;
            }
            step2Rows.push({ k: 'Map / Folder', v: folderLabel });
            step2Rows.push({
                k: 'Jalur Lokasi',
                v: locationPreviewText ? locationPreviewText.textContent.trim() : 'Belum memilih box fisik',
                mono: true,
            });
        }

        const pickedFile = fileInput && fileInput.files && fileInput.files[0] ? fileInput.files[0] : null;
        const needsFile = mediumVal === 'elektronik' || mediumVal === 'keduanya';
        step2Rows.push({
            k: 'Berkas Digital Utama',
            v: pickedFile
                ? (pickedFile.name + ' (' + formatFileSize(pickedFile.size) + ')')
                : (needsFile ? 'Belum dipilih (wajib)' : 'Tidak dilampirkan (opsional)'),
        });

        const accessVal = accessSelect ? String(accessSelect.value || 'internal') : 'internal';
        const accessText = accessSelect && accessSelect.selectedIndex >= 0
            ? accessSelect.options[accessSelect.selectedIndex].textContent.trim()
            : accessVal.toUpperCase();
        step2Rows.push({ k: 'Tingkat Akses', v: accessText });

        reviewContent.appendChild(makeCard('1. Identitas & Informasi Khusus', step1Rows, 1));
        reviewContent.appendChild(makeCard('2. Penyimpanan & Akses', step2Rows, 2));

        if (accessVal !== 'internal') {
            const warnCol = document.createElement('div');
            warnCol.className = 'col-12';
            const warnBox = document.createElement('div');
            warnBox.className = 'border border-warning-subtle bg-warning-subtle text-warning-emphasis rounded-3 p-2 px-3 small';
            const warnTitle = document.createElement('div');
            warnTitle.className = 'fw-semibold mb-1';
            warnTitle.textContent = 'Perhatian Dokumen Sensitif (' + accessText + ')';
            const warnBody = document.createElement('div');
            warnBody.textContent = sensitiveNoticeText ? sensitiveNoticeText.textContent : 'Hak membuka detail dokumen sensitif dapat memerlukan izin terpisah.';
            warnBox.appendChild(warnTitle);
            warnBox.appendChild(warnBody);
            warnCol.appendChild(warnBox);
            reviewContent.appendChild(warnCol);
        }
    };

    const updateWizardUI = function () {
        if (!wizardActive) return;
        const errorSteps = new Set(lastClientErrors.map(function (e) { return e.step; }));

        [1, 2, 3].forEach(function (s) {
            if (stepSections[s]) {
                stepSections[s].classList.toggle('d-none', currentStep !== s);
            }
            const btn = stepButtons[s];
            if (!btn) return;
            if (currentStep === s) {
                btn.setAttribute('aria-current', 'step');
            } else {
                btn.removeAttribute('aria-current');
            }
            if (errorSteps.has(s)) {
                btn.setAttribute('data-step-state', 'error');
            } else if (s < currentStep) {
                btn.setAttribute('data-step-state', 'done');
            } else {
                btn.removeAttribute('data-step-state');
            }
        });

        if (finalActions) {
            finalActions.classList.toggle('d-none', currentStep !== 3);
        }
    };

    const goToStep = function (stepNum, focusHeading) {
        if (!wizardActive || isSubmitting) return;
        currentStep = Math.max(1, Math.min(3, Number(stepNum) || 1));
        if (currentStep === 3) {
            renderReviewSummary();
        }
        updateWizardUI();
        if (focusHeading && stepSections[currentStep]) {
            const heading = stepSections[currentStep].querySelector('[data-wizard-heading]');
            if (heading && typeof heading.focus === 'function') {
                heading.focus();
            }
        }
    };

    const resetLocationFilters = function () {
        if (filterRoom) filterRoom.value = '';
        populateRackFilter('', '');
        populateShelfFilter('', '');
        rebuildBoxes(boxSelect ? boxSelect.value : '', folderSelect ? folderSelect.value : '');
    };

    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            const nextTypeId = String(this.value);
            const applyChange = function () {
                confirmedTypeId = nextTypeId;
                clearLostFolderGate();
                renderMetadataFields(nextTypeId);
                rebuildBoxes('', '');
            };
            const revertChange = function () {
                typeSelect.value = confirmedTypeId;
                updateLocationPreview();
            };

            if (hasFilledMetadata()) {
                if (window.Swal && typeof window.Swal.fire === 'function') {
                    window.Swal.fire({
                        title: 'Ganti Jenis Arsip?',
                        text: 'Isian metadata tambahan serta pilihan box/map yang tidak cocok akan dikosongkan. Isian umum dan berkas tetap dipertahankan.',
                        icon: 'warning',
                        showCancelButton: true,
                        confirmButtonText: 'Ya, Ganti Jenis',
                        cancelButtonText: 'Batal',
                        focusCancel: true,
                        reverseButtons: true,
                    }).then(function (result) {
                        if (result.isConfirmed) {
                            applyChange();
                        } else {
                            revertChange();
                        }
                    });
                } else if (window.confirm('Isian metadata tambahan serta pilihan box/map yang tidak cocok akan dikosongkan. Lanjutkan mengganti jenis arsip?')) {
                    applyChange();
                } else {
                    revertChange();
                }
            } else {
                applyChange();
            }
        });
    }

    if (mediumSelect) {
        mediumSelect.addEventListener('change', syncMediumRules);
    }

    if (accessSelect) {
        accessSelect.addEventListener('change', syncSensitiveNotice);
    }

    if (filterRoom) {
        filterRoom.addEventListener('change', function () {
            populateRackFilter(filterRoom.value, '');
            rebuildBoxes(boxSelect ? boxSelect.value : '', folderSelect ? folderSelect.value : '');
        });
    }

    if (filterRack) {
        filterRack.addEventListener('change', function () {
            populateShelfFilter(filterRack.value, '');
            rebuildBoxes(boxSelect ? boxSelect.value : '', folderSelect ? folderSelect.value : '');
        });
    }

    if (filterShelf) {
        filterShelf.addEventListener('change', function () {
            rebuildBoxes(boxSelect ? boxSelect.value : '', folderSelect ? folderSelect.value : '');
        });
    }

    if (resetFilterBtn) {
        resetFilterBtn.addEventListener('click', resetLocationFilters);
    }
    if (emptyResetBtn) {
        emptyResetBtn.addEventListener('click', resetLocationFilters);
    }

    if (refreshBtn && refreshUrl) {
        refreshBtn.addEventListener('click', function () {
            if (mediumSelect && mediumSelect.value === 'elektronik') return;

            abortPendingRefresh();
            const mySeq = refreshSeq;
            isLocationRefreshInFlight = true;
            refreshController = typeof AbortController !== 'undefined' ? new AbortController() : null;

            refreshBtn.disabled = true;
            if (refreshStatus) {
                refreshStatus.classList.remove('d-none', 'text-danger', 'text-success', 'text-warning-emphasis');
                refreshStatus.setAttribute('role', 'status');
                refreshStatus.textContent = 'Memuat ulang daftar lokasi dan box...';
            }

            fetch(refreshUrl, {
                method: 'GET',
                headers: {
                    'Accept': 'application/json',
                    'X-Archive-Unit-Id': String(currentUnitId),
                },
                credentials: 'same-origin',
                signal: refreshController ? refreshController.signal : undefined,
            })
                .then(function (resp) {
                    if (mySeq !== refreshSeq) return null;
                    if (!resp.ok) {
                        throw new Error('HTTP ' + resp.status);
                    }
                    return resp.json();
                })
                .then(function (payload) {
                    if (mySeq !== refreshSeq || payload === null) return;
                    if (!payload || Number(payload.unit_id) !== currentUnitId) {
                        throw new Error('Unit aktif berubah. Muat ulang halaman agar data tidak tertukar.');
                    }

                    const prevBoxId = boxSelect ? String(boxSelect.value || '') : '';
                    const prevFolderId = folderSelect ? String(folderSelect.value || '') : '';
                    const hadPendingLost = requiresLostFolderDecision && pendingLostFolderBoxId !== '' && prevBoxId === pendingLostFolderBoxId;
                    const desiredFolderId = prevFolderId !== '' ? prevFolderId : (hadPendingLost ? pendingLostFolderId : '');

                    roomsData = Array.isArray(payload.rooms) ? payload.rooms : [];
                    boxesData = Array.isArray(payload.boxes) ? payload.boxes : [];
                    populateRoomFilter(filterRoom ? filterRoom.value : '');
                    populateRackFilter(filterRoom ? filterRoom.value : '', filterRack ? filterRack.value : '');
                    rebuildBoxes(prevBoxId, desiredFolderId);

                    const nextBoxId = boxSelect ? String(boxSelect.value || '') : '';
                    const nextFolderId = folderSelect ? String(folderSelect.value || '') : '';
                    const lostBox = prevBoxId !== '' && nextBoxId !== prevBoxId;
                    const restoredPreviouslyLostFolder = !lostBox && hadPendingLost && pendingLostFolderId !== '' && nextFolderId === pendingLostFolderId;
                    const stillMissingPendingFolder = !lostBox && hadPendingLost && nextFolderId === '';
                    const newlyLostFolder = !lostBox && prevFolderId !== '' && nextFolderId !== prevFolderId;

                    if (lostBox) {
                        clearLostFolderGate();
                        if (refreshStatus) {
                            refreshStatus.setAttribute('role', 'alert');
                            refreshStatus.classList.add('text-warning-emphasis');
                            refreshStatus.textContent = 'Daftar lokasi diperbarui, tetapi box yang sebelumnya dipilih tidak lagi tersedia. Pilih box lain sebelum menyimpan.';
                        }
                    } else if (restoredPreviouslyLostFolder) {
                        clearLostFolderGate();
                        if (refreshStatus) {
                            refreshStatus.setAttribute('role', 'status');
                            refreshStatus.classList.add('text-success');
                            refreshStatus.textContent = 'Daftar lokasi diperbarui dan map yang sebelumnya dipilih kembali tersedia.';
                        }
                    } else if (newlyLostFolder || stillMissingPendingFolder) {
                        showLostFolderGate(
                            nextBoxId,
                            newlyLostFolder ? prevFolderId : pendingLostFolderId,
                            stillMissingPendingFolder
                        );
                        if (refreshStatus) {
                            refreshStatus.setAttribute('role', 'alert');
                            refreshStatus.classList.add('text-warning-emphasis');
                            refreshStatus.textContent = 'Daftar lokasi diperbarui, tetapi map yang sebelumnya dipilih tidak lagi tersedia. Pilih map lain atau konfirmasi untuk melanjutkan tanpa map.';
                        }
                    } else {
                        clearLostFolderGate();
                        if (refreshStatus) {
                            refreshStatus.classList.add('text-success');
                            refreshStatus.textContent = 'Daftar lokasi dan box berhasil diperbarui tanpa mengubah draf Anda.';
                        }
                    }

                    if (wizardActive && currentStep === 3) {
                        if (lostBox || newlyLostFolder || stillMissingPendingFolder) {
                            goToStep(2, true);
                        } else {
                            renderReviewSummary();
                        }
                    }
                })
                .catch(function (err) {
                    if (mySeq !== refreshSeq) return;
                    if (err && err.name === 'AbortError') return;
                    if (refreshStatus) {
                        refreshStatus.setAttribute('role', 'alert');
                        refreshStatus.classList.add('text-danger');
                        refreshStatus.textContent = 'Gagal memuat ulang daftar box: ' + (err && err.message ? err.message : 'Periksa koneksi Anda.') + ' Draf Anda tetap aman.';
                    }
                })
                .finally(function () {
                    if (mySeq !== refreshSeq) return;
                    isLocationRefreshInFlight = false;
                    refreshController = null;
                    refreshBtn.disabled = (mediumSelect && mediumSelect.value === 'elektronik');
                });
        });
    }

    if (boxSelect) {
        boxSelect.addEventListener('change', function () {
            clearLostFolderGate();
            rebuildFolders(this.value, '');
        });
    }

    if (folderSelect) {
        folderSelect.addEventListener('change', function () {
            if (folderSelect.value) {
                clearLostFolderGate();
            }
            updateLocationPreview();
        });
    }

    // Navigasi tombol Wizard (semua type="button", tidak mengirim formulir)
    if (btnStep1Next) {
        btnStep1Next.addEventListener('click', function () {
            const errs = validateStep(1);
            if (errs.length > 0) {
                showClientErrors(errs, true);
                return;
            }
            clearClientErrors();
            goToStep(2, true);
        });
    }

    if (btnStep2Back) {
        btnStep2Back.addEventListener('click', function () {
            goToStep(1, true);
        });
    }

    if (btnStep2Next) {
        btnStep2Next.addEventListener('click', function () {
            if (isRelevantRefreshPending()) {
                notifyRefreshPending();
                return;
            }
            const errs = validateStep(2);
            if (errs.length > 0) {
                showClientErrors(errs, true);
                return;
            }
            clearClientErrors();
            goToStep(3, true);
        });
    }

    if (btnStep3Back) {
        btnStep3Back.addEventListener('click', function () {
            goToStep(2, true);
        });
    }

    [1, 2, 3].forEach(function (stepNum) {
        const btn = stepButtons[stepNum];
        if (!btn) return;
        btn.addEventListener('click', function () {
            if (!wizardActive || isSubmitting) return;
            if (stepNum === 3 && isRelevantRefreshPending()) {
                notifyRefreshPending();
                return;
            }
            if (stepNum > currentStep) {
                // Validasi tahap yang dilewati sebelum maju
                for (let s = currentStep; s < stepNum; s++) {
                    const errs = validateStep(s);
                    if (errs.length > 0) {
                        showClientErrors(errs, true);
                        return;
                    }
                }
                clearClientErrors();
            }
            goToStep(stepNum, true);
        });
    });

    // Pastikan tombol Enter sebelum tahap terakhir tidak memicu POST
    form.addEventListener('keydown', function (ev) {
        if (ev.key !== 'Enter' || !wizardActive) return;
        const tag = ev.target && ev.target.tagName ? ev.target.tagName.toLowerCase() : '';
        if (tag === 'textarea' || tag === 'button' || tag === 'a' || tag === 'summary') return;

        if (currentStep < 3) {
            ev.preventDefault();
            if (currentStep === 1 && btnStep1Next) btnStep1Next.click();
            else if (currentStep === 2 && btnStep2Next) btnStep2Next.click();
        }
    });

    form.addEventListener('input', function () {
        isDirty = true;
    });
    form.addEventListener('change', function () {
        isDirty = true;
    });

    // Integrasi penjagaan tahap & penyegaran lokasi dengan handler submit existing sebelum menetapkan isSubmitting
    form.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        if (isRelevantRefreshPending()) {
            ev.preventDefault();
            notifyRefreshPending();
            return;
        }
        if (wizardActive && currentStep < 3) {
            ev.preventDefault();
            if (currentStep === 1 && btnStep1Next) btnStep1Next.click();
            else if (currentStep === 2 && btnStep2Next) btnStep2Next.click();
            return;
        }
        if (wizardActive) {
            const errs = validateAllSteps();
            if (errs.length > 0) {
                ev.preventDefault();
                showClientErrors(errs, true);
                return;
            }
        } else if (requiresLostFolderDecision && confirmWithoutLostFolder && !confirmWithoutLostFolder.checked) {
            ev.preventDefault();
            confirmWithoutLostFolder.focus();
            return;
        }
        isSubmitting = true;
        if (submitBtn) {
            submitBtn.disabled = true;
        }
    });

    window.addEventListener('beforeunload', function (e) {
        if (isDirty && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    // Inisialisasi progresif: bila gagal, formulir tetap tampil utuh sebagai jalur tanpa JS
    try {
        populateRoomFilter('');
        syncMediumRules();
        syncSensitiveNotice();

        if (wizardStepper && stepSections[1] && stepSections[2] && stepSections[3]) {
            wizardActive = true;
            form.setAttribute('data-wizard-active', '1');
            wizardStepper.classList.remove('d-none');
            if (step1Nav) step1Nav.classList.remove('d-none');
            if (step2Nav) step2Nav.classList.remove('d-none');
            if (step3Nav) step3Nav.classList.remove('d-none');

            const startStep = (initialErrorStep === 1 || initialErrorStep === 2) ? initialErrorStep : 1;
            goToStep(startStep, false);

            if (initialErrorStep > 0) {
                const firstServerInvalid = stepSections[startStep].querySelector('.is-invalid');
                if (firstServerInvalid && typeof firstServerInvalid.focus === 'function') {
                    firstServerInvalid.focus();
                }
            }
        }
    } catch (e) {
        fallbackToFullForm();
    }
});
</script>
@endsection
