@extends('layouts.app')

@section('content')
@php
    $isCreateOld = old('_form_context') === 'create_template'
        && (string) old('_archive_unit_id', '') === (string) $unit->id;
    $isEditOld = old('_form_context') === 'edit_template'
        && (string) old('_archive_unit_id', '') === (string) $unit->id;
    $oldCreateItems = $isCreateOld && is_array(old('items'))
        ? array_values(old('items'))
        : [
            ['expected_label' => '', 'required' => '1', 'sort_order' => 1],
        ];

    $recoveryTarget = $isEditOld ? ($editRecoveryTemplate ?? null) : null;
    $oldEditLockRaw = $isEditOld ? old('lock_version') : null;
    $oldEditLockIsValidInt = is_scalar($oldEditLockRaw) && preg_match('/^[1-9][0-9]*$/', (string) $oldEditLockRaw) === 1;
    $oldEditVersionMatches = $recoveryTarget !== null
        && $oldEditLockIsValidInt
        && (int) $oldEditLockRaw === (int) $recoveryTarget['lock_version'];
    $oldEditVersionStale = $isEditOld && $recoveryTarget !== null && ! $oldEditVersionMatches;

    $editFormAction = $recoveryTarget !== null
        ? route('elabel.dynamic.dossier-templates.update', $recoveryTarget['id'])
        : '#';
    $editFormTemplateId = $recoveryTarget !== null ? (string) $recoveryTarget['id'] : '';
    $editFormLockVersion = $recoveryTarget !== null ? (string) $recoveryTarget['lock_version'] : '';
    $editFormNama = $oldEditVersionMatches
        ? (is_scalar(old('nama')) ? (string) old('nama') : '')
        : ($recoveryTarget['nama'] ?? '');
    $editFormDeskripsi = $oldEditVersionMatches
        ? (is_scalar(old('deskripsi')) ? (string) old('deskripsi') : '')
        : ($recoveryTarget['deskripsi'] ?? '');
    $editFormItems = $oldEditVersionMatches && is_array(old('items')) && ! empty(old('items'))
        ? array_values(old('items'))
        : ($recoveryTarget !== null ? ($recoveryTarget['items'] ?? []) : []);
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <nav aria-label="breadcrumb" class="mb-1">
                <ol class="breadcrumb small mb-0">
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dynamic.catalog.index') }}">Katalog Dokumen</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dynamic.dossiers.index') }}">Berkas Kegiatan</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Templat Berkas Kegiatan</li>
                </ol>
            </nav>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-collection me-2 text-primary"></i>Templat Berkas Kegiatan
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Kembali ke Berkas Kegiatan
            </a>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTemplateGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Templat
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateTemplate">
                <i class="bi bi-plus-lg me-1"></i>Buat Templat Baru
            </button>
        </div>
    </div>

    {{-- Panduan Ringkas & Perlindungan Snapshot (non-.alert agar tidak auto-close) --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <i class="bi bi-lightbulb-fill me-1"></i>
                <strong>Templat Berkas Kegiatan</strong> menyimpan daftar persyaratan standar yang dapat digunakan berulang kali saat membuat Berkas Kegiatan baru.
                Saat dipakai, sistem menyalin <strong>snapshot persyaratan</strong> (tanpa dokumen/lampiran) sehingga <strong>perubahan atau penonaktifan templat tidak pernah mengubah berkas kegiatan yang sudah dibuat</strong>.
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-info-emphasis" data-bs-toggle="modal" data-bs-target="#modalTemplateGuide">
                Pelajari Cara Kerja <i class="bi bi-arrow-right-short"></i>
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-circle me-1"></i>Periksa kembali isian formulir templat:</div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- Filter & Pencarian --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('elabel.dynamic.dossier-templates.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-6">
                    <label for="filter-tpl-q" class="form-label small fw-semibold mb-1">Cari Templat</label>
                    <input id="filter-tpl-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Kode templat, nama, atau deskripsi...">
                </div>
                <div class="col-6 col-md-3">
                    <label for="filter-tpl-status" class="form-label small fw-semibold mb-1">Status</label>
                    <select id="filter-tpl-status" name="status" class="form-select form-select-sm">
                        <option value="active" @selected(($filters['status'] ?? 'active') === 'active')>Aktif</option>
                        <option value="inactive" @selected(($filters['status'] ?? 'active') === 'inactive')>Nonaktif</option>
                        <option value="all" @selected(($filters['status'] ?? 'active') === 'all')>Semua</option>
                    </select>
                </div>
                <div class="col-6 col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-search me-1"></i>Terapkan
                    </button>
                    <a href="{{ route('elabel.dynamic.dossier-templates.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Daftar Templat --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-body border-bottom py-3 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-list-ul me-2 text-primary"></i>Daftar Templat Unit ({{ $templates->total() }})</h6>
        </div>

        @if($templates->isEmpty())
            <div class="card-body text-center py-5">
                @if(($totalUnitTemplates ?? 0) > 0 || ($hasActiveFilters ?? false))
                    <div class="mb-2 text-body-secondary"><i class="bi bi-search fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Tidak Ditemukan Templat</h6>
                    <p class="text-body-secondary small mb-3">
                        Tidak ada templat yang sesuai dengan filter atau kata kunci pencarian saat ini.
                    </p>
                    <a href="{{ route('elabel.dynamic.dossier-templates.index') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Atur Ulang Filter
                    </a>
                @else
                    <div class="mb-2 text-primary"><i class="bi bi-collection fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Belum Ada Templat Berkas Kegiatan pada Unit Ini</h6>
                    <p class="text-body-secondary small mb-3 mx-auto" style="max-width: 520px;">
                        Buat templat untuk kegiatan yang rutin dilaksanakan — misalnya <em>Perjalanan Dinas Pengukuran</em>, <em>Rapat Koordinasi</em>, atau <em>Pengadaan Peralatan</em> — agar petugas tidak perlu mengetik ulang daftar persyaratan setiap kali membuat berkas baru.
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateTemplate">
                            <i class="bi bi-plus-lg me-1"></i>Buat Templat Pertama
                        </button>
                        <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalTemplateGuide">
                            <i class="bi bi-question-circle me-1"></i>Baca Panduan Templat
                        </button>
                    </div>
                @endif
            </div>
        @else
            {{-- Desktop Table (>= 992px) --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Kode</th>
                            <th>Nama &amp; Deskripsi Templat</th>
                            <th>Persyaratan</th>
                            <th>Status</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($templates as $tpl)
                            @php
                                $reqCount = $tpl->items->where('required', true)->count();
                                $optCount = $tpl->items->where('required', false)->count();
                            @endphp
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-nowrap">{{ $tpl->kode }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $tpl->nama }}</div>
                                    @if($tpl->deskripsi)
                                        <div class="small text-body-secondary">{{ \Illuminate\Support\Str::limit($tpl->deskripsi, 100) }}</div>
                                    @endif
                                </td>
                                <td class="text-nowrap">
                                    <span class="badge bg-danger text-white">{{ $reqCount }} Wajib</span>
                                    <span class="badge bg-body-tertiary text-body border">{{ $optCount }} Opsional</span>
                                </td>
                                <td>
                                    @if($tpl->isActive())
                                        <span class="badge bg-success text-white">Aktif</span>
                                    @else
                                        <span class="badge bg-secondary text-white">Nonaktif</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <div class="d-inline-flex gap-1">
                                        <button type="button" class="btn btn-outline-primary btn-sm js-preview-template" data-template-id="{{ $tpl->id }}" data-bs-toggle="modal" data-bs-target="#modalPreviewTemplate">
                                            <i class="bi bi-eye me-1"></i>Pratinjau
                                        </button>
                                        @if($tpl->isActive())
                                            <button type="button" class="btn btn-outline-primary btn-sm js-edit-template" data-template-id="{{ $tpl->id }}" data-update-url="{{ route('elabel.dynamic.dossier-templates.update', $tpl) }}" data-bs-toggle="modal" data-bs-target="#modalEditTemplate">
                                                <i class="bi bi-pencil me-1"></i>Edit
                                            </button>
                                            <form method="POST" action="{{ route('elabel.dynamic.dossier-templates.deactivate', $tpl) }}" class="d-inline js-confirm-deactivate" data-confirm-title="Nonaktifkan Templat?" data-confirm-text="Templat &quot;{{ $tpl->nama }}&quot; tidak lagi muncul pada pilihan pembuatan kegiatan baru. Berkas kegiatan yang sudah dibuat dari templat ini tetap utuh.">
                                                @csrf
                                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                                <input type="hidden" name="lock_version" value="{{ $tpl->lock_version }}">
                                                <button type="submit" class="btn btn-outline-danger btn-sm">
                                                    <i class="bi bi-slash-circle me-1"></i>Nonaktifkan
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Mobile & Tablet Cards (< 992px) --}}
            <div class="d-lg-none p-2 d-flex flex-column gap-2">
                @foreach($templates as $tpl)
                    @php
                        $reqCount = $tpl->items->where('required', true)->count();
                        $optCount = $tpl->items->where('required', false)->count();
                    @endphp
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="font-monospace small fw-semibold">{{ $tpl->kode }}</span>
                            @if($tpl->isActive())
                                <span class="badge bg-success text-white">Aktif</span>
                            @else
                                <span class="badge bg-secondary text-white">Nonaktif</span>
                            @endif
                        </div>
                        <div class="fw-bold mb-1">{{ $tpl->nama }}</div>
                        @if($tpl->deskripsi)
                            <div class="small text-body-secondary mb-2">{{ $tpl->deskripsi }}</div>
                        @endif
                        <div class="mb-2 d-flex flex-wrap gap-1">
                            <span class="badge bg-danger text-white">{{ $reqCount }} Wajib</span>
                            <span class="badge bg-body text-body border">{{ $optCount }} Opsional</span>
                        </div>
                        <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                            <button type="button" class="btn btn-outline-primary btn-sm js-preview-template" data-template-id="{{ $tpl->id }}" data-bs-toggle="modal" data-bs-target="#modalPreviewTemplate">
                                <i class="bi bi-eye me-1"></i>Pratinjau
                            </button>
                            @if($tpl->isActive())
                                <button type="button" class="btn btn-outline-primary btn-sm js-edit-template" data-template-id="{{ $tpl->id }}" data-update-url="{{ route('elabel.dynamic.dossier-templates.update', $tpl) }}" data-bs-toggle="modal" data-bs-target="#modalEditTemplate">
                                    <i class="bi bi-pencil me-1"></i>Edit
                                </button>
                                <form method="POST" action="{{ route('elabel.dynamic.dossier-templates.deactivate', $tpl) }}" class="d-inline js-confirm-deactivate" data-confirm-title="Nonaktifkan Templat?" data-confirm-text="Templat &quot;{{ $tpl->nama }}&quot; tidak lagi muncul pada pilihan pembuatan kegiatan baru. Berkas kegiatan yang sudah dibuat dari templat ini tetap utuh.">
                                    @csrf
                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                    <input type="hidden" name="lock_version" value="{{ $tpl->lock_version }}">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-slash-circle me-1"></i>Nonaktifkan
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @if($templates->hasPages())
                <div class="card-footer bg-body border-top">{{ $templates->links() }}</div>
            @endif
        @endif
    </div>
</div>

{{-- Modal Buat Templat Baru --}}
<div class="modal fade" id="modalCreateTemplate" tabindex="-1" aria-labelledby="modalCreateTemplateLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form method="POST" action="{{ route('elabel.dynamic.dossier-templates.store') }}" class="modal-content border-0 shadow rounded-4 bg-body text-body">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <input type="hidden" name="_form_context" value="create_template">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalCreateTemplateLabel"><i class="bi bi-plus-circle me-2 text-primary"></i>Buat Templat Berkas Kegiatan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-2 px-3 mb-3 small">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Susun daftar persyaratan standar untuk kegiatan berulang. Templat hanya menyimpan nama persyaratan, sifat <strong>Wajib/Opsional</strong>, dan urutan tampilan — tidak menyimpan berkas PDF maupun data sensitif.
                </div>
                <div class="mb-3">
                    <label for="tpl-create-nama" class="form-label small fw-semibold">Nama Templat <span class="text-danger">*</span></label>
                    <input id="tpl-create-nama" type="text" name="nama" value="{{ $isCreateOld ? old('nama') : '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Perjalanan Dinas Pengukuran">
                </div>
                <div class="mb-3">
                    <label for="tpl-create-deskripsi" class="form-label small fw-semibold">Deskripsi (Opsional)</label>
                    <textarea id="tpl-create-deskripsi" name="deskripsi" rows="2" class="form-control form-control-sm" maxlength="2000" placeholder="Penjelasan singkat kapan templat ini digunakan...">{{ $isCreateOld ? old('deskripsi') : '' }}</textarea>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label small fw-semibold mb-0">Daftar Persyaratan Dokumen <span class="text-danger">*</span> <span class="text-body-secondary fw-normal">(maks. 50)</span></label>
                    <button type="button" class="btn btn-outline-primary btn-sm js-add-template-row" data-target="#createTemplateItemsBody" data-limit-msg="#createTemplateLimitMsg">
                        <i class="bi bi-plus-lg me-1"></i>Tambah Baris
                    </button>
                </div>
                <div id="createTemplateLimitMsg" class="d-none small text-warning-emphasis mb-2">
                    <i class="bi bi-info-circle me-1"></i>Batas maksimal 50 persyaratan per templat telah tercapai.
                </div>
                <div id="createTemplateItemsBody" class="d-flex flex-column gap-2">
                    @foreach($oldCreateItems as $idx => $row)
                        <div class="row g-2 align-items-center border rounded-3 p-2 bg-body-tertiary js-template-item-row">
                            <div class="col-12 col-md-6">
                                <input type="text" name="items[{{ $idx }}][expected_label]" value="{{ $row['expected_label'] ?? '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Surat Tugas">
                            </div>
                            <div class="col-6 col-md-3">
                                <select name="items[{{ $idx }}][required]" class="form-select form-select-sm">
                                    <option value="1" @selected((string) ($row['required'] ?? '1') === '1')>Wajib</option>
                                    <option value="0" @selected((string) ($row['required'] ?? '1') === '0')>Opsional</option>
                                </select>
                            </div>
                            <div class="col-4 col-md-2">
                                <input type="number" name="items[{{ $idx }}][sort_order]" value="{{ $row['sort_order'] ?? ($idx + 1) }}" class="form-control form-control-sm" min="0" max="9999" title="Urutan">
                            </div>
                            <div class="col-2 col-md-1 text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-template-row" title="Hapus Baris"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Simpan Templat</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Edit Templat --}}
