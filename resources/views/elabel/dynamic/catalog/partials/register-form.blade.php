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
    @if(! ($inModal ?? false) || $batchReady)
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        @unless($inModal ?? false)
        <div class="min-w-0">
            <h4 class="fw-bold text-navy mb-0 fs-5"><i class="bi bi-file-earmark-plus-fill me-2 text-primary" aria-hidden="true"></i>Registrasi Arsip Baru</h4>
            @unless($unitHeaderAlreadyShown)
                <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
            @endunless
        </div>
        @endunless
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

    @endif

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
              data-register-options="{{ json_encode(['schemas' => $schemasByType, 'rooms' => $roomsPayload ?? [], 'boxes' => $boxesPayload ?? []]) }}"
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
                @unless($inModal ?? false)
                    <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-outline-secondary btn-sm arsip-touch-btn px-3">Kembali ke Katalog</a>
                @endunless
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
                <li><strong>Setelah disimpan:</strong> nomor register dibuat otomatis. @if($inModal ?? false)Anda dapat menambah arsip lagi, kembali ke katalog, atau melihat detail jika diizinkan.@else Dokumen langsung terbuka di halaman detail (khusus dokumen sensitif tanpa izin awal akan diarahkan ke daftar izin atau katalog).@endif</li>
            </ul>
        </details>
    @endif
</div>
