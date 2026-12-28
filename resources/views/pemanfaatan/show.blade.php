@extends('layouts.app')

@section('title', 'Detail Pemanfaatan BMD - ' . $pemanfaatan->kode_pemanfaatan)

@section('content')
@php
    $isAdmin = in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true);
@endphp
<div class="container-fluid py-3">
    <div class="d-flex flex-wrap justify-content-between align-items-start mb-3 gap-2">
        <div>
            <div class="d-flex align-items-center gap-2 mb-1">
                <span class="badge bg-{{ $pemanfaatan->bentuk_pemanfaatan->badgeColor() }}">{{ $pemanfaatan->bentuk_pemanfaatan->label() }}</span>
                <span class="badge bg-{{ $pemanfaatan->status->badgeColor() }}">{{ $pemanfaatan->status->label() }}</span>
                @if($pemanfaatan->perpanjangan_ke > 0)
                    <span class="badge bg-info-subtle text-info">Perpanjangan ke-{{ $pemanfaatan->perpanjangan_ke }}</span>
                @endif
            </div>
            <h4 class="fw-bold mb-0">{{ $pemanfaatan->judul_peruntukan }}</h4>
            <div class="text-muted small font-monospace">{{ $pemanfaatan->kode_pemanfaatan }} &middot; {{ $pemanfaatan->opd?->nama ?? '-' }}</div>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('pemanfaatan.bast-pdf', [$pemanfaatan, 'jenis' => 'serah']) }}" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-printer me-1"></i> Cetak BAST Serah
            </a>
            @if($pemanfaatan->status === \App\Enums\Pemanfaatan\StatusPemanfaatan::BERAKHIR)
            <a href="{{ route('pemanfaatan.bast-pdf', [$pemanfaatan, 'jenis' => 'kembali']) }}" target="_blank" class="btn btn-outline-dark btn-sm">
                <i class="bi bi-printer me-1"></i> Cetak BAST Kembali
            </a>
            @endif
            @if(!$pemanfaatan->isCancelled() && ($isAdmin || $pemanfaatan->isEditableByTenant()))
            <a href="{{ route('pemanfaatan.edit', $pemanfaatan) }}" class="btn btn-outline-warning btn-sm">
                <i class="bi bi-pencil me-1"></i> Edit
            </a>
            @endif
            @if($isAdmin && !$pemanfaatan->isCancelled() && $pemanfaatan->dapatDiperpanjang())
            <button type="button" class="btn btn-outline-info btn-sm" data-bs-toggle="modal" data-bs-target="#modalExtend">
                <i class="bi bi-arrow-repeat me-1"></i> Perpanjang
            </button>
            @endif
            @if($isAdmin && !$pemanfaatan->isCancelled() && $pemanfaatan->status === \App\Enums\Pemanfaatan\StatusPemanfaatan::AKTIF)
            <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#modalTerminate">
                <i class="bi bi-stop-circle me-1"></i> Akhiri (BAST Kembali)
            </button>
            @endif
            @if($isAdmin && !$pemanfaatan->isCancelled())
            <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-toggle="modal" data-bs-target="#modalCancelKontrak">
                <i class="bi bi-x-octagon me-1"></i> Batalkan
            </button>
            @endif
            <a href="{{ route('pemanfaatan.index') }}" class="btn btn-outline-primary btn-sm">
                <i class="bi bi-arrow-left me-1"></i> Katalog
            </a>
        </div>
    </div>

    <!-- Tabs -->
    <ul class="nav nav-tabs mb-3" role="tablist">
        <li class="nav-item">
            <button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tabRingkasan" type="button">
                <i class="bi bi-info-circle me-1"></i> Ringkasan &amp; Objek ({{ $pemanfaatan->objek->count() }})
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabTahapan" type="button">
                <i class="bi bi-list-check me-1"></i> Histori Tahapan ({{ $pemanfaatan->tahapan->count() }})
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabPembayaran" type="button">
                <i class="bi bi-cash-coin me-1"></i> Setoran RKUD ({{ $pemanfaatan->pembayaran->count() }})
            </button>
        </li>
        <li class="nav-item">
            <button class="nav-link" data-bs-toggle="tab" data-bs-target="#tabDokumen" type="button">
                <i class="bi bi-file-earmark-lock me-1"></i> Dokumen Privat ({{ $pemanfaatan->dokumen->count() }})
            </button>
        </li>
    </ul>

    <div class="tab-content">
        <!-- TAB 1: RINGKASAN & OBJEK -->
        <div class="tab-pane fade show active" id="tabRingkasan">
            <div class="row g-3">
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-transparent fw-bold small text-uppercase text-muted">Informasi Perjanjian &amp; Legalitas</div>
                        <div class="card-body small">
                            <table class="table table-sm table-borderless mb-0">
                                <tr><th class="text-muted" style="width: 42%;">Status Penguasaan</th><td>{{ $pemanfaatan->status_penguasaan?->label() }}</td></tr>
                                <tr><th class="text-muted">OPD / Pengguna Barang</th><td class="fw-semibold">{{ $pemanfaatan->opd?->nama ?? '-' }}</td></tr>
                                <tr><th class="text-muted">Mitra Pemanfaatan</th><td class="fw-semibold">{{ $pemanfaatan->mitra?->nama_mitra ?? '-' }} ({{ $pemanfaatan->mitra?->jenis_mitra_label ?? '-' }})</td></tr>
                                <tr><th class="text-muted">No. Laporan Penilaian</th><td>{{ $pemanfaatan->nomor_laporan_penilaian ?? '-' }} ({{ $pemanfaatan->penilai_instansi ?? '-' }})</td></tr>
                                <tr><th class="text-muted">Nilai Wajar Penilaian</th><td class="font-monospace">Rp {{ number_format((float) $pemanfaatan->nilai_wajar_penilaian, 0, ',', '.') }}</td></tr>
                                <tr><th class="text-muted">No. SK Persetujuan</th><td>{{ $pemanfaatan->nomor_sk_persetujuan ?? '-' }} ({{ $pemanfaatan->tanggal_sk_persetujuan?->format('d/m/Y') ?? '-' }})</td></tr>
                                <tr><th class="text-muted">No. Perjanjian</th><td class="fw-semibold">{{ $pemanfaatan->nomor_perjanjian ?? '-' }} ({{ $pemanfaatan->tanggal_perjanjian?->format('d/m/Y') ?? '-' }})</td></tr>
                                <tr><th class="text-muted">BAST Penyerahan</th><td>{{ $pemanfaatan->nomor_bast_serah ?? '-' }} ({{ $pemanfaatan->tanggal_bast_serah?->format('d/m/Y') ?? '-' }})</td></tr>
                                @if($pemanfaatan->nomor_bast_kembali)
                                <tr><th class="text-muted">BAST Pengembalian</th><td class="text-danger fw-semibold">{{ $pemanfaatan->nomor_bast_kembali }} ({{ $pemanfaatan->tanggal_bast_kembali?->format('d/m/Y') }})</td></tr>
                                @endif
                            </table>
                        </div>
                    </div>
                </div>
                <div class="col-lg-6">
                    <div class="card border-0 shadow-sm h-100">
                        <div class="card-header bg-transparent fw-bold small text-uppercase text-muted">Jangka Waktu &amp; Keuangan (RKUD)</div>
                        <div class="card-body small">
                            <table class="table table-sm table-borderless mb-0">
                                <tr>
                                    <th class="text-muted" style="width: 42%;">Masa Berlaku</th>
                                    <td class="fw-semibold">
                                        {{ $pemanfaatan->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $pemanfaatan->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                                        ({{ $pemanfaatan->jangka_waktu_bulan }} bulan)
                                    </td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Nilai Sewa / Kontribusi</th>
                                    <td class="fw-bold text-success font-monospace">
                                        @if($pemanfaatan->bentuk_pemanfaatan->hasImbalan())
                                            Rp {{ number_format((float) $pemanfaatan->nilai_sewa_atau_kontribusi, 0, ',', '.') }}
                                        @else
                                            Tanpa Imbalan (Pinjam Pakai)
                                        @endif
                                    </td>
                                </tr>
                                <tr><th class="text-muted">Pola Pembayaran</th><td>{{ $pemanfaatan->pola_pembayaran_label }}</td></tr>
                                @if($pemanfaatan->persentase_bagi_hasil)
                                <tr><th class="text-muted">Bagi Hasil</th><td>{{ $pemanfaatan->persentase_bagi_hasil }}%</td></tr>
                                @endif
                                <tr>
                                    <th class="text-muted">Realisasi Masuk RKUD (Terverifikasi)</th>
                                    <td class="fw-bold text-primary font-monospace">
                                        Rp {{ number_format((float) $pemanfaatan->pembayaran->filter(fn ($b) => $b->isVerified())->sum('nominal_terbayar'), 0, ',', '.') }}
                                    </td>
                                </tr>
                                <tr>
                                    <th class="text-muted">Aturan Permendagri</th>
                                    <td class="text-muted">{{ $pemanfaatan->bentuk_pemanfaatan->aturanSingkat() }}</td>
                                </tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <div class="card border-0 shadow-sm mt-3">
                <div class="card-header bg-transparent fw-bold small text-uppercase text-muted">Daftar Objek Aset BMD</div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Jenis Aset</th>
                                    <th>Kode / NIBAR</th>
                                    <th>Nama Objek</th>
                                    <th>Lingkup</th>
                                    <th class="text-end">Luas Dimanfaatkan</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pemanfaatan->objek as $obj)
                                    <tr>
                                        <td><span class="badge bg-light text-dark border">{{ $obj->jenis_aset_label }}</span></td>
                                        <td class="font-monospace">{{ $obj->kode_aset_snapshot ?? '-' }}</td>
                                        <td class="fw-semibold">{{ $obj->nama_objek_snapshot }}</td>
                                        <td>{{ ucfirst($obj->lingkup_pemanfaatan) }}</td>
                                        <td class="text-end">{{ $obj->luas_dimanfaatkan_m2 ? number_format((float) $obj->luas_dimanfaatkan_m2, 2, ',', '.') . ' m²' : '-' }}</td>
                                    </tr>
                                @empty
                                    <tr><td colspan="5" class="text-center text-muted py-3">Belum ada objek aset tercatat.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 2: HISTORI TAHAPAN -->
        <div class="tab-pane fade" id="tabTahapan">
            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-transparent fw-bold small">Catat Tahapan Baru</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('pemanfaatan.tahapan.store', $pemanfaatan) }}">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Tahap Proses</label>
                                    <select name="tahap" class="form-select form-select-sm" required>
                                        @foreach($tahapList as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Tanggal</label>
                                    <input type="date" name="tanggal_tahap" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Nomor Surat / Dokumen</label>
                                    <input type="text" name="nomor_surat" class="form-control form-control-sm" placeholder="Opsional">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Keterangan</label>
                                    <textarea name="keterangan" rows="2" class="form-control form-control-sm"></textarea>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-plus-lg me-1"></i> Tambah Tahapan</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-transparent fw-bold small">Rekam Jejak Tahapan Proses</div>
                        <div class="card-body p-0">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Tanggal</th>
                                        <th>Tahapan</th>
                                        <th>No. Surat &amp; Catatan</th>
                                        <th>Petugas</th>
                                        @if($isAdmin && !$pemanfaatan->isCancelled())<th></th>@endif
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($pemanfaatan->tahapan as $t)
                                        <tr>
                                            <td class="text-nowrap">{{ $t->tanggal_tahap?->format('d/m/Y') }}</td>
                                            <td class="fw-semibold">{{ $t->tahap_label }}</td>
                                            <td>
                                                @if($t->nomor_surat)<div class="font-monospace text-primary">{{ $t->nomor_surat }}</div>@endif
                                                <div class="text-muted">{{ $t->keterangan ?? '-' }}</div>
                                            </td>
                                            <td>{{ $t->user?->name ?? '-' }}</td>
                                            @if($isAdmin && !$pemanfaatan->isCancelled())
                                            <td class="text-end">
                                                <form method="POST" action="{{ route('pemanfaatan.tahapan.destroy', [$pemanfaatan, $t]) }}" onsubmit="return confirm('Hapus tahapan ini?')">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                            </td>
                                            @endif
                                        </tr>
                                    @empty
                                        <tr><td colspan="5" class="text-center text-muted py-4">Belum ada tahapan tercatat.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: SETORAN RKUD -->
        <div class="tab-pane fade" id="tabPembayaran">
            <div class="card border-0 shadow-sm mb-3">
                <div class="card-header bg-transparent d-flex justify-content-between align-items-center">
                    <span class="fw-bold small">Riwayat Tagihan &amp; Setoran RKUD</span>
                    <button type="button" class="btn btn-sm btn-success" data-bs-toggle="modal" data-bs-target="#modalAddPembayaran">
                        <i class="bi bi-plus-lg me-1"></i> Catat Setoran
                    </button>
                </div>
                <div class="card-body p-0">
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0 small">
                            <thead class="table-light">
                                <tr>
                                    <th>Tahun / Periode</th>
                                    <th>Jenis Setoran</th>
                                    <th class="text-end">Tagihan</th>
                                    <th class="text-end">Terbayar</th>
                                    <th>No. STS / NTPD</th>
                                    <th>Status</th>
                                    <th class="text-end">Aksi</th>
                                </tr>
                            </thead>
                            <tbody>
                                @forelse($pemanfaatan->pembayaran as $bayar)
                                    <tr>
                                        <td><strong>{{ $bayar->periode_tahun }}</strong> <span class="text-muted">{{ $bayar->keterangan_periode }}</span></td>
                                        <td>{{ $bayar->jenis_setoran_label }}</td>
                                        <td class="text-end font-monospace">Rp {{ number_format((float) $bayar->nominal_tagihan, 0, ',', '.') }}</td>
                                        <td class="text-end font-monospace text-success fw-semibold">Rp {{ number_format((float) $bayar->nominal_terbayar, 0, ',', '.') }}</td>
                                        <td class="font-monospace">{{ $bayar->nomor_sts_ntpd ?? '-' }}</td>
                                        <td>
                                            <span class="badge bg-{{ $bayar->status_badge_color }}">{{ $bayar->status_bayar_label }}</span>
                                            @if($bayar->verified_at)
                                                <span class="badge bg-primary-subtle text-primary"><i class="bi bi-patch-check-fill"></i> Terverifikasi</span>
                                            @endif
                                        </td>
                                        <td class="text-end text-nowrap">
                                            @if($bayar->file_bukti_path)
                                                <a href="{{ route('pemanfaatan.pembayaran.bukti', $bayar) }}" target="_blank" class="btn btn-sm btn-outline-info" title="Lihat Bukti Setor"><i class="bi bi-file-earmark-pdf"></i></a>
                                            @endif
                                            @if($isAdmin && !$bayar->verified_at)
                                                <form method="POST" action="{{ route('pemanfaatan.pembayaran.verify', $bayar) }}" class="d-inline">
                                                    @csrf
                                                    <button class="btn btn-sm btn-outline-success" title="Verifikasi Masuk RKUD"><i class="bi bi-check-lg"></i></button>
                                                </form>
                                            @endif
                                        </td>
                                    </tr>
                                @empty
                                    <tr><td colspan="7" class="text-center text-muted py-4">Belum ada catatan setoran RKUD.</td></tr>
                                @endforelse
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 4: DOKUMEN PRIVAT -->
        <div class="tab-pane fade" id="tabDokumen">
            <div class="row g-3">
                <div class="col-lg-4">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-transparent fw-bold small">Unggah Dokumen (Disk Privat)</div>
                        <div class="card-body">
                            <form method="POST" action="{{ route('pemanfaatan.dokumen.store', $pemanfaatan) }}" enctype="multipart/form-data">
                                @csrf
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Jenis Dokumen</label>
                                    <select name="jenis_dokumen" class="form-select form-select-sm" required>
                                        @foreach($jenisDokumenList as $k => $lbl)
                                            <option value="{{ $k }}">{{ $lbl }}</option>
                                        @endforeach
                                    </select>
                                </div>
                                <div class="mb-2">
                                    <label class="form-label small fw-semibold">Nama Dokumen</label>
                                    <input type="text" name="nama_dokumen" class="form-control form-control-sm" required placeholder="Mis: SK Persetujuan Bupati No. ...">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label small fw-semibold">Berkas (PDF/JPG/PNG/DOCX, maks 10MB)</label>
                                    <input type="file" name="file" class="form-control form-control-sm" required>
                                </div>
                                <button type="submit" class="btn btn-primary btn-sm w-100"><i class="bi bi-upload me-1"></i> Unggah Dokumen</button>
                            </form>
                        </div>
                    </div>
                </div>
                <div class="col-lg-8">
                    <div class="card border-0 shadow-sm">
                        <div class="card-header bg-transparent fw-bold small">Arsip Dokumen Pendukung</div>
                        <div class="card-body p-0">
                            <table class="table table-hover align-middle mb-0 small">
                                <thead class="table-light">
                                    <tr>
                                        <th>Jenis</th>
                                        <th>Nama Dokumen</th>
                                        <th>Diunggah</th>
                                        <th class="text-end">Aksi</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @forelse($pemanfaatan->dokumen as $dok)
                                        <tr>
                                            <td><span class="badge bg-light text-dark border">{{ $dok->jenis_dokumen_label }}</span></td>
                                            <td class="fw-semibold">{{ $dok->nama_dokumen }}</td>
                                            <td class="text-muted">{{ $dok->created_at?->format('d/m/Y H:i') }}</td>
                                            <td class="text-end text-nowrap">
                                                <a href="{{ route('pemanfaatan.dokumen.view', [$pemanfaatan, $dok]) }}" target="_blank" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i></a>
                                                @if($isAdmin)
                                                <form method="POST" action="{{ route('pemanfaatan.dokumen.destroy', [$pemanfaatan, $dok]) }}" class="d-inline" onsubmit="return confirm('Hapus dokumen ini?')">
                                                    @csrf @method('DELETE')
                                                    <button class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                                </form>
                                                @endif
                                            </td>
                                        </tr>
                                    @empty
                                        <tr><td colspan="4" class="text-center text-muted py-4">Belum ada dokumen diunggah.</td></tr>
                                    @endforelse
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Tambah Pembayaran -->
<div class="modal fade" id="modalAddPembayaran" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('pemanfaatan.pembayaran.store') }}" enctype="multipart/form-data" class="modal-content">
            @csrf
            <input type="hidden" name="pemanfaatan_id" value="{{ $pemanfaatan->id }}">
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Catat Tagihan / Setoran RKUD</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="row g-2">
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Jenis Setoran</label>
                        <select name="jenis_setoran" class="form-select form-select-sm" required>
                            @foreach($jenisSetoranList as $k => $lbl)
                                <option value="{{ $k }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tahun Periode</label>
                        <input type="number" name="periode_tahun" class="form-control form-control-sm" value="{{ now()->year }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nominal Tagihan (Rp)</label>
                        <input type="number" step="0.01" min="0" name="nominal_tagihan" class="form-control form-control-sm" value="{{ (float) $pemanfaatan->nilai_sewa_atau_kontribusi }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Nominal Terbayar (Rp)</label>
                        <input type="number" step="0.01" min="0" name="nominal_terbayar" class="form-control form-control-sm" value="0">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Jatuh Tempo</label>
                        <input type="date" name="tanggal_jatuh_tempo" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-6">
                        <label class="form-label fw-semibold">Tanggal Bayar</label>
                        <input type="date" name="tanggal_bayar" class="form-control form-control-sm">
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Nomor STS / NTPD</label>
                        <input type="text" name="nomor_sts_ntpd" class="form-control form-control-sm">
                        <div class="form-text">Status lunas &amp; realisasi RKUD ditetapkan otomatis setelah diverifikasi oleh Admin BPKAD.</div>
                    </div>
                    <div class="col-12">
                        <label class="form-label fw-semibold">Bukti Setor (PDF/JPG/PNG, maks 5MB)</label>
                        <input type="file" name="file_bukti" class="form-control form-control-sm">
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-success">Simpan Setoran</button>
            </div>
        </form>
    </div>
