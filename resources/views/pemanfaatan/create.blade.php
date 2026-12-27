@extends('layouts.app')

@section('title', 'Tambah Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-plus-circle me-2"></i>Tambah Data Pemanfaatan BMD</h4>
            <p class="text-muted small mb-0">Input usulan atau perjanjian Pemanfaatan BMD baru sesuai Permendagri 19/2016 jo. 7/2024</p>
        </div>
        <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-arrow-left me-1"></i> Kembali
        </a>
    </div>

    <form method="POST" action="{{ route('pemanfaatan.store') }}">
        @csrf
        @include('pemanfaatan._form')
    </form>
</div>
@endsection