<div class="modal fade" id="modalEditTemplate" tabindex="-1" aria-labelledby="modalEditTemplateLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <form id="formEditTemplate" method="POST" action="{{ $editFormAction }}" class="modal-content border-0 shadow rounded-4 bg-body text-body">
            @csrf
            @method('PATCH')
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <input type="hidden" name="_form_context" value="edit_template">
            <input type="hidden" name="_form_template_id" id="editTemplateIdInput" value="{{ $editFormTemplateId }}">
            <input type="hidden" name="lock_version" id="editTemplateLockVersion" value="{{ $editFormLockVersion }}">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalEditTemplateLabel"><i class="bi bi-pencil-square me-2 text-primary"></i>Edit Templat Berkas Kegiatan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                @if($oldEditVersionStale)
                    <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-2 px-3 mb-3 small">
                        <i class="bi bi-exclamation-octagon-fill me-1"></i>
                        <strong>Versi data templat sebelumnya sudah kedaluwarsa atau tidak valid.</strong> Data terbaru dari server ditampilkan agar perubahan petugas lain tidak tertimpa.
                    </div>
                @endif
                <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-2 px-3 mb-3 small">
                    <i class="bi bi-shield-check me-1"></i>
                    Perubahan templat hanya berlaku untuk Berkas Kegiatan baru yang dibuat setelah ini. Berkas kegiatan yang sudah ada tetap mempertahankan persyaratan asalnya.
                </div>
                <div class="mb-3">
                    <label for="tpl-edit-nama" class="form-label small fw-semibold">Nama Templat <span class="text-danger">*</span></label>
                    <input id="tpl-edit-nama" type="text" name="nama" value="{{ $editFormNama }}" class="form-control form-control-sm" required maxlength="255">
                </div>
                <div class="mb-3">
                    <label for="tpl-edit-deskripsi" class="form-label small fw-semibold">Deskripsi (Opsional)</label>
                    <textarea id="tpl-edit-deskripsi" name="deskripsi" rows="2" class="form-control form-control-sm" maxlength="2000">{{ $editFormDeskripsi }}</textarea>
                </div>
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <label class="form-label small fw-semibold mb-0">Daftar Persyaratan Dokumen <span class="text-danger">*</span> <span class="text-body-secondary fw-normal">(maks. 50)</span></label>
                    <button type="button" class="btn btn-outline-primary btn-sm js-add-template-row" data-target="#editTemplateItemsBody" data-limit-msg="#editTemplateLimitMsg">
                        <i class="bi bi-plus-lg me-1"></i>Tambah Baris
                    </button>
                </div>
                <div id="editTemplateLimitMsg" class="d-none small text-warning-emphasis mb-2">
                    <i class="bi bi-info-circle me-1"></i>Batas maksimal 50 persyaratan per templat telah tercapai.
                </div>
                <div id="editTemplateItemsBody" class="d-flex flex-column gap-2">
                    @foreach($editFormItems as $idx => $row)
                        @php
                            $rowReq = array_key_exists('required', (array) $row)
                                ? (is_bool($row['required']) ? ($row['required'] ? '1' : '0') : (string) $row['required'])
                                : '1';
                        @endphp
                        <div class="row g-2 align-items-center border rounded-3 p-2 bg-body-tertiary js-template-item-row">
                            <div class="col-12 col-md-6">
                                <input type="text" name="items[{{ $idx }}][expected_label]" value="{{ $row['expected_label'] ?? '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Surat Tugas">
                            </div>
                            <div class="col-6 col-md-3">
                                <select name="items[{{ $idx }}][required]" class="form-select form-select-sm">
                                    <option value="1" @selected($rowReq === '1')>Wajib</option>
                                    <option value="0" @selected($rowReq === '0')>Opsional</option>
                                </select>
                            </div>
                            <div class="col-4 col-md-2">
                                <input type="number" name="items[{{ $idx }}][sort_order]" value="{{ $row['sort_order'] ?? ($idx + 1) }}" class="form-control form-control-sm" min="0" max="9999" title="Urutan">
                            </div>
                            <div class="col-2 col-md-1 text-end">
                                <button type="button" class="btn btn-outline-danger btn-sm js-remove-template-row" title="Hapus Baris"><i class="bi bi-trash"></i></button>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Pratinjau Templat --}}
