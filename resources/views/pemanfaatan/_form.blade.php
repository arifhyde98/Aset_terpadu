@php
    $isEdit = isset($pemanfaatan);
    $user = auth()->user();
    $isTenantRestricted = in_array($user->role, [\App\Enums\UserRole::OPD, \App\Enums\UserRole::KPB], true);
    $selectedBentuk = old('bentuk_pemanfaatan', $isEdit ? $pemanfaatan->bentuk_pemanfaatan->value : 'sewa');
    $selectedStatus = old('status', $isEdit ? $pemanfaatan->status->value : ($isTenantRestricted ? 'diusulkan' : 'aktif'));
    $selectedPenguasaan = old('status_penguasaan', $isEdit ? $pemanfaatan->status_penguasaan->value : 'pengguna_barang');
    $selectedOpdId = old('opd_id', $isEdit ? $pemanfaatan->opd_id : $user->opd_id);
    $selectedSubOpdId = old('sub_opd_id', $isEdit ? $pemanfaatan->sub_opd_id : $user->sub_opd_id);

    $existingObjek = old('objek', $isEdit ? $pemanfaatan->objek->map(fn ($o) => [
        'jenis_aset' => $o->jenis_aset,
        'aset_tanah_id' => $o->aset_tanah_id,
        'aset_bangunan_id' => $o->aset_bangunan_id,
        'vehicle_id' => $o->vehicle_id,
        'kode_aset_snapshot' => $o->kode_aset_snapshot,
        'nama_objek_snapshot' => $o->nama_objek_snapshot,
        'lokasi_snapshot' => $o->lokasi_snapshot,
        'lingkup_pemanfaatan' => $o->lingkup_pemanfaatan,
        'luas_dimanfaatkan_m2' => $o->luas_dimanfaatkan_m2,
        'keterangan_objek' => $o->keterangan_objek,
    ])->toArray() : [[
        'jenis_aset' => 'tanah',
        'aset_tanah_id' => '',
        'aset_bangunan_id' => '',
        'vehicle_id' => '',
        'kode_aset_snapshot' => '',
        'nama_objek_snapshot' => '',
        'lokasi_snapshot' => '',
        'lingkup_pemanfaatan' => 'seluruhnya',
        'luas_dimanfaatkan_m2' => '',
        'keterangan_objek' => '',
    ]]);

    $aturanMap = [];
    foreach ($bentukList as $b) {
        $aturanMap[$b->value] = [
            'aturan' => $b->aturanSingkat(),
            'has_imbalan' => $b->hasImbalan(),
            'max_tahun' => $b->maxTahunAbsolut(),
        ];
    }
@endphp

@if($errors->any())
<div class="alert alert-danger">
    <div class="fw-bold mb-1"><i class="bi bi-exclamation-octagon me-1"></i> Terdapat kesalahan validasi:</div>
    <ul class="mb-0 small">
        @foreach($errors->all() as $err)
            <li>{{ $err }}</li>
        @endforeach
    </ul>
</div>
@endif