</div>

@if($isAdmin && $pemanfaatan->dapatDiperpanjang())
<!-- Modal Perpanjang -->
<div class="modal fade" id="modalExtend" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('pemanfaatan.extend', $pemanfaatan) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold">Perpanjang Perjanjian Pemanfaatan BMD</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="alert alert-info py-2 mb-3">
                    {{ $pemanfaatan->bentuk_pemanfaatan->aturanSingkat() }}
                    @if($pemanfaatan->batasPengajuanPerpanjangan())
                        <div class="fw-bold mt-1">Batas akhir pengajuan perpanjangan (2 bulan sebelum berakhir): {{ $pemanfaatan->batasPengajuanPerpanjangan()->format('d/m/Y') }}</div>
                    @endif
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Tanggal Permohonan Perpanjangan <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_permohonan_perpanjangan" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Pertimbangan / Alasan Perpanjangan <span class="text-danger">*</span></label>
                    <textarea name="alasan_perpanjangan" rows="2" class="form-control form-control-sm" required placeholder="Dasar pertimbangan perpanjangan sesuai Permendagri 7/2024..."></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nomor Perjanjian Baru <span class="text-danger">*</span></label>
                    <input type="text" name="nomor_perjanjian" class="form-control form-control-sm" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Tanggal Perjanjian Baru <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_perjanjian" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label fw-semibold">Mulai Baru <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal_mulai" class="form-control form-control-sm" value="{{ $pemanfaatan->tanggal_selesai?->addDay()->format('Y-m-d') ?? now()->format('Y-m-d') }}" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label fw-semibold">Selesai Baru <span class="text-danger">*</span></label>
                        <input type="date" name="tanggal_selesai" class="form-control form-control-sm" required>
                    </div>
                </div>
                @if($pemanfaatan->bentuk_pemanfaatan->hasImbalan())
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nilai Sewa / Kontribusi Baru (Rp)</label>
                    <input type="number" step="0.01" min="0" name="nilai_sewa_atau_kontribusi" class="form-control form-control-sm" value="{{ (float) $pemanfaatan->nilai_sewa_atau_kontribusi }}">
                </div>
                @endif
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-info text-white">Proses Perpanjangan</button>
            </div>
        </form>
    </div>
