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
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-file-earmark-plus-fill me-2 text-primary" aria-hidden="true"></i>Registrasi Arsip Baru</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'registration'])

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
              class="card border-0 shadow-sm rounded-4 p-4 w-100"
              style="max-width: 960px;"
              data-unit-id="{{ $unit->id }}"
              data-refresh-url="{{ route('elabel.dynamic.register.create', ['format' => 'location_options']) }}"
              novalidate>
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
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

                {{-- Bagian Penyimpanan Fisik (P2): filter lokasi opsional + pilihan box sesuai jenis + pratinjau lokasi --}}
                {{-- F06: Tanpa JS, bagian ini tetap tampil & aktif agar petugas dapat beralih dari Elektronik ke Fisik dan memilih map --}}
                <div id="archivePhysicalStorageSection" class="col-12">
                    <fieldset class="border rounded-4 p-3 bg-body-tertiary">
                        <legend class="float-none w-auto px-2 small fw-bold text-navy mb-2">
                            <i class="bi bi-geo-alt-fill me-1 text-primary" aria-hidden="true"></i>Penyimpanan Fisik
                        </legend>

                        {{-- Filter lokasi opsional (hanya aktif saat JS berjalan; tidak memblokir pemilihan box langsung) --}}
                        <div id="archiveLocationFilterBar" class="row g-2 align-items-end mb-3 d-none">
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
                            <div id="archiveRefreshStatus" class="col-12 small text-body-secondary d-none" role="status" aria-live="polite"></div>
                        </div>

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
                    <label for="archiveAccessLevel" class="form-label small fw-semibold">Tingkat Akses</label>
                    <select id="archiveAccessLevel" name="access_level" class="form-select @error('access_level') is-invalid @enderror" @error('access_level') aria-invalid="true" aria-describedby="err-access_level" @enderror>
                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::ACCESS_LEVELS as $lvl)
                            <option value="{{ $lvl }}" @selected(old('access_level', 'internal') === $lvl)>{{ strtoupper(str_replace('_', ' ', $lvl)) }}</option>
                        @endforeach
                    </select>
                    @error('access_level')
                        <div id="err-access_level" class="invalid-feedback">{{ $message }}</div>
                    @enderror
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

                {{-- Kolom Metadata Dinamis sesuai versi skema jenis arsip terpilih --}}
                <div class="col-12">
                    <hr class="my-2">
                    <h6 class="fw-bold text-navy mb-2">Metadata Tambahan Jenis Arsip</h6>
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

                <div class="col-12 d-flex flex-wrap gap-2">
                    <button id="archiveRegisterSubmitBtn" type="submit" class="btn btn-primary btn-sm">Daftarkan Arsip</button>
                    <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-outline-secondary btn-sm">Kembali ke Katalog</a>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('archiveRegisterForm');
    if (!form) return;

    const currentUnitId = Number(form.dataset.unitId || '0');
    const refreshUrl = form.dataset.refreshUrl || '';
    const schemas = @json($schemasByType);
    let roomsData = @json($roomsPayload ?? []);
    let boxesData = @json($boxesPayload ?? []);

    const typeSelect = document.getElementById('archiveTypeSelect');
    const mediumSelect = document.getElementById('archiveMediumSelect');
    const metaContainer = document.getElementById('dynamicMetadataFields');
    const physicalSection = document.getElementById('archivePhysicalStorageSection');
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
    const submitBtn = document.getElementById('archiveRegisterSubmitBtn');

    if (filterBar) {
        filterBar.classList.remove('d-none');
    }

    let confirmedTypeId = typeSelect ? String(typeSelect.value) : '';
    let isDirty = false;
    let isSubmitting = false;
    let refreshSeq = 0;
    let refreshController = null;
    let requiresLostFolderDecision = false;
    let pendingLostFolderBoxId = '';
    let pendingLostFolderId = '';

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
        // F02: Selalu gunakan confirmedTypeId agar dialog konfirmasi ganti jenis yang belum disetujui tidak menghapus pilihan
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

        // Tampilkan pesan kosong informatif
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

    const syncMediumRules = function () {
        if (!mediumSelect) return;
        const medium = mediumSelect.value;
        const isElektronik = medium === 'elektronik';
        const needsFile = medium === 'elektronik' || medium === 'keduanya';

        if (physicalSection) physicalSection.classList.toggle('d-none', isElektronik);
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
                // Buang box & map yang tidak cocok dengan jenis baru; pertahankan isian umum & unggahan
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
                        // F02-R1: Pertahankan keputusan tertunda pada muat ulang berulang selama box sama dan map belum kembali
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

    form.addEventListener('input', function () {
        isDirty = true;
    });
    form.addEventListener('change', function () {
        isDirty = true;
    });
    form.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        if (requiresLostFolderDecision && confirmWithoutLostFolder && !confirmWithoutLostFolder.checked) {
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

    populateRoomFilter('');
    syncMediumRules();
});
</script>
@endsection