<div class="modal fade" id="modalPreviewTemplate" tabindex="-1" aria-labelledby="modalPreviewTemplateLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalPreviewTemplateLabel"><i class="bi bi-eye me-2 text-primary"></i>Pratinjau Templat</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="d-flex justify-content-between align-items-center mb-1">
                    <span id="previewTplKode" class="font-monospace text-body-secondary"></span>
                    <span id="previewTplStatus" class="badge"></span>
                </div>
                <h6 id="previewTplNama" class="fw-bold mb-1"></h6>
                <p id="previewTplDesc" class="text-body-secondary mb-3"></p>
                <div class="fw-semibold mb-2">Daftar Persyaratan:</div>
                <ol id="previewTplItems" class="ps-3 mb-0"></ol>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

{{-- Modal Panduan Templat --}}
<div class="modal fade" id="modalTemplateGuide" tabindex="-1" aria-labelledby="modalTemplateGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalTemplateGuideLabel"><i class="bi bi-book-half me-2 text-primary"></i>Panduan Templat Berkas Kegiatan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-info-circle-fill me-1"></i>Manfaat Templat Berkas Kegiatan</div>
                    <div>Templat membantu unit Anda menyiapkan daftar persyaratan dokumen standar sekali saja, lalu menggunakannya berulang kali saat membuat Berkas Kegiatan baru tanpa mengetik ulang setiap persyaratan.</div>
                </div>
                <div class="row g-3 mb-3">
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                            <div class="fw-bold mb-1">Buat Manual vs Gunakan Templat</div>
                            <ul class="mb-0 ps-3 text-body-secondary">
                                <li><strong>Buat Manual:</strong> menambahkan persyaratan satu per satu sesuai kebutuhan khusus kegiatan.</li>
                                <li><strong>Gunakan Templat:</strong> memilih templat aktif, melihat pratinjau persyaratan, lalu seluruh persyaratan otomatis tersedia saat berkas disimpan dan tetap dapat ditambah/diubah per kegiatan.</li>
                            </ul>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="border rounded-3 p-3 h-100 bg-body-tertiary">
                            <div class="fw-bold mb-1">Contoh Templat Pemerintahan</div>
                            <ul class="mb-0 ps-3 text-body-secondary">
                                <li><strong>Perjalanan Dinas Pengukuran:</strong> Surat Tugas, SPD, Laporan Hasil, BA Pengukuran, Hasil Pengukuran (Wajib); Dokumentasi Foto (Opsional).</li>
                                <li><strong>Rapat Koordinasi:</strong> Undangan, Daftar Hadir, Notulen (Wajib); Foto Rapat (Opsional).</li>
                                <li><strong>Pengadaan Peralatan:</strong> KAK, SPK/Kontrak, BAST (Wajib); Brosur/Pendukung (Opsional).</li>
                            </ul>
                        </div>
                    </div>
                </div>
                <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-3 mb-0">
                    <div class="fw-semibold mb-1"><i class="bi bi-shield-lock me-1"></i>Perlindungan Riwayat &amp; Keamanan</div>
                    <ul class="mb-0 ps-3">
                        <li>Templat hanya menyimpan daftar persyaratan (label, wajib/opsional, urutan) — <strong>tidak pernah menyalin dokumen aktual, lampiran, tautan, atau data sensitif</strong>.</li>
                        <li>Mengubah atau menonaktifkan templat <strong>tidak memengaruhi</strong> berkas kegiatan yang sudah pernah dibuat sebelumnya.</li>
                        <li>Setiap templat bersifat terisolasi per unit pengelola arsip.</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-primary btn-sm px-3" data-bs-dismiss="modal">Saya Mengerti</button>
            </div>
        </div>
    </div>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const templatePayloads = @json($templatePayloads ?? []);

    function buildItemRowHtml(index, item) {
        const label = item && item.expected_label ? String(item.expected_label) : '';
        const isReq = !item || item.required === true || String(item.required) === '1';
        const sort = item && item.sort_order !== undefined && item.sort_order !== null ? String(item.sort_order) : String(index + 1);

        const row = document.createElement('div');
        row.className = 'row g-2 align-items-center border rounded-3 p-2 bg-body-tertiary js-template-item-row';

        const colLabel = document.createElement('div');
        colLabel.className = 'col-12 col-md-6';
        const inpLabel = document.createElement('input');
        inpLabel.type = 'text';
        inpLabel.name = 'items[' + index + '][expected_label]';
        inpLabel.value = label;
        inpLabel.className = 'form-control form-control-sm';
        inpLabel.required = true;
        inpLabel.maxLength = 255;
        inpLabel.placeholder = 'Contoh: Surat Tugas';
        colLabel.appendChild(inpLabel);

        const colReq = document.createElement('div');
        colReq.className = 'col-6 col-md-3';
        const selReq = document.createElement('select');
        selReq.name = 'items[' + index + '][required]';
        selReq.className = 'form-select form-select-sm';
        const opt1 = document.createElement('option');
        opt1.value = '1';
        opt1.textContent = 'Wajib';
        opt1.selected = isReq;
        const opt0 = document.createElement('option');
        opt0.value = '0';
        opt0.textContent = 'Opsional';
        opt0.selected = !isReq;
        selReq.appendChild(opt1);
        selReq.appendChild(opt0);
        colReq.appendChild(selReq);

        const colSort = document.createElement('div');
        colSort.className = 'col-4 col-md-2';
        const inpSort = document.createElement('input');
        inpSort.type = 'number';
        inpSort.name = 'items[' + index + '][sort_order]';
        inpSort.value = sort;
        inpSort.className = 'form-control form-control-sm';
        inpSort.min = '0';
        inpSort.max = '9999';
        colSort.appendChild(inpSort);

        const colDel = document.createElement('div');
        colDel.className = 'col-2 col-md-1 text-end';
        const btnDel = document.createElement('button');
        btnDel.type = 'button';
        btnDel.className = 'btn btn-outline-danger btn-sm js-remove-template-row';
        btnDel.title = 'Hapus Baris';
        btnDel.innerHTML = '<i class="bi bi-trash"></i>';
        colDel.appendChild(btnDel);

        row.appendChild(colLabel);
        row.appendChild(colReq);
        row.appendChild(colSort);
        row.appendChild(colDel);

        return row;
    }

    function reindexRows(container) {
        if (!container) return;
        const rows = container.querySelectorAll('.js-template-item-row');
        rows.forEach(function (row, idx) {
            const l = row.querySelector('input[type="text"]');
            const s = row.querySelector('select');
            const n = row.querySelector('input[type="number"]');
            if (l) l.name = 'items[' + idx + '][expected_label]';
            if (s) s.name = 'items[' + idx + '][required]';
            if (n) n.name = 'items[' + idx + '][sort_order]';
        });
    }

    const MAX_TEMPLATE_ITEMS = 50;

    function syncRowLimitForContainer(container) {
        if (!container || !container.id) return;
        const count = container.querySelectorAll('.js-template-item-row').length;
        const atLimit = count >= MAX_TEMPLATE_ITEMS;
        document.querySelectorAll('.js-add-template-row[data-target="#' + container.id + '"]').forEach(function (btn) {
            btn.disabled = atLimit;
            const msgSel = btn.dataset.limitMsg;
            if (msgSel) {
                const msgEl = document.querySelector(msgSel);
                if (msgEl) msgEl.classList.toggle('d-none', !atLimit);
            }
        });
    }

    document.querySelectorAll('.js-add-template-row').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const container = document.querySelector(btn.dataset.target || '');
            if (!container) return;
            const idx = container.querySelectorAll('.js-template-item-row').length;
            if (idx >= MAX_TEMPLATE_ITEMS) {
                syncRowLimitForContainer(container);
                return;
            }
            container.appendChild(buildItemRowHtml(idx, { expected_label: '', required: true, sort_order: idx + 1 }));
            syncRowLimitForContainer(container);
        });
    });

    document.addEventListener('click', function (ev) {
        const rmBtn = ev.target.closest('.js-remove-template-row');
        if (!rmBtn) return;
        const row = rmBtn.closest('.js-template-item-row');
        const container = row ? row.parentElement : null;
        if (!row || !container) return;
        if (container.querySelectorAll('.js-template-item-row').length <= 1) {
            return;
        }
        row.remove();
        reindexRows(container);
        syncRowLimitForContainer(container);
    });

    // Preview modal
    document.querySelectorAll('.js-preview-template').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const tpl = templatePayloads[String(btn.dataset.templateId || '')];
            if (!tpl) return;
            document.getElementById('previewTplKode').textContent = tpl.kode;
            const stEl = document.getElementById('previewTplStatus');
            stEl.textContent = tpl.status_label;
            stEl.className = 'badge ' + (tpl.active ? 'bg-success text-white' : 'bg-secondary text-white');
            document.getElementById('previewTplNama').textContent = tpl.nama;
            document.getElementById('previewTplDesc').textContent = tpl.deskripsi || 'Tidak ada deskripsi tambahan.';
            const listEl = document.getElementById('previewTplItems');
            listEl.innerHTML = '';
            (tpl.items || []).forEach(function (it) {
                const li = document.createElement('li');
                li.className = 'mb-1';
                const sp = document.createElement('span');
                sp.textContent = it.expected_label + ' ';
                const b = document.createElement('span');
                b.className = it.required ? 'badge bg-danger text-white' : 'badge bg-body-tertiary text-body border';
                b.textContent = it.required ? 'Wajib' : 'Opsional';
                li.appendChild(sp);
                li.appendChild(b);
                listEl.appendChild(li);
            });
        });
    });

    // Edit modal
    const editForm = document.getElementById('formEditTemplate');
    const editBody = document.getElementById('editTemplateItemsBody');
    document.querySelectorAll('.js-edit-template').forEach(function (btn) {
        btn.addEventListener('click', function () {
            const tpl = templatePayloads[String(btn.dataset.templateId || '')];
            if (!tpl || !editForm || !editBody) return;
            editForm.setAttribute('action', btn.dataset.updateUrl || '#');
            document.getElementById('editTemplateIdInput').value = String(tpl.id);
            document.getElementById('editTemplateLockVersion').value = String(tpl.lock_version);
            document.getElementById('tpl-edit-nama').value = tpl.nama || '';
            document.getElementById('tpl-edit-deskripsi').value = tpl.deskripsi || '';
            editBody.innerHTML = '';
            (tpl.items || []).forEach(function (it, idx) {
                editBody.appendChild(buildItemRowHtml(idx, it));
            });
            if (editBody.children.length === 0) {
                editBody.appendChild(buildItemRowHtml(0, { expected_label: '', required: true, sort_order: 1 }));
            }
            syncRowLimitForContainer(editBody);
        });
    });

    // Confirm deactivate
    document.querySelectorAll('.js-confirm-deactivate').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.dataset.confirmed === '1') return;
            ev.preventDefault();
            const title = form.dataset.confirmTitle || 'Nonaktifkan Templat?';
            const text = form.dataset.confirmText || 'Apakah Anda yakin ingin menonaktifkan templat ini?';
            if (window.Swal && typeof window.Swal.fire === 'function') {
                window.Swal.fire({
                    title: title,
                    text: text,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Nonaktifkan',
                    cancelButtonText: 'Batal',
                    focusCancel: true,
                    reverseButtons: true,
                    confirmButtonColor: '#DC2626'
                }).then(function (result) {
                    if (result.isConfirmed) {
                        form.dataset.confirmed = '1';
                        form.submit();
                    }
                });
            } else if (typeof window.confirm === 'function') {
                if (window.confirm(title + '\n\n' + text)) {
                    form.dataset.confirmed = '1';
                    form.submit();
                }
            }
        });
    });

    syncRowLimitForContainer(document.getElementById('createTemplateItemsBody'));
    syncRowLimitForContainer(document.getElementById('editTemplateItemsBody'));

    @if($errors->any() && $isCreateOld)
        const createModalEl = document.getElementById('modalCreateTemplate');
        if (createModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(createModalEl).show();
        }
    @elseif($errors->any() && $isEditOld && $recoveryTarget !== null)
        const editModalEl = document.getElementById('modalEditTemplate');
        if (editModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(editModalEl).show();
        }
    @endif
});
</script>
@endpush
@endsection
