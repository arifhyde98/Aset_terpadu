@extends('layouts.app')

@section('title', 'Rekonsiliasi Kendaraan (e-BMD - Real Fisik - BPKB)')

@section('content')
<div class="container-fluid px-0">
    <!-- Header Page -->
    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4 pb-2 border-bottom">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('settings.index') }}" class="text-decoration-none">Pengaturan</a></li>
                    <li class="breadcrumb-item active" aria-current="page">Rekonsiliasi Kendaraan 3-Arah</li>
                </ol>
            </nav>
            <h3 class="fw-bold text-navy mb-1 d-flex align-items-center gap-2">
                <i class="bi bi-intersect text-primary"></i> Rekon Kendaraan: e-BMD &rarr; Real Fisik &rarr; BPKB
            </h3>
            <p class="text-secondary mb-0 small">
                Analisis kecocokan Nomor Rangka, Nomor Mesin, dan Plat Nomor lintas 3 sumber data untuk inisialisasi <strong>NIBAR</strong> terpadu.
            </p>
        </div>
        <div class="mt-3 mt-md-0 d-flex flex-wrap gap-2">
            <a href="{{ route('settings.rekon-kendaraan.export', request()->query()) }}" class="btn btn-outline-success fw-semibold rounded-3 shadow-sm d-flex align-items-center gap-2">
                <i class="bi bi-file-earmark-spreadsheet-fill"></i> Export CSV / Excel
            </a>
            <button type="button" id="btnBatchSync" class="btn btn-primary fw-semibold rounded-3 shadow-sm d-flex align-items-center gap-2" disabled onclick="openBatchModal()">
                <i class="bi bi-check2-all"></i> Inisialisasi NIBAR Terpilih (<span id="selectedCount">0</span>)
            </button>
        </div>
    </div>

    <!-- Alert / Flash Message -->
    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 mb-4 shadow-sm" role="alert">
            <i class="bi bi-check-circle-fill me-2"></i> {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 mb-4 shadow-sm" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <!-- Banner Normalisasi Kunci -->
    <div class="alert alert-info bg-info bg-opacity-10 border-info border-opacity-25 rounded-3 mb-4 p-3 shadow-sm d-flex align-items-start gap-3">
        <i class="bi bi-shield-check fs-4 text-info flex-shrink-0 mt-1"></i>
        <div class="small">
            <strong class="text-navy d-block mb-1">Normalisasi Karakter & Spasi Aktif Otomatis</strong>
            Pencocokan sistem secara otomatis mengabaikan spasi ganda, tanda hubung (<code class="bg-white px-1 rounded">-</code>), tanda bintang (<code class="bg-white px-1 rounded">*</code>), titik (<code class="bg-white px-1 rounded">.</code>), garis miring (<code class="bg-white px-1 rounded">/</code>), serta mengonversi semua teks menjadi huruf kapital. Hal ini menjamin variasi format ketikan pada No. Rangka, Mesin, dan Plat dapat dicocokkan secara akurat.
        </div>
    </div>

    <!-- KPI Summary Cards -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-primary">
                <span class="text-muted small fw-semibold text-uppercase">e-BMD (KIB B)</span>
                <h4 class="fw-bold text-navy my-1">{{ number_format($stats['total_ebmd'] ?? 0) }}</h4>
                <span class="text-secondary small">Master buku aset</span>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-info">
                <span class="text-muted small fw-semibold text-uppercase">Real Fisik</span>
                <h4 class="fw-bold text-navy my-1">{{ number_format($stats['total_vehicle'] ?? 0) }}</h4>
                <span class="text-secondary small">Unit operasional</span>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-warning">
                <span class="text-muted small fw-semibold text-uppercase">Berkas BPKB</span>
                <h4 class="fw-bold text-navy my-1">{{ number_format($stats['total_bpkb'] ?? 0) }}</h4>
                <span class="text-secondary small">Arsip di e-Label</span>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-success">
                <span class="text-muted small fw-semibold text-uppercase">Triple Match</span>
                <h4 class="fw-bold text-success my-1">{{ number_format($stats['count_triple_match'] ?? 0) }}</h4>
                <span class="text-secondary small">Cocok sempurna 3-arah</span>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-warning">
                <span class="text-muted small fw-semibold text-uppercase">Review / Selisih</span>
                <h4 class="fw-bold text-warning my-1">{{ number_format(($stats['count_dual_match'] ?? 0) + ($stats['count_discrepancy'] ?? 0)) }}</h4>
                <span class="text-secondary small">Beda nopol / parsial</span>
            </div>
        </div>
        <div class="col-6 col-lg-2">
            <div class="card border-0 shadow-sm rounded-3 h-100 p-3 bg-white border-start border-4 border-teal">
                <span class="text-muted small fw-semibold text-uppercase">NIBAR Sinkron</span>
                <h4 class="fw-bold text-teal my-1">{{ number_format($stats['count_nibar_synced'] ?? 0) }}</h4>
                <span class="text-secondary small">Terkunci NIBAR sah</span>
            </div>
        </div>
    </div>

    <!-- Filter & Search Bar -->
    <div class="card border-0 shadow-sm rounded-3 mb-4">
        <div class="card-body p-3">
            <form action="{{ route('settings.rekon-kendaraan.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-12 col-md-4">
                    <label class="form-label small text-muted mb-1 fw-semibold">Filter Instansi / OPD</label>
                    <select name="opd_id" class="form-select form-select-sm rounded-2">
                        <option value="">-- Seluruh OPD / Instansi --</option>
                        @foreach($opds as $opd)
                            <option value="{{ $opd->id }}" {{ (string)$currentOpdId === (string)$opd->id ? 'selected' : '' }}>
                                {{ $opd->nama }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted mb-1 fw-semibold">Status Analisis</label>
                    <select name="status" class="form-select form-select-sm rounded-2">
                        <option value="all" {{ $currentStatus === 'all' ? 'selected' : '' }}>Semua Status</option>
                        <option value="triple_match" {{ $currentStatus === 'triple_match' ? 'selected' : '' }}>🟢 Match Sempurna (100%)</option>
                        <option value="dual_ebmd_veh" {{ $currentStatus === 'dual_ebmd_veh' ? 'selected' : '' }}>🔵 e-BMD & Fisik (Belum Ada BPKB)</option>
                        <option value="dual_veh_bpkb" {{ $currentStatus === 'dual_veh_bpkb' ? 'selected' : '' }}>🟣 Fisik & BPKB (Belum Link e-BMD)</option>
                        <option value="dual_ebmd_bpkb" {{ $currentStatus === 'dual_ebmd_bpkb' ? 'selected' : '' }}>⚫ e-BMD & BPKB (Fisik Belum Terdata)</option>
                        <option value="discrepancy" {{ $currentStatus === 'discrepancy' ? 'selected' : '' }}>🟡 Selisih Karakter / Beda Nopol</option>
                        <option value="unmatched" {{ $currentStatus === 'unmatched' ? 'selected' : '' }}>⚪ Belum Berpasangan (Data Tunggal)</option>
                    </select>
                </div>
                <div class="col-12 col-md-3">
                    <label class="form-label small text-muted mb-1 fw-semibold">Pencarian Cepat</label>
                    <div class="input-group input-group-sm">
                        <span class="input-group-text bg-light border-end-0"><i class="bi bi-search text-muted"></i></span>
                        <input type="text" name="search" value="{{ $currentSearch }}" class="form-control form-control-sm border-start-0" placeholder="Plat, Rangka, Mesin, NIBAR...">
                    </div>
                </div>
                <div class="col-12 col-md-2 d-flex align-items-end gap-2 mt-auto">
                    <button type="submit" class="btn btn-primary btn-sm rounded-2 w-100 fw-semibold">
                        <i class="bi bi-funnel-fill me-1"></i> Terapkan
                    </button>
                    @if(!empty($currentOpdId) || $currentStatus !== 'all' || !empty($currentSearch))
                        <a href="{{ route('settings.rekon-kendaraan.index') }}" class="btn btn-outline-secondary btn-sm rounded-2 px-2" title="Reset Filter">
                            <i class="bi bi-arrow-counterclockwise"></i>
                        </a>
                    @endif
                </div>
            </form>
        </div>
    </div>

    <!-- Comparative Table -->
    <div class="card border-0 shadow-sm rounded-3 overflow-hidden">
        <div class="card-header bg-white py-3 px-3 d-flex justify-content-between align-items-center border-bottom">
            <h6 class="mb-0 fw-bold text-navy d-flex align-items-center gap-2">
                <i class="bi bi-table text-primary"></i> Tabel Komparasi Segitiga Aset Kendaraan
            </h6>
            <span class="badge bg-light text-dark border small fw-normal">
                Menampilkan <strong>{{ count($results) }}</strong> baris teranalisis
            </span>
        </div>

        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0" style="font-size: 0.85rem;">
                <thead class="table-light text-secondary text-uppercase" style="font-size: 0.75rem; letter-spacing: 0.5px;">
                    <tr>
                        <th class="text-center px-3" style="width: 40px;">
                            <input type="checkbox" id="checkAll" class="form-check-input" onclick="toggleSelectAll(this)">
                        </th>
                        <th style="width: 50px;">No</th>
                        <th style="width: 25%;">1. Master e-BMD (KIB B)</th>
                        <th style="width: 25%;">2. Real Fisik (eRANDIS)</th>
                        <th style="width: 25%;">3. Berkas BPKB (e-Label)</th>
                        <th style="width: 15%;">Status & NIBAR Target</th>
                        <th class="text-end px-3" style="width: 10%;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($results as $index => $item)
                        @php
                            $ebmd = $item['ebmd'];
                            $veh = $item['vehicle'];
                            $bpkb = $item['bpkb'];
                            $suggestedNibar = $item['suggested_nibar'];
                            $isSynced = $item['is_synced'];
                        @endphp
                        <tr>
                            <!-- Checkbox -->
                            <td class="text-center px-3">
                                @if(!$isSynced && !empty($suggestedNibar))
                                    <input type="checkbox" class="form-check-input row-checkbox" 
                                           data-ebmd-id="{{ $ebmd?->id ?? '' }}"
                                           data-vehicle-id="{{ $veh?->id ?? '' }}"
                                           data-bpkb-id="{{ $bpkb?->id ?? '' }}"
                                           data-nibar="{{ $suggestedNibar }}"
                                           onchange="updateSelectedCount()">
                                @else
                                    <i class="bi bi-check-circle-fill text-success" title="NIBAR Sudah Sinkron"></i>
                                @endif
                            </td>

                            <!-- Nomor -->
                            <td class="text-muted fw-semibold">{{ $index + 1 }}</td>

                            <!-- Kolom 1: e-BMD -->
                            <td>
                                @if($ebmd)
                                    <div class="d-flex align-items-center gap-1.5 mb-1">
                                        <span class="badge bg-primary text-white fw-bold px-2 py-1">{{ $ebmd->no_polisi }}</span>
                                        @if($ebmd->nomor_register)
                                            <span class="badge bg-light text-dark border font-monospace">NIBAR: {{ $ebmd->nomor_register }}</span>
                                        @else
                                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning font-monospace">NIBAR Kosong</span>
                                        @endif
                                    </div>
                                    <div class="fw-semibold text-navy">{{ $ebmd->merk }} {{ $ebmd->tipe }}</div>
                                    <div class="text-muted small">
                                        <span>Rangka: <code class="text-dark">{{ $ebmd->no_rangka ?: '-' }}</code></span><br>
                                        <span>Mesin: <code class="text-dark">{{ $ebmd->no_mesin ?: '-' }}</code></span><br>
                                        <span class="text-secondary"><i class="bi bi-building"></i> {{ $ebmd->opdRelation?->nama ?? $ebmd->opd ?? '-' }}</span>
                                    </div>
                                @else
                                    <div class="text-muted fst-italic p-2 bg-light rounded text-center small">
                                        <i class="bi bi-dash-circle me-1"></i> Tidak terdaftar di e-BMD
                                    </div>
                                @endif
                            </td>

                            <!-- Kolom 2: Real Fisik -->
                            <td>
                                @if($veh)
                                    <div class="d-flex align-items-center gap-1.5 mb-1">
                                        <span class="badge bg-info text-white fw-bold px-2 py-1">{{ $veh->no_polisi }}</span>
                                        @if($veh->nomor_register)
                                            <span class="badge bg-light text-dark border font-monospace">NIBAR: {{ $veh->nomor_register }}</span>
                                        @else
                                            <span class="badge bg-warning bg-opacity-10 text-warning border border-warning font-monospace">NIBAR Kosong</span>
                                        @endif
                                    </div>
                                    <div class="fw-semibold text-navy">{{ $veh->merk }} {{ $veh->tipe }}</div>
                                    <div class="text-muted small">
                                        <span>Rangka: <code class="text-dark">{{ $veh->no_rangka ?: '-' }}</code></span><br>
                                        <span>Mesin: <code class="text-dark">{{ $veh->no_mesin ?: '-' }}</code></span><br>
                                        <span class="text-secondary"><i class="bi bi-person"></i> Pemegang: {{ $veh->pemegang ?: '-' }}</span>
                                    </div>
                                @else
                                    <div class="text-muted fst-italic p-2 bg-light rounded text-center small">
                                        <i class="bi bi-dash-circle me-1"></i> Fisik belum ada di eRANDIS
                                    </div>
                                @endif
                            </td>

                            <!-- Kolom 3: BPKB (e-Label) -->
                            <td>
                                @if($bpkb)
                                    <div class="d-flex align-items-center gap-1.5 mb-1">
                                        <span class="badge bg-warning text-dark fw-bold px-2 py-1">{{ $bpkb->plate_number ?: 'Plat Kosong' }}</span>
                                        <span class="badge bg-dark text-white font-monospace">BPKB: {{ $bpkb->no_bpkb ?: '-' }}</span>
                                    </div>
                                    @if($bpkb->nibar)
                                        <div class="mb-1"><span class="badge bg-light text-dark border font-monospace">NIBAR: {{ $bpkb->nibar }}</span></div>
                                    @endif
                                    <div class="text-muted small">
                                        <span>Rangka: <code class="text-dark">{{ $bpkb->no_rangka ?: '-' }}</code></span><br>
                                        <span>Mesin: <code class="text-dark">{{ $bpkb->no_mesin ?: '-' }}</code></span><br>
                                        <span class="text-secondary"><i class="bi bi-box-seam"></i> Lemari/Box: {{ $bpkb->box?->name ?? 'Belum ada box' }}</span>
                                    </div>
                                @else
                                    <div class="text-muted fst-italic p-2 bg-light rounded text-center small">
                                        <i class="bi bi-file-earmark-x me-1"></i> BPKB belum diunggah di e-Label
                                    </div>
                                @endif
                            </td>

                            <!-- Kolom 4: Status & Target NIBAR -->
                            <td>
                                <span class="badge {{ $item['badge_class'] }} mb-2 d-inline-block">{{ $item['status_label'] }}</span>
                                
                                <div class="small mb-1">
                                    <span class="text-muted d-block" style="font-size: 0.72rem;">USULAN NIBAR:</span>
                                    @if(!empty($suggestedNibar))
                                        <span class="fw-bold font-monospace text-primary bg-primary bg-opacity-10 px-2 py-0.5 rounded border border-primary border-opacity-25 d-inline-block">
                                            {{ $suggestedNibar }}
                                        </span>
                                    @else
                                        <span class="text-muted fst-italic">Belum ada usulan</span>
                                    @endif
                                </div>

                                @if($isSynced)
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success small" style="font-size: 0.7rem;">
                                        <i class="bi bi-check2"></i> NIBAR Terhubung Sah
                                    </span>
                                @else
                                    <span class="badge bg-warning bg-opacity-10 text-warning border border-warning small" style="font-size: 0.7rem;">
                                        <i class="bi bi-clock-history"></i> Belum Terinisialisasi
                                    </span>
                                @endif
                            </td>

                            <!-- Kolom 5: Aksi -->
                            <td class="text-end px-3">
                                @if(!$isSynced)
                                    <button type="button" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-1 fw-semibold d-inline-flex align-items-center gap-1"
                                            onclick="openInitModal('{{ $ebmd?->id ?? '' }}', '{{ $veh?->id ?? '' }}', '{{ $bpkb?->id ?? '' }}', '{{ addslashes($suggestedNibar) }}', '{{ addslashes($ebmd?->no_polisi ?? $veh?->no_polisi ?? $bpkb?->plate_number ?? '') }}', '{{ addslashes($ebmd?->merk ?? $veh?->merk ?? $bpkb?->merek ?? '') }}')">
                                        <i class="bi bi-link-45deg"></i> Inisialisasi
                                    </button>
                                @else
                                    <button type="button" class="btn btn-outline-secondary btn-sm rounded-pill px-3 py-1 disabled" title="Sudah sinkron">
                                        <i class="bi bi-check-lg"></i> Sinkron
                                    </button>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2 text-secondary opacity-50"></i>
                                Tidak ditemukan data kendaraan sesuai filter yang diterapkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Inisialisasi NIBAR Individual -->
<div class="modal fade" id="modalInitNibar" tabindex="-1" aria-labelledby="modalInitNibarLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-primary text-white">
                <h5 class="modal-title fw-bold" id="modalInitNibarLabel">
                    <i class="bi bi-link-45deg me-1"></i> Inisialisasi NIBAR Terpadu
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-3">
                    Proses ini akan mengunci dan menyematkan <strong>NIBAR</strong> yang sama ke master e-BMD, Real Fisik (eRANDIS), dan dokumen arsip BPKB (e-Label) secara aman dalam satu transaksi.
                </p>

                <div class="bg-light p-3 rounded-3 mb-3 border">
                    <div class="d-flex justify-content-between mb-1">
                        <span class="text-muted small">Kendaraan:</span>
                        <strong class="text-navy" id="modalVehicleName">-</strong>
                    </div>
                    <div class="d-flex justify-content-between">
                        <span class="text-muted small">Nomor Polisi:</span>
                        <span class="badge bg-primary text-white" id="modalVehiclePlate">-</span>
                    </div>
                </div>

                <form id="formInitSingle" onsubmit="submitSingleInit(event)">
                    <input type="hidden" id="initEbmdId" name="ebmd_id">
                    <input type="hidden" id="initVehicleId" name="vehicle_id">
                    <input type="hidden" id="initBpkbId" name="bpkb_id">

                    <div class="mb-3">
                        <label for="initNibarInput" class="form-label fw-semibold text-navy small">
                            NIBAR (Nomor Induk Barang) Target <span class="text-danger">*</span>
                        </label>
                        <input type="text" class="form-control font-monospace fw-bold text-primary" id="initNibarInput" name="nibar" required placeholder="Contoh: 1.3.2.01.01.01.001">
                        <div class="form-text small">NIBAR dapat diedit bila perlu penyesuaian register resmi.</div>
                    </div>

                    <div class="d-flex justify-content-end gap-2 mt-4">
                        <button type="button" class="btn btn-light rounded-2 px-3" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary rounded-2 px-4 fw-semibold" id="btnSubmitSingle">
                            <i class="bi bi-check2-circle me-1"></i> Terapkan NIBAR
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Inisialisasi NIBAR Massal (Batch) -->
<div class="modal fade" id="modalBatchInit" tabindex="-1" aria-labelledby="modalBatchInitLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg rounded-3">
            <div class="modal-header bg-navy text-white" style="background-color: #1e293b;">
                <h5 class="modal-title fw-bold">
                    <i class="bi bi-check2-all me-1"></i> Konfirmasi Inisialisasi Massal
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4">
                <p class="text-secondary small mb-3">
                    Anda akan menginisialisasi NIBAR untuk <strong class="text-navy" id="batchTotalCount">0</strong> item terpilih.
                </p>
                <div class="alert alert-warning small border-0 bg-warning bg-opacity-10 text-dark p-3 rounded-3 mb-3">
                    <i class="bi bi-exclamation-triangle-fill text-warning me-1"></i>
                    Sistem akan mengikat nilai NIBAR usulan masing-masing baris ke entitas e-BMD, Real Fisik, dan BPKB terkait.
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <button type="button" class="btn btn-light rounded-2 px-3" data-bs-dismiss="modal">Batal</button>
                    <button type="button" class="btn btn-primary rounded-2 px-4 fw-semibold" id="btnSubmitBatch" onclick="submitBatchInit()">
                        <i class="bi bi-play-fill me-1"></i> Jalankan Inisialisasi
                    </button>
                </div>
            </div>
        </div>
    </div>
</div>
@endsection

@push('scripts')
<script>
    // Inisialisasi Modal
    let modalSingle = null;
    let modalBatch = null;

    document.addEventListener('DOMContentLoaded', function() {
        const singleEl = document.getElementById('modalInitNibar');
        if (singleEl) modalSingle = new bootstrap.Modal(singleEl);

        const batchEl = document.getElementById('modalBatchInit');
        if (batchEl) modalBatch = new bootstrap.Modal(batchEl);
    });

    function toggleSelectAll(masterCheckbox) {
        const checkboxes = document.querySelectorAll('.row-checkbox');
        checkboxes.forEach(cb => cb.checked = masterCheckbox.checked);
        updateSelectedCount();
    }

    function updateSelectedCount() {
        const checked = document.querySelectorAll('.row-checkbox:checked');
        const count = checked.length;
        document.getElementById('selectedCount').innerText = count;
        document.getElementById('btnBatchSync').disabled = (count === 0);
    }

    function openInitModal(ebmdId, vehicleId, bpkbId, suggestedNibar, plate, name) {
        document.getElementById('initEbmdId').value = ebmdId;
        document.getElementById('initVehicleId').value = vehicleId;
        document.getElementById('initBpkbId').value = bpkbId;
        document.getElementById('initNibarInput').value = suggestedNibar;
        document.getElementById('modalVehiclePlate').innerText = plate || '-';
        document.getElementById('modalVehicleName').innerText = name || 'Unit Kendaraan';

        if (modalSingle) {
            modalSingle.show();
        }
    }

    function submitSingleInit(e) {
        e.preventDefault();
        const btn = document.getElementById('btnSubmitSingle');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Menyimpan...';

        const payload = {
            ebmd_id: document.getElementById('initEbmdId').value,
            vehicle_id: document.getElementById('initVehicleId').value,
            bpkb_id: document.getElementById('initBpkbId').value,
            nibar: document.getElementById('initNibarInput').value,
            _token: '{{ csrf_token() }}'
        };

        fetch('{{ route('settings.rekon-kendaraan.initialize') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify(payload)
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Terapkan NIBAR';

            if (data.success) {
                if (modalSingle) modalSingle.hide();
                alert(data.message);
                window.location.reload();
            } else {
                alert('Gagal: ' + (data.message || 'Terjadi kesalahan sistem.'));
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-check2-circle me-1"></i> Terapkan NIBAR';
            alert('Kesalahan jaringan: ' + err.message);
        });
    }

    function openBatchModal() {
        const checked = document.querySelectorAll('.row-checkbox:checked');
        document.getElementById('batchTotalCount').innerText = checked.length;
        if (modalBatch) {
            modalBatch.show();
        }
    }

    function submitBatchInit() {
        const checked = document.querySelectorAll('.row-checkbox:checked');
        if (checked.length === 0) return;

        const btn = document.getElementById('btnSubmitBatch');
        btn.disabled = true;
        btn.innerHTML = '<span class="spinner-border spinner-border-sm me-1"></span> Memproses...';

        const items = [];
        checked.forEach(cb => {
            items.push({
                ebmd_id: cb.dataset.ebmdId || null,
                vehicle_id: cb.dataset.vehicleId || null,
                bpkb_id: cb.dataset.bpkbId || null,
                nibar: cb.dataset.nibar
            });
        });

        fetch('{{ route('settings.rekon-kendaraan.batch-initialize') }}', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'Accept': 'application/json',
                'X-CSRF-TOKEN': '{{ csrf_token() }}'
            },
            body: JSON.stringify({ items: items, _token: '{{ csrf_token() }}' })
        })
        .then(res => res.json())
        .then(data => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-play-fill me-1"></i> Jalankan Inisialisasi';

            if (data.success) {
                if (modalBatch) modalBatch.hide();
                alert(data.message);
                window.location.reload();
            } else {
                alert('Gagal memproses batch: ' + (data.message || 'Terjadi kesalahan.'));
            }
        })
        .catch(err => {
            btn.disabled = false;
            btn.innerHTML = '<i class="bi bi-play-fill me-1"></i> Jalankan Inisialisasi';
            alert('Kesalahan jaringan: ' + err.message);
        });
    }
</script>
@endpush
