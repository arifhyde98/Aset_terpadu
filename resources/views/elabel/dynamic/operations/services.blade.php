@extends('layouts.app')

@section('content')
@php
    $jenisFilter = (string) ($filters['jenis_layanan'] ?? '');
    $statusFilter = (string) ($filters['status'] ?? '');
    $overdueFilter = filter_var($filters['overdue'] ?? false, FILTER_VALIDATE_BOOLEAN);
    $dateFromFilter = (string) ($filters['date_from'] ?? '');
    $dateToFilter = (string) ($filters['date_to'] ?? '');

    if ($overdueFilter) {
        $pageTitle = 'Pinjaman Fisik Terlambat (WITA)';
        $pageSubtitle = 'Daftar pinjaman fisik aktif yang melewati tanggal jatuh tempo hari ini (WITA) dan belum dikembalikan.';
    } elseif ($statusFilter === 'returned') {
        $pageTitle = 'Arsip Dikembalikan';
        $pageSubtitle = 'Daftar peminjaman fisik yang telah dikembalikan ke penyimpanan unit.';
    } elseif ($jenisFilter === 'scan_digital' && $statusFilter === 'pending') {
        $pageTitle = 'Permintaan Scan Menunggu';
        $pageSubtitle = 'Daftar permintaan scan digital yang menunggu persetujuan petugas.';
    } elseif ($jenisFilter === 'scan_digital') {
        $pageTitle = 'Permintaan Scan Digital';
        $pageSubtitle = 'Daftar seluruh permohonan layanan scan digital dokumen arsip unit.';
    } elseif ($jenisFilter === 'pinjam_fisik' && $statusFilter === 'approved') {
        $pageTitle = 'Sedang Dipinjam';
        $pageSubtitle = 'Daftar arsip fisik yang saat ini sedang dipinjam dan belum dikembalikan.';
    } elseif ($jenisFilter === 'pinjam_fisik') {
        $pageTitle = 'Peminjaman Fisik';
        $pageSubtitle = 'Daftar seluruh permohonan dan catatan peminjaman fisik arsip.';
    } else {
        $pageTitle = 'Permintaan Dokumen';
        $pageSubtitle = 'Kelola permohonan pinjam fisik dan permintaan scan digital dokumen arsip unit.';
    }

    $serviceTypeLabels = [
        'pinjam_fisik' => 'Pinjam Fisik',
        'scan_digital' => 'Permintaan Scan Digital',
    ];
    $statusLabels = [
        'pending' => ['label' => 'Menunggu Persetujuan', 'class' => 'bg-warning-subtle text-warning-emphasis'],
        'approved' => ['label' => 'Disetujui', 'class' => 'bg-success-subtle text-success-emphasis'],
        'rejected' => ['label' => 'Ditolak', 'class' => 'bg-danger-subtle text-danger-emphasis'],
        'returned' => ['label' => 'Dikembalikan', 'class' => 'bg-secondary-subtle text-secondary-emphasis'],
    ];

    $oldItemId = (string) old('archive_item_id', '');
    $isSelectedElectronic = ! empty($selectedItem) && $selectedItem->medium === 'elektronik';
    $rawOldJenis = (string) old('jenis_layanan', '');
    $validServiceTypes = ['pinjam_fisik', 'scan_digital'];
    if ($isSelectedElectronic) {
        $oldJenis = 'scan_digital';
    } elseif (in_array($rawOldJenis, $validServiceTypes, true)) {
        $oldJenis = $rawOldJenis;
    } elseif (in_array($jenisFilter, $validServiceTypes, true)) {
        $oldJenis = $jenisFilter;
    } else {
        $oldJenis = 'pinjam_fisik';
    }
    $hasActiveFilters = $jenisFilter !== '' || $statusFilter !== '' || $overdueFilter || $dateFromFilter !== '' || $dateToFilter !== '';
