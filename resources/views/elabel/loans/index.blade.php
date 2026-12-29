@extends('layouts.app')

@section('title', 'Peminjaman & Request Scan - eLABEL')

@section('content')
<div class="container-fluid px-0">

    <div class="d-flex flex-column flex-lg-row justify-content-between align-items-lg-center mb-4 gap-3 flex-wrap">
        <div>
            <nav aria-label="breadcrumb">
                <ol class="breadcrumb mb-1 small">
                    <li class="breadcrumb-item"><a href="{{ route('home') }}" class="text-decoration-none text-secondary">Dashboard</a></li>
                    <li class="breadcrumb-item"><a href="{{ route('elabel.dashboard') }}" class="text-decoration-none text-secondary">eLABEL</a></li>
                    <li class="breadcrumb-item active text-navy fw-medium" aria-current="page">Peminjaman & Request Scan</li>
                </ol>
            </nav>
            <h4 class="fw-bold text-navy mb-0">Permintaan Scan & Peminjaman Fisik BPKB</h4>
        </div>
        <div class="d-flex gap-2 flex-wrap">
            <button type="button" class="btn btn-warning text-dark shadow-sm fw-semibold d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#manualRequestModal" data-default-loan-type="pinjam_fisik">
                <i class="bi bi-box-arrow-right"></i> Catat Pinjam Fisik
            </button>
            <button type="button" class="btn btn-primary shadow-sm fw-medium d-flex align-items-center gap-2" data-bs-toggle="modal" data-bs-target="#manualRequestModal" data-default-loan-type="scan_digital">
                <i class="bi bi-plus-lg"></i> Permintaan Scan Manual
            </button>
        </div>
    </div>

    <div class="card border-0 shadow-sm rounded-4">
        <div class="card-header bg-white border-0 py-3 px-4">
            <form action="{{ route('elabel.peminjaman.index') }}" method="GET" class="row g-2 align-items-center">
                <div class="col-md-5">
                    <div class="input-group">
                        <span class="input-group-text bg-white border-end-0"><i class="bi bi-search text-secondary"></i></span>
                        <input type="text" name="q" value="{{ $searchQuery ?? '' }}" class="form-control border-start-0 shadow-none" placeholder="Cari pemohon, instansi, no. polisi, no. BPKB...">
                    </div>
                </div>
                <div class="col-md-3">
                    <select name="loan_type" class="form-select">
                        <option value="">-- Semua Jenis Layanan --</option>
                        <option value="scan_digital" {{ ($loanTypeFilter ?? '') === 'scan_digital' ? 'selected' : '' }}>Request Scan PDF</option>
                        <option value="pinjam_fisik" {{ ($loanTypeFilter ?? '') === 'pinjam_fisik' ? 'selected' : '' }}>Pinjam Fisik BPKB</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <select name="status" class="form-select">
                        <option value="">-- Semua Status --</option>
                        <option value="Menunggu" {{ ($statusFilter ?? '') === 'Menunggu' ? 'selected' : '' }}>Menunggu</option>
                        <option value="Disetujui" {{ ($statusFilter ?? '') === 'Disetujui' ? 'selected' : '' }}>Disetujui (Scan)</option>
                        <option value="Dipinjam" {{ ($statusFilter ?? '') === 'Dipinjam' ? 'selected' : '' }}>Dipinjam (Fisik)</option>
                        <option value="Dikembalikan" {{ ($statusFilter ?? '') === 'Dikembalikan' ? 'selected' : '' }}>Dikembalikan</option>
                        <option value="Ditolak" {{ ($statusFilter ?? '') === 'Ditolak' ? 'selected' : '' }}>Ditolak</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary w-100 fw-medium">Filter</button>
                    <a href="{{ route('elabel.peminjaman.index') }}" class="btn btn-light border bg-white" title="Reset Filter"><i class="bi bi-arrow-clockwise"></i></a>
                </div>
            </form>
        </div>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0">
                <thead class="table-light">
                    <tr>
                        <th class="py-3 px-4 text-center" style="width: 50px;">No.</th>
                        <th class="py-3">Pemohon</th>
                        <th class="py-3">Dokumen BPKB</th>
                        <th class="py-3">Jenis & Jadwal</th>
                        <th class="py-3 text-center">Status</th>
                        <th class="py-3 px-4 text-center" style="width: 240px;">Aksi</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse($items as $loan)
                        @php
                            $pemohon = $loan->requester_name ?: ($loan->requester->name ?? 'Pemohon Eksternal');
                            $instansi = $loan->opdSipat->nama ?? ($loan->requester_org ?: '-');
                            // Saat ditolak, note berisi alasan penolakan dari petugas.
                            $keperluan = $loan->status === 'Ditolak' ? $loan->requester_note : $loan->note;
                            if (in_array($keperluan, ['Peminjaman fisik BPKB dicatat oleh admin.', 'Permintaan scan manual oleh admin.'], true)) {
                                $keperluan = null;
                            }
                            $keperluan = $keperluan ?: $loan->requester_note;
                        @endphp
                        <tr>
                            <td class="px-4 text-center fw-medium text-secondary">{{ $loop->iteration }}</td>
                            <td>
                                <div class="fw-bold text-navy">{{ $pemohon }}</div>
                                <div class="small text-secondary">{{ $instansi }} · {{ $loan->requester_phone ?: '-' }}</div>
                                @if($keperluan)
                                    <div class="small text-muted mt-1">{{ Str::limit($keperluan, 50) }}</div>
                                @elseif($loan->status === 'Ditolak' && $loan->note)
                                    <div class="small text-danger mt-1">Ditolak · {{ Str::limit($loan->note, 50) }}</div>
                                @endif
                            </td>
                            <td>
                                @if($loan->bpkb)
                                    <div class="fw-semibold text-dark"><i class="bi bi-card-heading text-primary me-1"></i> BPKB {{ $loan->bpkb->plate_number }}</div>
                                    <div class="small text-secondary">Tahun {{ $loan->bpkb->year }} · Box {{ $loan->bpkb->box->box_code ?? '-' }}</div>
                                @else
                                    <div class="text-secondary">-</div>
                                @endif
                            </td>
                            <td>
                                @if($loan->isPhysicalLoan())
                                    <span class="badge bg-warning bg-opacity-25 text-dark border border-warning px-2 py-1 mb-1">
                                        <i class="bi bi-box-arrow-right me-1"></i> Pinjam Fisik
                                    </span>
                                    <div class="small text-dark">
                                        Pinjam: {{ $loan->tanggal_pinjam ? $loan->tanggal_pinjam->format('d M Y') : ($loan->requested_at ? $loan->requested_at->format('d M Y') : '-') }}
                                    </div>
                                    @if($loan->tanggal_rencana_kembali)
                                        <div class="small {{ $loan->isOverdue() ? 'text-danger fw-bold' : 'text-secondary' }}">
                                            Target: {{ $loan->tanggal_rencana_kembali->format('d M Y') }}
                                            @if($loan->isOverdue())
                                                <span class="badge bg-danger ms-1">Terlambat</span>
                                            @endif
                                        </div>
                                    @endif
                                    @if($loan->tanggal_kembali_aktual)
                                        <div class="small text-success">
                                            Kembali: {{ $loan->tanggal_kembali_aktual->format('d M Y H:i') }}
                                        </div>
                                    @endif
                                @else
                                    <span class="badge bg-info bg-opacity-10 text-info border border-info border-opacity-25 px-2 py-1 mb-1">
                                        <i class="bi bi-file-earmark-pdf me-1"></i> Scan Digital
                                    </span>
                                    <div class="small text-secondary">{{ $loan->requested_at ? $loan->requested_at->format('d M Y H:i') : '-' }}</div>
                                @endif
                            </td>
                            <td class="text-center">
                                @if($loan->status === 'Disetujui')
                                    <span class="badge bg-success bg-opacity-10 text-success border border-success border-opacity-25 px-3 py-1 rounded-pill fw-medium">Disetujui</span>
                                @elseif($loan->status === 'Dipinjam')
                                    <span class="badge bg-warning bg-opacity-25 text-dark border border-warning px-3 py-1 rounded-pill fw-semibold">Dipinjam</span>
                                @elseif($loan->status === 'Dikembalikan')
                                    <span class="badge bg-primary bg-opacity-10 text-primary border border-primary border-opacity-25 px-3 py-1 rounded-pill fw-medium">Dikembalikan</span>
                                @elseif($loan->status === 'Ditolak')
                                    <span class="badge bg-danger bg-opacity-10 text-danger border border-danger border-opacity-25 px-3 py-1 rounded-pill fw-medium">Ditolak</span>
                                @else
                                    <span class="badge bg-secondary bg-opacity-10 text-secondary border border-secondary border-opacity-25 px-3 py-1 rounded-pill fw-medium">Menunggu</span>
                                @endif
                            </td>
                            <td class="px-4 text-center">
                                <div class="d-flex justify-content-center gap-1 flex-wrap">
                                    <button type="button" class="btn btn-sm btn-outline-primary fw-medium text-nowrap"
                                            data-bs-toggle="modal" data-bs-target="#loanDetailModal"
                                            data-detail-id="loanDetail{{ $loan->id }}"
                                            aria-label="Lihat detail {{ $pemohon }} · {{ $loan->bpkb->plate_number ?? 'BPKB' }}">
                                        <i class="bi bi-eye me-1" aria-hidden="true"></i>Detail
                                    </button>
                                    <template id="loanDetail{{ $loan->id }}">
                                        @include('elabel.loans.detail')
                                    </template>
                                    @if($loan->status === 'Menunggu')
                                        <form action="{{ route('elabel.peminjaman.approve', $loan->id) }}" method="POST" class="d-inline">
                                            @csrf
                                            <button type="submit" class="btn btn-sm btn-success fw-medium px-2" title="Setujui">
                                                <i class="bi bi-check-lg"></i> Setujui
                                            </button>
                                        </form>

                                        <button type="button" class="btn btn-sm btn-outline-danger fw-medium px-2" data-bs-toggle="modal" data-bs-target="#rejectModal{{ $loan->id }}" title="Tolak">
                                            <i class="bi bi-x-lg"></i> Tolak
                                        </button>
                                    @endif

                                    @if($loan->status === 'Disetujui' && !$loan->isPhysicalLoan())
                                        <a href="{{ route('elabel.peminjaman.download', $loan->id) }}" class="btn btn-sm btn-primary fw-medium px-2" title="Download Scan Watermark">
                                            <i class="bi bi-download"></i> PDF
                                        </a>
                                    @endif

                                    @if($loan->isPhysicalLoan() && $loan->status === 'Dipinjam')
                                        <button type="button" class="btn btn-sm btn-success fw-medium px-2" data-bs-toggle="modal" data-bs-target="#returnModal{{ $loan->id }}" title="Proses Pengembalian BPKB">
                                            <i class="bi bi-arrow-return-left"></i> Kembalikan
                                        </button>
                                    @endif

                                    @if($loan->ba_pinjam_path)
                                        <a href="{{ route('elabel.peminjaman.view-ba', ['id' => $loan->id, 'type' => 'pinjam']) }}" target="_blank" class="btn btn-sm btn-light border text-info" title="Lihat Bukti Pinjam">
                                            <i class="bi bi-paperclip"></i>
                                        </a>
                                    @endif

                                    @if($loan->ba_kembali_path)
                                        <a href="{{ route('elabel.peminjaman.view-ba', ['id' => $loan->id, 'type' => 'kembali']) }}" target="_blank" class="btn btn-sm btn-light border text-success" title="Lihat Bukti Pengembalian">
                                            <i class="bi bi-file-earmark-check"></i>
                                        </a>
                                    @endif

                                    @if(!$loan->isPhysicalLoan())
                                        <form action="{{ route('elabel.peminjaman.destroy', $loan->id) }}" method="POST" class="d-inline delete-confirm">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-light border text-danger" title="Hapus">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    @endif
                                </div>

                                <!-- REJECT MODAL -->
                                @if($loan->status === 'Menunggu')
                                    <div class="modal fade" id="rejectModal{{ $loan->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content rounded-4 border-0 shadow">
                                                <form action="{{ route('elabel.peminjaman.reject', $loan->id) }}" method="POST">
                                                    @csrf
                                                    <div class="modal-header border-bottom px-4 py-3">
                                                        <h5 class="modal-title fw-bold text-navy"><i class="bi bi-x-circle text-danger me-2"></i> Tolak Permintaan</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4 text-start">
                                                        <div class="mb-3">
                                                            <label class="form-label fw-semibold small">Alasan Penolakan</label>
                                                            <textarea name="note" class="form-control" rows="3" placeholder="Masukkan alasan penolakan..."></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                                                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-danger fw-semibold">Tolak Permintaan</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                @endif

                                <!-- RETURN MODAL (PINJAM FISIK) -->
                                @if($loan->isPhysicalLoan() && $loan->status === 'Dipinjam')
                                    <div class="modal fade" id="returnModal{{ $loan->id }}" tabindex="-1" aria-hidden="true">
                                        <div class="modal-dialog modal-dialog-centered">
                                            <div class="modal-content rounded-4 border-0 shadow">
                                                <form action="{{ route('elabel.peminjaman.return', $loan->id) }}" method="POST" enctype="multipart/form-data">
                                                    @csrf
                                                    <div class="modal-header border-bottom px-4 py-3">
                                                        <h5 class="modal-title fw-bold text-navy"><i class="bi bi-arrow-return-left text-success me-2"></i> Pengembalian BPKB Fisik</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body p-4 text-start">
                                                        <div class="alert alert-success border-0 bg-success bg-opacity-10 text-dark small mb-3">
                                                            BPKB <strong>{{ $loan->bpkb->plate_number ?? '-' }}</strong> yang dipinjam oleh <strong>{{ $loan->requester_name }}</strong> akan dikembalikan ke status <strong>Tersedia</strong>.
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label fw-semibold small">Catatan Pengembalian</label>
                                                            <textarea name="return_note" class="form-control" rows="2" placeholder="Kondisi berkas saat dikembalikan..."></textarea>
                                                        </div>
                                                        <div class="mb-3">
                                                            <label class="form-label fw-semibold small">Bukti / Tanda Terima Pengembalian (Opsional, PDF/JPG/PNG Max 5MB)</label>
                                                            <input type="file" name="ba_kembali" class="form-control" accept=".pdf,.jpg,.jpeg,.png">
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                                                        <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                                                        <button type="submit" class="btn btn-success fw-semibold">Konfirmasi Pengembalian</button>
                                                    </div>
                                                </form>
                                            </div>
                                        </div>
                                    </div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="text-center py-5 text-secondary">
                                <i class="bi bi-inbox fs-2 d-block mb-2"></i> Belum ada riwayat permohonan scan atau peminjaman fisik.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>

