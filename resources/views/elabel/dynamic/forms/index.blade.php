@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-sliders2-vertical me-2 text-primary"></i>Form Builder Berversi</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>. Menerbitkan versi baru tidak mengubah data dokumen pada versi lama.</p>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Kode</th>
                        <th>Jenis Arsip</th>
                        <th>Versi Terkini</th>
                        <th>Jumlah Kolom</th>
                        <th>Riwayat Versi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($types as $type)
                        <tr>
                            <td class="ps-3 font-monospace fw-semibold">{{ $type->kode }}</td>
                            <td class="fw-semibold text-navy">{{ $type->nama }}</td>
                            <td><span class="badge bg-primary-subtle text-primary">v{{ $type->latestVersion?->version ?? 1 }}</span></td>
                            <td>{{ count($type->latestVersion?->schema_fields ?? ($type->schema_fields ?? [])) }} kolom</td>
                            <td>{{ $type->versions->count() }} versi terbit</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="text-center text-secondary py-4">Belum ada jenis arsip pada unit ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection
