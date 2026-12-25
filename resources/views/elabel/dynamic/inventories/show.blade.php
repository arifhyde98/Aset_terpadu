@extends('layouts.app')

@section('content')
@php
    $snap = $inventory->expected_box_snapshot ?? [];
    $boxNomor = $inventory->box?->nomor_box ?? ($snap['nomor_box'] ?? '-');
    $boxLocation = (!empty($snap['room_kode']) || !empty($snap['rack_kode']))
        ? (($snap['room_kode'] ?? '-') . ' / ' . ($snap['rack_kode'] ?? '-') . ' / Tingkat ' . ($snap['shelf_no'] ?? 1))
        : ($snap['lokasi_rak'] ?? ($inventory->box?->lokasi_rak ?? 'Belum ditempatkan'));
    $total = (int) ($summary['total_visible'] ?? 0);
    $checked = (int) ($summary['checked'] ?? 0);
    $unchecked = (int) ($summary['unchecked'] ?? 0);
    $pct = (int) ($summary['progress_percent'] ?? 0);
    $disc = (int) ($summary['discrepancy_count'] ?? 0);
    $allChecked = (bool) ($summary['all_checked'] ?? false);
    $allComplete = (bool) ($summary['all_complete'] ?? false);
@endphp

<div class="container-fluid py-3">
    {{-- Header Sesi --}}
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-3">
        <div>
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <h4 class="fw-bold mb-0 font-monospace">{{ $inventory->kode }}</h4>
                @if($inventory->isOpen())
                    <span class="badge bg-primary-subtle text-primary-emphasis border border-primary-subtle">Berjalan</span>
                @else
                    <span class="badge bg-success-subtle text-success-emphasis border border-success-subtle">
                        <i class="bi bi-lock-fill me-1"></i>Selesai &amp; Terkunci
                    </span>
                @endif
            </div>
            <p class="text-body-secondary small mb-0">
                Unit {{ $unit->kode }} · Box <strong class="font-monospace">{{ $boxNomor }}</strong> · {{ $boxLocation }}
            </p>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <a href="{{ route('elabel.dynamic.inventories.index') }}" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-arrow-left me-1"></i>Daftar Stock Opname
            </a>
            <button type="button" class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalInventoryGuide">
                <i class="bi bi-question-circle me-1"></i>Panduan
            </button>
            @if($inventory->isOpen())
                <button type="button"
                    class="btn btn-sm {{ $canClose ? 'btn-success' : 'btn-outline-secondary' }}"
                    id="btnOpenCloseSession"
                    @disabled(! $canClose)
                    title="{{ $canClose ? 'Tutup dan kunci sesi pemeriksaan' : 'Periksa kembali hasil dan izin Anda sebelum menutup sesi.' }}">
                    <i class="bi bi-lock me-1"></i>Tutup Pemeriksaan
                </button>
            @endif
        </div>
    </div>

    {{-- Panduan Langkah Berikutnya Kontekstual (non-.alert agar tidak auto-close) --}}
    <div class="bg-info-subtle text-info-emphasis border border-info-subtle rounded-4 p-3 mb-3 small">
        @if($inventory->isClosed())
            <i class="bi bi-lock-fill me-1"></i>
            <strong>Sesi Stock Opname telah ditutup dan dikunci</strong> pada {{ $inventory->closed_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA oleh <strong>{{ $inventory->closer?->name ?? '-' }}</strong>. Hasil pemeriksaan tersimpan permanen dan tidak mengubah lokasi dokumen induk secara otomatis.
        @elseif($summary['has_unreviewed_drift'])
            <strong>Perlu tinjauan ulang.</strong> Periksa kembali baris bertanda perubahan dan tinjau dokumen masuk sebelum menutup sesi.
        @elseif($total === 0)
            Tidak ada baris pemeriksaan yang dapat Anda lihat. Periksa fisik box dan catat temuan sebelum menutup sesi sesuai izin Anda.
        @elseif(! $allChecked)
            <i class="bi bi-clipboard2-pulse me-1"></i>
            <strong>Langkah berikutnya:</strong> Masih terdapat <strong>{{ $unchecked }} dokumen belum diperiksa</strong>. Klik tombol <em>Periksa</em> pada tiap dokumen; setiap hasil langsung tersimpan dan sesi dapat dilanjutkan kapan saja.
        @elseif(! $canCloseCoverage)
            Pemeriksaan dalam izin Anda selesai. Hubungi pengelola unit untuk menutup sesi.
        @elseif($allComplete)
            <i class="bi bi-check-circle-fill me-1"></i>
            <strong>Pemeriksaan 100% selesai tanpa selisih.</strong> Seluruh {{ $total }} dokumen dalam izin Anda ditemukan lengkap. Tinjau kembali hasil lalu klik <strong>Tutup Pemeriksaan</strong> untuk mengunci sesi.
        @else
            <i class="bi bi-exclamation-triangle-fill me-1"></i>
            <strong>Pemeriksaan 100% selesai dengan {{ $disc }} selisih.</strong> Progres pemeriksaan sudah penuh, namun terdapat selisih (dipinjam, salah lokasi, rusak, atau tidak ditemukan). Anda tetap dapat menutup sesi untuk dokumentasi tindak lanjut.
        @endif
    </div>

    @if(session('success'))
        <div class="alert alert-success alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-check-circle me-1"></i>{{ session('success') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if(session('error'))
        <div class="alert alert-danger alert-dismissible fade show rounded-3 small" role="alert">
            <i class="bi bi-exclamation-triangle me-1"></i>{{ session('error') }}
            <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
        </div>
    @endif
    @if($errors->any())
        <div class="bg-danger-subtle text-danger-emphasis border border-danger-subtle rounded-3 p-3 mb-3 small">
            <ul class="mb-0 ps-3">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if($canCloseCoverage && ($inventory->notes || $inventory->closing_notes))
        <div class="card p-3 mb-3 small text-break">
            @if($inventory->notes)<div><strong>Catatan awal</strong> · {{ $inventory->notes }}</div>@endif
            @if($inventory->closing_notes)<div><strong>Catatan akhir</strong> · {{ $inventory->closing_notes }}</div>@endif
        </div>
    @endif
    @if($incoming->isNotEmpty())
        <section class="border rounded-3 p-3 mb-3 small text-break">
            <h6>Dokumen masuk setelah sesi dimulai</h6>
            <p>Cocokkan daftar ini dengan isi box. Dokumen masuk dicatat terpisah dari daftar awal dan tidak menambah persentase pemeriksaan.</p>
            <ul class="ps-3">
                @foreach($incoming as $entry)
                    <li>{{ $entry['register_no'] }} · {{ $entry['nama_dokumen'] }}
                        <strong>({{ $entry['reviewed'] ? 'Ditinjau' : 'Perlu ditinjau' }})</strong>
                    </li>
                @endforeach
            </ul>
            @if($scopeToken)
                <form method="POST" action="{{ route('elabel.dynamic.inventories.acknowledge-box-drift', $inventory) }}">
                    @csrf
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="lock_version" value="{{ $inventory->lock_version }}">
                    <input type="hidden" name="scope_token" value="{{ $scopeToken }}">
                    <button type="submit" class="btn btn-primary btn-sm">Saya sudah meninjau daftar ini</button>
                </form>
            @elseif($summary['unreviewed_new_items_count'])
                Hubungi pengelola unit untuk meninjau daftar ini.
            @endif
        </section>
    @endif
    @if($canClose)
        <label class="small fw-semibold" for="closeInventoryNotesInput">Catatan akhir (opsional)</label>
        <textarea class="form-control form-control-sm mb-3" form="formCloseInventory" id="closeInventoryNotesInput" name="notes" maxlength="1000" rows="2" placeholder="Catatan umum sesi. Tulis detail dokumen pada baris pemeriksaannya."></textarea>
    @endif

    {{-- Ringkasan Progres & Status --}}
    <div class="row g-2 mb-3">
        <div class="col-12 col-lg-4">
            <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                <div class="card-body py-3">
                    <div class="d-flex justify-content-between align-items-center mb-1 small">
                        <span class="fw-bold">Progres Pemeriksaan</span>
                        <span class="fw-bold {{ $disc > 0 ? 'text-warning-emphasis' : 'text-success-emphasis' }}">{{ $pct }}%</span>
                    </div>
                    <div class="progress mb-2" style="height: 10px;">
                        <div class="progress-bar {{ $disc > 0 ? 'bg-warning' : 'bg-success' }}" style="width: {{ $pct }}%"></div>
                    </div>
                    <div class="small text-body-secondary">
                        Diperiksa: <strong>{{ $checked }}</strong> / <strong>{{ $total }}</strong> dokumen (Belum: <strong>{{ $unchecked }}</strong>)
                    </div>
                    <div class="small text-body-secondary mt-1">
                        Mulai: {{ $inventory->started_at?->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA · Petugas: {{ $inventory->starter?->name ?? '-' }}
                    </div>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-8">
            <div class="row g-2 h-100">
                <div class="col-6 col-md-4 col-xl">
                    <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                        <div class="card-body py-2 px-3">
                            <div class="small text-body-secondary">Lengkap</div>
                            <div class="fs-5 fw-bold text-success-emphasis">{{ (int) ($summary['lengkap'] ?? 0) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                        <div class="card-body py-2 px-3">
                            <div class="small text-body-secondary">Dipinjam</div>
                            <div class="fs-5 fw-bold text-info-emphasis">{{ (int) ($summary['dipinjam'] ?? 0) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-4 col-xl">
                    <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                        <div class="card-body py-2 px-3">
                            <div class="small text-body-secondary">Salah Lokasi</div>
                            <div class="fs-5 fw-bold text-warning-emphasis">{{ (int) ($summary['salah_lokasi'] ?? 0) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-6 col-md-6 col-xl">
                    <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                        <div class="card-body py-2 px-3">
                            <div class="small text-body-secondary">Rusak</div>
                            <div class="fs-5 fw-bold text-danger-emphasis">{{ (int) ($summary['rusak'] ?? 0) }}</div>
                        </div>
                    </div>
                </div>
                <div class="col-12 col-md-6 col-xl">
                    <div class="card border-0 shadow-sm rounded-4 bg-body h-100">
                        <div class="card-body py-2 px-3">
                            <div class="small text-body-secondary">Tidak Ditemukan</div>
                            <div class="fs-5 fw-bold text-danger">{{ (int) ($summary['tidak_ditemukan'] ?? 0) }}</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Filter Status & Aksi Temuan Salah Lokasi --}}
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div class="d-flex flex-wrap gap-1">
            @php
                $filterLinks = [
                    '' => 'Semua',
                    'belum_diperiksa' => 'Belum Diperiksa',
                    'lengkap' => 'Lengkap',
                    'dipinjam' => 'Dipinjam',
                    'salah_lokasi' => 'Salah Lokasi',
                    'rusak' => 'Rusak',
                    'tidak_ditemukan' => 'Tidak Ditemukan',
                ];
            @endphp
            @foreach($filterLinks as $key => $label)
                <a href="{{ route('elabel.dynamic.inventories.show', array_filter(['inventory' => $inventory->id, 'result' => $key ?: null])) }}"
                   class="btn btn-sm {{ ($resultFilter ?? '') === $key ? 'btn-primary' : 'btn-outline-secondary' }}">
                    {{ $label }}
                </a>
            @endforeach
        </div>
        @if($inventory->isOpen())
            <button type="button" class="btn btn-outline-warning btn-sm fw-semibold" data-bs-toggle="modal" data-bs-target="#modalUnexpectedFound">
                <i class="bi bi-box-arrow-in-down me-1"></i>Catat Temuan Salah Lokasi
            </button>
        @endif
    </div>

    {{-- Daftar Dokumen Pemeriksaan --}}
    <div class="card border-0 shadow-sm rounded-4 bg-body">
        <div class="card-header bg-body border-bottom py-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <h6 class="fw-bold mb-0"><i class="bi bi-file-earmark-check me-2 text-primary"></i>Daftar Dokumen Pemeriksaan ({{ $lines->count() }})</h6>
            <span class="small text-body-secondary">Snapshot lokasi awal dipertahankan meski terjadi transaksi lain.</span>
        </div>

        @if($lines->isEmpty())
            <div class="card-body text-center py-5 small text-body-secondary">
                @if($resultFilter)
                    Tidak ada dokumen dengan status <strong>{{ \App\Models\Elabel\Dynamic\ArchiveInventoryLine::resultLabel($resultFilter) }}</strong> pada sesi ini.
                @else
                    Tidak ada dokumen fisik pada daftar pemeriksaan dalam cakupan izin Anda.
                @endif
            </div>
        @else
            {{-- Tampilan Desktop (>= 992px) --}}
            <div class="table-responsive d-none d-lg-block">
                <table class="table table-hover align-middle mb-0">
                    <thead class="bg-body-tertiary border-bottom">
                        <tr>
                            <th class="ps-3">Dokumen</th>
                            <th>Snapshot Lokasi Awal</th>
                            <th>Status Hasil</th>
                            <th>Catatan &amp; Pemeriksa</th>
                            <th class="text-end pe-3">Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach($lines as $line)
                            @php
                                $item = $line->item;
                                $exp = $line->expected_location ?? [];
                                $liveLoan = $line->getAttribute('live_active_loan');
                                $firstCheck = $line->result === 'belum_diperiksa';
                                $hasDrift = (bool) $line->getAttribute($firstCheck ? 'has_snapshot_drift' : 'needs_review');
                                $driftReasons = $line->getAttribute($firstCheck ? 'drift_reasons' : 'review_reasons') ?? [];
                                $historyCount = is_array($line->result_history) ? count($line->result_history) : 0;
                            @endphp
                            <tr>
                                <td class="ps-3">
                                    <div class="fw-semibold">{{ $item?->nama_dokumen ?? '-' }}</div>
                                    <div class="small text-body-secondary font-monospace">
                                        {{ $item?->register_no }} · No: {{ $item?->nomor_dokumen }}
                                    </div>
                                    <div class="d-flex flex-wrap gap-1 mt-1">
                                        @if($line->line_type === \App\Models\Elabel\Dynamic\ArchiveInventoryLine::TYPE_UNEXPECTED_FOUND)
                                            <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">Temuan di Box Ini</span>
                                        @endif
                                        @if($liveLoan)
                                            <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">Peminjaman Aktif #{{ $liveLoan->id }}</span>
                                        @endif
                                        @if($hasDrift)
                                            <span class="badge bg-danger-subtle text-danger-emphasis border border-danger-subtle" title="{{ implode(' ', $driftReasons) }}">
                                                <i class="bi bi-exclamation-diamond me-1"></i>Perlu Tinjau Ulang
                                            </span>
                                        @endif
                                    </div>
                                    @if($hasDrift && !empty($driftReasons))
                                        <div class="small text-danger-emphasis mt-1">{{ implode(' ', $driftReasons) }}</div>
                                    @endif
                                </td>
                                <td class="small">
                                    <div class="font-monospace">Box: {{ $exp['box_nomor'] ?? '-' }}</div>
                                    <div class="text-body-secondary">
                                        {{ $exp['room_kode'] ?? '-' }} / {{ $exp['rack_kode'] ?? '-' }} / T{{ $exp['shelf_no'] ?? 1 }}
                                        @if(!empty($exp['folder_kode']))
                                            · Map {{ $exp['folder_kode'] }}
                                        @endif
                                    </div>
                                </td>
                                <td>
                                    <span class="badge {{ \App\Models\Elabel\Dynamic\ArchiveInventoryLine::resultBadgeClass($line->result) }}">
                                        {{ \App\Models\Elabel\Dynamic\ArchiveInventoryLine::resultLabel($line->result) }}
                                    </span>
                                    @if($line->actualBox || $line->actual_location_note)
                                        <div class="small text-warning-emphasis mt-1">
                                            Aktual: {{ $line->actualBox?->nomor_box ? 'Box '.$line->actualBox->nomor_box : '' }} {{ $line->actual_location_note }}
                                        </div>
                                    @endif
                                </td>
                                <td class="small">
                                    @if($line->notes)
                                        <div>{{ $line->notes }}</div>
                                    @endif
                                    @if($line->observed_at)
                                        <div class="text-body-secondary">
                                            {{ $line->actor?->name ?? '-' }} · {{ $line->observed_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                                            @if($historyCount > 1)
                                                · ({{ $historyCount }}x pembaruan)
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-body-secondary">Belum ada catatan</span>
                                    @endif
                                </td>
                                <td class="text-end pe-3 text-nowrap">
                                    @if($inventory->isOpen())
                                        <button type="button"
                                            class="btn btn-sm btn-outline-primary js-btn-record-line"
                                            data-action="{{ route('elabel.dynamic.inventories.lines.update', [$inventory, $line->archive_item_id]) }}"
                                            data-review-token="{{ $line->getAttribute('review_token') }}"
                                            data-warning="{{ $hasDrift ? implode(' ', $driftReasons) : '' }}"
                                            data-doc-title="{{ $item?->nama_dokumen }}"
                                            data-doc-meta="{{ $item?->register_no }} · {{ $item?->nomor_dokumen }}"
                                            data-result="{{ $line->result }}"
                                            data-notes="{{ $line->notes ?? '' }}"
                                            data-actual-box-id="{{ $line->actual_box_id ?? '' }}"
                                            data-actual-location-note="{{ $line->actual_location_note ?? '' }}"
                                            data-has-active-loan="{{ $liveLoan ? '1' : '0' }}">
                                            <i class="bi bi-check2-square me-1"></i>Periksa
                                        </button>
                                    @else
                                        <span class="small text-body-secondary"><i class="bi bi-lock me-1"></i>Terkunci</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            {{-- Tampilan Mobile & Tablet (< 992px) — Kartu Pemeriksaan Lapangan --}}
            <div class="d-lg-none p-2 d-flex flex-column gap-2">
                @foreach($lines as $line)
                    @php
                        $item = $line->item;
                        $exp = $line->expected_location ?? [];
                        $liveLoan = $line->getAttribute('live_active_loan');
                        $firstCheck = $line->result === 'belum_diperiksa';
                        $hasDrift = (bool) $line->getAttribute($firstCheck ? 'has_snapshot_drift' : 'needs_review');
                        $driftReasons = $line->getAttribute($firstCheck ? 'drift_reasons' : 'review_reasons') ?? [];
                    @endphp
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-1">
                            <div class="fw-bold">{{ $item?->nama_dokumen ?? '-' }}</div>
                            <span class="badge {{ \App\Models\Elabel\Dynamic\ArchiveInventoryLine::resultBadgeClass($line->result) }} flex-shrink-0">
                                {{ \App\Models\Elabel\Dynamic\ArchiveInventoryLine::resultLabel($line->result) }}
                            </span>
                        </div>
                        <div class="small font-monospace text-body-secondary mb-1">
                            {{ $item?->register_no }} · No: {{ $item?->nomor_dokumen }}
                        </div>
                        <div class="small text-body-secondary mb-1">
                            <i class="bi bi-geo-alt me-1"></i>Snapshot: Box {{ $exp['box_nomor'] ?? '-' }} ({{ $exp['room_kode'] ?? '-' }}/{{ $exp['rack_kode'] ?? '-' }}/T{{ $exp['shelf_no'] ?? 1 }})
                        </div>
                        @if($liveLoan)
                            <div class="small text-info-emphasis mb-1">
                                <i class="bi bi-arrow-left-right me-1"></i>Sedang dipinjam fisik (Transaksi #{{ $liveLoan->id }})
                            </div>
                        @endif
                        @if($hasDrift && !empty($driftReasons))
                            <div class="small text-danger-emphasis mb-1">
                                <i class="bi bi-exclamation-diamond me-1"></i><strong>Perlu Tinjau Ulang:</strong> {{ implode(' ', $driftReasons) }}
                            </div>
                        @endif
                        @if($line->actualBox || $line->actual_location_note)
                            <div class="small text-warning-emphasis mb-1">
                                Lokasi Aktual: {{ $line->actualBox?->nomor_box ? 'Box '.$line->actualBox->nomor_box : '' }} {{ $line->actual_location_note }}
                            </div>
                        @endif
                        @if($line->notes)
                            <div class="small mb-1">Catatan: {{ $line->notes }}</div>
                        @endif
                        @if($line->observed_at)
                            <div class="small text-body-secondary mb-2">
                                Diperiksa oleh {{ $line->actor?->name ?? '-' }} · {{ $line->observed_at->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA
                            </div>
                        @endif
                        @if($inventory->isOpen())
                            <button type="button"
                                class="btn btn-sm btn-primary w-100 js-btn-record-line"
                                data-action="{{ route('elabel.dynamic.inventories.lines.update', [$inventory, $line->archive_item_id]) }}"
                                data-review-token="{{ $line->getAttribute('review_token') }}"
                                data-warning="{{ $hasDrift ? implode(' ', $driftReasons) : '' }}"
                                data-doc-title="{{ $item?->nama_dokumen }}"
                                data-doc-meta="{{ $item?->register_no }} · {{ $item?->nomor_dokumen }}"
                                data-result="{{ $line->result }}"
                                data-notes="{{ $line->notes ?? '' }}"
                                data-actual-box-id="{{ $line->actual_box_id ?? '' }}"
                                data-actual-location-note="{{ $line->actual_location_note ?? '' }}"
                                data-has-active-loan="{{ $liveLoan ? '1' : '0' }}">
                                <i class="bi bi-check2-square me-1"></i>Catat / Ubah Hasil Pemeriksaan
                            </button>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>

@if($inventory->isOpen())
    {{-- Modal Catat Hasil Pemeriksaan Satu Dokumen --}}
    <div class="modal fade" id="modalRecordLine" tabindex="-1" aria-labelledby="modalRecordLineLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
                <form method="POST" action="" id="formRecordLine">
                    @csrf
                    @method('PUT')
                    <input type="hidden" name="review_token" id="recordLineToken">
                    <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
                    <input type="hidden" name="lock_version" value="{{ $inventory->lock_version }}">
                    <div class="modal-header border-bottom">
                        <h5 class="modal-title fw-bold" id="modalRecordLineLabel">Catat Hasil Pemeriksaan</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                    </div>
                    <div class="modal-body">
                        <div class="border rounded-3 p-2 mb-3 bg-body-tertiary small">
                            <div class="fw-bold" id="recordLineDocTitle">-</div>
                            <div class="font-monospace text-body-secondary" id="recordLineDocMeta">-</div>
                        </div>

                        <div class="mb-3">
                            <div id="recordLineWarning" class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-2 mb-2 small d-none" role="status" aria-live="polite"></div>
                            <label for="recordLineResult" class="form-label small fw-semibold">Status Hasil Pemeriksaan</label>
                            <select id="recordLineResult" name="result" class="form-select form-select-sm" required>
                                <option value="" disabled>Pilih hasil setelah pemeriksaan ulang</option>
                                <option value="lengkap">Lengkap / Ditemukan</option>
                                <option value="dipinjam">Dipinjam (Wajib Peminjaman Aktif)</option>
                                <option value="salah_lokasi">Salah Lokasi</option>
                                <option value="rusak">Rusak</option>
                                <option value="tidak_ditemukan">Tidak Ditemukan</option>
                                <option value="belum_diperiksa">Belum Diperiksa</option>
                            </select>
                            <div id="recordLineLoanHint" class="form-text small d-none text-warning-emphasis">
                                Dokumen ini tidak tercatat sedang dipinjam fisik aktif di sistem; status <strong>Dipinjam</strong> akan ditolak server bila belum ada peminjaman disetujui.
                            </div>
                        </div>

                        <div id="recordLineWrongLocationFields" class="border rounded-3 p-3 mb-3 bg-warning-subtle text-warning-emphasis d-none">
                            <div class="fw-semibold small mb-2">Informasi Lokasi Aktual (Tidak Mengubah Lokasi Asli Otomatis)</div>
                            <div class="mb-2">
                                <label for="recordLineActualBox" class="form-label small fw-semibold mb-1">Ditemukan pada Box (Opsional)</label>
                                <select id="recordLineActualBox" name="actual_box_id" class="form-select form-select-sm">
                                    <option value="">-- Pilih Box Lokasi Aktual --</option>
                                    @foreach($unitBoxes as $ub)
                                        <option value="{{ $ub->id }}">{{ $ub->nomor_box }} ({{ $ub->lokasi_rak ?: '-' }})</option>
                                    @endforeach
                                </select>
                            </div>
                            <div class="mb-0">
                                <label for="recordLineActualNote" class="form-label small fw-semibold mb-1">Keterangan Lokasi Aktual</label>
                                <input type="text" id="recordLineActualNote" name="actual_location_note" class="form-control form-control-sm" placeholder="Contoh: Terselip di Rak RK-02 Tingkat 3...">
                            </div>
                        </div>

                        <div class="mb-0">
                            <label for="recordLineNotes" class="form-label small fw-semibold">Catatan Pemeriksaan (Opsional)</label>
                            <textarea id="recordLineNotes" name="notes" rows="2" class="form-control form-control-sm" placeholder="Contoh: Map utuh, lembar lampiran lengkap / sampul sobek..."></textarea>
                        </div>
                    </div>
                    <div class="modal-footer border-top">
                        <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                        <button type="submit" class="btn btn-primary btn-sm px-3">Simpan Hasil</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    {{-- Modal Catat Temuan Dokumen Salah Lokasi di Box Ini --}}
    <div class="modal fade" id="modalUnexpectedFound" tabindex="-1" aria-labelledby="modalUnexpectedFoundLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg">
            <div class="modal-content border-0 shadow rounded-4 bg-body text-body">
                <div class="modal-header border-bottom">
                    <h5 class="modal-title fw-bold" id="modalUnexpectedFoundLabel">
                        <i class="bi bi-box-arrow-in-down me-2 text-warning"></i>Catat Temuan Dokumen Salah Lokasi
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Tutup"></button>
                </div>
                <div class="modal-body small">
                    <div class="bg-warning-subtle text-warning-emphasis border border-warning-subtle rounded-3 p-2 mb-3">
                        Gunakan formulir ini jika Anda menemukan dokumen milik box lain terselip di dalam <strong>Box {{ $boxNomor }}</strong>. Pencatatan ini <strong>tidak memindahkan</strong> dokumen asli secara otomatis.
                    </div>
                    <div class="input-group input-group-sm mb-3">
                        <input type="text" id="inputSearchMisplaced" class="form-control" placeholder="Cari nomor register, nomor dokumen, atau nama dokumen...">
                        <button type="button" class="btn btn-primary" id="btnSearchMisplaced">
                            <i class="bi bi-search me-1"></i>Cari
                        </button>
                    </div>
                    <div id="misplacedSearchStatus" class="text-body-secondary mb-2">Masukkan kata kunci lalu klik Cari untuk mencari dokumen di unit ini.</div>
                    <div id="misplacedSearchResults" class="d-flex flex-column gap-2"></div>
                </div>
            </div>
        </div>
    </div>

    {{-- Form Tersembunyi Penutupan Sesi --}}
    <form method="POST" action="{{ route('elabel.dynamic.inventories.close', $inventory) }}" id="formCloseInventory" class="d-none">
        @csrf
        <input type="hidden" name="_archive_unit_id" value="{{ $unit->id }}">
        <input type="hidden" name="lock_version" value="{{ $inventory->lock_version }}">

    </form>
@endif

@include('elabel.dynamic.inventories._guide-modal')

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const recordModalEl = document.getElementById('modalRecordLine');
    const recordForm = document.getElementById('formRecordLine');
    const docTitleEl = document.getElementById('recordLineDocTitle');
    const docMetaEl = document.getElementById('recordLineDocMeta');
    const resultSel = document.getElementById('recordLineResult');
    const loanHint = document.getElementById('recordLineLoanHint');
    const wrongLocBox = document.getElementById('recordLineWrongLocationFields');
    const actualBoxSel = document.getElementById('recordLineActualBox');
    const actualNoteIn = document.getElementById('recordLineActualNote');
    const notesIn = document.getElementById('recordLineNotes');

    let currentHasLoan = false;

    function toggleResultExtras() {
        if (!resultSel) return;
        const val = resultSel.value;
        if (wrongLocBox) {
            wrongLocBox.classList.toggle('d-none', val !== 'salah_lokasi');
        }
        if (loanHint) {
            loanHint.classList.toggle('d-none', !(val === 'dipinjam' && !currentHasLoan));
        }
    }

    if (resultSel) {
        resultSel.addEventListener('change', toggleResultExtras);
    }

    document.querySelectorAll('.js-btn-record-line').forEach(function (btn) {
        btn.addEventListener('click', function () {
            if (!recordForm || !recordModalEl) return;
            recordForm.action = btn.dataset.action || '';
            document.getElementById('recordLineToken').value = btn.dataset.reviewToken || '';
            const warning = document.getElementById('recordLineWarning');
            const warningText = btn.dataset.warning || '';
            if (warning) {
                warning.textContent = warningText;
                warning.classList.toggle('d-none', !warningText);
            }
            if (docTitleEl) docTitleEl.textContent = btn.dataset.docTitle || '-';
            if (docMetaEl) docMetaEl.textContent = btn.dataset.docMeta || '-';
            currentHasLoan = btn.dataset.hasActiveLoan === '1';
            if (resultSel) {
                const existing = btn.dataset.result || 'belum_diperiksa';
                resultSel.value = warningText ? '' : (existing === 'belum_diperiksa' ? 'lengkap' : existing);
            }
            if (notesIn) notesIn.value = btn.dataset.notes || '';
            if (actualBoxSel) actualBoxSel.value = btn.dataset.actualBoxId || '';
            if (actualNoteIn) actualNoteIn.value = btn.dataset.actualLocationNote || '';
            toggleResultExtras();

            const modal = window.bootstrap ? window.bootstrap.Modal.getOrCreateInstance(recordModalEl) : null;
            if (modal) modal.show();
        });
    });

    // Pencarian temuan salah lokasi dengan proteksi race (searchSeq + AbortController)
    const searchInput = document.getElementById('inputSearchMisplaced');
    const searchBtn = document.getElementById('btnSearchMisplaced');
    const searchStatus = document.getElementById('misplacedSearchStatus');
    const searchResults = document.getElementById('misplacedSearchResults');
    const searchUrl = @json(route('elabel.dynamic.inventories.search-misplaced', $inventory));
    const unexpectedUrl = @json(route('elabel.dynamic.inventories.unexpected-found', $inventory));
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
    const unitId = @json((string) $unit->id);
    const lockVersion = @json((string) $inventory->lock_version);

    let searchSeq = 0;
    let activeAbort = null;

    function escapeHtml(str) {
        return String(str || '').replace(/[&<>"']/g, function (c) {
            return ({ '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;' })[c];
        });
    }

    async function runMisplacedSearch() {
        if (!searchResults || !searchStatus) return;
        const seq = ++searchSeq;
        if (activeAbort) activeAbort.abort();
        activeAbort = new AbortController();

        const q = (searchInput ? searchInput.value : '').trim();
        searchStatus.textContent = 'Mencari dokumen...';
        searchResults.innerHTML = '';

        try {
            const resp = await fetch(searchUrl + '?q=' + encodeURIComponent(q), {
                headers: { 'Accept': 'application/json', 'X-Archive-Unit-Id': unitId },
                signal: activeAbort.signal,
            });
            if (seq !== searchSeq) return;
            if (!resp.ok) throw new Error();
            const payload = await resp.json().catch(function () { return {}; });
            if (seq !== searchSeq) return;
            const items = payload.data || [];
            if (items.length === 0) {
                searchStatus.textContent = 'Tidak ditemukan dokumen fisik di box lain yang cocok dengan kata kunci.';
                return;
            }
            searchStatus.textContent = 'Ditemukan ' + items.length + ' dokumen kandidat:';
            items.forEach(function (it) {
                const row = document.createElement('div');
                row.className = 'border rounded-3 p-2 d-flex flex-wrap justify-content-between align-items-center gap-2 bg-body-tertiary';
                row.innerHTML =
                    '<div>' +
                        '<div class="fw-semibold">' + escapeHtml(it.nama_dokumen) + '</div>' +
                        '<div class="font-monospace text-body-secondary">' + escapeHtml(it.register_no) + ' · ' + escapeHtml(it.nomor_dokumen) + ' · Sistem: Box ' + escapeHtml(it.box_nomor) + '</div>' +
                    '</div>' +
                    '<form method="POST" action="' + escapeHtml(unexpectedUrl) + '">' +
                        '<input type="hidden" name="_token" value="' + escapeHtml(csrfToken) + '">' +
                        '<input type="hidden" name="_archive_unit_id" value="' + escapeHtml(unitId) + '">' +
                        '<input type="hidden" name="lock_version" value="' + escapeHtml(lockVersion) + '">' +
                        '<input type="hidden" name="archive_item_id" value="' + escapeHtml(it.id) + '">' +
                        '<button type="submit" class="btn btn-sm btn-warning fw-semibold">Catat Ditemukan di Box Ini</button>' +
                    '</form>';
                searchResults.appendChild(row);
            });
        } catch (err) {
            if (err && err.name === 'AbortError') return;
            searchStatus.textContent = 'Gagal mencari dokumen. Coba ulangi beberapa saat lagi.';
        }
    }

    if (searchBtn) {
        searchBtn.addEventListener('click', runMisplacedSearch);
    }

    // Konfirmasi Tutup & Kunci Sesi Pemeriksaan
    const btnClose = document.getElementById('btnOpenCloseSession');
    const closeForm = document.getElementById('formCloseInventory');
    if (btnClose && closeForm) {
        btnClose.addEventListener('click', function () {
            const discCount = @json($disc);
            const totalCount = @json($total);
            const summaryText = totalCount === 0 ? 'Tidak ada baris pemeriksaan. Pastikan isi fisik box sudah ditinjau. Sesi akan dikunci permanen.' : discCount > 0
                ? 'Pemeriksaan selesai 100% (' + totalCount + ' dokumen) dengan ' + discCount + ' selisih. Setelah ditutup, sesi akan dikunci permanen dan tindak lanjut dilakukan melalui menu resmi.'
                : 'Pemeriksaan selesai 100% (' + totalCount + ' dokumen) tanpa selisih. Setelah ditutup, sesi akan dikunci permanen.';

            if (window.Swal) {
                window.Swal.fire({
                    title: 'Tutup & Kunci Stock Opname?',
                    text: summaryText,
                    icon: discCount > 0 ? 'warning' : 'question',
                    showCancelButton: true,
                    confirmButtonText: 'Ya, Tutup & Kunci',
                    cancelButtonText: 'Batal',
                    focusCancel: discCount > 0,
                }).then(function (res) {
                    if (res.isConfirmed) {
                        closeForm.submit();
                    }
                });
            } else if (window.confirm(summaryText)) {
                closeForm.submit();
            }
        });
    }
});
</script>
@endpush
@endsection
