@extends('layouts.app')

@section('content')
@php
    $unitHeaderShown = request()->routeIs('elabel.dynamic.*')
        && ! request()->routeIs('elabel.dynamic.dashboard')
        && auth()->check();
@endphp
<div class="container-fluid py-2 py-md-3 arsip-bidang-scope">
    <div class="mb-2">
        <h4 class="fw-bold text-navy mb-0 fs-5 fs-md-4"><i class="bi bi-box-arrow-in-left me-2 text-primary" aria-hidden="true"></i>Pengembalian Arsip Fisik</h4>
        <p class="text-secondary small mb-0 mt-1">
            @unless($unitHeaderShown)
                Unit Aktif: <strong>{{ $unit->kode }} — {{ $unit->nama }}</strong> ·
            @endunless
            Catat penerimaan kembali arsip fisik yang sedang dipinjam.
        </p>
    </div>

    @include('elabel.dynamic.partials.local-nav', ['section' => 'services'])

    <details class="card border-0 shadow-sm rounded-4 p-3 mb-3 arsip-help-details">
        <summary class="small fw-semibold text-secondary">
            <span><i class="bi bi-question-circle me-1" aria-hidden="true"></i>Panduan pengembalian arsip fisik</span>
        </summary>
        <ul class="small text-secondary mb-0 ps-3 mt-2">
            <li>Periksa kecocokan fisik dokumen dengan <strong>Nomor Register</strong> dan <strong>Box Asal</strong> sebelum memilih kondisi.</li>
            <li>Setelah klik <strong>Terima Kembali</strong>, status pinjaman berubah menjadi <em>Dikembalikan</em>, larangan pengeluaran arsip terbuka kembali, dan dokumen kembali siap untuk layanan berikutnya.</li>
        </ul>
    </details>

    <div class="card border-0 shadow-sm rounded-4 overflow-hidden" data-responsive-list="returns">
        <div class="d-none d-xl-flex align-items-center bg-light border-bottom px-3 py-2 small fw-semibold text-secondary">
            <div class="flex-grow-1 pe-2">Dokumen</div>
            <div style="width: 140px;" class="pe-2">Box Asal</div>
            <div style="width: 160px;" class="pe-2">Pemohon</div>
            <div style="width: 160px;" class="pe-2">Tenggat</div>
            <div style="width: 280px;" class="text-end">Catat Pengembalian</div>
        </div>

        <div class="p-3 p-xl-0 d-flex flex-column gap-2 gap-xl-0">
            @forelse($activeLoans as $loan)
                @php
                    $canReturn = $loan->item && (auth()->user()?->can('loan', $loan->item) ?? false);
                @endphp
                <div class="arsip-card-item border-xl-0 rounded-xl-0 border-bottom px-xl-3 py-xl-2 d-flex flex-column flex-xl-row align-items-xl-center gap-2 small">
                    <div class="flex-grow-1 pe-xl-2 arsip-break-anywhere">
                        <div class="d-flex justify-content-between align-items-start gap-2">
                            <span class="font-monospace fw-bold text-navy">{{ $loan->item?->register_no ?: '-' }}</span>
                            @if($loan->isOverdue())
                                <span class="badge bg-danger d-xl-none flex-shrink-0">Terlambat</span>
                            @endif
                        </div>
                        <div class="fw-semibold text-navy">{{ $loan->item?->nama_dokumen ?? '-' }}</div>
                        @if($loan->item?->nomor_dokumen)
                            <div class="text-secondary" style="font-size: 0.76rem;">No: {{ $loan->item->nomor_dokumen }}</div>
                        @endif
                    </div>
                    <div class="text-secondary font-monospace arsip-break-anywhere" style="min-width: 140px;">
                        <span class="d-xl-none text-body-secondary font-sans">Box Asal: </span>{{ $loan->item?->box?->nomor_box ?? '-' }}
                    </div>
                    <div class="text-secondary arsip-break-anywhere" style="min-width: 160px;">
                        <span class="d-xl-none text-body-secondary">Pemohon: </span>{{ $loan->requester_name }}
                    </div>
                    <div class="text-secondary text-nowrap" style="min-width: 160px;">
                        <span class="d-xl-none text-body-secondary">Tenggat: </span>{{ $loan->due_on?->format('d/m/Y') ?? 'Tanpa tenggat' }}
                        @if($loan->isOverdue())
                            <span class="badge bg-danger ms-1 d-none d-xl-inline-block">Terlambat</span>
                        @endif
                    </div>
                    <div class="text-xl-end arsip-return-action">
                        @if($canReturn)
                            <form method="POST" action="{{ route('elabel.dynamic.services.returned', $loan) }}" class="js-return-form d-flex flex-column flex-sm-row gap-2 align-items-stretch align-items-sm-center justify-content-xl-end">
                                @csrf
                                <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                                <label for="return-cond-{{ $loan->id }}" class="visually-hidden">Kondisi pengembalian untuk {{ $loan->item?->register_no }}</label>
                                <select id="return-cond-{{ $loan->id }}" name="return_condition" class="form-select form-select-sm arsip-touch-btn">
                                    <option value="baik">Kondisi Baik</option>
                                    <option value="rusak_ringan">Rusak Ringan</option>
                                    <option value="rusak_berat">Rusak Berat</option>
                                </select>
                                <button type="submit" class="btn btn-sm btn-primary text-nowrap arsip-touch-btn js-return-submit-btn">Terima Kembali</button>
                            </form>
                        @else
                            <span class="small text-secondary">Memerlukan izin layanan</span>
                        @endif
                    </div>
                </div>
            @empty
                <div class="text-center text-secondary py-4">Tidak ada pinjaman fisik aktif yang menunggu pengembalian.</div>
            @endforelse
        </div>

        @if($activeLoans->hasPages())
            <div class="card-footer bg-white border-0">{{ $activeLoans->links() }}</div>
        @endif
    </div>
</div>
<script>
document.addEventListener('DOMContentLoaded', function () {
    document.querySelectorAll('.js-return-form').forEach(function (form) {
        let submitting = false;
        form.addEventListener('submit', function (ev) {
            if (submitting) {
                ev.preventDefault();
                return;
            }
            submitting = true;
            const btn = form.querySelector('.js-return-submit-btn');
            if (btn) {
                btn.disabled = true;
                btn.textContent = 'Menyimpan...';
            }
        });
    });
});
</script>
@endsection