<div class="modal fade" id="loanDetailModal" tabindex="-1" aria-labelledby="loanDetailTitle" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable">
        <div class="modal-content rounded-4 border-0 shadow">
            <div class="modal-header px-4">
                <h5 class="modal-title fw-bold text-navy" id="loanDetailTitle">Detail Peminjaman BPKB</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
            </div>
            <div class="modal-body p-4 text-break"></div>
            <div class="modal-footer px-4">
                <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Tutup</button>
            </div>
        </div>
    </div>
</div>

<!-- MANUAL REQUEST / PHYSICAL LOAN MODAL -->
<div class="modal fade" id="manualRequestModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content rounded-4 border-0 shadow">
            <form action="{{ route('elabel.peminjaman.store-manual') }}" method="POST" enctype="multipart/form-data">
                @csrf
                <div class="modal-header border-bottom px-4 py-3">
                    <h5 class="modal-title fw-bold text-navy"><i class="bi bi-plus-lg text-primary me-2"></i> Catat Permintaan Scan / Pinjam Fisik</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Jenis Layanan <span class="text-danger">*</span></label>
                        <select name="loan_type" id="loanTypeSelect" class="form-select" required>
                            <option value="scan_digital">Request Scan PDF (Digital ber-Watermark)</option>
                            <option value="pinjam_fisik">Peminjaman Fisik BPKB (Status berubah menjadi Dipinjam)</option>
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Pilih BPKB <span class="text-danger">*</span></label>
                        <select name="bpkb_id" class="form-select" required>
                            <option value="">-- Pilih BPKB Tersedia --</option>
                            @foreach($availableBpkb as $b)
                                <option value="{{ $b->id }}">{{ $b->plate_number }} (Tahun {{ $b->year }} - Box {{ $b->box->box_code ?? '-' }})</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Nama Pemohon / Peminjam <span class="text-danger">*</span></label>
                        <input type="text" name="requester_name" class="form-control" placeholder="Nama Pemohon" required>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Dinas / OPD (Internal SIPAT)</label>
                        <select name="sipat_opd_id" class="form-select">
                            <option value="">-- Pilih Dinas / OPD (Jika Internal) --</option>
                            @foreach($opds as $opd)
                                <option value="{{ $opd->id }}">{{ $opd->nama }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Instansi / Organisasi (Eksternal / Lainnya)</label>
                        <input type="text" name="requester_org" class="form-control" placeholder="Inspektorat / BPK / Kejaksaan (diisi jika bukan OPD internal)">
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">No. HP Pemohon</label>
                        <input type="text" name="requester_phone" class="form-control" placeholder="08XXXXXXXXXX">
                    </div>

                    <div id="physicalLoanFields" class="d-none border rounded-3 p-3 mb-3 bg-light">
                        <div class="small fw-bold text-navy mb-2"><i class="bi bi-calendar-event me-1"></i> Detail Peminjaman Fisik</div>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Tanggal Pinjam</label>
                                <input type="date" name="tanggal_pinjam" class="form-control form-control-sm" value="{{ date('Y-m-d') }}">
                            </div>
                            <div class="col-6">
                                <label class="form-label fw-semibold small">Target Kembali</label>
                                <input type="date" name="tanggal_rencana_kembali" class="form-control form-control-sm">
                            </div>
                        </div>
                        <div>
                            <label class="form-label fw-semibold small">Tanda Terima / BA Peminjaman (PDF/JPG/PNG Max 5MB)</label>
                            <input type="file" name="ba_pinjam" class="form-control form-control-sm" accept=".pdf,.jpg,.jpeg,.png">
                        </div>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Catatan / Peruntukan</label>
                        <textarea name="note" class="form-control" rows="2" placeholder="Keperluan perpanjangan STNK / pemeriksaan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer border-top px-4 py-3 bg-light rounded-bottom-4">
                    <button type="button" class="btn btn-light border" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-primary fw-semibold">Simpan & Proses</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const detailModal = document.getElementById('loanDetailModal');
    detailModal.addEventListener('show.bs.modal', function (event) {
        const template = document.getElementById(event.relatedTarget?.dataset.detailId);
        if (!template) {
            event.preventDefault();
            return;
        }
        const body = detailModal.querySelector('.modal-body');
        body.replaceChildren(template.content.cloneNode(true));
        body.scrollTop = 0;
    });

    const loanTypeSelect = document.getElementById('loanTypeSelect');
    const physicalFields = document.getElementById('physicalLoanFields');
    const modalEl = document.getElementById('manualRequestModal');

    function syncPhysicalFields() {
        if (!loanTypeSelect || !physicalFields) return;
        if (loanTypeSelect.value === 'pinjam_fisik') {
            physicalFields.classList.remove('d-none');
        } else {
            physicalFields.classList.add('d-none');
        }
    }

    if (loanTypeSelect) {
        loanTypeSelect.addEventListener('change', syncPhysicalFields);
    }

    if (modalEl) {
        modalEl.addEventListener('show.bs.modal', function (event) {
            const trigger = event.relatedTarget;
            const defaultType = trigger ? trigger.getAttribute('data-default-loan-type') : null;
            if (defaultType && loanTypeSelect) {
                loanTypeSelect.value = defaultType;
            }
            syncPhysicalFields();
        });
    }
});
</script>
@endsection
