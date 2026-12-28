@php
    $isCardLayout = (bool) ($isCard ?? false);
    $isScan = $loan->jenis_layanan === 'scan_digital';
    $approveLabel = $isScan ? 'Selesaikan Scan' : 'Setujui Pinjam';
    $approveUrl = route('elabel.dynamic.services.approve', $loan);
    $rejectUrl = route('elabel.dynamic.services.reject', $loan);
    $cancelUrl = request()->fullUrl();
    $registerNo = $loan->item?->register_no ?: '-';
    $docName = $loan->item?->nama_dokumen ?? '-';
    $requesterName = $loan->requester_name ?? '-';
    $purposeText = $loan->keperluan ?? '-';
    $approveConfirmHeading = $isScan ? 'Konfirmasi Selesaikan Scan' : 'Konfirmasi Setujui Pinjam Fisik';
    $approveConfirmNote = $isScan
        ? 'Permintaan scan digital akan ditandai selesai tanpa pengembalian fisik.'
        : 'Pinjaman fisik menjadi aktif dan wajib dicatat kembali di tab Pengembalian.';
    $approveSubmitText = $isScan ? 'Ya, Selesaikan Scan' : 'Ya, Setujui Pinjam Fisik';
    $noteIdPrefix = ($isCardLayout ? 'card' : 'tbl').'-loan-'.$loan->id;
    $errLoanId = (string) ($decisionErrorLoanId ?? '');
    $errAction = (string) ($decisionErrorAction ?? '');
    $isThisApproveError = $errLoanId === (string) $loan->id && $errAction === 'approve';
    $isThisRejectError = $errLoanId === (string) $loan->id && $errAction === 'reject';
@endphp

