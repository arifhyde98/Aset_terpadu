<style>
    .detail-label {
        font-size: 0.72rem;
        text-transform: uppercase;
        letter-spacing: 0.05em;
        color: var(--bs-secondary-color, #94a3b8);
        font-weight: 700;
        margin-bottom: 0.25rem;
    }
    .detail-value {
        font-size: 0.95rem;
        font-weight: 600;
        margin-bottom: 0.85rem;
    }
    .modal-tabs .nav-link {
        font-size: 0.88rem;
        font-weight: 600;
        border: none;
        border-bottom: 2px solid transparent;
        padding: 0.75rem 1rem;
        margin-right: 0.25rem;
        background: transparent;
        transition: all 0.2s ease;
    }
    .modal-tabs .nav-link:hover {
        color: #3b82f6;
    }
    .modal-tabs .nav-link.active {
        color: #3b82f6;
        border-bottom-color: #3b82f6;
        background: transparent;
    }
    .detail-card-surface {
        border-radius: 1rem;
        border: 1px solid var(--border-color, rgba(0,0,0,0.08));
    }
    .v-timeline {
        position: relative;
        padding-left: 1.5rem;
        list-style: none;
        margin-bottom: 0;
    }
    .v-timeline::before {
        content: '';
        position: absolute;
        top: 0; bottom: 0; left: 0.4rem;
        width: 2px;
        background: var(--border-color, rgba(148, 163, 184, 0.3));
    }
    .v-timeline-item {
        position: relative;
        padding-bottom: 1.25rem;
    }
    .v-timeline-item:last-child { padding-bottom: 0; }
    .v-timeline-node {
        position: absolute;
        left: -1.5rem; top: 0.25rem;
        width: 14px; height: 14px;
        border-radius: 50%;
        border: 2px solid var(--bs-body-bg, #fff);
        box-shadow: 0 0 0 2px rgba(59, 130, 246, 0.5);
        z-index: 1;
    }
</style>

@php
    $canManageAset = in_array(auth()->user()?->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN])
        || (auth()->user()?->role === \App\Enums\UserRole::OPD && (int)$aset->opd_id === (int)auth()->user()?->opd_id)
        || (auth()->user()?->role === \App\Enums\UserRole::KPB && (int)$aset->sub_opd_id === (int)auth()->user()?->sub_opd_id);
@endphp

<div class="modal-header border-bottom px-4 py-3">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1 flex-wrap">
            <span class="badge bg-primary-subtle text-primary font-monospace px-2.5 py-1 d-inline-flex align-items-center gap-1.5" style="font-size: 0.8rem;" title="NIBAR (Nomor Induk Barang)">
                <i class="bi bi-upc-scan"></i>
                <span>NIBAR: {{ $aset->kode_aset ?? '-' }}</span>
                @if(!empty($aset->kode_aset) && $aset->kode_aset !== '-')
                    <button type="button" class="btn btn-link p-0 text-primary border-0 ms-1 btn-copy-nibar" data-nibar="{{ $aset->kode_aset }}" title="Salin NIBAR" style="font-size: 0.75rem; line-height: 1;">
                        <i class="bi bi-clipboard"></i>
                    </button>
                @endif
            </span>
            <span class="badge bg-secondary-subtle text-body-secondary fw-normal px-2.5 py-1" style="font-size: 0.78rem;">
                {{ $aset->opdSipat->nama ?? $aset->opd ?? '-' }}
            </span>
            @if($aset->targetSertifikat && $aset->targetSertifikat->isNotEmpty())
                @php
                    $targetYears = $aset->targetSertifikat->pluck('tahun')->unique()->implode(', ');
                @endphp
                <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle px-2.5 py-1" style="font-size: 0.78rem;">
                    <i class="bi bi-bullseye text-warning me-1"></i> Target Pensertifikatan ({{ $targetYears }})
                </span>
            @endif
        </div>
        <div class="d-flex align-items-center gap-2 flex-wrap">
            <h4 class="modal-title fw-bold mb-0 text-body">{{ $aset->nama_aset }}</h4>
            @if($aset->masterNamaAset?->kelompok)
                <span class="badge bg-secondary-subtle text-body border border-secondary-subtle px-2 py-0.5 rounded-pill" style="font-size: 0.75rem;">
                    <i class="bi bi-tag me-1"></i>{{ $aset->masterNamaAset->kelompok }}
                </span>
            @endif
        </div>
    </div>
    <button type="button" class="btn-close shadow-none" data-bs-dismiss="modal" aria-label="Tutup"></button>
</div>

<!-- Navigasi 6 Tab -->
<div class="px-4 pt-3 border-bottom">
    <ul class="nav nav-tabs modal-tabs border-bottom-0" id="assetDetailTabs" role="tablist">
        <li class="nav-item" role="presentation">
            <button class="nav-link active" id="info-tab" data-bs-toggle="tab" data-bs-target="#tab-info" type="button" role="tab">
                <i class="bi bi-info-circle me-1.5"></i>Informasi Utama
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="timeline-tab" data-bs-toggle="tab" data-bs-target="#tab-timeline" type="button" role="tab">
                <i class="bi bi-hourglass-split me-1.5"></i>Riwayat & Proses BPN
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="security-tab" data-bs-toggle="tab" data-bs-target="#tab-security" type="button" role="tab">
                <i class="bi bi-shield-check me-1.5"></i>Pengamanan Fisik
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="docs-tab" data-bs-toggle="tab" data-bs-target="#tab-docs" type="button" role="tab">
                <i class="bi bi-file-earmark-pdf me-1.5"></i>Dokumen Lampiran
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="elabel-tab" data-bs-toggle="tab" data-bs-target="#tab-elabel" type="button" role="tab">
                <i class="bi bi-box-seam me-1.5"></i>Arsip Fisik (eLabel)
            </button>
        </li>
        <li class="nav-item" role="presentation">
            <button class="nav-link" id="surat-penyerahan-tab" data-bs-toggle="tab" data-bs-target="#tab-surat-penyerahan" type="button" role="tab">
                <i class="bi bi-file-earmark-text me-1.5"></i>Surat Penyerahan (eLabel)
                @if(isset($elabelSuratPenyerahan) && $elabelSuratPenyerahan->isNotEmpty())
                    <span class="badge bg-primary-subtle text-primary rounded-pill ms-1">{{ $elabelSuratPenyerahan->count() }}</span>
                @endif
            </button>
        </li>
    </ul>
</div>

<div class="modal-body p-4">
    <div class="tab-content" id="assetDetailTabsContent">
        
        <!-- TAB 1: Informasi Utama -->
        <div class="tab-pane fade show active" id="tab-info" role="tabpanel">
            @if($aset->targetSertifikat && $aset->targetSertifikat->isNotEmpty())
                @php
                    $targets = $aset->targetSertifikat;
                    $targetYears = $targets->pluck('tahun')->unique()->implode(', ');
                @endphp
                <div class="alert alert-warning border-0 bg-warning bg-opacity-10 text-dark rounded-3 mb-3 d-flex align-items-center gap-3">
                    <div class="p-2 bg-warning bg-opacity-25 rounded-circle text-warning-emphasis">
                        <i class="bi bi-bullseye fs-4"></i>
                    </div>
                    <div>
                        <div class="fw-bold">Aset Masuk Target Pensertifikatan</div>
                        <div class="small text-secondary">
                            Bidang tanah ini tercatat dalam target kuota pensertifikatan tanah Pemda pada <strong>Tahun {{ $targetYears }}</strong>.
                        </div>
                    </div>
                </div>
            @endif
            <div class="detail-card-surface p-4">
                <div class="row g-2">
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">OPD PENGELOLA</div>
                        <div class="detail-value text-body">{{ $aset->opdSipat->nama ?? $aset->opd ?? '-' }}</div>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">PENGGUNAAN / PERUNTUKAN</div>
                        <div class="detail-value text-body">{{ $aset->peruntukan ?? '-' }}</div>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">LUAS TANAH</div>
                        <div class="detail-value text-success font-monospace">{{ number_format($aset->luas ?? 0, 0, ',', '.') }} <span class="fw-normal text-secondary">m²</span></div>
                    </div>
                    
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">HARGA PEROLEHAN</div>
                        <div class="detail-value text-body font-monospace">
                            {{ $aset->harga_perolehan ? 'Rp ' . number_format($aset->harga_perolehan, 2, ',', '.') : '-' }}
                        </div>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">TANGGAL PEROLEHAN</div>
                        <div class="detail-value text-body">{{ $aset->tanggal_perolehan ?? '-' }}</div>
                    </div>
                    <div class="col-md-6 col-lg-4">
                        <div class="detail-label">DASAR PEROLEHAN</div>
                        <div class="detail-value text-body">{{ $aset->dasar_perolehan ?? '-' }}</div>
                    </div>

                    <div class="col-12 my-2"><hr class="text-secondary opacity-25 m-0"></div>

                    <div class="col-lg-6">
                        <div class="detail-label">ALAMAT / LOKASI TANAH</div>
                        <div class="p-3 bg-body rounded-3 border text-body" style="font-size: 0.9rem;">
                            <div class="d-flex align-items-start gap-2">
                                <i class="bi bi-geo-alt text-secondary opacity-75 fs-5 mt-0.5 flex-shrink-0"></i>
                                <div class="flex-grow-1">
                                    <div class="fw-semibold">{{ $aset->alamat ?? 'Belum ada alamat detail' }}</div>
                                    @if($aset->wilayahKecamatan || $aset->wilayahDesa)
                                        <div class="mt-2 d-flex align-items-center gap-1.5 flex-wrap">
                                            @if($aset->wilayahKecamatan)
                                                <span class="badge bg-body-secondary text-secondary border px-2 py-0.5" style="font-size: 0.72rem;">
                                                    Kecamatan: <strong class="text-body">{{ $aset->wilayahKecamatan->nama }}</strong>
                                                </span>
                                            @endif
                                            @if($aset->wilayahDesa)
                                                <span class="badge bg-body-secondary text-secondary border px-2 py-0.5" style="font-size: 0.72rem;">
                                                    Desa/Kelurahan: <strong class="text-body">{{ $aset->wilayahDesa->nama }}</strong>
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="detail-label">LATITUDE (GIS)</div>
                        <div class="detail-value text-primary font-monospace">{{ $aset->lat ?? '-' }}</div>
                    </div>
                    <div class="col-sm-6 col-lg-3">
                        <div class="detail-label">LONGITUDE (GIS)</div>
                        <div class="detail-value text-primary font-monospace">{{ $aset->lng ?? '-' }}</div>
                    </div>

                    <div class="col-12 my-2"><hr class="text-secondary opacity-25 m-0"></div>

                    <div class="col-12">
                        <div class="detail-label">KETERANGAN TAMBAHAN</div>
                        <div class="text-secondary small">{{ $aset->keterangan ?? 'Tidak ada catatan tambahan.' }}</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: Riwayat & Proses BPN -->
        <div class="tab-pane fade" id="tab-timeline" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h6 class="fw-bold mb-0 text-body">Kronologi Pensertifikatan BPN</h6>
                    <small class="text-secondary">Tahapan pengurusan sertifikat tanah di BPN Kabupaten Donggala</small>
                </div>
                @if($canManageAset)
                <button type="button" class="btn btn-sm btn-primary rounded-pill px-3" data-bs-toggle="collapse" data-bs-target="#formTambahProses">
                    <i class="bi bi-plus-lg me-1"></i> Tambah Status BPN
                </button>
                @endif
            </div>

            @if($canManageAset)
            <!-- Form Tambah Status BPN -->
            <div class="collapse mb-4" id="formTambahProses">
                <div class="detail-card-surface p-3 border-top border-3 border-primary">
                    <h6 class="fw-bold mb-3 small text-body">Form Tambah Log Tahapan BPN</h6>
                    <form action="{{ route('sipat.aset.storeProses', $aset->id_aset) }}" method="POST">
                        @csrf
                        <div class="row g-2">
                            <div class="col-md-6">
                                <label class="form-label small text-secondary mb-1">Status Tahapan BPN</label>
                                <select name="id_status" class="form-select form-select-sm" required>
                                    <option value="">-- Pilih Status --</option>
                                    @foreach($statusList as $st)
                                        <option value="{{ $st->id_status }}">{{ $st->nama_status }}</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-secondary mb-1">Catatan / Keterangan</label>
                                <input type="text" name="keterangan" class="form-control form-control-sm" placeholder="Contoh: Pengukuran ulang oleh BPN">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-secondary mb-1">Tanggal Proses <span class="text-danger">*</span></label>
                                <input type="date" name="tanggal_proses" class="form-control form-control-sm" value="{{ date('Y-m-d') }}" required>
                            </div>
                        </div>
                        <div class="text-end mt-3">
                            <button type="button" class="btn btn-sm btn-secondary rounded-pill me-1" data-bs-toggle="collapse" data-bs-target="#formTambahProses">Batal</button>
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4"><i class="bi bi-save me-1"></i>Simpan Status</button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            <div class="detail-card-surface p-4">
                @if(empty($prosesList) || count($prosesList) == 0)
                    <div class="text-center py-4 text-secondary">
                        <i class="bi bi-clock-history fs-1 mb-2 d-block opacity-50"></i>
                        Belum ada riwayat proses dicatat untuk aset ini.
                    </div>
                @else
                    <ul class="v-timeline">
                        @foreach($prosesList as $proses)
                            <li class="v-timeline-item">
                                <div class="v-timeline-node bg-primary"></div>
                                <div class="p-3 bg-body rounded-3 border">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div>
                                            <span class="badge bg-primary-subtle text-primary border border-primary-subtle mb-2">
                                                {{ $proses->statusProses->nama_status ?? 'Proses BPN' }}
                                            </span>
                                            <h6 class="fw-bold mb-1 text-body">{{ $proses->keterangan ?? 'Tanpa catatan' }}</h6>
                                            <div class="text-secondary small">
                                                <i class="bi bi-calendar-event me-1"></i> 
                                                {{ $proses->tanggal_proses ?? $proses->tgl_mulai ?? '-' }}
                                            </div>
                                        </div>
                                        @if($canManageAset)
                                        <div class="d-flex align-items-center gap-1">
                                            <button type="button" class="btn btn-sm btn-outline-warning rounded-circle p-1 px-2" data-bs-toggle="collapse" data-bs-target="#formEditProses-{{ $proses->id_proses }}" title="Edit Status">
                                                <i class="bi bi-pencil-square"></i>
                                            </button>
                                            <form action="{{ route('sipat.aset.destroyProses', [$aset->id_aset, $proses->id_proses]) }}" method="POST" onsubmit="return confirm('Apakah Anda yakin ingin menghapus riwayat status proses BPN ini?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="btn btn-sm btn-outline-danger rounded-circle p-1 px-2" title="Hapus Status">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                        @endif
                                    </div>

                                    @if($canManageAset)
                                    <!-- Form Edit Status BPN (Collapse) -->
                                    <div class="collapse mt-3 pt-3 border-top" id="formEditProses-{{ $proses->id_proses }}">
                                        <h6 class="fw-bold mb-2 small text-body"><i class="bi bi-pencil-square me-1 text-warning"></i>Edit Log Tahapan BPN</h6>
                                        <form action="{{ route('sipat.aset.updateProses', [$aset->id_aset, $proses->id_proses]) }}" method="POST">
                                            @csrf
                                            @method('PUT')
                                            <div class="row g-2">
                                                <div class="col-md-6">
                                                    <label class="form-label small text-secondary mb-1">Status Tahapan BPN <span class="text-danger">*</span></label>
                                                    <select name="id_status" class="form-select form-select-sm" required>
                                                        <option value="">-- Pilih Status --</option>
                                                        @foreach($statusList as $st)
                                                            <option value="{{ $st->id_status }}" {{ (int)$proses->id_status === (int)$st->id_status ? 'selected' : '' }}>{{ $st->nama_status }}</option>
                                                        @endforeach
                                                    </select>
                                                </div>
                                                <div class="col-md-6">
                                                    <label class="form-label small text-secondary mb-1">Tanggal Proses <span class="text-danger">*</span></label>
                                                    <input type="date" name="tanggal_proses" class="form-control form-control-sm" value="{{ $proses->tanggal_proses ?? $proses->tgl_mulai ?? date('Y-m-d') }}" required>
                                                </div>
                                                <div class="col-12">
                                                    <label class="form-label small text-secondary mb-1">Catatan / Keterangan</label>
                                                    <input type="text" name="keterangan" class="form-control form-control-sm" value="{{ $proses->keterangan }}" placeholder="Contoh: Pengukuran ulang oleh BPN">
                                                </div>
                                            </div>
                                            <div class="text-end mt-2">
                                                <button type="button" class="btn btn-sm btn-secondary rounded-pill me-1" data-bs-toggle="collapse" data-bs-target="#formEditProses-{{ $proses->id_proses }}">Batal</button>
                                                <button type="submit" class="btn btn-sm btn-warning text-dark rounded-pill px-3"><i class="bi bi-check-lg me-1"></i>Simpan Perubahan</button>
                                            </div>
                                        </form>
                                    </div>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </div>
        </div>

        <!-- TAB 3: Pengamanan Fisik -->
        <div class="tab-pane fade" id="tab-security" role="tabpanel">
            <div class="detail-card-surface p-4 mx-auto" style="max-width: 650px;">
                <h6 class="fw-bold text-body mb-3"><i class="bi bi-shield-check text-success me-2"></i>Status Pengamanan Fisik Aset</h6>
                @if(!$canManageAset)
                    <div class="alert alert-secondary border-0 small py-2 px-3 mb-3 d-flex align-items-center gap-2">
                        <i class="bi bi-lock-fill text-secondary"></i>
                        <span>Mode Hanya Baca: Anda hanya dapat melihat data pengamanan fisik aset OPD lain.</span>
                    </div>
                @endif
                <form action="{{ route('sipat.aset.storePengamanan', $aset->id_aset) }}" method="POST">
                    @csrf
                    <div class="row g-3 mb-4">
                        <div class="col-md-6">
                            <div class="form-check form-switch p-3 border rounded-3 bg-body d-flex align-items-center justify-content-between">
                                <label class="form-check-label fw-semibold text-body cursor-pointer" for="chk_sertifikat">Sertifikat Ada & Valid</label>
                                <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" name="sertifikat_ada" id="chk_sertifikat" value="1" {{ !empty($pengamanan->sertifikat_ada) ? 'checked' : '' }} {{ !$canManageAset ? 'disabled' : '' }}>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch p-3 border rounded-3 bg-body d-flex align-items-center justify-content-between">
                                <label class="form-check-label fw-semibold text-body cursor-pointer" for="chk_papan">Papan Nama Pemda</label>
                                <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" name="papan_nama" id="chk_papan" value="1" {{ !empty($pengamanan->papan_nama) ? 'checked' : '' }} {{ !$canManageAset ? 'disabled' : '' }}>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch p-3 border rounded-3 bg-body d-flex align-items-center justify-content-between">
                                <label class="form-check-label fw-semibold text-body cursor-pointer" for="chk_pagar">Pagar Batas/Patok</label>
                                <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" name="pagar" id="chk_pagar" value="1" {{ !empty($pengamanan->pagar) ? 'checked' : '' }} {{ !$canManageAset ? 'disabled' : '' }}>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch p-3 border rounded-3 bg-body d-flex align-items-center justify-content-between">
                                <label class="form-check-label fw-semibold text-body cursor-pointer" for="chk_dikuasai">Dikuasai Pihak Lain</label>
                                <input class="form-check-input ms-0 mt-0" type="checkbox" role="switch" name="dikuasai_pihak_lain" id="chk_dikuasai" value="1" {{ !empty($pengamanan->dikuasai_pihak_lain) ? 'checked' : '' }} {{ !$canManageAset ? 'disabled' : '' }}>
                            </div>
                        </div>
                    </div>

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold text-secondary">Tanggal Pengecekan Lapangan</label>
                            <input type="date" name="tgl_cek" class="form-control" value="{{ $pengamanan->tgl_cek ?? '' }}" {{ !$canManageAset ? 'readonly disabled' : '' }}>
                        </div>
                        <div class="col-12">
                            <label class="form-label small fw-semibold text-secondary">Catatan Kondisi Fisik Lapangan</label>
                            <textarea name="catatan" class="form-control" rows="3" placeholder="Tuliskan kondisi fisik tanah di lapangan..." {{ !$canManageAset ? 'readonly disabled' : '' }}>{{ $pengamanan->catatan ?? '' }}</textarea>
                        </div>
                    </div>

                    @if($canManageAset)
                    <div class="text-end mt-4">
                        <button type="submit" class="btn btn-success rounded-pill px-4 shadow-sm">
                            <i class="bi bi-save me-1"></i> Simpan Status Pengamanan
                        </button>
                    </div>
                    @endif
                </form>
            </div>
        </div>

        <!-- TAB 4: Dokumen Lampiran -->
        <div class="tab-pane fade" id="tab-docs" role="tabpanel">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h6 class="mb-0 fw-bold text-body">Arsip Dokumen Digital</h6>
                    <small class="text-secondary">Berkas digital sertifikat, SKPT, dan dokumen tanah</small>
                </div>
                @if($canManageAset)
                <button class="btn btn-sm btn-primary rounded-pill px-3 shadow-sm" type="button" data-bs-toggle="collapse" data-bs-target="#formUploadDokumen">
                    <i class="bi bi-cloud-arrow-up me-1"></i> Upload Dokumen
                </button>
                @endif
            </div>

            @if($canManageAset)
            <!-- Form Upload Dokumen -->
            <div class="collapse mb-4" id="formUploadDokumen">
                <div class="detail-card-surface p-4 border-top border-3 border-indigo">
                    <h6 class="fw-bold mb-3 small text-body">Form Upload Dokumen Baru</h6>
                    <form action="{{ route('sipat.aset.storeDokumen', $aset->id_aset) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        <div class="row g-3">
                            <div class="col-md-6">
                                <label class="form-label small text-secondary mb-1">Jenis Dokumen</label>
                                <input type="text" name="jenis_dokumen" class="form-control" placeholder="Cth: Sertifikat Hak Pakai / SKPT" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small text-secondary mb-1">Status Dokumen</label>
                                <input type="text" name="status_dokumen" class="form-control" placeholder="Cth: Asli / Salinan">
                            </div>
                            <div class="col-12">
                                <label class="form-label small text-secondary mb-1">Pilih File (PDF/JPG/PNG max 10MB)</label>
                                <input type="file" name="file" class="form-control" required>
                            </div>
                        </div>
                        <div class="text-end mt-3">
                            <button type="button" class="btn btn-sm btn-secondary rounded-pill me-1" data-bs-toggle="collapse" data-bs-target="#formUploadDokumen">Batal</button>
                            <button type="submit" class="btn btn-sm btn-primary rounded-pill px-4"><i class="bi bi-upload me-1"></i>Upload Sekarang</button>
                        </div>
                    </form>
                </div>
            </div>
            @endif

            <div class="detail-card-surface overflow-hidden">
                @if(empty($dokumenList) || count($dokumenList) == 0)
                    <div class="text-center py-5 text-secondary">
                        <i class="bi bi-folder-x fs-1 mb-2 d-block opacity-50"></i>
                        Belum ada dokumen yang diunggah untuk aset ini.
                    </div>
                @else
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead class="bg-body text-secondary small">
                                <tr>
                                    <th class="ps-4 py-3">JENIS DOKUMEN</th>
                                    <th class="py-3">STATUS</th>
                                    <th class="py-3">TANGGAL UPLOAD</th>
                                    <th class="text-end pe-4 py-3">AKSI</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach($dokumenList as $dok)
                                    <tr>
                                        <td class="ps-4 fw-semibold text-body">{{ $dok->jenis_dokumen }}</td>
                                        <td><span class="badge bg-info-subtle text-info">{{ $dok->status_dokumen ?? 'Asli' }}</span></td>
                                        <td class="text-secondary small">{{ $dok->uploaded_at ?? '-' }}</td>
                                        <td class="text-end pe-4">
                                            @if($dok->file_path)
                                                <a href="{{ asset('storage/' . $dok->file_path) }}" target="_blank" class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                                    <i class="bi bi-eye me-1"></i> Buka File
                                                </a>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </div>
        </div>

        <!-- TAB 5: Arsip Fisik (eLabel) -->
        <div class="tab-pane fade" id="tab-elabel" role="tabpanel">
            <div class="detail-card-surface p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2">
                    <h6 class="fw-bold mb-0 text-body"><i class="bi bi-box-seam me-1 text-primary"></i> Integrasi Arsip Fisik (eLabel)</h6>
                    <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1.5 fs-6 fw-bold">Modul eLABEL</span>
                </div>

                @php
                    $isElabelAdmin = auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true);
                @endphp

                @if($elabelSertifikat)
                    @php
                        $sertifikatPdfUrl = $isElabelAdmin
                            ? route('elabel.sertifikat.view-pdf', $elabelSertifikat->id)
                            : route('sipat.aset.sertifikat-pdf', $aset->id_aset);
                    @endphp
                    <div class="alert alert-success border-0 bg-success bg-opacity-10 text-success rounded-3 mb-4 d-flex align-items-center justify-content-between">
                        <div>
                            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                            <strong>Sertifikat Terverifikasi di Modul eLabel</strong> - Data fisik arsip telah tersimpan di gudang aset.
                        </div>
                        @if($isElabelAdmin)
                        <a href="{{ route('elabel.sertifikat.show', $elabelSertifikat->id) }}" target="_blank" class="btn btn-sm btn-success fw-bold">
                            <i class="bi bi-eye me-1"></i> Buka Katalog eLabel
                        </a>
                        @endif
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <div class="p-3 bg-body rounded-3 border h-100">
                                <small class="text-secondary d-block fw-semibold text-uppercase mb-1">KODE BOX GUDANG</small>
                                <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 fs-6 rounded-3 fw-bold">
                                    <i class="bi bi-archive me-1"></i> {{ $elabelSertifikat->box->box_code ?? 'Box Belum Ditentukan' }}
                                </span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-body rounded-3 border h-100">
                                <small class="text-secondary d-block fw-semibold text-uppercase mb-1">LOKASI RAK / WILAYAH</small>
                                <span class="fw-bold text-dark fs-6"><i class="bi bi-geo-alt text-danger me-1"></i> {{ $elabelSertifikat->box->lokasi ?? $elabelSertifikat->lokasi ?? '-' }}</span>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="p-3 bg-body rounded-3 border h-100">
                                <small class="text-secondary d-block fw-semibold text-uppercase mb-1">NO. SERTIPIKAT (eLABEL)</small>
                                <span class="fw-bold text-navy font-monospace fs-6">{{ $elabelSertifikat->no_sertipikat }}</span>
                                @if($elabelSertifikat->tanggal_sertifikat)
                                    <div class="small text-secondary mt-1"><i class="bi bi-calendar-event text-primary me-1"></i> Terbit: {{ $elabelSertifikat->tanggal_sertifikat->format('d/m/Y') }}</div>
                                @endif
                            </div>
                        </div>
                    </div>

                    <div class="row g-3 mb-4">
                        <div class="col-md-4">
                            <small class="text-secondary d-block fw-semibold text-uppercase mb-1">STATUS PENGGUNAAN</small>
                            <div class="fw-semibold text-dark">{{ $elabelSertifikat->status_penggunaan ?: '-' }}</div>
                        </div>
                        <div class="col-md-4">
                            <small class="text-secondary d-block fw-semibold text-uppercase mb-1">ATAS NAMA PEMILIK</small>
                            <div class="fw-semibold text-dark">{{ $elabelSertifikat->nama_pemilik ?: '-' }}</div>
                        </div>
                        <div class="col-md-4">
                            <small class="text-secondary d-block fw-semibold text-uppercase mb-1">DINAS / OPD PENGGUNA</small>
                            <div class="fw-semibold text-dark">{{ $elabelSertifikat->dinas ?: '-' }}</div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-2 pt-3 border-top">
                        @if($elabelSertifikat->hasPdfFile())
                            <a href="{{ $sertifikatPdfUrl }}" target="_blank" class="btn btn-primary fw-medium shadow-sm">
                                <i class="bi bi-file-earmark-pdf me-1"></i> Buka Fullscreen PDF
                            </a>
                        @endif

                        @if($isElabelAdmin && $elabelSertifikat->box_id)
                            <a href="{{ route('elabel.sertifikat-boxes.label', ['id' => $elabelSertifikat->box_id, 'autoprint' => 1]) }}" target="_blank" class="btn btn-outline-success fw-medium">
                                <i class="bi bi-printer me-1"></i> Cetak Label Box Fisik
                            </a>
                            <a href="{{ route('elabel.sertifikat-boxes.show', $elabelSertifikat->box_id) }}" target="_blank" class="btn btn-light border fw-medium">
                                <i class="bi bi-box-seam me-1"></i> Detail Box Gudang
                            </a>
                        @endif
                    </div>

                    <!-- DIRECT LIVE PREVIEW SCAN PDF SERTIFIKAT -->
                    @if($elabelSertifikat->hasPdfFile())
                        <div class="mt-4 pt-3 border-top">
                            <div class="d-flex align-items-center justify-content-between mb-2">
                                <h6 class="fw-bold mb-0 text-navy"><i class="bi bi-file-earmark-pdf text-danger me-1"></i> Viewer Scan PDF Sertifikat Tanah (eLabel)</h6>
                                <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2.5 py-1 small">PDF Viewer</span>
                            </div>
                            <div class="rounded-4 overflow-hidden border shadow-sm" style="height: 520px; background: #525659;">
                                <iframe src="{{ $sertifikatPdfUrl }}" style="width: 100%; height: 100%; border: none;"></iframe>
                            </div>
                        </div>
                    @else
                        <div class="mt-4 pt-3 border-top">
                            <div class="p-3 bg-light rounded-3 border text-center text-secondary">
                                <i class="bi bi-file-earmark-x fs-2 d-block mb-1 text-warning opacity-75"></i>
                                <span class="small fw-semibold">File scan PDF sertifikat belum diunggah di Katalog eLabel.</span>
                                @if($isElabelAdmin)
                                <div class="mt-2">
                                    <a href="{{ route('elabel.sertifikat.edit', $elabelSertifikat->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-upload me-1"></i> Upload Scan PDF Sekarang
                                    </a>
                                </div>
                                @endif
                            </div>
                        </div>
                    @endif
                @else
                    @php
                        $isBersertifikat = false;
                        if ($aset->latestProses && $aset->latestProses->statusProses) {
                            $status = $aset->latestProses->statusProses;
                            if ($status->kategori === 'bersertifikat' || 
                                str_contains(strtolower($status->nama_status), 'sertifikat') || 
                                str_contains(strtolower($status->nama_status), 'selesai')) {
                                $isBersertifikat = true;
                            }
                        }
                    @endphp

                    @if($isBersertifikat)
                        <div class="alert alert-warning border-0 bg-warning bg-opacity-10 text-dark rounded-3 mb-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-exclamation-triangle-fill text-warning me-2 fs-5"></i>
                                <div>
                                    <strong>Sertifikat Belum Terdaftar di Modul eLabel</strong>
                                    <div class="small text-secondary mt-1">Dokumen fisik sertifikat untuk aset ini belum tercatat dalam sistem penataan box gudang eLabel.</div>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 bg-body rounded-3 border text-center my-3">
                            <i class="bi bi-folder-plus text-primary fs-1 d-block mb-2"></i>
                            <h6 class="fw-bold text-dark mb-1">Daftarkan Sertifikat Fisik Sekarang</h6>
                            <p class="text-secondary small mb-3">
                                @if($isElabelAdmin)
                                    Klik tombol di bawah untuk mendaftarkan sertifikat tanah ini langsung ke Katalog eLabel dengan data terisi otomatis.
                                @else
                                    Pendaftaran sertifikat fisik ke Katalog eLabel dikelola oleh Admin Aset (BMD) / Super Admin.
                                @endif
                            </p>
                            
                            @if($isElabelAdmin)
                            <a href="{{ route('elabel.sertifikat.create', [
                                'nibar' => $aset->kode_aset ?? '',
                                'no_sertipikat' => $aset->no_sertifikat ?? '',
                                'spesifikasi' => $aset->nama_aset ?? '',
                                'dinas' => $aset->opdSipat->nama ?? $aset->opd ?? '',
                                'sipat_opd_id' => $aset->opd_id ?? '',
                                'nama_pemilik' => 'Pemerintah Kabupaten Donggala',
                                'luas' => $aset->luas ?? '',
                                'tanggal_perolehan' => $aset->tanggal_perolehan ?? '',
                                'nilai_perolehan' => $aset->harga_perolehan ?? '',
                                'cara_perolehan' => $aset->dasar_perolehan ?? '',
                                'tanggal_sertifikat' => $aset->latestProses?->tgl_selesai ?? $aset->latestProses?->tanggal_proses ?? '',
                                'alamat' => $aset->alamat ?? '',
                                'lokasi' => $aset->wilayahKecamatan->nama ?? '',
                                'status_penggunaan' => $aset->peruntukan ?? '',
                            ]) }}" target="_blank" class="btn btn-primary fw-bold px-4 py-2 shadow-sm">
                                <i class="bi bi-plus-lg me-1"></i> + Daftarkan ke Katalog eLabel
                            </a>
                            @endif
                        </div>
                    @else
                        <div class="alert alert-danger border-0 bg-danger bg-opacity-10 text-danger rounded-3 mb-4">
                            <div class="d-flex align-items-center">
                                <i class="bi bi-x-circle-fill text-danger me-2 fs-5"></i>
                                <div>
                                    <strong>Pendaftaran Arsip Fisik Ditangguhkan</strong>
                                    <div class="small text-secondary mt-1">
                                        Status proses pengurusan aset tanah saat ini adalah: <strong>{{ $aset->latestProses->statusProses->nama_status ?? 'Belum Diurus' }}</strong>.
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="p-4 bg-body rounded-3 border text-center my-3">
                            <i class="bi bi-lock text-secondary fs-1 d-block mb-2 text-danger"></i>
                            <h6 class="fw-bold text-secondary mb-1">Fitur Terkunci</h6>
                            <p class="text-secondary small mb-0">Arsip fisik sertifikat di eLabel hanya dapat didaftarkan jika status proses pensertifikatan aset tanah ini sudah berstatus <strong>Bersertifikat / Selesai</strong>.</p>
                        </div>
                    @endif
                @endif
            </div>
        </div>

        <!-- TAB 6: Surat Penyerahan (eLabel) -->
        <div class="tab-pane fade" id="tab-surat-penyerahan" role="tabpanel">
            @php
                $suratPenyerahanList = $elabelSuratPenyerahan ?? collect();
                $createSuratPenyerahanUrl = route('elabel.surat-penyerahan.create', [
                    'nibar'             => $aset->kode_aset ?? '',
                    'spesifikasi'       => $aset->nama_aset ?? '',
                    'dinas'             => $aset->opdSipat->nama ?? $aset->opd ?? '',
                    'sipat_opd_id'      => $aset->opd_id ?? '',
                    'luas'              => $aset->luas ?? '',
                    'tanggal_perolehan' => $aset->tanggal_perolehan ?? '',
                    'jenis_penyerahan'  => $aset->dasar_perolehan ?: 'Hibah',
                    'alamat'            => $aset->alamat ?? '',
                    'lokasi'            => $aset->wilayahKecamatan->nama ?? '',
                    'status_penggunaan' => $aset->peruntukan ?? '',
                ]);
            @endphp
            <div class="detail-card-surface p-4">
                <div class="d-flex align-items-center justify-content-between mb-3 border-bottom pb-2 flex-wrap gap-2">
                    <h6 class="fw-bold mb-0 text-body"><i class="bi bi-file-earmark-text me-1 text-primary"></i> Arsip Surat Penyerahan (eLabel)</h6>
                    <div class="d-flex align-items-center gap-2">
                        @if($isElabelAdmin && $suratPenyerahanList->isNotEmpty())
                            <a href="{{ $createSuratPenyerahanUrl }}" target="_blank" class="btn btn-sm btn-outline-primary fw-semibold">
                                <i class="bi bi-plus-lg me-1"></i> Tambah Surat Penyerahan
                            </a>
                        @endif
                        <span class="badge bg-primary-subtle text-primary border border-primary-subtle px-3 py-1.5 fs-6 fw-bold">Modul eLABEL</span>
                    </div>
                </div>

                @if($suratPenyerahanList->isNotEmpty())
                    <div class="alert alert-success border-0 bg-success bg-opacity-10 text-success rounded-3 mb-4 d-flex align-items-center justify-content-between flex-wrap gap-2">
                        <div>
                            <i class="bi bi-check-circle-fill me-2 fs-5"></i>
                            <strong>{{ $suratPenyerahanList->count() }} Arsip Surat Penyerahan Terhubung</strong> — Terkait dengan NIBAR <code>{{ $aset->kode_aset }}</code>.
                        </div>
                    </div>

                    @foreach($suratPenyerahanList as $suratIdx => $surat)
                        @php
                            $suratPdfUrl = $isElabelAdmin
                                ? route('elabel.surat-penyerahan.pdf', $surat->id)
                                : route('sipat.aset.surat-penyerahan-pdf', ['aset' => $aset->id_aset, 'surat' => $surat->id]);
                        @endphp
                        <div class="p-3 bg-body rounded-4 border {{ !$loop->last ? 'mb-4' : '' }}">
                            <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3 pb-2 border-bottom">
                                <div class="d-flex align-items-center gap-2 flex-wrap">
                                    <span class="badge bg-secondary-subtle text-body border px-2 py-1">#{{ $suratIdx + 1 }}</span>
                                    <span class="fw-bold text-navy font-monospace fs-6">{{ $surat->no_surat }}</span>
                                    @if($surat->jenis_penyerahan)
                                        <span class="badge bg-info-subtle text-info border border-info-subtle">{{ $surat->jenis_penyerahan }}</span>
                                    @endif
                                </div>
                                @if($isElabelAdmin)
                                    <a href="{{ route('elabel.surat-penyerahan.show', $surat->id) }}" target="_blank" class="btn btn-sm btn-success fw-semibold">
                                        <i class="bi bi-eye me-1"></i> Buka Katalog eLabel
                                    </a>
                                @endif
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border h-100">
                                        <small class="text-secondary d-block fw-semibold text-uppercase mb-1">KODE BOX GUDANG</small>
                                        <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-2 fs-6 rounded-3 fw-bold">
                                            <i class="bi bi-archive me-1"></i> {{ $surat->box->box_code ?? 'Box Belum Ditentukan' }}
                                        </span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border h-100">
                                        <small class="text-secondary d-block fw-semibold text-uppercase mb-1">LOKASI RAK / WILAYAH</small>
                                        <span class="fw-bold text-dark fs-6"><i class="bi bi-geo-alt text-danger me-1"></i> {{ $surat->box->lokasi ?? $surat->lokasi ?? '-' }}</span>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="p-3 bg-light rounded-3 border h-100">
                                        <small class="text-secondary d-block fw-semibold text-uppercase mb-1">PEMBERI HIBAH / INSTANSI</small>
                                        <span class="fw-semibold text-dark">{{ $surat->pemberi_hibah ?: '-' }}</span>
                                    </div>
                                </div>
                            </div>

                            <div class="row g-3 mb-3">
                                <div class="col-md-4">
                                    <small class="text-secondary d-block fw-semibold text-uppercase mb-1">TANGGAL PEROLEHAN</small>
                                    <div class="fw-semibold text-dark">{{ $surat->tanggal_perolehan ? $surat->tanggal_perolehan->format('d/m/Y') : '-' }}</div>
                                </div>
                                <div class="col-md-4">
                                    <small class="text-secondary d-block fw-semibold text-uppercase mb-1">LUAS (TERCATAT DI SURAT)</small>
                                    <div class="fw-semibold text-dark font-monospace">{{ $surat->luas ? number_format($surat->luas, 2, ',', '.') . ' m²' : '-' }}</div>
                                </div>
                                <div class="col-md-4">
                                    <small class="text-secondary d-block fw-semibold text-uppercase mb-1">DINAS / OPD PENGGUNA</small>
                                    <div class="fw-semibold text-dark">{{ $surat->opd?->nama ?? ($surat->dinas ?: '-') }}</div>
                                </div>
                            </div>

                            <div class="d-flex flex-wrap gap-2 pt-2 border-top">
                                @if($surat->hasPdfFile())
                                    <a href="{{ $suratPdfUrl }}" target="_blank" class="btn btn-sm btn-primary fw-medium shadow-sm">
                                        <i class="bi bi-file-earmark-pdf me-1"></i> Buka Fullscreen PDF
                                    </a>
                                @endif

                                @if($isElabelAdmin && $surat->box_id)
                                    <a href="{{ route('elabel.surat-penyerahan-boxes.show', $surat->box_id) }}" target="_blank" class="btn btn-sm btn-light border fw-medium">
                                        <i class="bi bi-box-seam me-1"></i> Detail Box Gudang
                                    </a>
                                @endif
                            </div>

                            @if($surat->hasPdfFile())
                                <div class="mt-3 pt-3 border-top">
                                    <div class="d-flex align-items-center justify-content-between mb-2">
                                        <h6 class="fw-bold mb-0 text-navy small"><i class="bi bi-file-earmark-pdf text-danger me-1"></i> Viewer Scan PDF Surat Penyerahan</h6>
                                        <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-2.5 py-1 small">PDF Viewer</span>
                                    </div>
                                    <div class="rounded-4 overflow-hidden border shadow-sm" style="height: 460px; background: #525659;">
                                        <iframe src="{{ $suratPdfUrl }}" style="width: 100%; height: 100%; border: none;"></iframe>
                                    </div>
                                </div>
                            @else
                                <div class="mt-3 pt-3 border-top">
                                    <div class="p-3 bg-light rounded-3 border text-center text-secondary">
                                        <i class="bi bi-file-earmark-x fs-3 d-block mb-1 text-warning opacity-75"></i>
                                        <span class="small fw-semibold">File scan PDF surat penyerahan belum diunggah di Katalog eLabel.</span>
                                        @if($isElabelAdmin)
                                            <div class="mt-2">
                                                <a href="{{ route('elabel.surat-penyerahan.edit', $surat->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                    <i class="bi bi-upload me-1"></i> Upload Scan PDF Sekarang
                                                </a>
                                            </div>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        </div>
                    @endforeach
                @else
                    <div class="alert alert-info border-0 bg-info bg-opacity-10 text-dark rounded-3 mb-4">
                        <div class="d-flex align-items-center">
                            <i class="bi bi-info-circle-fill text-info me-2 fs-5"></i>
                            <div>
                                <strong>Belum Ada Arsip Surat Penyerahan Terhubung</strong>
                                <div class="small text-secondary mt-1">
                                    Surat penyerahan (hibah / serah terima) untuk aset ini belum tercatat di eLabel. Pendaftaran dapat dilakukan kapan saja tanpa harus menunggu status bersertifikat.
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="p-4 bg-body rounded-3 border text-center my-3">
                        <i class="bi bi-file-earmark-plus text-primary fs-1 d-block mb-2"></i>
                        <h6 class="fw-bold text-dark mb-1">Daftarkan Arsip Surat Penyerahan</h6>
                        <p class="text-secondary small mb-3">
                            @if($isElabelAdmin)
                                Klik tombol di bawah untuk mendaftarkan surat penyerahan aset tanah ini ke Katalog eLabel dengan data terisi otomatis (seluruh kolom tetap bebas disesuaikan).
                            @else
                                Pendaftaran arsip fisik surat penyerahan ke Katalog eLabel dikelola oleh Admin Aset (BMD) / Super Admin.
                            @endif
                        </p>

                        @if($isElabelAdmin)
                            <a href="{{ $createSuratPenyerahanUrl }}" target="_blank" class="btn btn-primary fw-bold px-4 py-2 shadow-sm">
                                <i class="bi bi-plus-lg me-1"></i> + Daftarkan Surat Penyerahan ke eLabel
                            </a>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>
</div>

<div class="modal-footer border-top px-4 py-3">
    <button type="button" class="btn btn-secondary rounded-pill px-4" data-bs-dismiss="modal">Tutup Modal</button>
</div>
