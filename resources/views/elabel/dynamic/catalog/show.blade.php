@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">{{ $item->nama_dokumen }}</h4>
            <p class="text-secondary small mb-0 font-monospace">
                {{ $item->register_no }} · {{ $item->nomor_dokumen }} · Bentuk: {{ ucfirst($item->medium) }} · Akses: {{ strtoupper($item->access_level) }} · Status: {{ strtoupper($item->lifecycle ?? 'aktif') }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            @if(($item->lifecycle ?? 'aktif') !== 'keluar')
                @can('loan', $item)
                    <a href="{{ route('elabel.dynamic.services.index', ['item_id' => $item->id]) }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-inbox me-1" aria-hidden="true"></i>Ajukan Layanan
                    </a>
                @endcan
                @if($item->medium !== 'elektronik')
                    @can('edit', $item)
                        <a href="{{ route('elabel.dynamic.movements.index', ['item_id' => $item->id]) }}" class="btn btn-outline-secondary btn-sm">
                            <i class="bi bi-arrow-left-right me-1" aria-hidden="true"></i>Pindahkan
                        </a>
                    @endcan
                @endif
                @can('edit', $item)
                    <a href="#form-exit-arsip" class="btn btn-outline-danger btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Keluarkan Arsip
                    </a>
                @endcan
            @endif
            <a href="{{ $backToCatalogUrl ?? route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Kembali ke Katalog</a>
        </div>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Metadata Dokumen (Skema v{{ $item->typeVersion?->version ?? 1 }})</h6>
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-secondary">Jenis Arsip</dt>
                    <dd class="col-sm-8">{{ $item->archiveType?->nama ?? '-' }}</dd>
                    <dt class="col-sm-4 text-secondary">Box / Map</dt>
                    <dd class="col-sm-8 {{ ($item->lifecycle ?? 'aktif') === 'keluar' ? 'text-danger fw-semibold' : ($item->box?->nomor_box ? 'font-monospace' : '') }}">
                        {{ $locationLabel ?? ($item->box?->nomor_box ?? ($item->medium === 'elektronik' ? 'Elektronik' : 'Lokasi belum tercatat')) }}@if(($item->lifecycle ?? 'aktif') !== 'keluar' && $item->folder) / {{ $item->folder->kode }} @endif
                    </dd>
                    <dt class="col-sm-4 text-secondary">Kondisi Digital</dt>
                    <dd class="col-sm-8">{{ strtoupper(str_replace('_', ' ', $digitalCondition)) }}</dd>
                    @foreach(($item->metadata ?? []) as $k => $v)
                        <dt class="col-sm-4 text-secondary">{{ $k }}</dt>
                        <dd class="col-sm-8">{{ is_bool($v) ? ($v ? 'Ya' : 'Tidak') : ($v ?? '-') }}</dd>
                    @endforeach
                </dl>
            </div>

            @can('edit', $item)
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Sunting Metadata Dokumen</h6>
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
                        <div class="col-12 mt-2">
                            <button type="submit" class="btn btn-primary btn-sm">Simpan Perubahan Metadata</button>
                        </div>
                    </div>
                </form>
            </div>

            @if(($item->lifecycle ?? 'aktif') !== 'keluar')
            <div id="form-exit-arsip" class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-danger mb-2">Keluarkan Arsip dari Katalog Aktif</h6>
                <p class="small text-secondary mb-2">Arsip keluar melepas slot box fisik tanpa menghapus riwayat atau berkas digitalnya.</p>
                <form method="POST" action="{{ route('elabel.dynamic.items.exit', $item) }}">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <div class="mb-2">
                        <label for="exitReasonInput" class="form-label small fw-semibold">Alasan Pengeluaran</label>
                        <textarea id="exitReasonInput" name="reason" rows="2" class="form-control form-control-sm" required maxlength="1000" placeholder="Misal: Diserahkan ke Inspektorat sesuai Berita Acara"></textarea>
                    </div>
                    <button type="submit" class="btn btn-outline-danger btn-sm">Catat sebagai Arsip Keluar</button>
                </form>
            </div>
            @endif
            @endcan
        </div>

        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Riwayat Versi Berkas Privat</h6>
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
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <h6 class="fw-bold text-navy mb-2">Hak Akses Per Objek (Dokumen Sensitif)</h6>
                <p class="small text-secondary mb-3">Atur kemampuan spesifik (lihat metadata, baca, unduh, sunting, pinjam) per petugas pada unit ini.</p>
                <form method="POST" action="{{ route('elabel.dynamic.items.grants.sync', $item) }}" class="js-grant-form" data-register-no="{{ $item->register_no }}">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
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
                    <div class="mb-3">
                        <label class="form-label small fw-semibold d-block">Kemampuan (Abilities)</label>
                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItemGrant::ABILITIES as $ability)
                            <div class="form-check form-check-inline">
                                <input class="form-check-input" type="checkbox" name="abilities[]" value="{{ $ability }}" id="grant-{{ $ability }}">
                                <label class="form-check-label small" for="grant-{{ $ability }}">{{ $ability }}</label>
                            </div>
                        @endforeach
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-outline-primary">Simpan Hak Akses</button>
                        <button type="submit" name="revoke_all" value="1" class="btn btn-sm btn-outline-danger js-revoke-all-btn">
                            <i class="bi bi-shield-x me-1"></i>Cabut Semua Izin
                        </button>
                    </div>
                </form>
            </div>
            @endcan
        </div>
    </div>
</div>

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
    document.querySelectorAll('.js-grant-form').forEach(function (form) {
        const revokeBtn = form.querySelector('.js-revoke-all-btn');
        if (!revokeBtn) return;
        revokeBtn.addEventListener('click', function (e) {
            const select = form.querySelector('.js-grant-user-select');
            const selectedOption = select ? select.options[select.selectedIndex] : null;
            if (!select || !select.value) {
                return;
            }
            const userName = selectedOption?.getAttribute('data-user-name') || selectedOption?.textContent?.trim() || 'petugas terpilih';
            const regNo = form.getAttribute('data-register-no') || '';
            const promptText = 'Cabut semua izin untuk ' + userName + ' pada dokumen ' + regNo + '?';
            if (typeof window.Swal !== 'undefined') {
                e.preventDefault();
                window.Swal.fire({
                    title: 'Cabut Semua Izin?',
                    text: promptText,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    confirmButtonText: 'Ya, Cabut Semua Izin',
                    cancelButtonText: 'Batal',
                    reverseButtons: true,
                }).then(function (result) {
                    if (result.isConfirmed) {
                        const hidden = document.createElement('input');
                        hidden.type = 'hidden';
                        hidden.name = 'revoke_all';
                        hidden.value = '1';
                        form.appendChild(hidden);
                        form.submit();
                    }
                });
            } else if (!window.confirm(promptText)) {
                e.preventDefault();
            }
        });
    });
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
    }
});
</script>
@endcan
@endsection
