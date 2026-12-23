@extends('layouts.app')

@section('content')
@php
    $rawOldDossierId = old('_form_dossier_id');
    $rawOldContext = old('_form_context');
    $rawOldEntryId = old('_form_entry_id');
    $isSameDossierOld = (is_int($rawOldDossierId) || is_string($rawOldDossierId))
        && (string) $rawOldDossierId === (string) $dossier->id;
    $isEditSubmission = $isSameDossierOld && is_string($rawOldContext) && $rawOldContext === 'edit_dossier';
    $isAddEntrySubmission = $isSameDossierOld && is_string($rawOldContext) && $rawOldContext === 'add_entry';
    $isEditEntrySubmission = $isSameDossierOld && is_string($rawOldContext) && $rawOldContext === 'edit_entry'
        && (is_int($rawOldEntryId) || is_string($rawOldEntryId)) && ctype_digit((string) $rawOldEntryId);
    $rawOldLockVersion = old('lock_version');
    $hasValidOldLockVersion = \App\Http\Requests\Elabel\Dynamic\RequireArchiveDossierLockVersionRequest::isValidPositiveInteger($rawOldLockVersion);

    // Hanya pulihkan input lama ke formulir aktif bila lock_version asli sah.
    // Bila lock_version hilang atau tidak valid, muat ulang formulir dari kondisi terbaru DB.
    $isEditContext = $isEditSubmission && $hasValidOldLockVersion;
    $isAddEntryContext = $isAddEntrySubmission && $hasValidOldLockVersion;
    $isEditEntryContext = $isEditEntrySubmission && $hasValidOldLockVersion;
    $editInvalidVersionReloaded = $isEditSubmission && ! $hasValidOldLockVersion;
    $addEntryInvalidVersionReloaded = $isAddEntrySubmission && ! $hasValidOldLockVersion;
    $editEntryInvalidVersionReloaded = $isEditEntrySubmission && ! $hasValidOldLockVersion;

    $editLockVersion = $isEditContext ? (string) $rawOldLockVersion : (string) $dossier->lock_version;
    $addEntryLockVersion = $isAddEntryContext ? (string) $rawOldLockVersion : (string) $dossier->lock_version;
    $editEntryLockVersion = $isEditEntryContext ? (string) $rawOldLockVersion : (string) $dossier->lock_version;
    $editVersionChanged = $isEditContext && $editLockVersion !== (string) $dossier->lock_version;
    $addEntryVersionChanged = $isAddEntryContext && $addEntryLockVersion !== (string) $dossier->lock_version;
    $editEntryVersionChanged = $isEditEntryContext && $editEntryLockVersion !== (string) $dossier->lock_version;

    // Penentuan teks konfirmasi penutupan 3 kondisi (Lengkap, Belum Lengkap, Belum Dinilai)
    $remainingRequired = max(0, (int) $progress['required_total'] - (int) $progress['required_fulfilled']);
    if ($progress['status'] === 'lengkap') {
        $closeConfirmTitle = 'Tutup dan Kunci Berkas Kegiatan?';
        $closeConfirmText = "Seluruh {$progress['required_total']} persyaratan wajib dalam cakupan Anda telah terpenuhi (100%). Setelah ditutup, berkas {$dossier->kode} akan dikunci dan tidak dapat diubah kembali.";
        $closeConfirmFocusCancel = false;
    } elseif ($progress['status'] === 'belum_lengkap') {
        $closeConfirmTitle = 'Kegiatan Belum Lengkap — Tetap Tutup?';
        $closeConfirmText = "Kelengkapan kegiatan baru mencapai {$progress['percent']}%. Masih terdapat {$remainingRequired} persyaratan wajib yang belum terpenuhi. Setelah ditutup, berkas tidak dapat diubah kembali.";
        $closeConfirmFocusCancel = true;
    } else {
        $closeConfirmTitle = 'Belum Ada Persyaratan Wajib — Tetap Tutup?';
        $closeConfirmText = "Berkas kegiatan {$dossier->kode} belum memiliki persyaratan wajib (status Belum Dinilai). Setelah ditutup, berkas akan dikunci dan tidak dapat diubah kembali.";
        $closeConfirmFocusCancel = true;
    }
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <span class="font-monospace badge bg-body-tertiary text-body border">{{ $dossier->kode }}</span>
                @if($dossier->isClosed())
                    <span class="badge bg-secondary text-white"><i class="bi bi-lock-fill me-1"></i>Ditutup</span>
                @elseif($dossier->status === 'aktif')
                    <span class="badge bg-primary text-white">Aktif</span>
                @else
                    <span class="badge bg-body-tertiary text-body border">Draf</span>
                @endif
            </div>
            <h4 class="fw-bold mb-1">{{ $dossier->nama }}</h4>
            <p class="text-body-secondary small mb-0">
                Unit Pengelola: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> · Tahun {{ $dossier->tahun }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalDossierGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Penggunaan
            </button>
            @if(! $dossier->isClosed())
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalEditDossier">
                    <i class="bi bi-pencil-square me-1"></i>Edit Kegiatan
                </button>
                @if($canCloseFullScope)
                    <form
                        method="POST"
                        action="{{ route('elabel.dynamic.dossiers.close', $dossier) }}"
                        class="d-inline js-confirm-action"
                        data-confirm-title="{{ $closeConfirmTitle }}"
                        data-confirm-text="{{ $closeConfirmText }}"
                        data-confirm-button="Ya, Tutup Kegiatan"
                        data-focus-cancel="{{ $closeConfirmFocusCancel ? '1' : '0' }}"
                    >
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                        <button type="submit" class="btn btn-secondary btn-sm">
                            <i class="bi bi-lock-fill me-1"></i>Tutup Kegiatan
                        </button>
                    </form>
                @endif
            @endif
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

    {{-- Panduan Kontekstual Langkah Berikutnya (5 Kondisi A-E, non-.alert agar permanen & aman dari kebocoran sensitif) --}}
    @if($dossier->isClosed())
        <div class="bg-body-tertiary border rounded-4 p-3 mb-3 small">
            <i class="bi bi-lock-fill text-secondary me-1"></i>
            <strong>Kegiatan Ditutup:</strong> Berkas kegiatan telah ditutup dan dikunci. Dokumen serta riwayat tetap dapat ditelusuri sesuai hak akses.
        </div>
    @elseif($progress['total_entries'] === 0)
        <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-lightbulb-fill me-1"></i>
                <strong>Langkah Berikutnya:</strong> Mulailah dengan menambahkan persyaratan dokumen yang dibutuhkan dalam kegiatan ini. Contohnya Surat Tugas, SPD, dan Laporan Perjalanan Dinas.
            </div>
            <button type="button" class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddEntry">
                <i class="bi bi-plus-lg me-1"></i>Tambah Persyaratan
            </button>
        </div>
    @elseif($progress['required_total'] === 0)
        <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <i class="bi bi-info-circle-fill me-1"></i>
                <strong>Belum Dinilai:</strong> Belum ada persyaratan wajib. Tambahkan persyaratan wajib jika Anda ingin sistem menghitung persentase kelengkapan.
            </div>
            <button type="button" class="btn btn-primary btn-sm text-nowrap" data-bs-toggle="modal" data-bs-target="#modalAddEntry">
                <i class="bi bi-plus-lg me-1"></i>Tambah Persyaratan Wajib
            </button>
        </div>
    @elseif($progress['status'] === 'belum_lengkap')
        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-list-check me-1"></i>
            <strong>Langkah Berikutnya:</strong> Tautkan dokumen yang sudah terdaftar pada setiap persyaratan. Jika dokumen belum tersedia, daftarkan melalui menu
            <a href="{{ route('elabel.dynamic.register.create') }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-underline">Tambah Arsip</a>.
        </div>
    @else
        <div class="bg-success-subtle text-success-emphasis border border-success-subtle rounded-4 p-3 mb-3 small">
            <i class="bi bi-check-circle-fill me-1"></i>
            <strong>Kelengkapan Terpenuhi:</strong> Seluruh persyaratan wajib dalam cakupan yang dapat Anda lihat telah terpenuhi. Periksa kembali dokumen sebelum menutup kegiatan.
        </div>
    @endif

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

    <div class="row g-3 mb-3">
        {{-- Informasi Kegiatan --}}
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body">
                    <h6 class="fw-bold mb-3"><i class="bi bi-info-circle me-2 text-primary"></i>Informasi Kegiatan</h6>
                    <div class="row g-2 small">
                        <div class="col-5 col-md-4 text-body-secondary">Kode Berkas</div>
                        <div class="col-7 col-md-8 font-monospace fw-semibold">{{ $dossier->kode }}</div>

                        <div class="col-5 col-md-4 text-body-secondary">Tahun Kegiatan</div>
                        <div class="col-7 col-md-8 fw-semibold">{{ $dossier->tahun }}</div>

                        <div class="col-5 col-md-4 text-body-secondary">Penanggung Jawab</div>
                        <div class="col-7 col-md-8">{{ $dossier->responsibleUser?->name ?? '-' }}</div>

                        <div class="col-5 col-md-4 text-body-secondary">Pembuat</div>
                        <div class="col-7 col-md-8">{{ $dossier->creator?->name ?? '-' }}</div>

                        <div class="col-5 col-md-4 text-body-secondary">Waktu Dibuat</div>
                        <div class="col-7 col-md-8">{{ $dossier->created_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</div>

                        @if($dossier->isClosed())
                            <div class="col-5 col-md-4 text-body-secondary">Ditutup Oleh</div>
                            <div class="col-7 col-md-8">
                                {{ $dossier->closer?->name ?? '-' }}
                                ({{ $dossier->closed_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA)
                            </div>
                        @endif

                        <div class="col-12 col-md-4 text-body-secondary">Keterangan</div>
                        <div class="col-12 col-md-8">{{ $dossier->keterangan ?: '-' }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Progres Kelengkapan --}}
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100 bg-body">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold mb-0"><i class="bi bi-check2-square me-2 text-primary"></i>Progres Kelengkapan</h6>
                            @if($progress['status'] === 'lengkap')
                                <span class="badge bg-success text-white">Lengkap</span>
                            @elseif($progress['status'] === 'belum_lengkap')
                                <span class="badge bg-warning text-dark">Belum Lengkap</span>
                            @else
                                <span class="badge bg-body-tertiary text-body-secondary border">Belum Dinilai</span>
                            @endif
                        </div>

                        @if($progress['percent'] !== null)
                            <div class="d-flex align-items-baseline gap-2 mb-1">
                                <span class="display-6 fw-bold">{{ $progress['percent'] }}%</span>
                                <span class="small fw-semibold text-body-secondary">Lengkap</span>
                            </div>
                            <div class="small text-body-secondary mb-2">
                                <strong>{{ $progress['required_fulfilled'] }} dari {{ $progress['required_total'] }}</strong> persyaratan wajib terpenuhi.
                            </div>
                            <div class="progress mb-2" style="height: 10px;">
                                <div class="progress-bar {{ $progress['status'] === 'lengkap' ? 'bg-success' : 'bg-warning' }}" role="progressbar" style="width: {{ $progress['percent'] }}%" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        @else
                            <div class="text-body-secondary small my-3">
                                Belum terdapat persyaratan wajib. Persentase dihitung dari persyaratan wajib yang ditautkan; persyaratan opsional tidak mengurangi progres.
                            </div>
                        @endif

                        <div class="text-body-secondary mb-2" style="font-size: 0.78rem;">
                            <i class="bi bi-info-circle me-1"></i>Kelengkapan administratif menunjukkan dokumen yang ditautkan sesuai hak akses, berbeda dengan ketersediaan fisik dokumen.
                        </div>
                    </div>

                    <div class="row g-2 text-center pt-2 border-top small">
                        <div class="col-6">
                            <div class="fw-bold">{{ $progress['required_fulfilled'] }} / {{ $progress['required_total'] }}</div>
                            <div class="text-body-secondary">Persyaratan Wajib</div>
                        </div>
                        <div class="col-6 border-start">
                            <div class="fw-bold">{{ $progress['optional_fulfilled'] }} / {{ $progress['optional_total'] }}</div>
                            <div class="text-body-secondary">Persyaratan Opsional</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Daftar Persyaratan Dokumen --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body">
        <div class="card-header bg-body border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold mb-0"><i class="bi bi-list-check me-2 text-primary"></i>Daftar Persyaratan Dokumen</h6>
                <small class="text-body-secondary">Persyaratan wajib memengaruhi persentase; persyaratan opsional tidak mengurangi progres.</small>
            </div>
            @if(! $dossier->isClosed())
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddEntry">
                    <i class="bi bi-plus-lg me-1"></i>Tambah Persyaratan
                </button>
            @endif
        </div>

        @if($entries->isEmpty())
            <div class="card-body text-center text-body-secondary py-4 small">
                Belum ada persyaratan dokumen pada berkas kegiatan ini.
            </div>
        @else
            {{-- Tampilan Desktop (Tabel >= 992px) --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3" style="width: 56px;">No</th>
                            <th>Persyaratan Dokumen</th>
                            <th>Sifat</th>
                            <th>Status</th>
                            <th>Dokumen Tertaut</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($entries as $index => $entry)
                            <tr>
                                <td class="ps-3 text-body-secondary small">{{ $index + 1 }}</td>
                                <td class="fw-semibold">{{ $entry['expected_label'] }}</td>
                                <td>
                                    @if($entry['required'])
                                        <span class="badge bg-danger text-white">Wajib</span>
                                    @else
                                        <span class="badge bg-body-tertiary text-body border">Opsional</span>
                                    @endif
                                </td>
                                <td>
                                    @if($entry['is_linked'])
                                        <span class="badge bg-success text-white"><i class="bi bi-check-circle me-1"></i>Terpenuhi</span>
                                    @else
                                        <span class="badge bg-warning text-dark">Belum Terpenuhi</span>
                                    @endif
                                </td>
                                <td>
                                    @if($entry['item'])
                                        <div class="small fw-semibold">
                                            <a href="{{ route('elabel.dynamic.catalog.show', $entry['item']['id']) }}" class="text-decoration-none">
                                                {{ $entry['item']['nama_dokumen'] }}
                                            </a>
                                        </div>
                                        <div class="small text-body-secondary font-monospace">
                                            {{ $entry['item']['register_no'] ?: '-' }} · {{ $entry['item']['nomor_dokumen'] }}
                                        </div>
                                        @if(($entry['item']['lifecycle'] ?? null) === 'keluar')
                                            <span class="badge bg-secondary text-white mt-1"><i class="bi bi-box-arrow-up-right me-1"></i>Dokumen Keluar</span>
                                        @elseif(! empty($entry['item']['is_on_loan']))
                                            <span class="badge bg-info text-dark mt-1"><i class="bi bi-arrow-left-right me-1"></i>Sedang Dipinjam</span>
                                        @endif
                                    @else
                                        <span class="text-body-secondary small">Belum ditautkan</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    @if($dossier->isClosed())
                                        <span class="badge bg-body-tertiary text-body-secondary border"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                                    @else
                                        <div class="d-inline-flex flex-wrap justify-content-end gap-1">
                                            @if($entry['is_linked'])
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-primary btn-sm js-open-edit-entry-modal"
                                                    data-entry-id="{{ $entry['id'] }}"
                                                    data-entry-label="{{ $entry['expected_label'] }}"
                                                    data-entry-required="{{ $entry['required'] ? '1' : '0' }}"
                                                    data-entry-sort="{{ $entry['sort_order'] }}"
                                                    data-update-url="{{ route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry['id']]) }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditEntry"
                                                    title="Ubah Persyaratan"
                                                >
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form
                                                    method="POST"
                                                    action="{{ route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry['id']]) }}"
                                                    class="d-inline js-confirm-action"
                                                    data-confirm-title="Lepas Tautan Dokumen?"
                                                    data-confirm-text="Tautan dokumen akan dilepas dari persyaratan ini. Persyaratan dan dokumen sumber tetap aman tersimpan di katalog."
                                                    data-confirm-button="Ya, Lepas Tautan"
                                                    data-focus-cancel="1"
                                                >
                                                    @csrf
                                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                                    <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                                        <i class="bi bi-link-45deg me-1"></i>Lepas Tautan
                                                    </button>
                                                </form>
                                            @else
                                                <button
                                                    type="button"
                                                    class="btn btn-primary btn-sm js-open-link-modal"
                                                    data-entry-id="{{ $entry['id'] }}"
                                                    data-entry-label="{{ $entry['expected_label'] }}"
                                                    data-link-url="{{ route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry['id']]) }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalLinkDocument"
                                                >
                                                    <i class="bi bi-link-45deg me-1"></i>Tautkan Dokumen
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-outline-primary btn-sm js-open-edit-entry-modal"
                                                    data-entry-id="{{ $entry['id'] }}"
                                                    data-entry-label="{{ $entry['expected_label'] }}"
                                                    data-entry-required="{{ $entry['required'] ? '1' : '0' }}"
                                                    data-entry-sort="{{ $entry['sort_order'] }}"
                                                    data-update-url="{{ route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry['id']]) }}"
                                                    data-bs-toggle="modal"
                                                    data-bs-target="#modalEditEntry"
                                                    title="Ubah Persyaratan"
                                                >
                                                    <i class="bi bi-pencil"></i>
                                                </button>
                                                <form
                                                    method="POST"
                                                    action="{{ route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $entry['id']]) }}"
                                                    class="d-inline js-confirm-action"
                                                    data-confirm-title="Hapus Persyaratan Kosong?"
                                                    data-confirm-text="Baris persyaratan &quot;{{ $entry['expected_label'] }}&quot; akan dihapus dari daftar. Tindakan ini tidak menghapus dokumen arsip mana pun."
                                                    data-confirm-button="Ya, Hapus Persyaratan"
                                                    data-focus-cancel="1"
                                                >
                                                    @csrf
                                                    @method('DELETE')
                                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                                    <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                                                    <input type="hidden" name="remove_slot" value="1">
                                                    <button type="submit" class="btn btn-outline-danger btn-sm" title="Hapus Persyaratan Kosong">
                                                        <i class="bi bi-trash"></i>
                                                    </button>
                                                </form>
                                            @endif
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tampilan Mobile & Tablet (Kartu Responsif: Tanpa Geser Horizontal di 390px & 768px) --}}
            <div class="d-lg-none p-2 d-flex flex-column gap-2">
                @foreach($entries as $index => $entry)
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <div class="fw-bold">
                                <span class="text-body-secondary me-1">{{ $index + 1 }}.</span>{{ $entry['expected_label'] }}
                            </div>
                            <div class="d-flex flex-wrap gap-1 justify-content-end">
                                @if($entry['required'])
                                    <span class="badge bg-danger text-white">Wajib</span>
                                @else
                                    <span class="badge bg-body text-body border">Opsional</span>
                                @endif
                                @if($entry['is_linked'])
                                    <span class="badge bg-success text-white">Terpenuhi</span>
                                @else
                                    <span class="badge bg-warning text-dark">Belum</span>
                                @endif
                            </div>
                        </div>

                        <div class="small mb-2">
                            @if($entry['item'])
                                <div class="fw-semibold">
                                    <a href="{{ route('elabel.dynamic.catalog.show', $entry['item']['id']) }}" class="text-decoration-none">
                                        {{ $entry['item']['nama_dokumen'] }}
                                    </a>
                                </div>
                                <div class="text-body-secondary font-monospace">
                                    {{ $entry['item']['register_no'] ?: '-' }} · {{ $entry['item']['nomor_dokumen'] }}
                                </div>
                                @if(($entry['item']['lifecycle'] ?? null) === 'keluar')
                                    <span class="badge bg-secondary text-white mt-1"><i class="bi bi-box-arrow-up-right me-1"></i>Dokumen Keluar</span>
                                @elseif(! empty($entry['item']['is_on_loan']))
                                    <span class="badge bg-info text-dark mt-1"><i class="bi bi-arrow-left-right me-1"></i>Sedang Dipinjam</span>
                                @endif
                            @else
                                <span class="text-body-secondary">Dokumen belum ditautkan</span>
                            @endif
                        </div>

                        <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                            @if($dossier->isClosed())
                                <span class="badge bg-body text-body-secondary border"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                            @elseif($entry['is_linked'])
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm js-open-edit-entry-modal"
                                    data-entry-id="{{ $entry['id'] }}"
                                    data-entry-label="{{ $entry['expected_label'] }}"
                                    data-entry-required="{{ $entry['required'] ? '1' : '0' }}"
                                    data-entry-sort="{{ $entry['sort_order'] }}"
                                    data-update-url="{{ route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry['id']]) }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditEntry"
                                >
                                    <i class="bi bi-pencil me-1"></i>Edit
                                </button>
                                <form
                                    method="POST"
                                    action="{{ route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry['id']]) }}"
                                    class="d-inline js-confirm-action"
                                    data-confirm-title="Lepas Tautan Dokumen?"
                                    data-confirm-text="Tautan dokumen akan dilepas dari persyaratan ini. Persyaratan dan dokumen sumber tetap aman tersimpan di katalog."
                                    data-confirm-button="Ya, Lepas Tautan"
                                    data-focus-cancel="1"
                                >
                                    @csrf
                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                    <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-link-45deg me-1"></i>Lepas Tautan
                                    </button>
                                </form>
                            @else
                                <button
                                    type="button"
                                    class="btn btn-primary btn-sm flex-grow-1 js-open-link-modal"
                                    data-entry-id="{{ $entry['id'] }}"
                                    data-entry-label="{{ $entry['expected_label'] }}"
                                    data-link-url="{{ route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry['id']]) }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalLinkDocument"
                                >
                                    <i class="bi bi-link-45deg me-1"></i>Tautkan Dokumen
                                </button>
                                <button
                                    type="button"
                                    class="btn btn-outline-primary btn-sm js-open-edit-entry-modal"
                                    data-entry-id="{{ $entry['id'] }}"
                                    data-entry-label="{{ $entry['expected_label'] }}"
                                    data-entry-required="{{ $entry['required'] ? '1' : '0' }}"
                                    data-entry-sort="{{ $entry['sort_order'] }}"
                                    data-update-url="{{ route('elabel.dynamic.dossiers.entries.update', [$dossier, $entry['id']]) }}"
                                    data-bs-toggle="modal"
                                    data-bs-target="#modalEditEntry"
                                >
                                    <i class="bi bi-pencil me-1"></i>Edit
                                </button>
                                <form
                                    method="POST"
                                    action="{{ route('elabel.dynamic.dossiers.entries.destroy', [$dossier, $entry['id']]) }}"
                                    class="d-inline js-confirm-action"
                                    data-confirm-title="Hapus Persyaratan Kosong?"
                                    data-confirm-text="Baris persyaratan &quot;{{ $entry['expected_label'] }}&quot; akan dihapus dari daftar. Tindakan ini tidak menghapus dokumen arsip mana pun."
                                    data-confirm-button="Ya, Hapus Persyaratan"
                                    data-focus-cancel="1"
                                >
                                    @csrf
                                    @method('DELETE')
                                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                    <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                                    <input type="hidden" name="remove_slot" value="1">
                                    <button type="submit" class="btn btn-outline-danger btn-sm">
                                        <i class="bi bi-trash me-1"></i>Hapus
                                    </button>
                                </form>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- Riwayat Aktivitas --}}
    @php
        $actionLabels = [
            'dossier_created' => 'Membuat berkas kegiatan',
            'dossier_updated' => 'Memperbarui berkas kegiatan',
            'dossier_entry_added' => 'Menambahkan persyaratan dokumen',
            'dossier_entry_updated' => 'Mengubah persyaratan dokumen',
            'dossier_entry_removed' => 'Menghapus persyaratan kosong',
            'dossier_item_linked' => 'Menautkan dokumen',
            'dossier_item_unlinked' => 'Melepas tautan dokumen',
            'dossier_closed' => 'Menutup dan mengunci kegiatan',
        ];
        $activityItemsMap = $activityItems ?? [];
        $formattedActivities = $activities->map(static function ($event) use ($actionLabels, $activityItemsMap): array {
            $nd = is_array($event->new_data) ? $event->new_data : [];
            $od = is_array($event->old_data) ? $event->old_data : [];
            $summaryText = '-';
            if ($event->action === 'dossier_created') {
                $tplSuffix = ! empty($nd['source_template_nama'])
                    ? ' menggunakan templat "' . $nd['source_template_nama'] . '" (' . (int) ($nd['snapshot_entries_count'] ?? 0) . ' persyaratan)'
                    : '';
                $summaryText = 'Kegiatan "' . ($nd['nama'] ?? '-') . '" (Status: ' . ucfirst((string) ($nd['status'] ?? 'aktif')) . ')' . $tplSuffix;
            } elseif ($event->action === 'dossier_updated') {
                $summaryText = 'Diperbarui menjadi "' . ($nd['nama'] ?? '-') . '" (Status: ' . ucfirst((string) ($nd['status'] ?? '-')) . ')';
            } elseif ($event->action === 'dossier_entry_added') {
                $sifat = ! empty($nd['required']) ? 'Wajib' : 'Opsional';
                $summaryText = 'Persyaratan "' . ($nd['expected_label'] ?? '-') . '" (' . $sifat . ')';
            } elseif ($event->action === 'dossier_entry_updated') {
                $sifat = ! empty($nd['required']) ? 'Wajib' : 'Opsional';
                $summaryText = 'Persyaratan "' . ($nd['expected_label'] ?? '-') . '" diubah menjadi ' . $sifat . (isset($nd['sort_order']) ? ' (urutan ' . $nd['sort_order'] . ')' : '');
            } elseif ($event->action === 'dossier_entry_removed') {
                $summaryText = 'Menghapus persyaratan kosong "' . ($od['expected_label'] ?? '-') . '"';
            } elseif ($event->action === 'dossier_item_linked') {
                $itemId = isset($nd['archive_item_id']) ? (int) $nd['archive_item_id'] : 0;
                $itemInfo = $activityItemsMap[$itemId] ?? null;
                $docLabel = $itemInfo ? '[' . ($itemInfo['register_no'] ?: '-') . '] ' . $itemInfo['nomor_dokumen'] . ' — ' . $itemInfo['nama_dokumen'] : 'Dokumen terdaftar';
                $summaryText = $docLabel . ' pada persyaratan "' . ($nd['expected_label'] ?? '-') . '"';
            } elseif ($event->action === 'dossier_item_unlinked') {
                $itemId = isset($od['archive_item_id']) ? (int) $od['archive_item_id'] : 0;
                $itemInfo = $activityItemsMap[$itemId] ?? null;
                $docLabel = $itemInfo ? '[' . ($itemInfo['register_no'] ?: '-') . '] ' . $itemInfo['nomor_dokumen'] : 'Dokumen';
                $summaryText = 'Melepas ' . $docLabel . ' dari persyaratan "' . ($od['expected_label'] ?? '-') . '"';
            } elseif ($event->action === 'dossier_closed') {
                $summaryText = 'Status dikunci menjadi Ditutup';
            }

            return [
                'time_wita' => $event->occurred_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i:s') ?? '-',
                'actor' => $event->actor?->name ?? 'Sistem',
                'action_label' => $actionLabels[$event->action] ?? $event->action,
                'summary' => $summaryText,
            ];
        });
    @endphp
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-body border-bottom py-3">
            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Aktivitas</h6>
        </div>
        @if($formattedActivities->isEmpty())
            <div class="card-body text-center text-body-secondary py-3 small">Belum ada riwayat aktivitas.</div>
        @else
            <div class="table-responsive d-none d-md-block">
                <table class="table table-sm align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Waktu (WITA)</th>
                            <th>Petugas</th>
                            <th>Aktivitas</th>
                            <th class="pe-3">Ringkasan</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($formattedActivities as $act)
                            <tr>
                                <td class="ps-3 small text-body-secondary text-nowrap">{{ $act['time_wita'] }}</td>
                                <td class="small fw-semibold">{{ $act['actor'] }}</td>
                                <td class="small">{{ $act['action_label'] }}</td>
                                <td class="small text-body-secondary pe-3">{{ $act['summary'] }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="d-md-none p-2 d-flex flex-column gap-2">
                @foreach($formattedActivities as $act)
                    <div class="border rounded-3 p-2 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center gap-2 mb-1">
                            <span class="fw-semibold">{{ $act['action_label'] }}</span>
                            <span class="text-body-secondary font-monospace" style="font-size: 0.75rem;">{{ $act['time_wita'] }}</span>
                        </div>
                        <div class="text-body-secondary mb-1">{{ $act['summary'] }}</div>
                        <div class="text-body-secondary" style="font-size: 0.78rem;"><i class="bi bi-person me-1"></i>{{ $act['actor'] }}</div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@if(! $dossier->isClosed())
    {{-- Modal Edit Berkas Kegiatan --}}
    <div class="modal fade" id="modalEditDossier" tabindex="-1" aria-labelledby="modalEditDossierLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('elabel.dynamic.dossiers.update', $dossier) }}" class="modal-content border-0 shadow rounded-4 bg-body text-body">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="edit_dossier">
                <input type="hidden" name="_form_dossier_id" value="{{ $dossier->id }}">
                <input type="hidden" name="lock_version" value="{{ $editLockVersion }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalEditDossierLabel">Edit Berkas Kegiatan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($editInvalidVersionReloaded)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Versi data formulir sebelumnya hilang atau tidak valid. Formulir telah dimuat ulang dari data terbaru tanpa memulihkan isian gagal — periksa kembali seluruh isian sebelum menyimpan.
                        </div>
                    @elseif($editVersionChanged)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Data berkas kegiatan telah diperbarui oleh petugas lain (versi berubah dari {{ $editLockVersion }} ke {{ $dossier->lock_version }}). Tinjau ulang data terbaru dengan memuat ulang halaman sebelum menyimpan perubahan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="edit-nama" class="form-label small fw-semibold">Nama Kegiatan <span class="text-danger">*</span></label>
                        <input id="edit-nama" type="text" name="nama" value="{{ $isEditContext ? old('nama') : $dossier->nama }}" class="form-control form-control-sm" required maxlength="255">
                    </div>
                    <div class="row g-2 mb-3">
                        <div class="col-6">
                            <label for="edit-tahun" class="form-label small fw-semibold">Tahun Kegiatan <span class="text-danger">*</span></label>
                            <input id="edit-tahun" type="number" name="tahun" value="{{ $isEditContext ? old('tahun') : $dossier->tahun }}" class="form-control form-control-sm" required min="1900" max="2100">
                        </div>
                        <div class="col-6">
                            <label for="edit-status" class="form-label small fw-semibold">Status Kegiatan</label>
                            <select id="edit-status" name="status" class="form-select form-select-sm" required>
                                <option value="draf" @selected(($isEditContext ? old('status') : $dossier->status) === 'draf')>Draf (Persiapan)</option>
                                <option value="aktif" @selected(($isEditContext ? old('status') : $dossier->status) === 'aktif')>Aktif (Berjalan)</option>
                            </select>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="edit-responsible" class="form-label small fw-semibold">Penanggung Jawab</label>
                        <select id="edit-responsible" name="responsible_user_id" class="form-select form-select-sm">
                            @foreach($unitMembers as $member)
                                <option value="{{ $member->id }}" @selected((int) ($isEditContext ? old('responsible_user_id') : $dossier->responsible_user_id) === (int) $member->id)>
                                    {{ $member->name }} ({{ $member->email }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="edit-keterangan" class="form-label small fw-semibold">Keterangan</label>
                        <textarea id="edit-keterangan" name="keterangan" rows="3" class="form-control form-control-sm" maxlength="2000">{{ $isEditContext ? old('keterangan') : $dossier->keterangan }}</textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tambah Persyaratan --}}
    <div class="modal fade" id="modalAddEntry" tabindex="-1" aria-labelledby="modalAddEntryLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('elabel.dynamic.dossiers.entries.store', $dossier) }}" class="modal-content border-0 shadow rounded-4 bg-body text-body">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="add_entry">
                <input type="hidden" name="_form_dossier_id" value="{{ $dossier->id }}">
                <input type="hidden" name="lock_version" value="{{ $addEntryLockVersion }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalAddEntryLabel">Tambah Persyaratan Dokumen</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="bg-info-subtle text-info-emphasis border border-info-subtle small rounded-3 p-2 px-3 mb-3">
                        <i class="bi bi-info-circle-fill me-1"></i>
                        Persyaratan merupakan daftar kebutuhan dokumen. <strong>Menambahkan persyaratan belum berarti dokumen sudah tersimpan</strong> — Anda perlu menautkan dokumen setelah persyaratan dibuat.
                    </div>
                    @if($addEntryInvalidVersionReloaded)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Versi data formulir sebelumnya hilang atau tidak valid. Formulir telah dimuat ulang dari versi terbaru tanpa memulihkan isian gagal.
                        </div>
                    @elseif($addEntryVersionChanged)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Data berkas kegiatan telah diperbarui oleh petugas lain (versi berubah dari {{ $addEntryLockVersion }} ke {{ $dossier->lock_version }}). Muat ulang halaman untuk meninjau versi terbaru sebelum menyimpan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="entry-label" class="form-label small fw-semibold">Nama Persyaratan <span class="text-danger">*</span></label>
                        <input id="entry-label" type="text" name="expected_label" value="{{ $isAddEntryContext ? old('expected_label') : '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Surat Tugas">
                    </div>
                    <div class="mb-3">
                        <label for="entry-required" class="form-label small fw-semibold">Sifat Persyaratan <span class="text-danger">*</span></label>
                        <select id="entry-required" name="required" class="form-select form-select-sm" required>
                            <option value="1" @selected(($isAddEntryContext ? (string) old('required', '1') : '1') === '1')>Wajib — memengaruhi persentase kelengkapan kegiatan</option>
                            <option value="0" @selected(($isAddEntryContext ? (string) old('required', '1') : '1') === '0')>Opsional — dokumen pendukung, tidak mengurangi persentase</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="entry-sort" class="form-label small fw-semibold">Urutan Tampilan (Opsional)</label>
                        <input id="entry-sort" type="number" name="sort_order" value="{{ $isAddEntryContext ? old('sort_order') : '' }}" class="form-control form-control-sm" min="0" max="9999" placeholder="Kosongkan untuk urutan otomatis di akhir">
                        <div class="form-text small">Menentukan posisi persyaratan dalam daftar.</div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Persyaratan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Edit Persyaratan --}}
    @php
        $oldEditEntryId = $isEditEntrySubmission ? (int) $rawOldEntryId : 0;
        $oldEditEntryAction = $oldEditEntryId > 0
            ? route('elabel.dynamic.dossiers.entries.update', [$dossier, $oldEditEntryId])
            : '#';
    @endphp
    <div class="modal fade" id="modalEditEntry" tabindex="-1" aria-labelledby="modalEditEntryLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ $oldEditEntryAction }}" id="formEditEntry" class="modal-content border-0 shadow rounded-4 bg-body text-body">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="edit_entry">
                <input type="hidden" name="_form_dossier_id" value="{{ $dossier->id }}">
                <input type="hidden" name="_form_entry_id" id="editEntryIdInput" value="{{ $oldEditEntryId > 0 ? $oldEditEntryId : '' }}">
                <input type="hidden" name="lock_version" id="editEntryLockVersionInput" value="{{ $editEntryLockVersion }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalEditEntryLabel">Ubah Persyaratan Dokumen</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($editEntryInvalidVersionReloaded)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Versi data formulir sebelumnya hilang atau tidak valid. Silakan tutup dialog dan klik Edit kembali dari daftar terbaru.
                        </div>
                    @elseif($editEntryVersionChanged)
                        <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle small rounded-3 p-2 px-3 mb-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Data berkas kegiatan telah diperbarui oleh petugas lain (versi berubah dari {{ $editEntryLockVersion }} ke {{ $dossier->lock_version }}). Muat ulang halaman sebelum menyimpan perubahan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="edit-entry-label" class="form-label small fw-semibold">Nama Persyaratan <span class="text-danger">*</span></label>
                        <input id="edit-entry-label" type="text" name="expected_label" value="{{ $isEditEntryContext ? old('expected_label') : '' }}" class="form-control form-control-sm" required maxlength="255">
                    </div>
                    <div class="mb-3">
                        <label for="edit-entry-required" class="form-label small fw-semibold">Sifat Persyaratan <span class="text-danger">*</span></label>
                        <select id="edit-entry-required" name="required" class="form-select form-select-sm" required>
                            <option value="1" @selected(($isEditEntryContext ? (string) old('required', '1') : '1') === '1')>Wajib — memengaruhi persentase kelengkapan</option>
                            <option value="0" @selected(($isEditEntryContext ? (string) old('required', '1') : '1') === '0')>Opsional — tidak mengurangi persentase</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="edit-entry-sort" class="form-label small fw-semibold">Urutan Tampilan</label>
                        <input id="edit-entry-sort" type="number" name="sort_order" value="{{ $isEditEntryContext ? old('sort_order', 0) : 0 }}" class="form-control form-control-sm" min="0" max="9999">
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tautkan Dokumen --}}
    <div class="modal fade" id="modalLinkDocument" tabindex="-1" aria-labelledby="modalLinkDocumentLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" action="#" id="formLinkDocument" class="modal-content border-0 shadow rounded-4 bg-body text-body">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title fw-bold mb-0" id="modalLinkDocumentLabel">Tautkan Dokumen Arsip</h5>
                        <small class="text-body-secondary" id="linkEntrySubtitle"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-2 px-3 mb-3 small d-flex flex-wrap justify-content-between align-items-center gap-2">
                        <div>
                            <i class="bi bi-search me-1"></i>
                            Cari berdasarkan <strong>nomor register</strong>, <strong>nomor dokumen</strong>, atau <strong>nama dokumen</strong> yang sudah terdaftar pada unit ini.
                        </div>
                        <a href="{{ route('elabel.dynamic.register.create') }}" target="_blank" rel="noopener" class="fw-semibold text-decoration-underline text-nowrap">
                            Dokumen belum terdaftar? Tambah Arsip <i class="bi bi-box-arrow-up-right ms-1"></i>
                        </a>
                    </div>
                    <div class="mb-3">
                        <label for="searchLinkItemInput" class="form-label small fw-semibold">Cari Dokumen Terdaftar</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="searchLinkItemInput" class="form-control" placeholder="Ketik nomor register, nomor dokumen, atau nama dokumen...">
                            <button type="button" class="btn btn-primary" id="btnSearchLinkItems">Cari</button>
                        </div>
                        <div id="linkSearchStatus" class="form-text small text-body-secondary"></div>
                    </div>
                    <div class="mb-0">
                        <label for="selectArchiveItemId" class="form-label small fw-semibold">Pilih Dokumen <span class="text-danger">*</span></label>
                        <select id="selectArchiveItemId" name="archive_item_id" class="form-select form-select-sm" size="6" required>
                            @forelse($linkableItems as $it)
                                <option value="{{ $it->id }}">
                                    [{{ $it->register_no ?: '-' }}] {{ $it->nomor_dokumen }} — {{ $it->nama_dokumen }} ({{ $it->tahun_dokumen ?: '-' }})
                                </option>
                            @empty
                                <option value="" disabled>Tidak ada dokumen tersedia untuk ditautkan.</option>
                            @endforelse
                        </select>
                        <div class="form-text small">Hanya dokumen unit aktif dalam izin metadata Anda yang ditampilkan. Menautkan dokumen tidak memindahkan lokasi box maupun menggandakan berkas.</div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-link-45deg me-1"></i>Tautkan Dokumen
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

