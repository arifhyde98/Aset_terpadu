@extends('layouts.app')

@section('title', 'Master Mitra Pemanfaatan BMD')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-3 gap-2">
        <div>
            <h4 class="fw-bold mb-1 text-primary"><i class="bi bi-people-fill me-2"></i>Master Mitra Pemanfaatan BMD</h4>
            <p class="text-muted small mb-0">Pihak ketiga, instansi pemerintah, BUMN/BUMD, badan usaha, koperasi, &amp; perorangan</p>
        </div>
        <button type="button" class="btn btn-primary btn-sm btn-premium-glow" data-bs-toggle="modal" data-bs-target="#modalAddMitra">
            <i class="bi bi-plus-lg me-1"></i> Tambah Mitra
        </button>
    </div>

    <div class="card border-0 shadow-sm mb-3">
        <div class="card-body py-3">
            <form method="GET" action="{{ route('pemanfaatan.mitra.index') }}" class="row g-2 align-items-end">
                <div class="col-md-5">
                    <input type="text" name="search" value="{{ request('search') }}" class="form-control form-control-sm" placeholder="Cari nama mitra, NPWP/NIK, penanggung jawab...">
                </div>
                <div class="col-md-4">
                    <select name="jenis_mitra" class="form-select form-select-sm">
                        <option value="">Semua Jenis Mitra</option>
                        @foreach($jenisMitraList as $k => $lbl)
                            <option value="{{ $k }}" @selected(request('jenis_mitra') === $k)>{{ $lbl }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-md-3 d-flex gap-1">
                    <button type="submit" class="btn btn-primary btn-sm flex-fill">Cari</button>
                    <a href="{{ route('pemanfaatan.mitra.index') }}" class="btn btn-outline-secondary btn-sm">Reset</a>
                </div>
            </form>
        </div>
    </div>

    <div class="card border-0 shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                        <tr>
                            <th>Nama Mitra</th>
                            <th>Jenis</th>
                            <th>NPWP / NIK</th>
                            <th>Penanggung Jawab</th>
                            <th class="text-center">Perjanjian</th>
                            <th>Status</th>
                            <th class="text-end">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse($mitras as $m)
                            <tr>
                                <td>
                                    <div class="fw-semibold">{{ $m->nama_mitra }}</div>
                                    <div class="text-muted" style="font-size: 0.78rem;">{{ \Illuminate\Support\Str::limit($m->alamat ?? '-', 60) }}</div>
                                </td>
                                <td><span class="badge bg-light text-dark border">{{ $m->jenis_mitra_label }}</span></td>
                                <td class="font-monospace">{{ $m->npwp_nik ?? '-' }}</td>
                                <td>
                                    <div>{{ $m->nama_penanggung_jawab ?? '-' }}</div>
                                    <div class="text-muted">{{ $m->telepon ?? '' }}</div>
                                </td>
                                <td class="text-center fw-bold">{{ $m->pemanfaatan_count }}</td>
                                <td>
                                    <span class="badge bg-{{ $m->aktif ? 'success' : 'secondary' }}">{{ $m->aktif ? 'Aktif' : 'Nonaktif' }}</span>
                                </td>
                                <td class="text-end text-nowrap">
                                    <form method="POST" action="{{ route('pemanfaatan.mitra.destroy', $m) }}" class="d-inline" onsubmit="return confirm('Hapus mitra ini?')">
                                        @csrf @method('DELETE')
                                        <button class="btn btn-sm btn-outline-danger" @disabled($m->pemanfaatan_count > 0) title="Hapus"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="7" class="text-center text-muted py-4">Belum ada data mitra.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
        @if($mitras->hasPages())
        <div class="card-footer bg-transparent py-2">{{ $mitras->links() }}</div>
        @endif
    </div>
</div>

<!-- Modal Tambah Mitra -->
<div class="modal fade" id="modalAddMitra" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <form method="POST" action="{{ route('pemanfaatan.mitra.store') }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Tambah Master Mitra Pemanfaatan</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Jenis Mitra <span class="text-danger">*</span></label>
                        <select name="jenis_mitra" class="form-select form-select-sm" required>
                            @foreach($jenisMitraList as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Mitra / Instansi <span class="text-danger">*</span></label>
                        <input type="text" name="nama_mitra" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">NPWP / NIK</label>
                        <input type="text" name="npwp_nik" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nomor Akta / Izin Usaha</label>
                        <input type="text" name="nomor_akta_izin" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nama Penanggung Jawab</label>
                        <input type="text" name="nama_penanggung_jawab" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Jabatan Penanggung Jawab</label>
                        <input type="text" name="jabatan_pj" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Telepon / WhatsApp</label>
                        <input type="text" name="telepon" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Email</label>
                        <input type="email" name="email" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Alamat Lengkap</label>
                        <textarea name="alamat" rows="2" class="form-control form-control-sm"></textarea>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-primary">Simpan Mitra</button>
            </div>
        </form>
    </div>
</div>
@endsection
