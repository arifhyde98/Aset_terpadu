@php
    $isSipatActive = request()->routeIs('sipat.*') || (request()->routeIs('master.*') && !request()->routeIs('master.opd-mapping.*')) || (request()->routeIs('activities.*') && request('module') === 'sipat');
    $isErandisActive = request()->routeIs('erandis.*', 'vehicles.*', 'vehicle-types.*', 'opds.*', 'sub-opds.*', 'master.opd-mapping.*', 'maintenance.*', 'reports.*') || (request()->routeIs('activities.*') && request('module') !== 'sipat');
    $isElabelActive = request()->routeIs('elabel.*');
@endphp
<!-- Bottom Navigation for Mobile -->
<nav class="bottom-nav d-md-none" aria-label="Mobile Navigation">
    <div class="bottom-nav-container">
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
        
        @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin']))
        <!-- 4. eLABEL (Digital Arsip & Box) -->
        <a href="{{ route('elabel.dashboard') }}" class="bottom-nav-item nav-item-elabel {{ $isElabelActive ? 'active' : '' }}">
            <i class="bi bi-archive{{ $isElabelActive ? '-fill' : '' }}"></i>
            <span>eLABEL</span>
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
                @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin']))
                <div class="col-6">
                    <a href="{{ route('elabel.dashboard') }}" class="mobile-dash-btn p-2 rounded-3 text-decoration-none d-flex align-items-center gap-2 border {{ request()->routeIs('elabel.dashboard') ? 'active-elabel' : '' }}">
                        <div class="dash-icon-box bg-success bg-opacity-10 text-success rounded-2 d-flex align-items-center justify-content-center" style="width: 30px; height: 30px;">
                            <i class="bi bi-box-seam-fill"></i>
                        </div>
                        <div class="lh-1 text-truncate">
                            <span class="d-block fw-bold small text-dark">eLABEL</span>
                            <small class="text-secondary" style="font-size: 0.65rem;">Arsip & Box</small>
                        </div>
                    </a>
                </div>
                @endif
            </div>
        </div>

        <div class="mobile-menu-accordion accordion" id="mobileModulesAccordion">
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

                        </div>
                    </div>
                </div>
            </div>

            @if(auth()->check() && in_array(auth()->user()->role?->value, ['superadmin', 'admin']))
            <!-- 4. MODUL ELABEL (Digital Arsip & Box) -->
            <div class="accordion-item border rounded-3 mb-2 overflow-hidden module-item-elabel">
                <h2 class="accordion-header" id="headingMobileElabel">
                    <button class="accordion-button py-2.5 px-3 {{ $isElabelActive ? '' : 'collapsed' }}" type="button" data-bs-toggle="collapse" data-bs-target="#collapseMobileElabel" aria-expanded="{{ $isElabelActive ? 'true' : 'false' }}">
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-info text-white rounded-pill p-1.5"><i class="bi bi-archive-fill"></i></span>
                            <div class="lh-1">
                                <span class="fw-bold fs-6 text-dark d-block">MODUL ELABEL</span>
                                <small class="text-secondary" style="font-size: 0.68rem;">BPKB, Sertifikat & Box Arsip</small>
                            </div>
                        </div>
                    </button>
                </h2>
                <div id="collapseMobileElabel" class="accordion-collapse collapse {{ $isElabelActive ? 'show' : '' }}" data-bs-parent="#mobileModulesAccordion">
                    <div class="accordion-body p-2 bg-light bg-opacity-50">
                        <div class="list-group list-group-flush rounded-2 overflow-hidden border-0">
                            <!-- BPKB -->
                            <div class="text-muted fw-bold px-2 pt-1 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Dokumen BPKB</div>
                            <a href="{{ route('elabel.bpkb.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb') || (Request::is('elabel/bpkb/*') && !Request::is('elabel/bpkb-deleted*')) ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-card-checklist me-2 text-primary"></i> Katalog BPKB
                            </a>
                            <a href="{{ route('elabel.peminjaman.index', ['loan_type' => 'pinjam_fisik']) }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/peminjaman*') && request('loan_type') === 'pinjam_fisik' ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-arrow-left-right me-2 text-warning"></i> BPKB Dipinjamkan
                            </a>
                            <a href="{{ route('elabel.bpkb-deleted.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/bpkb-deleted*') ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-box-arrow-right me-2 text-danger"></i> BPKB Keluar
                            </a>
                            <a href="{{ route('elabel.boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/boxes*') ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-box-seam me-2 text-primary"></i> Box BPKB
                            </a>

                            <!-- Sertifikat -->
                            <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Sertifikat Tanah</div>
                            <a href="{{ route('elabel.sertifikat.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/sertifikat') || (Request::is('elabel/sertifikat/*') && !Request::is('elabel/sertifikat-boxes*')) ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-patch-check-fill me-2 text-success"></i> Katalog Sertifikat
                            </a>
                            <a href="{{ route('elabel.sertifikat-boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/sertifikat-boxes*') ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-archive me-2 text-success"></i> Box Sertifikat Tanah
                            </a>

                            <!-- Surat & Layanan -->
                            <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Surat Penyerahan & Layanan</div>
                            <a href="{{ route('elabel.surat-penyerahan.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/surat-penyerahan') || (Request::is('elabel/surat-penyerahan/*') && !Request::is('elabel/surat-penyerahan-boxes*')) ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-file-earmark-text me-2 text-warning"></i> Surat Penyerahan
                            </a>
                            <a href="{{ route('elabel.surat-penyerahan-boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/surat-penyerahan-boxes*') ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-folder2-open me-2 text-warning"></i> Box Surat Penyerahan
                            </a>
                            <a href="{{ route('elabel.peminjaman.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/peminjaman*') ? 'active-sub-elabel' : '' }}">
                                <i class="bi bi-clock-history me-2 text-info"></i> Request Scan & Pinjam
                            </a>

                            @if(!empty($sidebarDynamicArchiveTypes) && $sidebarDynamicArchiveTypes->isNotEmpty())
                                @foreach($sidebarDynamicArchiveTypes as $type)
                                    @php
                                        $currentTypeId = request('type_id') ?? (isset($item) && $item instanceof \App\Models\Elabel\Dynamic\ArchiveItem ? $item->archive_type_id : (isset($box) && $box instanceof \App\Models\Elabel\Dynamic\ArchiveBox ? $box->archive_type_id : null));
                                        $isThisTypeActive = (Request::is('elabel/dynamic/items*') && $currentTypeId == $type->id)
                                                         || (Request::is('elabel/dynamic/boxes*') && $currentTypeId == $type->id);
                                        $badgeColor = in_array($type->warna_badge, ['primary', 'secondary', 'success', 'danger', 'warning', 'info', 'dark']) ? $type->warna_badge : 'primary';
                                        $iconClass = !empty($type->icon) ? $type->icon : 'bi-folder2';
                                    @endphp
                                    <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">{{ $type->nama }}</div>
                                    <a href="{{ route('elabel.dynamic.items.index', ['type_id' => $type->id]) }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/items*') && $currentTypeId == $type->id ? 'active-sub-elabel' : '' }}">
                                        <i class="bi {{ $iconClass }} me-2 text-{{ $badgeColor }}"></i> Katalog {{ $type->kode ?: 'Berkas' }}
                                    </a>
                                    <a href="{{ route('elabel.dynamic.boxes.index', ['type_id' => $type->id]) }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/boxes*') && $currentTypeId == $type->id ? 'active-sub-elabel' : '' }}">
                                        <i class="bi bi-box-seam me-2 text-{{ $badgeColor }}"></i> Box {{ $type->kode ?: 'Arsip' }}
                                    </a>
                                @endforeach
                            @endif

                            <!-- Pengaturan Arsip Dinamis (Hanya Superadmin) -->
                            @if(auth()->check() && auth()->user()?->role === \App\Enums\UserRole::SUPERADMIN)
                                <div class="text-muted fw-bold px-2 pt-2 pb-1" style="font-size: 0.65rem; text-transform: uppercase;">Pengaturan Arsip Dinamis</div>
                                <a href="{{ route('elabel.dynamic.types.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/types*') ? 'active-sub-elabel' : '' }}">
                                    <i class="bi bi-sliders me-2 text-success"></i> Master Kategori & Form
                                </a>
                                <a href="{{ route('elabel.dynamic.items.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/items*') && !request()->filled('type_id') && empty($currentTypeId) ? 'active-sub-elabel' : '' }}">
                                    <i class="bi bi-folder2-open me-2 text-primary"></i> Semua Berkas
                                </a>
                                <a href="{{ route('elabel.dynamic.boxes.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/boxes*') && !request()->filled('type_id') && empty($currentTypeId) ? 'active-sub-elabel' : '' }}">
                                    <i class="bi bi-box-seam me-2 text-warning"></i> Manajemen Box
                                </a>
                                <a href="{{ route('elabel.dynamic.loans.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ Request::is('elabel/dynamic/loans*') ? 'active-sub-elabel' : '' }}">
                                    <i class="bi bi-arrow-left-right me-2 text-info"></i> Layanan Peminjaman
                                </a>
                            @endif
                        </div>
                    </div>
                </div>
            </div>
            @endif

            <!-- 5. PENGATURAN SISTEM & GLOBAL -->
            <div class="accordion-item border rounded-3 mb-3 overflow-hidden">
                <h2 class="accordion-header" id="headingMobileSystem">
                    @php
                        $isMasterMobileActive = request()->routeIs('opds.*', 'sub-opds.*', 'master.wilayah.*', 'status-proses.*', 'vehicle-types.*', 'master.import.*', 'elabel.dynamic.types.*');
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
                                    <a href="{{ route('elabel.dynamic.types.index') }}" class="list-group-item list-group-item-action border-0 py-2 rounded-2 {{ request()->routeIs('elabel.dynamic.types.*') ? 'active rounded' : '' }}">
                                        <i class="bi bi-sliders me-2 text-warning"></i> Kategori Form Arsip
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
        </div>

        <!-- Logout Action -->
        <div class="pt-2 border-top">
            <a href="{{ route('logout') }}" onclick="event.preventDefault(); document.getElementById('logout-form').submit();" class="btn btn-outline-danger w-100 py-2 rounded-3 d-flex align-items-center justify-content-center gap-2 fw-semibold">
                <i class="bi bi-box-arrow-left fs-5"></i> Logout dari Sistem
            </a>
        </div>
    </div>
</div>
