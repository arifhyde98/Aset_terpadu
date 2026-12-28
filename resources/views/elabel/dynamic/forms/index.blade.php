@extends('layouts.app')

@section('content')
@php
    $oldFormContext = old('_form_context');
    $isPublishOld = is_string($oldFormContext) && str_starts_with($oldFormContext, 'publish_version_');
    $isCreateOld = ! $isPublishOld && ($oldFormContext === 'create_type' || $errors->any() || old('kode') !== null || old('nama') !== null || old('schema_fields') !== null);

    $typeLabels = [
        'text' => 'Teks',
        'textarea' => 'Paragraf',
        'number' => 'Angka',
        'date' => 'Tanggal',
        'select' => 'Pilihan (Select)',
        'checkbox' => 'Centang',
    ];

    $rawCreateOldFields = $isCreateOld ? old('schema_fields') : null;
    if (is_array($rawCreateOldFields) && count($rawCreateOldFields) > 0) {
        $createRows = array_values($rawCreateOldFields);
    } else {
        $createRows = [[
            'name' => '',
            'label' => '',
            'type' => 'text',
            'options' => '',
            'required' => ! $isCreateOld,
        ]];
    }
    $createNextIndex = count($createRows);
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
    $retentionReady = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isRetentionUnitEnabled($unit->id)
        && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isRetentionReady();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-sliders2-vertical me-2 text-primary" aria-hidden="true"></i>Kelola Jenis Arsip</h4>
            <p class="text-secondary small mb-0 mt-1">
                @unless($unitHeaderShown)
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> ·
                @endunless
                Menerbitkan versi baru tidak mengubah data dokumen pada versi lama.
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($retentionReady)
                <a href="{{ route('elabel.dynamic.retention-rules.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-calendar-check me-1" aria-hidden="true"></i>Aturan Retensi (JRA)
                </a>
            @endif
            <button type="button" class="btn btn-outline-info btn-sm rounded-pill px-3" data-bs-toggle="modal" data-bs-target="#formBuilderGuideModal">
                <i class="bi bi-question-circle me-1" aria-hidden="true"></i>Panduan Pengisian
            </button>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'settings'])

    <details id="createArchiveTypePanel" class="arsip-collapsible-form-details mb-3" @if($isCreateOld) open @endif>
        <summary class="btn btn-primary btn-sm arsip-touch-btn">
            <i class="bi bi-plus-lg" aria-hidden="true"></i>Tambah Jenis Arsip Baru (v1)
        </summary>
        <form method="POST" action="{{ route('elabel.dynamic.forms.types.store') }}" class="card border-0 shadow-sm rounded-4 p-3 mt-2 js-form-builder" data-preview-target="createTypePreview">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="create_type">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="fw-bold text-navy mb-0">Tambah Jenis Arsip Baru (v1)</h6>
                    <button type="button" class="btn btn-link btn-sm text-decoration-none p-0 small" data-bs-toggle="modal" data-bs-target="#formBuilderGuideModal">
                        <i class="bi bi-lightbulb me-1"></i>Lihat Contoh
                    </button>
                </div>

                <div class="bg-info-subtle text-info-emphasis border border-info-subtle py-2 px-3 small rounded-3 mb-3">
                    <i class="bi bi-info-circle me-1"></i>
                    <strong>8 kolom standar sudah otomatis ada secara default:</strong> Jenis Arsip, Bentuk Dokumen, Nomor Dokumen, Tahun, Nama/Perihal, Lokasi (Box/Map), Tingkat Akses, dan Berkas Digital.
                    <div class="mt-1">Bagian <strong>Kolom Metadata Khusus</strong> di bawah bersifat <strong>opsional</strong>—boleh dikosongkan jika 8 kolom standar sudah cukup.</div>
                </div>

                <div class="row g-2 mb-2">
                    <div class="col-12 col-sm-5">
                        <label class="form-label small fw-semibold mb-1">Kode Jenis</label>
                        <input type="text" name="kode" value="{{ $isCreateOld && is_scalar(old('kode')) ? old('kode') : '' }}" class="form-control form-control-sm font-monospace {{ $isCreateOld && $errors->has('kode') ? 'is-invalid' : '' }}" placeholder="SK-HAPUS" required maxlength="50">
                        @if($isCreateOld && $errors->has('kode'))
                            <div class="invalid-feedback">{{ $errors->first('kode') }}</div>
                        @else
                            <div class="form-text mt-0" style="font-size: 0.72rem;">Singkatan unik, tanpa spasi.</div>
                        @endif
                    </div>
                    <div class="col-12 col-sm-7">
                        <label class="form-label small fw-semibold mb-1">Nama Jenis Arsip</label>
                        <input type="text" name="nama" value="{{ $isCreateOld && is_scalar(old('nama')) ? old('nama') : '' }}" class="form-control form-control-sm {{ $isCreateOld && $errors->has('nama') ? 'is-invalid' : '' }}" placeholder="SK Penghapusan BMD" required maxlength="150">
                        @if($isCreateOld && $errors->has('nama'))
                            <div class="invalid-feedback">{{ $errors->first('nama') }}</div>
                        @else
                            <div class="form-text mt-0" style="font-size: 0.72rem;">Nama lengkap yang tampil di menu & formulir.</div>
                        @endif
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-2 mb-2">
                    <div>
                        <label class="form-label small fw-semibold mb-0">Kolom Metadata Khusus (Opsional)</label>
                        <div class="text-secondary" style="font-size: 0.72rem;">Tambahkan atribut khusus sesuai kebutuhan jenis arsip ini.</div>
                    </div>
                    <button type="button" class="btn btn-outline-secondary btn-sm js-add-field-row">
                        <i class="bi bi-plus-lg me-1"></i>Tambah Kolom
                    </button>
                </div>

                <div class="js-field-rows d-flex flex-column gap-2 mb-2" data-next-index="{{ $createNextIndex }}">
                    @foreach($createRows as $idx => $row)
                        @php
                            $row = is_array($row) ? $row : [];
                            $rName = is_scalar($row['name'] ?? null) ? (string) $row['name'] : '';
                            $rLabel = is_scalar($row['label'] ?? null) ? (string) $row['label'] : '';
                            $rType = is_scalar($row['type'] ?? null) ? (string) $row['type'] : 'text';
                            $rawOpt = $row['options'] ?? '';
                            $rOpts = is_array($rawOpt) ? implode(', ', array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $rawOpt)) : (is_scalar($rawOpt) ? (string) $rawOpt : '');
                            $rReq = ! empty($row['required']);
                            $errName = $isCreateOld ? $errors->first("schema_fields.{$idx}.name") : null;
                            $errLabel = $isCreateOld ? $errors->first("schema_fields.{$idx}.label") : null;
                            $errType = $isCreateOld ? $errors->first("schema_fields.{$idx}.type") : null;
                            $errOpts = $isCreateOld ? $errors->first("schema_fields.{$idx}.options") : null;
                        @endphp
                        <div class="border rounded-3 p-2 bg-light js-field-row">
                            <div class="row g-2 mb-1">
                                <div class="col-12 col-sm-4">
                                    <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Kode Field <span class="text-muted">(tanpa spasi)</span></label>
                                    <input type="text" name="schema_fields[{{ $idx }}][name]" value="{{ $rName }}" class="form-control form-control-sm font-monospace js-f-name {{ $errName ? 'is-invalid' : '' }}" placeholder="tanggal_sk">
                                    @if($errName)<div class="invalid-feedback">{{ $errName }}</div>@endif
                                </div>
                                <div class="col-12 col-sm-4">
                                    <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Label Tampilan</label>
                                    <input type="text" name="schema_fields[{{ $idx }}][label]" value="{{ $rLabel }}" class="form-control form-control-sm js-f-label {{ $errLabel ? 'is-invalid' : '' }}" placeholder="Tanggal SK">
                                    @if($errLabel)<div class="invalid-feedback">{{ $errLabel }}</div>@endif
                                </div>
                                <div class="col-12 col-sm-4">
                                    <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Tipe Input</label>
                                    <select name="schema_fields[{{ $idx }}][type]" class="form-select form-select-sm js-f-type {{ $errType ? 'is-invalid' : '' }}">
                                        @foreach($typeLabels as $ft => $ftLabel)
                                            <option value="{{ $ft }}" @selected($rType === $ft)>{{ $ftLabel }}</option>
                                        @endforeach
                                    </select>
                                    @if($errType)<div class="invalid-feedback">{{ $errType }}</div>@endif
                                </div>
                            </div>
                            <div class="row g-2 align-items-end">
                                <div class="col-12 col-sm-7">
                                    <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Opsi Pilihan <span class="text-muted">(khusus Select, pisahkan koma)</span></label>
                                    <input type="text" name="schema_fields[{{ $idx }}][options]" value="{{ $rOpts }}" class="form-control form-control-sm js-f-options {{ $errOpts ? 'is-invalid' : '' }}" placeholder="Contoh: Rusak Berat, Hibah, Lelang">
                                    @if($errOpts)<div class="invalid-feedback">{{ $errOpts }}</div>@endif
                                </div>
                                <div class="col-8 col-sm-3 pb-1">
                                    <label class="form-check small mb-0">
                                        <input class="form-check-input js-f-required" type="checkbox" name="schema_fields[{{ $idx }}][required]" value="1" @checked($rReq)>
                                        <span class="form-check-label">Wajib diisi</span>
                                    </label>
                                </div>
                                <div class="col-4 col-sm-2 text-end">
                                    <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button>
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>

                <div class="border rounded-3 p-2 bg-white mb-3">
                    <div class="small fw-semibold text-secondary">Pratinjau Kolom Metadata Tambahan</div>
                    <div class="text-muted mb-1" style="font-size: 0.72rem;">Contoh tampilan kolom khusus yang akan muncul di formulir Registrasi Arsip.</div>
                    <div id="createTypePreview" class="row g-2 small text-muted">Belum ada kolom tambahan (tetap bisa disimpan memakai 8 kolom standar).</div>
                </div>

                <button type="submit" class="btn btn-primary btn-sm">Buat Jenis Arsip (v1)</button>
            </form>
    </details>

    <div class="card border-0 shadow-sm rounded-4">
                <div class="card-header bg-white border-bottom px-3 py-3 rounded-top-4">
                    <h6 class="fw-bold text-navy mb-1">Daftar Jenis Arsip Unit Ini</h6>
                    <p class="text-secondary small mb-0">
                        Menampilkan seluruh jenis arsip yang sudah dibuat pada unit aktif. Klik <strong>Terbitkan v2/v3</strong> jika suatu saat ingin menambah atau mengubah kolom metadata tanpa merusak dokumen lama.
                    </p>
                </div>
                <div class="card-body p-3 p-xl-0" data-responsive-list="forms">
                    <div class="d-none d-xl-flex align-items-center bg-light border-bottom px-3 py-2 small fw-semibold text-secondary">
                        <div style="width: 110px;" class="pe-2">Kode</div>
                        <div class="flex-grow-1 pe-2">Jenis Arsip</div>
                        <div style="width: 70px;" class="pe-2">Versi</div>
                        <div style="width: 140px;" class="pe-2">Kolom</div>
                        <div style="width: 150px;" class="text-end">Terbitkan Versi Baru</div>
                    </div>
                    <div class="d-flex flex-column gap-2 gap-xl-0">
                        @forelse($types as $type)
                            @php
                                $currentFields = $type->latestVersion?->schema_fields ?? ($type->schema_fields ?? []);
                                $isThisPublishOld = $oldFormContext === 'publish_version_' . $type->id;
                                $publishOldFields = $isThisPublishOld && is_array(old('schema_fields')) ? array_values(old('schema_fields')) : null;
                                $publishRows = ($publishOldFields !== null && count($publishOldFields) > 0) ? $publishOldFields : $currentFields;
                                $nextIdx = count($publishRows);
                            @endphp
                            <div class="arsip-card-item border-xl-0 rounded-xl-0 border-bottom p-3 p-xl-0">
                                <div class="d-flex flex-column flex-xl-row align-items-xl-center gap-2 px-xl-3 py-xl-2 small">
                                    <div class="d-flex justify-content-between align-items-center gap-2" style="min-width: 110px;">
                                        <span class="font-monospace fw-semibold text-navy arsip-break-anywhere">{{ $type->kode }}</span>
                                        <span class="badge bg-primary-subtle text-primary d-xl-none">v{{ $type->latestVersion?->version ?? 1 }}</span>
                                    </div>
                                    <div class="flex-grow-1 fw-semibold text-navy arsip-break-anywhere">{{ $type->nama }}</div>
                                    <div class="d-none d-xl-block" style="width: 70px;">
                                        <span class="badge bg-primary-subtle text-primary">v{{ $type->latestVersion?->version ?? 1 }}</span>
                                    </div>
                                    <div class="text-secondary" style="min-width: 140px;">{{ count($currentFields) }} kolom ({{ $type->versions->count() }} versi)</div>
                                    <div style="min-width: 150px;" class="text-xl-end">
                                        <button type="button" class="btn btn-outline-primary btn-sm w-100 w-xl-auto arsip-touch-btn" data-bs-toggle="collapse" data-bs-target="#publishVersion-{{ $type->id }}" aria-expanded="{{ $isThisPublishOld ? 'true' : 'false' }}" aria-controls="publishVersion-{{ $type->id }}">
                                            Terbitkan v{{ ($type->latestVersion?->version ?? 1) + 1 }}
                                        </button>
                                    </div>
                                </div>
                                <div class="collapse {{ $isThisPublishOld ? 'show' : '' }}" id="publishVersion-{{ $type->id }}">
                                    <div class="bg-light p-3 border-top mt-2 mt-xl-0 rounded-bottom-3">
                                        <form method="POST" action="{{ route('elabel.dynamic.types.versions.store', $type) }}" class="js-form-builder" data-preview-target="previewType-{{ $type->id }}">
                                            @csrf
                                            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                            <input type="hidden" name="_form_context" value="publish_version_{{ $type->id }}">
                                            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                                                <div class="small fw-semibold text-navy">Skema Versi Baru untuk {{ $type->nama }}</div>
                                                <button type="button" class="btn btn-outline-secondary btn-sm js-add-field-row">
                                                    <i class="bi bi-plus-lg me-1"></i>Tambah Kolom
                                                </button>
                                            </div>
                                            @if($isThisPublishOld && $errors->has('schema_fields'))
                                                <div class="text-danger small mb-2">{{ $errors->first('schema_fields') }}</div>
                                            @endif
                                            <div class="js-field-rows d-flex flex-column gap-2 mb-2" data-next-index="{{ $publishOldFields !== null ? $nextIdx : $nextIdx + 1 }}">
                                                @foreach($publishRows as $idx => $cf)
                                                    @php
                                                        $cf = is_array($cf) ? $cf : [];
                                                        $cfName = is_scalar($cf['name'] ?? null) ? (string) $cf['name'] : '';
                                                        $cfLabel = is_scalar($cf['label'] ?? null) ? (string) $cf['label'] : '';
                                                        $cfType = is_scalar($cf['type'] ?? null) ? (string) $cf['type'] : 'text';
                                                        $rawCfOpts = $cf['options'] ?? '';
                                                        $optsStr = is_array($rawCfOpts) ? implode(', ', array_map(static fn ($v) => is_scalar($v) ? (string) $v : '', $rawCfOpts)) : (is_scalar($rawCfOpts) ? (string) $rawCfOpts : '');
                                                        $pErrName = $isThisPublishOld ? $errors->first("schema_fields.{$idx}.name") : null;
                                                        $pErrLabel = $isThisPublishOld ? $errors->first("schema_fields.{$idx}.label") : null;
                                                        $pErrType = $isThisPublishOld ? $errors->first("schema_fields.{$idx}.type") : null;
                                                        $pErrOpts = $isThisPublishOld ? $errors->first("schema_fields.{$idx}.options") : null;
                                                    @endphp
                                                    <div class="border rounded-3 p-2 bg-white js-field-row">
                                                        <div class="row g-2 mb-1">
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Kode Field</label>
                                                                <input type="text" name="schema_fields[{{ $idx }}][name]" value="{{ $cfName }}" class="form-control form-control-sm font-monospace js-f-name {{ $pErrName ? 'is-invalid' : '' }}" required>
                                                                @if($pErrName)<div class="invalid-feedback">{{ $pErrName }}</div>@endif
                                                            </div>
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Label Tampilan</label>
                                                                <input type="text" name="schema_fields[{{ $idx }}][label]" value="{{ $cfLabel }}" class="form-control form-control-sm js-f-label {{ $pErrLabel ? 'is-invalid' : '' }}" required>
                                                                @if($pErrLabel)<div class="invalid-feedback">{{ $pErrLabel }}</div>@endif
                                                            </div>
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Tipe Input</label>
                                                                <select name="schema_fields[{{ $idx }}][type]" class="form-select form-select-sm js-f-type {{ $pErrType ? 'is-invalid' : '' }}">
                                                                    @foreach($typeLabels as $ft => $ftLabel)
                                                                        <option value="{{ $ft }}" @selected($cfType === $ft)>{{ $ftLabel }}</option>
                                                                    @endforeach
                                                                </select>
                                                                @if($pErrType)<div class="invalid-feedback">{{ $pErrType }}</div>@endif
                                                            </div>
                                                        </div>
                                                        <div class="row g-2 align-items-end">
                                                            <div class="col-12 col-sm-7">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Opsi Pilihan <span class="text-muted">(khusus Select)</span></label>
                                                                <input type="text" name="schema_fields[{{ $idx }}][options]" value="{{ $optsStr }}" class="form-control form-control-sm js-f-options {{ $pErrOpts ? 'is-invalid' : '' }}" placeholder="Pisahkan dengan koma">
                                                                @if($pErrOpts)<div class="invalid-feedback">{{ $pErrOpts }}</div>@endif
                                                            </div>
                                                            <div class="col-8 col-sm-3 pb-1">
                                                                <label class="form-check small mb-0">
                                                                    <input type="checkbox" name="schema_fields[{{ $idx }}][required]" value="1" class="form-check-input js-f-required" @checked(!empty($cf['required']))>
                                                                    <span class="form-check-label">Wajib diisi</span>
                                                                </label>
                                                            </div>
                                                            <div class="col-4 col-sm-2 text-end">
                                                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom" aria-label="Hapus Kolom"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endforeach
                                                @if($publishOldFields === null)
                                                    <div class="border rounded-3 p-2 bg-white js-field-row">
                                                        <div class="row g-2 mb-1">
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Kode Field</label>
                                                                <input type="text" name="schema_fields[{{ $nextIdx }}][name]" class="form-control form-control-sm font-monospace js-f-name" placeholder="kolom_baru">
                                                            </div>
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Label Tampilan</label>
                                                                <input type="text" name="schema_fields[{{ $nextIdx }}][label]" class="form-control form-control-sm js-f-label" placeholder="Label Kolom Baru">
                                                            </div>
                                                            <div class="col-12 col-sm-4">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Tipe Input</label>
                                                                <select name="schema_fields[{{ $nextIdx }}][type]" class="form-select form-select-sm js-f-type">
                                                                    @foreach($typeLabels as $ft => $ftLabel)
                                                                        <option value="{{ $ft }}">{{ $ftLabel }}</option>
                                                                    @endforeach
                                                                </select>
                                                            </div>
                                                        </div>
                                                        <div class="row g-2 align-items-end">
                                                            <div class="col-12 col-sm-7">
                                                                <label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Opsi Pilihan <span class="text-muted">(khusus Select)</span></label>
                                                                <input type="text" name="schema_fields[{{ $nextIdx }}][options]" class="form-control form-control-sm js-f-options" placeholder="Contoh: Opsi A, Opsi B">
                                                            </div>
                                                            <div class="col-8 col-sm-3 pb-1">
                                                                <label class="form-check small mb-0">
                                                                    <input type="checkbox" name="schema_fields[{{ $nextIdx }}][required]" value="1" class="form-check-input js-f-required">
                                                                    <span class="form-check-label">Wajib diisi</span>
                                                                </label>
                                                            </div>
                                                            <div class="col-4 col-sm-2 text-end">
                                                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom" aria-label="Hapus Kolom"><i class="bi bi-trash" aria-hidden="true"></i></button>
                                                            </div>
                                                        </div>
                                                    </div>
                                                @endif
                                            </div>
                                            <div class="border rounded-3 p-2 bg-white mb-2">
                                                <div class="small fw-semibold text-secondary mb-1">Pratinjau Skema</div>
                                                <div id="previewType-{{ $type->id }}" class="row g-2 small text-muted"></div>
                                            </div>
                                            <button type="submit" class="btn btn-primary btn-sm arsip-touch-btn">Terbitkan Versi Baru</button>
                                        </form>
                                    </div>
                                </div>
                            </div>
                        @empty
                            <div class="text-center text-secondary py-4">Belum ada jenis arsip pada unit ini.</div>
                        @endforelse
                    </div>
                </div>
            </div>
