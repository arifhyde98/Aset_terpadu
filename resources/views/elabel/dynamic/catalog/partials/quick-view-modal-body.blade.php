@php
    $lifecycle = $item->lifecycle ?? 'aktif';
    $mediumLabel = $item->medium === 'keduanya' ? 'Fisik & Digital' : ucfirst((string) $item->medium);
    $accessLabels = [
        'internal' => ['label' => 'Internal', 'class' => 'bg-secondary-subtle text-secondary-emphasis'],
        'terbatas' => ['label' => 'Terbatas', 'class' => 'bg-warning-subtle text-warning-emphasis'],
        'rahasia' => ['label' => 'Rahasia', 'class' => 'bg-danger-subtle text-danger-emphasis'],
        'sangat_rahasia' => ['label' => 'Sangat Rahasia', 'class' => 'bg-danger text-white'],
    ];
    $accessMeta = $accessLabels[$item->access_level] ?? ['label' => strtoupper((string) $item->access_level), 'class' => 'bg-secondary-subtle text-secondary-emphasis'];

    $digitalBadge = match ($digitalCondition) {
        'lengkap' => ['label' => 'Lengkap', 'class' => 'bg-success-subtle text-success-emphasis', 'icon' => 'bi-check-circle-fill'],
        'berkas_rusak' => ['label' => 'Berkas Rusak', 'class' => 'bg-danger-subtle text-danger-emphasis', 'icon' => 'bi-exclamation-triangle-fill'],
        default => ['label' => 'Belum Dipindai', 'class' => 'bg-warning-subtle text-warning-emphasis', 'icon' => 'bi-clock-history'],
    };

    $schemaLabelMap = [];
    foreach (($schemaFields ?? []) as $field) {
        $fName = (string) ($field['name'] ?? '');
        if ($fName !== '') {
            $schemaLabelMap[$fName] = (string) ($field['label'] ?? $fName);
        }
    }

    $timelineItems = collect();
    foreach (($recentMovements ?? collect()) as $mv) {
        $timelineItems->push([
            'at' => $mv->moved_at,
            'color' => 'bg-primary',
            'title' => 'Pemindahan Fisik',
            'desc' => trim(($mv->fromBox?->nomor_box ?? 'Tanpa Box').' → '.($mv->toBox?->nomor_box ?? '-')),
            'note' => $mv->reason,
            'actor' => $mv->actor?->name,
        ]);
    }
    foreach (($recentLoans ?? collect()) as $ln) {
        $jenisText = $ln->jenis_layanan === 'pinjam_fisik' ? 'Pinjam Fisik' : 'Permintaan Scan';
        $statusText = match ($ln->status_persetujuan) {
            'approved' => 'Disetujui',
            'rejected' => 'Ditolak',
            'returned' => 'Dikembalikan',
            default => 'Menunggu',
        };
        $timelineItems->push([
            'at' => $ln->created_at,
            'color' => $ln->status_persetujuan === 'approved' ? 'bg-success' : ($ln->status_persetujuan === 'rejected' ? 'bg-danger' : 'bg-info'),
            'title' => "{$jenisText} ({$statusText})",
            'desc' => $ln->requester_name ? "Pemohon: {$ln->requester_name}" : 'Permohonan layanan arsip',
            'note' => $ln->keperluan,
            'actor' => null,
        ]);
    }
    if (!empty($latestExit)) {
        $timelineItems->push([
            'at' => $latestExit->exited_at,
            'color' => 'bg-danger',
            'title' => $latestExit->restored_at ? 'Arsip Keluar (Telah Dipulihkan)' : 'Arsip Keluar',
            'desc' => $latestExit->restored_at
                ? 'Dipulihkan pada '.$latestExit->restored_at->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA'
                : 'Slot box dilepas sementara',
            'note' => $latestExit->reason,
            'actor' => $latestExit->exiter?->name,
        ]);
    }
    $timelineItems = $timelineItems->sortByDesc(static fn (array $e) => $e['at']?->getTimestamp() ?? 0)->take(8)->values();
    $tabPrefix = 'qv-'.$item->id;
@endphp

