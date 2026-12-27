<div>
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3 pb-2 border-bottom">
        <div>
            <div class="font-monospace fw-bold text-primary">{{ $pemanfaatan->kode_pemanfaatan }}</div>
            <h6 class="fw-bold mb-1">{{ $pemanfaatan->judul_peruntukan }}</h6>
            <span class="badge bg-{{ $pemanfaatan->bentuk_pemanfaatan->badgeColor() }}">{{ $pemanfaatan->bentuk_pemanfaatan->label() }}</span>
            <span class="badge bg-{{ $pemanfaatan->status->badgeColor() }}">{{ $pemanfaatan->status->label() }}</span>
        </div>
        <a href="{{ route('pemanfaatan.show', $pemanfaatan) }}" class="btn btn-sm btn-primary">
            <i class="bi bi-box-arrow-up-right me-1"></i> Buka Halaman Detail
        </a>
    </div>

    <div class="row g-3 small mb-3">
        <div class="col-md-6">
            <div class="text-muted">OPD / Pengguna Barang</div>
            <div class="fw-semibold">{{ $pemanfaatan->opd?->nama ?? '-' }}</div>
            <div class="text-muted mt-2">Status Penguasaan</div>
            <div class="fw-semibold">{{ $pemanfaatan->status_penguasaan?->label() ?? '-' }}</div>
            <div class="text-muted mt-2">Mitra Pemanfaatan</div>
            <div class="fw-semibold">{{ $pemanfaatan->mitra?->nama_mitra ?? '-' }}</div>
        </div>
        <div class="col-md-6">
            <div class="text-muted">Nomor Perjanjian / SK Persetujuan</div>
            <div class="fw-semibold">{{ $pemanfaatan->nomor_perjanjian ?? '-' }} / {{ $pemanfaatan->nomor_sk_persetujuan ?? '-' }}</div>
            <div class="text-muted mt-2">Masa Berlaku</div>
            <div class="fw-semibold">
                {{ $pemanfaatan->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $pemanfaatan->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                ({{ $pemanfaatan->jangka_waktu_bulan }} bulan)
            </div>
            <div class="text-muted mt-2">Nilai Sewa / Kontribusi</div>
            <div class="fw-bold text-success font-monospace">
                @if($pemanfaatan->bentuk_pemanfaatan->hasImbalan())
                    Rp {{ number_format((float) $pemanfaatan->nilai_sewa_atau_kontribusi, 0, ',', '.') }}
                @else
                    Tanpa Imbalan (Pinjam Pakai)
                @endif
            </div>
        </div>
    </div>

    <h6 class="fw-bold small text-uppercase text-muted mb-2">Objek Aset BMD ({{ $pemanfaatan->objek->count() }})</h6>
    <ul class="list-group list-group-flush border rounded mb-3 small">
        @forelse($pemanfaatan->objek as $obj)
            <li class="list-group-item d-flex justify-content-between align-items-center">
                <div>
                    <span class="badge bg-light text-dark border me-1">{{ strtoupper($obj->jenis_aset) }}</span>
                    <strong>{{ $obj->nama_objek_snapshot }}</strong>
                    @if($obj->kode_aset_snapshot)
                        <span class="text-muted font-monospace ms-1">({{ $obj->kode_aset_snapshot }})</span>
                    @endif
                </div>
                <span class="text-muted">{{ ucfirst($obj->lingkup_pemanfaatan) }}{{ $obj->luas_dimanfaatkan_m2 ? ' · ' . number_format((float) $obj->luas_dimanfaatkan_m2, 2, ',', '.') . ' m²' : '' }}</span>
            </li>
        @empty
            <li class="list-group-item text-muted">Belum ada objek aset terdaftar.</li>
        @endforelse
    </ul>

    <div class="d-flex justify-content-between small text-muted">
        <span>Tahapan Tercatat: <strong>{{ $pemanfaatan->tahapan->count() }}</strong></span>
        <span>Setoran RKUD: <strong>{{ $pemanfaatan->pembayaran->count() }}</strong></span>
        <span>Dokumen Privat: <strong>{{ $pemanfaatan->dokumen->count() }}</strong></span>
    </div>
</div>