@if($loan->status_persetujuan === 'pending' && $canDecide)
    {{-- Jalur JS aktif: disembunyikan default (d-none) agar tidak tampil sebagai tombol mati saat JS nonaktif --}}
    <div class="{{ $isCardLayout ? 'd-flex flex-wrap gap-2 mt-2' : 'd-inline-flex gap-1' }} d-none js-loan-decision-js-group">
        <button type="button"
                class="btn btn-sm btn-success {{ $isCardLayout ? 'flex-grow-1 arsip-touch-btn' : '' }} js-loan-decision-btn"
                data-loan-id="{{ $loan->id }}"
                data-decision="approve"
                data-service-code="{{ $loan->jenis_layanan }}"
                data-action="{{ $approveUrl }}"
                data-register="{{ $registerNo }}"
                data-doc-name="{{ $docName }}"
                data-requester="{{ $requesterName }}"
                data-purpose="{{ $purposeText }}"
                data-service-type="{{ $jenisLabel }}"
                data-due="{{ $dueFormatted }}">
            {{ $approveLabel }}
        </button>
        <button type="button"
                class="btn btn-sm btn-outline-danger {{ $isCardLayout ? 'flex-grow-1 arsip-touch-btn' : '' }} js-loan-decision-btn"
                data-loan-id="{{ $loan->id }}"
                data-decision="reject"
                data-service-code="{{ $loan->jenis_layanan }}"
                data-action="{{ $rejectUrl }}"
                data-register="{{ $registerNo }}"
                data-doc-name="{{ $docName }}"
                data-requester="{{ $requesterName }}"
                data-purpose="{{ $purposeText }}"
                data-service-type="{{ $jenisLabel }}"
                data-due="{{ $dueFormatted }}">
            Tolak
        </button>
    </div>

    {{-- Jalur tanpa JS: kontrol native <details> dengan ringkasan konfirmasi, catatan opsional, POST, dan Batal --}}
    <noscript>
        <div class="d-flex flex-column gap-2 {{ $isCardLayout ? 'mt-2' : 'text-start' }} arsip-nojs-decision-group" data-nojs-loan-decision="{{ $loan->id }}">
            <details class="arsip-nojs-decision-details" @if($isThisApproveError) open @endif>
                <summary class="btn btn-sm btn-success {{ $isCardLayout ? 'w-100 arsip-touch-btn' : '' }}">
                    {{ $approveLabel }}
                </summary>
                <form method="POST" action="{{ $approveUrl }}" class="border rounded-3 p-2 mt-2 bg-body-tertiary small text-wrap">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="_form_context" value="loan_decision">
                    <input type="hidden" name="_decision_loan_id" value="{{ $loan->id }}">
                    <input type="hidden" name="_decision_action" value="approve">
                    <div class="fw-bold text-navy mb-1">{{ $approveConfirmHeading }}</div>
                    <div class="text-secondary mb-2">{{ $approveConfirmNote }}</div>
                    <div class="mb-2 border-top pt-1">
                        <div><strong>Dokumen:</strong> <span class="font-monospace">{{ $registerNo }}</span> — {{ $docName }}</div>
                        <div><strong>Pemohon:</strong> {{ $requesterName }} · <strong>Tenggat:</strong> {{ $dueFormatted }}</div>
                    </div>
                    <div class="mb-2">
                        <label for="{{ $noteIdPrefix }}-approve-note" class="form-label small fw-semibold mb-1">Catatan Admin (opsional)</label>
                        <textarea id="{{ $noteIdPrefix }}-approve-note" name="catatan_admin" rows="2" maxlength="1000" class="form-control form-control-sm {{ $isThisApproveError && $errors->has('catatan_admin') ? 'is-invalid' : '' }}" placeholder="Catatan persetujuan...">{{ $isThisApproveError ? old('catatan_admin') : '' }}</textarea>
                        @if($isThisApproveError)
                            @error('catatan_admin')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-success">{{ $approveSubmitText }}</button>
                        <a href="{{ $cancelUrl }}" class="btn btn-sm btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </details>

            <details class="arsip-nojs-decision-details" @if($isThisRejectError) open @endif>
                <summary class="btn btn-sm btn-outline-danger {{ $isCardLayout ? 'w-100 arsip-touch-btn' : '' }}">
                    Tolak
                </summary>
                <form method="POST" action="{{ $rejectUrl }}" class="border rounded-3 p-2 mt-2 bg-body-tertiary small text-wrap">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="_form_context" value="loan_decision">
                    <input type="hidden" name="_decision_loan_id" value="{{ $loan->id }}">
                    <input type="hidden" name="_decision_action" value="reject">
                    <div class="fw-bold text-danger mb-1">Konfirmasi Penolakan Layanan</div>
                    <div class="text-secondary mb-2">Permohonan ini akan ditolak dan tidak dapat diproses ulang.</div>
                    <div class="mb-2 border-top pt-1">
                        <div><strong>Dokumen:</strong> <span class="font-monospace">{{ $registerNo }}</span> — {{ $docName }}</div>
                        <div><strong>Pemohon:</strong> {{ $requesterName }}</div>
                    </div>
                    <div class="mb-2">
                        <label for="{{ $noteIdPrefix }}-reject-note" class="form-label small fw-semibold mb-1">Alasan Penolakan (wajib)</label>
                        <textarea id="{{ $noteIdPrefix }}-reject-note" required name="catatan_admin" rows="2" maxlength="1000" class="form-control form-control-sm {{ $isThisRejectError && $errors->has('catatan_admin') ? 'is-invalid' : '' }}" placeholder="Alasan penolakan...">{{ $isThisRejectError ? old('catatan_admin') : '' }}</textarea>
                        @if($isThisRejectError)
                            @error('catatan_admin')
                                <div class="invalid-feedback d-block">{{ $message }}</div>
                            @enderror
                        @endif
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="submit" class="btn btn-sm btn-danger">Ya, Tolak Permohonan</button>
                        <a href="{{ $cancelUrl }}" class="btn btn-sm btn-outline-secondary">Batal</a>
                    </div>
                </form>
            </details>
        </div>
    </noscript>
@elseif($loan->status_persetujuan === 'approved' && ! $isScan && $canDecide)
    @if($isCardLayout)
        <div class="mt-2">
            <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-sm btn-outline-primary w-100 arsip-touch-btn">
                Terima Kembali Fisik
            </a>
        </div>
    @else
        <a href="{{ route('elabel.dynamic.returns.index') }}" class="btn btn-sm btn-outline-primary">
            Terima Kembali
        </a>
    @endif
@elseif($loan->status_persetujuan === 'approved' && $isScan)
    <span class="small text-success-emphasis fw-semibold {{ $isCardLayout ? 'd-block mt-1' : '' }}">Scan selesai</span>
@elseif($loan->status_persetujuan === 'returned')
    @if(! $isCardLayout)
        <span class="small text-secondary">Sudah dikembalikan</span>
    @endif
@else
    @if(! $isCardLayout)
        <span class="small text-muted">-</span>
    @endif
@endif
