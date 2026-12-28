# P0 — Audit Dampak Lintas Modul & Klasifikasi Berkas (A / B / C)

Dokumen ini memetakan ketergantungan Modul Manajemen Arsip Bidang terhadap modul lain di **SIPAT Terpadu** serta mengklasifikasikan seluruh berkas relevan ke dalam **Kategori A, B, dan C** untuk menjaga isolasi modul selama fase P1–P8.

---

## 1. Peta Ketergantungan Lintas Modul

| Modul / Komponen | Tingkat Ketergantungan | Titik Sentuh Aktual di Kode | Proteksi Wajib |
|---|---|---|---|
| **SIPAT (Aset Tanah KIB A)** | **Tidak ada ketergantungan fungsional langsung** | Berbagi layout global (`layouts/app.blade.php`), navigasi, dan tabel `opds`. Diblokir bagi `admin_arsip` oleh `RestrictAdminArsip`. | Jangan ubah file SIPAT; uji 1 alur baca SIPAT pada regresi P7. |
| **eRANDIS (Kendaraan Dinas)** | **Tidak ada ketergantungan fungsional langsung** | Berbagi layout global, navigasi, dan tabel `opds`. Diblokir bagi `admin_arsip`. | Jangan ubah file eRANDIS; uji 1 alur baca eRANDIS pada regresi P7. |
| **Pemanfaatan BMD** | **Tidak ada ketergantungan fungsional langsung** | Berbagi layout global & sidebar (`pemanfaatan.dashboard` disembunyikan bagi `admin_arsip` di `sidebar.blade.php` L77–90). | Jangan ubah file Pemanfaatan (`routes/pemanfaatan.php`, `app/Http/Controllers/Pemanfaatan/`). |
| **Arsip Khusus — BPKB** | **Berbagi pintu masuk `/elabel/dashboard` (Admin/Superadmin) & file `routes/elabel.php`** | `ElabelDashboardController@index` merender ringkasan BPKB + Sertifikat + Surat Penyerahan + hitungan dinamis untuk `admin`/`superadmin`. Menu BPKB berada di bawah grup eRANDIS. | **Tersentuh HANYA pada penamaan label pintu masuk dashboard di P1.** Jangan ubah controller/view/model/rute BPKB. |
| **Arsip Khusus — Sertifikat Tanah** | **Berbagi `/elabel/dashboard` & `routes/elabel.php`** | Sinkron dua arah dengan SIPAT (`AsetTanahObserver` ↔ `ElabelSertifikatObserver`). Menu di bawah grup SIPAT. | **Tersentuh HANYA pada penamaan pintu masuk dashboard di P1.** |
| **Arsip Khusus — Surat Penyerahan** | **Berbagi `/elabel/dashboard` & `routes/elabel.php`** | Terkait longgar ke SIPAT via NIBAR. Menu di bawah grup SIPAT. | **Tersentuh HANYA pada penamaan pintu masuk dashboard di P1.** |
| **Master Data (`opds`)** | **Ketergantungan baca (FK)** | `archive_units.opd_id → opds.id`, `archive_items.opd_id → opds.id`. `OpdController@destroy` memiliki guard dependensi terhadap arsip. | Read-only dari sisi UX Arsip Bidang. Jangan ubah struktur/controller Master Data. |
| **Manajemen Pengguna (`users`)** | **Ketergantungan baca & peran** | `UserRole::ADMIN_ARSIP`, `archive_unit_users.user_id`, `archive_item_grants.user_id`, `users.admin_template`. | Jangan ubah model `User`, `UserObserver`, atau `UserController`. |
| **Layout Global (`layouts/app.blade.php`)** | **Berbagi langsung** | Memuat `sidebar`, `horizontal-topbar`, `bottom-nav`, `alerts`, `unit-header-bar` (L52–54), `relocateModals()` (L92–115), dan `data-archive-bidang="1"`. | Pembatasan ketat: hanya menyentuh blok `elabel.dynamic.*` jika benar-benar diperlukan; dilarang mengubah perilaku alert/modal modul lain. |
| **Sidebar Classic (`sidebar.blade.php`)** | **Berbagi langsung** | L62–76 (`Dashboard Arsip` & `Dashboard Arsip Bidang`) dan blok accordion `Manajemen Arsip` yang merender `$archiveGroups` dari `ArchiveNavigation`. | Perubahan hanya pada label 2 tautan dashboard (P1) — menu Arsip Bidang otomatis mengikuti `ArchiveNavigation`. |
| **Horizontal Topbar (`horizontal-topbar.blade.php`)** | **Berbagi langsung** | L40–45 (2 tautan dashboard) & L127–154 (dropdown `Manajemen Arsip` dari `$archiveGroups`). | Perubahan hanya pada label 2 tautan dashboard (P1). |
| **Mobile Bottom Nav (`bottom-nav.blade.php`)** | **Berbagi langsung** | L129–151 (2 kartu dashboard) & blok `Manajemen Arsip` dari `$archiveGroups`. | Perubahan hanya pada label 2 kartu dashboard (P1). |
| **CSS & JS Bersama** | **Berbagi bundle Vite (`app.scss` & `app.js`)** | `resources/css/app.scss` mengimpor `pages/_arsip-bidang.scss` (terisolasi `.arsip-bidang-scope`). `resources/js/app.js` mengimpor `./arsip-remote-select`. | Seluruh gaya baru wajib masuk `resources/css/pages/_arsip-bidang.scss` di dalam `.arsip-bidang-scope`. Jangan ubah `_tables.scss`, `_forms.scss`, `_buttons.scss`, atau `initSearchableSelects()` global. |

