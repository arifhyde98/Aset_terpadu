<div class="d-flex align-items-center justify-content-between gap-2 flex-wrap mb-3">
    <span class="fw-semibold">{{ $loan->isPhysicalLoan() ? 'Pinjam Fisik' : 'Scan Digital' }}</span>
    <span class="badge rounded-pill bg-secondary">{{ $loan->status }}</span>
</div>
<div class="bg-primary bg-opacity-10 border-start border-4 border-primary rounded-3 p-3 mb-3">
    <div class="small text-primary fw-semibold mb-1">{{ $loan->isPhysicalLoan() ? 'Keperluan peminjaman' : 'Keperluan permintaan scan' }}</div>
    <div class="fw-medium" style="white-space: pre-wrap">{{ $keperluan ?: 'Keperluan belum dicatat.' }}</div>
</div>
<dl class="row g-3 mb-0">
    @php
        $fields = [
            'Pemohon' => $pemohon,
            'Admin penginput' => $loan->creationLog?->user?->name ?? 'Tidak tercatat',
            'Instansi / OPD' => $instansi,
            'No. telepon' => $loan->requester_phone,
            'No. polisi' => $loan->bpkb->plate_number ?? null,
            'No. BPKB' => $loan->bpkb->no_bpkb ?? null,
            'Kode boks' => $loan->bpkb->box->box_code ?? null,
        ];
        if (!$loan->creationLog?->user && $loan->approver) {
            $fields['Admin pemroses'] = $loan->approver->name;
        }
        if ($loan->isPhysicalLoan()) {
            $fields['Tanggal pinjam'] = ($loan->tanggal_pinjam ?? $loan->requested_at)?->format('d M Y');
            $fields['Target kembali'] = $loan->tanggal_rencana_kembali?->format('d M Y');
            if ($loan->tanggal_kembali_aktual) {
                $fields['Dikembalikan'] = $loan->tanggal_kembali_aktual->format('d M Y H:i');
            }
        } else {
            $fields['Tanggal permintaan'] = $loan->requested_at?->format('d M Y H:i');
        }
    @endphp
    @foreach($fields as $label => $value)
        <div class="col-6">
            <dt class="small text-secondary fw-normal">{{ $label }}</dt>
            <dd class="mb-0 fw-semibold">{{ $value ?: '—' }}</dd>
        </div>
    @endforeach
    @if($loan->requester_note && $loan->requester_note !== $keperluan)
        <div class="col-12">
            <dt class="small text-secondary">Catatan pemohon</dt>
            <dd class="mb-0" style="white-space: pre-wrap">{{ $loan->requester_note }}</dd>
        </div>
    @endif
    @if($loan->status === 'Ditolak' || $loan->return_note)
        <div class="col-12">
            <dt class="small text-secondary">{{ $loan->status === 'Ditolak' ? 'Alasan penolakan' : 'Catatan pengembalian' }}</dt>
            <dd class="mb-0" style="white-space: pre-wrap">{{ $loan->status === 'Ditolak' ? ($loan->note ?: '—') : $loan->return_note }}</dd>
        </div>
    @endif
</dl>
