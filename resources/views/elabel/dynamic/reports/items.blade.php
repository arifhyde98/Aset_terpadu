@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1">
                <i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Rekapitulasi Arsip Bidang
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> · Diperbarui: {{ $report['printed_at_wita'] }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalReportGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ route('elabel.dynamic.reports.items.export', array_merge($filters, ['format' => 'csv'])) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-filetype-csv me-1"></i>Unduh CSV
            </a>
            <a href="{{ route('elabel.dynamic.reports.items.export', array_merge($filters, ['format' => 'xlsx'])) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
            </a>
            <a href="{{ route('elabel.dynamic.reports.items.export', array_merge($filters, ['format' => 'pdf'])) }}" target="_blank" class="btn btn-primary btn-sm">
                <i class="bi bi-printer me-1"></i>Cetak PDF
            </a>
        </div>
    </div>

    @if(app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isRetentionUnitEnabled($unit->id) && app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class)->isRetentionReady())
        <ul class="nav nav-tabs mb-3">
            <li class="nav-item">
                <a class="nav-link active fw-semibold" aria-current="page" href="{{ route('elabel.dynamic.reports.items') }}">
                    <i class="bi bi-file-earmark-bar-graph me-1"></i>Rekapitulasi Arsip
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link fw-semibold" href="{{ route('elabel.dynamic.retention-reviews.index') }}">
                    <i class="bi bi-list-check me-1"></i>Tinjauan Retensi
                </a>
            </li>
        </ul>
    @endif

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-info-circle-fill me-1"></i>
        Rekapitulasi ini hanya menampilkan dan menghitung dokumen yang berhak Anda lihat sesuai izin akses unit dan dokumen sensitif.
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            {{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            {{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    {{-- Filter Server-Side --}}
    <form method="GET" action="{{ route('elabel.dynamic.reports.items') }}" class="card border-0 shadow-sm rounded-4 bg-body p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select name="archive_type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected((int) ($filters['archive_type_id'] ?? 0) === (int) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Tahun</label>
                <input type="number" name="tahun" value="{{ $filters['tahun'] ?? '' }}" class="form-control form-control-sm" placeholder="2026" min="1900" max="2100">
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Bentuk</label>
                <select name="medium" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="fisik" @selected(($filters['medium'] ?? '') === 'fisik')>Fisik</option>
                    <option value="elektronik" @selected(($filters['medium'] ?? '') === 'elektronik')>Elektronik</option>
                    <option value="keduanya" @selected(($filters['medium'] ?? '') === 'keduanya')>Keduanya</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Siklus</label>
                <select name="lifecycle" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="aktif" @selected(($filters['lifecycle'] ?? '') === 'aktif')>Aktif</option>
                    <option value="inaktif" @selected(($filters['lifecycle'] ?? '') === 'inaktif')>Inaktif</option>
                    <option value="keluar" @selected(($filters['lifecycle'] ?? '') === 'keluar')>Keluar</option>
                </select>
            </div>
            <div class="col-6 col-md-3 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                <a href="{{ route('elabel.dynamic.reports.items') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>

    {{-- Kartu Ringkasan Total --}}
    @php $tot = $report['totals']; @endphp
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Total Dokumen</div>
                <div class="fs-4 fw-bold">{{ $tot['total'] }}</div>
                <div class="text-body-secondary" style="font-size: 0.75rem;">Tersimpan: {{ $tot['tersimpan'] }} · Keluar: {{ $tot['keluar'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Bentuk Dokumen</div>
                <div class="fs-4 fw-bold text-primary">{{ $tot['fisik'] }} <span class="fs-6 fw-normal text-body-secondary">Fisik</span></div>
                <div class="text-body-secondary" style="font-size: 0.75rem;">Elektronik: {{ $tot['elektronik'] }} · Keduanya: {{ $tot['keduanya'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Digital Lengkap</div>
                <div class="fs-4 fw-bold text-success">{{ $tot['digital_lengkap'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Belum Digital</div>
                <div class="fs-4 fw-bold text-warning">{{ $tot['belum_digital'] }}</div>
            </div>
        </div>
    </div>

    {{-- Tabel Desktop & Kartu Mobile --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-body p-0">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>No. Register</th>
                            <th>Jenis Arsip</th>
                            <th>Nomor &amp; Nama Dokumen</th>
                            <th>Tahun</th>
                            <th>Bentuk / Siklus</th>
                            <th>Box / Map</th>
                            <th>Digital</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $item)
                            <tr>
                                <td class="font-monospace fw-semibold">{{ $item->register_no }}</td>
                                <td>{{ $item->archiveType?->nama ?? '-' }}</td>
                                <td>
                                    <div class="fw-semibold">{{ $item->nama_dokumen }}</div>
                                    <div class="text-body-secondary font-monospace">{{ $item->nomor_dokumen }}</div>
                                </td>
                                <td>{{ $item->tahun_dokumen ?? '-' }}</td>
                                <td>{{ $item->medium }} / <span class="badge bg-body-secondary text-body">{{ $item->lifecycle }}</span></td>
                                <td>{{ $item->box?->nomor_box ?? '-' }} {{ $item->folder ? '/ '.$item->folder->kode : '' }}</td>
                                <td>
                                    @if(!empty($item->file_scan_pdf))
                                        <span class="badge bg-success-subtle text-success-emphasis">Lengkap</span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning-emphasis">Belum</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-body-secondary py-4">Tidak ada data arsip yang sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-3 d-flex flex-column gap-2">
                @forelse($report['rows'] as $item)
                    <div class="border rounded-3 p-3 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold">{{ $item->register_no }}</span>
                            <span class="badge {{ !empty($item->file_scan_pdf) ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis' }}">
                                {{ !empty($item->file_scan_pdf) ? 'Digital Lengkap' : 'Belum Digital' }}
                            </span>
                        </div>
                        <div class="fw-semibold">{{ $item->nama_dokumen }}</div>
                        <div class="text-body-secondary">{{ $item->nomor_dokumen }} · {{ $item->tahun_dokumen ?? '-' }} · {{ $item->medium }}</div>
                    </div>
                @empty
                    <div class="text-center text-body-secondary py-3">Tidak ada data arsip yang sesuai filter.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

@include('elabel.dynamic.reports._guide-modal')
@endsection
