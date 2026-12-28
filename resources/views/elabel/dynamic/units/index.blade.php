@extends('layouts.app')

@section('content')
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
        <div>
            <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4">
                <i class="bi bi-diagram-3-fill me-2 text-primary" aria-hidden="true"></i>Unit Pengelola Arsip
            </h4>
            <p class="text-secondary small mb-0 mt-1">
                Kelola unit pengelola arsip di bawah OPD induk dan penugasan petugas (Admin Aset / Admin Arsip).
            </p>
        </div>
        <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateArchiveUnit">
            <i class="bi bi-plus-lg me-1" aria-hidden="true"></i>Tambah Unit Pengelola
        </button>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'settings', 'unitId' => app(\App\Services\Elabel\Dynamic\ArchiveUnitContext::class)->resolveActiveUnit(request(), auth()->user(), operationalOnly: true)?->id])

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">Kode</th>
                            <th>Nama Unit Pengelola</th>
                            <th>OPD Induk</th>
                            <th>Status</th>
                            <th>Anggota Aktif</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($units as $unit)
                            <tr>
                                <td class="ps-3 font-monospace fw-semibold">{{ $unit->kode }}</td>
                                <td class="fw-semibold text-navy">{{ $unit->nama }}</td>
                                <td>{{ $unit->opd?->nama ?? '-' }}</td>
                                <td>
                                    @if($unit->active)
                                        <span class="badge bg-success-subtle text-success">Aktif</span>
                                    @else
                                        <span class="badge bg-secondary-subtle text-secondary">Nonaktif</span>
                                    @endif
                                    @if($unit->activated_at)
                                        <span class="badge bg-info-subtle text-info ms-1">Diaktivasi {{ $unit->activated_at->timezone('Asia/Makassar')->format('d/m/Y') }}</span>
                                    @else
                                        <span class="badge bg-warning-subtle text-warning ms-1">Belum Diaktivasi</span>
                                    @endif
                                </td>
                                <td>
                                    <span class="badge bg-primary-subtle text-primary">
                                        {{ $unit->activeMemberships->count() }} petugas
                                    </span>
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    @if($unit->active && !$unit->activated_at)
                                        <button type="button"
                                                class="btn btn-outline-success btn-sm me-1"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalActivateUnit-{{ $unit->id }}">
                                            <i class="bi bi-check-circle me-1"></i>Aktivasi Unit
                                        </button>
                                    @endif
                                    <button type="button"
                                            class="btn btn-outline-primary btn-sm"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalMembersUnit-{{ $unit->id }}">
                                        <i class="bi bi-people me-1"></i>Penugasan
                                    </button>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="text-center text-secondary py-4">
                                    Belum ada unit pengelola arsip terdaftar.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal Tambah Unit --}}
<div class="modal fade" id="modalCreateArchiveUnit" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('elabel.dynamic.units.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold text-navy">Tambah Unit Pengelola Arsip</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">OPD Induk</label>
                    <select name="opd_id" class="form-select" required>
                        <option value="">-- Pilih OPD Induk --</option>
                        @foreach($opds as $opd)
                            <option value="{{ $opd->id }}">{{ $opd->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Kode Unit</label>
                    <input type="text" name="kode" class="form-control font-monospace" placeholder="BID-ASET" required maxlength="50">
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Nama Unit Pengelola</label>
                    <input type="text" name="nama" class="form-control" placeholder="Bidang Aset" required maxlength="255">
                </div>
                <div class="form-check form-switch">
                    <input class="form-check-input" type="checkbox" name="active" value="1" id="createUnitActive" checked>
                    <label class="form-check-label small" for="createUnitActive">Unit Aktif</label>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm">Simpan Unit</button>
            </div>
        </form>
    </div>
</div>

{{-- Modal Penugasan Anggota & Konfirmasi Aktivasi per Unit --}}
@foreach($units as $unit)
    @if($unit->active && !$unit->activated_at)
        <div class="modal fade" id="modalActivateUnit-{{ $unit->id }}" tabindex="-1" aria-hidden="true">
            <div class="modal-dialog">
                <form method="POST" action="{{ route('elabel.dynamic.units.activate', $unit) }}" class="modal-content">
                    @csrf
                    <div class="modal-header">
                        <h6 class="modal-title fw-bold text-navy">Konfirmasi Aktivasi Unit</h6>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <p class="small mb-2">
                            Anda akan mengaktivasi unit <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> secara permanen (penanda <code>activated_at</code> tidak akan dihapus meskipun sakelar fitur dimatikan).
                        </p>
                        <p class="small text-secondary mb-0">
                            Pastikan unit ini sudah didaftarkan pada <code>ARSIP_BIDANG_PILOT_UNITS</code> sebelum dibuka untuk operasional.
                        </p>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-success btn-sm">Ya, Aktivasi Unit</button>
                    </div>
                </form>
            </div>
        </div>
    @endif
    @php
        $assignedIds = $unit->activeMemberships->pluck('user_id')->all();
    @endphp
    <div class="modal fade" id="modalMembersUnit-{{ $unit->id }}" tabindex="-1" aria-hidden="true">
        <div class="modal-dialog">
            <form method="POST" action="{{ route('elabel.dynamic.units.members.sync', $unit) }}" class="modal-content">
                @csrf
                @method('PUT')
                <div class="modal-header">
                    <h6 class="modal-title fw-bold text-navy">Penugasan Anggota — {{ $unit->nama }}</h6>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body">
                    <p class="small text-secondary mb-3">
                        Pilih petugas (Admin Aset atau Admin Arsip) yang diberi akses pada unit ini.
                    </p>
                    <input type="hidden" name="user_ids[]" value="" disabled>
                    @forelse($eligibleUsers as $u)
                        <div class="form-check mb-2">
                            <input class="form-check-input"
                                   type="checkbox"
                                   name="user_ids[]"
                                   value="{{ $u->id }}"
                                   id="unit-{{ $unit->id }}-user-{{ $u->id }}"
                                   @checked(in_array($u->id, $assignedIds, true))>
                            <label class="form-check-label small" for="unit-{{ $unit->id }}-user-{{ $u->id }}">
                                <strong>{{ $u->name }}</strong>
                                <span class="text-secondary">({{ $u->email }})</span>
                                <span class="badge bg-light text-dark border ms-1">{{ $u->role->label() }}</span>
                            </label>
                        </div>
                    @empty
                        <p class="small text-muted mb-0">Belum ada akun Admin Aset atau Admin Arsip.</p>
                    @endforelse
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary btn-sm">Simpan Penugasan</button>
                </div>
            </form>
        </div>
    </div>
@endforeach
@endsection
