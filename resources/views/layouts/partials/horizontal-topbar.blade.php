<!-- Horizontal Floating Topbar Navigation -->
<div class="horizontal-topbar-wrapper d-none mb-4">
    <div class="card border-0 shadow-sm rounded-4 w-100 bg-white" id="horizontalNavbarCard">
        <div class="card-body p-2 d-flex align-items-center justify-content-between flex-wrap gap-2">
            <!-- Brand / Logo for Horizontal View -->
            <a href="{{ Route::has('home') ? route('home') : '#' }}" class="d-flex align-items-center gap-2 text-decoration-none px-2 me-1 border-end pe-3">
                @php
                    $siteLogo = \App\Models\Setting::get('site_logo');
                @endphp
                @if($siteLogo)
                    <img src="{{ \App\Models\Setting::imageUrl($siteLogo) }}" alt="Logo" class="rounded-circle p-0.5 border shadow-sm" style="width: 32px; height: 32px; object-fit: contain;">
                @else
                    <img src="{{ asset('images/hero-illustration.png') }}" alt="Logo" class="rounded-circle p-0.5 border shadow-sm" style="width: 32px; height: 32px; object-fit: contain;">
                @endif
                <div>
                    <div class="fw-bold text-navy small lh-1">SIPAT TERPADU</div>
                    <small class="text-secondary d-block mt-0.5" style="font-size: 0.65rem;">Sistem Aset Daerah</small>
                </div>
            </a>

            <!-- Module Navigation Dropdowns (Pill Style Nav) -->
            <div class="d-flex align-items-center gap-1.5 flex-wrap me-auto">
                <!-- 1. DASHBOARD -->
                @php
                    $isDashboardTopbarActive = Request::is('home') || Request::is('sipat/dashboard*') || Request::is('elabel/dashboard*') || Request::is('elabel/dynamic/dashboard*') || Request::is('erandis/dashboard*');
                    $isDynamicArchiveFeatureEnabled = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isEnabled();
                @endphp
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ $isDashboardTopbarActive ? 'active-pill bg-primary text-white shadow-sm' : 'bg-light hover-light' }}"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-grid-1x2-fill {{ $isDashboardTopbarActive ? 'text-white' : 'text-primary' }}"></i>
                        <span>Dashboard</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        @if(!Auth::check() || Auth::user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('home') ? 'active fw-bold' : '' }}" href="{{ Route::has('home') ? route('home') : '#' }}"><i class="bi bi-grid-1x2-fill text-primary"></i> Dashboard Utama</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/dashboard*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.dashboard') ? route('sipat.dashboard') : '#' }}"><i class="bi bi-geo-alt-fill text-info"></i> Dashboard SIPAT</a></li>
                        @endif
                        @if(Auth::check() && in_array(Auth::user()->role?->value, ['superadmin', 'admin'], true))
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/dashboard*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.dashboard') }}" title="Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif><i class="bi bi-box-seam-fill text-success"></i> Arsip Khusus</a></li>
                        @if($isDynamicArchiveFeatureEnabled)
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/dynamic/dashboard*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.dynamic.dashboard') }}" title="Beranda Arsip Bidang" @if(request()->routeIs('elabel.dynamic.dashboard')) aria-current="page" @endif><i class="bi bi-archive-fill text-info"></i> Beranda Arsip Bidang</a></li>
                        @endif
                        @elseif(Auth::check() && Auth::user()->role === \App\Enums\UserRole::ADMIN_ARSIP)
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/dashboard*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.dashboard') }}" title="Beranda Arsip Bidang" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif><i class="bi bi-archive-fill text-info"></i> Beranda Arsip Bidang</a></li>
                        @endif
                        @if(!Auth::check() || Auth::user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('erandis/dashboard*') ? 'active fw-bold' : '' }}" href="{{ Route::has('erandis.dashboard') ? route('erandis.dashboard') : '#' }}"><i class="bi bi-car-front-fill text-warning"></i> Dashboard eRANDIS</a></li>
                        @endif
                    </ul>
                </div>

                @if(!Auth::check() || Auth::user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                <!-- 2. PENSERTIFIKATAN TANAH -->
                @php
                    $isSipatTopbarActive = Request::is('sipat*', 'elabel/sertifikat*', 'elabel/sertifikat-boxes*', 'elabel/surat-penyerahan*', 'elabel/surat-penyerahan-boxes*') && !Request::is('sipat/dashboard*') && !Request::is('sipat/aset-bangunan*') && !Request::is('bangunan*');
                @endphp
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ $isSipatTopbarActive ? 'active-pill bg-info text-white shadow-sm' : 'bg-light hover-light' }}"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-geo-alt-fill {{ $isSipatTopbarActive ? 'text-white' : 'text-info' }}"></i>
                        <span>Aset Tanah</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/aset') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.aset.index') ? route('sipat.aset.index') : '#' }}"><i class="bi bi-map-fill text-primary"></i> Data Aset Tanah</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/tanah-tak-tercatat*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.tanah-tak-tercatat.index') ? route('sipat.tanah-tak-tercatat.index') : '#' }}"><i class="bi bi-exclamation-triangle-fill text-warning"></i> Tanah Belum Tercatat</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/target-pensertifikatan*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.target-pensertifikatan.index') ? route('sipat.target-pensertifikatan.index') : '#' }}"><i class="bi bi-bullseye text-danger"></i> Target Sertifikat BPN</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/peta*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.peta.index') ? route('sipat.peta.index') : '#' }}"><i class="bi bi-globe-americas text-info"></i> Peta Spasial GIS</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/laporan*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.laporan.index') ? route('sipat.laporan.index') : '#' }}"><i class="bi bi-file-earmark-bar-graph-fill text-success"></i> Laporan Pertanahan</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/surat*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.surat.skpt') ? route('sipat.surat.skpt') : '#' }}"><i class="bi bi-file-earmark-pdf-fill text-danger"></i> Cetak Dokumen SKPT</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sipat/rekonsiliasi*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sipat.rekonsiliasi.index') ? route('sipat.rekonsiliasi.index') : '#' }}"><i class="bi bi-intersect text-secondary"></i> Rekonsiliasi Arsip</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('rekon-ebmd*') && request('category') === 'tanah' ? 'active fw-bold' : '' }}" href="{{ route('rekon-ebmd.index', ['category' => 'tanah']) }}"><i class="bi bi-arrow-repeat text-info"></i> Rekonsiliasi e-BMD</a></li>
                        @if(Auth::check() && in_array(Auth::user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header text-uppercase fw-bold pt-1">ARSIP PERTANAHAN</h6></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/sertifikat*') && !Request::is('elabel/sertifikat-boxes*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.sertifikat.index') }}"><i class="bi bi-patch-check text-primary"></i> Katalog Sertifikat Tanah</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/sertifikat-boxes*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.sertifikat-boxes.index') }}"><i class="bi bi-box-seam text-primary"></i> Box Sertifikat Tanah</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/surat-penyerahan*') && !Request::is('elabel/surat-penyerahan-boxes*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.surat-penyerahan.index') }}"><i class="bi bi-file-earmark-text text-primary"></i> Surat Penyerahan</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/surat-penyerahan-boxes*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.surat-penyerahan-boxes.index') }}"><i class="bi bi-box-seam text-primary"></i> Box Surat Penyerahan</a></li>
                        @endif
                    </ul>
                </div>

                <!-- 3. KIB C (BANGUNAN) -->
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ Request::is('bangunan*') ? 'active-pill bg-danger text-white shadow-sm' : 'bg-light hover-light' }}" 
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-building-fill {{ Request::is('bangunan*') ? 'text-white' : 'text-danger' }}"></i> 
                        <span>Bangunan</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('bangunan') ? 'active fw-bold' : '' }}" href="{{ Route::has('bangunan.index') ? route('bangunan.index') : '#' }}"><i class="bi bi-building-fill text-danger"></i> Data Gedung & Bangunan</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('bangunan/peta*') ? 'active fw-bold' : '' }}" href="{{ Route::has('bangunan.peta.index') ? route('bangunan.peta.index') : '#' }}"><i class="bi bi-geo-fill text-info"></i> Peta GIS Gedung</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('bangunan/laporan*') ? 'active fw-bold' : '' }}" href="{{ Route::has('bangunan.laporan.index') ? route('bangunan.laporan.index') : '#' }}"><i class="bi bi-file-earmark-spreadsheet-fill text-success"></i> Laporan KIB C</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('rekon-ebmd*') && request('category') === 'bangunan' ? 'active fw-bold' : '' }}" href="{{ route('rekon-ebmd.index', ['category' => 'bangunan']) }}"><i class="bi bi-arrow-repeat text-danger"></i> Rekonsiliasi e-BMD</a></li>
                    </ul>
                </div>

                <!-- 4. KENDARAAN DINAS -->
                @php
                    $isErandisTopbarActive = Request::is('vehicles*', 'reports*', 'elabel/bpkb*', 'elabel/boxes*', 'elabel/peminjaman*');
                @endphp
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ $isErandisTopbarActive ? 'active-pill bg-warning text-dark shadow-sm fw-bold' : 'bg-light hover-light' }}"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-car-front-fill {{ $isErandisTopbarActive ? 'text-dark' : 'text-warning' }}"></i>
                        <span>Kendaraan</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('vehicles') ? 'active fw-bold' : '' }}" href="{{ Route::has('vehicles.index') ? route('vehicles.index') : '#' }}"><i class="bi bi-car-front-fill text-warning"></i> Data Kendaraan Dinas</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('reports*') ? 'active fw-bold' : '' }}" href="{{ Route::has('reports.index') ? route('reports.index') : '#' }}"><i class="bi bi-bar-chart-line-fill text-primary"></i> Laporan Kendaraan</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('vehicles/rekon-bpkb*') ? 'active fw-bold' : '' }}" href="{{ Route::has('vehicles.rekon-bpkb') ? route('vehicles.rekon-bpkb') : '#' }}"><i class="bi bi-intersect text-info"></i> Rekonsiliasi BPKB</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('vehicles/pinjam-pakai*') ? 'active fw-bold' : '' }}" href="{{ Route::has('vehicles.pinjam-pakai.index') ? route('vehicles.pinjam-pakai.index') : '#' }}"><i class="bi bi-journal-arrow-up text-danger"></i> Pinjam Pakai Kendaraan</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('rekon-ebmd*') && (request('category') === 'vehicle' || !request()->has('category')) ? 'active fw-bold' : '' }}" href="{{ route('rekon-ebmd.index', ['category' => 'vehicle']) }}"><i class="bi bi-arrow-repeat text-warning"></i> Rekonsiliasi e-BMD</a></li>
                        @if(Auth::check() && in_array(Auth::user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                            <li><hr class="dropdown-divider"></li>
                            <li><h6 class="dropdown-header text-uppercase fw-bold pt-1">ARSIP BPKB</h6></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/bpkb*') && !Request::is('elabel/bpkb-smart-extractor*') && !Request::is('elabel/bpkb-deleted*') && request('ocr_status') !== 'pending' ? 'active fw-bold' : '' }}" href="{{ route('elabel.bpkb.index') }}"><i class="bi bi-journal-check text-warning"></i> Katalog BPKB</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/boxes*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.boxes.index') }}"><i class="bi bi-box-seam text-warning"></i> Box BPKB</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/bpkb-smart-extractor*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.bpkb.smart-extractor.index') }}"><i class="bi bi-folder-symlink text-warning"></i> Smart Folder Scanner</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/bpkb') && request('ocr_status') === 'pending' ? 'active fw-bold' : '' }}" href="{{ route('elabel.bpkb.index', ['ocr_status' => 'pending']) }}"><i class="bi bi-file-earmark-check text-warning"></i> Verifikasi OCR BPKB</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/peminjaman*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.peminjaman.index') }}"><i class="bi bi-arrow-left-right text-warning"></i> Peminjaman &amp; Scan BPKB</a></li>
                            <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('elabel/bpkb-deleted*') ? 'active fw-bold' : '' }}" href="{{ route('elabel.bpkb-deleted.index') }}"><i class="bi bi-archive text-warning"></i> BPKB Keluar</a></li>
                        @endif
                    </ul>
                </div>

                @endif

                @if(!empty($archiveGroups))
                <!-- 5. MANAJEMEN ARSIP -->
                @php
                    $isDynamicArchiveTopbarActive = Request::is('elabel/dynamic*') && !Request::is('elabel/dynamic/dashboard*');
                @endphp
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ $isDynamicArchiveTopbarActive ? 'active-pill bg-success text-white shadow-sm' : 'bg-light hover-light' }}"
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-archive-fill {{ $isDynamicArchiveTopbarActive ? 'text-white' : 'text-success' }}"></i>
                        <span>Manajemen Arsip</span>
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-2 mt-2 overflow-auto" style="max-height: 70vh; max-width: min(24rem, 90vw);">
                        @foreach($archiveGroups as $group)
                            <li><h6 class="dropdown-header text-uppercase fw-bold pt-2">
                                <i class="bi {{ $group['icon'] }} me-1"></i> {{ $group['title'] }}
                            </h6></li>
                            @foreach($group['links'] as $link)
                                <li>
                                    <a href="{{ $link['url'] }}" @if($link['active']) aria-current="page" @endif
                                       class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 text-wrap {{ $link['active'] ? 'active fw-bold' : '' }}">
                                        <i class="bi {{ $link['icon'] }}"></i> {{ $link['label'] }}
                                    </a>
                                </li>
                            @endforeach
                        @endforeach
                    </ul>
                </div>
                @endif

                @if(Auth::check() && in_array(Auth::user()->role?->value, ['superadmin', 'admin'], true))
                <!-- 6. MASTER DATA -->
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ Request::is('master-data*') || Request::is('opds*') || Request::is('sub-opds*') || Request::is('vehicle-types*') || Request::is('status-proses*') ? 'active-pill bg-primary text-white shadow-sm' : 'bg-light hover-light' }}" 
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-folder-symlink-fill {{ Request::is('master-data*') || Request::is('opds*') || Request::is('sub-opds*') || Request::is('vehicle-types*') || Request::is('status-proses*') ? 'text-white' : 'text-primary' }}"></i> 
                        <span>Master Data</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('opds*') ? 'active fw-bold' : '' }}" href="{{ Route::has('opds.index') ? route('opds.index') : '#' }}"><i class="bi bi-building text-primary"></i> Data OPD / Instansi</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('sub-opds*') ? 'active fw-bold' : '' }}" href="{{ Route::has('sub-opds.index') ? route('sub-opds.index') : '#' }}"><i class="bi bi-diagram-3-fill text-info"></i> Data Sub-OPD (KPB)</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('master-data/wilayah*') ? 'active fw-bold' : '' }}" href="{{ Route::has('master.wilayah.kecamatan') ? route('master.wilayah.kecamatan') : '#' }}"><i class="bi bi-geo-alt text-success"></i> Master Wilayah</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('status-proses*') ? 'active fw-bold' : '' }}" href="{{ Route::has('status-proses.index') ? route('status-proses.index') : '#' }}"><i class="bi bi-hourglass-split text-warning"></i> Status Proses</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('vehicle-types*') ? 'active fw-bold' : '' }}" href="{{ Route::has('vehicle-types.index') ? route('vehicle-types.index') : '#' }}"><i class="bi bi-truck text-secondary"></i> Jenis Kendaraan</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('master-data/import*') ? 'active fw-bold' : '' }}" href="{{ Route::has('master-data.import.index') ? route('master-data.import.index') : '#' }}"><i class="bi bi-file-earmark-excel text-success"></i> Import Data Massal</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('rekon-ebmd*') ? 'active fw-bold' : '' }}" href="{{ route('rekon-ebmd.index') }}"><i class="bi bi-arrow-repeat text-primary"></i> Rekonsiliasi e-BMD</a></li>
                    </ul>
                </div>
                @endif

                @if(Auth::check() && Auth::user()->role === \App\Enums\UserRole::SUPERADMIN)
                <!-- 7. PENGATURAN SISTEM -->
                <div class="dropdown">
                    <button class="btn btn-sm border-0 fw-semibold text-navy d-flex align-items-center gap-1.5 px-3 py-1.5 rounded-pill nav-pill-btn {{ Request::is('settings*') || Request::is('users*') || Request::is('activities*') ? 'active-pill bg-secondary text-white shadow-sm' : 'bg-light hover-light' }}" 
                            type="button" data-bs-toggle="dropdown" aria-expanded="false">
                        <i class="bi bi-gear-fill {{ Request::is('settings*') || Request::is('users*') || Request::is('activities*') ? 'text-white' : 'text-secondary' }}"></i> 
                        <span>Pengaturan</span> 
                        <i class="bi bi-chevron-down opacity-75 small" style="font-size: 0.65rem;"></i>
                    </button>
                    <ul class="dropdown-menu border-0 shadow-lg rounded-3 py-1.5 mt-2">
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('users*') ? 'active fw-bold' : '' }}" href="{{ Route::has('users.index') ? route('users.index') : '#' }}"><i class="bi bi-people-fill text-primary"></i> Manajemen Pengguna</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('settings') ? 'active fw-bold' : '' }}" href="{{ Route::has('settings.index') ? route('settings.index') : '#' }}"><i class="bi bi-sliders text-info"></i> Pengaturan Sistem</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('settings/rekon-kendaraan*') ? 'active fw-bold' : '' }}" href="{{ Route::has('settings.rekon-kendaraan.index') ? route('settings.rekon-kendaraan.index') : '#' }}"><i class="bi bi-intersect text-primary"></i> Rekon Kendaraan (3-Arah)</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('reports/settings*') ? 'active fw-bold' : '' }}" href="{{ Route::has('reports.settings.index') ? route('reports.settings.index') : '#' }}"><i class="bi bi-printer-fill text-success"></i> Pengaturan Cetak</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('settings/backups*') ? 'active fw-bold' : '' }}" href="{{ Route::has('settings.backups.index') ? route('settings.backups.index') : '#' }}"><i class="bi bi-database-fill-gear text-warning"></i> Backup & Restore</a></li>
                        <li><a class="dropdown-item py-2 px-3 small d-flex align-items-center gap-2 {{ Request::is('activities*') ? 'active fw-bold' : '' }}" href="{{ Route::has('activities.index') ? route('activities.index') : '#' }}"><i class="bi bi-journal-text text-danger"></i> Log Aktivitas</a></li>
                    </ul>
                </div>
                @endif
            </div>
        </div>
    </div>
</div>
