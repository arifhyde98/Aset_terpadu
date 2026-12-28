<!-- Sidebar -->
<nav id="sidebar" class="sidebar-modern">
    <!-- Header / Brand -->
    <div class="sidebar-header d-flex align-items-center justify-content-between px-3 py-3">
        <a href="{{ route('home') }}" class="d-flex align-items-center gap-2 text-decoration-none">
            @php
                $siteLogo = \App\Models\Setting::get('site_logo');
            @endphp
            @if($siteLogo)
                <img src="{{ \App\Models\Setting::imageUrl($siteLogo) }}" alt="Logo" class="bg-white rounded-circle p-1 sidebar-logo" style="width: 36px; height: 36px; object-fit: contain;">
            @else
                <img src="{{ asset('images/hero-illustration.png') }}" alt="Logo" class="bg-white rounded-circle p-1 sidebar-logo" style="width: 36px; height: 36px; object-fit: contain;">
            @endif
            <div class="sidebar-brand-text">
                <div class="fw-bold fs-6 lh-1 text-white">SIPAT TERPADU</div>
                <small class="text-white-50 d-block mt-1" style="font-size: 0.65rem;">Sistem Aset Daerah</small>
            </div>
        </a>
        <div class="d-flex align-items-center gap-1">
            <button type="button" id="sidebarToggleCompact" class="btn btn-sm text-white-50 hover-white p-0 d-none d-md-inline-block border-0" data-bs-toggle="tooltip" data-bs-placement="right" title="Toggle Mode Ringkasan">
                <i class="bi bi-layout-sidebar-inset fs-5"></i>
            </button>
            <button type="button" id="sidebarCloseMobile" class="btn btn-sm text-white-50 hover-white p-1 d-md-none border-0" aria-label="Tutup Menu">
                <i class="bi bi-x-lg fs-5"></i>
            </button>
        </div>
    </div>

    <div class="sidebar-body px-2 py-3">
        <!-- 1. DASHBOARD UTAMA (COLLAPSIBLE GROUP FOR ALL DASHBOARDS) -->
        @php
            $isDashboardGroupActive = Request::is('home', 'sipat/dashboard*', 'elabel/dashboard*', 'elabel/dynamic/dashboard*', 'erandis/dashboard*', 'pemanfaatan/dashboard*');
            $isDynamicArchiveFeatureEnabled = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isEnabled();
        @endphp
        <div class="module-group module-sipat mb-2">
            <a class="module-header {{ $isDashboardGroupActive ? '' : 'collapsed' }}"
               data-bs-toggle="collapse" 
               data-bs-target="#moduleDashboardGroup" 
               aria-expanded="{{ $isDashboardGroupActive ? 'true' : 'false' }}"
               data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="DASHBOARD UTAMA">
                <div class="module-header-title">
                    <i class="bi bi-grid-1x2-fill module-icon text-primary"></i>
                    <span class="module-name">DASHBOARD</span>
                </div>
                <i class="bi bi-chevron-down chevron-icon"></i>
            </a>
            <div id="moduleDashboardGroup" class="collapse {{ $isDashboardGroupActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                <ul class="submenu-list py-1">
                    @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                    <li class="{{ Request::is('home') ? 'active' : '' }}">
                        <a href="{{ route('home') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard Utama (Ringkasan Terpadu)">
                            <i class="bi bi-grid-1x2-fill text-primary"></i>
                            <span>Dashboard Utama</span>
                        </a>
                    </li>
                    <li class="{{ Request::is('sipat/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('sipat.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard SIPAT">
                            <i class="bi bi-geo-alt-fill text-info"></i>
                            <span>Dashboard SIPAT</span>
                        </a>
                    </li>
                    @endif
                    @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin'], true))
                    <li class="{{ Request::is('elabel/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('elabel.dashboard') }}" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif data-bs-toggle="tooltip" data-bs-placement="right" title="Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)">
                            <i class="bi bi-box-seam-fill text-success"></i>
                            <span>Arsip Khusus</span>
                        </a>
                    </li>
                    @if($isDynamicArchiveFeatureEnabled)
                    <li class="{{ Request::is('elabel/dynamic/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('elabel.dynamic.dashboard') }}" @if(request()->routeIs('elabel.dynamic.dashboard')) aria-current="page" @endif data-bs-toggle="tooltip" data-bs-placement="right" title="Beranda Arsip Bidang">
                            <i class="bi bi-archive-fill text-info"></i>
                            <span>Beranda Arsip Bidang</span>
                        </a>
                    </li>
                    @endif
                    @elseif(auth()->check() && auth()->user()->role === \App\Enums\UserRole::ADMIN_ARSIP)
                    <li class="{{ Request::is('elabel/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('elabel.dashboard') }}" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif data-bs-toggle="tooltip" data-bs-placement="right" title="Beranda Arsip Bidang">
                            <i class="bi bi-archive-fill text-info"></i>
                            <span>Beranda Arsip Bidang</span>
                        </a>
                    </li>
                    @endif
                    @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                    <li class="{{ Request::is('erandis/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('erandis.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard eRANDIS">
                            <i class="bi bi-car-front-fill text-warning"></i>
                            <span>Dashboard eRANDIS</span>
                        </a>
                    </li>
                    <li class="{{ Request::is('pemanfaatan/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('pemanfaatan.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard Pemanfaatan BMD">
                            <i class="bi bi-briefcase-fill text-success"></i>
                            <span>Dashboard Pemanfaatan</span>
                        </a>
                    </li>
                    @endif
                </ul>
            </div>
        </div>

        <div class="sidebar-divider my-3"></div>

        <!-- 2. MODULE ACCORDION (TERSTRUKTUR PER MODUL) -->
        <div class="accordion sidebar-accordion" id="moduleAccordion">

            @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
            <!-- MODUL: SIPAT (Blue Accent) -->
            @php
                $isSipatSidebarActive = Request::is('sipat*', 'elabel/sertifikat*', 'elabel/sertifikat-boxes*', 'elabel/surat-penyerahan*', 'elabel/surat-penyerahan-boxes*');
                $isSipatArsipSidebarActive = Request::is('elabel/sertifikat*', 'elabel/sertifikat-boxes*', 'elabel/surat-penyerahan*', 'elabel/surat-penyerahan-boxes*');
            @endphp
            <div class="module-group module-sipat">
                <a class="module-header {{ $isSipatSidebarActive ? '' : 'collapsed' }}"
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleSipat" 
                   aria-expanded="{{ $isSipatSidebarActive ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="PENSERTIFIKATAN TANAH">
                    <div class="module-header-title">
                        <i class="bi bi-geo-alt-fill module-icon text-primary"></i>
                        <span class="module-name">PENSERTIFIKATAN TANAH</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleSipat" class="collapse {{ $isSipatSidebarActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    
                    <!-- Nested Submenu 1: Aset & Inventaris -->
                    <div class="nested-group">
                        <a class="nested-header {{ Request::is('sipat/aset*', 'sipat/peta*', 'sipat/target-pensertifikatan*', 'sipat/tanah-tak-tercatat*', 'sipat/laporan*') ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#sipatSubAset"
                           role="button"
                           aria-expanded="{{ Request::is('sipat/aset*', 'sipat/peta*', 'sipat/target-pensertifikatan*', 'sipat/tanah-tak-tercatat*', 'sipat/laporan*') ? 'true' : 'false' }}">
                            <span><i class="bi bi-journal-album me-1 text-primary"></i> ASET TANAH </span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="sipatSubAset" class="collapse {{ Request::is('sipat/aset*', 'sipat/peta*', 'sipat/target-pensertifikatan*', 'sipat/tanah-tak-tercatat*', 'sipat/laporan*') ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('sipat/aset*') ? 'active' : '' }}">
                                    <a href="{{ Route::has('sipat.aset.index') ? route('sipat.aset.index') : '#' }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Data Aset Tanah">
                                        <i class="bi bi-journal-text"></i>
                                        <span>Data Aset Tanah</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('sipat/tanah-tak-tercatat*') ? 'active' : '' }}">
                                    <a href="{{ route('sipat.tanah-tak-tercatat.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Tanah Belum / Tak Tercatat">
                                        <i class="bi bi-geo-alt"></i>
                                        <span>Tanah Belum Tercatat</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('sipat/target-pensertifikatan*') ? 'active' : '' }}">
                                    <a href="{{ route('sipat.target-pensertifikatan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Target Pensertifikatan Tahunan">
                                        <i class="bi bi-crosshair"></i>
                                        <span>Target Pensertifikatan</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('sipat/peta*') ? 'active' : '' }}">
                                    <a href="{{ Route::has('sipat.peta.index') ? route('sipat.peta.index') : '#' }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Peta Geografis GIS">
                                        <i class="bi bi-map"></i>
                                        <span>Peta Geografis GIS</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('sipat/laporan*') ? 'active' : '' }}">
                                    <a href="{{ route('sipat.laporan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Laporan Aset Tanah">
                                        <i class="bi bi-file-earmark-text"></i>
                                        <span>Laporan Aset Tanah</span>
                                    </a>
                                </li>
                                <li class="{{ (Request::is('rekon-ebmd*') || Request::is('vehicles/rekon-ebmd*')) && request('category') === 'tanah' ? 'active' : '' }}">
                                    <a href="{{ route('rekon-ebmd.index', ['category' => 'tanah']) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi & Sinkronisasi e-BMD Tanah">
                                        <i class="bi bi-arrow-repeat text-info"></i>
                                        <span>Rekonsiliasi e-BMD Tanah</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Nested Submenu 2: Dokumen & Pelaporan SKPT -->
                    @if(auth()->check() && auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN)
                    <div class="nested-group">
                        <a class="nested-header {{ Request::is('sipat/surat*', 'sipat/rekonsiliasi*') ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#sipatSubDokumen"
                           role="button"
                           aria-expanded="{{ Request::is('sipat/surat*', 'sipat/rekonsiliasi*') ? 'true' : 'false' }}">
                            <span><i class="bi bi-file-earmark-bar-graph me-1 text-info"></i> DOKUMEN & PELAPORAN</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="sipatSubDokumen" class="collapse {{ Request::is('sipat/surat*', 'sipat/rekonsiliasi*') ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('sipat/surat*') ? 'active' : '' }}">
                                    <a href="{{ Route::has('sipat.surat.skpt') ? route('sipat.surat.skpt') : '#' }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Cetak Surat SKPT">
                                        <i class="bi bi-file-earmark-word"></i>
                                        <span>Cetak Surat SKPT</span>
                                    </a>
                                </li>
                                
                                <li class="{{ Request::is('sipat/rekonsiliasi*') ? 'active' : '' }}">
                                    <a href="{{ Route::has('sipat.rekonsiliasi.index') ? route('sipat.rekonsiliasi.index') : '#' }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi Arsip">
                                        <i class="bi bi-arrow-left-right"></i>
                                        <span>Rekonsiliasi Arsip</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    @endif

                    @if(auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                    <!-- Nested Submenu 3: Arsip Pertanahan -->
                    <div class="nested-group">
                        <a class="nested-header {{ $isSipatArsipSidebarActive ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#sipatSubArsip"
                           role="button"
                           aria-expanded="{{ $isSipatArsipSidebarActive ? 'true' : 'false' }}">
                            <span><i class="bi bi-archive me-1 text-primary"></i> ARSIP PERTANAHAN</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="sipatSubArsip" class="collapse {{ $isSipatArsipSidebarActive ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('elabel/sertifikat*') && !Request::is('elabel/sertifikat-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.sertifikat.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Katalog Sertifikat Tanah">
                                        <i class="bi bi-patch-check"></i>
                                        <span>Katalog Sertifikat Tanah</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/sertifikat-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.sertifikat-boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box Sertifikat Tanah">
                                        <i class="bi bi-box-seam"></i>
                                        <span>Box Sertifikat Tanah</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/surat-penyerahan*') && !Request::is('elabel/surat-penyerahan-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.surat-penyerahan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Surat Penyerahan">
                                        <i class="bi bi-file-earmark-text"></i>
                                        <span>Surat Penyerahan</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/surat-penyerahan-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.surat-penyerahan-boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box Surat Penyerahan">
                                        <i class="bi bi-box-seam"></i>
                                        <span>Box Surat Penyerahan</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    @endif

                </div>
            </div>
            <!-- MODUL: BANGUNAN (KIB C) -->
            <div class="module-group module-bangunan">
                <a class="module-header {{ Request::is('bangunan*') ? '' : 'collapsed' }}" 
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleBangunan" 
                   aria-expanded="{{ Request::is('bangunan*') ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="KIB C BANGUNAN">
                    <div class="module-header-title">
                        <i class="bi bi-building-fill module-icon text-info"></i>
                        <span class="module-name">KIB C (BANGUNAN)</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleBangunan" class="collapse {{ Request::is('bangunan*') ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    <ul class="submenu-list">
                        <li class="{{ Request::is('bangunan') || (Request::is('bangunan/*') && !Request::is('bangunan/peta*', 'bangunan/laporan*')) ? 'active' : '' }}">
                            <a href="{{ route('bangunan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Daftar Gedung & Bangunan">
                                <i class="bi bi-building"></i>
                                <span>Data Bangunan</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('bangunan/peta*') ? 'active' : '' }}">
                            <a href="{{ route('bangunan.peta.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Peta Sebaran Gedung GIS">
                                <i class="bi bi-geo-alt"></i>
                                <span>Peta GIS Gedung</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('bangunan/laporan*') ? 'active' : '' }}">
                            <a href="{{ route('bangunan.laporan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Laporan KIB C Permendagri">
                                <i class="bi bi-file-earmark-pdf"></i>
                                <span>Laporan KIB C</span>
                            </a>
                        </li>
                        <li class="{{ (Request::is('rekon-ebmd*') || Request::is('vehicles/rekon-ebmd*')) && request('category') === 'bangunan' ? 'active' : '' }}">
                            <a href="{{ route('rekon-ebmd.index', ['category' => 'bangunan']) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi & Sinkronisasi e-BMD Bangunan">
                                <i class="bi bi-arrow-repeat text-info"></i>
                                <span>Rekonsiliasi e-BMD Bangunan</span>
                            </a>
                        </li>
                    </ul>
                </div>
            </div>

            <!-- MODUL: PEMANFAATAN BMD (Permendagri 19/2016 jo. 7/2024) -->
            <div class="module-group module-sipat">
                <a class="module-header {{ Request::is('pemanfaatan*') && !Request::is('pemanfaatan/dashboard*') ? '' : 'collapsed' }}"
                   data-bs-toggle="collapse"
                   data-bs-target="#modulePemanfaatan"
                   aria-expanded="{{ Request::is('pemanfaatan*') && !Request::is('pemanfaatan/dashboard*') ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="PEMANFAATAN BMD">
                    <div class="module-header-title">
                        <i class="bi bi-briefcase-fill module-icon text-success"></i>
                        <span class="module-name">PEMANFAATAN BMD</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="modulePemanfaatan" class="collapse {{ Request::is('pemanfaatan*') && !Request::is('pemanfaatan/dashboard*') ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    <ul class="submenu-list">
                        <li class="{{ Request::is('pemanfaatan/dashboard*') ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard Pemanfaatan BMD">
                                <i class="bi bi-speedometer2"></i>
                                <span>Dashboard Pemanfaatan</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('pemanfaatan') || (Request::is('pemanfaatan/*') && !Request::is('pemanfaatan/dashboard*', 'pemanfaatan/jatuh-tempo*', 'pemanfaatan/pembayaran*', 'pemanfaatan/laporan*', 'pemanfaatan/mitra*')) ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Data Pemanfaatan BMD">
                                <i class="bi bi-journal-check"></i>
                                <span>Data Pemanfaatan BMD</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('pemanfaatan/jatuh-tempo*') ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.jatuh-tempo') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Monitoring Jatuh Tempo Kontrak">
                                <i class="bi bi-clock-history"></i>
                                <span>Monitoring Jatuh Tempo</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('pemanfaatan/pembayaran*') ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.pembayaran.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Penerimaan & Setoran RKUD">
                                <i class="bi bi-cash-coin"></i>
                                <span>Setoran RKUD (PAD)</span>
                            </a>
                        </li>
                        <li class="{{ Request::is('pemanfaatan/laporan*') ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.laporan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pusat Laporan Pemanfaatan BMD">
                                <i class="bi bi-file-earmark-bar-graph"></i>
                                <span>Laporan Pemanfaatan</span>
                            </a>
                        </li>
                        @if(auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                        <li class="{{ Request::is('pemanfaatan/mitra*') ? 'active' : '' }}">
                            <a href="{{ route('pemanfaatan.mitra.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master Mitra Pemanfaatan">
                                <i class="bi bi-people"></i>
                                <span>Master Mitra</span>
                            </a>
                        </li>
                        @endif
                    </ul>
                </div>
            </div>

            <!-- MODUL: ERANDIS (Yellow/Orange Accent) -->
            @php
                $isErandisSidebarActive = (Request::is('vehicles*', 'reports*', 'elabel/bpkb*', 'elabel/boxes*', 'elabel/peminjaman*') && !Request::is('reports/settings*'));
                $isErandisBpkbSidebarActive = Request::is('elabel/bpkb*', 'elabel/boxes*', 'elabel/peminjaman*');
            @endphp
            <div class="module-group module-erandis">
                <a class="module-header {{ $isErandisSidebarActive ? '' : 'collapsed' }}"
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleErandis" 
                   aria-expanded="{{ $isErandisSidebarActive ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="ERANDIS">
                    <div class="module-header-title">
                        <i class="bi bi-car-front-fill module-icon text-warning"></i>
                        <span class="module-name">KENDARAAN DINAS</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleErandis" class="collapse {{ $isErandisSidebarActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    <!-- Nested Submenu 1: Inventaris Kendaraan -->
                    <div class="nested-group">
                        <a class="nested-header {{ Request::is('vehicles*') ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#erandisSubKendaraan"
                           role="button"
                           aria-expanded="{{ Request::is('vehicles*') ? 'true' : 'false' }}">
                            <span><i class="bi bi-car-front me-1 text-warning"></i> MANAJEMEN KENDARAAN</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="erandisSubKendaraan" class="collapse {{ Request::is('vehicles*', 'reports*') && !Request::is('reports/settings*') ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('vehicles*') && !Request::is('vehicles/rekon-bpkb') && !Request::is('vehicles/rekon-ebmd*') ? 'active' : '' }}">
                                    <a href="{{ route('vehicles.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Data Kendaraan">
                                        <i class="bi bi-truck"></i>
                                        <span>Data Kendaraan Dinas</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('reports') || (Request::is('reports*') && !Request::is('reports/settings*')) ? 'active' : '' }}">
                                    <a href="{{ route('reports.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Laporan Kendaraan">
                                        <i class="bi bi-graph-up"></i>
                                        <span>Laporan Kendaraan Dinas</span>
                                    </a>
                                </li>
                                <li class="{{ (Request::is('rekon-ebmd*') || Request::is('vehicles/rekon-ebmd*')) && (request('category') === 'vehicle' || !request()->has('category')) ? 'active' : '' }}">
                                    <a href="{{ route('rekon-ebmd.index', ['category' => 'vehicle']) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi & Sinkronisasi Fleksibel e-BMD Kemendagri">
                                        <i class="bi bi-arrow-repeat text-warning"></i>
                                        <span>Rekonsiliasi e-BMD</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('vehicles/rekon-bpkb') ? 'active' : '' }}">
                                    <a href="{{ route('vehicles.rekon-bpkb') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi BPKB">
                                        <i class="bi bi-arrow-left-right"></i>
                                        <span>Rekonsiliasi BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('vehicles/pinjam-pakai*') ? 'active' : '' }}">
                                    <a href="{{ Route::has('vehicles.pinjam-pakai.index') ? route('vehicles.pinjam-pakai.index') : '#' }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pinjam Pakai BMD">
                                        <i class="bi bi-journal-arrow-up"></i>
                                        <span>Kendaraan Pinjam Pakai</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    @if(auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                    <!-- Nested Submenu 2: Arsip BPKB -->
                    <div class="nested-group">
                        <a class="nested-header {{ $isErandisBpkbSidebarActive ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#erandisSubBpkb"
                           role="button"
                           aria-expanded="{{ $isErandisBpkbSidebarActive ? 'true' : 'false' }}">
                            <span><i class="bi bi-journal-check me-1 text-warning"></i> ARSIP BPKB</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="erandisSubBpkb" class="collapse {{ $isErandisBpkbSidebarActive ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('elabel/bpkb*') && !Request::is('elabel/bpkb-smart-extractor*') && !Request::is('elabel/bpkb-deleted*') && request('ocr_status') !== 'pending' ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Katalog BPKB">
                                        <i class="bi bi-journal-check"></i>
                                        <span>Katalog BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box BPKB">
                                        <i class="bi bi-box-seam"></i>
                                        <span>Box BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/bpkb-smart-extractor*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb.smart-extractor.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Smart Folder Scanner">
                                        <i class="bi bi-folder-symlink"></i>
                                        <span>Smart Folder Scanner</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/bpkb') && request('ocr_status') === 'pending' ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb.index', ['ocr_status' => 'pending']) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Verifikasi OCR BPKB">
                                        <i class="bi bi-file-earmark-check"></i>
                                        <span>Verifikasi OCR BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/peminjaman*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.peminjaman.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Peminjaman & Scan BPKB">
                                        <i class="bi bi-arrow-left-right"></i>
                                        <span>Peminjaman &amp; Scan BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/bpkb-deleted*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb-deleted.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="BPKB Keluar">
                                        <i class="bi bi-archive"></i>
                                        <span>BPKB Keluar</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>
                    @endif

                </div>
            </div>
            @endif

            @if(!empty($archiveGroups))
            <!-- MODUL: ELABEL (Light Blue/Cyan Accent) -->
            @php
                $isDynamicArchiveModuleActive = Request::is('elabel/dynamic*') && !Request::is('elabel/dynamic/dashboard*');
            @endphp
            <div class="module-group module-elabel">
                <a class="module-header {{ $isDynamicArchiveModuleActive ? '' : 'collapsed' }}"
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleElabel" 
                   aria-expanded="{{ $isDynamicArchiveModuleActive ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="Manajemen Arsip">
                    <div class="module-header-title">
                        <i class="bi bi-archive-fill module-icon text-info"></i>
                        <span class="module-name">MANAJEMEN ARSIP</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleElabel" class="collapse {{ $isDynamicArchiveModuleActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    @foreach($archiveGroups as $key => $group)
                        <div class="nested-group">
                            <a class="nested-header {{ $group['active'] ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse" href="#archive-{{ $key }}" role="button"
                               aria-controls="archive-{{ $key }}" aria-expanded="{{ $group['active'] ? 'true' : 'false' }}">
                                <span><i class="bi {{ $group['icon'] }} me-1 text-info"></i> {{ $group['title'] }}</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="archive-{{ $key }}" class="collapse {{ $group['active'] ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    @foreach($group['links'] as $link)
                                        <li class="{{ $link['active'] ? 'active' : '' }}">
                                            <a href="{{ $link['url'] }}" data-bs-toggle="tooltip" data-bs-placement="right"
                                               title="{{ $link['label'] }}" @if($link['active']) aria-current="page" @endif>
                                                <i class="bi {{ $link['icon'] }}"></i>
                                                <span>{{ $link['label'] }}</span>
                                            </a>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
            @endif

            @if(auth()->check() && in_array(auth()->user()->role->value, ['superadmin', 'admin']))
                <!-- MODUL: MASTER DATA TERPADU (Purple/Indigo Accent) -->
                @php
                    $isMasterActive = Request::is('opds*', 'sub-opds*', 'master-data/wilayah*', 'master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*', 'master-data/import*');
                @endphp
                <div class="module-group module-master">
                    <a class="module-header {{ $isMasterActive ? '' : 'collapsed' }}" 
                       data-bs-toggle="collapse" 
                       data-bs-target="#moduleMasterData" 
                       aria-expanded="{{ $isMasterActive ? 'true' : 'false' }}"
                       data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="MASTER DATA TERPADU">
                        <div class="module-header-title">
                            <i class="bi bi-database-fill-gear module-icon text-primary"></i>
                            <span class="module-name">MASTER DATA</span>
                        </div>
                        <i class="bi bi-chevron-down chevron-icon"></i>
                    </a>
                    <div id="moduleMasterData" class="collapse {{ $isMasterActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                        
                        <!-- Submenu 1: Instansi & Unit Kerja (OPD & Sub-OPD) -->
                        <div class="nested-group">
                            <a class="nested-header {{ Request::is('opds*', 'sub-opds*') ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#masterSubInstansi"
                               role="button"
                               aria-expanded="{{ Request::is('opds*', 'sub-opds*') ? 'true' : 'false' }}">
                                <span><i class="bi bi-building me-1 text-primary"></i> INSTANSI & UNIT KERJA</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="masterSubInstansi" class="collapse {{ Request::is('opds*', 'sub-opds*') ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    <li class="{{ Request::is('opds*') ? 'active' : '' }}">
                                        <a href="{{ route('opds.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master OPD / Instansi (Terpadu)">
                                            <i class="bi bi-diagram-3"></i>
                                            <span>Master OPD (Terpadu)</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('sub-opds*') ? 'active' : '' }}">
                                        <a href="{{ route('sub-opds.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Sub-OPD (Kuasa Pengguna Barang / Kelurahan / Puskesmas)">
                                            <i class="bi bi-diagram-2"></i>
                                            <span>Sub-OPD (KPB)</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Submenu 2: Wilayah Administratif -->
                        <div class="nested-group">
                            <a class="nested-header {{ Request::is('master-data/wilayah*') ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#masterSubWilayah"
                               role="button"
                               aria-expanded="{{ Request::is('master-data/wilayah*') ? 'true' : 'false' }}">
                                <span><i class="bi bi-geo-alt me-1 text-success"></i> WILAYAH & PEJABAT</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="masterSubWilayah" class="collapse {{ Request::is('master-data/wilayah*') ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    <li class="{{ Request::is('master-data/wilayah*') ? 'active' : '' }}">
                                        <a href="{{ route('master.wilayah.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master Kecamatan, Desa, Camat & Kades">
                                            <i class="bi bi-map"></i>
                                            <span>Kecamatan & Desa</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Submenu 3: Klasifikasi & Referensi -->
                        <div class="nested-group">
                            <a class="nested-header {{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*') ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#masterSubKlasifikasi"
                               role="button"
                               aria-expanded="{{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*') ? 'true' : 'false' }}">
                                <span><i class="bi bi-tags me-1 text-warning"></i> KLASIFIKASI & JENIS</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="masterSubKlasifikasi" class="collapse {{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*') ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    <li class="{{ Request::is('master-data/nama-aset*') ? 'active' : '' }}">
                                        <a href="{{ route('master.nama-aset.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master Nama Aset Tanah (KIB A)">
                                            <i class="bi bi-card-checklist"></i>
                                            <span>Nama Aset Tanah</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('master-data/status-proses*') ? 'active' : '' }}">
                                        <a href="{{ route('status-proses.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Status Proses Pensertifikatan Tanah">
                                            <i class="bi bi-tags"></i>
                                            <span>Status Proses Tanah</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('vehicle-types*') ? 'active' : '' }}">
                                        <a href="{{ route('vehicle-types.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Jenis & Kategori Kendaraan Dinas">
                                            <i class="bi bi-car-front"></i>
                                            <span>Jenis Kendaraan</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>

                        <!-- Submenu 4: Integrasi Data -->
                        <div class="nested-group">
                            <a class="nested-header {{ Request::is('master-data/import*') ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#masterSubImport"
                               role="button"
                               aria-expanded="{{ Request::is('master-data/import*') ? 'true' : 'false' }}">
                                <span><i class="bi bi-arrow-down-up me-1 text-info"></i> IMPORT DATA</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="masterSubImport" class="collapse {{ Request::is('master-data/import*') ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    <li class="{{ Request::is('master-data/import*') ? 'active' : '' }}">
                                        <a href="{{ route('master.import.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Import Data Aset Tanah & Status Proses">
                                            <i class="bi bi-file-earmark-arrow-up"></i>
                                            <span>Import Data SIPAT</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('rekon-ebmd*') ? 'active' : '' }}">
                                        <a href="{{ route('rekon-ebmd.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pusat Rekonsiliasi e-BMD Terpadu Lintas Modul">
                                            <i class="bi bi-arrow-repeat text-primary"></i>
                                            <span>Pusat Rekonsiliasi e-BMD</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>

                    </div>
                </div>
            @endif

            <!-- MODUL: PENGATURAN SISTEM (GLOBAL UTILITY & ADMIN) -->
            @if(auth()->check() && auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN)
                @php
                    $isSystemActive = Request::is('users*', 'settings*', 'master-data/kop-surat*', 'activities*');
                @endphp
                <div class="module-group module-system">
                    <a class="module-header {{ $isSystemActive ? '' : 'collapsed' }}" 
                       data-bs-toggle="collapse" 
                       data-bs-target="#moduleSystem" 
                       aria-expanded="{{ $isSystemActive ? 'true' : 'false' }}"
                       data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="PENGATURAN SISTEM">
                        <div class="module-header-title">
                            <i class="bi bi-gear-wide-connected module-icon text-success"></i>
                            <span class="module-name">PENGATURAN SISTEM</span>
                        </div>
                        <i class="bi bi-chevron-down chevron-icon"></i>
                    </a>
                    <div id="moduleSystem" class="collapse {{ $isSystemActive ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                        <ul class="submenu-list">
                            <li class="{{ Request::is('users*') ? 'active' : '' }}">
                                <a href="{{ route('users.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Manajemen Pengguna">
                                    <i class="bi bi-people-fill"></i>
                                    <span>Manajemen Pengguna</span>
                                </a>
                            </li>
                            <li class="{{ Request::is('settings') ? 'active' : '' }}">
                                <a href="{{ route('settings.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pengaturan Identitas & Logo Sistem">
                                    <i class="bi bi-gear"></i>
                                    <span>Pengaturan Sistem</span>
                                </a>
                            </li>
                            <li class="{{ Request::is('settings/rekon-kendaraan*') ? 'active' : '' }}">
                                <a href="{{ route('settings.rekon-kendaraan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Rekonsiliasi Kendaraan 3-Arah (e-BMD - Real Fisik - BPKB)">
                                    <i class="bi bi-intersect text-info"></i>
                                    <span>Rekon Kendaraan (3-Arah)</span>
                                </a>
                            </li>
                            @if(auth()->user()->role?->value === 'superadmin' || auth()->user()->role === 'superadmin' || (method_exists(auth()->user(), 'isSuperAdmin') && auth()->user()->isSuperAdmin()))
                            <li class="{{ Request::is('settings/ai*') ? 'active' : '' }}">
                                <a href="{{ route('settings.ai.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pengaturan Mesin AI Assistant & Gateway">
                                    <i class="bi bi-robot text-primary"></i>
                                    <span>AI Assistant Engine</span>
                                </a>
                            </li>
                            @endif
                            <li class="{{ Request::is('reports/settings*', 'settings/reports*') ? 'active' : '' }}">
                                <a href="{{ route('settings.reports.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Pengaturan Dokumen Cetak (Format & Pejabat)">
                                    <i class="bi bi-printer-fill text-primary"></i>
                                    <span>Pengaturan Cetak Laporan</span>
                                </a>
                            </li>
                            <li class="{{ Request::is('master-data/kop-surat*') ? 'active' : '' }}">
                                <a href="{{ route('master.kop-settings.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master KOP Surat Pemda">
                                    <i class="bi bi-file-earmark-pdf text-danger"></i>
                                    <span>KOP Surat Pemda</span>
                                </a>
                            </li>
                            <li class="{{ Request::is('settings/backups*') ? 'active' : '' }}">
                                <a href="{{ route('settings.backups.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Backup & Restore Database">
                                    <i class="bi bi-cloud-arrow-down text-info"></i>
                                    <span>Backup Sistem</span>
                                </a>
                            </li>
                            <li class="{{ Request::is('activities*') ? 'active' : '' }}">
                                <a href="{{ route('activities.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Log Aktivitas Terpadu">
                                    <i class="bi bi-shield-check text-success"></i>
                                    <span>Log Aktivitas Terpadu</span>
                                </a>
                            </li>
                        </ul>
                    </div>
                </div>
            @endif

        </div>
    </div>

    <!-- Footer Logout -->
    <div class="sidebar-footer px-3 py-3 border-top border-white border-opacity-10">
        <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="sidebar-logout-link d-flex align-items-center gap-2 text-danger text-decoration-none fw-semibold small" data-bs-toggle="tooltip" data-bs-placement="right" title="Logout">
            <i class="bi bi-box-arrow-left fs-5"></i>
            <span class="logout-text">Logout</span>
        </a>
    </div>
</nav>
