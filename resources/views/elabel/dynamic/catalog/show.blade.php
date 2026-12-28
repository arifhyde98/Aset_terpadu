@extends('layouts.app')

@section('content')
@php
    $lifecycle = $item->lifecycle ?? 'aktif';
    $isExited = $lifecycle === 'keluar';
    $isElectronic = $item->medium === 'elektronik';
    $mediumLabel = $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst((string) $item->medium);
    $canEditItem = auth()->user()?->can('edit', $item) ?? false;

    $lifecycleBadge = match ($lifecycle) {
        'keluar' => ['label' => 'Keluar', 'class' => 'bg-danger-subtle text-danger-emphasis'],
        'inaktif' => ['label' => 'Inaktif', 'class' => 'bg-secondary-subtle text-secondary-emphasis'],
        default => ['label' => 'Aktif', 'class' => 'bg-primary-subtle text-primary-emphasis'],
    };

    $digitalBadge = match ($digitalCondition) {
        'lengkap' => ['label' => 'Lengkap', 'class' => 'bg-success-subtle text-success-emphasis'],
        'berkas_rusak' => ['label' => 'Berkas Rusak', 'class' => 'bg-danger-subtle text-danger-emphasis'],
        default => ['label' => 'Belum Dipindai', 'class' => 'bg-warning-subtle text-warning-emphasis'],
    };

    if ($isElectronic) {
        $loanStatusMeta = [
            'label' => 'Non-fisik (elektronik)',
            'class' => 'bg-info-subtle text-info-emphasis',
            'note' => 'Dokumen elektronik tidak dipinjam secara fisik.',
        ];
    } elseif ($isExited) {
        $loanStatusMeta = [
            'label' => 'Keluar dari katalog aktif',
            'class' => 'bg-danger-subtle text-danger-emphasis',
            'note' => 'Slot box dilepas sementara; riwayat dan file tetap tersimpan.',
        ];
    } elseif (! empty($hasActivePhysicalLoan)) {
        $loanStatusMeta = [
            'label' => 'Sedang dipinjam fisik',
            'class' => 'bg-danger-subtle text-danger-emphasis',
            'note' => 'Tidak dapat dikeluarkan hingga pengembalian diselesaikan.',
        ];
    } elseif ($canEditItem) {
        $loanStatusMeta = [
            'label' => 'Tidak ada pinjaman fisik aktif',
            'class' => 'bg-success-subtle text-success-emphasis',
            'note' => 'Terverifikasi pada unit aktif saat halaman dibuka.',
        ];
    } else {
        $loanStatusMeta = [
            'label' => 'Status pinjaman belum ditampilkan',
            'class' => 'bg-secondary-subtle text-secondary-emphasis',
            'note' => 'Informasi pinjaman fisik tidak disimpulkan dari status aktif.',
        ];
    }

    $schemaLabelMap = [];
    foreach (($schemaFields ?? []) as $sf) {
        $sfName = (string) ($sf['name'] ?? '');
        if ($sfName !== '') {
            $schemaLabelMap[$sfName] = (string) ($sf['label'] ?? $sfName);
        }
    }

    $isExitFormError = $errors->any() && (old('modal_source') === 'show_exit' || $errors->has('reason'));
    $resolvedLocation = $locationLabel ?? ($item->box?->nomor_box ?? ($isElectronic ? 'Elektronik' : 'Lokasi belum tercatat'));
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0">
            <div class="d-flex flex-wrap align-items-center gap-1 mb-1">
                <span class="badge bg-primary-subtle text-primary font-monospace">{{ $item->register_no ?: '-' }}</span>
                <span class="badge {{ $lifecycleBadge['class'] }}">{{ $lifecycleBadge['label'] }}</span>
                <span class="badge bg-light text-dark border">{{ $mediumLabel }}</span>
                <span class="badge bg-secondary-subtle text-secondary-emphasis">{{ strtoupper($item->access_level) }}</span>
            </div>
            <h4 class="fw-bold text-navy mb-1 arsip-break-anywhere">{{ $item->nama_dokumen }}</h4>
            <p class="text-secondary small mb-0 arsip-break-anywhere">
                {{ $item->nomor_dokumen }}@if($item->tahun_dokumen) · Tahun {{ $item->tahun_dokumen }}@endif · {{ $item->archiveType?->nama ?? '-' }}
            </p>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            @if(! $isExited)
                @can('loan', $item)
                    <a href="{{ route('elabel.dynamic.services.index', ['item_id' => $item->id]) }}"
                       class="btn btn-primary btn-sm arsip-touch-btn js-open-show-service-modal">
                        <i class="bi bi-inbox me-1" aria-hidden="true"></i>Ajukan Layanan
                    </a>
                @endcan
                @if(! $isElectronic)
                    @can('edit', $item)
                        <a href="{{ route('elabel.dynamic.movements.index', ['item_id' => $item->id]) }}"
                           class="btn btn-outline-secondary btn-sm arsip-touch-btn js-open-show-movement-modal">
                            <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Pindahkan
                        </a>
                    @endcan
                @endif
                @can('edit', $item)
                    <details class="arsip-other-actions-menu">
                        <summary class="btn btn-outline-secondary btn-sm arsip-touch-btn">
                            <i class="bi bi-three-dots me-1" aria-hidden="true"></i>Tindakan lain
                        </summary>
                        <div class="arsip-other-actions-panel shadow-sm">
                            <a href="#form-exit-arsip"
                               class="arsip-other-actions-link text-danger js-open-show-exit-modal">
                                <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Keluarkan dari katalog aktif
                            </a>
                        </div>
                    </details>
                @endcan
            @elseif($canEditItem)
                <a href="{{ route('elabel.dynamic.exits.index', ['state' => 'open']) }}" class="btn btn-outline-primary btn-sm arsip-touch-btn">
                    <i class="bi bi-arrow-counterclockwise me-1" aria-hidden="true"></i>Pulihkan di Arsip Keluar
                </a>
            @endif
            <a href="{{ $backToCatalogUrl ?? route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm arsip-touch-btn">Kembali ke Katalog</a>
        </div>
    </div>

    <div class="row g-2 mb-3 arsip-summary-strip">
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-secondary fw-semibold text-uppercase" style="font-size: 0.72rem;">Lokasi Penyimpanan</div>
                <div class="fw-bold mt-1 {{ $isExited ? 'text-danger' : ($item->box?->nomor_box ? 'font-monospace text-navy' : 'text-secondary') }}">
                    {{ $resolvedLocation }}
                </div>
                <div class="small text-secondary mt-1">
                    @if($isExited)
                        Slot box dilepas sementara
                    @elseif($isElectronic)
                        Penyimpanan digital (tanpa box fisik)
                    @else
                        @if($item->box?->rack?->room)
                            {{ $item->box->rack->room->kode }} / {{ $item->box->rack->kode }} · T{{ $item->box->shelf_no ?? 1 }}
                        @elseif($item->box?->lokasi_rak)
                            {{ $item->box->lokasi_rak }}
                        @else
                            Detail rak belum tercatat
                        @endif
                        @if($item->folder)
                            · Map {{ $item->folder->kode }}
                        @endif
                    @endif
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-secondary fw-semibold text-uppercase" style="font-size: 0.72rem;">Status Peminjaman</div>
                <div class="mt-1">
                    <span class="badge {{ $loanStatusMeta['class'] }}">{{ $loanStatusMeta['label'] }}</span>
                </div>
                <div class="small text-secondary mt-1">{{ $loanStatusMeta['note'] }}</div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-secondary fw-semibold text-uppercase" style="font-size: 0.72rem;">Kondisi File</div>
                <div class="mt-1">
                    <span class="badge {{ $digitalBadge['class'] }}">{{ $digitalBadge['label'] }}</span>
                </div>
                <div class="small text-secondary mt-1">
                    @can('readFile', $item)
                        {{ $item->primaryVersions->count() }} versi berkas terverifikasi
                    @else
                        Akses berkas memerlukan izin baca berkas
                    @endcan
                </div>
            </div>
        </div>
        <div class="col-12 col-sm-6 col-xl-3">
            <div class="card border-0 shadow-sm rounded-4 p-3 h-100">
                <div class="text-secondary fw-semibold text-uppercase" style="font-size: 0.72rem;">Bentuk &amp; Akses</div>
                <div class="fw-bold text-navy mt-1">{{ $mediumLabel }}</div>
                <div class="small text-secondary mt-1">Tingkat akses: {{ strtoupper($item->access_level) }} · Status: {{ $lifecycleBadge['label'] }}</div>
            </div>
        </div>
    </div>

    @include('elabel.dynamic.catalog.partials.grant-review-card', ['expectedItemId' => $item->id])

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Informasi Dokumen <span class="text-secondary fw-normal small">(Skema v{{ $item->typeVersion?->version ?? 1 }})</span></h6>
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-secondary">Nomor Register</dt>
                    <dd class="col-sm-8 font-monospace">{{ $item->register_no ?: '-' }}</dd>
                    <dt class="col-sm-4 text-secondary">Nomor Dokumen</dt>
                    <dd class="col-sm-8 arsip-break-anywhere">{{ $item->nomor_dokumen ?: '-' }}</dd>
                    <dt class="col-sm-4 text-secondary">Jenis Arsip</dt>
                    <dd class="col-sm-8">{{ $item->archiveType?->nama ?? '-' }}</dd>
                    <dt class="col-sm-4 text-secondary">Lokasi Penyimpanan</dt>
                    <dd class="col-sm-8 {{ $isExited ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace' : '') }}">
                        {{ $resolvedLocation }}@if(! $isExited && $item->folder) / {{ $item->folder->kode }} — {{ $item->folder->nama }} @endif
                    </dd>
                    <dt class="col-sm-4 text-secondary">Kondisi File</dt>
                    <dd class="col-sm-8"><span class="badge {{ $digitalBadge['class'] }}">{{ $digitalBadge['label'] }}</span></dd>
                    @foreach(($item->metadata ?? []) as $k => $v)
                        <dt class="col-sm-4 text-secondary arsip-break-anywhere">{{ $schemaLabelMap[$k] ?? $k }}</dt>
                        <dd class="col-sm-8 arsip-break-anywhere">{{ is_bool($v) ? ($v ? 'Ya' : 'Tidak') : ($v !== null && $v !== '' ? $v : '-') }}</dd>
                    @endforeach
                </dl>
            </div>

            @can('edit', $item)
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Ubah Informasi</h6>
                <form method="POST" action="{{ route('elabel.dynamic.catalog.update', $item) }}">
                    @csrf
                    @method('PATCH')
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="lock_version" value="{{ $item->lock_version }}">
                    <div class="row g-2">
                        <div class="col-12 col-md-6">
                            <label for="editNomorDokumen" class="form-label small fw-semibold">Nomor Dokumen</label>
                            <input id="editNomorDokumen" type="text" name="nomor_dokumen" value="{{ old('nomor_dokumen', $item->nomor_dokumen) }}" class="form-control form-control-sm" required maxlength="150">
                        </div>
                        <div class="col-12 col-md-6">
                            <label for="editTahunDokumen" class="form-label small fw-semibold">Tahun Dokumen</label>
                            <input id="editTahunDokumen" type="number" name="tahun_dokumen" value="{{ old('tahun_dokumen', $item->tahun_dokumen) }}" class="form-control form-control-sm" min="1900" max="2100">
                        </div>
                        <div class="col-12">
                            <label for="editNamaDokumen" class="form-label small fw-semibold">Nama / Perihal Dokumen</label>
                            <input id="editNamaDokumen" type="text" name="nama_dokumen" value="{{ old('nama_dokumen', $item->nama_dokumen) }}" class="form-control form-control-sm" required maxlength="255">
                        </div>
                        @foreach(($schemaFields ?? []) as $field)
                            @php
                                $fName = $field['name'] ?? '';
                                $fLabel = $field['label'] ?? $fName;
                                $fType = $field['type'] ?? 'text';
                                $fReq = !empty($field['required']);
                                $fVal = old("metadata.{$fName}", $item->metadata[$fName] ?? '');
                                $fEditId = 'edit-meta-'.preg_replace('/[^a-zA-Z0-9_-]/', '-', $fName);
                            @endphp
                            @if($fName !== '')
                                <div class="col-12 col-md-6">
                                    <label for="{{ $fEditId }}" class="form-label small fw-semibold">{{ $fLabel }} @if($fReq)<span class="text-danger">*</span>@endif</label>
                                    @if($fType === 'textarea')
                                        <textarea id="{{ $fEditId }}" name="metadata[{{ $fName }}]" rows="2" class="form-control form-control-sm" @required($fReq)>{{ $fVal }}</textarea>
                                    @elseif($fType === 'select')
                                        <select id="{{ $fEditId }}" name="metadata[{{ $fName }}]" class="form-select form-select-sm" @required($fReq)>
                                            <option value="">-- Pilih --</option>
                                            @foreach(($field['options'] ?? []) as $opt)
                                                <option value="{{ $opt }}" @selected((string) $fVal === (string) $opt)>{{ $opt }}</option>
                                            @endforeach
                                        </select>
                                    @else
                                        <input id="{{ $fEditId }}"
                                               type="{{ in_array($fType, ['number', 'date'], true) ? $fType : 'text' }}"
                                               name="metadata[{{ $fName }}]"
                                               value="{{ $fVal }}"
                                               class="form-control form-control-sm"
                                               @required($fReq)>
                                    @endif
                                </div>
                            @endif
                        @endforeach
                        <div class="col-12 mt-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan</button>
                            <span class="small text-secondary">Jika muncul galat konflik versi (diubah di tab lain), muat ulang halaman lalu simpan ulang.</span>
                        </div>
                    </div>
                </form>
            </div>

            @if(! $isExited)
            <details id="form-exit-arsip" class="card border-0 shadow-sm rounded-4 p-3 mb-3 arsip-danger-details" @if($isExitFormError) open @endif>
                <summary class="d-flex justify-content-between align-items-center gap-2">
                    <span class="fw-bold text-danger small">
                        <i class="bi bi-exclamation-octagon me-1" aria-hidden="true"></i>Keluarkan dari katalog aktif (formulir langsung)
                    </span>
                    <span class="small text-secondary">Buka / Tutup</span>
                </summary>
                <div class="pt-3 mt-2 border-top">
                    <div class="bg-body-tertiary border rounded-3 p-2 mb-3 small">
                        <div><strong>Nomor Register:</strong> <span class="font-monospace fw-bold text-navy">{{ $item->register_no ?: '-' }}</span></div>
                        <div class="mt-1">
                            @if($isElectronic)
                                Status dokumen berubah menjadi <strong>Keluar</strong> tanpa pelepasan slot box fisik.
                            @else
                                Slot box fisik <span class="font-monospace fw-semibold">{{ $item->box?->nomor_box ?? '-' }}</span> akan dilepas agar tersedia kembali.
                            @endif
                            Riwayat dan file digital tetap tersimpan serta dapat dipulihkan dari menu <strong>Arsip Keluar</strong>.
                        </div>
                    </div>

                    @if(! empty($hasActivePhysicalLoan))
                        <div class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis small py-2 mb-3">
                            <i class="bi bi-lock-fill me-1" aria-hidden="true"></i>Dokumen sedang dipinjam secara fisik dan tidak dapat dikeluarkan sampai pengembalian diselesaikan.
                        </div>
                    @endif

                    <form method="POST" action="{{ route('elabel.dynamic.items.exit', $item) }}">
                        @csrf
                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                        <input type="hidden" name="modal_source" value="show_exit">
                        <div class="mb-2">
                            <label for="exitReasonInput" class="form-label small fw-semibold">Alasan Pengeluaran <span class="text-danger">*</span></label>
                            <textarea id="exitReasonInput"
                                      name="reason"
                                      rows="2"
                                      class="form-control form-control-sm @error('reason') is-invalid @enderror"
                                      required
                                      maxlength="1000"
                                      @disabled(! empty($hasActivePhysicalLoan))
                                      placeholder="Misal: Diserahkan ke Inspektorat sesuai Berita Acara">{{ $isExitFormError ? old('reason') : '' }}</textarea>
                            @error('reason')
                                <div class="invalid-feedback">{{ $message }}</div>
                            @enderror
                        </div>
                        <div class="d-flex flex-wrap align-items-center gap-2">
                            <button type="submit" class="btn btn-outline-danger btn-sm" @disabled(! empty($hasActivePhysicalLoan))>
                                <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Keluarkan dari katalog aktif
                            </button>
                            <a href="{{ url()->current() }}" class="btn btn-light btn-sm">Batal</a>
                        </div>
                    </form>
                </div>
            </details>
            @endif
            @endcan
        </div>

        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Riwayat File</h6>
                @forelse($item->primaryVersions as $ver)
                    @php
                        $verExt = strtolower((string) $ver->file_type);
                        $verMime = strtolower((string) $ver->mime);
                        $canPreviewFormat = in_array($verExt, ['pdf', 'jpg', 'jpeg', 'png'], true)
                            || in_array($verMime, ['application/pdf', 'image/jpeg', 'image/png'], true);
                    @endphp
                    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 border-bottom py-2 small">
                        <div class="min-w-0">
                            <span class="badge bg-primary-subtle text-primary me-1">v{{ $ver->version }}</span>
                            <span class="text-break">{{ $ver->file_title }}</span>
                        </div>
                        <div class="d-inline-flex gap-1 flex-shrink-0">
                            @if($canPreviewFormat)
                                @can('preview', $item)
                                    <button type="button"
                                            class="btn btn-sm btn-outline-secondary js-archive-preview-btn"
                                            data-preview-url="{{ route('elabel.dynamic.items.versions.preview', [$item, $ver]) }}"
                                            data-download-url="{{ route('elabel.dynamic.items.versions.download', [$item, $ver]) }}"
                                            data-title="v{{ $ver->version }} — {{ $ver->file_title }}"
                                            data-mime="{{ $verMime ?: ($verExt === 'pdf' ? 'application/pdf' : 'image/jpeg') }}">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Pratinjau
                                    </button>
                                @endcan
                            @endif
                            @can('download', $item)
                                <a href="{{ route('elabel.dynamic.items.versions.download', [$item, $ver]) }}" class="btn btn-sm btn-outline-primary">Unduh</a>
                            @endcan
                        </div>
                    </div>
                @empty
                    <p class="small text-secondary mb-0">Belum ada berkas digital terverifikasi.</p>
                @endforelse

                @can('edit', $item)
                <hr class="my-3">
                <h6 class="fw-bold text-navy small mb-2">Unggah Versi Berkas Baru</h6>
                <form method="POST" action="{{ route('elabel.dynamic.items.versions.store', $item) }}" enctype="multipart/form-data">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="kind" value="primary">
                    <input type="hidden" name="logical_key" value="main">
                    <div class="mb-2">
                        <label for="uploadNewVersionFile" class="form-label small fw-semibold">Pilih Berkas Baru (PDF / JPG / PNG)</label>
                        <input id="uploadNewVersionFile" type="file" name="file" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png" required>
                    </div>
                    <button type="submit" class="btn btn-sm btn-primary">Unggah Versi Baru</button>
                </form>
                @endcan
            </div>

            @can('manageGrants', $item)
            @php
                $showAbilityLabels = [
                    'view_metadata' => 'Lihat Metadata',
                    'read_file' => 'Baca Berkas',
                    'download' => 'Unduh Berkas',
                    'edit' => 'Sunting',
                    'loan' => 'Layanan / Pinjam',
                ];
                $showGrantsMap = [];
                foreach (($activeGrantsByUser ?? []) as $uid => $abList) {
                    $showGrantsMap[(string) $uid] = array_values((array) $abList);
                }
            @endphp
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <h6 class="fw-bold text-navy mb-2">Hak Akses Per Objek (Dokumen Sensitif)</h6>
                <p class="small text-secondary mb-3">Atur kemampuan spesifik (lihat metadata, baca, unduh, sunting, pinjam) per petugas pada unit ini.</p>
                <form id="showDetailGrantForm" method="POST" action="{{ route('elabel.dynamic.items.grants.sync', $item) }}" class="js-grant-form" data-register-no="{{ $item->register_no }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="grant_snapshot_token" value="{{ $grantSnapshotToken ?? '' }}">
                    <input type="hidden" id="showGrantKnownActivePresent" name="known_active_present" value="1" disabled>
                    <input type="hidden" id="showGrantRevocationConfirmed" name="revocation_confirmed" value="1" disabled>
                    <div id="showGrantKnownActiveContainer"></div>
                    <div class="mb-2">
                        <label for="grantUserSelect" class="form-label small fw-semibold">Petugas Penerima Izin</label>
                        <select id="grantUserSelect" name="user_id" class="form-select form-select-sm js-grant-user-select" required>
                            <option value="">-- Pilih Petugas Unit --</option>
                            @foreach(($unitMembers ?? []) as $member)
                                <option value="{{ $member->id }}" data-user-name="{{ $member->name }}">
                                    {{ $member->name }} ({{ $member->email }})
                                    @if(!empty($activeGrantsByUser[$member->id]))
                                        [{{ implode(', ', $activeGrantsByUser[$member->id]) }}]
                                    @endif
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div id="showGrantCurrentBox" class="border rounded-3 p-2 mb-2 small bg-body-tertiary d-none">
                        <div class="text-secondary fw-semibold mb-1" style="font-size: 0.75rem;">Hak Akses Saat Ini</div>
                        <div id="showGrantCurrentText" class="text-body">-</div>
                        <div id="showGrantExpiryNote" class="text-warning-emphasis mt-1 d-none" style="font-size: 0.75rem;"></div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block">Kemampuan (Abilities)</label>
                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItemGrant::ABILITIES as $ability)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input js-show-grant-ability-cb" type="checkbox" name="abilities[]" value="{{ $ability }}" id="grant-{{ $ability }}">
                                <label class="form-check-label small" for="grant-{{ $ability }}">{{ $showAbilityLabels[$ability] ?? $ability }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div id="showGrantDiffBox" class="rounded-3 p-2 mb-3 small border d-none">
                        <div class="fw-bold mb-1" style="font-size: 0.75rem;">Ringkasan Perubahan</div>
                        <div id="showGrantDiffContent"></div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" id="showGrantSaveBtn" class="btn btn-sm btn-outline-primary">Simpan Hak Akses</button>
                        <button type="submit" name="revoke_all" value="1" class="btn btn-sm btn-outline-danger js-revoke-all-btn">
                            <i class="bi bi-shield-x me-1" aria-hidden="true"></i>Cabut Semua Izin
                        </button>
                    </div>
                </form>
            </div>
            @endcan
        </div>
    </div>
</div>

@include('elabel.dynamic.catalog.partials.show-operation-modals')

@can('preview', $item)
<div class="modal fade" id="modalArchivePreview" tabindex="-1" aria-labelledby="modalArchivePreviewTitle" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold small text-truncate" id="modalArchivePreviewTitle">Pratinjau Berkas Privat</h5>
                <div class="d-flex align-items-center gap-2 ms-auto">
                    @can('download', $item)
                        <a id="archivePreviewDownloadLink" href="#" class="btn btn-outline-primary btn-sm">
                            <i class="bi bi-download me-1" aria-hidden="true"></i>Unduh
                        </a>
                    @endcan
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
            </div>
            <div class="modal-body p-2 bg-body-tertiary">
                <div id="archivePreviewViewport" class="d-flex align-items-center justify-content-center" style="min-height: 65vh;">
                    <span class="text-secondary small">Memuat pratinjau berkas...</span>
                </div>
            </div>
        </div>
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalArchivePreview');
    const titleEl = document.getElementById('modalArchivePreviewTitle');
    const viewport = document.getElementById('archivePreviewViewport');
    const dlLink = document.getElementById('archivePreviewDownloadLink');
    let lastPreviewTrigger = null;

    if (!modalEl || !viewport) return;

    const clearViewport = function () {
        viewport.querySelectorAll('iframe').forEach(function (f) {
            f.setAttribute('src', 'about:blank');
        });
        viewport.innerHTML = '';
    };

    document.querySelectorAll('.js-archive-preview-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            lastPreviewTrigger = btn;
            const url = btn.dataset.previewUrl || '';
            const dlUrl = btn.dataset.downloadUrl || '';
            const mime = (btn.dataset.mime || '').toLowerCase();
            if (titleEl) titleEl.textContent = btn.dataset.title || 'Pratinjau Berkas Privat';
            if (dlLink && dlUrl) dlLink.setAttribute('href', dlUrl);

            clearViewport();

            if (mime.startsWith('image/')) {
                const img = document.createElement('img');
                img.src = url;
                img.alt = btn.dataset.title || 'Pratinjau gambar berkas arsip';
                img.className = 'img-fluid rounded shadow-sm';
                img.style.maxHeight = '75vh';
                viewport.appendChild(img);
            } else {
                const iframe = document.createElement('iframe');
                iframe.src = url;
                iframe.title = btn.dataset.title || 'Pratinjau PDF berkas arsip';
                iframe.className = 'w-100 border-0 rounded';
                iframe.style.height = '75vh';
                viewport.appendChild(iframe);
            }

            bootstrap.Modal.getOrCreateInstance(modalEl).show();
        });
    });

    modalEl.addEventListener('hidden.bs.modal', function () {
        clearViewport();
        if (lastPreviewTrigger && typeof lastPreviewTrigger.focus === 'function') {
            lastPreviewTrigger.focus();
        }
    });
});
</script>
@endcan

