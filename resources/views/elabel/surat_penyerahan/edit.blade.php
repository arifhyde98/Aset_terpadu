@extends('layouts.app')

@section('title', 'Edit Surat Penyerahan - eLABEL')

@section('content')
<div class="container-fluid px-0">

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3 flex-wrap">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-secondary">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dashboard') }}" class="text-decoration-none text-secondary">eLABEL</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.surat-penyerahan.index') }}" class="text-decoration-none text-secondary">Surat Penyerahan</a></li>
                    <li class="breadcrumb-item active text-navy fw-medium" aria-current="page">Edit Surat</li>
                </ol>
            </nav>
            <h4 class="fw-bold text-navy mb-0">Edit Surat Penyerahan {{ $item->no_surat }}</h4>
        </div>
        <div>
            <a href="{{ route('elabel.surat-penyerahan.index') }}" class="btn btn-light border fw-medium">
                <i class="bi bi-arrow-left me-1"></i> Kembali
            </a>
        </div>
    </div>

    @if($errors->any())
        <div class="alert alert-danger alert-dismissible fade show border-0 shadow-sm mb-4" role="alert">
            <i class="bi bi-exclamation-triangle-fill me-2"></i> Mohon periksa kembali inputan anda:
            <ul class="mb-0 mt-2">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
    @endif

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-body p-4">
            @if(!empty($linkedAset))
                <div class="alert alert-success border-0 bg-success bg-opacity-10 text-success rounded-3 d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
                    <div class="d-flex align-items-center gap-2">
                        <i class="bi bi-link-45deg fs-4"></i>
                        <div>
                            <div class="fw-bold">Terhubung ke Aset Tanah SIPAT: {{ $linkedAset->nama_aset }}</div>
                            <div class="small text-secondary">
                                NIBAR <code>{{ $linkedAset->kode_aset }}</code> — {{ $linkedAset->opdSipat->nama ?? $linkedAset->opd ?? '-' }}. Seluruh kolom di bawah tetap bebas diubah.
                            </div>
                        </div>
                    </div>
                    <a href="{{ route('sipat.aset.index', ['search' => $linkedAset->kode_aset]) }}" target="_blank" class="btn btn-sm btn-outline-success fw-semibold">
                        <i class="bi bi-box-arrow-up-right me-1"></i> Lihat di SIPAT
                    </a>
                </div>
            @endif

            <form action="{{ route('elabel.surat-penyerahan.update', $item->id) }}" method="POST" enctype="multipart/form-data">
                @csrf
                @method('PUT')

                <div class="row g-3 mb-4">
                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">No. Surat <span class="text-danger">*</span></label>
                        <input type="text" name="no_surat" value="{{ old('no_surat', $item->no_surat) }}" class="form-control" required>
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">NIBAR <span class="text-secondary fw-normal">(Opsional)</span></label>
                        <input type="text" name="nibar" value="{{ old('nibar', $item->nibar) }}" class="form-control">
                        @if(!empty($item->nibar) && empty($linkedAset))
                            <div class="small text-secondary mt-1"><i class="bi bi-info-circle"></i> NIBAR belum ditemukan di Aset Tanah SIPAT (tetap dapat disimpan).</div>
                        @endif
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Jenis Penyerahan</label>
                        <input type="text" name="jenis_penyerahan" value="{{ old('jenis_penyerahan', $item->jenis_penyerahan) }}" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Pemberi Hibah / Instansi</label>
                        <input type="text" name="pemberi_hibah" value="{{ old('pemberi_hibah', $item->pemberi_hibah) }}" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Status Penggunaan</label>
                        <input type="text" name="status_penggunaan" value="{{ old('status_penggunaan', $item->status_penggunaan) }}" class="form-control">
                    </div>

                    <div class="col-md-4">
                        <label class="form-label fw-semibold small">Spesifikasi / Peruntukan</label>
                        <input type="text" name="spesifikasi" value="{{ old('spesifikasi', $item->spesifikasi) }}" class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Luas (m²)</label>
                        <input type="number" step="0.01" name="luas" value="{{ old('luas', $item->luas) }}" class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Tanggal Perolehan</label>
                        <input type="date" name="tanggal_perolehan" value="{{ old('tanggal_perolehan', $item->tanggal_perolehan ? $item->tanggal_perolehan->format('Y-m-d') : '') }}" class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Lokasi / Kecamatan</label>
                        <input type="text" name="lokasi" value="{{ old('lokasi', $item->lokasi) }}" class="form-control">
                    </div>

                    <div class="col-md-3">
                        <label class="form-label fw-semibold small">Dinas / OPD (SIPAT)</label>
                        <select name="sipat_opd_id" class="form-select">
                            <option value="">-- Pilih Dinas / OPD --</option>
                            @foreach($opds as $opd)
                                <option value="{{ $opd->id }}" {{ old('sipat_opd_id', $item->sipat_opd_id) == $opd->id ? 'selected' : '' }}>{{ $opd->nama }}</option>
                            @endforeach
                        </select>
                        @if(!$item->sipat_opd_id && $item->dinas)
                            <div class="small text-warning mt-1"><i class="bi bi-exclamation-circle"></i> Teks Lama: "{{ $item->dinas }}"</div>
                        @endif
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Alamat Lengkap</label>
                        <input type="text" name="alamat" value="{{ old('alamat', $item->alamat) }}" class="form-control">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold small">Ganti Scan Surat Penyerahan (PDF Max 50MB)</label>
                        <input type="file" name="pdf" class="form-control" accept=".pdf">
                        @if($item->pdf_path)
                            <div class="small text-success mt-1"><i class="bi bi-file-earmark-check"></i> File scan saat ini tersedia. Upload file baru untuk mengganti.</div>
                        @endif
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2 border-top pt-4">
                    <a href="{{ route('elabel.surat-penyerahan.index') }}" class="btn btn-light border">Batal</a>
                    <button type="submit" class="btn btn-primary fw-semibold px-4"><i class="bi bi-save me-1"></i> Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection
