@extends('layouts.app')

@section('content')
<div class="container-fluid py-3">
    <div class="mb-4">
        <h4 class="fw-bold text-navy mb-1"><i class="bi bi-file-earmark-plus-fill me-2 text-primary"></i>Registrasi Arsip Baru</h4>
        <p class="text-secondary small mb-0">Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong></p>
    </div>

    @if($types->isEmpty())
        <div class="card border-0 shadow-sm rounded-4 p-4 text-center">
            <p class="text-secondary mb-2">Belum ada jenis arsip aktif pada unit ini.</p>
            <a href="{{ route('elabel.dynamic.forms.index') }}" class="btn btn-primary btn-sm">Buka Form Builder</a>
        </div>
    @else
        <form method="POST" action="{{ route('elabel.dynamic.register.store') }}" enctype="multipart/form-data" class="card border-0 shadow-sm rounded-4 p-4" style="max-width: 820px;">
            @csrf
            <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
            <div class="row g-3">
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Jenis Arsip</label>
                    <select name="archive_type_id" class="form-select" required>
                        <option value="">-- Pilih Jenis Arsip --</option>
                        @foreach($types as $t)
                            <option value="{{ $t->id }}" @selected(old('archive_type_id') == $t->id)>{{ $t->kode }} — {{ $t->nama }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Bentuk Dokumen</label>
                    <select name="medium" class="form-select" required>
                        <option value="fisik" @selected(old('medium', 'fisik') === 'fisik')>Fisik (Box wajib, berkas opsional)</option>
                        <option value="elektronik" @selected(old('medium') === 'elektronik')>Elektronik (Berkas wajib, tanpa box)</option>
                        <option value="keduanya" @selected(old('medium') === 'keduanya')>Fisik & Digital (Box dan berkas wajib)</option>
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Nomor Dokumen</label>
                    <input type="text" name="nomor_dokumen" value="{{ old('nomor_dokumen') }}" class="form-control" required maxlength="150">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Tahun Dokumen</label>
                    <input type="number" name="tahun_dokumen" value="{{ old('tahun_dokumen', date('Y')) }}" class="form-control" min="1900" max="2100">
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Nama / Perihal Dokumen</label>
                    <input type="text" name="nama_dokumen" value="{{ old('nama_dokumen') }}" class="form-control" required maxlength="255">
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Box Fisik (wajib untuk Fisik / Keduanya)</label>
                    <select name="archive_box_id" class="form-select">
                        <option value="">-- Tanpa Box (Elektronik) --</option>
                        @foreach($boxes as $box)
                            <option value="{{ $box->id }}" @selected(old('archive_box_id') == $box->id)>{{ $box->nomor_box }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12 col-md-6">
                    <label class="form-label small fw-semibold">Tingkat Akses</label>
                    <select name="access_level" class="form-select">
                        @foreach(\App\Models\Elabel\Dynamic\ArchiveItem::ACCESS_LEVELS as $lvl)
                            <option value="{{ $lvl }}" @selected(old('access_level', 'internal') === $lvl)>{{ strtoupper(str_replace('_', ' ', $lvl)) }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label small fw-semibold">Berkas Digital Utama (PDF / JPG / PNG)</label>
                    <input type="file" name="file" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary btn-sm">Daftarkan Arsip</button>
                </div>
            </div>
        </form>
    @endif
</div>
@endsection
