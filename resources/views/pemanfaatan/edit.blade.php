@extends('layouts.app')

@section('title', 'Edit Pemanfaatan BMD - ' . $pemanfaatan->kode_pemanfaatan)

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-pencil-square me-2"></i>Edit Pemanfaatan BMD</h4>
            <p class="text-muted small mb-0 font-monospace">{{ $pemanfaatan->kode_pemanfaatan }} &mdash; {{ $pemanfaatan->judul_peruntukan }}</p>
        </div>
        <a href="{{ route('pemanfaatan.show', $pemanfaatan) }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali ke Detail
        </a>
    </div>

    <form method="POST" action="{{ route('pemanfaatan.update', $pemanfaatan) }}">
        @csrf
        @method('PUT')
        @include('pemanfaatan._form')
    </form>
</div>
@endsection
