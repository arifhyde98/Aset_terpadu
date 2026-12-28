@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold mb-1">
                <i class="bi bi-clipboard2-check me-2 text-primary"></i>Stock Opname Arsip Bidang
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalInventoryGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Penggunaan
            </button>
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalStartInventory">
                <i class="bi bi-qr-code-scan me-1"></i>Mulai Stock Opname
            </button>
        </div>
    </div>

    {{-- Tab Integrasi Menu 11 Manajemen Box --}}
    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link fw-semibold" href="{{ route('elabel.dynamic.unit-boxes.index') }}">
                <i class="bi bi-box-seam me-1"></i>Daftar Box
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active fw-semibold" aria-current="page" href="{{ route('elabel.dynamic.inventories.index') }}">
                <i class="bi bi-clipboard2-check me-1"></i>Stock Opname
            </a>
        </li>
    </ul>

    {{-- Panduan Ringkas & Alur 5 Langkah (non-.alert agar tidak auto-close) --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
            <div>
                <i class="bi bi-info-circle-fill me-1"></i>
                <strong>Stock Opname</strong> membandingkan dokumen fisik pada setiap box dengan data sistem tanpa mengubah lokasi, peminjaman, maupun status dokumen asli.
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-info-emphasis" data-bs-toggle="modal" data-bs-target="#modalInventoryGuide">
                Lihat Panduan Lengkap <i class="bi bi-arrow-right-short"></i>
            </button>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-1 fw-semibold">
            <span class="badge bg-body text-body border">1. Pilih Box</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">2. Mulai Pemeriksaan</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">3. Periksa Dokumen</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">4. Tinjau Hasil</span>
            <i class="bi bi-arrow-right text-body-secondary"></i>
            <span class="badge bg-body text-body border">5. Tutup Pemeriksaan</span>
        </div>
    </div>

    {{-- Filter & Pencarian Sesi --}}
    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 arsip-help-details">
        <summary class="small fw-semibold text-secondary">
            <span><i class="bi bi-qr-code-scan me-1" aria-hidden="true"></i>Mulai Cek Fisik tanpa modal (prasyarat &amp; jalur tanpa JS)</span>
        </summary>
        <p class="small text-secondary mt-2 mb-2">
            <strong>Prasyarat:</strong> pilih box aktif pada unit ini yang belum memiliki sesi berjalan. Selama sesi berjalan, perubahan lokasi box ditunda sementara hingga sesi ditutup.
        </p>
        <form method="POST" action="{{ route('elabel.dynamic.inventories.store') }}" class="row g-2 align-items-end">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="col-12 col-md-5">
                <label for="nojsInvBox" class="form-label small fw-semibold mb-1">Pilih Box Unit</label>
                <select id="nojsInvBox" name="archive_box_id" class="form-select form-select-sm" required>
                    <option value="">-- Pilih Box Penyimpanan --</option>
                    @foreach($boxes as $b)
                        <option value="{{ $b->id }}">{{ $b->nomor_box }} — {{ $b->archiveType?->nama ?? '-' }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-12 col-md-5">
                <label for="nojsInvNotes" class="form-label small fw-semibold mb-1">Catatan Awal (Opsional)</label>
                <input id="nojsInvNotes" type="text" name="notes" class="form-control form-control-sm" placeholder="Contoh: Cek fisik semester I" maxlength="1000">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-primary btn-sm w-100">Mulai Sesi</button>
            </div>
        </form>
    </details>

    <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('elabel.dynamic.inventories.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-4">
                    <label for="inv-filter-q" class="form-label small fw-semibold mb-1">Cari Sesi / Box / Petugas</label>
                    <input id="inv-filter-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Kode SO, nomor box, lokasi, atau petugas...">
                </div>
                <div class="col-6 col-md-3">
                    <label for="inv-filter-state" class="form-label small fw-semibold mb-1">Status Sesi</label>
                    <select id="inv-filter-state" name="state" class="form-select form-select-sm">
                        <option value="">Semua Status</option>
                        <option value="open" @selected(($filters['state'] ?? '') === 'open')>Berjalan</option>
                        <option value="closed" @selected(($filters['state'] ?? '') === 'closed')>Selesai &amp; Terkunci</option>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="inv-filter-box" class="form-label small fw-semibold mb-1">Box Penyimpanan</label>
                    <select id="inv-filter-box" name="box_id" class="form-select form-select-sm">
                        <option value="">Semua Box</option>
                        @foreach($boxes as $b)
                            <option value="{{ $b->id }}" @selected((int) ($filters['box_id'] ?? 0) === (int) $b->id)>{{ $b->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-search me-1"></i>Cari
                    </button>
                    <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    {{-- Daftar Sesi Stock Opname --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-body border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0">
                <i class="bi bi-list-check me-2 text-primary"></i>Daftar Sesi Stock Opname ({{ $inventories->total() }})
            </h6>
            <span class="small text-body-secondary">Ringkasan progres hanya menghitung dokumen dalam izin Anda.</span>
        </div>

        @if($inventories->isEmpty())
            <div class="card-body text-center py-5">
                @if(($totalUnitInventories ?? 0) > 0 || ($hasActiveFilters ?? false))
                    <div class="mb-2 text-body-secondary"><i class="bi bi-search fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Tidak Ditemukan Sesi Stock Opname</h6>
                    <p class="text-body-secondary small mb-3">Tidak ada sesi pemeriksaan yang cocok dengan filter saat ini.</p>
                    <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Atur Ulang Filter
                    </a>
                @else
                    <div class="mb-2 text-primary"><i class="bi bi-clipboard2-check fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Belum Ada Sesi Stock Opname</h6>
                    <p class="text-body-secondary small mb-3 mx-auto" style="max-width: 500px;">
                        Langkah berikutnya: pindai QR label box menggunakan kamera HP, masukkan kode QR secara manual, atau pilih box dari unit ini untuk memulai pemeriksaan pertama.
                    </p>
                    <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalStartInventory">
                        <i class="bi bi-qr-code-scan me-1"></i>Mulai Stock Opname Pertama
                    </button>
                @endif
            </div>
        @else
            {{-- Tampilan Desktop (>= 992px) --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Kode &amp; Box</th>
                            <th>Lokasi Penyimpanan</th>
                            <th>Petugas &amp; Waktu (WITA)</th>
                            <th>Status</th>
                            <th style="min-width: 210px;">Progres &amp; Ringkasan</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($inventories as $inv)
                            @php($sum = $inv->getAttribute('summary') ?? [])
                            @php($snap = $inv->expected_box_snapshot ?? [])
                            <tr>
                                <td class="ps-3">
                                    <div class="font-monospace fw-bold">{{ $inv->kode }}</div>
                                    <div class="small text-body-secondary font-monospace">Box: {{ $inv->box?->nomor_box ?? ($snap['nomor_box'] ?? '-') }}</div>
                                </td>
                                <td class="small">
                                    @if(!empty($snap['room_kode']) || !empty($snap['rack_kode']))
                                        {{ $snap['room_kode'] ?? '-' }} / {{ $snap['rack_kode'] ?? '-' }} / T{{ $snap['shelf_no'] ?? 1 }}
                                    @else
                                        {{ $snap['lokasi_rak'] ?? ($inv->box?->lokasi_rak ?? 'Belum ditempatkan') }}
                                    @endif
                                </td>
                                <td class="small">
                                    <div class="fw-semibold">{{ $inv->starter?->name ?? '-' }}</div>
                                    <div class="text-body-secondary">Mulai: {{ $inv->started_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</div>
                                    @if($inv->closed_at)
                                        <div class="text-body-secondary">Selesai: {{ $inv->closed_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</div>
                                    @endif
                                </td>
                                <td>
                                    @if($inv->isOpen())
                                        <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">Berjalan</span>
                                    @else
                                        <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Selesai &amp; Terkunci</span>
                                    @endif
                                </td>
                                <td class="small">
                                    @php($pct = (int) ($sum['progress_percent'] ?? 0))
                                    @php($total = (int) ($sum['total_visible'] ?? 0))
                                    @php($checked = (int) ($sum['checked'] ?? 0))
                                    @php($disc = (int) ($sum['discrepancy_count'] ?? 0))
                                    <div class="d-flex justify-content-between mb-1">
                                        <span class="fw-semibold">{{ $pct }}% Diperiksa</span>
                                        <span class="text-body-secondary">{{ $checked }}/{{ $total }}</span>
                                    </div>
                                    <div class="progress mb-1" style="height: 6px;">
                                        <div class="progress-bar {{ $disc > 0 ? 'bg-warning' : 'bg-success' }}" style="width: {{ $pct }}%"></div>
                                    </div>
                                    <div class="d-flex flex-wrap gap-1">
                                        @if($sum['has_unreviewed_drift'])<strong>Perlu tinjauan</strong>@endif
                                        <span class="badge bg-success-subtle text-success-emphasis">Lengkap: {{ (int) ($sum['lengkap'] ?? 0) }}</span>
                                        @if($disc > 0)
                                            <span class="badge bg-warning-subtle text-warning-emphasis">Selisih: {{ $disc }}</span>
                                        @endif
                                    </div>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    <a href="{{ route('elabel.dynamic.inventories.show', $inv) }}" class="btn btn-sm {{ $inv->isOpen() ? 'btn-primary' : 'btn-outline-secondary' }}">
                                        <i class="bi {{ $inv->isOpen() ? 'bi-play-fill' : 'bi-eye' }} me-1"></i>{{ $inv->isOpen() ? 'Lanjutkan' : 'Lihat Hasil' }}
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tampilan Mobile & Tablet (< 992px) --}}
            <div class="d-lg-none p-2 d-flex flex-column gap-2">
                @foreach($inventories as $inv)
                    @php($sum = $inv->getAttribute('summary') ?? [])
                    @php($snap = $inv->expected_box_snapshot ?? [])
                    @php($pct = (int) ($sum['progress_percent'] ?? 0))
                    @php($total = (int) ($sum['total_visible'] ?? 0))
                    @php($checked = (int) ($sum['checked'] ?? 0))
                    @php($disc = (int) ($sum['discrepancy_count'] ?? 0))
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div>
                                <div class="font-monospace fw-bold">{{ $inv->kode }}</div>
                                <div class="small font-monospace text-body-secondary">Box: {{ $inv->box?->nomor_box ?? ($snap['nomor_box'] ?? '-') }}</div>
                            </div>
                            @if($inv->isOpen())
                                <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">Berjalan</span>
                            @else
                                <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">Selesai</span>
                            @endif
                        </div>
                        <div class="small text-body-secondary mb-2">
                            <i class="bi bi-person me-1"></i>{{ $inv->starter?->name ?? '-' }} · {{ $inv->started_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                        </div>
                        <div class="d-flex justify-content-between small mb-1">
                            <span class="fw-semibold">{{ $pct }}% Diperiksa ({{ $checked }}/{{ $total }})</span>
                            @if($sum['has_unreviewed_drift'])
                                <strong>Perlu tinjauan</strong>
                            @elseif($disc > 0)
                                <span class="text-warning-emphasis fw-semibold">{{ $disc }} selisih</span>
                            @elseif($total && $sum['all_complete'])
                                <span class="text-success-emphasis">Tanpa selisih dalam cakupan akses Anda</span>
                            @endif
                        </div>
                        <div class="progress mb-2" style="height: 7px;">
                            <div class="progress-bar {{ $disc > 0 ? 'bg-warning' : 'bg-success' }}" style="width: {{ $pct }}%"></div>
                        </div>
                        <a href="{{ route('elabel.dynamic.inventories.show', $inv) }}" class="btn btn-sm {{ $inv->isOpen() ? 'btn-primary' : 'btn-outline-secondary' }} w-100">
                            <i class="bi {{ $inv->isOpen() ? 'bi-play-fill' : 'bi-eye' }} me-1"></i>{{ $inv->isOpen() ? 'Lanjutkan Pemeriksaan' : 'Lihat Hasil Pemeriksaan' }}
                        </a>
                    </div>
                @endforeach
            </div>

            @if($inventories->hasPages())
                <div class="card-footer bg-body border-top">
                    {{ $inventories->links() }}
                </div>
            @endif
        @endif
    </div>
</div>

{{-- Modal Mulai Stock Opname (Kamera QR Lokal + Kode Manual + Pilih Box) --}}
<div class="modal fade" id="modalStartInventory" tabindex="-1" aria-labelledby="modalStartInventoryLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <form method="POST" action="{{ route('elabel.dynamic.inventories.store') }}" id="formStartInventory">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalStartInventoryLabel">
                        <i class="bi bi-qr-code-scan me-2 text-primary"></i>Mulai Sesi Stock Opname
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-2 mb-3 small">
                        <i class="bi bi-shield-check me-1"></i>
                        Pilih salah satu cara di bawah: <strong>Pindai QR dengan Kamera HP</strong>, <strong>Ketik Kode QR Manual</strong>, atau <strong>Pilih Box dari Daftar Unit</strong>. Pemindaian kamera diproses lokal di browser tanpa layanan eksternal.
                    </div>

                    {{-- Panel Kamera QR Lokal --}}
                    <div class="border rounded-3 p-3 mb-3 bg-body-tertiary">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                            <div class="fw-semibold small"><i class="bi bi-camera me-1 text-primary"></i>1. Pindai QR Box (Kamera HP / Perangkat)</div>
                            <div class="d-flex gap-2">
                                <button type="button" class="btn btn-sm btn-outline-primary" id="btnStartQrCamera">
                                    <i class="bi bi-camera-video me-1"></i>Buka Kamera
                                </button>
                                <button type="button" class="btn btn-sm btn-outline-secondary d-none" id="btnStopQrCamera">
                                    <i class="bi bi-stop-circle me-1"></i>Tutup Kamera
                                </button>
                            </div>
                        </div>
                        <div id="qrCameraStatus" class="small text-body-secondary">
                            Klik <strong>Buka Kamera</strong> untuk memindai label QR box, atau langsung gunakan kode manual / pilihan box di bawah.
                        </div>
                        <div id="qrCameraWrap" class="mt-2 d-none text-center">
                            <video id="qrVideoPreview" class="rounded-3 border w-100" style="max-height: 260px; object-fit: cover;" playsinline muted></video>
                        </div>
                    </div>

                    {{-- Input Kode QR Manual + Cek Server --}}
                    <div class="mb-3">
                        <label for="inputQrCode" class="form-label small fw-semibold">2. Kode QR / Nomor Box (Manual atau Hasil Pindai)</label>
                        <div class="input-group input-group-sm">
                            <input type="text" id="inputQrCode" name="qr_code" value="{{ old('qr_code') }}" class="form-control font-monospace" placeholder="Contoh: BOX-ASET-2026-001">
                            <button type="button" class="btn btn-outline-primary" id="btnVerifyQrCode">
                                <i class="bi bi-check2-circle me-1"></i>Cek Kode Box
                            </button>
                        </div>
                        <div id="qrVerifyFeedback" class="small mt-1"></div>
                    </div>

                    {{-- Pilihan Box Unit Aktif --}}
                    <div class="mb-3">
                        <label for="selectInventoryBox" class="form-label small fw-semibold">3. Atau Pilih Box dari Daftar Unit Aktif</label>
                        <select id="selectInventoryBox" name="archive_box_id" class="form-select form-select-sm">
                            <option value="">-- Pilih Box Penyimpanan --</option>
                            @foreach($boxes as $b)
                                <option value="{{ $b->id }}" @selected((int) old('archive_box_id') === (int) $b->id)>
                                    {{ $b->nomor_box }} — {{ $b->archiveType?->nama ?? '-' }}
                                    @if($b->rack)
                                        ({{ $b->rack->room?->kode }}/{{ $b->rack->kode }}/T{{ $b->shelf_no ?? 1 }})
                                    @endif
                                </option>
                            @endforeach
                        </select>
                        <div class="form-text small">Memilih box secara manual akan menghapus kode QR sebelumnya.</div>
                    </div>

                    <div class="mb-0">
                        <label for="inputInventoryNotes" class="form-label small fw-semibold">Catatan Awal (Opsional)</label>
                        <textarea id="inputInventoryNotes" name="notes" rows="2" class="form-control form-control-sm" placeholder="Catatan umum saja. Tulis detail dokumen pada baris pemeriksaannya.">{{ old('notes') }}</textarea>
                    </div>
                </div>
                <div class="modal-footer border-top">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm px-3" id="btnSubmitStartInventory">
                        <i class="bi bi-play-circle me-1"></i>Mulai Pemeriksaan Box
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

@include('elabel.dynamic.inventories._guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalEl = document.getElementById('modalStartInventory');
    const btnStartCam = document.getElementById('btnStartQrCamera');
    const btnStopCam = document.getElementById('btnStopQrCamera');
    const camStatus = document.getElementById('qrCameraStatus');
    const camWrap = document.getElementById('qrCameraWrap');
    const videoEl = document.getElementById('qrVideoPreview');
    const inputQr = document.getElementById('inputQrCode');
    const selectBox = document.getElementById('selectInventoryBox');
    const btnVerify = document.getElementById('btnVerifyQrCode');
    const verifyFeedback = document.getElementById('qrVerifyFeedback');

    const resolveUrl = @json(route('elabel.dynamic.inventories.resolve-box'));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    if (!modalEl || !inputQr || !selectBox || !btnStartCam) return;

    let mediaStream = null;
    let scanTimer = null;
    let cameraAttempt = 0;
    let verification = 0;

    function clearVerification() {
        ++verification;
        verifyFeedback.textContent = '';
    }

    function cancelInputs() {
        stopCamera();
        clearVerification();
        camStatus.textContent = '';
    }

    inputQr.addEventListener('input', function () {
        cancelInputs();
        selectBox.value = '';
    });
    selectBox.addEventListener('change', function () {
        cancelInputs();
        inputQr.value = '';
    });
    modalEl.addEventListener('hide.bs.modal', cancelInputs);
    window.addEventListener('pagehide', cancelInputs);


    function stopCamera() {
        ++cameraAttempt;
        btnStartCam.disabled = false;
        if (scanTimer) {
            clearInterval(scanTimer);
            scanTimer = null;
        }
        if (mediaStream) {
            mediaStream.getTracks().forEach(function (t) { t.stop(); });
            mediaStream = null;
        }
        if (videoEl) {
            videoEl.srcObject = null;
        }
        if (camWrap) camWrap.classList.add('d-none');
        if (btnStopCam) btnStopCam.classList.add('d-none');
        if (btnStartCam) btnStartCam.classList.remove('d-none');
    }

    async function verifyCodeOnServer(code) {
        if (!verifyFeedback) return;
        const version = ++verification;
        selectBox.value = '';
        const trimmed = (code || '').trim();
        if (trimmed === '') {
            verifyFeedback.innerHTML = '<span class="text-warning-emphasis">Masukkan kode QR atau nomor box terlebih dahulu.</span>';
            return;
        }
        verifyFeedback.innerHTML = '<span class="text-body-secondary">Memeriksa kode box di server...</span>';

        try {
            const resp = await fetch(resolveUrl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'Accept': 'application/json',
                    'X-CSRF-TOKEN': csrfToken,
                    'X-Archive-Unit-Id': @json((string) $unit->id),
                },
                body: JSON.stringify({ qr_code: trimmed }),
            });
            const payload = await resp.json().catch(function () { return {}; });
            if (version !== verification) return;
            if (!resp.ok) {
                const msg = payload.message || (payload.errors && payload.errors.qr_code && payload.errors.qr_code[0]) || 'Kode box tidak valid atau tidak dapat digunakan.';
                verifyFeedback.innerHTML = '<span class="text-danger-emphasis"><i class="bi bi-exclamation-triangle me-1"></i>' + escapeHtml(msg) + '</span>';
                return;
            }
            const d = payload.data || {};
            if (selectBox && d.id) {
                selectBox.value = String(d.id);
            }
            if (d.has_open_session && d.open_inventory_url) {
                verifyFeedback.innerHTML =
                    '<span class="text-warning-emphasis"><i class="bi bi-exclamation-circle me-1"></i>Box <strong>' + escapeHtml(d.nomor_box) + '</strong> sudah memiliki sesi berjalan (' + escapeHtml(d.open_inventory_kode) + '). ' +
                    '<a href="' + escapeHtml(d.open_inventory_url) + '" class="fw-bold">Buka sesi aktif</a></span>';
            } else {
                verifyFeedback.innerHTML =
                    '<span class="text-success-emphasis"><i class="bi bi-check-circle me-1"></i>Box terverifikasi: <strong>' + escapeHtml(d.nomor_box) + '</strong> · ' + escapeHtml(d.location_label || '-') + '</span>';
            }
        } catch (e) {
            if (version !== verification) return;
            verifyFeedback.innerHTML = '<span class="text-danger-emphasis">Gagal menghubungi server untuk verifikasi kode.</span>';
        }
    }

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    if (btnStartCam) {
        btnStartCam.addEventListener('click', async function () {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                camStatus.innerHTML = '<span class="text-warning-emphasis">Kamera tidak tersedia pada browser ini. Silakan masukkan kode QR secara manual atau pilih box dari daftar.</span>';
                return;
            }
            if (!('BarcodeDetector' in window)) {
                camStatus.innerHTML = '<span class="text-warning-emphasis">Browser ini belum mendukung deteksi QR bawaan perangkat. Silakan ketik kode QR manual atau pilih box dari daftar.</span>';
                return;
            }
            if (btnStartCam.disabled || !modalEl.classList.contains('show')) return;
            clearVerification();
            const attempt = ++cameraAttempt;
            btnStartCam.disabled = true;
            btnStopCam.classList.remove('d-none');
            try {
                camStatus.textContent = 'Meminta izin kamera perangkat...';
                const stream = await navigator.mediaDevices.getUserMedia({
                    video: { facingMode: { ideal: 'environment' } },
                    audio: false,
                });
                if (attempt !== cameraAttempt) {
                    stream.getTracks().forEach(track => track.stop());
                    return;
                }
                mediaStream = stream;
                videoEl.srcObject = stream;
                await videoEl.play();
                if (attempt !== cameraAttempt) return;
                camWrap.classList.remove('d-none');
                btnStartCam.classList.add('d-none');
                btnStopCam.classList.remove('d-none');
                camStatus.innerHTML = '<span class="text-success-emphasis">Arahkan kamera ke QR Code pada label box...</span>';

                const detector = new window.BarcodeDetector({ formats: ['qr_code'] });
                let scanning = false;
                scanTimer = setInterval(async function () {
                    if (attempt !== cameraAttempt || scanning || videoEl.readyState < 2) return;
                    scanning = true;
                    try {
                        const codes = await detector.detect(videoEl);
                        if (attempt !== cameraAttempt) return;
                        if (codes && codes.length > 0 && codes[0].rawValue) {
                            const scanned = String(codes[0].rawValue).trim();
                            stopCamera();
                            if (inputQr) inputQr.value = scanned;
                            camStatus.innerHTML = '<span class="text-success-emphasis"><i class="bi bi-check-circle me-1"></i>QR terbaca lokal: <code>' + escapeHtml(scanned) + '</code></span>';
                            verifyCodeOnServer(scanned);
                        }
                    } catch (_) {
                        // Coba lagi pada frame berikutnya.
                    } finally {
                        scanning = false;
                    }
                }, 350);
            } catch (err) {
                if (attempt !== cameraAttempt) return;
                stopCamera();
                camStatus.innerHTML = '<span class="text-warning-emphasis">Izin kamera ditolak atau kamera tidak dapat dibuka. Gunakan input kode QR manual atau pilih box dari daftar.</span>';
            }
        });
    }

    if (btnStopCam) {
        btnStopCam.addEventListener('click', function () {
            stopCamera();
            camStatus.textContent = 'Kamera ditutup. Anda dapat membuka kamera lagi atau memilih box secara manual.';
        });
    }

    if (btnVerify) {
        btnVerify.addEventListener('click', function () {
            stopCamera();
            verifyCodeOnServer(inputQr ? inputQr.value : '');
        });
    }


});
</script>
@endpush
@endsection