<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent py-3">
        <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-1-circle-fill me-2"></i>Identitas Pemanfaatan &amp; Pihak Mitra</h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-6">
                <label class="form-label small fw-semibold">Bentuk Pemanfaatan (Permendagri 19/2016 jo. 7/2024) <span class="text-danger">*</span></label>
                <select name="bentuk_pemanfaatan" id="bentukPemanfaatanSelect" class="form-select" required>
                    @foreach($bentukList as $b)
                        <option value="{{ $b->value }}" @selected($selectedBentuk === $b->value)>{{ $b->label() }}</option>
                    @endforeach
                </select>
                <div id="aturanPermendagriBox" class="alert alert-info py-2 px-3 small mt-2 mb-0"></div>
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-semibold">Status Penguasaan Objek <span class="text-danger">*</span></label>
                <select name="status_penguasaan" class="form-select" required>
                    @foreach($penguasaanList as $p)
                        <option value="{{ $p->value }}" @selected($selectedPenguasaan === $p->value)>{{ $p->label() }}</option>
                    @endforeach
                </select>
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-semibold">OPD / Pengguna Barang <span class="text-danger">*</span></label>
                @if($isTenantRestricted)
                    <input type="hidden" name="opd_id" value="{{ $user->opd_id }}">
                    @if($user->role === \App\Enums\UserRole::KPB)
                        <input type="hidden" name="sub_opd_id" value="{{ $user->sub_opd_id }}">
                    @endif
                    <div class="form-control bg-light d-flex justify-content-between align-items-center">
                        <span>{{ $user->opd?->nama ?? 'OPD Akun' }}</span>
                        <span class="badge bg-secondary"><i class="bi bi-lock-fill me-1"></i>Terkunci (Sesuai Akun)</span>
                    </div>
                @else
                    <select name="opd_id" class="form-select" required>
                        <option value="">-- Pilih OPD --</option>
                        @foreach($opds as $opd)
                            <option value="{{ $opd->id }}" @selected((string) $selectedOpdId === (string) $opd->id)>{{ $opd->nama }}</option>
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="col-md-6">
                <label class="form-label small fw-semibold">Mitra Pemanfaatan <span class="text-danger">*</span></label>
                <div class="d-flex gap-2">
                    <select name="mitra_id" class="form-select" required>
                        <option value="">-- Pilih Mitra --</option>
                        @foreach($mitras as $mitra)
                            <option value="{{ $mitra->id }}" @selected((string) old('mitra_id', $isEdit ? $pemanfaatan->mitra_id : '') === (string) $mitra->id)>
                                {{ $mitra->nama_mitra }} ({{ $mitra->jenis_mitra_label }})
                            </option>
                        @endforeach
                    </select>
                    @if(!$isTenantRestricted)
                    <a href="{{ route('pemanfaatan.mitra.index') }}" target="_blank" class="btn btn-outline-secondary text-nowrap" title="Kelola Master Mitra">
                        <i class="bi bi-plus-lg"></i>
                    </a>
                    @endif
                </div>
            </div>

            <div class="col-md-8">
                <label class="form-label small fw-semibold">Judul / Peruntukan Pemanfaatan <span class="text-danger">*</span></label>
                <input type="text" name="judul_peruntukan" class="form-control" required
                       value="{{ old('judul_peruntukan', $isEdit ? $pemanfaatan->judul_peruntukan : '') }}"
                       placeholder="Contoh: Sewa Lahan Kios UMKM Area Pasar Donggala">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold">Status Proses <span class="text-danger">*</span></label>
                @if($isTenantRestricted)
                    <input type="hidden" name="status" value="{{ $selectedStatus }}">
                    <input type="text" class="form-control bg-light" value="{{ \App\Enums\Pemanfaatan\StatusPemanfaatan::from($selectedStatus)->label() }}" disabled>
                @else
                    <select name="status" class="form-select" required>
                        @foreach($statusList as $s)
                            @if($s !== \App\Enums\Pemanfaatan\StatusPemanfaatan::DIBATALKAN)
                                <option value="{{ $s->value }}" @selected($selectedStatus === $s->value)>{{ $s->label() }}</option>
                            @endif
                        @endforeach
                    </select>
                @endif
            </div>

            <div class="col-12">
                <label class="form-label small fw-semibold">Uraian Kegiatan / Keterangan Umum</label>
                <textarea name="uraian_kegiatan" rows="2" class="form-control" placeholder="Penjelasan singkat pemanfaatan objek...">{{ old('uraian_kegiatan', $isEdit ? $pemanfaatan->uraian_kegiatan : '') }}</textarea>
            </div>
        </div>
    </div>
</div>