<div class="arsip-quick-view-scope">
    <div class="modal-header border-bottom px-4 py-3 align-items-start gap-2">
        <div class="min-w-0 flex-grow-1">
            <div class="d-flex flex-wrap align-items-center gap-2 mb-1">
                <span class="badge bg-primary-subtle text-primary font-monospace px-2 py-1 d-inline-flex align-items-center gap-1">
                    <i class="bi bi-upc-scan" aria-hidden="true"></i>
                    <span>{{ $item->register_no ?: '-' }}</span>
                    @if(!empty($item->register_no))
                        <button type="button"
                                class="btn btn-link p-0 text-primary border-0 ms-1 js-qv-copy-register"
                                data-copy-text="{{ $item->register_no }}"
                                title="Salin Nomor Register"
                                aria-label="Salin Nomor Register">
                            <i class="bi bi-clipboard" aria-hidden="true"></i>
                        </button>
                    @endif
                </span>
                <span class="badge {{ $lifecycleMeta['badge'] }}">{{ $lifecycleMeta['label'] }}</span>
                <span class="badge {{ $accessMeta['class'] }}">{{ $accessMeta['label'] }}</span>
                <span class="badge {{ $digitalBadge['class'] }}">
                    <i class="bi {{ $digitalBadge['icon'] }} me-1" aria-hidden="true"></i>{{ $digitalBadge['label'] }}
                </span>
            </div>
            <h5 class="modal-title fw-bold text-navy mb-0 text-break" id="modalCatalogQuickViewTitle">{{ $item->nama_dokumen }}</h5>
            <div class="small text-secondary mt-1 text-break">
                {{ $item->nomor_dokumen ?: '-' }}
                @if($item->tahun_dokumen) · Tahun {{ $item->tahun_dokumen }} @endif
                · {{ $item->archiveType?->nama ?? '-' }}
            </div>
        </div>
        <button type="button" class="btn-close shadow-none flex-shrink-0" data-bs-dismiss="modal" aria-label="Tutup"></button>
    </div>

    <div class="px-4 pt-2 border-bottom bg-body">
        <ul class="nav nav-tabs arsip-qv-tabs border-bottom-0 flex-nowrap overflow-x-auto" role="tablist">
            <li class="nav-item" role="presentation">
                <button class="nav-link active text-nowrap" id="{{ $tabPrefix }}-info-tab" data-bs-toggle="tab" data-bs-target="#{{ $tabPrefix }}-info" type="button" role="tab" aria-controls="{{ $tabPrefix }}-info" aria-selected="true">
                    <i class="bi bi-info-circle me-1" aria-hidden="true"></i>Informasi Dokumen
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link text-nowrap" id="{{ $tabPrefix }}-location-tab" data-bs-toggle="tab" data-bs-target="#{{ $tabPrefix }}-location" type="button" role="tab" aria-controls="{{ $tabPrefix }}-location" aria-selected="false">
                    <i class="bi bi-box-seam me-1" aria-hidden="true"></i>Lokasi Fisik
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link text-nowrap" id="{{ $tabPrefix }}-docs-tab" data-bs-toggle="tab" data-bs-target="#{{ $tabPrefix }}-docs" type="button" role="tab" aria-controls="{{ $tabPrefix }}-docs" aria-selected="false">
                    <i class="bi bi-file-earmark-pdf me-1" aria-hidden="true"></i>Riwayat File
                    @if($canReadFile && $item->primaryVersions->isNotEmpty())
                        <span class="badge bg-primary-subtle text-primary ms-1">{{ $item->primaryVersions->count() }}</span>
                    @endif
                </button>
            </li>
            <li class="nav-item" role="presentation">
                <button class="nav-link text-nowrap" id="{{ $tabPrefix }}-history-tab" data-bs-toggle="tab" data-bs-target="#{{ $tabPrefix }}-history" type="button" role="tab" aria-controls="{{ $tabPrefix }}-history" aria-selected="false">
                    <i class="bi bi-clock-history me-1" aria-hidden="true"></i>Riwayat Aktivitas
                </button>
            </li>
        </ul>
    </div>

    <div class="modal-body p-4">
        <div class="tab-content">
            {{-- TAB 1: INFORMASI --}}
            <div class="tab-pane fade show active" id="{{ $tabPrefix }}-info" role="tabpanel" aria-labelledby="{{ $tabPrefix }}-info-tab">
                <div class="row g-3 mb-3">
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Nomor Register</div>
                        <div class="arsip-qv-value font-monospace">{{ $item->register_no ?: '-' }}</div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Nomor Dokumen</div>
                        <div class="arsip-qv-value text-break">{{ $item->nomor_dokumen ?: '-' }}</div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Jenis Arsip</div>
                        <div class="arsip-qv-value">{{ $item->archiveType?->nama ?? '-' }}</div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Tahun Dokumen</div>
                        <div class="arsip-qv-value">{{ $item->tahun_dokumen ?: '-' }}</div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Bentuk Arsip</div>
                        <div class="arsip-qv-value">{{ $mediumLabel }}</div>
                    </div>
                    <div class="col-6 col-md-4">
                        <div class="arsip-qv-label">Kondisi File</div>
                        <div class="arsip-qv-value">
                            <span class="badge {{ $digitalBadge['class'] }}">{{ $digitalBadge['label'] }}</span>
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="arsip-qv-label">Lokasi Ringkas</div>
                        <div class="arsip-qv-value {{ $lifecycle === 'keluar' ? 'text-danger' : ($item->box?->nomor_box ? 'font-monospace' : 'text-secondary') }}">
                            {{ $locationLabel }}
                        </div>
                    </div>
                    <div class="col-12 col-md-6">
                        <div class="arsip-qv-label">Tanggal Registrasi</div>
                        <div class="arsip-qv-value">
                            {{ $item->registered_at ? $item->registered_at->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA' : ($item->created_at ? $item->created_at->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA' : '-') }}
                        </div>
                    </div>
                </div>

                @if(!empty($item->metadata) && is_array($item->metadata))
                    <div class="border rounded-3 p-3 bg-body-tertiary">
                        <div class="small fw-bold text-navy mb-2">Metadata Skema (v{{ $item->typeVersion?->version ?? 1 }})</div>
                        <dl class="row small mb-0">
                            @foreach($item->metadata as $metaKey => $metaVal)
                                <dt class="col-sm-4 text-secondary text-break">{{ $schemaLabelMap[$metaKey] ?? $metaKey }}</dt>
                                <dd class="col-sm-8 text-break mb-1">{{ is_bool($metaVal) ? ($metaVal ? 'Ya' : 'Tidak') : ($metaVal !== null && $metaVal !== '' ? $metaVal : '-') }}</dd>
                            @endforeach
                        </dl>
                    </div>
                @endif
            </div>

            {{-- TAB 2: LOKASI FISIK --}}
            <div class="tab-pane fade" id="{{ $tabPrefix }}-location" role="tabpanel" aria-labelledby="{{ $tabPrefix }}-location-tab">
                @if($item->medium === 'elektronik')
                    <div class="alert alert-info border-0 bg-info-subtle text-info-emphasis rounded-3 small mb-0">
                        <i class="bi bi-cloud-check me-1" aria-hidden="true"></i>
                        Dokumen ini berbentuk <strong>Elektronik</strong> sehingga tidak menempati slot box penyimpanan fisik.
                    </div>
                @elseif($lifecycle === 'keluar')
                    <div class="alert alert-danger border-0 bg-danger-subtle text-danger-emphasis rounded-3 small mb-3">
                        <div class="fw-bold mb-1"><i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Arsip Berstatus Keluar</div>
                        <div>Slot box fisik telah dilepas sementara. Berkas digital dan riwayat tetap tersimpan.</div>
                        @if(!empty($latestExit))
                            <div class="mt-2 pt-2 border-top border-danger-subtle">
                                <div><strong>Lokasi Asal:</strong> <span class="font-monospace">{{ $latestExit->location_snapshot['nomor_box'] ?? '-' }}</span></div>
                                <div><strong>Alasan:</strong> {{ $latestExit->reason }}</div>
                            </div>
                        @endif
                    </div>
                @else
                    <div class="row g-3">
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="arsip-qv-label">Ruangan</div>
                                <div class="arsip-qv-value mb-2">
                                    @if($item->box?->rack?->room)
                                        <span class="font-monospace">{{ $item->box->rack->room->kode }}</span> — {{ $item->box->rack->room->nama }}
                                    @else
                                        <span class="text-secondary">Belum ditautkan ke ruangan</span>
                                    @endif
                                </div>
                                <div class="arsip-qv-label">Rak &amp; Tingkat</div>
                                <div class="arsip-qv-value mb-0">
                                    @if($item->box?->rack)
                                        <span class="font-monospace">{{ $item->box->rack->kode }}</span> · Tingkat {{ $item->box->shelf_no ?? 1 }}
                                    @else
                                        <span class="text-secondary">{{ $item->box?->lokasi_rak ?: 'Belum tercatat' }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                        <div class="col-12 col-md-6">
                            <div class="border rounded-3 p-3 h-100">
                                <div class="arsip-qv-label">Nomor Box</div>
                                <div class="arsip-qv-value font-monospace mb-2">{{ $item->box?->nomor_box ?? 'Lokasi belum tercatat' }}</div>
                                <div class="arsip-qv-label">Map / Folder</div>
                                <div class="arsip-qv-value mb-0">
                                    @if($item->folder)
                                        <span class="font-monospace">{{ $item->folder->kode }}</span> — {{ $item->folder->nama }}
                                    @else
                                        <span class="text-secondary">Tanpa map</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    </div>
                @endif
            </div>

            {{-- TAB 3: DOKUMEN --}}
            <div class="tab-pane fade" id="{{ $tabPrefix }}-docs" role="tabpanel" aria-labelledby="{{ $tabPrefix }}-docs-tab">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-3">
                    <div class="small text-secondary">
                        Ketersediaan Scan: <span class="badge {{ $digitalBadge['class'] }}">{{ $digitalBadge['label'] }}</span>
                    </div>
                    <a href="{{ $detailUrl }}" class="btn btn-outline-primary btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Buka Detail untuk Pratinjau / Unggah
                    </a>
                </div>

                @if(! $canReadFile)
                    <div class="alert alert-warning border-0 bg-warning-subtle text-warning-emphasis rounded-3 small mb-0">
                        <i class="bi bi-shield-lock me-1" aria-hidden="true"></i>
                        Anda hanya memiliki izin melihat metadata. Akses daftar atau berkas digital memerlukan izin baca/unduh berkas.
                    </div>
                @elseif($item->primaryVersions->isEmpty())
                    <div class="text-center text-secondary small py-4 border rounded-3 bg-body-tertiary">
                        Belum ada berkas digital terverifikasi pada dokumen ini.
                    </div>
                @else
                    <div class="list-group list-group-flush border rounded-3 overflow-hidden">
                        @foreach($item->primaryVersions as $ver)
                            <div class="list-group-item d-flex flex-wrap justify-content-between align-items-center gap-2 small">
                                <div class="min-w-0">
                                    <span class="badge bg-primary-subtle text-primary me-1">v{{ $ver->version }}</span>
                                    <span class="fw-semibold text-break">{{ $ver->file_title }}</span>
                                    @if($ver->file_size)
                                        <span class="text-secondary ms-1">({{ number_format($ver->file_size / 1024, 1) }} KB)</span>
                                    @endif
                                </div>
                                <div class="d-inline-flex gap-1 flex-shrink-0">
                                    @if($canDownload)
                                        <a href="{{ route('elabel.dynamic.items.versions.download', [$item, $ver]) }}" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-download me-1" aria-hidden="true"></i>Unduh
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                    <div class="form-text small mt-2">Untuk pratinjau penuh atau mengunggah versi baru, buka halaman detail lengkap.</div>
                @endif
            </div>

            {{-- TAB 4: RIWAYAT --}}
            <div class="tab-pane fade" id="{{ $tabPrefix }}-history" role="tabpanel" aria-labelledby="{{ $tabPrefix }}-history-tab">
                @if($timelineItems->isEmpty())
                    <div class="text-center text-secondary small py-4 border rounded-3 bg-body-tertiary">
                        Belum ada riwayat pemindahan, layanan, atau pengeluaran untuk dokumen ini.
                    </div>
                @else
                    <ul class="arsip-qv-timeline small">
                        @foreach($timelineItems as $ev)
                            <li class="arsip-qv-timeline-item">
                                <span class="arsip-qv-timeline-node {{ $ev['color'] }}" aria-hidden="true"></span>
                                <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-1">
                                    <strong class="text-navy">{{ $ev['title'] }}</strong>
                                    <span class="text-secondary font-monospace" style="font-size: 0.75rem;">
                                        {{ $ev['at'] ? $ev['at']->timezone('Asia/Makassar')->format('d/m/Y H:i').' WITA' : '-' }}
                                    </span>
                                </div>
                                <div class="text-body-secondary">{{ $ev['desc'] }}</div>
                                @if(!empty($ev['note']))
                                    <div class="text-secondary fst-italic mt-1">{{ $ev['note'] }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                <div class="mt-3 pt-2 border-top small text-secondary d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <span>Sunting metadata, hak akses sensitif, layanan, dan aksi lengkap tersedia di halaman detail.</span>
                    <a href="{{ $detailUrl }}" class="fw-semibold text-decoration-none">Buka Halaman Lengkap →</a>
                </div>
            </div>
        </div>
    </div>

    <div class="modal-footer border-top d-flex flex-wrap justify-content-between gap-2 px-4 py-3">
        <div class="small text-secondary">
            Unit: <strong>{{ $unit->kode }}</strong>
        </div>
        <div class="d-flex flex-wrap gap-2">
            <button type="button" class="btn btn-light btn-sm" data-bs-dismiss="modal">Tutup</button>
            <a href="{{ $detailUrl }}" class="btn btn-primary btn-sm">
                <i class="bi bi-box-arrow-up-right me-1" aria-hidden="true"></i>Buka Detail
            </a>
        </div>
    </div>
</div>
