@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h4 class="fw-bold text-navy mb-1">
                <i class="bi bi-folder2-open me-2 text-primary"></i>Berkas Kegiatan Unit
            </h4>
            <p class="text-secondary small mb-0">
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong>
            </p>
        </div>
        <div class="d-flex gap-2">
            <button type="button" class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCreateDossier">
                <i class="bi bi-plus-lg me-1"></i>Tambah Berkas Kegiatan
            </button>
        </div>
    </div>

    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item" role="presentation">
            <a class="nav-link fw-semibold text-secondary" href="{{ route('elabel.dynamic.catalog.index') }}">
                <i class="bi bi-file-earmark-text me-1"></i>Daftar Dokumen
            </a>
        </li>
        <li class="nav-item" role="presentation">
            <a class="nav-link active fw-semibold" href="{{ route('elabel.dynamic.dossiers.index') }}" aria-current="page">
                <i class="bi bi-folder2-open me-1"></i>Berkas Kegiatan
            </a>
        </li>
    </ul>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle-fill me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif

    @if($errors->any())
        <div class="alert alert-danger rounded-3 small" role="alert">
            <div class="fw-semibold mb-1"><i class="bi bi-exclamation-circle-fill me-1"></i>Periksa kembali isian formulir:</div>
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <form method="GET" action="{{ route('elabel.dynamic.dossiers.index') }}" class="card border-0 shadow-sm rounded-4 p-3 mb-3">
        <div class="row g-2 align-items-end">
            <div class="col-12 col-md-4">
                <label for="filter-q" class="form-label small fw-semibold mb-1">Pencarian</label>
                <input id="filter-q" type="text" name="q" value="{{ $filters['q'] ?? '' }}" class="form-control form-control-sm" placeholder="Kode / Nama kegiatan / Keterangan">
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-tahun" class="form-label small fw-semibold mb-1">Tahun</label>
                <select id="filter-tahun" name="tahun" class="form-select form-select-sm">
                    <option value="">Semua Tahun</option>
                    @foreach($availableYears as $yr)
                        <option value="{{ $yr }}" @selected(($filters['tahun'] ?? '') == $yr)>{{ $yr }}</option>
                    @endforeach
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-status" class="form-label small fw-semibold mb-1">Status Kegiatan</label>
                <select id="filter-status" name="status" class="form-select form-select-sm">
                    <option value="">Semua Status</option>
                    <option value="draf" @selected(($filters['status'] ?? '') === 'draf')>Draf</option>
                    <option value="aktif" @selected(($filters['status'] ?? '') === 'aktif')>Aktif</option>
                    <option value="ditutup" @selected(($filters['status'] ?? '') === 'ditutup')>Ditutup</option>
                </select>
            </div>
            <div class="col-6 col-md-2">
                <label for="filter-completeness" class="form-label small fw-semibold mb-1">Kelengkapan</label>
                <select id="filter-completeness" name="completeness" class="form-select form-select-sm">
                    <option value="">Semua</option>
                    <option value="belum_dinilai" @selected(($filters['completeness'] ?? '') === 'belum_dinilai')>Belum Dinilai</option>
                    <option value="belum_lengkap" @selected(($filters['completeness'] ?? '') === 'belum_lengkap')>Belum Lengkap</option>
                    <option value="lengkap" @selected(($filters['completeness'] ?? '') === 'lengkap')>Lengkap</option>
                </select>
            </div>
            <div class="col-6 col-md-2 d-flex gap-2">
                <button type="submit" class="btn btn-primary btn-sm flex-grow-1">Terapkan</button>
                <a href="{{ route('elabel.dynamic.dossiers.index') }}" class="btn btn-light btn-sm">Reset</a>
            </div>
        </div>
    </form>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="ps-3">Kode Berkas</th>
                        <th>Nama Kegiatan</th>
                        <th>Penanggung Jawab</th>
                        <th>Status</th>
                        <th style="min-width: 190px;">Progres Kelengkapan</th>
                        <th>Dibuat (WITA)</th>
                        <th class="text-end pe-3">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($dossiers as $dossier)
                        @php($progress = $dossier->getAttribute('progress_summary') ?? ['status' => 'belum_dinilai', 'label' => 'Belum Dinilai', 'percent' => null, 'required_fulfilled' => 0, 'required_total' => 0])
                        <tr>
                            <td class="ps-3 font-monospace small fw-semibold text-nowrap">{{ $dossier->kode }}</td>
                            <td>
                                <div class="fw-semibold text-navy">{{ $dossier->nama }}</div>
                                <small class="text-secondary">Tahun {{ $dossier->tahun }}</small>
                            </td>
                            <td class="small">{{ $dossier->responsibleUser?->name ?? '-' }}</td>
                            <td>
                                @if($dossier->status === 'ditutup')
                                    <span class="badge bg-secondary-subtle text-secondary border"><i class="bi bi-lock-fill me-1"></i>Ditutup</span>
                                @elseif($dossier->status === 'aktif')
                                    <span class="badge bg-primary-subtle text-primary">Aktif</span>
                                @else
                                    <span class="badge bg-light text-dark border">Draf</span>
                                @endif
                            </td>
                            <td>
                                @if($progress['status'] === 'belum_dinilai')
                                    <span class="badge bg-light text-secondary border">Belum Dinilai</span>
                                @elseif($progress['status'] === 'lengkap')
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 6px;">
                                            <div class="progress-bar bg-success" role="progressbar" style="width: 100%" aria-valuenow="100" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <span class="badge bg-success-subtle text-success">Lengkap (100%)</span>
                                    </div>
                                    <small class="text-secondary">{{ $progress['required_fulfilled'] }}/{{ $progress['required_total'] }} wajib</small>
                                @else
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 6px;">
                                            <div class="progress-bar bg-warning" role="progressbar" style="width: {{ (int) ($progress['percent'] ?? 0) }}%" aria-valuenow="{{ (int) ($progress['percent'] ?? 0) }}" aria-valuemin="0" aria-valuemax="100"></div>
                                        </div>
                                        <span class="badge bg-warning-subtle text-warning-emphasis">{{ (int) ($progress['percent'] ?? 0) }}%</span>
                                    </div>
                                    <small class="text-secondary">{{ $progress['required_fulfilled'] }}/{{ $progress['required_total'] }} wajib · Belum Lengkap</small>
                                @endif
                            </td>
                            <td class="small text-secondary text-nowrap">
                                {{ $dossier->created_at?->copy()->timezone('Asia/Makassar')->format('d/m/Y H:i') ?? '-' }}
                            </td>
                            <td class="text-end pe-3 text-nowrap">
                                <a href="{{ route('elabel.dynamic.dossiers.show', $dossier) }}" class="btn btn-sm btn-outline-primary">
                                    <i class="bi bi-eye me-1"></i>Detail
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="text-center text-secondary py-4">
                                Belum ada berkas kegiatan yang sesuai filter pada unit ini.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($dossiers->hasPages())
            <div class="card-footer bg-white border-0">{{ $dossiers->links() }}</div>
        @endif
    </div>
