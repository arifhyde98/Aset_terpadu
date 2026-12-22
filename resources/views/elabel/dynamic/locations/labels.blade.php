@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-upc-scan me-2 text-primary"></i>Cetak Label Box</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> (QR hanya memuat rujukan terlindungi, tanpa isi dokumen).</p>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Nomor Box</th>
                        <th>Jenis Arsip</th>
                        <th>Lokasi Fisik</th>
                        <th>Isi / Kapasitas</th>
                        <th class="text-end pe-3">Label</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($boxes as $box)
                        <tr>
                            <td class="ps-3 font-monospace fw-semibold">{{ $box->nomor_box }}</td>
                            <td>{{ $box->archiveType?->nama ?? '-' }}</td>
                            <td>
                                @if($box->rack)
                                    {{ $box->rack->room?->kode }} / {{ $box->rack->kode }} / Tingkat {{ $box->shelf_no ?? '-' }}
                                @else
                                    {{ $box->lokasi_rak ?: '-' }}
                                @endif
                            </td>
                            <td>{{ $box->items_count }} / {{ $box->kapasitas_maksimal }}</td>
                            <td class="text-end pe-3">
                                @if(in_array(auth()->user()->role->value, ['superadmin', 'admin'], true))
                                    <a href="{{ route('elabel.dynamic.boxes.label', $box->id) }}" target="_blank" class="btn btn-sm btn-outline-primary">
                                        <i class="bi bi-printer me-1"></i>Cetak
                                    </a>
                                @else
                                    <span class="badge bg-light text-dark border font-monospace">{{ $box->barcode_code ?: $box->nomor_box }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada box pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