@endphp
<div class="container-fluid py-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-navy mb-1"><i class="bi bi-inbox-fill me-2 text-primary" aria-hidden="true"></i>{{ $pageTitle }}</h4>
            <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> · {{ $pageSubtitle }}</p>
        </div>
        <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-box-arrow-in-left me-1" aria-hidden="true"></i>Halaman Pengembalian
        </a>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'services'])

    <div class="row g-3">
        <div class="col-12 col-lg-4">
            <form id="archiveServiceRequestForm" method="POST" action="{{ route('elabel.dynamic.services.store') }}" class="card border-0 shadow-sm rounded-4 p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold text-navy mb-3">Ajukan Permohonan Layanan</h6>
                <div class="mb-2">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <label for="serviceArchiveItem" class="form-label small fw-semibold mb-0">Dokumen Arsip <span class="text-danger">*</span></label>
                        <button type="button" class="btn btn-link btn-sm p-0 text-decoration-none small" data-bs-toggle="collapse" data-bs-target="#serviceSearchFilters" aria-expanded="false" aria-controls="serviceSearchFilters">
                            <i class="bi bi-funnel me-1" aria-hidden="true"></i>Filter Pencarian
                            <span id="serviceSearchFilterBadge" class="badge bg-primary ms-1 d-none">0 aktif</span>
                        </button>
                    </div>
                    <div class="collapse mb-2" id="serviceSearchFilters">
                        <div class="border rounded-3 p-2 bg-body-tertiary">
                            <div class="row g-2">
                                <div class="col-5">
                                    <label for="serviceSearchTahun" class="form-label small mb-1">Tahun</label>
                                    <input id="serviceSearchTahun" type="number" min="1900" max="2100" class="form-control form-control-sm" placeholder="2026">
                                </div>
                                <div class="col-7">
                                    <label for="serviceSearchBox" class="form-label small mb-1">Box Arsip</label>
                                    <select id="serviceSearchBox" class="form-select form-select-sm">
                                        <option value="">Semua Box</option>
                                        @foreach(($boxes ?? []) as $bx)
                                            <option value="{{ $bx->id }}">{{ $bx->nomor_box }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                            <div class="mt-2 text-end">
                                <button type="button" id="serviceSearchFilterReset" class="btn btn-outline-secondary btn-sm py-0 px-2">Reset Filter</button>
                            </div>
                        </div>
                    </div>
                    <select id="serviceArchiveItem"
                            name="archive_item_id"
                            class="form-select form-select-sm @error('archive_item_id') is-invalid @enderror"
                            data-remote-archive-select="service"
                            data-search-url="{{ route('elabel.dynamic.catalog.search') }}"
                            data-unit-id="{{ $unit->id }}"
                            data-status-target="serviceItemSearchStatus"
                            placeholder="Ketik nomor register, nomor, atau nama dokumen..."
                            required
                            @error('archive_item_id') aria-invalid="true" aria-describedby="err-service-item serviceItemSearchStatus" @else aria-describedby="serviceItemSearchStatus" @enderror>
                        <option value="">-- Cari dan Pilih Dokumen --</option>
                        @if(!empty($selectedItem))
                            <option value="{{ $selectedItem->id }}"
                                    data-id="{{ $selectedItem->id }}"
                                    data-register-no="{{ $selectedItem->register_no }}"
                                    data-nomor-dokumen="{{ $selectedItem->nomor_dokumen }}"
                                    data-nama-dokumen="{{ $selectedItem->nama_dokumen }}"
                                    data-medium="{{ $selectedItem->medium }}"
                                    selected>
                                {{ $selectedItem->register_no }} — {{ $selectedItem->nama_dokumen }} ({{ ucfirst($selectedItem->medium) }})
                            </option>
                        @endif
                    </select>
                    <div id="serviceItemSearchStatus" class="form-text small text-secondary" aria-live="polite">Ketik untuk mencari dokumen aktif pada unit ini.</div>
                    @if(empty($selectedItem))
                        <noscript>
                            <div class="alert alert-info border-0 bg-info-subtle text-info-emphasis small py-2 mt-2 mb-0" data-nojs-catalog-hint="1">
                                Pencarian dokumen otomatis memerlukan JavaScript. Tanpa JavaScript, buka
                                <a href="{{ route('elabel.dynamic.catalog.index') }}" class="fw-semibold text-decoration-underline">Katalog Arsip</a>,
                                buka halaman detail dokumen, lalu pilih <strong>Ajukan Layanan</strong>.
                            </div>
                        </noscript>
                    @endif
                    @error('archive_item_id')
                        <div id="err-service-item" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-2">
                    <label for="serviceJenisLayanan" class="form-label small fw-semibold">Jenis Layanan <span class="text-danger">*</span></label>
                    <select id="serviceJenisLayanan" name="jenis_layanan" class="form-select form-select-sm @error('jenis_layanan') is-invalid @enderror" required aria-describedby="help-service-jenis @error('jenis_layanan') err-service-jenis @enderror" @error('jenis_layanan') aria-invalid="true" @enderror>
                        <option value="pinjam_fisik" @selected($oldJenis === 'pinjam_fisik') @disabled($isSelectedElectronic)>Pinjam Fisik</option>
                        <option value="scan_digital" @selected($oldJenis === 'scan_digital')>Permintaan Scan Digital</option>
                    </select>
                    @error('jenis_layanan')
                        <div id="err-service-jenis" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                    <div id="help-service-jenis" class="form-text {{ $isSelectedElectronic ? '' : 'd-none' }} text-warning-emphasis">
                        Dokumen elektronik hanya mendukung Permintaan Scan Digital.
                    </div>
                </div>
                <div class="mb-2">
                    <label for="serviceRequesterName" class="form-label small fw-semibold">Nama Pemohon</label>
                    <input id="serviceRequesterName" type="text" name="requester_name" class="form-control form-control-sm @error('requester_name') is-invalid @enderror" value="{{ old('requester_name', auth()->user()?->name) }}" maxlength="150" @error('requester_name') aria-invalid="true" aria-describedby="err-service-requester" @enderror>
                    @error('requester_name')
                        <div id="err-service-requester" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div id="serviceDueOnGroup" class="mb-2 {{ $isSelectedElectronic ? 'd-none' : '' }}">
                    <label for="serviceDueOn" class="form-label small fw-semibold">Tenggat Pengembalian (hanya untuk Pinjam Fisik)</label>
                    <input id="serviceDueOn" type="date" name="due_on" class="form-control form-control-sm @error('due_on') is-invalid @enderror" value="{{ $isSelectedElectronic ? '' : old('due_on') }}" @disabled($isSelectedElectronic) @error('due_on') aria-invalid="true" aria-describedby="err-service-due" @enderror>
                    @if(! $isSelectedElectronic)
                        <div class="form-text small text-secondary">Hanya berlaku untuk Pinjam Fisik; jika Anda memilih Permintaan Scan Digital, tenggat diabaikan oleh server.</div>
                    @endif
                    @error('due_on')
                        <div id="err-service-due" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <div class="mb-3">
                    <label for="serviceKeperluan" class="form-label small fw-semibold">Keperluan <span class="text-danger">*</span></label>
                    <textarea id="serviceKeperluan" name="keperluan" rows="2" class="form-control form-control-sm @error('keperluan') is-invalid @enderror" required maxlength="1000" placeholder="Contoh: Verifikasi data untuk audit triwulan I" @error('keperluan') aria-invalid="true" aria-describedby="err-service-keperluan" @enderror>{{ old('keperluan') }}</textarea>
                    @error('keperluan')
                        <div id="err-service-keperluan" class="invalid-feedback">{{ $message }}</div>
                    @enderror
                </div>
                <button type="submit" id="serviceSubmitBtn" class="btn btn-primary btn-sm arsip-touch-btn">Ajukan Layanan</button>

                <details class="arsip-help-details mt-3">
                    <summary class="small fw-semibold text-secondary">
                        <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Panduan singkat layanan</span>
                    </summary>
                    <ul class="small text-secondary mb-0 ps-3 mt-2">
                        <li><strong>Pinjam Fisik:</strong> dokumen keluar sementara dari box dan wajib dicatat kembali di halaman <em>Pengembalian</em>. Satu dokumen tidak dapat dipinjam fisik ganda secara bersamaan.</li>
                        <li><strong>Permintaan Scan Digital:</strong> tanpa pengembalian fisik dan menjadi satu-satunya pilihan untuk dokumen elektronik.</li>
                        <li><strong>Setelah disimpan:</strong> permohonan masuk ke <em>Antrean Menunggu</em> untuk disetujui, diselesaikan, atau ditolak oleh petugas berhak.</li>
                    </ul>
                </details>
            </form>
        </div>

        <div class="col-12 col-lg-8">
            <form method="GET" action="{{ route('elabel.dynamic.services.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <div class="d-flex flex-wrap gap-1 mb-2 pb-2 border-bottom">
                    <a href="{{ route('elabel.dynamic.services.index', ['status' => 'pending']) }}"
                       class="btn btn-sm {{ ($statusFilter === 'pending' && $jenisFilter === '' && ! $overdueFilter) ? 'btn-primary' : 'btn-outline-secondary' }}">
                        Antrean Persetujuan
                    </a>
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending']) }}"
                       class="btn btn-sm {{ ($jenisFilter === 'pinjam_fisik' && $statusFilter === 'pending') ? 'btn-primary' : 'btn-outline-secondary' }}">
                        Pinjam Menunggu
                    </a>
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'scan_digital', 'status' => 'pending']) }}"
                       class="btn btn-sm {{ ($jenisFilter === 'scan_digital' && $statusFilter === 'pending') ? 'btn-primary' : 'btn-outline-secondary' }}">
                        Scan Menunggu
                    </a>
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']) }}"
                       class="btn btn-sm {{ ($jenisFilter === 'pinjam_fisik' && $statusFilter === 'approved' && ! $overdueFilter) ? 'btn-primary' : 'btn-outline-secondary' }}">
                        Sedang Dipinjam
                    </a>
                    <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved', 'overdue' => 1]) }}"
                       class="btn btn-sm {{ $overdueFilter ? 'btn-danger' : 'btn-outline-danger' }}">
                        Terlambat
                    </a>
                    <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-sm btn-outline-primary">
                        <i class="bi bi-box-arrow-in-left me-1" aria-hidden="true"></i>Terima Kembali Fisik
                    </a>
                </div>
                <div class="row g-2 align-items-end">
                    <div class="col-12 col-sm-5">
                        <label for="filterServiceJenis" class="form-label small fw-semibold mb-1">Filter Jenis Layanan</label>
                        <select id="filterServiceJenis" name="jenis_layanan" class="form-select form-select-sm">
                            <option value="">Semua Jenis Layanan</option>
                            <option value="pinjam_fisik" @selected($jenisFilter === 'pinjam_fisik')>Pinjam Fisik</option>
                            <option value="scan_digital" @selected($jenisFilter === 'scan_digital')>Permintaan Scan Digital</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-4">
                        <label for="filterServiceStatus" class="form-label small fw-semibold mb-1">Filter Status</label>
                        <select id="filterServiceStatus" name="status" class="form-select form-select-sm">
                            <option value="">Semua Status</option>
                            <option value="pending" @selected($statusFilter === 'pending')>Menunggu Persetujuan</option>
                            <option value="approved" @selected($statusFilter === 'approved')>Disetujui</option>
                            <option value="rejected" @selected($statusFilter === 'rejected')>Ditolak</option>
                            <option value="returned" @selected($statusFilter === 'returned')>Dikembalikan</option>
                        </select>
                    </div>
                    <div class="col-12 col-sm-3 d-flex gap-2">
                        <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                        @if($hasActiveFilters)
                            <a href="{{ route('elabel.dynamic.services.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                        @endif
                    </div>
                </div>
                @if($overdueFilter)
                    <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mt-2 pt-2 border-top small">
                        <span>
                            <span class="badge bg-danger me-1">Filter Aktif</span>
                            Hanya menampilkan pinjaman fisik aktif yang melewati jatuh tempo (WITA).
                        </span>
                        <a href="{{ route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'approved']) }}" class="text-decoration-none fw-semibold">
                            Hapus filter terlambat
                        </a>
                    </div>
                @endif
            </form>

            <div class="card border-0 shadow-sm rounded-4 arsip-adaptive-panel" data-adaptive-panel="services">
                <div class="table-responsive arsip-panel-table">
                    <table class="table table-hover align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th class="ps-3">Dokumen &amp; Keperluan</th>
                                <th>Pemohon</th>
                                <th>Jenis Layanan</th>
                                <th>Tenggat</th>
                                <th>Status</th>
                                <th class="text-end pe-3">Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse($loans as $loan)
                                @php
                                    $isScan = $loan->jenis_layanan === 'scan_digital';
                                    $jenisLabel = $serviceTypeLabels[$loan->jenis_layanan] ?? $loan->jenis_layanan;
                                    $statusInfo = $statusLabels[$loan->status_persetujuan] ?? ['label' => strtoupper($loan->status_persetujuan), 'class' => 'bg-primary-subtle text-primary'];
                                    $dueFormatted = $isScan ? 'Tidak berlaku (scan)' : ($loan->due_on?->format('d/m/Y') ?? 'Tanpa tenggat');
                                    $canDecide = $loan->item && (auth()->user()?->can('loan', $loan->item) ?? false);
                                    $approveLabel = $isScan ? 'Selesaikan Scan' : 'Setujui Pinjam';
                                @endphp
                                <tr>
                                    <td class="ps-3 small arsip-break-anywhere">
                                        <div class="fw-semibold text-navy">
                                            <span class="font-monospace">{{ $loan->item?->register_no ?: '-' }}</span> — {{ $loan->item?->nama_dokumen ?? '-' }}
                                        </div>
                                        @if(!empty($loan->keperluan))
                                            <div class="text-secondary mt-1">{{ $loan->keperluan }}</div>
                                        @endif
                                        @if(!empty($loan->catatan_admin))
                                            <div class="text-muted mt-1"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Catatan: {{ $loan->catatan_admin }}</div>
                                        @endif
                                    </td>
                                    <td class="small">{{ $loan->requester_name }}</td>
                                    <td><span class="badge bg-light text-dark border">{{ $jenisLabel }}</span></td>
                                    <td class="small text-nowrap">
                                        <span class="{{ $isScan ? 'text-secondary' : '' }}">{{ $dueFormatted }}</span>
                                        @if($loan->isOverdue())
                                            <span class="badge bg-danger ms-1">Terlambat</span>
                                        @endif
                                    </td>
                                    <td><span class="badge {{ $statusInfo['class'] }}">{{ $statusInfo['label'] }}</span></td>
                                    <td class="text-end pe-3 text-nowrap">
                                        @include('elabel.dynamic.operations.partials.loan-decision-controls', [
                                            'loan' => $loan,
                                            'unit' => $unit,
                                            'canDecide' => $canDecide,
                                            'jenisLabel' => $jenisLabel,
                                            'dueFormatted' => $dueFormatted,
                                            'isCard' => false,
                                        ])
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-secondary py-4">Belum ada data layanan arsip yang sesuai filter.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <div class="arsip-panel-cards p-3 flex-column gap-2" data-mobile-list="services">
                    @forelse($loans as $loan)
                        @php
                            $isScanMobile = $loan->jenis_layanan === 'scan_digital';
                            $jenisLabel = $serviceTypeLabels[$loan->jenis_layanan] ?? $loan->jenis_layanan;
                            $statusInfo = $statusLabels[$loan->status_persetujuan] ?? ['label' => strtoupper($loan->status_persetujuan), 'class' => 'bg-primary-subtle text-primary'];
                            $dueFormatted = $isScanMobile ? 'Tidak berlaku (scan)' : ($loan->due_on?->format('d/m/Y') ?? 'Tanpa tenggat');
                            $canDecideMobile = $loan->item && (auth()->user()?->can('loan', $loan->item) ?? false);
                            $approveLabelMobile = $isScanMobile ? 'Selesaikan Scan' : 'Setujui Pinjam';
                        @endphp
                        <div class="arsip-card-item small">
                            <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                                <span class="font-monospace fw-bold text-navy arsip-break-anywhere">{{ $loan->item?->register_no ?: '-' }}</span>
                                <span class="badge {{ $statusInfo['class'] }} flex-shrink-0">{{ $statusInfo['label'] }}</span>
                            </div>
                            <div class="fw-semibold text-navy arsip-break-anywhere mb-1">{{ $loan->item?->nama_dokumen ?? '-' }}</div>
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2 text-secondary">
                                <span class="badge bg-light text-dark border">{{ $jenisLabel }}</span>
                                <span>Pemohon: {{ $loan->requester_name }}</span>
                                <span>Tenggat: {{ $dueFormatted }}</span>
                                @if($loan->isOverdue())
                                    <span class="badge bg-danger">Terlambat</span>
                                @endif
                            </div>
                            @if(!empty($loan->keperluan))
                                <div class="text-secondary arsip-break-anywhere mb-1">{{ $loan->keperluan }}</div>
                            @endif
                            @if(!empty($loan->catatan_admin))
                                <div class="text-muted arsip-break-anywhere mb-2"><i class="bi bi-chat-left-text me-1" aria-hidden="true"></i>Catatan: {{ $loan->catatan_admin }}</div>
                            @endif
                            @include('elabel.dynamic.operations.partials.loan-decision-controls', [
                                'loan' => $loan,
                                'unit' => $unit,
                                'canDecide' => $canDecideMobile,
                                'jenisLabel' => $jenisLabel,
                                'dueFormatted' => $dueFormatted,
                                'isCard' => true,
                            ])
                        </div>
                    @empty
                        <div class="text-center text-secondary py-3">Belum ada data layanan arsip yang sesuai filter.</div>
                    @endforelse
                </div>

                @if($loans->hasPages())
                    <div class="card-footer bg-white border-0">{{ $loans->links() }}</div>
                @endif
            </div>
        </div>
    </div>