@include('elabel.dynamic.dossiers.partials.guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const linkModalEl = document.getElementById('modalLinkDocument');
    const linkModalForm = document.getElementById('formLinkDocument');
    const linkSubmitBtn = linkModalForm ? linkModalForm.querySelector('button[type="submit"]') : null;
    const linkSubtitle = document.getElementById('linkEntrySubtitle');
    const searchInput = document.getElementById('searchLinkItemInput');
    const searchBtn = document.getElementById('btnSearchLinkItems');
    const searchStatus = document.getElementById('linkSearchStatus');
    const selectEl = document.getElementById('selectArchiveItemId');
    const searchEndpoint = @json(route('elabel.dynamic.dossiers.search-items', $dossier));
    const initialLinkOptionsHtml = selectEl ? selectEl.innerHTML : '';

    let searchSeq = 0;
    let searchAbortController = null;
    let isSearching = false;
    let isLinkModalOpen = false;

    function hasValidLinkSelection() {
        if (!selectEl || !selectEl.value) {
            return false;
        }
        const opt = selectEl.options[selectEl.selectedIndex];
        return Boolean(opt && !opt.disabled && String(opt.value).trim() !== '');
    }

    function syncLinkSubmitState() {
        if (!linkSubmitBtn) return;
        linkSubmitBtn.disabled = isSearching || !hasValidLinkSelection();
    }

    function setPlaceholderOption(message) {
        if (!selectEl) return;
        selectEl.innerHTML = '';
        const opt = document.createElement('option');
        opt.value = '';
        opt.disabled = true;
        opt.textContent = message;
        selectEl.appendChild(opt);
        selectEl.value = '';
        selectEl.selectedIndex = -1;
    }

    function cancelPendingSearch() {
        searchSeq += 1;
        if (searchAbortController) {
            try {
                searchAbortController.abort();
            } catch (_) {}
            searchAbortController = null;
        }
        isSearching = false;
    }

    document.querySelectorAll('.js-open-link-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            cancelPendingSearch();
            isLinkModalOpen = true;
            if (linkModalForm) {
                linkModalForm.setAttribute('action', btn.dataset.linkUrl || '#');
            }
            if (linkSubtitle) {
                linkSubtitle.textContent = 'Persyaratan: ' + (btn.dataset.entryLabel || '');
            }
            if (searchInput) {
                searchInput.value = '';
            }
            if (searchStatus) {
                searchStatus.textContent = '';
            }
            if (selectEl) {
                selectEl.innerHTML = initialLinkOptionsHtml;
                selectEl.value = '';
                selectEl.selectedIndex = -1;
            }
            syncLinkSubmitState();
        });
    });

    if (linkModalEl) {
        linkModalEl.addEventListener('show.bs.modal', function () {
            isLinkModalOpen = true;
        });
        linkModalEl.addEventListener('hidden.bs.modal', function () {
            isLinkModalOpen = false;
            cancelPendingSearch();
            if (selectEl) {
                selectEl.value = '';
                selectEl.selectedIndex = -1;
            }
            if (searchStatus) {
                searchStatus.textContent = '';
            }
            syncLinkSubmitState();
        });
    }

    if (selectEl) {
        selectEl.addEventListener('change', syncLinkSubmitState);
    }

    if (linkModalForm) {
        linkModalForm.addEventListener('submit', function (ev) {
            if (isSearching || !hasValidLinkSelection()) {
                ev.preventDefault();
                syncLinkSubmitState();
            }
        });
    }

    syncLinkSubmitState();

    const editEntryForm = document.getElementById('formEditEntry');
    const editEntryIdInput = document.getElementById('editEntryIdInput');
    const editEntryLockVersionInput = document.getElementById('editEntryLockVersionInput');
    const editEntryLabelInput = document.getElementById('edit-entry-label');
    const editEntryRequiredInput = document.getElementById('edit-entry-required');
    const editEntrySortInput = document.getElementById('edit-entry-sort');
    const freshLockVersion = @json((string) $dossier->lock_version);

    document.querySelectorAll('.js-open-edit-entry-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (editEntryForm) {
                editEntryForm.setAttribute('action', btn.dataset.updateUrl || '#');
            }
            if (editEntryIdInput) {
                editEntryIdInput.value = btn.dataset.entryId || '';
            }
            if (editEntryLockVersionInput) {
                editEntryLockVersionInput.value = freshLockVersion;
            }
            if (editEntryLabelInput) {
                editEntryLabelInput.value = btn.dataset.entryLabel || '';
            }
            if (editEntryRequiredInput) {
                editEntryRequiredInput.value = btn.dataset.entryRequired === '0' ? '0' : '1';
            }
            if (editEntrySortInput) {
                editEntrySortInput.value = btn.dataset.entrySort || '0';
            }
        });
    });

    @if($errors->any() && ($isAddEntrySubmission ?? false))
        const addEntryModalEl = document.getElementById('modalAddEntry');
        if (addEntryModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(addEntryModalEl).show();
        }
    @elseif($errors->any() && ($isEditSubmission ?? false))
        const editDossierModalEl = document.getElementById('modalEditDossier');
        if (editDossierModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(editDossierModalEl).show();
        }
    @elseif($errors->any() && ($isEditEntrySubmission ?? false))
        const editEntryModalEl = document.getElementById('modalEditEntry');
        if (editEntryModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(editEntryModalEl).show();
        }
    @endif

    async function performItemSearch() {
        if (!selectEl || !searchInput || !isLinkModalOpen) return;

        cancelPendingSearch();
        const reqSeq = searchSeq;
        const controller = typeof AbortController !== 'undefined' ? new AbortController() : null;
        searchAbortController = controller;
        isSearching = true;

        const q = searchInput.value.trim();
        setPlaceholderOption('Mencari dokumen...');
        syncLinkSubmitState();
        if (searchStatus) {
            searchStatus.textContent = 'Mencari dokumen...';
        }

        try {
            const fetchOptions = {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            };
            if (controller) {
                fetchOptions.signal = controller.signal;
            }

            const resp = await fetch(searchEndpoint + '?q=' + encodeURIComponent(q), fetchOptions);
            if (reqSeq !== searchSeq || !isLinkModalOpen) {
                return;
            }

            if (!resp.ok) {
                isSearching = false;
                searchAbortController = null;
                setPlaceholderOption('Pencarian gagal dimuat. Coba lagi.');
                syncLinkSubmitState();
                if (searchStatus) {
                    searchStatus.textContent = 'Pencarian gagal dimuat (HTTP ' + resp.status + '). Coba lagi.';
                }
                return;
            }

            const json = await resp.json();
            if (reqSeq !== searchSeq || !isLinkModalOpen) {
                return;
            }

            isSearching = false;
            searchAbortController = null;
            selectEl.innerHTML = '';
            const items = Array.isArray(json.data) ? json.data : [];
            if (items.length === 0) {
                setPlaceholderOption('Tidak ditemukan dokumen yang cocok dengan kata kunci tersebut.');
                syncLinkSubmitState();
                if (searchStatus) {
                    searchStatus.textContent = '0 dokumen ditemukan.';
                }
                return;
            }

            items.forEach(function (it) {
                const opt = document.createElement('option');
                opt.value = String(it.id);
                opt.textContent = '[' + (it.register_no || '-') + '] ' + it.nomor_dokumen + ' — ' + it.nama_dokumen + ' (' + (it.tahun_dokumen || '-') + ')';
                selectEl.appendChild(opt);
            });
            selectEl.value = '';
            selectEl.selectedIndex = -1;
            syncLinkSubmitState();
            if (searchStatus) {
                searchStatus.textContent = 'Ditemukan ' + items.length + ' dokumen.';
            }
        } catch (e) {
            if (reqSeq !== searchSeq || !isLinkModalOpen || (e && e.name === 'AbortError')) {
                return;
            }
            isSearching = false;
            searchAbortController = null;
            setPlaceholderOption('Gagal terhubung ke server saat mencari dokumen.');
            syncLinkSubmitState();
            if (searchStatus) {
                searchStatus.textContent = 'Gagal terhubung ke server saat mencari dokumen. Periksa koneksi Anda.';
            }
        }
    }

    if (searchBtn) {
        searchBtn.addEventListener('click', performItemSearch);
    }
    if (searchInput) {
        searchInput.addEventListener('keydown', function (ev) {
            if (ev.key === 'Enter') {
                ev.preventDefault();
                performItemSearch();
            }
        });
    }

    document.querySelectorAll('.js-confirm-action').forEach(function (form) {
        form.addEventListener('submit', function (ev) {
            if (form.dataset.confirmed === '1') {
                return;
            }
            ev.preventDefault();
            const title = form.dataset.confirmTitle || 'Konfirmasi Tindakan';
            const text = form.dataset.confirmText || 'Apakah Anda yakin ingin melanjutkan?';
            const confirmBtn = form.dataset.confirmButton || 'Ya, Lanjutkan';
            const focusCancel = form.dataset.focusCancel === '1';

            if (window.Swal && typeof window.Swal.fire === 'function') {
                window.Swal.fire({
                    title: title,
                    text: text,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: confirmBtn,
                    cancelButtonText: 'Batal',
                    focusCancel: focusCancel,
                    reverseButtons: true,
                    confirmButtonColor: '#1E40AF'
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
});
</script>
@endpush
@endsection