</div>
@endif

@if($isAdmin && $pemanfaatan->status === \App\Enums\Pemanfaatan\StatusPemanfaatan::AKTIF)
<!-- Modal Akhiri (BAST Pengembalian) -->
<div class="modal fade" id="modalTerminate" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('pemanfaatan.terminate', $pemanfaatan) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold text-danger">Akhiri Pemanfaatan &amp; Catat BAST Pengembalian</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <div class="mb-2">
                    <label class="form-label fw-semibold">Nomor BAST Pengembalian <span class="text-danger">*</span></label>
                    <input type="text" name="nomor_bast_kembali" class="form-control form-control-sm" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Tanggal BAST Pengembalian <span class="text-danger">*</span></label>
                    <input type="date" name="tanggal_bast_kembali" class="form-control form-control-sm" value="{{ now()->format('Y-m-d') }}" required>
                </div>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Catatan Kondisi Pengembalian</label>
                    <textarea name="catatan_pengakhiran" rows="3" class="form-control form-control-sm" placeholder="Kondisi aset saat diserahkan kembali ke Pemda..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Batal</button>
                <button type="submit" class="btn btn-sm btn-danger">Akhiri Pemanfaatan</button>
            </div>
        </form>
    </div>
</div>
@endif
@if($isAdmin && !$pemanfaatan->isCancelled())
<!-- Modal Batalkan Kontrak (P1-05) -->
<div class="modal fade" id="modalCancelKontrak" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form method="POST" action="{{ route('pemanfaatan.cancel', $pemanfaatan) }}" class="modal-content">
            @csrf
            <div class="modal-header">
                <h6 class="modal-title fw-bold text-danger">Batalkan Kontrak Pemanfaatan BMD</h6>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body small">
                <p class="text-muted">Pembatalan akan mengubah status menjadi <strong>Dibatalkan</strong> sambil tetap menjaga histori audit dan bukti setoran RKUD.</p>
                <div class="mb-2">
                    <label class="form-label fw-semibold">Alasan Pembatalan <span class="text-danger">*</span></label>
                    <textarea name="cancel_reason" rows="3" class="form-control form-control-sm" required placeholder="Jelaskan alasan pembatalan kontrak..."></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-sm btn-secondary" data-bs-dismiss="modal">Tutup</button>
                <button type="submit" class="btn btn-sm btn-danger">Konfirmasi Pembatalan</button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
