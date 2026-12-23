@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-light btn-sm border">
                    <i class="bi bi-arrow-left me-1"></i>Kembali
                </a>
                <span class="font-monospace badge bg-light text-navy border">{{ $dossier->kode }}</span>
                @if($dossier->isClosed())
                    <span class="badge bg-secondary"><i class="bi bi-lock-fill me-1"></i>Ditutup</span>
                @elseif($dossier->status === 'aktif')
                    <span class="badge bg-primary-subtle text-primary">Aktif</span>
                @else
                    <span class="badge bg-light text-dark border">Draf</span>
                @endif
            </div>
            <h4 class="fw-bold text-navy mb-1">{{ $dossier->nama }}</h4>
            <p class="text-secondary small mb-0">
                Unit Pengelola: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> · Tahun {{ $dossier->tahun }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(! $dossier->isClosed())
                <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalEditDossier">
                    <i class="bi bi-pencil-square me-1"></i>Edit Kegiatan
                </button>
                @if($canCloseFullScope)
                    <form method="POST" action="{{ route('elabel.dynamic.dossiers.close', $dossier) }}" class="d-inline js-confirm-action" data-confirm-title="Tutup Berkas Kegiatan?" data-confirm-text="Berkas {{ $dossier->kode }} akan dikunci dan tidak dapat diubah lagi setelah ditutup.">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                        <button type="submit" class="btn btn-dark btn-sm">
                            <i class="bi bi-lock-fill me-1"></i>Tutup Kegiatan
                        </button>
                    </form>
                @endif
            @endif
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold text-secondary" href="{{ route('elabel.dynamic.catalog.index') }}">
                <i class="bi bi-file-earmark-text me-1"></i>Daftar Dokumen
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link active fw-semibold" href="{{ route('elabel.dynamic.dossiers.index') }}" aria-current="page">
                <i class="bi bi-folder2-open me-1"></i>Berkas Kegiatan
            </a>
        </li>
    </ul>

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
        <div class="alert alert-danger rounded-3 small" role="alert">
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
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body">
                    <h6 class="fw-bold text-navy mb-3"><i class="bi bi-info-circle me-2 text-primary"></i>Informasi Kegiatan</h6>
                    <div class="row g-2 small">
                        <div class="col-6 col-md-4 text-secondary">Kode Berkas</div>
                        <div class="col-6 col-md-8 font-monospace fw-semibold">{{ $dossier->kode }}</div>

                        <div class="col-6 col-md-4 text-secondary">Tahun Kegiatan</div>
                        <div class="col-6 col-md-8 fw-semibold">{{ $dossier->tahun }}</div>

                        <div class="col-6 col-md-4 text-secondary">Penanggung Jawab</div>
                        <div class="col-6 col-md-8">{{ $dossier->responsibleUser?->name ?? '-' }}</div>

                        <div class="col-6 col-md-4 text-secondary">Pembuat</div>
                        <div class="col-6 col-md-8">{{ $dossier->creator?->name ?? '-' }}</div>

                        <div class="col-6 col-md-4 text-secondary">Waktu Dibuat</div>
                        <div class="col-6 col-md-8">{{ $dossier->created_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</div>

                        @if($dossier->isClosed())
                            <div class="col-6 col-md-4 text-secondary">Ditutup Oleh</div>
                            <div class="col-6 col-md-8">
                                {{ $dossier->closer?->name ?? '-' }}
                                ({{ $dossier->closed_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA)
                            </div>
                        @endif

                        <div class="col-12 col-md-4 text-secondary">Keterangan</div>
                        <div class="col-12 col-md-8">{{ $dossier->keterangan ?: '-' }}</div>
                    </div>
                </div>
            </div>
        </div>

        {{-- Progres Kelengkapan --}}
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 h-100">
                <div class="card-body d-flex flex-column justify-content-between">
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <h6 class="fw-bold text-navy mb-0"><i class="bi bi-check2-square me-2 text-primary"></i>Progres Kelengkapan</h6>
                            @if($progress['status'] === 'lengkap')
                                <span class="badge bg-success-subtle text-success">Lengkap</span>
                            @elseif($progress['status'] === 'belum_lengkap')
                                <span class="badge bg-warning-subtle text-warning-emphasis">Belum Lengkap</span>
                            @else
                                <span class="badge bg-light text-secondary border">Belum Dinilai</span>
                            @endif
                        </div>

                        @if($progress['percent'] !== null)
                            <div class="display-6 fw-bold text-navy mb-2">{{ $progress['percent'] }}%</div>
                            <div class="progress mb-3" style="height: 10px;">
                                <div class="progress-bar {{ $progress['status'] === 'lengkap' ? 'bg-success' : 'bg-warning' }}" role="progressbar" style="width: {{ $progress['percent'] }}%" aria-valuenow="{{ $progress['percent'] }}" aria-valuemin="0" aria-valuemax="100"></div>
                            </div>
                        @else
                            <div class="text-secondary small my-3">
                                Belum ada persyaratan wajib yang ditambahkan. Tambahkan minimal satu persyaratan wajib untuk menghitung persentase kelengkapan.
                            </div>
                        @endif
                    </div>

                    <div class="row g-2 text-center pt-2 border-top small">
                        <div class="col-6">
                            <div class="fw-bold text-navy">{{ $progress['required_fulfilled'] }} / {{ $progress['required_total'] }}</div>
                            <div class="text-secondary">Persyaratan Wajib</div>
                        </div>
                        <div class="col-6 border-start">
                            <div class="fw-bold text-navy">{{ $progress['optional_fulfilled'] }} / {{ $progress['optional_total'] }}</div>
                            <div class="text-secondary">Persyaratan Opsional</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Daftar Persyaratan Dokumen --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3">
        <div class="card-header bg-white border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h6 class="fw-bold text-navy mb-0"><i class="bi bi-list-check me-2 text-primary"></i>Daftar Persyaratan Dokumen</h6>
                <small class="text-secondary">Persyaratan opsional tidak mengurangi persentase kelengkapan.</small>
            </div>
            @if(! $dossier->isClosed())
                <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAddEntry">
                    <i class="bi bi-plus-lg me-1"></i>Tambah Persyaratan
                </button>
            @endif
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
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
                    @forelse($entries as $index => $entry)
                        <tr>
                            <td class="ps-3 text-secondary small">{{ $index + 1 }}</td>
                            <td class="fw-semibold text-navy">{{ $entry['expected_label'] }}</td>
                            <td>
                                @if($entry['required'])
                                    <span class="badge bg-danger-subtle text-danger">Wajib</span>
                                @else
                                    <span class="badge bg-light text-secondary border">Opsional</span>
                                @endif
                            </td>
                            <td>
                                @if($entry['is_linked'])
                                    <span class="badge bg-success-subtle text-success"><i class="bi bi-check-circle me-1"></i>Terpenuhi</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis">Belum Terpenuhi</span>
                                @endif
                            </td>
                            <td>
                                @if($entry['item'])
                                    <div class="small fw-semibold">
                                        <a href="{{ route('elabel.dynamic.catalog.show', $entry['item']['id']) }}" class="text-decoration-none text-navy">
                                            {{ $entry['item']['nama_dokumen'] }}
                                        </a>
                                    </div>
                                    <div class="small text-secondary font-monospace">
                                        {{ $entry['item']['register_no'] ?: '-' }} · {{ $entry['item']['nomor_dokumen'] }}
                                    </div>
                                @else
                                    <span class="text-secondary small">Belum ditautkan</span>
                                @endif
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                @if($dossier->isClosed())
                                    <span class="badge bg-light text-secondary border"><i class="bi bi-lock-fill me-1"></i>Terkunci</span>
                                @elseif($entry['is_linked'])
                                    <form method="POST" action="{{ route('elabel.dynamic.dossiers.entries.unlink', [$dossier, $entry['id']]) }}" class="d-inline js-confirm-action" data-confirm-title="Lepas Tautan Dokumen?" data-confirm-text="Tautan dokumen akan dilepas dari persyaratan ini. Persyaratan dan dokumen sumber tetap tersimpan.">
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
                                        class="btn btn-outline-primary btn-sm js-open-link-modal"
                                        data-entry-id="{{ $entry['id'] }}"
                                        data-entry-label="{{ $entry['expected_label'] }}"
                                        data-link-url="{{ route('elabel.dynamic.dossiers.entries.link', [$dossier, $entry['id']]) }}"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalLinkDocument"
                                    >
                                        <i class="bi bi-link-45deg me-1"></i>Tautkan Dokumen
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center text-secondary py-4">
                                Belum ada persyaratan dokumen pada berkas kegiatan ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- Riwayat Aktivitas --}}
    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header bg-white border-bottom py-3">
            <h6 class="fw-bold text-navy mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Aktivitas</h6>
        </div>
        <div class="table-responsive">
            <table class="table table-sm align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Waktu (WITA)</th>
                        <th>Petugas</th>
                        <th>Aktivitas</th>
                        <th class="pe-3">Ringkasan</th>
                    </tr>
                </thead>
                <tbody>
                    @php
                        $actionLabels = [
                            'dossier_created' => 'Membuat berkas kegiatan',
                            'dossier_updated' => 'Memperbarui berkas kegiatan',
                            'dossier_entry_added' => 'Menambahkan persyaratan dokumen',
                            'dossier_entry_updated' => 'Memperbarui persyaratan dokumen',
                            'dossier_entry_removed' => 'Menghapus persyaratan kosong',
                            'dossier_item_linked' => 'Menautkan dokumen ke persyaratan',
                            'dossier_item_unlinked' => 'Melepas tautan dokumen',
                            'dossier_closed' => 'Menutup dan mengunci berkas kegiatan',
                        ];
                    @endphp
                    @forelse($activities as $event)
                        <tr>
                            <td class="ps-3 small text-secondary text-nowrap">
                                {{ $event->occurred_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i:s') ?? '-' }}
                            </td>
                            <td class="small fw-semibold">{{ $event->actor?->name ?? 'Sistem' }}</td>
                            <td class="small">{{ $actionLabels[$event->action] ?? $event->action }}</td>
                            <td class="small text-secondary pe-3">
                                @if(! empty($event->new_data['expected_label']))
                                    Persyaratan: {{ $event->new_data['expected_label'] }}
                                @elseif(! empty($event->old_data['expected_label']))
                                    Persyaratan: {{ $event->old_data['expected_label'] }}
                                @elseif(! empty($event->new_data['nama']))
                                    {{ $event->new_data['nama'] }}
                                @elseif(! empty($event->new_data['status']))
                                    Status: {{ ucfirst((string) $event->new_data['status']) }}
                                @else
                                    -
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="text-center text-secondary py-3 small">Belum ada riwayat aktivitas.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

@if(! $dossier->isClosed())
    @php
        $rawOldDossierId = old('_form_dossier_id');
        $rawOldContext = old('_form_context');
        $isSameDossierOld = (is_int($rawOldDossierId) || is_string($rawOldDossierId))
            && (string) $rawOldDossierId === (string) $dossier->id;
        $isEditSubmission = $isSameDossierOld && is_string($rawOldContext) && $rawOldContext === 'edit_dossier';
        $isAddEntrySubmission = $isSameDossierOld && is_string($rawOldContext) && $rawOldContext === 'add_entry';
        $rawOldLockVersion = old('lock_version');
        $hasValidOldLockVersion = \App\Http\Requests\Elabel\Dynamic\RequireArchiveDossierLockVersionRequest::isValidPositiveInteger($rawOldLockVersion);

        // Hanya pulihkan input lama ke formulir aktif bila lock_version asli sah.
        // Bila lock_version hilang atau tidak valid, muat ulang formulir dari kondisi terbaru DB.
        $isEditContext = $isEditSubmission && $hasValidOldLockVersion;
        $isAddEntryContext = $isAddEntrySubmission && $hasValidOldLockVersion;
        $editInvalidVersionReloaded = $isEditSubmission && ! $hasValidOldLockVersion;
        $addEntryInvalidVersionReloaded = $isAddEntrySubmission && ! $hasValidOldLockVersion;

        $editLockVersion = $isEditContext ? (string) $rawOldLockVersion : (string) $dossier->lock_version;
        $addEntryLockVersion = $isAddEntryContext ? (string) $rawOldLockVersion : (string) $dossier->lock_version;
        $editVersionChanged = $isEditContext && $editLockVersion !== (string) $dossier->lock_version;
        $addEntryVersionChanged = $isAddEntryContext && $addEntryLockVersion !== (string) $dossier->lock_version;
    @endphp
    {{-- Modal Edit Berkas Kegiatan --}}
    <div class="modal fade" id="modalEditDossier" tabindex="-1" aria-labelledby="modalEditDossierLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('elabel.dynamic.dossiers.update', $dossier) }}" class="modal-content border-0 shadow rounded-4">
                @csrf
                @method('PATCH')
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="edit_dossier">
                <input type="hidden" name="_form_dossier_id" value="{{ $dossier->id }}">
                <input type="hidden" name="lock_version" value="{{ $editLockVersion }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-navy" id="modalEditDossierLabel">Edit Berkas Kegiatan</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($editInvalidVersionReloaded)
                        <div class="alert alert-warning small rounded-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Versi data formulir sebelumnya hilang atau tidak valid. Formulir telah dimuat ulang dari data terbaru tanpa memulihkan isian gagal — periksa kembali seluruh isian sebelum menyimpan.
                        </div>
                    @elseif($editVersionChanged)
                        <div class="alert alert-warning small rounded-3" role="alert">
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
                                <option value="draf" @selected(($isEditContext ? old('status') : $dossier->status) === 'draf')>Draf</option>
                                <option value="aktif" @selected(($isEditContext ? old('status') : $dossier->status) === 'aktif')>Aktif</option>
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
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tambah Persyaratan --}}
    <div class="modal fade" id="modalAddEntry" tabindex="-1" aria-labelledby="modalAddEntryLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <form method="POST" action="{{ route('elabel.dynamic.dossiers.entries.store', $dossier) }}" class="modal-content border-0 shadow rounded-4">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="_form_context" value="add_entry">
                <input type="hidden" name="_form_dossier_id" value="{{ $dossier->id }}">
                <input type="hidden" name="lock_version" value="{{ $addEntryLockVersion }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold text-navy" id="modalAddEntryLabel">Tambah Persyaratan Dokumen</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    @if($addEntryInvalidVersionReloaded)
                        <div class="alert alert-warning small rounded-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Versi data formulir sebelumnya hilang atau tidak valid. Formulir telah dimuat ulang dari versi terbaru tanpa memulihkan isian gagal.
                        </div>
                    @elseif($addEntryVersionChanged)
                        <div class="alert alert-warning small rounded-3" role="alert">
                            <i class="bi bi-exclamation-triangle-fill me-1"></i>
                            Data berkas kegiatan telah diperbarui oleh petugas lain (versi berubah dari {{ $addEntryLockVersion }} ke {{ $dossier->lock_version }}). Muat ulang halaman untuk meninjau versi terbaru sebelum menyimpan.
                        </div>
                    @endif
                    <div class="mb-3">
                        <label for="entry-label" class="form-label small fw-semibold">Nama Persyaratan <span class="text-danger">*</span></label>
                        <input id="entry-label" type="text" name="expected_label" value="{{ $isAddEntryContext ? old('expected_label') : '' }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Surat Keputusan Panitia">
                    </div>
                    <div class="mb-3">
                        <label for="entry-required" class="form-label small fw-semibold">Sifat Persyaratan <span class="text-danger">*</span></label>
                        <select id="entry-required" name="required" class="form-select form-select-sm" required>
                            <option value="1" @selected(($isAddEntryContext ? (string) old('required', '1') : '1') === '1')>Wajib (dihitung dalam progres kelengkapan)</option>
                            <option value="0" @selected(($isAddEntryContext ? (string) old('required', '1') : '1') === '0')>Opsional (tidak mengurangi persentase)</option>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label for="entry-sort" class="form-label small fw-semibold">Urutan Tampilan (Opsional)</label>
                        <input id="entry-sort" type="number" name="sort_order" value="{{ $isAddEntryContext ? old('sort_order') : '' }}" class="form-control form-control-sm" min="0" max="9999" placeholder="Otomatis di urutan terakhir">
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Persyaratan</button>
                </div>
            </form>
        </div>
    </div>

    {{-- Modal Tautkan Dokumen --}}
    <div class="modal fade" id="modalLinkDocument" tabindex="-1" aria-labelledby="modalLinkDocumentLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <form method="POST" action="#" id="formLinkDocument" class="modal-content border-0 shadow rounded-4">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <input type="hidden" name="lock_version" value="{{ $dossier->lock_version }}">
                <div class="modal-header border-bottom">
                    <div>
                        <h5 class="modal-title fw-bold text-navy mb-0" id="modalLinkDocumentLabel">Tautkan Dokumen Arsip</h5>
                        <small class="text-secondary" id="linkEntrySubtitle"></small>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="searchLinkItemInput" class="form-label small fw-semibold">Cari Dokumen Terdaftar pada Unit Ini</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="searchLinkItemInput" class="form-control" placeholder="Ketik nomor register, nomor dokumen, atau nama dokumen...">
                            <button type="button" class="btn btn-outline-primary" id="btnSearchLinkItems">Cari</button>
                        </div>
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
                        <div class="form-text small">Hanya dokumen unit aktif yang berada dalam izin metadata Anda yang ditampilkan.</div>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">
                        <i class="bi bi-link-45deg me-1"></i>Tautkan Dokumen
                    </button>
                </div>
            </form>
        </div>
    </div>
@endif

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const linkModalForm = document.getElementById('formLinkDocument');
    const linkSubtitle = document.getElementById('linkEntrySubtitle');
    const searchInput = document.getElementById('searchLinkItemInput');
    const searchBtn = document.getElementById('btnSearchLinkItems');
    const selectEl = document.getElementById('selectArchiveItemId');
    const searchEndpoint = @json(route('elabel.dynamic.dossiers.search-items', $dossier));
    const initialLinkOptionsHtml = selectEl ? selectEl.innerHTML : '';

    document.querySelectorAll('.js-open-link-modal').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (linkModalForm) {
                linkModalForm.setAttribute('action', btn.dataset.linkUrl || '#');
            }
            if (linkSubtitle) {
                linkSubtitle.textContent = 'Persyaratan: ' + (btn.dataset.entryLabel || '');
            }
            if (searchInput) {
                searchInput.value = '';
            }
            if (selectEl) {
                selectEl.innerHTML = initialLinkOptionsHtml;
                selectEl.selectedIndex = -1;
            }
        });
    });

    @if($errors->any() && (($isAddEntrySubmission ?? false)))
        const addEntryModalEl = document.getElementById('modalAddEntry');
        if (addEntryModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(addEntryModalEl).show();
        }
    @elseif($errors->any() && (($isEditSubmission ?? false)))
        const editDossierModalEl = document.getElementById('modalEditDossier');
        if (editDossierModalEl && window.bootstrap && window.bootstrap.Modal) {
            window.bootstrap.Modal.getOrCreateInstance(editDossierModalEl).show();
        }
    @endif

    async function performItemSearch() {
        if (!selectEl || !searchInput) return;
        const q = searchInput.value.trim();
        try {
            const resp = await fetch(searchEndpoint + '?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json' },
                credentials: 'same-origin'
            });
            if (!resp.ok) return;
            const json = await resp.json();
            selectEl.innerHTML = '';
            const items = Array.isArray(json.data) ? json.data : [];
            if (items.length === 0) {
                const opt = document.createElement('option');
                opt.value = '';
                opt.disabled = true;
                opt.textContent = 'Tidak ditemukan dokumen yang cocok.';
                selectEl.appendChild(opt);
                return;
            }
            items.forEach(function (it) {
                const opt = document.createElement('option');
                opt.value = String(it.id);
                opt.textContent = '[' + (it.register_no || '-') + '] ' + it.nomor_dokumen + ' — ' + it.nama_dokumen + ' (' + (it.tahun_dokumen || '-') + ')';
                selectEl.appendChild(opt);
            });
        } catch (e) {
            // Abaikan kegagalan jaringan sementara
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
            if (window.Swal && typeof window.Swal.fire === 'function') {
                window.Swal.fire({
                    title: title,
                    text: text,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Lanjutkan',
                    cancelButtonText: 'Batal',
                    confirmButtonColor: '#1E40AF'
                }).then(function (result) {
                    if (result.isConfirmed) {
                        form.dataset.confirmed = '1';
                        form.submit();
                    }
                });
            } else {
                form.dataset.confirmed = '1';
                form.submit();
            }
        });
    });
});
</script>
@endpush
@endsection
