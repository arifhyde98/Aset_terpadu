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
@endphp
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-file-earmark-plus-fill me-2 text-primary"></i>Registrasi Arsip Baru</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @if($types->isEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center">
            <p class="text-secondary mb-2">Belum ada jenis arsip aktif pada unit ini.</p>
            <a href="{{ route('elabel.dynamic.forms.index') }}" class="btn btn-primary btn-sm">Buka Form Builder</a>
        </div>
    @else
        <form method="POST" action="{{ route('elabel.dynamic.register.store') }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4 p-4 w-100" style="max-width: 960px;">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Jenis Arsip</label>
                    <select id="archiveTypeSelect" name="archive_type_id" class="form-select" required>
                        <option value="">-- Pilih Jenis Arsip --</option>
                        @foreach($types as $t)
                            <option value="{{ $t->id }}" @selected($selectedTypeId === (int) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Bentuk Dokumen</label>
                    <select name="medium" class="form-select" required>
                        <option value="fisik" @selected(old('medium', 'fisik') === 'fisik')>Fisik (Box wajib, berkas opsional)</option>
                        <option value="elektronik" @selected(old('medium') === 'elektronik')>Elektronik (Berkas wajib, tanpa box)</option>
                        <option value="keduanya" @selected(old('medium') === 'keduanya')>Fisik & Digital (Box dan berkas wajib)</option>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Nomor Dokumen</label>
                    <input type="text" name="nomor_dokumen" value="{{ old('nomor_dokumen') }}" class="form-control" required maxlength="150">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Tahun Dokumen</label>
                    <input type="number" name="tahun_dokumen" value="{{ old('tahun_dokumen', date('Y')) }}" class="form-control" min="1900" max="2100">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Nama / Perihal Dokumen</label>
                    <input type="text" name="nama_dokumen" value="{{ old('nama_dokumen') }}" class="form-control" required maxlength="255">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Box Fisik (wajib untuk Fisik / Keduanya)</label>
                    <select id="archiveBoxSelect" name="archive_box_id" class="form-select">
                        <option value="">-- Tanpa Box (Elektronik) --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}" @selected((string) old('archive_box_id') === (string) $box->id)>{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Map / Folder (opsional)</label>
                    <select id="archiveFolderSelect" name="folder_id" class="form-select">
                        <option value="">-- Tanpa Map --</option>
                        @foreach($boxes as $box)
                            @foreach($box->activeFolders as $folder)
                                <option value="{{ $folder->id }}" data-box-id="{{ $box->id }}" @selected((string) old('folder_id') === (string) $folder->id)>
                                    {{ $box->nomor_box }} / {{ $folder->kode }} — {{ $folder->nama }}
                                </option>
                            @endforeach
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Tingkat Akses</label>
                    <select name="access_level" class="form-select">
                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::ACCESS_LEVELS as $lvl)
                            <option value="{{ $lvl }}" @selected(old('access_level', 'internal') === $lvl)>{{ strtoupper(str_replace('_', ' ', $lvl)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Berkas Digital Utama (PDF / JPG / PNG)</label>
                    <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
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
                            @endphp
                            @if($fName !== '')
                                <div class="col-12 col-md-6">
                                    <label class="form-label small fw-semibold">
                                        {{ $fLabel }} @if($fReq)<span class="text-danger">*</span>@endif
                                    </label>
                                    @if($fType === 'textarea')
                                        <textarea name="metadata[{{ $fName }}]" rows="2" class="form-control form-control-sm" @required($fReq)>{{ $fVal }}</textarea>
                                    @elseif($fType === 'select')
                                        <select name="metadata[{{ $fName }}]" class="form-select form-select-sm" @required($fReq)>
                                            <option value="">-- Pilih {{ $fLabel }} --</option>
                                            @foreach($fOptions as $opt)
                                                <option value="{{ $opt }}" @selected((string) $fVal === (string) $opt)>{{ $opt }}</option>
                                            @endforeach
                                        </select>
                                    @elseif($fType === 'checkbox')
                                        <div class="form-check mt-1">
                                            <input type="hidden" name="metadata[{{ $fName }}]" value="0">
                                            <input type="checkbox" name="metadata[{{ $fName }}]" value="1" class="form-check-input" @checked((bool) $fVal)>
                                            <label class="form-check-label small">Ya</label>
                                        </div>
                                    @else
                                        <input type="{{ in_array($fType, ['number', 'date'], true) ? $fType : 'text' }}"
                                               name="metadata[{{ $fName }}]"
                                               value="{{ $fVal }}"
                                               class="form-control form-control-sm"
                                               @required($fReq)>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                    </div>
                </div>

                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Daftarkan Arsip</button>
                </div>
            </div>
        </form>
    @endif
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const schemas = @json($schemasByType);
    const foldersByBox = @json($foldersByBox);
    const typeSelect = document.getElementById('archiveTypeSelect');
    const metaContainer = document.getElementById('dynamicMetadataFields');
    const boxSelect = document.getElementById('archiveBoxSelect');
    const folderSelect = document.getElementById('archiveFolderSelect');

    if (typeSelect && metaContainer) {
        typeSelect.addEventListener('change', function () {
            const fields = schemas[this.value] || [];
            metaContainer.innerHTML = '';
            fields.forEach(function (f) {
                if (!f || !f.name) return;
                const col = document.createElement('div');
                col.className = 'col-12 col-md-6';
                const label = document.createElement('label');
                label.className = 'form-label small fw-semibold';
                label.textContent = f.label || f.name;
                if (f.required) {
                    const reqSpan = document.createElement('span');
                    reqSpan.className = 'text-danger ms-1';
                    reqSpan.textContent = '*';
                    label.appendChild(reqSpan);
                }
                col.appendChild(label);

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
                    emptyOpt.textContent = '-- Pilih --';
                    input.appendChild(emptyOpt);
                    (f.options || []).forEach(function (opt) {
                        const o = document.createElement('option');
                        o.value = opt;
                        o.textContent = opt;
                        input.appendChild(o);
                    });
                } else if (f.type === 'checkbox') {
                    input = document.createElement('input');
                    input.type = 'checkbox';
                    input.value = '1';
                    input.className = 'form-check-input d-block';
                } else {
                    input = document.createElement('input');
                    input.type = (f.type === 'number' || f.type === 'date') ? f.type : 'text';
                    input.className = 'form-control form-control-sm';
                }
                input.name = 'metadata[' + f.name + ']';
                if (f.required && f.type !== 'checkbox') input.required = true;
                col.appendChild(input);
                metaContainer.appendChild(col);
            });
        });
    }

    if (boxSelect && folderSelect) {
        boxSelect.addEventListener('change', function () {
            const list = foldersByBox[this.value] || [];
            folderSelect.innerHTML = '<option value="">-- Tanpa Map --</option>';
            list.forEach(function (item) {
                const o = document.createElement('option');
                o.value = item.id;
                o.textContent = item.label;
                folderSelect.appendChild(o);
            });
        });
    }
});
</script>
@endsection