---

## 2. Klasifikasi Berkas (A / B / C)

### Kategori A — Aman Diubah dalam Lingkup UX Arsip Bidang
*Berkas yang 100% terisolasi pada modul Arsip Bidang dan tidak memengaruhi SIPAT, eRANDIS, Pemanfaatan, maupun 3 Arsip Khusus.*

| Berkas / Direktori | Alasan Teknis |
|---|---|
| `resources/views/elabel/dashboard-unit.blade.php` | Khusus beranda unit Arsip Bidang (`elabel.dynamic.dashboard` & cabang `admin_arsip`). |
| `resources/views/elabel/dynamic/catalog/**` | Khusus registrasi, katalog, detail, lihat ringkas, modal operasi, dan izin sensitif Arsip Bidang. |
| `resources/views/elabel/dynamic/operations/**` | Khusus layanan, pengembalian, pemindahan, pengeluaran/pemulihan, dan aktivitas Arsip Bidang. |
| `resources/views/elabel/dynamic/locations/**` | Khusus ruangan, rak, box unit, map, dan cetak label Arsip Bidang. |
| `resources/views/elabel/dynamic/partials/**` (`local-nav.blade.php`, `unit-header-bar.blade.php`) | Partial lokal khusus halaman `elabel.dynamic.*`. |
| `resources/views/elabel/dynamic/{categories,dossiers,dossier-templates,forms,imports,inventories,reports,retentions,settings,uploads}/**` | Tampilan operasional eksklusif Arsip Bidang. |
| `resources/css/pages/_arsip-bidang.scss` | Seluruh selektor terkurung dalam `.arsip-bidang-scope`; tidak merembes ke modul lain. |
| `app/Services/Elabel/ArchiveNavigation.php` & `ArchiveLocalNavigation.php` | Pembangun navigasi terpusat khusus grup Manajemen Arsip (terisolasi dari 3 arsip khusus). |
| `tests/Feature/Archive*.php` & `tests/js/arsip-*.test.mjs` | Pengujian khusus Arsip Bidang (penyesuaian ekspektasi label sambil mempertahankan asersi izin, tujuan, dan isolasi). |

### Kategori B — Dapat Diubah dengan Pembatasan Ketat & Regression Test Lintas Modul
*Berkas bersama atau controller/service pembaca data yang dapat disentuh hanya pada bagian spesifik sesuai rencana P1–P6, wajib disertai regression test lintas peran dan lintas modul.*

