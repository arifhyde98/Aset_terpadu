@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
        <div>
            <h4 class="fw-bold text-navy mb-1"><i class="bi bi-tags-fill me-2 text-primary"></i>Kategori Dinamis</h4>
            <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        </div>
    </div>

    <div class="row g-3">
        @forelse($types as $type)
            <div class="col-12 col-md-6 col-xl-4">
                <div class="card border-0 shadow-sm rounded-4 hover-elevate h-100">
                    <div class="card-body p-3">
                        <div class="d-flex justify-content-between align-items-start mb-2">
                            <span class="badge bg-primary-subtle text-primary font-monospace">{{ $type->kode }}</span>
                            <span class="badge bg-light text-dark border">v{{ $type->latestVersion?->version ?? 1 }}</span>
                        </div>
                        <h6 class="fw-bold text-navy mb-1">
                            <i class="bi {{ $type->icon ?: 'bi-folder2' }} me-1 text-primary"></i>{{ $type->nama }}
                        </h6>
                        <p class="small text-secondary mb-3">{{ $type->deskripsi ?: 'Jenis arsip dinamis unit.' }}</p>
                        <div class="d-flex justify-content-between align-items-center small text-muted">
                            <span>{{ $type->items_count }} dokumen · {{ $type->boxes_count }} box</span>
                            @if(in_array(auth()->user()->role->value, ['superadmin', 'admin'], true))
                                <a href="{{ route('elabel.dynamic.items.index', ['type_id' => $type->id]) }}" class="btn btn-sm btn-outline-primary">Buka Katalog</a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
        @empty
            <div class="col-12">
                <div class="card border-0 shadow-sm rounded-4">
                    <div class="card-body p-4 text-center text-secondary">
                        Belum ada kategori dinamis aktif pada unit ini.
                    </div>
                </div>
            </div>
        @endforelse
    </div>
</div>
@endsection