@can('manageGrants', $item)
<script>
document.addEventListener('DOMContentLoaded', function () {
    const form = document.getElementById('showDetailGrantForm');
    if (!form) return;

    const grantsMap = @json($showGrantsMap ?? []);
    const expiriesMap = @json($activeGrantExpiriesByUser ?? []);
    const abilityLabels = @json($showAbilityLabels ?? []);

    const select = form.querySelector('#grantUserSelect');
    const knownPresentInput = form.querySelector('#showGrantKnownActivePresent');
    const revocationConfirmedInput = form.querySelector('#showGrantRevocationConfirmed');
    const knownContainer = form.querySelector('#showGrantKnownActiveContainer');
    const currentBox = form.querySelector('#showGrantCurrentBox');
    const currentText = form.querySelector('#showGrantCurrentText');
    const expiryNote = form.querySelector('#showGrantExpiryNote');
    const diffBox = form.querySelector('#showGrantDiffBox');
    const diffContent = form.querySelector('#showGrantDiffContent');
    const saveBtn = form.querySelector('#showGrantSaveBtn');
    const revokeBtn = form.querySelector('.js-revoke-all-btn');
    const checkboxes = Array.from(form.querySelectorAll('.js-show-grant-ability-cb'));

    if (!select) return;

    let isSubmitting = false;
    let previousUserId = '';

    const getBeforeFor = function (uid) {
        if (!uid) return [];
        return Array.isArray(grantsMap[uid]) ? grantsMap[uid] : [];
    };

    const getSelected = function () {
        return checkboxes.filter(function (cb) { return cb.checked; }).map(function (cb) { return cb.value; });
    };

    const computeDiffFor = function (uid) {
        if (!uid) return { before: [], after: [], added: [], removed: [] };
        const before = getBeforeFor(uid);
        const after = getSelected();
        const added = after.filter(function (ab) { return before.indexOf(ab) === -1; });
        const removed = before.filter(function (ab) { return after.indexOf(ab) === -1; });
        return { before: before, after: after, added: added, removed: removed };
    };

    const formatList = function (arr) {
        return arr.map(function (ab) { return abilityLabels[ab] || ab; }).join(', ');
    };

    const syncKnownInputs = function (uid, abilities) {
        if (knownPresentInput) {
            knownPresentInput.disabled = !uid;
        }
        if (!knownContainer) return;
        knownContainer.innerHTML = '';
        abilities.forEach(function (ab) {
            const inp = document.createElement('input');
            inp.type = 'hidden';
            inp.name = 'known_active_abilities[]';
            inp.value = ab;
            knownContainer.appendChild(inp);
        });
    };

    const updateUi = function () {
        const uid = select.value;
        if (!uid) {
            if (currentBox) currentBox.classList.add('d-none');
            if (diffBox) diffBox.classList.add('d-none');
            if (saveBtn) saveBtn.disabled = true;
            if (revokeBtn) revokeBtn.disabled = true;
            return;
        }

        const diff = computeDiffFor(uid);
        const hasChanges = diff.added.length > 0 || diff.removed.length > 0;

        if (currentBox && currentText) {
            currentBox.classList.remove('d-none');
            currentText.textContent = diff.before.length > 0 ? formatList(diff.before) : 'Belum memiliki izin aktif pada dokumen ini.';
        }

        const userExps = expiriesMap[uid] || {};
        const expParts = Object.keys(userExps).map(function (ab) {
            return (abilityLabels[ab] || ab) + ' s.d. ' + userExps[ab];
        });
        if (expiryNote) {
            if (expParts.length > 0) {
                expiryNote.textContent = 'Batas waktu aktif dipertahankan otomatis: ' + expParts.join('; ') + '.';
                expiryNote.classList.remove('d-none');
            } else {
                expiryNote.textContent = '';
                expiryNote.classList.add('d-none');
            }
        }

        if (saveBtn) saveBtn.disabled = !hasChanges || isSubmitting;
        if (revokeBtn) revokeBtn.disabled = diff.before.length === 0 || isSubmitting;

        if (diffBox && diffContent) {
            diffBox.classList.remove('d-none', 'bg-body-tertiary', 'bg-warning-subtle', 'border-warning-subtle', 'bg-danger-subtle', 'border-danger-subtle', 'bg-success-subtle', 'border-success-subtle');
            diffContent.innerHTML = '';
            if (!hasChanges) {
                diffBox.classList.add('bg-body-tertiary');
                diffContent.textContent = 'Tidak ada perubahan hak akses.';
            } else {
                if (diff.removed.length > 0 && diff.after.length === 0) {
                    diffBox.classList.add('bg-danger-subtle', 'border-danger-subtle');
                } else if (diff.removed.length > 0) {
                    diffBox.classList.add('bg-warning-subtle', 'border-warning-subtle');
                } else {
                    diffBox.classList.add('bg-success-subtle', 'border-success-subtle');
                }
                if (diff.added.length > 0) {
                    const el = document.createElement('div');
                    el.className = 'text-success-emphasis';
                    el.textContent = '+ Ditambahkan: ' + formatList(diff.added);
                    diffContent.appendChild(el);
                }
                if (diff.removed.length > 0) {
                    const el = document.createElement('div');
                    el.className = 'text-danger-emphasis fw-semibold';
                    el.textContent = '− Dicabut: ' + formatList(diff.removed);
                    diffContent.appendChild(el);
                }
            }
        }
    };

    const confirmAction = function (title, text, onConfirm) {
        if (typeof window.Swal !== 'undefined') {
            window.Swal.fire({
                title: title,
                text: text,
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#dc2626',
                confirmButtonText: 'Ya, Lanjutkan',
                cancelButtonText: 'Batal',
                reverseButtons: true,
            }).then(function (result) {
                if (result.isConfirmed) onConfirm();
            });
        } else if (window.confirm(text)) {
            onConfirm();
        }
    };

    select.addEventListener('change', function () {
        const nextUid = select.value;
        if (previousUserId !== '' && previousUserId !== nextUid) {
            const prevDiff = computeDiffFor(previousUserId);
            if (prevDiff.added.length > 0 || prevDiff.removed.length > 0) {
                if (!window.confirm('Ada perubahan izin yang belum disimpan untuk petugas sebelumnya. Ganti petugas dan buang perubahan?')) {
                    select.value = previousUserId;
                    return;
                }
            }
        }
        previousUserId = nextUid;
        const before = getBeforeFor(nextUid);
        syncKnownInputs(nextUid, before);
        checkboxes.forEach(function (cb) {
            cb.checked = before.indexOf(cb.value) !== -1;
        });
        updateUi();
    });

    checkboxes.forEach(function (cb) {
        cb.addEventListener('change', updateUi);
    });

    if (revokeBtn) {
        revokeBtn.addEventListener('click', function (e) {
            if (!select.value || isSubmitting) {
                e.preventDefault();
                return;
            }
            const selectedOption = select.options[select.selectedIndex];
            const userName = selectedOption?.getAttribute('data-user-name') || selectedOption?.textContent?.trim() || 'petugas terpilih';
            const regNo = form.getAttribute('data-register-no') || '';
            const before = getBeforeFor(select.value);
            const promptText = 'Cabut semua izin (' + formatList(before) + ') untuk ' + userName + ' pada dokumen ' + regNo + '?';
            e.preventDefault();
            confirmAction('Cabut Semua Izin?', promptText, function () {
                isSubmitting = true;
                if (saveBtn) saveBtn.disabled = true;
                revokeBtn.disabled = true;
                if (revocationConfirmedInput) revocationConfirmedInput.disabled = false;
                const hidden = document.createElement('input');
                hidden.type = 'hidden';
                hidden.name = 'revoke_all';
                hidden.value = '1';
                form.appendChild(hidden);
                form.submit();
            });
        });
    }

    form.addEventListener('keydown', function (ev) {
        if (ev.key === 'Enter') {
            const diff = computeDiffFor(select.value);
            if (!select.value || (diff.added.length === 0 && diff.removed.length === 0)) {
                ev.preventDefault();
            }
        }
    });

    form.addEventListener('submit', function (ev) {
        if (isSubmitting) {
            ev.preventDefault();
            return;
        }
        const diff = computeDiffFor(select.value);
        if (!select.value || (diff.added.length === 0 && diff.removed.length === 0)) {
            ev.preventDefault();
            updateUi();
            return;
        }
        if (diff.removed.length > 0) {
            ev.preventDefault();
            const selectedOption = select.options[select.selectedIndex];
            const userName = selectedOption?.getAttribute('data-user-name') || selectedOption?.textContent?.trim() || 'petugas terpilih';
            const regNo = form.getAttribute('data-register-no') || '';
            const isAll = diff.after.length === 0;
            const title = isAll ? 'Konfirmasi Pencabutan Semua Izin' : 'Konfirmasi Perubahan Izin';
            const promptText = (isAll ? 'Semua izin (' : 'Izin (') + formatList(diff.removed) + ') untuk ' + userName + ' pada dokumen ' + regNo + ' akan dicabut. Lanjutkan?';
            confirmAction(title, promptText, function () {
                isSubmitting = true;
                if (saveBtn) saveBtn.disabled = true;
                if (revokeBtn) revokeBtn.disabled = true;
                if (revocationConfirmedInput) revocationConfirmedInput.disabled = false;
                if (isAll) {
                    const hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = 'revoke_all';
                    hidden.value = '1';
                    form.appendChild(hidden);
                }
                form.submit();
            });
            return;
        }
        isSubmitting = true;
        if (saveBtn) saveBtn.disabled = true;
        if (revokeBtn) revokeBtn.disabled = true;
    });

    updateUi();
});
</script>
@endcan
@can('edit', $item)
<script>
document.addEventListener('DOMContentLoaded', function () {
    if (window.location.hash === '#uploadNewVersionFile') {
        const uploadInput = document.getElementById('uploadNewVersionFile');
        if (uploadInput) {
            uploadInput.scrollIntoView({ behavior: 'smooth', block: 'center' });
            uploadInput.focus({ preventScroll: true });
        }
    } else if (window.location.hash === '#form-exit-arsip') {
        const exitDetails = document.getElementById('form-exit-arsip');
        if (exitDetails && exitDetails.tagName === 'DETAILS') {
            exitDetails.open = true;
            exitDetails.scrollIntoView({ behavior: 'smooth', block: 'center' });
        }
    }
});
</script>
@endcan
@endsection
