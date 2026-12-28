@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="mb-2">
        <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-hdd-stack-fill me-2 text-primary" aria-hidden="true"></i>Konfigurasi Penyimpanan</h4>
        @unless($unitHeaderShown)
            <p class="text-secondary small mb-0 mt-1">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
        @endunless
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'settings'])

    <form method="POST" action="{{ route('elabel.dynamic.storage-settings.update') }}" class="card border-0 shadow-sm rounded-4 p-4" style="max-width: 640px;">
        @csrf
        @method('PUT')
        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">

        <div class="mb-3">
            <label class="form-label small fw-semibold">Kapasitas Bawaan Box</label>
            <input type="number" name="capacity_default" class="form-control" value="{{ old('capacity_default', $setting->capacity_default) }}" min="1" max="5000" required>
        </div>

        <div class="mb-3">
            <label class="form-label small fw-semibold">Format Label</label>
            <select name="label_format" class="form-select" required>
                @foreach(\App\Services\Elabel\Dynamic\ArchiveStorageService::ALLOWED_LABEL_FORMATS as $fmt)
                    <option value="{{ $fmt }}" @selected(old('label_format', $setting->label_format) === $fmt)>{{ strtoupper($fmt) }}</option>
                @endforeach
            </select>
        </div>

        <div class="mb-4">
            <label class="form-label small fw-semibold">Batas Maksimal Unggahan (byte)</label>
            <input type="number" name="max_upload_bytes" class="form-control font-monospace" value="{{ old('max_upload_bytes', $setting->max_upload_bytes) }}" min="1024" max="{{ $systemMaxUploadBytes }}" required>
            <div class="form-text">Batas maksimal sistem: {{ number_format($systemMaxUploadBytes) }} byte.</div>
        </div>

        <button type="submit" class="btn btn-primary btn-sm">Simpan Konfigurasi</button>
    </form>
</div>
@endsection