</div>

{{-- Modal Konfirmasi Keputusan Layanan (Tunggal / Reusable) --}}
<div class="modal fade" id="modalLoanDecision" tabindex="-1" aria-labelledby="modalLoanDecisionTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form id="loanDecisionForm" method="POST" action="" class="modal-content border-0 shadow rounded-4">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold" id="modalLoanDecisionTitle">Konfirmasi Keputusan Layanan</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <p id="loanDecisionIntro" class="small text-secondary mb-3"></p>
                <div class="bg-body-tertiary border rounded-3 p-3 small mb-3">
                    <div class="mb-1"><span class="text-secondary">Nomor Register:</span> <strong class="font-monospace" id="decRegister">-</strong></div>
                    <div class="mb-1"><span class="text-secondary">Nama Dokumen:</span> <strong id="decDocName">-</strong></div>
                    <div class="mb-1"><span class="text-secondary">Pemohon:</span> <span id="decRequester">-</span></div>
                    <div class="mb-1"><span class="text-secondary">Jenis Layanan:</span> <span id="decServiceType">-</span></div>
                    <div class="mb-1"><span class="text-secondary">Tenggat:</span> <span id="decDue">-</span></div>
                    <div class="mb-0"><span class="text-secondary">Keperluan:</span> <span id="decPurpose">-</span></div>
                </div>
                <div>
                    <label for="loanDecisionNote" class="form-label small fw-semibold">Catatan Admin (opsional, maks. 1.000 karakter)</label>
                    <textarea id="loanDecisionNote" name="catatan_admin" rows="3" maxlength="1000" class="form-control form-control-sm" placeholder="Tambahkan catatan persetujuan atau alasan penolakan..."></textarea>
                </div>
            </div>
            <div class="modal-footer border-0 pt-0">
                <button id="loanDecisionCancelBtn" type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                <button id="loanDecisionSubmitBtn" type="submit" class="btn btn-success btn-sm">Ya, Setujui</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    // 1. Aturan form ajukan layanan: cegah Pinjam Fisik untuk dokumen elektronik & sembunyikan tenggat pada scan digital
    const itemSelect = document.getElementById('serviceArchiveItem');
    const jenisSelect = document.getElementById('serviceJenisLayanan');
    const jenisHelp = document.getElementById('help-service-jenis');
    const dueGroup = document.getElementById('serviceDueOnGroup');
    const dueInput = document.getElementById('serviceDueOn');
    let selectedMedium = itemSelect && itemSelect.selectedIndex >= 0 && itemSelect.options[itemSelect.selectedIndex]
        ? (itemSelect.options[itemSelect.selectedIndex].dataset.medium || '')
        : '';

    const syncServiceForm = function () {
        if (!jenisSelect) return;
        const selectedItemOpt = itemSelect && itemSelect.selectedIndex >= 0 ? itemSelect.options[itemSelect.selectedIndex] : null;
        const medium = selectedMedium || (selectedItemOpt ? (selectedItemOpt.dataset.medium || '') : '');
        const isElektronik = medium === 'elektronik';
        const physicalOpt = jenisSelect.querySelector('option[value="pinjam_fisik"]');

        if (physicalOpt) {
            physicalOpt.disabled = isElektronik;
        }
        if (isElektronik && jenisSelect.value === 'pinjam_fisik') {
            jenisSelect.value = 'scan_digital';
        }
        if (jenisHelp) {
            jenisHelp.classList.toggle('d-none', !isElektronik);
        }

        const isScan = jenisSelect.value === 'scan_digital';
        if (dueGroup) dueGroup.classList.toggle('d-none', isScan);
        if (dueInput) {
            dueInput.disabled = isScan;
            if (isScan) dueInput.value = '';
        }
    };

    const svcTahunFilter = document.getElementById('serviceSearchTahun');
    const svcBoxFilter = document.getElementById('serviceSearchBox');
    const svcFilterBadge = document.getElementById('serviceSearchFilterBadge');
    const svcFilterReset = document.getElementById('serviceSearchFilterReset');

    const syncSvcFilterBadge = function () {
        if (!svcFilterBadge) return;
        const count = (svcTahunFilter && svcTahunFilter.value.trim() !== '' ? 1 : 0)
            + (svcBoxFilter && svcBoxFilter.value !== '' ? 1 : 0);
        svcFilterBadge.textContent = count + ' aktif';
        svcFilterBadge.classList.toggle('d-none', count === 0);
    };

    let svcRemoteTs = null;
    if (itemSelect && typeof window.initArchiveRemoteSelect === 'function') {
        svcRemoteTs = window.initArchiveRemoteSelect(itemSelect, {
            getExtraParams: function () {
                return {
                    tahun: svcTahunFilter ? svcTahunFilter.value.trim() : '',
                    box_id: svcBoxFilter ? svcBoxFilter.value : '',
                };
            },
            onSelect: function (item) {
                selectedMedium = item ? (item.medium || '') : '';
                syncServiceForm();
            },
        });
    }

    const onSvcFilterChanged = function () {
        syncSvcFilterBadge();
        if (svcRemoteTs && typeof svcRemoteTs.reloadArchiveSearch === 'function') {
            svcRemoteTs.reloadArchiveSearch();
        }
    };
    if (svcTahunFilter) svcTahunFilter.addEventListener('change', onSvcFilterChanged);
    if (svcBoxFilter) svcBoxFilter.addEventListener('change', onSvcFilterChanged);
    if (svcFilterReset) {
        svcFilterReset.addEventListener('click', function () {
            if (svcTahunFilter) svcTahunFilter.value = '';
            if (svcBoxFilter) svcBoxFilter.value = '';
            onSvcFilterChanged();
        });
    }
    syncSvcFilterBadge();
    if (itemSelect) {
        itemSelect.addEventListener('change', function () {
            const opt = itemSelect.selectedIndex >= 0 ? itemSelect.options[itemSelect.selectedIndex] : null;
            selectedMedium = opt ? (opt.dataset.medium || '') : '';
            syncServiceForm();
        });
    }
    if (jenisSelect) jenisSelect.addEventListener('change', syncServiceForm);
    syncServiceForm();

    // Penjagaan klik ganda pada formulir ajukan layanan
    const serviceReqForm = document.getElementById('archiveServiceRequestForm');
    const serviceSubmitBtn = document.getElementById('serviceSubmitBtn');
    let isSubmittingServiceReq = false;
    if (serviceReqForm) {
        serviceReqForm.addEventListener('submit', function (e) {
            if (isSubmittingServiceReq) {
                e.preventDefault();
                return;
            }
            isSubmittingServiceReq = true;
            if (serviceSubmitBtn) {
                serviceSubmitBtn.disabled = true;
                serviceSubmitBtn.textContent = 'Mengirim...';
            }
        });
    }

    // 2. Modal konfirmasi keputusan Setujui Pinjam / Selesaikan Scan / Tolak
    // Tampilkan grup tombol modal hanya saat JavaScript aktif (saat JS mati tetap d-none)
    document.querySelectorAll('.js-loan-decision-js-group').forEach(function (group) {
        group.classList.remove('d-none');
    });

    const modalEl = document.getElementById('modalLoanDecision');
    const decisionForm = document.getElementById('loanDecisionForm');
    const titleEl = document.getElementById('modalLoanDecisionTitle');
    const introEl = document.getElementById('loanDecisionIntro');
    const noteEl = document.getElementById('loanDecisionNote');
    const cancelBtn = document.getElementById('loanDecisionCancelBtn');
    const submitBtn = document.getElementById('loanDecisionSubmitBtn');
    let lastTriggerBtn = null;
    let isSubmittingDecision = false;

    if (modalEl && decisionForm) {
        document.querySelectorAll('.js-loan-decision-btn').forEach(function (btn) {
            btn.addEventListener('click', function () {
                lastTriggerBtn = btn;
                isSubmittingDecision = false;
                if (submitBtn) submitBtn.disabled = false;

                const isApprove = btn.dataset.decision === 'approve';
                const isScanService = btn.dataset.serviceCode === 'scan_digital';
                decisionForm.setAttribute('action', btn.dataset.action || '');
                if (noteEl) noteEl.value = '';

                document.getElementById('decRegister').textContent = btn.dataset.register || '-';
                document.getElementById('decDocName').textContent = btn.dataset.docName || '-';
                document.getElementById('decRequester').textContent = btn.dataset.requester || '-';
                document.getElementById('decServiceType').textContent = btn.dataset.serviceType || '-';
                document.getElementById('decDue').textContent = btn.dataset.due || '-';
                document.getElementById('decPurpose').textContent = btn.dataset.purpose || '-';

                if (titleEl) {
                    titleEl.textContent = !isApprove
                        ? 'Konfirmasi Penolakan Layanan'
                        : (isScanService ? 'Konfirmasi Selesaikan Permintaan Scan' : 'Konfirmasi Persetujuan Pinjam Fisik');
                }
                if (introEl) {
                    introEl.textContent = !isApprove
                        ? 'Permohonan ini akan ditolak dan tidak dapat diproses ulang. Tambahkan catatan alasan bila perlu.'
                        : (isScanService
                            ? 'Permintaan scan digital ini akan ditandai disetujui/selesai tanpa memerlukan proses pengembalian fisik.'
                            : 'Pinjaman fisik ini akan menjadi aktif. Setelah dokumen selesai digunakan, catat pengembaliannya pada halaman Pengembalian.');
                }
                if (submitBtn) {
                    submitBtn.className = isApprove ? 'btn btn-success btn-sm' : 'btn btn-danger btn-sm';
                    submitBtn.textContent = !isApprove
                        ? 'Ya, Tolak Permohonan'
                        : (isScanService ? 'Ya, Selesaikan Scan' : 'Ya, Setujui Pinjam Fisik');
                }

                const bsModal = bootstrap.Modal.getOrCreateInstance(modalEl);
                bsModal.show();
            });
        });

        modalEl.addEventListener('shown.bs.modal', function () {
            if (cancelBtn) cancelBtn.focus();
        });

        modalEl.addEventListener('hidden.bs.modal', function () {
            if (lastTriggerBtn && typeof lastTriggerBtn.focus === 'function') {
                lastTriggerBtn.focus();
            }
        });

        decisionForm.addEventListener('submit', function (e) {
            if (isSubmittingDecision) {
                e.preventDefault();
                return;
            }
            isSubmittingDecision = true;
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Memproses...';
            }
        });
    }
});
</script>
@endsection