<!-- Bagian 2: Objek Aset BMD -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent py-3 d-flex justify-content-between align-items-center">
        <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-2-circle-fill me-2"></i>Objek Aset BMD yang Dimanfaatkan</h6>
        <button type="button" class="btn btn-sm btn-outline-primary" id="btnAddObjekRow">
            <i class="bi bi-plus-lg me-1"></i> Tambah Objek
        </button>
    </div>
    <div class="card-body" id="objekRowsContainer">
        @foreach($existingObjek as $i => $obj)
            <div class="objek-row border rounded p-3 mb-2 bg-light-subtle" data-index="{{ $i }}">
                <div class="row g-2 align-items-end">
                    <div class="col-md-3">
                        <label class="form-label small fw-semibold mb-1">Jenis Aset</label>
                        <select name="objek[{{ $i }}][jenis_aset]" class="form-select form-select-sm jenis-aset-select" required>
                            @foreach($jenisAsetList as $k => $lbl)
                                <option value="{{ $k }}" @selected(($obj['jenis_aset'] ?? 'tanah') === $k)>{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-5 objek-selector-wrap">
                        <label class="form-label small fw-semibold mb-1">Pilih Aset / Nama Objek</label>
                        <div class="input-group input-group-sm mb-1 aset-lookup-bar">
                            <input type="text" class="form-control aset-lookup-input" placeholder="Cari kode/nama aset di master (termasuk >500 baris)...">
                            <button type="button" class="btn btn-outline-secondary btn-lookup-aset" title="Cari ke server"><i class="bi bi-search"></i></button>
                        </div>
                        <select name="objek[{{ $i }}][aset_tanah_id]" class="form-select form-select-sm sel-tanah {{ ($obj['jenis_aset'] ?? 'tanah') === 'tanah' ? '' : 'd-none' }}">
                            <option value="">-- Pilih Tanah KIB A (atau isi manual di bawah) --</option>
                            @foreach($asetTanahList as $t)
                                <option value="{{ $t->id_aset }}" @selected((string) ($obj['aset_tanah_id'] ?? '') === (string) $t->id_aset)>
                                    [{{ $t->kode_aset }}] {{ $t->nama_aset }} ({{ number_format((float) $t->luas, 0, ',', '.') }} m²)
                                </option>
                            @endforeach
                        </select>
                        <select name="objek[{{ $i }}][aset_bangunan_id]" class="form-select form-select-sm sel-bangunan {{ ($obj['jenis_aset'] ?? '') === 'bangunan' ? '' : 'd-none' }}">
                            <option value="">-- Pilih Bangunan KIB C --</option>
                            @foreach($asetBangunanList as $bg)
                                <option value="{{ $bg->id }}" @selected((string) ($obj['aset_bangunan_id'] ?? '') === (string) $bg->id)>
                                    [{{ $bg->kode_bangunan }}] {{ $bg->nama_bangunan }}
                                </option>
                            @endforeach
                        </select>
                        <select name="objek[{{ $i }}][vehicle_id]" class="form-select form-select-sm sel-kendaraan {{ ($obj['jenis_aset'] ?? '') === 'kendaraan' ? '' : 'd-none' }}">
                            <option value="">-- Pilih Kendaraan Dinas --</option>
                            @foreach($vehicleList as $v)
                                <option value="{{ $v->id }}" @selected((string) ($obj['vehicle_id'] ?? '') === (string) $v->id)>
                                    [{{ $v->no_polisi }}] {{ $v->merk }} {{ $v->tipe }}
                                </option>
                            @endforeach
                        </select>
                        <input type="text" name="objek[{{ $i }}][nama_objek_snapshot]" class="form-control form-control-sm mt-1"
                               value="{{ $obj['nama_objek_snapshot'] ?? '' }}"
                               placeholder="Nama objek / catatan manual (opsional jika memilih dari master)">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small fw-semibold mb-1">Lingkup</label>
                        <select name="objek[{{ $i }}][lingkup_pemanfaatan]" class="form-select form-select-sm">
                            <option value="seluruhnya" @selected(($obj['lingkup_pemanfaatan'] ?? 'seluruhnya') === 'seluruhnya')>Seluruhnya</option>
                            <option value="sebagian" @selected(($obj['lingkup_pemanfaatan'] ?? '') === 'sebagian')>Sebagian</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-1 align-items-end">
                        <div class="flex-fill">
                            <label class="form-label small fw-semibold mb-1">Luas (m²)</label>
                            <input type="number" step="0.01" min="0" name="objek[{{ $i }}][luas_dimanfaatkan_m2]" class="form-control form-control-sm"
                                   value="{{ $obj['luas_dimanfaatkan_m2'] ?? '' }}" placeholder="0">
                        </div>
                        <button type="button" class="btn btn-sm btn-outline-danger btn-remove-objek" title="Hapus Baris">
                            <i class="bi bi-trash"></i>
                        </button>
                    </div>
                </div>
            </div>
        @endforeach
    </div>
</div>

<!-- Bagian 3: Penilaian, Persetujuan, Perjanjian & Jangka Waktu -->
<div class="card border-0 shadow-sm mb-3">
    <div class="card-header bg-transparent py-3">
        <h6 class="fw-bold mb-0 text-primary"><i class="bi bi-3-circle-fill me-2"></i>Penilaian, Persetujuan, Perjanjian &amp; Masa Berlaku</h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">No. Laporan Penilaian (KJPP / Tim)</label>
                <input type="text" name="nomor_laporan_penilaian" class="form-control form-control-sm" value="{{ old('nomor_laporan_penilaian', $isEdit ? $pemanfaatan->nomor_laporan_penilaian : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Instansi Penilai</label>
                <input type="text" name="penilai_instansi" class="form-control form-control-sm" value="{{ old('penilai_instansi', $isEdit ? $pemanfaatan->penilai_instansi : '') }}" placeholder="KJPP ... / Tim Penilai Pemda">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Nilai Wajar Hasil Penilaian (Rp)</label>
                <input type="number" step="0.01" min="0" name="nilai_wajar_penilaian" class="form-control form-control-sm" value="{{ old('nilai_wajar_penilaian', $isEdit ? $pemanfaatan->nilai_wajar_penilaian : 0) }}">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold">No. SK Persetujuan Bupati / Pengelola</label>
                <input type="text" name="nomor_sk_persetujuan" class="form-control form-control-sm" value="{{ old('nomor_sk_persetujuan', $isEdit ? $pemanfaatan->nomor_sk_persetujuan : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tanggal SK Persetujuan</label>
                <input type="date" name="tanggal_sk_persetujuan" class="form-control form-control-sm" value="{{ old('tanggal_sk_persetujuan', $isEdit ? $pemanfaatan->tanggal_sk_persetujuan?->format('Y-m-d') : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Pejabat Pemberi Persetujuan</label>
                <input type="text" name="pejabat_pemberi_persetujuan" class="form-control form-control-sm" value="{{ old('pejabat_pemberi_persetujuan', $isEdit ? $pemanfaatan->pejabat_pemberi_persetujuan : 'Bupati Donggala') }}">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold">Nomor Perjanjian</label>
                <input type="text" name="nomor_perjanjian" class="form-control form-control-sm" value="{{ old('nomor_perjanjian', $isEdit ? $pemanfaatan->nomor_perjanjian : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tanggal Perjanjian</label>
                <input type="date" name="tanggal_perjanjian" class="form-control form-control-sm" value="{{ old('tanggal_perjanjian', $isEdit ? $pemanfaatan->tanggal_perjanjian?->format('Y-m-d') : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">No. BAST Penyerahan Objek</label>
                <input type="text" name="nomor_bast_serah" class="form-control form-control-sm" value="{{ old('nomor_bast_serah', $isEdit ? $pemanfaatan->nomor_bast_serah : '') }}">
            </div>

            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tanggal Mulai Berlaku</label>
                <input type="date" name="tanggal_mulai" class="form-control form-control-sm" value="{{ old('tanggal_mulai', $isEdit ? $pemanfaatan->tanggal_mulai?->format('Y-m-d') : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tanggal Selesai / Berakhir</label>
                <input type="date" name="tanggal_selesai" class="form-control form-control-sm" value="{{ old('tanggal_selesai', $isEdit ? $pemanfaatan->tanggal_selesai?->format('Y-m-d') : '') }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Tanggal BAST Penyerahan</label>
                <input type="date" name="tanggal_bast_serah" class="form-control form-control-sm" value="{{ old('tanggal_bast_serah', $isEdit ? $pemanfaatan->tanggal_bast_serah?->format('Y-m-d') : '') }}">
            </div>
        </div>
    </div>
</div>

<!-- Bagian 4: Komponen Keuangan (PAD / RKUD) -->
<div class="card border-0 shadow-sm mb-3" id="keuanganCard">
    <div class="card-header bg-transparent py-3">
        <h6 class="fw-bold mb-0 text-success"><i class="bi bi-4-circle-fill me-2"></i>Nilai Sewa / Kontribusi ke RKUD (PAD)</h6>
    </div>
    <div class="card-body">
        <div class="row g-3">
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Nilai Sewa / Kontribusi (Rp)</label>
                <input type="number" step="0.01" min="0" name="nilai_sewa_atau_kontribusi" id="nilaiSewaInput" class="form-control"
                       value="{{ old('nilai_sewa_atau_kontribusi', $isEdit ? $pemanfaatan->nilai_sewa_atau_kontribusi : 0) }}">
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Pola Pembayaran</label>
                <select name="pola_pembayaran" id="polaPembayaranSelect" class="form-select">
                    @foreach($polaPembayaranList as $k => $lbl)
                        <option value="{{ $k }}" @selected(old('pola_pembayaran', $isEdit ? $pemanfaatan->pola_pembayaran : 'sekaligus') === $k)>{{ $lbl }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-md-4">
                <label class="form-label small fw-semibold">Persentase Bagi Hasil (% — Khusus KSP/KSPI)</label>
                <input type="number" step="0.01" min="0" max="100" name="persentase_bagi_hasil" class="form-control"
                       value="{{ old('persentase_bagi_hasil', $isEdit ? $pemanfaatan->persentase_bagi_hasil : '') }}" placeholder="Opsional">
            </div>
        </div>
    </div>
</div>

@if($isEdit && $pemanfaatan->status === \App\Enums\Pemanfaatan\StatusPemanfaatan::AKTIF)
<div class="card border-warning shadow-sm mb-3">
    <div class="card-body">
        <label class="form-label small fw-bold text-warning-emphasis">
            <i class="bi bi-shield-exclamation me-1"></i> Alasan Koreksi Kontrak Aktif <span class="text-danger">*</span>
        </label>
        <textarea name="alasan_koreksi" rows="2" class="form-control form-control-sm" required
                  placeholder="Jelaskan alasan koreksi administratif pada kontrak aktif ini (tercatat di riwayat audit)...">{{ old('alasan_koreksi') }}</textarea>
    </div>
</div>
@endif

<div class="d-flex justify-content-end gap-2">
    <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-secondary">Batal</a>
    <button type="submit" class="btn btn-primary btn-premium-glow">
        <i class="bi bi-save me-1"></i> {{ $isEdit ? 'Simpan Perubahan' : 'Simpan Pemanfaatan BMD' }}
    </button>
</div>

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const aturanMap = @json($aturanMap);
    const bentukSel = document.getElementById('bentukPemanfaatanSelect');
    const aturanBox = document.getElementById('aturanPermendagriBox');
    const keuanganCard = document.getElementById('keuanganCard');
    const nilaiInput = document.getElementById('nilaiSewaInput');
    const polaSel = document.getElementById('polaPembayaranSelect');

    function syncBentukRules() {
        const val = bentukSel.value;
        const info = aturanMap[val];
        if (!info) return;
        aturanBox.innerHTML = '<i class="bi bi-info-circle-fill me-1"></i><strong>Aturan Permendagri:</strong> ' + info.aturan;
        if (!info.has_imbalan) {
            nilaiInput.value = 0;
            polaSel.value = 'tanpa_imbalan';
            keuanganCard.classList.add('opacity-50');
        } else {
            keuanganCard.classList.remove('opacity-50');
            if (polaSel.value === 'tanpa_imbalan') {
                polaSel.value = 'sekaligus';
            }
        }
    }

    bentukSel.addEventListener('change', syncBentukRules);
    syncBentukRules();

    const container = document.getElementById('objekRowsContainer');
    const lookupUrl = @json(route('pemanfaatan.lookup-aset'));
    let nextIdx = container.querySelectorAll('.objek-row').length;

    function bindRowEvents(row) {
        const jenisSel = row.querySelector('.jenis-aset-select');
        const selTanah = row.querySelector('.sel-tanah');
        const selBangunan = row.querySelector('.sel-bangunan');
        const selKendaraan = row.querySelector('.sel-kendaraan');
        const lookupBar = row.querySelector('.aset-lookup-bar');
        const lookupInput = row.querySelector('.aset-lookup-input');
        const lookupBtn = row.querySelector('.btn-lookup-aset');

        function toggleAssetDropdown() {
            const j = jenisSel.value;
            selTanah.classList.toggle('d-none', j !== 'tanah');
            selBangunan.classList.toggle('d-none', j !== 'bangunan');
            selKendaraan.classList.toggle('d-none', j !== 'kendaraan');
            if (lookupBar) lookupBar.classList.toggle('d-none', j === 'lainnya');
        }

        function runLookup() {
            const j = jenisSel.value;
            const q = lookupInput ? lookupInput.value.trim() : '';
            if (j === 'lainnya' || q.length < 2) return;
            const targetSel = j === 'tanah' ? selTanah : (j === 'bangunan' ? selBangunan : selKendaraan);
            fetch(`${lookupUrl}?jenis=${encodeURIComponent(j)}&q=${encodeURIComponent(q)}&per_page=30`, {
                headers: { 'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json' }
            })
            .then(r => r.json())
            .then(res => {
                const list = Array.isArray(res.data) ? res.data : [];
                list.forEach(item => {
                    const idStr = String(item.id);
                    if (!Array.from(targetSel.options).some(o => o.value === idStr)) {
                        const opt = document.createElement('option');
                        opt.value = idStr;
                        opt.textContent = j === 'kendaraan'
                            ? `[${item.kode || '-'}] ${item.merk || ''} ${item.tipe || ''}`
                            : `[${item.kode || '-'}] ${item.nama || ''}${item.luas ? ` (${item.luas} m²)` : ''}`;
                        targetSel.appendChild(opt);
                    }
                });
                if (list.length > 0) {
                    targetSel.value = String(list[0].id);
                }
            })
            .catch(() => {});
        }

        if (lookupBtn) lookupBtn.addEventListener('click', runLookup);
        if (lookupInput) lookupInput.addEventListener('keydown', e => { if (e.key === 'Enter') { e.preventDefault(); runLookup(); } });

        jenisSel.addEventListener('change', toggleAssetDropdown);
        toggleAssetDropdown();

        row.querySelector('.btn-remove-objek').addEventListener('click', function () {
            if (container.querySelectorAll('.objek-row').length > 1) {
                row.remove();
            }
        });
    }

    container.querySelectorAll('.objek-row').forEach(bindRowEvents);

    document.getElementById('btnAddObjekRow').addEventListener('click', function () {
        const firstRow = container.querySelector('.objek-row');
        const clone = firstRow.cloneNode(true);
        clone.dataset.index = nextIdx;
        clone.querySelectorAll('select, input').forEach(el => {
            if (el.name) {
                el.name = el.name.replace(/objek\[\d+\]/, `objek[${nextIdx}]`);
            }
            if (el.tagName === 'INPUT') el.value = '';
            if (el.tagName === 'SELECT') el.selectedIndex = 0;
        });
        container.appendChild(clone);
        bindRowEvents(clone);
        nextIdx++;
    });
});
</script>
@endpush
