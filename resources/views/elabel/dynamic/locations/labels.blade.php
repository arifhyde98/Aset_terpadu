@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
        <div>
            <h4 class="fw-bold mb-0 fs-5 fs-md-4">
                <i class="bi bi-qr-code me-2 text-primary" aria-hidden="true"></i>Cetak Label QR Box
            </h4>
            @unless($unitHeaderShown)
                <p class="text-body-secondary small mb-0 mt-1">
                    Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
                </p>
            @endunless
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalLabelGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan Cetak Label
            </button>
            <button type="submit" form="formBatchPrintLabels" id="btnBatchPrint" class="btn btn-primary btn-sm" disabled>
                <i class="bi bi-printer me-1"></i>Cetak Label Terpilih (<span id="selectedBoxCount">0</span>)
            </button>
        </div>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'storage'])

    {{-- Panduan Ringkas & Langkah Berikutnya (non-.alert agar tidak auto-close) --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
            <div>
                <i class="bi bi-info-circle-fill me-1"></i>
                <strong>Label QR Box Mandiri</strong> dibuat langsung di server secara lokal (hemat tinta, siap kertas A4) dan <strong>hanya memuat kode identifikasi box</strong> untuk pemindaian cepat dan kesiapan Stock Opname — tanpa menampilkan jumlah dokumen, daftar isi, atau informasi sensitif.
            </div>
            <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none fw-semibold text-info-emphasis" data-bs-toggle="modal" data-bs-target="#modalLabelGuide">
                Cara Cetak &amp; Fungsi QR <i class="bi bi-arrow-right-short"></i>
            </button>
        </div>
    </div>

    {{-- Pencarian Box --}}
    <div class="card border-0 shadow-sm rounded-4 mb-3 bg-body">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('elabel.dynamic.labels.index') }}" class="row g-2 align-items-end">
                <div class="col-12 col-md-8">
                    <label for="filter-label-q" class="form-label small fw-semibold mb-1">Cari Box Arsip</label>
                    <input id="filter-label-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Nomor box, kode identifikasi QR, atau lokasi rak...">
                </div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary btn-sm flex-grow-1">
                        <i class="bi bi-search me-1"></i>Cari
                    </button>
                    <a href="{{ route('elabel.dynamic.labels.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-body border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0"><i class="bi bi-box-seam me-2 text-primary"></i>Daftar Box Siap Cetak ({{ $boxes->count() }})</h6>
            @if($boxes->isNotEmpty())
                <div class="form-check form-check-inline mb-0 small">
                    <input class="form-check-input" type="checkbox" id="checkSelectAllBoxes">
                    <label class="form-check-label fw-semibold" for="checkSelectAllBoxes">Pilih Semua (maks. 50)</label>
                </div>
            @endif
        </div>

        @if($boxes->isEmpty())
            <div class="card-body text-center py-5">
                @if(($totalUnitBoxes ?? 0) > 0 || ($hasActiveFilters ?? false))
                    <div class="mb-2 text-body-secondary"><i class="bi bi-search fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Tidak Ditemukan Box Arsip</h6>
                    <p class="text-body-secondary small mb-3">Tidak ada box yang cocok dengan kata kunci pencarian saat ini.</p>
                    <a href="{{ route('elabel.dynamic.labels.index') }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-arrow-counterclockwise me-1"></i>Atur Ulang Filter
                    </a>
                @else
                    <div class="mb-2 text-primary"><i class="bi bi-box-seam fs-2"></i></div>
                    <h6 class="fw-bold mb-1">Belum Ada Box pada Unit Ini</h6>
                    <p class="text-body-secondary small mb-3 mx-auto" style="max-width: 480px;">
                        Langkah berikutnya: tambahkan struktur Ruangan, Rak, dan Box melalui menu <strong>Manajemen Box</strong> terlebih dahulu sebelum mencetak label QR.
                    </p>
                    <a href="{{ route('elabel.dynamic.unit-boxes.index') }}" class="btn btn-primary btn-sm">
                        <i class="bi bi-plus-lg me-1"></i>Buka Manajemen Box
                    </a>
                @endif
            </div>
        @else
            <form id="formBatchPrintLabels" method="GET" action="{{ route('elabel.dynamic.labels.print-batch') }}" target="_blank">
                {{-- Tampilan Desktop (>= 992px) --}}
                <div class="table-responsive d-none d-lg-block">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="bg-body-tertiary border-bottom">
                            <tr>
                                <th class="ps-3" style="width: 42px;">Pilih</th>
                                <th>Nomor Box</th>
                                <th>Kode QR</th>
                                <th>Jenis Arsip</th>
                                <th>Lokasi Fisik</th>
                                <th>Dokumen dalam Izin Anda</th>
                                <th class="text-end pe-3">Aksi Label</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($boxes as $box)
                                @php($code = (string) ($box->effective_barcode_code ?? ''))
                                @php($printable = (bool) ($box->qr_printable ?? true))
                                @php($qrIssue = $box->qr_issue ?? null)
                                <tr>
                                    <td class="ps-3">
                                        <input class="form-check-input js-box-checkbox" type="checkbox" name="box_ids[]" value="{{ $box->id }}" aria-label="Pilih box {{ $box->nomor_box }}" @disabled(! $printable)>
                                    </td>
                                    <td class="font-monospace fw-semibold text-break">{{ $box->nomor_box }}</td>
                                    <td>
                                        @if($code !== '')
                                            <span class="badge bg-body-tertiary text-body border font-monospace text-break text-wrap text-start">{{ $code }}</span>
                                        @else
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Kosong</span>
                                        @endif
                                        @if(! $printable && $qrIssue)
                                            <div class="small text-warning-emphasis mt-1">
                                                <i class="bi bi-exclamation-triangle me-1"></i>{{ $qrIssue }}
                                            </div>
                                        @endif
                                    </td>
                                    @php($lblType = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                                    @php($lblLoc = $box->verified_location ?? ['status' => 'unplaced', 'summary' => 'Belum ditempatkan'])
                                    <td class="small">{{ $lblType['nama'] }}</td>
                                    <td class="small">
                                        @if(($lblLoc['status'] ?? '') === 'verified')
                                            {{ $lblLoc['room_kode'] }} / {{ $lblLoc['rack_kode'] }} / Tingkat {{ $lblLoc['shelf_no'] }}
                                        @else
                                            {{ $lblLoc['summary'] }}
                                        @endif
                                    </td>
                                    <td class="small">{{ (int) ($box->visible_items_count ?? 0) }} dokumen</td>
                                    <td class="text-end pe-3 text-nowrap">
                                        @if($printable)
                                            <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                                <i class="bi bi-printer me-1"></i>Pratinjau &amp; Cetak
                                            </a>
                                        @else
                                            <button type="button" class="btn btn-sm btn-outline-secondary" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                                <i class="bi bi-slash-circle me-1"></i>Perlu Perbaikan Kode
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                {{-- Tampilan Mobile & Tablet (< 992px) --}}
                <div class="d-lg-none p-2 d-flex flex-column gap-2">
                    @foreach($boxes as $box)
                        @php($code = (string) ($box->effective_barcode_code ?? ''))
                        @php($printable = (bool) ($box->qr_printable ?? true))
                        @php($qrIssue = $box->qr_issue ?? null)
                        <div class="border rounded-3 p-3 bg-body-tertiary">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <label class="d-flex align-items-center gap-2 fw-bold font-monospace mb-0 text-break">
                                    <input class="form-check-input js-box-checkbox-mobile" type="checkbox" data-box-id="{{ $box->id }}" @disabled(! $printable)>
                                    <span>{{ $box->nomor_box }}</span>
                                </label>
                                @if($code !== '')
                                    <span class="badge bg-body text-body border font-monospace text-break text-wrap text-start">{{ $code }}</span>
                                @else
                                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Kosong</span>
                                @endif
                            </div>
                            @if(! $printable && $qrIssue)
                                <div class="small text-warning-emphasis mb-1">
                                    <i class="bi bi-exclamation-triangle me-1"></i>{{ $qrIssue }}
                                </div>
                            @endif
                            @php($lblType = $box->verified_archive_type ?? ['valid' => false, 'nama' => 'Jenis arsip perlu ditinjau'])
                            @php($lblLoc = $box->verified_location ?? ['status' => 'unplaced', 'summary' => 'Belum ditempatkan'])
                            <div class="small text-body-secondary mb-1">{{ $lblType['nama'] }}</div>
                            <div class="small text-body-secondary mb-2">
                                <i class="bi bi-geo-alt me-1"></i>
                                @if(($lblLoc['status'] ?? '') === 'verified')
                                    {{ $lblLoc['room_kode'] }} / {{ $lblLoc['rack_kode'] }} / Tingkat {{ $lblLoc['shelf_no'] }}
                                @else
                                    {{ $lblLoc['summary'] }}
                                @endif
                                · {{ (int) ($box->visible_items_count ?? 0) }} dokumen dalam izin Anda
                            </div>
                            @if($printable)
                                <a href="{{ route('elabel.dynamic.labels.print-single', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary w-100">
                                    <i class="bi bi-printer me-1"></i>Pratinjau &amp; Cetak Label QR
                                </a>
                            @else
                                <button type="button" class="btn btn-sm btn-outline-secondary w-100" disabled title="{{ $qrIssue ?? 'Kode QR belum memenuhi syarat cetak.' }}">
                                    <i class="bi bi-slash-circle me-1"></i>Perlu Perbaikan Kode
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
            </form>
        @endif
    </div>
</div>

{{-- Modal Panduan Cetak Label QR --}}
<div class="modal fade" id="modalLabelGuide" tabindex="-1" aria-labelledby="modalLabelGuideLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
        <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold" id="modalLabelGuideLabel"><i class="bi bi-book-half me-2 text-primary"></i>Panduan Cetak Label QR Box</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body small">
                <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-3 p-3 mb-3">
                    <div class="fw-semibold mb-1"><i class="bi bi-qr-code-scan me-1"></i>Fungsi QR Code pada Box Arsip</div>
                    <div>Setiap box memiliki <strong>Kode Identifikasi Box</strong> unik yang dikodekan menjadi QR Code lokal. QR ini memudahkan petugas memindai identitas fisik box secara cepat saat pengecekan rak maupun <strong>Stock Opname</strong> mendatang.</div>
                </div>
                <ol class="ps-3 mb-3">
                    <li class="mb-1"><strong>Cetak Individual:</strong> Klik tombol <em>Pratinjau &amp; Cetak</em> pada baris box untuk membuka pratinjau label tunggal.</li>
                    <li class="mb-1"><strong>Cetak Beberapa Label Sekaligus:</strong> Centang beberapa box yang ingin dicetak (maksimal 50 label per lembar), lalu klik <em>Cetak Label Terpilih</em> untuk tata letak grid kertas A4 hemat tinta.</li>
                    <li class="mb-0"><strong>Tempel pada Sisi Depan Box:</strong> Gunakan kertas stiker A4 atau kertas HVS + plastik pelindung agar QR mudah dipindai tanpa pantulan cahaya.</li>
                </ol>
                <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-3 mb-0">
                    <div class="fw-semibold mb-1"><i class="bi bi-shield-lock me-1"></i>Perlindungan Privasi Informasi Box</div>
                    <ul class="mb-0 ps-3">
                        <li>Label fisik <strong>tidak mencantumkan</strong> jumlah dokumen, daftar isi, nama dokumen, maupun klasifikasi sensitif.</li>
                        <li>Kolom <em>Dokumen dalam Izin Anda</em> pada halaman daftar hanya menghitung dokumen yang berada dalam kewenangan metadata Anda.</li>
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
    const desktopBoxes = Array.from(document.querySelectorAll('.js-box-checkbox:not(:disabled)'));
    const mobileBoxes = Array.from(document.querySelectorAll('.js-box-checkbox-mobile:not(:disabled)'));
    const selectAll = document.getElementById('checkSelectAllBoxes');
    const batchBtn = document.getElementById('btnBatchPrint');
    const countEl = document.getElementById('selectedBoxCount');

    if (selectAll && desktopBoxes.length === 0) {
        selectAll.disabled = true;
    }

    function syncCount() {
        const checkedCount = desktopBoxes.filter(function (cb) { return cb.checked; }).length;
        if (countEl) countEl.textContent = String(checkedCount);
        if (batchBtn) batchBtn.disabled = checkedCount === 0 || checkedCount > 50;
        if (selectAll) {
            selectAll.checked = desktopBoxes.length > 0 && checkedCount === Math.min(desktopBoxes.length, 50);
        }
    }

    desktopBoxes.forEach(function (cb) {
        cb.addEventListener('change', function () {
            const m = mobileBoxes.find(function (x) { return x.dataset.boxId === cb.value; });
            if (m) m.checked = cb.checked;
            syncCount();
        });
    });

    mobileBoxes.forEach(function (m) {
        m.addEventListener('change', function () {
            const d = desktopBoxes.find(function (x) { return x.value === m.dataset.boxId; });
            if (d) d.checked = m.checked;
            syncCount();
        });
    });

    if (selectAll) {
        selectAll.addEventListener('change', function () {
            const checked = selectAll.checked;
            desktopBoxes.forEach(function (cb, idx) {
                cb.checked = checked && idx < 50;
                const m = mobileBoxes.find(function (x) { return x.dataset.boxId === cb.value; });
                if (m) m.checked = cb.checked;
            });
            syncCount();
        });
    }

    syncCount();
});
</script>
@endpush
@endsection
