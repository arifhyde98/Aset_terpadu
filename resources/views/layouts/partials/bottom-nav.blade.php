@php
    $isSipatActive = request()->routeIs('sipat.*') || (request()->routeIs('master.*') && !request()->routeIs('master.opd-mapping.*')) || (request()->routeIs('activities.*') && request('module') === 'sipat') || Request::is('elabel/sertifikat*', 'elabel/sertifikat-boxes*', 'elabel/surat-penyerahan*', 'elabel/surat-penyerahan-boxes*');
    $isErandisActive = request()->routeIs('erandis.*', 'vehicles.*', 'vehicle-types.*', 'opds.*', 'sub-opds.*', 'master.opd-mapping.*', 'maintenance.*', 'reports.*') || (request()->routeIs('activities.*') && request('module') !== 'sipat') || Request::is('elabel/bpkb*', 'elabel/boxes*', 'elabel/peminjaman*');
    $isElabelActive = Request::is('elabel/dynamic*') || request()->routeIs('elabel.dashboard');
    $isArchiveModuleActive = Request::is('elabel/dynamic*') && !Request::is('elabel/dynamic/dashboard*');
    $isDynamicArchiveFeatureEnabled = app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isEnabled();
@endphp
<!-- Bottom Navigation for Mobile -->
<nav class="bottom-nav d-md-none" aria-label="Mobile Navigation">
    <div class="bottom-nav-container">
        @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
        <!-- 1. Home / Terpadu -->
        <a href="{{ route('home') }}" class="bottom-nav-item {{ request()->routeIs('home') ? 'active' : '' }}">
            <i class="bi bi-grid-1x2{{ request()->routeIs('home') ? '-fill' : '' }}"></i>
            <span>Home</span>
        </a>
        
        <!-- 2. SIPAT (Aset Tanah & Penggunaan Kantor) -->
        <a href="{{ route('sipat.aset.index') }}" class="bottom-nav-item nav-item-sipat {{ $isSipatActive ? 'active' : '' }}">
            <i class="bi bi-geo-alt{{ $isSipatActive ? '-fill' : '' }}"></i>
            <span>SIPAT</span>
        </a>
        
        <!-- 3. eRANDIS (Kendaraan Dinas) -->
        <a href="{{ route('vehicles.index') }}" class="bottom-nav-item nav-item-erandis {{ $isErandisActive ? 'active' : '' }}">
            <i class="bi bi-car-front{{ $isErandisActive ? '-fill' : '' }}"></i>
            <span>eRANDIS</span>
        </a>
        @endif
        
        @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin', 'admin_arsip'], true))
        @php
            $mobileArchiveBarAria = auth()->user()->role === \App\Enums\UserRole::ADMIN_ARSIP
                ? 'Beranda Arsip Bidang'
                : 'Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)';
        @endphp
        <!-- 4. eLABEL (Digital Dokumen & Box) -->
        <a href="{{ route('elabel.dashboard') }}" aria-label="{{ $mobileArchiveBarAria }}" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif class="bottom-nav-item nav-item-elabel {{ $isElabelActive ? 'active' : '' }}">
            <i class="bi bi-archive{{ $isElabelActive ? '-fill' : '' }}"></i>
            <span>Arsip</span>
        </a>
        @endif
        
        <!-- 5. Menu Lengkap (Offcanvas) -->
        <a href="javascript:void(0);" class="bottom-nav-item" id="mobileMenuToggle" data-bs-toggle="offcanvas" data-bs-target="#mobileMenuOffcanvas" aria-controls="mobileMenuOffcanvas">
            <i class="bi bi-grid-3x3-gap-fill"></i>
            <span>Menu</span>
        </a>
    </div>
</nav>

