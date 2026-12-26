@extends('layouts.app')

@section('content')
@php
    $selectedTypeId = (int) ($selectedTypeId ?? old('archive_type_id', request('type_id', $types->first()?->id ?? 0)));
    $selectedType = $types->firstWhere('id', $selectedTypeId) ?? $types->first();
    $initialFields = $selectedType?->latestVersion?->schema_fields ?? ($selectedType?->schema_fields ?? []);
    $schemasByType = $types->mapWithKeys(static fn ($t) => [
        $t->id => $t->latestVersion?->schema_fields ?? ($t->schema_fields ?? []),
    ]);
    $foldersByBox = $boxes->mapWithKeys(static fn ($b) => [
        $b->id => $b->activeFolders->map(static fn ($f) => ['id' => $f->id, 'label' => "{$f->kode} — {$f->nama}"])->values()->all(),
    ]);
    $oldMedium = old('medium', 'fisik');
    $oldBoxId = (string) old('archive_box_id', '');
    $oldFolderId = (string) old('folder_id', '');
    $isElektronik = $oldMedium === 'elektronik';
    $fileRequired = in_array($oldMedium, ['elektronik', 'keduanya'], true);
@endphp
<div class="container-fluid py-3">
    <div class="mb-3">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-file-earmark-plus-fill me-2 text-primary" aria-hidden="true"></i>Registrasi Arsip Baru</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'registration'])

    @if($types->isEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center">
            <p class="text-secondary mb-2">Belum ada jenis arsip aktif pada unit ini. Buat jenis arsip terlebih dahulu di Form Builder sebelum mendaftarkan dokumen.</p>
            <a href="{{ route('elabel.dynamic.forms.index') }}" class="btn btn-primary btn-sm">Buka Form Builder</a>
        </div>
    @else
        <form id="archiveRegisterForm" method="POST" action="{{ route('elabel.dynamic.register.store') }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4 p-4 w-100" style="max-width: 960px;" novalidate>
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

                <div id="archiveBoxGroup" class="col-12 col-md-6 {{ $isElektronik ? 'd-none' : '' }}">
                    <label for="archiveBoxSelect" class="form-label small fw-semibold">Box Fisik <span id="archiveBoxReqMark" class="text-danger {{ $isElektronik ? 'd-none' : '' }}">*</span></label>
                    <select id="archiveBoxSelect" name="archive_box_id" class="form-select @error('archive_box_id') is-invalid @enderror" @required(! $isElektronik) @disabled($isElektronik) @error('archive_box_id') aria-invalid="true" aria-describedby="err-archive_box_id" @enderror>
                        <option value="">-- Pilih Box Fisik --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}" @selected($oldBoxId === (string) $box->id)>{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                    @error('archive_box_id')
                        <div id="err-archive_box_id" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>

                <div id="archiveFolderGroup" class="col-12 col-md-6 {{ $isElektronik ? 'd-none' : '' }}">
                    <label for="archiveFolderSelect" class="form-label small fw-semibold">Map / Folder (opsional)</label>
                    <select id="archiveFolderSelect" name="folder_id" class="form-select @error('folder_id') is-invalid @enderror" data-initial-folder="{{ $oldFolderId }}" @disabled($isElektronik) @error('folder_id') aria-invalid="true" aria-describedby="err-folder_id" @enderror>
                        <option value="">-- Tanpa Map --</option>
                        @if($oldBoxId !== '' && isset($foldersByBox[(int) $oldBoxId]))
                            @foreach($foldersByBox[(int) $oldBoxId] as $folderItem)
                                <option value="{{ $folderItem['id'] }}" @selected($oldFolderId === (string) $folderItem['id'])>{{ $folderItem['label'] }}</option>
                            @endforeach
                        @endif
                    </select>
                    @error('folder_id')
                        <div id="err-folder_id" class="invalid-feedback">{{ $message }}</div>
                    @enderror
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

    const schemas = @json($schemasByType);
    const foldersByBox = @json($foldersByBox);
    const typeSelect = document.getElementById('archiveTypeSelect');
    const mediumSelect = document.getElementById('archiveMediumSelect');
    const metaContainer = document.getElementById('dynamicMetadataFields');
    const boxGroup = document.getElementById('archiveBoxGroup');
    const folderGroup = document.getElementById('archiveFolderGroup');
    const boxSelect = document.getElementById('archiveBoxSelect');
    const folderSelect = document.getElementById('archiveFolderSelect');
    const boxReqMark = document.getElementById('archiveBoxReqMark');
    const fileInput = document.getElementById('archivePrimaryFile');
    const fileReqMark = document.getElementById('archiveFileReqMark');
    const fileOptLabel = document.getElementById('archiveFileOptLabel');

    let previousTypeId = typeSelect ? typeSelect.value : '';
    let isDirty = false;
    let isSubmitting = false;

    const rebuildFolders = function (boxId, preferredFolderId) {
        if (!folderSelect) return;
        const list = foldersByBox[boxId] || [];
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
    };

    const syncMediumRules = function () {
        if (!mediumSelect) return;
        const medium = mediumSelect.value;
        const isElektronik = medium === 'elektronik';
        const needsFile = medium === 'elektronik' || medium === 'keduanya';

        if (boxGroup) boxGroup.classList.toggle('d-none', isElektronik);
        if (folderGroup) folderGroup.classList.toggle('d-none', isElektronik);
        if (boxReqMark) boxReqMark.classList.toggle('d-none', isElektronik);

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
            } else if (boxSelect) {
                const currentFolder = folderSelect.value || folderSelect.dataset.initialFolder || '';
                rebuildFolders(boxSelect.value, currentFolder);
                folderSelect.dataset.initialFolder = '';
            }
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

    if (typeSelect) {
        typeSelect.addEventListener('change', function () {
            const nextTypeId = this.value;
            if (hasFilledMetadata()) {
                const applyChange = function () {
                    previousTypeId = nextTypeId;
                    renderMetadataFields(nextTypeId);
                };
                const revertChange = function () {
                    typeSelect.value = previousTypeId;
                };
                if (window.Swal && typeof window.Swal.fire === 'function') {
                    window.Swal.fire({
                        title: 'Ganti Jenis Arsip?',
                        text: 'Isian metadata tambahan yang sudah ditulis akan dikosongkan dan diganti sesuai jenis arsip baru.',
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
                } else if (window.confirm('Isian metadata tambahan yang sudah ditulis akan dikosongkan. Lanjutkan mengganti jenis arsip?')) {
                    applyChange();
                } else {
                    revertChange();
                }
            } else {
                previousTypeId = nextTypeId;
                renderMetadataFields(nextTypeId);
            }
        });
    }

    if (mediumSelect) {
        mediumSelect.addEventListener('change', syncMediumRules);
    }

    if (boxSelect) {
        boxSelect.addEventListener('change', function () {
            rebuildFolders(this.value, '');
        });
    }

    form.addEventListener('input', function () {
        isDirty = true;
    });
    form.addEventListener('change', function () {
        isDirty = true;
    });
    form.addEventListener('submit', function () {
        isSubmitting = true;
    });

    window.addEventListener('beforeunload', function (e) {
        if (isDirty && !isSubmitting) {
            e.preventDefault();
            e.returnValue = '';
        }
    });

    syncMediumRules();
});
</script>
@endsection
