@extends('layouts.app')

@section('content')
@php
    $isCreateOld = old('_form_context') === 'create_dossier';
    $selectedMode = $isCreateOld ? old('creation_mode', 'manual') : 'manual';
    $selectedTemplateId = $isCreateOld ? (string) old('template_id', '') : '';
    $selectedTemplateLockVersion = $isCreateOld && is_scalar(old('template_lock_version'))
        ? (string) old('template_lock_version', '')
        : '';
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-folder2-open me-2 text-primary"></i>Berkas Kegiatan Unit
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if($dossierTemplateEnabled ?? false)
                <a href="{{ route('elabel.dynamic.dossier-templates.index') }}" class="btn btn-outline-primary btn-sm">
                    <i class="bi bi-collection me-1"></i>Kelola Templat
                </a>
            @endif
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalDossierGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Penggunaan
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateDossier">
                <i class="bi bi-plus-lg me-1"></i>Tambah Berkas Kegiatan
            </button>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold text-body-secondary" href="{{ route('elabel.dynamic.catalog.index') }}">
                <i class="bi bi-file-earmark-text me-1"></i>Daftar Dokumen
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link active fw-semibold" href="{{ route('elabel.dynamic.dossiers.index') }}" aria-current="page">
                <i class="bi bi-folder2-open me-1"></i>Berkas Kegiatan
            </a>
        </li>
    </ul>

    {{-- Penjelasan Singkat & Panduan Alur 5 Langkah (Informatif, non-.alert agar tidak auto-close) --}}
    <div class="bg-body-tertiary border rounded-4 p-3 mb-3 small">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <i class="bi bi-info-circle-fill text-primary me-1"></i>
                <strong>Berkas Kegiatan</strong> digunakan untuk mengelompokkan dokumen yang berkaitan dengan satu kegiatan dan memantau kelengkapan administrasinya.
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold" data-bs-toggle="modal" data-bs-target="#modalDossierGuide">
                Lihat Contoh &amp; Panduan <i class="bi bi-arrow-right-short"></i>
            </button>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2 text-body-secondary">
            <span class="badge bg-body text-body border fw-normal py-1 px-2">1. Buat Kegiatan</span>
            <i class="bi bi-chevron-right small d-none d-sm-inline"></i>
            <span class="badge bg-body text-body border fw-normal py-1 px-2">2. Tambah Persyaratan</span>
            <i class="bi bi-chevron-right small d-none d-sm-inline"></i>
            <span class="badge bg-body text-body border fw-normal py-1 px-2">3. Tautkan Dokumen</span>
            <i class="bi bi-chevron-right small d-none d-sm-inline"></i>
            <span class="badge bg-body text-body border fw-normal py-1 px-2">4. Periksa Kelengkapan</span>
            <i class="bi bi-chevron-right small d-none d-sm-inline"></i>
            <span class="badge bg-body text-body border fw-normal py-1 px-2">5. Tutup Kegiatan</span>
        </div>
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small" role="alert">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-circle-fill me-1"></i>Periksa kembali isian formulir:</div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route('elabel.dynamic.dossiers.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-3 bg-body">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="filter-q" class="form-label small fw-semibold mb-1">Pencarian</label>
                <input id="filter-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Kode / Nama kegiatan / Keterangan">
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-tahun" class="form-label small fw-semibold mb-1">Tahun</label>
                <select id="filter-tahun" name="tahun" class="form-select form-select-sm">
                    <option value="">Semua Tahun</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" @selected(($filters['tahun'] ?? '') == $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-status" class="form-label small fw-semibold mb-1">Status Kegiatan</label>
                <select id="filter-status" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="draf" @selected(($filters['status'] ?? '') === 'draf')>Draf</option>
                    <option value="aktif" @selected(($filters['status'] ?? '') === 'aktif')>Aktif</option>
                    <option value="ditutup" @selected(($filters['status'] ?? '') === 'ditutup')>Ditutup</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-completeness" class="form-label small fw-semibold mb-1">Kelengkapan</label>
                <select id="filter-completeness" name="completeness" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="belum_dinilai" @selected(($filters['completeness'] ?? '') === 'belum_dinilai')>Belum Dinilai</option>
                    <option value="belum_lengkap" @selected(($filters['completeness'] ?? '') === 'belum_lengkap')>Belum Lengkap</option>
                    <option value="lengkap" @selected(($filters['completeness'] ?? '') === 'lengkap')>Lengkap</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm rounded-4 bg-body">
        @if($dossiers->isEmpty())
            <div class="card-body text-center py-5">
                @if($hasActiveFilters ?? false)
                    <div class="mb-2 text-body-secondary"><i class="bi bi-search fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Tidak Ditemukan Berkas Kegiatan</h6>
                    <p class="text-body-secondary small mb-3">
                        Tidak ada berkas kegiatan yang sesuai dengan filter atau kata kunci pencarian saat ini.
                    </p>
                    <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Atur Ulang Filter
                    </a>
                @else
                    <div class="mb-2 text-primary"><i class="bi bi-folder-plus fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Belum Ada Berkas Kegiatan pada Unit Ini</h6>
                    <p class="text-body-secondary small mb-3 mx-auto" style="max-width: 480px;">
                        Mulai dengan membuat berkas untuk satu kegiatan (misalnya <em>Perjalanan Dinas Pengukuran</em>). Setelah disimpan, Anda dapat menentukan persyaratan dokumen dan menautkan arsip terkait.
                    </p>
                    <div class="d-flex justify-content-center flex-wrap gap-2">
                        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateDossier">
                            <i class="bi bi-plus-lg me-1"></i>Buat Berkas Kegiatan Pertama
                        </button>
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalDossierGuide">
                            <i class="bi bi-question-circle me-1"></i>Baca Panduan
                        </button>
                    </div>
                @endif
            </div>
        @else
            {{-- Tampilan Desktop / Tablet --}}
            <div class="table-responsive d-none d-md-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Kode Berkas</th>
                            <th>Nama Kegiatan</th>
                            <th>Penanggung Jawab</th>
                            <th>Status</th>
                            <th style="min-width: 210px;">Progres Kelengkapan</th>
                            <th>Dibuat (WITA)</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($dossiers as $dossier)
                            @php($progress = $dossier->getAttribute('progress_summary') ?? ['status' => 'belum_dinilai', 'label' => 'Belum Dinilai', 'percent' => null, 'required_fulfilled' => 0, 'required_total' => 0])
                            <tr>
                                <td class="ps-3 font-monospace small fw-semibold text-nowrap">{{ $dossier->kode }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $dossier->nama }}</div>
                                    <small class="text-body-secondary">Tahun {{ $dossier->tahun }}</small>
                                </td>
                                <td class="small">{{ $dossier->responsibleUser?->name ?? '-' }}</td>
                                <td>
                                    @if($dossier->status === 'ditutup')
                                        <span class="badge bg-secondary text-white"><i class="bi bi-lock-fill me-1"></i>Ditutup</span>
                                    @elseif($dossier->status === 'aktif')
                                        <span class="badge bg-primary text-white">Aktif</span>
                                    @else
                                        <span class="badge bg-body-tertiary text-body border">Draf</span>
                                    @endif
                                </td>
                                <td>
                                    @if($progress['status'] === 'belum_dinilai')
                                        <span class="badge bg-body-tertiary text-body-secondary border">Belum Dinilai</span>
                                        <div class="small text-body-secondary">Belum ada syarat wajib</div>
                                    @elseif($progress['status'] === 'lengkap')
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px;">
                                                <div class="progress-bar bg-success" role="progressbar" style="width: 100%" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="badge bg-success text-white">Lengkap (100%)</span>
                                        </div>
                                        <small class="text-body-secondary">{{ $progress['required_fulfilled'] }} dari {{ $progress['required_total'] }} wajib terpenuhi</small>
                                    @else
                                        <div class="d-flex align-items-center gap-2">
                                            <div class="progress flex-grow-1" style="height: 6px;">
                                                <div class="progress-bar bg-warning" role="progressbar" style="width: {{ (int) ($progress['percent'] ?? 0) }}%" aria-valuenow="{{ (int) ($progress['percent'] ?? 0) }}" aria-valuemin="0" aria-valuemax="100"></div>
                                            </div>
                                            <span class="badge bg-warning text-dark">{{ (int) ($progress['percent'] ?? 0) }}%</span>
                                        </div>
                                        <small class="text-body-secondary">{{ $progress['required_fulfilled'] }} dari {{ $progress['required_total'] }} wajib · Belum Lengkap</small>
                                    @endif
                                </td>
                                <td class="small text-body-secondary text-nowrap">
                                    {{ $dossier->created_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') ?? '-' }}
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <a href="{{ route('elabel.dynamic.dossiers.show', $dossier) }}" class="btn btn-sm btn-primary">
                                        <i class="bi bi-eye me-1"></i>Detail
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tampilan Mobile (Kartu Responsif Tanpa Geser Horizontal) --}}
            <div class="d-md-none p-2 d-flex flex-column gap-2">
                @foreach($dossiers as $dossier)
                    @php($progress = $dossier->getAttribute('progress_summary') ?? ['status' => 'belum_dinilai', 'label' => 'Belum Dinilai', 'percent' => null, 'required_fulfilled' => 0, 'required_total' => 0])
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="font-monospace small fw-semibold">{{ $dossier->kode }}</span>
                            @if($dossier->status === 'ditutup')
                                <span class="badge bg-secondary text-white"><i class="bi bi-lock-fill me-1"></i>Ditutup</span>
                            @elseif($dossier->status === 'aktif')
                                <span class="badge bg-primary text-white">Aktif</span>
                            @else
                                <span class="badge bg-body text-body border">Draf</span>
                            @endif
                        </div>
                        <div class="fw-bold mb-1">{{ $dossier->nama }}</div>
                        <div class="small text-body-secondary mb-2">
                            Tahun {{ $dossier->tahun }} · PJ: {{ $dossier->responsibleUser?->name ?? '-' }}
                        </div>
                        <div class="mb-2">
                            @if($progress['status'] === 'belum_dinilai')
                                <span class="badge bg-body text-body-secondary border">Belum Dinilai (belum ada syarat wajib)</span>
                            @elseif($progress['status'] === 'lengkap')
                                <span class="badge bg-success text-white">100% Lengkap ({{ $progress['required_fulfilled'] }}/{{ $progress['required_total'] }} wajib)</span>
                            @else
                                <span class="badge bg-warning text-dark">{{ (int) ($progress['percent'] ?? 0) }}% · {{ $progress['required_fulfilled'] }}/{{ $progress['required_total'] }} wajib</span>
                            @endif
                        </div>
                        <div class="d-flex justify-content-between align-items-center">
                            <small class="text-body-secondary">{{ $dossier->created_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</small>
                            <a href="{{ route('elabel.dynamic.dossiers.show', $dossier) }}" class="btn btn-sm btn-primary">
                                <i class="bi bi-eye me-1"></i>Buka Detail
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>

            @if($dossiers->hasPages())
                <div class="card-footer bg-body border-top">{{ $dossiers->links() }}</div>
            @endif
        @endif
    </div>
</div>

{{-- Modal Tambah Berkas Kegiatan --}}
<div class="modal fade" id="modalCreateDossier" tabindex="-1" aria-labelledby="modalCreateDossierLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('elabel.dynamic.dossiers.store') }}" class="modal-content border-0 shadow rounded-4 bg-body text-body">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <input type="hidden" name="_form_context" value="create_dossier">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalCreateDossierLabel">
                    <i class="bi bi-folder-plus me-2 text-primary"></i>Tambah Berkas Kegiatan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-2 px-3 mb-3 small">
                    <i class="bi bi-info-circle-fill me-1"></i>
                    Kode berkas (<span class="font-monospace">BK-TAHUN-XXXXXX</span>) dibuat otomatis dan unik oleh sistem. Setelah kegiatan disimpan, Anda dapat menambahkan persyaratan dan menautkan dokumen terkait.
                </div>
                @if($dossierTemplateEnabled ?? false)
                    <div class="mb-3 p-2 px-3 border rounded-3 bg-body-tertiary">
                        <div class="small fw-semibold mb-2">Cara Pembuatan Berkas Kegiatan</div>
                        <div class="d-flex flex-wrap gap-3">
                            <div class="form-check">
                                <input class="form-check-input js-creation-mode" type="radio" name="creation_mode" id="mode-manual" value="manual" @checked($selectedMode !== 'template')>
                                <label class="form-check-label small fw-semibold" for="mode-manual">Buat Manual</label>
                            </div>
                            <div class="form-check">
                                <input class="form-check-input js-creation-mode" type="radio" name="creation_mode" id="mode-template" value="template" @checked($selectedMode === 'template')>
                                <label class="form-check-label small fw-semibold" for="mode-template">Gunakan Templat</label>
                            </div>
                        </div>
                        <div class="form-text small mt-1">
                            <strong>Buat Manual</strong> menyusun persyaratan sendiri dari awal. <strong>Gunakan Templat</strong> menyalin otomatis daftar persyaratan standar sebagai <em>snapshot</em> dan tetap dapat diubah setelah disimpan.
                        </div>

                        <div id="templatePickerSection" class="mt-3 {{ $selectedMode === 'template' ? '' : 'd-none' }}">
                            @if(empty($activeTemplates ?? []))
                                <div class="border rounded-3 p-2 bg-body small text-body-secondary">
                                    <i class="bi bi-collection me-1"></i>Belum ada templat aktif pada unit ini.
                                    <a href="{{ route('elabel.dynamic.dossier-templates.index') }}" class="fw-semibold text-decoration-none">Buat templat sekarang</a> atau pilih <strong>Buat Manual</strong>.
                                </div>
                            @else
                                <label for="create-template-id" class="form-label small fw-semibold">Pilih Templat Persyaratan <span class="text-danger">*</span></label>
                                <input type="hidden" name="template_lock_version" id="create-template-lock-version" value="{{ $selectedTemplateLockVersion }}">
                                <select id="create-template-id" name="template_id" class="form-select form-select-sm">
                                    <option value="">— Pilih templat kegiatan —</option>
                                    @foreach($activeTemplates as $tpl)
                                        <option value="{{ $tpl['id'] }}" @selected($selectedTemplateId === (string) $tpl['id'])>
                                            [{{ $tpl['kode'] }}] {{ $tpl['nama'] }} ({{ $tpl['required_count'] }} Wajib, {{ $tpl['optional_count'] }} Opsional)
                                        </option>
                                    @endforeach
                                </select>
                                <div id="createTemplateVersionWarning" class="mt-2 d-none bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-2 small">
                                    <div class="fw-semibold mb-1"><i class="bi bi-exclamation-triangle-fill me-1"></i>Pratinjau Templat Telah Berubah</div>
                                    <div class="mb-2">Templat ini telah diperbarui oleh petugas lain sejak formulir dibuka. Tinjau ulang daftar persyaratan terbaru di bawah sebelum menyimpan.</div>
                                    <button type="button" id="btnAcceptLatestTemplatePreview" class="btn btn-warning btn-sm fw-semibold">
                                        <i class="bi bi-check2-circle me-1"></i>Gunakan Pratinjau Terbaru
                                    </button>
                                </div>
                                <div id="createTemplatePreview" class="mt-2 d-none border rounded-3 p-2 bg-body small">
                                    <div class="fw-semibold mb-1"><i class="bi bi-list-check me-1 text-primary"></i>Pratinjau Persyaratan Templat</div>
                                    <div id="createTemplatePreviewDesc" class="text-body-secondary mb-2"></div>
                                    <ol id="createTemplatePreviewList" class="mb-2 ps-3"></ol>
                                    <div class="text-body-secondary" style="font-size: 0.78rem;">
                                        <i class="bi bi-shield-check me-1 text-success"></i>Hanya daftar persyaratan yang disalin (tanpa dokumen/lampiran). Perubahan templat di kemudian hari tidak memengaruhi berkas kegiatan ini.
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>
                @endif
                <div class="mb-3">
                    <label for="create-nama" class="form-label small fw-semibold">Nama Kegiatan <span class="text-danger">*</span></label>
                    <input id="create-nama" type="text" name="nama" value="{{ $isCreateOld ? old('nama') : '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Perjalanan Dinas Pengukuran Dampelas">
                    <div class="form-text small">Gunakan nama kegiatan yang jelas agar mudah ditemukan kembali.</div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="create-tahun" class="form-label small fw-semibold">Tahun Pelaksanaan <span class="text-danger">*</span></label>
                        <input id="create-tahun" type="number" name="tahun" value="{{ $isCreateOld ? old('tahun', date('Y')) : date('Y') }}" class="form-control form-control-sm" required min="1900" max="2100">
                    </div>
                    <div class="col-6">
                        <label for="create-status" class="form-label small fw-semibold">Status Awal</label>
                        <select id="create-status" name="status" class="form-select form-select-sm">
                            <option value="aktif" @selected(($isCreateOld ? old('status', 'aktif') : 'aktif') === 'aktif')>Aktif (Kegiatan Berjalan)</option>
                            <option value="draf" @selected(($isCreateOld ? old('status', 'aktif') : 'aktif') === 'draf')>Draf (Persiapan)</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="create-responsible" class="form-label small fw-semibold">Penanggung Jawab Kegiatan</label>
                    <select id="create-responsible" name="responsible_user_id" class="form-select form-select-sm">
                        @foreach($unitMembers as $member)
                            <option value="{{ $member->id }}" @selected((int) ($isCreateOld ? old('responsible_user_id', auth()->id()) : auth()->id()) === (int) $member->id)>
                                {{ $member->name }} ({{ $member->email }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label for="create-keterangan" class="form-label small fw-semibold">Keterangan (Opsional)</label>
                    <textarea id="create-keterangan" name="keterangan" rows="3" class="form-control form-control-sm" maxlength="2000" placeholder="Catatan ringkas ruang lingkup atau lokasi kegiatan (opsional)">{{ $isCreateOld ? old('keterangan') : '' }}</textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Simpan Berkas Kegiatan
                </button>
            </div>
        </form>
    </div>
</div>

@include('elabel.dynamic.dossiers.partials.guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    @if($errors->any() && $isCreateOld)
        const createModalEl = document.getElementById('modalCreateDossier');
        if (createModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(createModalEl).show();
        }
    @endif

    @if($dossierTemplateEnabled ?? false)
        const templatesData = @json($activeTemplates ?? []);
        const templateMap = new Map(templatesData.map(function (t) { return [String(t.id), t]; }));
        const modeRadios = document.querySelectorAll('.js-creation-mode');
        const pickerSection = document.getElementById('templatePickerSection');
        const templateSelect = document.getElementById('create-template-id');
        const templateLockInput = document.getElementById('create-template-lock-version');
        const versionWarning = document.getElementById('createTemplateVersionWarning');
        const acceptLatestBtn = document.getElementById('btnAcceptLatestTemplatePreview');
        const previewBox = document.getElementById('createTemplatePreview');
        const previewDesc = document.getElementById('createTemplatePreviewDesc');
        const previewList = document.getElementById('createTemplatePreviewList');

        function renderTemplatePreview(syncVersionToLatest) {
            if (!templateSelect || !previewBox || !previewList) return;
            const tpl = templateMap.get(String(templateSelect.value || ''));
            if (!tpl) {
                previewBox.classList.add('d-none');
                if (versionWarning) versionWarning.classList.add('d-none');
                previewList.innerHTML = '';
                if (templateLockInput && syncVersionToLatest) {
                    templateLockInput.value = '';
                }
                return;
            }
            if (templateLockInput) {
                if (syncVersionToLatest) {
                    templateLockInput.value = String(tpl.lock_version);
                }
                const currentVal = String(templateLockInput.value || '').trim();
                const latestVal = String(tpl.lock_version);
                const hasMismatch = currentVal !== '' && currentVal !== latestVal;
                if (versionWarning) {
                    versionWarning.classList.toggle('d-none', !hasMismatch);
                }
            }
            if (previewDesc) {
                previewDesc.textContent = tpl.deskripsi || 'Templat standar persyaratan kegiatan unit.';
            }
            previewList.innerHTML = '';
            (tpl.items || []).forEach(function (item) {
                const li = document.createElement('li');
                li.className = 'mb-1';
                const labelSpan = document.createElement('span');
                labelSpan.textContent = item.expected_label + ' ';
                const badge = document.createElement('span');
                badge.className = item.required ? 'badge bg-danger text-white' : 'badge bg-body-tertiary text-body border';
                badge.textContent = item.required ? 'Wajib' : 'Opsional';
                li.appendChild(labelSpan);
                li.appendChild(badge);
                previewList.appendChild(li);
            });
            previewBox.classList.remove('d-none');
        }

        function syncCreationMode(isInitialLoad) {
            const checked = document.querySelector('.js-creation-mode:checked');
            const isTemplate = checked && checked.value === 'template';
            if (pickerSection) {
                pickerSection.classList.toggle('d-none', !isTemplate);
            }
            if (templateSelect) {
                templateSelect.required = Boolean(isTemplate);
                if (!isTemplate) {
                    templateSelect.value = '';
                }
            }
            if (templateLockInput && !isTemplate) {
                templateLockInput.value = '';
            }
            // Saat pemuatan awal setelah validasi gagal, JANGAN menimpa versi lama secara otomatis
            renderTemplatePreview(!isInitialLoad);
        }

        modeRadios.forEach(function (radio) {
            radio.addEventListener('change', function () { syncCreationMode(false); });
        });
        if (templateSelect) {
            templateSelect.addEventListener('change', function () { renderTemplatePreview(true); });
        }
        if (acceptLatestBtn) {
            acceptLatestBtn.addEventListener('click', function () { renderTemplatePreview(true); });
        }
        syncCreationMode(true);
    @endif
});
</script>
@endpush
@endsection
