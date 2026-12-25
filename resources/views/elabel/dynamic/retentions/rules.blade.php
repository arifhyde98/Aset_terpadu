@extends('layouts.app')

@section('content')
@php
    $canApprove = auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true);
@endphp
<div class="container-fluid py-3 overflow-hidden">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div class="min-w-0">
            <h4 class="fw-bold mb-1">
                <i class="bi bi-calendar-check me-2 text-primary"></i>Aturan Retensi Arsip (JRA)
            </h4>
            <p class="text-body-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalRetentionGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            <a href="{{ route('elabel.dynamic.retention-reviews.index') }}" class="btn btn-primary btn-sm">
                <i class="bi bi-list-check me-1"></i>Tinjauan Retensi
            </a>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3">
        <li class="nav-item">
            <a class="nav-link fw-semibold" href="{{ route('elabel.dynamic.forms.index') }}">
                <i class="bi bi-sliders2-vertical me-1"></i>Form Builder
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link active fw-semibold" aria-current="page" href="{{ route('elabel.dynamic.retention-rules.index') }}">
                <i class="bi bi-calendar-check me-1"></i>Aturan Retensi (JRA)
            </a>
        </li>
    </ul>

    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        <i class="bi bi-info-circle-fill me-1"></i>
        <strong>Simulasi Kebijakan JRA:</strong> Menambah versi aturan baru tidak mengubah versi lama. Hanya aturan yang sudah disahkan oleh Superadmin/Admin yang berlaku saat evaluasi daftar tinjau.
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
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small" role="status">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="row g-3">
        <div class="col-12 col-xl-4">
            <form method="POST" action="{{ route('elabel.dynamic.retention-rules.store') }}" class="card border-0 shadow-sm rounded-4 bg-body p-3">
                @csrf
                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                <h6 class="fw-bold mb-3"><i class="bi bi-plus-circle me-1 text-primary"></i>Tambah Versi Aturan Retensi</h6>
                <div class="d-flex flex-column gap-2">
                    <div>
                        <label class="form-label small fw-semibold mb-1">Jenis Arsip</label>
                        <select name="archive_type_id" class="form-select form-select-sm" required>
                            <option value="">-- Pilih Jenis Arsip --</option>
                            @foreach($types as $t)
                                <option value="{{ $t->id }}" @selected((int) old('archive_type_id') === (int) $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Dasar Hukum / Jadwal Retensi</label>
                        <input type="text" name="basis" value="{{ old('basis') }}" class="form-control form-control-sm" placeholder="Contoh: Simulasi JRA / Pergub No. 12/2025" required>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Pemicu Penghitungan</label>
                        <select name="trigger_event" class="form-select form-select-sm" required>
                            <option value="registered_at" @selected(old('trigger_event') === 'registered_at')>Tanggal Registrasi</option>
                            <option value="tahun_dokumen" @selected(old('trigger_event') === 'tahun_dokumen')>Tahun Dokumen (1 Januari)</option>
                            <option value="exited_at" @selected(old('trigger_event') === 'exited_at')>Tanggal Keluar Arsip</option>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Masa Aktif (Bulan)</label>
                            <input type="number" name="active_months" value="{{ old('active_months', 24) }}" class="form-control form-control-sm" min="0" max="1200" required>
                        </div>
                        <div class="col-6">
                            <label class="form-label small fw-semibold mb-1">Masa Inaktif (Bulan)</label>
                            <input type="number" name="inactive_months" value="{{ old('inactive_months', 36) }}" class="form-control form-control-sm" min="0" max="1200" required>
                        </div>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Disposisi Akhir</label>
                        <select name="final_disposition" class="form-select form-select-sm" required>
                            <option value="permanen" @selected(old('final_disposition') === 'permanen')>Permanen</option>
                            <option value="musnah" @selected(old('final_disposition') === 'musnah')>Usulkan Musnah</option>
                            <option value="dinilai_kembali" @selected(old('final_disposition') === 'dinilai_kembali')>Dinilai Kembali</option>
                        </select>
                    </div>
                    <div>
                        <label class="form-label small fw-semibold mb-1">Catatan (Opsional)</label>
                        <textarea name="notes" rows="2" class="form-control form-control-sm">{{ old('notes') }}</textarea>
                    </div>
                    @if($canApprove)
                        <div class="form-check">
                            <input type="checkbox" name="approve_now" value="1" class="form-check-input" id="approveNowCheck">
                            <label class="form-check-label small" for="approveNowCheck">Langsung sahkan versi aturan ini</label>
                        </div>
                    @endif
                    <button type="submit" class="btn btn-primary btn-sm mt-1">Simpan Versi Aturan</button>
                </div>
            </form>
        </div>

        <div class="col-12 col-xl-8">
            <div class="card border-0 shadow-sm rounded-4 bg-body">
                <div class="card-header bg-transparent border-bottom py-3">
                    <h6 class="fw-bold mb-0">Daftar Versi Aturan Retensi</h6>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive d-none d-lg-block">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Jenis Arsip &amp; Versi</th>
                                    <th>Dasar &amp; Pemicu</th>
                                    <th>Aktif / Inaktif</th>
                                    <th>Disposisi</th>
                                    <th>Pengesahan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($rules as $r)
                                    <tr>
                                        <td>
                                            <div class="fw-semibold">{{ $r->archiveType?->nama ?? '-' }}</div>
                                            <span class="badge bg-body-secondary text-body">v{{ $r->version }}</span>
                                        </td>
                                        <td>
                                            <div class="text-break">{{ $r->basis }}</div>
                                            <div class="text-body-secondary">{{ $r->triggerLabel() }}</div>
                                        </td>
                                        <td>{{ $r->active_months }} bln / {{ $r->inactive_months }} bln</td>
                                        <td>{{ $r->dispositionLabel() }}</td>
                                        <td>
                                            @if($r->isApproved())
                                                <span class="badge bg-success-subtle text-success-emphasis">Disahkan</span>
                                                <div class="text-body-secondary" style="font-size: 0.72rem;">
                                                    {{ $r->approvedBy?->name ?? '-' }} · {{ $r->approved_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                                                </div>
                                            @else
                                                <span class="badge bg-warning-subtle text-warning-emphasis mb-1">Belum Disahkan</span>
                                                @if($canApprove)
                                                    <form method="POST" action="{{ route('elabel.dynamic.retention-rules.approve', $r) }}">
                                                        @csrf
                                                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                                        <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2">Sahkan</button>
                                                    </form>
                                                @endif
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-body-secondary py-4">Belum ada aturan retensi pada unit ini.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>

                    <div class="d-lg-none p-3 d-flex flex-column gap-2">
                        @forelse($rules as $r)
                            <div class="border rounded-3 p-3 bg-body-tertiary small">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <strong>{{ $r->archiveType?->nama ?? '-' }} (v{{ $r->version }})</strong>
                                    <span class="badge {{ $r->isApproved() ? 'bg-success-subtle text-success-emphasis' : 'bg-warning-subtle text-warning-emphasis' }}">
                                        {{ $r->isApproved() ? 'Disahkan' : 'Draft' }}
                                    </span>
                                </div>
                                <div class="text-body-secondary">{{ $r->basis }} · {{ $r->triggerLabel() }}</div>
                                <div>Aktif {{ $r->active_months }} bln · Inaktif {{ $r->inactive_months }} bln · {{ $r->dispositionLabel() }}</div>
                                @if(! $r->isApproved() && $canApprove)
                                    <form method="POST" action="{{ route('elabel.dynamic.retention-rules.approve', $r) }}" class="mt-2">
                                        @csrf
                                        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                        <button type="submit" class="btn btn-outline-success btn-sm w-100">Sahkan Aturan</button>
                                    </form>
                                @endif
                            </div>
                        @empty
                            <div class="text-center text-body-secondary py-3">Belum ada aturan retensi pada unit ini.</div>
                        @endforelse
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

@include('elabel.dynamic.retentions._guide-modal')
@endsection
