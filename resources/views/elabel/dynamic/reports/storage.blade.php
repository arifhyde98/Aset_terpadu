@extends('layouts.app')

@section('content')
<div class="container-fluid py-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1">
                <i class="bi bi-boxes me-2 text-primary"></i>Laporan Penyimpanan &amp; Stock Opname
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> · Diperbarui: {{ $report['printed_at_wita'] }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalReportGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ route('elabel.dynamic.reports.storage.export', array_merge($filters, ['format' => 'csv'])) }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-filetype-csv me-1"></i>Unduh CSV
            </a>
            <a href="{{ route('elabel.dynamic.reports.storage.export', array_merge($filters, ['format' => 'xlsx'])) }}" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Unduh Excel
            </a>
            <a href="{{ route('elabel.dynamic.reports.storage.export', array_merge($filters, ['format' => 'pdf'])) }}" target="_blank" class="btn btn-primary btn-sm">
                <i class="bi bi-printer me-1"></i>Cetak PDF
            </a>
        </div>
    </div>

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-info-circle-fill me-1"></i>
        Jumlah dokumen per box dan hasil Stock Opname hanya menghitung dokumen yang berhak Anda lihat sesuai kebijakan privasi dokumen sensitif.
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

    <form method="GET" action="{{ route('elabel.dynamic.reports.storage') }}" class="card border-0 shadow-sm rounded-4 bg-body p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-3">
                <label class="form-label small fw-semibold mb-1">Ruangan</label>
                <select name="room_id" class="form-select form-select-sm">
                    <option value="">Semua Ruangan</option>
                    @foreach($rooms as $rm)
                        <option value="{{ $rm->id }}" @selected((int) ($filters['room_id'] ?? 0) === (int) $rm->id)>{{ $rm->kode }} — {{ $rm->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Rak</label>
                <select name="rack_id" class="form-select form-select-sm">
                    <option value="">Semua Rak</option>
                    @foreach($racks as $rk)
                        <option value="{{ $rk->id }}" @selected((int) ($filters['rack_id'] ?? 0) === (int) $rk->id)>{{ $rk->kode }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                <select name="archive_type_id" class="form-select form-select-sm">
                    <option value="">Semua Jenis</option>
                    @foreach($types as $t)
                        <option value="{{ $t->id }}" @selected((int) ($filters['archive_type_id'] ?? 0) === (int) $t->id)>{{ $t->nama }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label class="form-label small fw-semibold mb-1">Status Box</label>
                <select name="active" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="1" @selected(($filters['active'] ?? '') === '1')>Aktif</option>
                    <option value="0" @selected(($filters['active'] ?? '') === '0')>Nonaktif</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                <a href="{{ route('elabel.dynamic.reports.storage') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
            </div>
        </div>
    </form>

    @php $tot = $report['totals']; @endphp
    <div class="row g-2 mb-3">
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Total Box</div>
                <div class="fs-4 fw-bold">{{ $tot['total_boxes'] }}</div>
                <div class="text-body-secondary" style="font-size: 0.75rem;">Aktif: {{ $tot['active_boxes'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Total Kapasitas</div>
                <div class="fs-4 fw-bold text-primary">{{ $tot['total_capacity'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Dokumen Terlihat</div>
                <div class="fs-4 fw-bold text-success">{{ $tot['visible_items_total'] }}</div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="card border-0 shadow-sm rounded-4 bg-body p-3">
                <div class="text-body-secondary small">Box Berselisih (SO)</div>
                <div class="fs-4 fw-bold text-warning">{{ $tot['boxes_with_discrepancy'] }}</div>
            </div>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-body p-0">
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Nomor Box</th>
                            <th>Jenis Arsip</th>
                            <th>Lokasi</th>
                            <th>Kapasitas</th>
                            <th>Dokumen Terlihat</th>
                            <th>Stock Opname Terakhir</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($report['rows'] as $r)
                            <tr>
                                <td class="font-monospace fw-semibold">{{ $r['nomor_box'] }}</td>
                                <td>{{ $r['jenis_arsip'] }}</td>
                                <td>{{ $r['lokasi'] }}</td>
                                <td>{{ $r['kapasitas_maksimal'] }} <span class="badge bg-body-secondary text-body">{{ $r['status_kapasitas'] }}</span></td>
                                <td class="fw-bold">{{ $r['visible_items_count'] }}</td>
                                <td>
                                    @if($r['last_inventory'])
                                        <span class="font-monospace">{{ $r['last_inventory']['kode'] }}</span>
                                        ({{ $r['last_inventory']['state'] }}, Selisih: {{ $r['last_inventory']['discrepancy_count'] }})
                                    @else
                                        <span class="text-body-secondary">Belum pernah</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="6" class="text-center text-body-secondary py-4">Tidak ada box yang sesuai filter.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="d-lg-none p-3 d-flex flex-column gap-2">
                @forelse($report['rows'] as $r)
                    <div class="border rounded-3 p-3 bg-body-tertiary small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="font-monospace fw-bold">{{ $r['nomor_box'] }}</span>
                            <span class="badge bg-body text-body border">{{ $r['status_kapasitas'] }}</span>
                        </div>
                        <div class="text-body-secondary">{{ $r['jenis_arsip'] }} · {{ $r['lokasi'] }}</div>
                        <div class="mt-1">Terlihat: <strong>{{ $r['visible_items_count'] }}</strong> / {{ $r['kapasitas_maksimal'] }}</div>
                    </div>
                @empty
                    <div class="text-center text-body-secondary py-3">Tidak ada box yang sesuai filter.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

@include('elabel.dynamic.reports._guide-modal')
@endsection