<!-- Offcanvas Mobile Menu (Pusat Navigasi Lengkap Seluruh Modul) -->
<div class="offcanvas offcanvas-bottom mobile-offcanvas-sheet" tabindex="-1" id="mobileMenuOffcanvas" aria-labelledby="mobileMenuOffcanvasLabel">
    <!-- Header Drawer -->
    <div class="offcanvas-header pb-2 border-bottom align-items-center">
        <div class="d-flex align-items-center gap-2">
            @php
                $mobileSiteLogo = \App\Models\Setting::get('site_logo');
            @endphp
            @if($mobileSiteLogo)
                <img src="{{ \App\Models\Setting::imageUrl($mobileSiteLogo) }}" alt="Logo" class="rounded-circle p-0.5 border" style="width: 32px; height: 32px; object-fit: contain;">
            @else
                <img src="{{ asset('images/hero-illustration.png') }}" alt="Logo" class="rounded-circle p-0.5 border" style="width: 32px; height: 32px; object-fit: contain;">
            @endif
            <div>
                <h6 class="offcanvas-title fw-bold text-navy mb-0" id="mobileMenuOffcanvasLabel">SIPAT TERPADU</h6>
                <small class="text-secondary" style="font-size: 0.7rem;">Navigasi Sistem Aset Daerah</small>
            </div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>

    <div class="offcanvas-body p-3">
        <!-- User Info Bar -->
        @auth
        <div class="mobile-user-card p-2.5 rounded-3 mb-3 bg-light border d-flex align-items-center justify-content-between">
            <div class="d-flex align-items-center gap-2">
                <img src="{{ Auth::user()->avatar_url }}" alt="{{ Auth::user()->name }}" class="rounded-circle border" style="width: 38px; height: 38px; object-fit: cover;">
                <div class="lh-sm">
                    <div class="fw-bold text-dark small">{{ Auth::user()->name }}</div>
                    <span class="badge bg-primary bg-opacity-10 text-primary fw-semibold" style="font-size: 0.65rem;">{{ Auth::user()->role->label() }}</span>
                </div>
            </div>
            <a href="{{ route('profile.index') }}" class="btn btn-sm btn-outline-secondary rounded-pill px-2.5 py-1 text-nowrap" style="font-size: 0.75rem;">
                <i class="bi bi-person me-1"></i>Profil
            </a>
        </div>
        @endauth

        <!-- 1. HUB 4 DASHBOARD (Quick Switch) -->
        <div class="mb-3">
            <div class="d-flex align-items-center justify-content-between mb-2">
                <span class="fw-bold text-secondary text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.05em;">
                    <i class="bi bi-speedometer2 me-1 text-primary"></i> Pilihan Dashboard
                </span>
            </div>
            <div class="row g-2">
                @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
                <div class="col-6">
                    <a href="{{ route('home') }}" class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('home') ? 'active-terpadu' : '' }}">
                        <div class="dash-icon-box bg-primary bg-opacity-10 text-primary rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-grid-1x2-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">Terpadu</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Ringkasan</small>
                        </div>
                    </a>
                </div>
                <div class="col-6">
                    <a href="{{ route('sipat.dashboard') }}" class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('sipat.dashboard') ? 'active-sipat' : '' }}">
                        <div class="dash-icon-box bg-info bg-opacity-10 text-info rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-geo-alt-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">SIPAT</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Aset Tanah</small>
                        </div>
                    </a>
                </div>
                <div class="col-6">
                    <a href="{{ route('erandis.dashboard') }}" class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('erandis.dashboard') ? 'active-erandis' : '' }}">
                        <div class="dash-icon-box bg-warning bg-opacity-10 text-warning rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-car-front-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">eRANDIS</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Kendaraan</small>
                        </div>
                    </a>
                </div>
                @endif
                @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin'], true))
                <div class="col-6">
                    <a href="{{ route('elabel.dashboard') }}" aria-label="Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('elabel.dashboard') ? 'active-elabel' : '' }}">
                        <div class="dash-icon-box bg-success bg-opacity-10 text-success rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-box-seam-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">Arsip Khusus</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Dokumen aset</small>
                        </div>
                    </a>
                </div>
                @if($isDynamicArchiveFeatureEnabled)
                <div class="col-6">
                    <a href="{{ route('elabel.dynamic.dashboard') }}" aria-label="Beranda Arsip Bidang" @if(request()->routeIs('elabel.dynamic.dashboard')) aria-current="page" @endif class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('elabel.dynamic.dashboard') ? 'active-elabel' : '' }}">
                        <div class="dash-icon-box bg-info bg-opacity-10 text-info rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-archive-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">Arsip Bidang</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Beranda Unit</small>
                        </div>
                    </a>
                </div>
                @endif
                @elseif(auth()->check() && auth()->user()->role === \App\Enums\UserRole::ADMIN_ARSIP)
                <div class="col-6">
                    <a href="{{ route('elabel.dashboard') }}" aria-label="Beranda Arsip Bidang" @if(request()->routeIs('elabel.dashboard')) aria-current="page" @endif class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('elabel.dashboard') ? 'active-elabel' : '' }}">
                        <div class="dash-icon-box bg-info bg-opacity-10 text-info rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-archive-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">Arsip Bidang</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Beranda Unit</small>
                        </div>
                    </a>
                </div>
                @endif
            </div>
        </div>

        <div class="mobile-menu-accordion accordion" id="mobileModulesAccordion">
            @if(!auth()->check() || auth()->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP)
            <!-- 2. MODUL SIPAT (Aset Tanah) -->
            <div class="accordion-item border rounded-3 mb-2 overflow-hidden module-item-sipat">
                <h2 class="accordion-header" id="headingMobileSipat">
                    <button class="accordion-button py-2.5 px-3 {{ $isSipatActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileSipat" aria-expanded="{{ $isSipatActive ? 'true' : 'false' }}">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary text-white rounded-pill p-1.5"><i class="bi bi-geo-alt-fill"></i></span>
                            <div class="lh-1">
                                <span class="fw-bold fs-6 text-dark d-block">MODUL PENSERTIFAKATAN TANAH</span>
                                <small class="text-secondary" style="font-size: 0.68rem;">Aset Tanah & Penggunaan Kantor</small>
                            </div>
                        </div>
                    </button>
                </h2>
                <div id="collapseMobileSipat" class="accordion-collapse collapse {{ $isSipatActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                    <div class="accordion-body p-2 bg-light bg-opacity-50">
                        <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                            <!-- Aset & Peta -->
                            <div class="text-muted fw-bold px-2 pt-1 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Aset Tanah & Penggunaan</div>
                            <a href="{{ route('sipat.aset.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('sipat/aset*') ? 'active-sub-sipat' : '' }}">
                                <i class="bi bi-journal-text me-2 text-primary"></i> Data Aset Tanah
                            </a>
                            <a href="{{ route('sipat.peta.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('sipat/peta*') ? 'active-sub-sipat' : '' }}">
                                <i class="bi bi-map me-2 text-primary"></i> Peta Geografis GIS
                            </a>

                            <!-- Legalitas -->
                            <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Legalitas & Pelaporan</div>
                            <a href="{{ route('sipat.surat.skpt') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('sipat/surat*') ? 'active-sub-sipat' : '' }}">
                                <i class="bi bi-file-earmark-word me-2 text-info"></i> Cetak Surat SKPT
                            </a>
                            <a href="{{ route('sipat.laporan.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('sipat/laporan*') ? 'active-sub-sipat' : '' }}">
                                <i class="bi bi-file-earmark-text me-2 text-info"></i> Laporan Aset Tanah
                            </a>
                            <a href="{{ route('sipat.rekonsiliasi.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('sipat/rekonsiliasi*') ? 'active-sub-sipat' : '' }}">
                                <i class="bi bi-arrow-left-right me-2 text-info"></i> Rekonsiliasi Arsip
                            </a>

                            @if(auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                                <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">ARSIP PERTANAHAN</div>
                                <a href="{{ route('elabel.sertifikat.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/sertifikat*') && !Request::is('elabel/sertifikat-boxes*') ? 'active-sub-sipat' : '' }}">
                                    <i class="bi bi-patch-check me-2 text-primary"></i> Katalog Sertifikat Tanah
                                </a>
                                <a href="{{ route('elabel.sertifikat-boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/sertifikat-boxes*') ? 'active-sub-sipat' : '' }}">
                                    <i class="bi bi-box-seam me-2 text-primary"></i> Box Sertifikat Tanah
                                </a>
                                <a href="{{ route('elabel.surat-penyerahan.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/surat-penyerahan*') && !Request::is('elabel/surat-penyerahan-boxes*') ? 'active-sub-sipat' : '' }}">
                                    <i class="bi bi-file-earmark-text me-2 text-primary"></i> Surat Penyerahan
                                </a>
                                <a href="{{ route('elabel.surat-penyerahan-boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/surat-penyerahan-boxes*') ? 'active-sub-sipat' : '' }}">
                                    <i class="bi bi-box-seam me-2 text-primary"></i> Box Surat Penyerahan
                                </a>
                            @endif

                        </div>
                    </div>
                </div>
            </div>

            <!-- 3. MODUL ERANDIS (Kendaraan Dinas) -->
            <div class="accordion-item border rounded-3 mb-2 overflow-hidden module-item-erandis">
                <h2 class="accordion-header" id="headingMobileErandis">
                    <button class="accordion-button py-2.5 px-3 {{ $isErandisActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileErandis" aria-expanded="{{ $isErandisActive ? 'true' : 'false' }}">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-warning text-dark rounded-pill p-1.5"><i class="bi bi-car-front-fill"></i></span>
                            <div class="lh-1">
                                <span class="fw-bold fs-6 text-dark d-block">MODUL ERANDIS</span>
                                <small class="text-secondary" style="font-size: 0.68rem;">Kendaraan Dinas & Pemeliharaan</small>
                            </div>
                        </div>
                    </button>
                </h2>
                <div id="collapseMobileErandis" class="accordion-collapse collapse {{ $isErandisActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                    <div class="accordion-body p-2 bg-light bg-opacity-50">
                        <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                            <a href="{{ route('vehicles.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('vehicles.*') ? 'active-sub-erandis' : '' }}">
                                <i class="bi bi-truck me-2 text-warning"></i> Data Kendaraan Dinas
                            </a>
                            <a href="{{ route('maintenance.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('maintenance.*') ? 'active-sub-erandis' : '' }}">
                                <i class="bi bi-wrench-adjustable me-2 text-info"></i> Servis & Pemeliharaan
                            </a>
                            <a href="{{ route('reports.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('reports.*') ? 'active-sub-erandis' : '' }}">
                                <i class="bi bi-graph-up me-2 text-success"></i> Laporan Kendaraan
                            </a>

                            @if(auth()->check() && in_array(auth()->user()->role, [\App\Enums\UserRole::SUPERADMIN, \App\Enums\UserRole::ADMIN], true))
                                <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">ARSIP BPKB</div>
                                <a href="{{ route('elabel.bpkb.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb*') && !Request::is('elabel/bpkb-smart-extractor*') && !Request::is('elabel/bpkb-deleted*') && request('ocr_status') !== 'pending' ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-journal-check me-2 text-warning"></i> Katalog BPKB
                                </a>
                                <a href="{{ route('elabel.boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/boxes*') ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-box-seam me-2 text-warning"></i> Box BPKB
                                </a>
                                <a href="{{ route('elabel.bpkb.smart-extractor.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb-smart-extractor*') ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-folder-symlink me-2 text-warning"></i> Smart Folder Scanner
                                </a>
                                <a href="{{ route('elabel.bpkb.index', ['ocr_status' => 'pending']) }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb') && request('ocr_status') === 'pending' ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-file-earmark-check me-2 text-warning"></i> Verifikasi OCR BPKB
                                </a>
                                <a href="{{ route('elabel.peminjaman.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/peminjaman*') ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-arrow-left-right me-2 text-warning"></i> Peminjaman &amp; Scan BPKB
                                </a>
                                <a href="{{ route('elabel.bpkb-deleted.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb-deleted*') ? 'active-sub-erandis' : '' }}">
                                    <i class="bi bi-archive me-2 text-warning"></i> BPKB Keluar
                                </a>
                            @endif

                        </div>
                    </div>
                </div>
            </div>

            @endif

            @if(!empty($archiveGroups))
            <!-- 4. MODUL ELABEL (Digital Dokumen & Box) -->
            <div class="accordion-item border rounded-3 mb-2 overflow-hidden module-item-elabel">
                <h2 class="accordion-header" id="headingMobileElabel">
                    <button class="accordion-button py-2.5 px-3 {{ $isArchiveModuleActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileElabel" aria-expanded="{{ $isArchiveModuleActive ? 'true' : 'false' }}">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-info text-white rounded-pill p-1.5"><i class="bi bi-archive-fill"></i></span>
                            <div class="lh-1">
                                <span class="fw-bold fs-6 text-dark d-block">MANAJEMEN ARSIP</span>
                                <small class="text-secondary" style="font-size: 0.68rem;">Katalog, box, layanan & digitalisasi</small>
                            </div>
                        </div>
                    </button>
                </h2>
                <div id="collapseMobileElabel" class="accordion-collapse collapse {{ $isArchiveModuleActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                    <div class="accordion-body p-2 bg-light bg-opacity-50">
                        <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                            @foreach($archiveGroups as $group)
                                <div class="text-muted fw-bold px-2 pt-2 pb-1 small text-uppercase">
                                    <i class="bi {{ $group['icon'] }} me-1 text-info"></i> {{ $group['title'] }}
                                </div>
                                @foreach($group['links'] as $link)
                                    <a href="{{ $link['url'] }}" @if($link['active']) aria-current="page" @endif
                                       class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ $link['active'] ? 'active-sub-elabel' : '' }}">
                                        <i class="bi {{ $link['icon'] }} me-2"></i> {{ $link['label'] }}
                                    </a>
                                @endforeach
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>
            @endif

            @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin'], true))
            <!-- 5. PENGATURAN SISTEM & GLOBAL -->
            <div class="accordion-item border rounded-3 mb-3 overflow-hidden">
                <h2 class="accordion-header" id="headingMobileSystem">
                    @php
                        $isMasterMobileActive = request()->routeIs('opds.*', 'sub-opds.*', 'master.wilayah.*', 'status-proses.*', 'vehicle-types.*', 'master.import.*');
                        $isSystemActive = request()->routeIs('users.*', 'settings.*', 'reports.settings.*', 'settings.reports.*', 'master.kop-settings.*') || (request()->routeIs('activities.*') && request('module') !== 'sipat');
                    @endphp

                    <!-- 5. MASTER DATA TERPADU -->
                    @if(auth()->check() && in_array(auth()->user()->role->value, ['superadmin', 'admin']))
                    <div class="accordion-item border rounded-3 mb-2 overflow-hidden">
                        <h2 class="accordion-header" id="headingMobileMaster">
                            <button class="accordion-button py-2.5 px-3 {{ $isMasterMobileActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileMaster" aria-expanded="{{ $isMasterMobileActive ? 'true' : 'false' }}">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-primary bg-opacity-75 text-white rounded-pill p-1.5"><i class="bi bi-database-fill-gear"></i></span>
                                    <div class="lh-1">
                                        <span class="fw-bold fs-6 text-dark d-block">MASTER DATA TERPADU</span>
                                        <small class="text-secondary" style="font-size: 0.68rem;">OPD, Wilayah & Klasifikasi</small>
                                    </div>
                                </div>
                            </button>
                        </h2>
                        <div id="collapseMobileMaster" class="accordion-collapse collapse {{ $isMasterMobileActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                            <div class="accordion-body p-2 bg-light bg-opacity-50">
                                <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                                    <div class="text-muted fw-bold px-2 pt-1 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Instansi & Unit Kerja</div>
                                    <a href="{{ route('opds.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('opds.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-diagram-3 me-2 text-primary"></i> Master OPD (Terpadu)
                                    </a>
                                    <a href="{{ route('sub-opds.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('sub-opds.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-diagram-2 me-2 text-primary"></i> Sub-OPD (KPB)
                                    </a>

                                    <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Wilayah & Pejabat</div>
                                    <a href="{{ route('master.wilayah.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('master.wilayah.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-map me-2 text-success"></i> Kecamatan & Desa
                                    </a>

                                    <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Klasifikasi & Referensi</div>
                                    <a href="{{ route('status-proses.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('status-proses.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-tags me-2 text-warning"></i> Status Proses Tanah
                                    </a>
                                    <a href="{{ route('vehicle-types.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('vehicle-types.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-car-front me-2 text-warning"></i> Jenis Kendaraan
                                    </a>

                                    <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Integrasi & Import</div>
                                    <a href="{{ route('master.import.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('master.import.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-file-earmark-arrow-up me-2 text-info"></i> Import Data SIPAT
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif

                    <!-- 6. PENGATURAN SISTEM & GLOBAL -->
                    @if(auth()->check() && auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN)
                    <div class="accordion-item border rounded-3 mb-3 overflow-hidden">
                        <h2 class="accordion-header" id="headingMobileSystem">
                            <button class="accordion-button py-2.5 px-3 {{ $isSystemActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileSystem" aria-expanded="{{ $isSystemActive ? 'true' : 'false' }}">
                                <div class="d-flex align-items-center gap-2">
                                    <span class="badge bg-secondary text-white rounded-pill p-1.5"><i class="bi bi-gear-wide-connected"></i></span>
                                    <div class="lh-1">
                                        <span class="fw-bold fs-6 text-dark d-block">PENGATURAN SISTEM</span>
                                        <small class="text-secondary" style="font-size: 0.68rem;">Konfigurasi & Administrasi</small>
                                    </div>
                                </div>
                            </button>
                        </h2>
                        <div id="collapseMobileSystem" class="accordion-collapse collapse {{ $isSystemActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                            <div class="accordion-body p-2 bg-light bg-opacity-50">
                                <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                                    <a href="{{ route('users.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('users*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-people-fill me-2 text-primary"></i> Manajemen Pengguna
                                    </a>
                                    <a href="{{ route('settings.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('settings.index') ? 'active rounded' : '' }}">
                                        <i class="bi bi-gear me-2 text-secondary"></i> Pengaturan Sistem
                                    </a>
                                    <a href="{{ route('settings.reports.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('reports/settings*', 'settings/reports*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-printer-fill me-2 text-primary"></i> Pengaturan Cetak Laporan
                                    </a>
                                    <a href="{{ route('master.kop-settings.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('master.kop-settings.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-file-earmark-pdf me-2 text-danger"></i> KOP Surat Pemda
                                    </a>
                                    <a href="{{ route('settings.backups.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('settings.backups.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-cloud-arrow-down me-2 text-info"></i> Backup Sistem
                                    </a>
                                    <a href="{{ route('activities.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('activities*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-shield-check me-2 text-success"></i> Log Aktivitas Terpadu
                                    </a>
                                </div>
                            </div>
                        </div>
                    </div>
                    @endif
                </div>
            @endif
        </div>

        <!-- Logout Action -->
        <div class="pt-2 border-top">
            <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="btn btn-outline-danger w-100 py-2 rounded-3 d-flex align-items-center justify-content-center gap-2 fw-semibold">
                <i class="bi bi-box-arrow-left fs-5"></i> Logout dari Sistem
            </a>
        </div>
    </div>
</div>