| Berkas | Batasan Perubahan | Alasan Teknis |
|---|---|---|
| `resources/views/layouts/partials/sidebar.blade.php` | **Hanya** label & tooltip tautan `elabel.dashboard` dan `elabel.dynamic.dashboard` (L62–76). | Dipakai seluruh modul di mode Classic; perubahan struktur accordion berisiko mematahkan navigasi SIPAT/eRANDIS/Pemanfaatan. |
| `resources/views/layouts/partials/horizontal-topbar.blade.php` | **Hanya** label tautan `elabel.dashboard` dan `elabel.dynamic.dashboard` (L40–45). | Dipakai seluruh modul di mode Horizontal. |
| `resources/views/layouts/partials/bottom-nav.blade.php` | **Hanya** label kartu `elabel.dashboard` dan `elabel.dynamic.dashboard` (L129–151). | Dipakai seluruh modul pada perangkat seluler. |
| `resources/views/layouts/partials/alerts.blade.php` | **Hanya** bila diperlukan dukungan banner non-auto-dismiss (mis. `session('persistent_info')`) tanpa mengubah perilaku `success`/`error`/`warning` modul lain. | Dipakai global di `layouts/app.blade.php`. |
| `app/Http/Controllers/Elabel/ElabelDashboardController.php` | **Hanya** metode `renderUnitDashboard()` (mis. mengirim flag `schemaReady` untuk `UX-P0-005`). **Dilarang** mengubah metode `index()` untuk 3 arsip khusus maupun resolusi duplikat. | Berbagi satu kelas controller antara dashboard 3 arsip khusus dan dashboard Arsip Bidang. |
| `app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php` | **Hanya** penambahan read-only count `pending_physical_loans_count` (P2) dengan cakupan `$loanItemFilter` yang sama persis. | Menjamin keselarasan angka beranda dengan daftar tujuan dan anti-kebocoran dokumen sensitif. |
| `app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php` | **Hanya** penyesuaian pesan/data tampilan (mis. info pasca-simpan dokumen sensitif atau konteks tampilan). **Dilarang** melonggarkan `Gate::authorize` atau kontrak JSON/CSV. | Mengatur registrasi, katalog, detail, versi file, dan izin sensitif. |
| `app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php` | **Hanya** penyesuaian variabel view bila dibutuhkan P5; **dilarang** mengubah aturan validasi/konkurensi. | Mengatur layanan, pengembalian, pemindahan, dan pengeluaran. |
| `resources/js/arsip-remote-select.js` | Hanya jika P5 memerlukan penyesuaian perilaku select jarak jauh; wajib lulus `tests/js/arsip-remote-select.test.mjs`. | Diimpor oleh `resources/js/app.js` pada bundle global. |

### Kategori C — DILARANG Diubah Tanpa Keputusan Technical Reviewer (Codex)
*Berkas keamanan inti, transaksi database, kebijakan akses, migrasi, rute, Legacy Dynamic Archive, 3 Arsip Khusus, dan seluruh modul lain.*

| Berkas / Direktori | Alasan Teknis |
|---|---|
| `routes/elabel.php`, `routes/web.php`, `routes/sipat.php`, `routes/erandis.php`, `routes/pemanfaatan.php` | Kontrak URL lama & middleware keamanan wajib utuh (tidak direncanakan perubahan URL/API). |
| `config/archives.php` | Mengatur sakelar fitur global dan daftar unit pilot production (`pilot_unit_ids`). |
| `database/migrations/**` | Tidak direncanakan migrasi baru atau perubahan skema database. |
| `app/Policies/Elabel/Dynamic/**` (9 Policy) | Otorisasi inti per objek dan per unit; tidak boleh dilonggarkan dalam proyek UX. |
| `app/Http/Middleware/{RestrictAdminArsip,ResolveArchiveUnit,EnsureArchiveFeatureEnabled,EnsureArchiveSchemaReady,CheckRole}.php` | Lapisan isolasi peran, unit, fitur, dan skema; menyentuhnya berisiko membuka celah lintas modul/unit. |
| `app/Services/Elabel/Dynamic/{ArchiveRegistrationService,ArchiveLoanService,ArchiveMovementService,ArchiveExitService,ArchiveFileService,ArchiveGrantService,ArchiveUnitContext,ArchiveCatalogQuery,ArchiveStorageService,ArchiveEventLogger,ArchiveSchemaReadiness,ArchiveFeatureFlag}.php` | Logika transaksi ber-lock, integritas lokasi, versioning privat, audit trail, dan visibilitas dokumen sensitif. |
| `app/Http/Controllers/Elabel/Dynamic/{ArchiveTypeController,ArchiveBoxController,ArchiveItemController,ArchiveLoanController}.php` & `resources/views/elabel/dynamic/{types,boxes,items,loans}/**` | Legacy Universal Dynamic Archive Engine (harus tetap terisolasi). |
| `app/Http/Controllers/Elabel/Elabel{Bpkb,Box,Sertifikat,SuratPenyerahan,Loan}*.php` & `resources/views/elabel/{bpkb,boxes,sertifikat,surat_penyerahan,loans}*/**` | 3 Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan) berada di luar lingkup UX Arsip Bidang. |
| `resources/views/layouts/app.blade.php`, `resources/css/app.scss`, `resources/css/components/_tables.scss`, `resources/js/app.js` | Berkas layout/aset global lintas seluruh modul SIPAT Terpadu. |
| Seluruh berkas modul **SIPAT**, **Bangunan**, **eRANDIS**, **Pemanfaatan**, **Master Data**, dan **Admin/Settings** | Wajib 100% terlindungi dari dampak redesign UX Arsip Bidang. |