</div>

{{-- Modal Tambah Berkas Kegiatan --}}
<div class="modal fade" id="modalCreateDossier" tabindex="-1" aria-labelledby="modalCreateDossierLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <form method="POST" action="{{ route('elabel.dynamic.dossiers.store') }}" class="modal-content border-0 shadow rounded-4">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="modal-header border-bottom">
                <h5 class="modal-title fw-bold text-navy" id="modalCreateDossierLabel">
                    <i class="bi bi-folder-plus me-2 text-primary"></i>Tambah Berkas Kegiatan
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <label for="create-nama" class="form-label small fw-semibold">Nama Kegiatan <span class="text-danger">*</span></label>
                    <input id="create-nama" type="text" name="nama" value="{{ old('nama') }}" class="form-control form-control-sm" required maxlength="255" placeholder="Contoh: Pengadaan Peralatan Kantor Triwulan I">
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label for="create-tahun" class="form-label small fw-semibold">Tahun Kegiatan <span class="text-danger">*</span></label>
                        <input id="create-tahun" type="number" name="tahun" value="{{ old('tahun', date('Y')) }}" class="form-control form-control-sm" required min="1900" max="2100">
                    </div>
                    <div class="col-6">
                        <label for="create-status" class="form-label small fw-semibold">Status Awal</label>
                        <select id="create-status" name="status" class="form-select form-select-sm">
                            <option value="aktif" @selected(old('status', 'aktif') === 'aktif')>Aktif</option>
                            <option value="draf" @selected(old('status') === 'draf')>Draf</option>
                        </select>
                    </div>
                </div>
                <div class="mb-3">
                    <label for="create-responsible" class="form-label small fw-semibold">Penanggung Jawab</label>
                    <select id="create-responsible" name="responsible_user_id" class="form-select form-select-sm">
                        @foreach($unitMembers as $member)
                            <option value="{{ $member->id }}" @selected((int) old('responsible_user_id', auth()->id()) === (int) $member->id)>
                                {{ $member->name }} ({{ $member->email }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div class="mb-0">
                    <label for="create-keterangan" class="form-label small fw-semibold">Keterangan</label>
                    <textarea id="create-keterangan" name="keterangan" rows="3" class="form-control form-control-sm" maxlength="2000" placeholder="Catatan ringkas ruang lingkup kegiatan (opsional)">{{ old('keterangan') }}</textarea>
                </div>
            </div>
            <div class="modal-footer border-top">
                <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-primary btn-sm">
                    <i class="bi bi-check-lg me-1"></i>Simpan Berkas Kegiatan
                </button>
            </div>
        </form>
    </div>
</div>
@endsection
