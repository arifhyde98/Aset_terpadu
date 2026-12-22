@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1">{{ $item->nama_dokumen }}</h4>
            <p class="text-secondary small mb-0 font-monospace">
                {{ $item->register_no }} · {{ $item->nomor_dokumen }} · Bentuk: {{ ucfirst($item->medium) }} · Akses: {{ strtoupper($item->access_level) }}
            </p>
        </div>
        <a href="{{ route('elabel.dynamic.catalog.index') }}" class="btn btn-light btn-sm">Kembali ke Katalog</a>
    </div>

    <div class="row g-3">
        <div class="col-12 col-lg-7">
            <div class="card border-0 shadow-sm rounded-4 p-3 mb-3">
                <h6 class="fw-bold text-navy mb-3">Metadata Dokumen (Skema v{{ $item->typeVersion?->version ?? 1 }})</h6>
                <dl class="row small mb-0">
                    <dt class="col-sm-4 text-secondary">Jenis Arsip</dt>
                    <dd class="col-sm-8">{{ $item->archiveType?->nama ?? '-' }}</dd>
                    <dt class="col-sm-4 text-secondary">Box / Map</dt>
                    <dd class="col-sm-8 font-monospace">{{ $item->box?->nomor_box ?? 'Elektronik' }} @if($item->folder) / {{ $item->folder->kode }} @endif</dd>
                    <dt class="col-sm-4 text-secondary">Kondisi Digital</dt>
                    <dd class="col-sm-8">{{ strtoupper(str_replace('_', ' ', $digitalCondition)) }}</dd>
                    @foreach(($item->metadata ?? []) as $k => $v)
                        <dt class="col-sm-4 text-secondary">{{ $k }}</dt>
                        <dd class="col-sm-8">{{ is_bool($v) ? ($v ? 'Ya' : 'Tidak') : ($v ?? '-') }}</dd>
                    @endforeach
                </dl>
            </div>
        </div>
        <div class="col-12 col-lg-5">
            <div class="card border-0 shadow-sm rounded-4 p-3">
                <h6 class="fw-bold text-navy mb-3">Riwayat Versi Berkas Privat</h6>
                @forelse($item->primaryVersions as $ver)
                    <div class="d-flex justify-content-between align-items-center border-bottom py-2 small">
                        <div>
                            <span class="badge bg-primary-subtle text-primary me-1">v{{ $ver->version }}</span>
                            <span>{{ $ver->file_title }}</span>
                        </div>
                        @can('download', $item)
                            <a href="{{ route('elabel.dynamic.items.versions.download', [$item, $ver]) }}" class="btn btn-sm btn-outline-primary">Unduh</a>
                        @endcan
                    </div>
                @empty
                    <p class="small text-secondary mb-0">Belum ada berkas digital terverifikasi.</p>
                @endforelse
            </div>
        </div>
    </div>
</div>
@endsection
