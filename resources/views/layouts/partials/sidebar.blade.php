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
        <!-- 1. DASHBOARD UTAMA (COLLAPSIBLE GROUP FOR ALL 4 DASHBOARDS) -->
        <div class="module-group module-sipat mb-2">
            <a class="module-header {{ Request::is('home') || Request::is('sipat/dashboard*') || Request::is('elabel/dashboard*') || Request::is('erandis/dashboard*') ? '' : 'collapsed' }}" 
               data-bs-toggle="collapse" 
               data-bs-target="#moduleDashboardGroup" 
               aria-expanded="{{ Request::is('home') || Request::is('sipat/dashboard*') || Request::is('elabel/dashboard*') || Request::is('erandis/dashboard*') ? 'true' : 'false' }}"
               data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="DASHBOARD UTAMA">
                <div class="module-header-title">
                    <i class="bi bi-grid-1x2-fill module-icon text-primary"></i>
                    <span class="module-name">DASHBOARD</span>
                </div>
                <i class="bi bi-chevron-down chevron-icon"></i>
            </a>
            <div id="moduleDashboardGroup" class="collapse {{ Request::is('home') || Request::is('sipat/dashboard*') || Request::is('elabel/dashboard*') || Request::is('erandis/dashboard*') ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                <ul class="submenu-list py-1">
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
                    @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin']))
                    <li class="{{ Request::is('elabel/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('elabel.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard eLABEL">
                            <i class="bi bi-box-seam-fill text-success"></i>
                            <span>Dashboard eLABEL</span>
                        </a>
                    </li>
                    @endif
                    <li class="{{ Request::is('erandis/dashboard*') ? 'active' : '' }}">
                        <a href="{{ route('erandis.dashboard') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Dashboard eRANDIS">
                            <i class="bi bi-car-front-fill text-warning"></i>
                            <span>Dashboard eRANDIS</span>
                        </a>
                    </li>
                </ul>
            </div>
        </div>

        <div class="sidebar-divider my-3"></div>

        <!-- 2. MODULE ACCORDION (TERSTRUKTUR PER MODUL) -->
        <div class="accordion sidebar-accordion" id="moduleAccordion">

            <!-- MODUL: SIPAT (Blue Accent) -->
            <div class="module-group module-sipat">
                <a class="module-header {{ Request::is('sipat*') ? '' : 'collapsed' }}" 
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleSipat" 
                   aria-expanded="{{ Request::is('sipat*') ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="PENSERTIFIKATAN TANAH">
                    <div class="module-header-title">
                        <i class="bi bi-geo-alt-fill module-icon text-primary"></i>
                        <span class="module-name">PENSERTIFIKATAN TANAH</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleSipat" class="collapse {{ Request::is('sipat*') ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    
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

            <!-- MODUL: ERANDIS (Yellow/Orange Accent) -->
            <div class="module-group module-erandis">
                <a class="module-header {{ (Request::is('vehicles*', 'reports*') && !Request::is('reports/settings*')) ? '' : 'collapsed' }}" 
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleErandis" 
                   aria-expanded="{{ (Request::is('vehicles*', 'reports*') && !Request::is('reports/settings*')) ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="ERANDIS">
                    <div class="module-header-title">
                        <i class="bi bi-car-front-fill module-icon text-warning"></i>
                        <span class="module-name">KENDARAAN DINAS</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleErandis" class="collapse {{ (Request::is('vehicles*', 'reports*') && !Request::is('reports/settings*')) ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    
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

                </div>
            </div>

            @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin']))
            <!-- MODUL: ELABEL (Light Blue/Cyan Accent) -->
            <div class="module-group module-elabel">
                <a class="module-header {{ Request::is('elabel*') ? '' : 'collapsed' }}" 
                   data-bs-toggle="collapse" 
                   data-bs-target="#moduleElabel" 
                   aria-expanded="{{ Request::is('elabel*') ? 'true' : 'false' }}"
                   data-bs-toggle-tooltip="tooltip" data-bs-placement="right" title="ELABEL">
                    <div class="module-header-title">
                        <i class="bi bi-archive-fill module-icon text-info"></i>
                        <span class="module-name">MANAJEMEN ARSIP</span>
                    </div>
                    <i class="bi bi-chevron-down chevron-icon"></i>
                </a>
                <div id="moduleElabel" class="collapse {{ Request::is('elabel*') ? 'show' : '' }}" data-bs-parent="#moduleAccordion">
                    
                    <!-- Nested Submenu 1: Dokumen BPKB -->
                    @php
                        $isBpkbPinjamFisikActive = Request::is('elabel/peminjaman*') && request('loan_type') === 'pinjam_fisik';
                        $isBpkbGroupOpen = Request::is('elabel/bpkb*', 'elabel/boxes*') || $isBpkbPinjamFisikActive;
                    @endphp
                    <div class="nested-group">
                        <a class="nested-header {{ $isBpkbGroupOpen ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#elabelSubBpkb"
                           role="button"
                           aria-expanded="{{ $isBpkbGroupOpen ? 'true' : 'false' }}">
                            <span><i class="bi bi-card-heading me-1 text-primary"></i> DOKUMEN BPKB</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="elabelSubBpkb" class="collapse {{ $isBpkbGroupOpen ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('elabel/bpkb') || Request::is('elabel/bpkb/*') && !Request::is('elabel/bpkb-deleted*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Katalog BPKB Kendaraan">
                                        <i class="bi bi-card-checklist"></i>
                                        <span>Katalog BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ $isBpkbPinjamFisikActive ? 'active' : '' }}">
                                    <a href="{{ route('elabel.peminjaman.index', ['loan_type' => 'pinjam_fisik']) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="BPKB Sedang Dipinjamkan (Fisik)">
                                        <i class="bi bi-arrow-left-right"></i>
                                        <span>BPKB Dipinjamkan</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/bpkb-deleted*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb-deleted.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="BPKB Keluar">
                                        <i class="bi bi-box-arrow-right"></i>
                                        <span>BPKB Keluar</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box & Lokasi Rak BPKB">
                                        <i class="bi bi-box-seam"></i>
                                        <span>Box BPKB</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/bpkb-smart-extractor*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.bpkb.smart-extractor.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Smart BPKB PDF Folder Scanner">
                                        <i class="bi bi-folder-symlink-fill text-info"></i>
                                        <span>Smart Folder Scanner</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Nested Submenu 2: Sertifikat Tanah -->
                    <div class="nested-group">
                        <a class="nested-header {{ Request::is('elabel/sertifikat*') ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#elabelSubSertifikat"
                           role="button"
                           aria-expanded="{{ Request::is('elabel/sertifikat*') ? 'true' : 'false' }}">
                            <span><i class="bi bi-patch-check me-1 text-success"></i> SERTIFIKAT TANAH</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="elabelSubSertifikat" class="collapse {{ Request::is('elabel/sertifikat*') ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('elabel/sertifikat') || Request::is('elabel/sertifikat/*') && !Request::is('elabel/sertifikat-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.sertifikat.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Katalog Sertifikat Tanah">
                                        <i class="bi bi-patch-check-fill"></i>
                                        <span>Katalog Sertifikat</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/sertifikat-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.sertifikat-boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box Sertifikat Tanah">
                                        <i class="bi bi-archive"></i>
                                        <span>Box Sertifikat Tanah</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Nested Submenu 3: Surat Penyerahan & Layanan -->
                    @php
                        $isSuratGroupOpen = Request::is('elabel/surat-penyerahan*') || (Request::is('elabel/peminjaman*') && request('loan_type') !== 'pinjam_fisik');
                    @endphp
                    <div class="nested-group">
                        <a class="nested-header {{ $isSuratGroupOpen ? '' : 'collapsed' }}"
                           data-bs-toggle="collapse"
                           href="#elabelSubSurat"
                           role="button"
                           aria-expanded="{{ $isSuratGroupOpen ? 'true' : 'false' }}">
                            <span><i class="bi bi-folder-symlink me-1 text-warning"></i> SURAT PENYERAHAN</span>
                            <i class="bi bi-chevron-down nested-chevron"></i>
                        </a>
                        <div id="elabelSubSurat" class="collapse {{ $isSuratGroupOpen ? 'show' : '' }}">
                            <ul class="submenu-list">
                                <li class="{{ Request::is('elabel/surat-penyerahan') || Request::is('elabel/surat-penyerahan/*') && !Request::is('elabel/surat-penyerahan-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.surat-penyerahan.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Surat Penyerahan Arsip">
                                        <i class="bi bi-file-earmark-text"></i>
                                        <span>Surat Penyerahan</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/surat-penyerahan-boxes*') ? 'active' : '' }}">
                                    <a href="{{ route('elabel.surat-penyerahan-boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box Surat Penyerahan">
                                        <i class="bi bi-folder2-open"></i>
                                        <span>Box Surat Penyerahan</span>
                                    </a>
                                </li>
                                <li class="{{ Request::is('elabel/peminjaman*') && request('loan_type') !== 'pinjam_fisik' ? 'active' : '' }}">
                                    <a href="{{ route('elabel.peminjaman.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Peminjaman & Riwayat">
                                        <i class="bi bi-clock-history"></i>
                                        <span>Request Scan & Pinjam</span>
                                    </a>
                                </li>
                            </ul>
                        </div>
                    </div>

                    <!-- Loop Otomatis: Menu & Submenu Mandiri per Kategori Arsip Dinamis (seperti BPKB & Sertifikat) -->
                    @if(!empty($sidebarDynamicArchiveTypes) && $sidebarDynamicArchiveTypes->isNotEmpty())
                        @foreach($sidebarDynamicArchiveTypes as $type)
                            @php
                                $currentTypeId = request('type_id') ?? (isset($item) && $item instanceof \App\Models\Elabel\Dynamic\ArchiveItem ? $item->archive_type_id : (isset($box) && $box instanceof \App\Models\Elabel\Dynamic\ArchiveBox ? $box->archive_type_id : null));
                                $typeCollapseId = 'elabelSubDynamicType_' . $type->id;
                                $isThisTypeActive = (Request::is('elabel/dynamic/items*') && $currentTypeId == $type->id)
                                                 || (Request::is('elabel/dynamic/boxes*') && $currentTypeId == $type->id);
                                $badgeColor = in_array($type->warna_badge, ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark']) ? $type->warna_badge : 'primary';
                                $iconClass = !empty($type->icon) ? $type->icon : 'bi-folder2';
                            @endphp
                            <div class="nested-group">
                                <a class="nested-header {{ $isThisTypeActive ? '' : 'collapsed' }}"
                                   data-bs-toggle="collapse"
                                   href="#{{ $typeCollapseId }}"
                                   role="button"
                                   aria-expanded="{{ $isThisTypeActive ? 'true' : 'false' }}">
                                    <span><i class="bi {{ $iconClass }} me-1 text-{{ $badgeColor }}"></i> {{ strtoupper($type->nama) }}</span>
                                    <i class="bi bi-chevron-down nested-chevron"></i>
                                </a>
                                <div id="{{ $typeCollapseId }}" class="collapse {{ $isThisTypeActive ? 'show' : '' }}">
                                    <ul class="submenu-list">
                                        <li class="{{ Request::is('elabel/dynamic/items*') && $currentTypeId == $type->id ? 'active' : '' }}">
                                            <a href="{{ route('elabel.dynamic.items.index', ['type_id' => $type->id]) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Katalog Berkas {{ $type->nama }}">
                                                <i class="bi bi-folder2-open"></i>
                                                <span>Katalog {{ $type->kode ?: 'Berkas' }}</span>
                                            </a>
                                        </li>
                                        <li class="{{ Request::is('elabel/dynamic/boxes*') && $currentTypeId == $type->id ? 'active' : '' }}">
                                            <a href="{{ route('elabel.dynamic.boxes.index', ['type_id' => $type->id]) }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Box Arsip {{ $type->nama }}">
                                                <i class="bi bi-box-seam"></i>
                                                <span>Box {{ $type->kode ?: 'Arsip' }}</span>
                                            </a>
                                        </li>
                                    </ul>
                                </div>
                            </div>
                        @endforeach
                    @endif

                    <!-- Nested Submenu Khusus Pengaturan: ARSIP DINAMIS (Hanya Superadmin) -->
                    @if(auth()->check() && auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN)
                        @php
                            $isDynamicSettingsActive = Request::is('elabel/dynamic/types*') 
                                || Request::is('elabel/dynamic/loans*') 
                                || (Request::is('elabel/dynamic/items*') && !request()->filled('type_id') && empty($currentTypeId))
                                || (Request::is('elabel/dynamic/boxes*') && !request()->filled('type_id') && empty($currentTypeId));
                        @endphp
                        <div class="nested-group">
                            <a class="nested-header {{ $isDynamicSettingsActive ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#elabelSubDynamicConfig"
                               role="button"
                               aria-expanded="{{ $isDynamicSettingsActive ? 'true' : 'false' }}">
                                <span><i class="bi bi-sliders me-1 text-secondary"></i> ARSIP DINAMIS</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="elabelSubDynamicConfig" class="collapse {{ $isDynamicSettingsActive ? 'show' : '' }}">
                                <ul class="submenu-list">
                                    <li class="{{ Request::is('elabel/dynamic/types*') ? 'active' : '' }}">
                                        <a href="{{ route('elabel.dynamic.types.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master Kategori & Form Builder">
                                            <i class="bi bi-sliders text-success"></i>
                                            <span>Master Kategori & Form</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('elabel/dynamic/items*') && !request()->filled('type_id') && empty($currentTypeId) ? 'active' : '' }}">
                                        <a href="{{ route('elabel.dynamic.items.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Semua Berkas Arsip Dinamis">
                                            <i class="bi bi-folder2-open text-primary"></i>
                                            <span>Semua Berkas</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('elabel/dynamic/boxes*') && !request()->filled('type_id') && empty($currentTypeId) ? 'active' : '' }}">
                                        <a href="{{ route('elabel.dynamic.boxes.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Manajemen Seluruh Box Arsip Dinamis">
                                            <i class="bi bi-box-seam text-warning"></i>
                                            <span>Manajemen Box</span>
                                        </a>
                                    </li>
                                    <li class="{{ Request::is('elabel/dynamic/loans*') ? 'active' : '' }}">
                                        <a href="{{ route('elabel.dynamic.loans.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Layanan Peminjaman & Scan Digital">
                                            <i class="bi bi-arrow-left-right text-info"></i>
                                            <span>Layanan Peminjaman</span>
                                        </a>
                                    </li>
                                </ul>
                            </div>
                        </div>
                    @endif

                </div>
            </div>
            @endif

            @if(auth()->check() && in_array(auth()->user()->role->value, ['superadmin', 'admin']))
                <!-- MODUL: MASTER DATA TERPADU (Purple/Indigo Accent) -->
                @php
                    $isMasterActive = Request::is('opds*', 'sub-opds*', 'master-data/wilayah*', 'master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*', 'master-data/import*', 'elabel/dynamic/types*');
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
                            <a class="nested-header {{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*', 'elabel/dynamic/types*') ? '' : 'collapsed' }}"
                               data-bs-toggle="collapse"
                               href="#masterSubKlasifikasi"
                               role="button"
                               aria-expanded="{{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*', 'elabel/dynamic/types*') ? 'true' : 'false' }}">
                                <span><i class="bi bi-tags me-1 text-warning"></i> KLASIFIKASI & JENIS</span>
                                <i class="bi bi-chevron-down nested-chevron"></i>
                            </a>
                            <div id="masterSubKlasifikasi" class="collapse {{ Request::is('master-data/nama-aset*', 'master-data/status-proses*', 'vehicle-types*', 'elabel/dynamic/types*') ? 'show' : '' }}">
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
                                    <li class="{{ Request::is('elabel/dynamic/types*') ? 'active' : '' }}">
                                        <a href="{{ route('elabel.dynamic.types.index') }}" data-bs-toggle="tooltip" data-bs-placement="right" title="Master Kategori & Form Builder Arsip Dinamis">
                                            <i class="bi bi-sliders"></i>
                                            <span>Kategori Form Arsip</span>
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