</div>

<div class="modal fade" id="formBuilderGuideModal" tabindex="-1" aria-labelledby="formBuilderGuideModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy" id="formBuilderGuideModalLabel">
                    <i class="bi bi-book me-2 text-primary"></i>Panduan Pengisian Formulir Jenis Arsip
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle py-2 px-3 rounded-3 mb-3">
                    <strong>Kolom standar sudah tersedia otomatis</strong> di halaman Registrasi Arsip:
                    <em>Nomor Dokumen, Tahun Dokumen, Nama/Perihal, Bentuk Dokumen, Box Fisik, Map, Tingkat Akses, dan Berkas PDF/Gambar.</em>
                    Anda cukup menambahkan <strong>kolom metadata khusus</strong> yang dibutuhkan jenis arsip ini.
                </div>

                <h6 class="fw-bold text-navy mb-2">1. Arti Setiap Bagian Kolom Metadata</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-bordered align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 24%;">Bagian</th>
                                <th>Cara Mengisi</th>
                                <th style="width: 28%;">Contoh</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td class="fw-semibold">Kode Field</td>
                                <td>Huruf kecil, <strong>tanpa spasi</strong>, gunakan garis bawah (<code>_</code>).</td>
                                <td><code>tanggal_sk</code>, <code>jenis_bmd</code></td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Label Tampilan</td>
                                <td>Nama rapi yang tampil di formulir petugas saat input arsip.</td>
                                <td>Tanggal SK, Jenis BMD</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Tipe Input</td>
                                <td><code>Teks</code> (1 baris), <code>Paragraf</code> (catatan panjang), <code>Angka</code> (jumlah/nominal), <code>Tanggal</code>, <code>Pilihan (Select)</code> (dropdown), <code>Centang</code> (Ya/Tidak).</td>
                                <td>Tanggal, Pilihan (Select)</td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Opsi Pilihan</td>
                                <td>Diisi <strong>khusus jika Tipe = Pilihan (Select)</strong>, pisahkan tiap opsi dengan koma.</td>
                                <td><code>Rusak Berat, Hibah, Lelang</code></td>
                            </tr>
                            <tr>
                                <td class="fw-semibold">Wajib diisi</td>
                                <td>Centang jika kolom harus diisi saat mendaftarkan arsip baru.</td>
                                <td>Centang / tidak</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <h6 class="fw-bold text-navy mb-2">2. Contoh Siap Pakai: SK Penghapusan BMD (<code>SK-HAPUS</code>)</h6>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-striped align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Field</th>
                                <th>Label Tampilan</th>
                                <th>Tipe Input</th>
                                <th>Opsi Pilihan</th>
                                <th>Wajib</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td><code>tanggal_sk</code></td>
                                <td>Tanggal SK</td>
                                <td>Tanggal</td>
                                <td class="text-muted">—</td>
                                <td>Ya</td>
                            </tr>
                            <tr>
                                <td><code>jenis_bmd</code></td>
                                <td>Jenis BMD</td>
                                <td>Pilihan (Select)</td>
                                <td>Tanah, Peralatan dan Mesin, Gedung dan Bangunan, Jalan Irigasi dan Jaringan</td>
                                <td>Ya</td>
                            </tr>
                            <tr>
                                <td><code>sebab_penghapusan</code></td>
                                <td>Sebab Penghapusan</td>
                                <td>Pilihan (Select)</td>
                                <td>Rusak Berat, Lelang / Penjualan, Hibah, Tukar Menukar, Hilang / Musnah</td>
                                <td>Ya</td>
                            </tr>
                            <tr>
                                <td><code>opd_pengguna</code></td>
                                <td>OPD Pengguna Barang</td>
                                <td>Teks</td>
                                <td class="text-muted">—</td>
                                <td>Ya</td>
                            </tr>
                            <tr>
                                <td><code>jumlah_barang</code></td>
                                <td>Jumlah Unit Barang</td>
                                <td>Angka</td>
                                <td class="text-muted">—</td>
                                <td>Ya</td>
                            </tr>
                            <tr>
                                <td><code>nomor_ba</code></td>
                                <td>Nomor BA / Catatan</td>
                                <td>Paragraf</td>
                                <td class="text-muted">—</td>
                                <td>Opsional</td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="bg-light rounded-3 p-2 px-3 text-secondary">
                    <i class="bi bi-shield-check text-success me-1"></i>
                    <strong>Aman untuk perubahan di masa depan:</strong> jika suatu saat Anda butuh menambah atau mengubah kolom, klik <strong>Terbitkan v2</strong> pada tabel jenis arsip. Dokumen lama yang memakai v1 tetap utuh dan tidak rusak.
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Mengerti</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    function buildFieldRow(idx) {
        const wrapper = document.createElement('div');
        wrapper.className = 'border rounded-3 p-2 bg-white js-field-row';
        wrapper.innerHTML =
            '<div class="row g-2 mb-1">' +
                '<div class="col-12 col-sm-4"><label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Kode Field <span class="text-muted">(tanpa spasi)</span></label><input type="text" name="schema_fields[' + idx + '][name]" class="form-control form-control-sm font-monospace js-f-name" placeholder="nama_kolom"></div>' +
                '<div class="col-12 col-sm-4"><label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Label Tampilan</label><input type="text" name="schema_fields[' + idx + '][label]" class="form-control form-control-sm js-f-label" placeholder="Label Kolom"></div>' +
                '<div class="col-12 col-sm-4"><label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Tipe Input</label><select name="schema_fields[' + idx + '][type]" class="form-select form-select-sm js-f-type">' +
                    '<option value="text">Teks</option><option value="textarea">Paragraf</option><option value="number">Angka</option>' +
                    '<option value="date">Tanggal</option><option value="select">Pilihan (Select)</option><option value="checkbox">Centang</option>' +
                '</select></div>' +
            '</div>' +
            '<div class="row g-2 align-items-end">' +
                '<div class="col-12 col-sm-7"><label class="form-label mb-0 text-secondary" style="font-size: 0.7rem;">Opsi Pilihan <span class="text-muted">(khusus Select, pisahkan koma)</span></label><input type="text" name="schema_fields[' + idx + '][options]" class="form-control form-control-sm js-f-options" placeholder="Contoh: Opsi A, Opsi B"></div>' +
                '<div class="col-8 col-sm-3 pb-1"><label class="form-check small mb-0"><input type="checkbox" name="schema_fields[' + idx + '][required]" value="1" class="form-check-input js-f-required"><span class="form-check-label">Wajib diisi</span></label></div>' +
                '<div class="col-4 col-sm-2 text-end"><button type="button" class="btn btn-outline-danger btn-sm js-remove-field-row" title="Hapus Kolom"><i class="bi bi-trash"></i></button></div>' +
            '</div>';
        return wrapper;
    }

    function syncOptionsVisibility(form) {
        form.querySelectorAll('.js-field-row').forEach(function (row) {
            const type = row.querySelector('.js-f-type')?.value || 'text';
            const opts = row.querySelector('.js-f-options');
            if (!opts) return;
            const isSelect = type === 'select';
            opts.readOnly = !isSelect;
            opts.classList.toggle('bg-light', !isSelect);
            opts.classList.toggle('text-muted', !isSelect);
            opts.placeholder = isSelect ? 'Contoh: Rusak Berat, Hibah, Lelang' : 'Hanya dipakai jika Tipe = Pilihan (Select)';
        });
    }

    function renderPreview(form) {
        const targetId = form.getAttribute('data-preview-target');
        const preview = targetId ? document.getElementById(targetId) : null;
        if (!preview) return;
        preview.textContent = '';

        const rows = form.querySelectorAll('.js-field-row');
        let rendered = 0;
        rows.forEach(function (row) {
            const name = (row.querySelector('.js-f-name')?.value || '').trim();
            const labelText = (row.querySelector('.js-f-label')?.value || '').trim() || name;
            const type = row.querySelector('.js-f-type')?.value || 'text';
            const optionsRaw = row.querySelector('.js-f-options')?.value || '';
            const req = Boolean(row.querySelector('.js-f-required')?.checked);
            if (!name && !labelText) return;

            rendered++;
            const col = document.createElement('div');
            col.className = 'col-12 col-md-6';

            const lbl = document.createElement('label');
            lbl.className = 'form-label small fw-semibold mb-1';
            lbl.textContent = labelText;
            if (req) {
                const star = document.createElement('span');
                star.className = 'text-danger ms-1';
                star.textContent = '*';
                lbl.appendChild(star);
            }
            col.appendChild(lbl);

            let el;
            if (type === 'textarea') {
                el = document.createElement('textarea');
                el.rows = 1;
                el.className = 'form-control form-control-sm';
            } else if (type === 'select') {
                el = document.createElement('select');
                el.className = 'form-select form-select-sm';
                const seenOpts = new Set();
                optionsRaw.split(',').map(function (s) { return s.trim(); }).filter(function (s) { return s !== ''; }).forEach(function (opt) {
                    if (seenOpts.has(opt)) return;
                    seenOpts.add(opt);
                    const o = document.createElement('option');
                    o.textContent = opt;
                    el.appendChild(o);
                });
            } else if (type === 'checkbox') {
                el = document.createElement('input');
                el.type = 'checkbox';
                el.className = 'form-check-input d-block';
            } else {
                el = document.createElement('input');
                el.type = (type === 'number' || type === 'date') ? type : 'text';
                el.className = 'form-control form-control-sm';
            }
            el.disabled = true;
            col.appendChild(el);
            preview.appendChild(col);
        });

        if (rendered === 0) {
            preview.textContent = 'Belum ada kolom tambahan (tetap bisa disimpan memakai 8 kolom standar).';
        }
    }

    document.querySelectorAll('.js-form-builder').forEach(function (form) {
        const container = form.querySelector('.js-field-rows');
        const addBtn = form.querySelector('.js-add-field-row');
        if (addBtn && container) {
            addBtn.addEventListener('click', function () {
                const nextIdx = parseInt(container.getAttribute('data-next-index') || '0', 10);
                container.appendChild(buildFieldRow(nextIdx));
                container.setAttribute('data-next-index', String(nextIdx + 1));
                syncOptionsVisibility(form);
                renderPreview(form);
            });
        }
        form.addEventListener('click', function (e) {
            const btn = e.target.closest('.js-remove-field-row');
            if (btn && container && container.querySelectorAll('.js-field-row').length > 1) {
                btn.closest('.js-field-row').remove();
                renderPreview(form);
            }
        });
        form.addEventListener('input', function () { renderPreview(form); });
        form.addEventListener('change', function () { syncOptionsVisibility(form); renderPreview(form); });
        syncOptionsVisibility(form);
        renderPreview(form);
    });
});
</script>
@endsection
