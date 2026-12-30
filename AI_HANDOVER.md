# 🤖 AI Handover & Architecture Guide: SIPAT Terpadu

**[Rilis production 26 Desember 2026](docs/elabel/audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](docs/elabel/audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

**Modul Pemanfaatan BMD & Penutupan Audit R1–R6 (27–28 Desember 2026):** Terisolasi di `routes/pemanfaatan.php` (33 rute), `app/Http/Controllers/Pemanfaatan/`, `app/Services/Pemanfaatan/PemanfaatanService.php`, `app/Console/Commands/ActivateDuePemanfaatanSuccessorsCommand.php` (terjadwal di `routes/console.php` pukul `00:05` WITA dengan `withoutOverlapping(15)`), dan migrasi aditif `2026_12_27_100001_create_pemanfaatan_bmd_tables.php` + `2026_12_27_120001_harden_pemanfaatan_bmd_audit_fixes.php`. Menutup seluruh P1-01..P1-07, P2-01..P2-02, Audit R3 (`R3-01`..`R3-04`), Audit R4 (`R4-01`..`R4-03`), Audit R5 (`R5-01`..`R5-02`), serta Audit R6 (`R6-01` proteksi hapus permanen histori `destroyTahapan()` pada kontrak dibatalkan dalam transaksi + `lockForUpdate()` & UI `show.blade.php`; `R6-02` proteksi *soft delete* `destroy()` untuk kontrak `isCancelled()` dalam transaksi + `lockForUpdate()` & UI `index.blade.php` sambil mempertahankan hapus draf sah). Lulus `AuditR2Test`..`AuditR6Test` + `PemanfaatanBmdTest` + `PriorityOneRbacTest` (`35/35` tes / `361` asersi, 0 dilewati) serta uji konkurensi paralel (`docs/audit/pemanfaatan/r6/TANGGAPAN-AUDIT-R6.md`).

**Penyempurnaan UX Modal Arsip Bidang V4–V4.3 (`main`)** · [Laporan Implementasi UX V4–V4.3](docs/elabel/audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md). Lulus audit independen Codex V4.3 (`246/246` tes SQLite `Archive|Elabel` / `4.482` asersi, `246/246` tes MySQL 8 / `4.481` asersi, `18/18` klik tombol modal Chrome pada 360×640/360×800/1366×768, `6/6` tinjauan izin tanpa JS, kedua tes JS lulus, 0 migrasi baru): Lihat Ringkas 4 tab di Katalog, modal Tambah Ruangan/Rak/Box/Map dengan *Simpan & Tambah Lagi*, modal Pulihkan Arsip bersama, modal Ajukan Layanan/Pindahkan/Keluarkan Arsip dari Detail, serta modal Kelola Izin dengan proteksi masa berlaku (`expires_at`), konflik dua tab (`grant_snapshot_token` + `known_active_present`), reset draf nyata, jalur cadangan HTML responsif, dan tahap tinjau pencabutan server-side tanpa JS. Implementasi `7ed25d0` sudah masuk ke `origin/main`.

**Riwayat UX Arsip Bidang V3.2 (`dev/hydrogen-ux-arsip-bidang-v3`)** · [Rencana Navigasi V3](docs/elabel/rencana-navigasi-arsip-bidang-v3.md) dan [Laporan Implementasi UX V3 & Revisi V3.1/V3.2](docs/elabel/audit/2026-12-26-implementasi-ux-arsip-bidang-v3.md). Selesai di worktree terisolasi `/tmp/sipat_ux_v3` (P0–P4 + revisi audit Codex F01–F05 + revisi V3.2 F01-R1 perlindungan draf selama/sesudah unggah XHR gagal & F05-R1 konsistensi boolean `overdue`; `241/241` tes SQLite `Archive|Elabel` / `4.405` asersi lulus, tes regresi browser Chrome F01-R1 lulus, tes JS Tom Select lulus, Vite build & `git diff --check` lulus, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

**Penyempurnaan UX P1–P6 & Finalisasi V2.2 (`dev/hydrogen-ux-arsip-bidang-v2`)** · [Rencana UX P1–P6](docs/elabel/rencana-ux-arsip-bidang-hydrogen.md), [Laporan V1](docs/elabel/audit/2026-12-26-hasil-ux-arsip-bidang.md), dan [Laporan Revisi V2/V2.1/V2.2 (F01–F05, F02-R1 & F02-R2)](docs/elabel/audit/2026-12-26-revisi-ux-arsip-bidang-v2.md). Selesai di worktree terisolasi `/tmp/sipat_ux_v2` (226/226 tes `Archive|Elabel` lulus dengan SQLite FK aktif `opds.id`, 3.840 asersi, tes JS F02-R1/F02-R2 termasuk Enter cepat 95/150/250 ms lulus untuk `service`/`movement`/`upload`, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

Dokumen ini merupakan sumber kebenaran tunggal (*Single Source of Truth*) mengenai arsitektur, jejak rekam fitur, skema database, konvensi antarmuka (UI/UX), dan aturan backend untuk platform **SIPAT Terpadu** yang mengintegrasikan tiga modul utama:
1. **E-RANDIS** (Manajemen & Inventarisasi Kendaraan Dinas)
2. **SIPAT** (Administrasi Pertanahan & Sertifikasi Aset Tanah KIB A)
3. **eLABEL** (Labelisasi Fisik, Berkas Sertifikat/BPKB & Universal Dynamic Archive Engine)

> **⚠️ PERHATIAN BAGI SETIAP AGEN AI / PENGEMBANG:**
> - Setiap agen AI yang melanjutkan pengembangan proyek ini **DIWAJIBKAN** membaca dokumen ini terlebih dahulu untuk menjaga konsistensi standar kode dan kelangsungan arsitektur.
> - Untuk penambahan fitur baru, **WAJIB** membaca dan mematuhi checklist di [`ATURAN_PENAMBAHAN_FITUR.md`](file:///home/arifhyde98/Projek/Aset_terpadu/ATURAN_PENAMBAHAN_FITUR.md) sebelum mengeksekusi kode.

---

## 📑 Daftar Isi
1. [🛠️ Environment & Technology Stack](#1-️-environment--technology-stack)
2. [🔐 Arsitektur Keamanan, Otorisasi & Multi-Tenancy](#2--arsitektur-keamanan-otorisasi--multi-tenancy)
3. [🛡️ Integritas Data, Transaksi & Relasi Lintas Modul](#3-️-integritas-data-transaksi--relasi-lintas-modul)
4. [📜 Sistem Audit Trail & Log Aktivitas Terpadu](#4--sistem-audit-trail--log-aktivitas-terpadu)
5. [⚡ Performa, Caching & Sinkronisasi Database](#5--performa-caching--sinkronisasi-database)
6. [🗄️ Skema Database Utama](#6-️-skema-database-utama)
7. [⚙️ Backend Architecture, Services & Aturan Validasi](#7-️-backend-architecture-services--aturan-validasi)
8. [📄 Standardisasi Laporan, Dokumen Cetak & Ekspor Resmi](#8--standardisasi-laporan-dokumen-cetak--ekspor-resmi)
9. [🎨 Design System, Estetika & Standar UI/UX](#9--design-system-estetika--standar-uiux)
10. [📦 Peta Fitur Penuh (Full Feature Stack)](#10--peta-fitur-penuh-full-feature-stack)
11. [🗺️ Peta Rute Aplikasi (Route Map)](#11-️-peta-rute-aplikasi-route-map)
12. [🚨 Aturan Kritis untuk Sesi AI Berikutnya](#12--aturan-kritis-untuk-sesi-ai-berikutnya)

---

## 1. 🛠️ Environment & Technology Stack

- **Framework Core:** Laravel 12 / PHP 8.2+
- **Database Engine:** MySQL / MariaDB / PostgreSQL (Supabase Compatible).
  - *Migrasi Idempoten:* Seluruh migrasi Laravel Blueprint murni (`database/migrations/`) dirancang idempoten menggunakan guard `if (!Schema::hasTable(...))` sehingga aman dijalankan via `php artisan migrate` tanpa risiko konflik `Table already exists` ataupun kehilangan data riil.
  - *Peringatan Kritis:* **JANGAN PERNAH** menjalankan `migrate:fresh` atau `migrate:reset` pada environment aktif/produksi!
- **Timezone:** Dikonfigurasi secara terpusat melalui variabel lingkungan `APP_TIMEZONE` di `.env` & `config/app.php`.
- **Frontend / Assets:**
  - **Bundler:** Vite
  - **UI Framework:** Bootstrap 5 (Disesuaikan secara terpusat via SCSS di `resources/sass/app.scss` dan komponen modular)
  - **Iconography:** Bootstrap Icons (Local via NPM/Vite)
  - **Notifications:** SweetAlert2 (Local via NPM/Vite) untuk peringatan, validasi *real-time*, & konfirmasi aksi CRUD
  - **Typography:** Plus Jakarta Sans (Local via `@fontsource`) & Monospace untuk plat nomor kendaraan, NIBAR, dan kode box arsip.
  - **GIS & Pemetaan Spasial:** Leaflet.js, Turf.js (`turf.min.js`), Shp.js (`shp.js`), Leaflet.Draw (`leaflet.draw.js`/`css`), serta aset GeoJSON dan Shapefile (.shp/.dbf) untuk render peta interaktif sebaran aset tanah & target pensertifikatan.
- **Data & Document Engine:**
  - **Laravel Excel (Maatwebsite/Excel):** Mesin utama impor dan ekspor data tabular massal (.xlsx, .csv).
  - **mPDF:** Mesin render PDF formal server-side untuk Modul Laporan, ekspor Surat SKPT, dan dokumen cetak resmi A4 Landscape/Portrait.
- **Artificial Intelligence Engine:**
  - **Unified AI Gateway (`UnifiedAiService`):** Orkestrasi multi-provider AI yang mendukung penyedia OpenAI-Compatible (OpenRouter, 9router, DeepSeek, Groq, OpenAI resmi) dan Google Gemini Cloud dengan deteksi otomatis dan graceful fallback.
  - **OpenAI-Compatible Service (`OpenAiService`):** Menggunakan API model OpenAI-Compatible (seperti OpenRouter / 9router) via `OPENAI_API_KEY`, `OPENAI_BASE_URL`, dan `OPENAI_MODEL` untuk asisten cerdas konsultasi BMD, pembersihan reasoning token `<think>`, dan pembuatan ringkasan data aset.
  - **Google Gemini Cloud AI (`GeminiAiService`):** Menggunakan API model stabil Google Gemini (seperti `gemini-1.5-flash`) via `GEMINI_API_KEY`.
  - **Ollama Engine (`OllamaService`):** Fallback LLM lokal (seperti model `qwen2.5:7b`) untuk lingkungan tanpa koneksi internet langsung.
- **Infrastruktur / Deployment:** Berjalan secara *native* di Linux / server lokal (Nginx + PHP-FPM 8.2+ & MySQL/MariaDB).
- **CI/CD Automation:** Menggunakan GitHub Actions (`.github/workflows/deploy.yml`) yang memicu eksekusi remote script `deploy.sh` (Git Pull, Composer Install, Artisan Migrate, NPM Build Vite, & Artisan Optimize) via SSH Key saat ada *push* ke branch `main`.

---

## 2. 🔐 Arsitektur Keamanan, Otorisasi & Multi-Tenancy

### 2.1 Sistem Role & Hak Akses
- **Enum Role:** Menggunakan Enum `App\Enums\UserRole` dengan tingkatan:
  - `SUPERADMIN`: Akses penuh konfigurasi sistem, database restore/sync, manajemen seluruh OPD, dan audit trail global.
  - `ADMIN`: Administrator pengelola aset tingkat BPKAD/daerah (akses lintas OPD, manajemen master data, verifikasi target).
  - `OPD`: Operator/Pengelola aset tingkat unit kerja instansi (Pengguna Barang, terisolasi pada seluruh data instansinya).
  - `KPB`: Operator Kuasa Pengguna Barang / Sub-OPD (misal: Puskesmas, Bagian Setda, terisolasi ketat hanya pada data `sub_opd_id` unit kerjanya).

### 2.2 Isolasi Data Multi-Tenancy (Fail-Safe Access Control)
- **E-RANDIS (Kendaraan Dinas & Sub-OPD):**
  - Mengimplementasikan `App\Models\Scopes\TenantScope` pada model `Vehicle` dan `EbmdVehicle`.
  - Admin OPD secara otomatis dibatasi aksesnya hanya pada catatan berelasi `opd_id` miliknya (dapat melihat kendaraan induk dan seluruh Sub-OPD di bawahnya).
  - Operator KPB dibatasi secara ketat hanya pada catatan dengan `sub_opd_id` miliknya sendiri.
  - *Fail-Safe:* Jika `opd_id` (untuk role OPD) atau `sub_opd_id` (untuk role KPB) bernilai `null`, sistem otomatis mengunci akses (`whereRaw('1 = 0')`) dan **bukan** membuka akses global.
- **SIPAT (Aset Tanah KIB A & Sub-OPD Multi-Tenancy Sesuai Blueprint E-RANDIS):**
  - Menerapkan `App\Models\Scopes\TenantScope` secara global pada model `AsetTanah`.
  - Menggunakan kualifikasi nama tabel (`$model->getTable() . '.opd_id'`) pada scope query untuk mencegah error ambiguitas MySQL saat melakukan join antar-tabel.
  - Operator OPD dibatasi hanya dapat melihat dan mengelola bidang tanah milik instansinya (`opd_id`). Operator KPB dibatasi ketat pada unit kerjanya (`sub_opd_id`).
  - *Pertahanan Berlapis (Double Defense):*
    1. **Layer Global Scope:** Route model binding otomatis menghasilkan `404 Not Found` jika akun OPD mencoba mengakses aset instansi lain lewat URL.
    2. **Layer Controller Authorization (`checkAsetOwnership()`):** Memeriksa kepemilikan aset secara eksplisit pada aksi `show()`, `edit()`, `update()`, `destroy()`, `storeProses()`, `updateProses()`, `destroyProses()`, `bulkStoreProses()`, `storePengamanan()`, dan `storeDokumen()`, melempar `403 Forbidden` jika ada indikasi pelanggaran akses.
    3. **Layer Form Request (`prepareForValidation` & `authorize`):** Pada `StoreAsetTanahRequest` dan `UpdateAsetTanahRequest`, field `opd_id` dan `sub_opd_id` otomatis dipaksa (*locked*) ke identitas akun `auth()->user()`, menggagalkan upaya manipulasi/spoofing parameter request. Pada `BulkStoreProsesRequest`, `StoreProsesAsetRequest`, dan `UpdateProsesAsetRequest`, sistem memverifikasi seluruh entri terpilih berasal dari instansi pengguna.
    4. **Layer UI Blade:** Pada formulir penambahan dan pengeditan aset tanah (`create.blade.php`, `edit.blade.php`, `tanah_tak_tercatat/index.blade.php`), dropdown instansi digantikan dengan kotak informasi *read-only* berlatar abu-abu terang dengan badge *"Terkunci (Sesuai Akun)"* dan `<input type="hidden" name="opd_id">`. Tombol aksi mutasi pada modal aset (`modal.blade.php`) otomatis disembunyikan/dinonaktifkan jika aset bukan milik instansi yang bersangkutan.
  - *Query Agregat Publik/Sistem:* Seluruh kalkulasi dashboard global dan mesin pencarian portal publik (`UnifiedAssetSearchService`, `SipatService::computeDashboardStats`) secara eksplisit membungkus query dengan `AsetTanah::withoutGlobalScopes()` agar statistik kabupaten tetap akurat 100%.
- **Master OPD Tunggal Terpadu (`opds`):**
  - Seluruh modul (SIPAT, E-RANDIS, Bangunan, eLABEL, dan Arsip Dinamis) kini menggunakan **tabel tunggal `opds`** sebagai *single source of truth*.
  - Menghapus ketergantungan pada tabel jembatan `opd_mappings` dan mempensiunkan tabel `opd` lama (dialihkan aman ke `opd_legacy_backup` dan `opd_mappings_legacy_backup`).
  - Seluruh `opd_id` pada `aset_tanah`, `aset_bangunan`, `vehicles`, `ebmd_vehicles`, dan `users` serta `sipat_opd_id` pada modul `elabel_*` langsung merujuk ke `opds.id`.
  - Kompatibilitas mundur dijamin melalui proxy class `App\Models\OpdSipat extends Opd` dan alias relasi Eloquent `opdSipat()` serta `opdRelation()`.
- **Sub-OPD (Kuasa Pengguna Barang) Lintas Modul:**
  - Dikelola melalui tabel `sub_opds` berelasi `belongsTo(Opd::class)`.
  - Kolom `sub_opd_id` disematkan pada `aset_tanah`, `aset_bangunan`, `vehicles`, `ebmd_vehicles`, dan `users` dengan foreign key berindeks.
  - Aset kelurahan di bawah Kecamatan Banawa (Kelurahan Tanjung Batu, Ganti, Gunung Bale, Kabonga Besar) tercatat rapi di bawah `opd_id = 31` (Kecamatan Banawa) dengan `sub_opd_id` masing-masing kelurahan.
  - Fitur merger OPD (`VehicleService::mergeMultipleOpds`) dan konversi Sub-OPD (`convertOpdsToSubOpd`) memindahkan Tanah, Bangunan, Kendaraan, dan User secara otomatis.

### 2.3 Autentikasi setelah rilis 26 Desember 2026
- Gunakan login biasa. Middleware `SsoAuthenticate` dan alias `sso` telah dihapus melalui `c229d57`.

### 2.4 Penguatan Otorisasi Pengontrol (`HasMiddleware` Standar Laravel 12)
Sesuai hasil audit keamanan, seluruh controller wajib menggunakan interface `HasMiddleware` dengan sintaks standar `new Middleware(...)`:
1. **Proteksi Akses Master Data SIPAT (`role:superadmin,admin`):**
   - `StatusProsesController`: Proteksi penuh konfigurasi alur tahapan status proses BPN.
   - `MasterSipatOpdController`: Proteksi pengelolaan daftar unit/instansi SIPAT.
   - `MasterDataWilayahController`: Proteksi master kecamatan, desa, camat, kepala desa, pemohon SKPT, dan judul laporan.
   - `KopSettingsController`: Proteksi pengaturan KOP surat resmi dan spesimen tanda tangan pejabat.
   - `AuditLogsController`: Proteksi audit trail aktivitas pengguna SIPAT.
2. **Pembatasan Mutasi Kritis Operasional SIPAT:**
   - `AsetTanahController@destroy`: Khusus Superadmin & Admin (mencegah akun ber-role OPD menghapus aset tanah).
   - `TargetSertifikatController`: Pembatasan method `store`, `update`, dan `destroy` (pengguna OPD hanya berstatus *read-only* memantau capaian target).
   - `TanahTakTercatatController@updateNibar`: Khusus Superadmin & Admin untuk memvalidasi promosi NIBAR resmi BPKAD.
   - `PetaController@importPoligon`: Khusus Superadmin & Admin untuk unggah dan penimpaan massal data spasial GIS.
   - `SuratController@deleteSkpt`: Khusus Superadmin & Admin untuk menghapus berkas SKPT resmi.
3. **Penyembunyian Elemen UI:** Tombol aksi hapus, penetapan target baru, dan validasi NIBAR otomatis disembunyikan pada template Blade (`aset.index`, `tanah_tak_tercatat.index`, dan `target_sertifikat.index`) bagi pengguna dengan role OPD.

### 2.5 Otomasi Akun & Sanitasi Kredensial
- **Otomasi Akun (Observer Level):** Logika pembuatan akun admin OPD dijalankan melalui `OpdObserver::created()`. Setiap OPD baru yang ditambahkan (baik melalui formulir manual maupun impor Excel) otomatis dibuatkan akun admin instansi secara instan.
- **Penyimpanan Terenkripsi Dua Arah:** Password akun disimpan terenkripsi dua arah (AES-256 via cast `encrypted` pada kolom `plain_password`), memungkinkan Superadmin melihat kredensial resmi untuk distribusi akun ke OPD tanpa menyimpan teks terbuka di database mentah/dump.
- **Sanitasi Kredensial Log:** `UserObserver` secara ketat membersihkan atribut sensitif (`password`, `plain_password`, `remember_token`) agar tidak pernah bocor ke tabel audit log.

### 2.6 Isolasi Multi-Tenancy & Pembersihan Fallback Dashboard
- **Helper Scoping Terpusat (`SipatService::getAsetQuery`):** Menyaring query aset secara otomatis sesuai peran (`UserRole::OPD` berdasarkan `opd_id`, `UserRole::KPB` berdasarkan `sub_opd_id`, fail-safe `whereRaw('1 = 0')`, dan tanpa filter untuk Superadmin/Admin).
- **Isolasi Cache Dashboard:** Key cache dipisahkan secara dinamis (`sipat_dashboard_stats_global`, `sipat_dashboard_stats_opd_{id}`, `sipat_dashboard_stats_kpb_{id}`) untuk mencegah race condition atau penimpaan cache antar-tenant.
- **Isolasi Log Aktivitas (`HomeController`):** Feed `Activity` disaring berdasarkan `user.opd_id` / `user.sub_opd_id` agar akun OPD/KPB tidak melihat audit trail instansi lain.
- **Pembersihan Fallback Hardcoded:** Seluruh sisa angka *dummy* masa prototipe awal (`1188`, `1`, `89`) dan pengkondisian fallback ke `ElabelSertifikat::count()` telah dibersihkan menjadi default aman (`0`), memastikan dashboard selalu merefleksikan data riil database.

### 2.7 Hotfix Keamanan & Pengerasan Autentikasi (Audit 24 September 2026)
- **Registrasi Publik Dinonaktifkan (`routes/web.php`):** Registrasi mandiri via `/register` ditutup (`Auth::routes(['register' => false, 'reset' => true])`). Akun dibuat terpusat oleh Superadmin/Admin.
- **Rate Limiting / Throttle:** Ditambahkan `new Middleware('throttle:5,1')` pada `LoginController`, `ForgotPasswordController`, dan `ResetPasswordController` untuk memutus serangan brute-force credential stuffing.
- **Sanitasi Kredensial Superadmin:** Password default `admin123` dihapus dari `DatabaseSeeder.php` dan migrasi. Disediakan artisan command `php artisan sipat:reset-superadmin` untuk merotasi password superadmin secara aman.
- **Isolasi Berkas e-LABEL ke Disk Privat (`storage/app/private/`):** Seluruh controller modul e-LABEL (`ElabelBpkbController`, `ElabelSertifikatController`, `ElabelSuratPenyerahanController`, `ElabelBpkbDeletedController`, `ElabelLoanController`, `ArchiveItemController`, `DynamicArchiveService`, dan `ElabelSmartBpkbExtractorController`) kini membaca dan menyimpan berkas fisik dokumen ke disk privat `local` (`storage/app/private/elabel/...`), dengan fallback aman ke `public` jika berkas lama belum tersalin. Berkas publik lama tidak dihapus sehingga tidak ada risiko kehilangan data.
  - Model `ElabelSertifikat` dilengkapi method helper `hasPdfFile(): bool` yang memeriksa keberadaan fisik berkas pada disk `local` maupun `public`.
  - Tampilan modal detail Aset Tanah SIPAT (`resources/views/sipat/aset/modal.blade.php`) menggunakan `$elabelSertifikat->hasPdfFile()` sehingga viewer pratinjau scan PDF dan tombol unduh/fullscreen tetap muncul mulus baik untuk berkas baru di disk privat maupun berkas arsip lama.
- **Penguncian Akses Langsung Berkas Publik Lama:** Folder `storage/app/public/elabel` telah dikunci dengan pertahanan berlapis:
  1. `public/.htaccess`: Rewrite rule `RewriteRule ^storage/elabel/ - [F,L]` (403 Forbidden).
  2. `storage/app/public/elabel/.htaccess`: `Require all denied` (403 Forbidden).
  3. `storage/app/public/elabel/index.php`: Skrip PHP penangkal *directory listing* dan pemblokir akses HTTP.
  4. `routes/web.php`: Route `Route::any('storage/elabel/{path?}')` yang langsung mengembalikan `404 Not Found`.
  5. Konfigurasi Nginx: Blokir directive `location ^~ /storage/elabel/ { deny all; return 404; }`.

### 2.8 Penguncian Akses RBAC Modul eLABEL (Khusus Superadmin & Admin Aset/BMD)
- **Proteksi Berlapis Router & Controller (`routes/elabel.php` & `app/Http/Controllers/Elabel/*`):**
  - Seluruh grup rute `/elabel/*` (`routes/elabel.php`) kini dibungkus `middleware(['auth', 'role:superadmin,admin'])` sebagai lapisan pertahanan utama.
  - Seluruh 14 controller operasional eLABEL (`ElabelDashboardController`, `ElabelBoxController`, `ElabelBpkbController`, `ElabelBpkbDeletedController`, `ElabelBpkbOcrStagingController`, `ElabelLoanController`, `ElabelSertifikatBoxController`, `ElabelSertifikatController`, `ElabelSmartBpkbExtractorController`, `ElabelSuratPenyerahanBoxController`, `ElabelSuratPenyerahanController`, `Dynamic/ArchiveBoxController`, `Dynamic/ArchiveItemController`, dan `Dynamic/ArchiveLoanController`) menambahkan `new Middleware('role:superadmin,admin')`, sementara `Dynamic/ArchiveTypeController` tetap eksklusif `role:superadmin`.
  - Memperbaiki bug perbandingan enum `UserRole` pada `ElabelDashboardController::cleanupActivityLogs()` agar memakai perbandingan enum ketat (`UserRole::SUPERADMIN`, `UserRole::ADMIN`).
- **Sinkronisasi Navigasi UI & Layanan Internal:**
  - Menu eLABEL (Dashboard eLABEL, modul Manajemen Arsip, dan tab eLABEL) disembunyikan bagi role `opd` dan `kpb` pada `sidebar.blade.php`, `bottom-nav.blade.php`, dan `horizontal-topbar.blade.php`.
  - `DynamicArchiveService::getActiveTypesForSidebar()` mengembalikan koleksi kosong bagi pengguna selain `superadmin` dan `admin`.
  - `AiContextRetrieverService` hanya menyertakan statistik dan penelusuran data `ElabelBpkb` untuk role `superadmin` dan `admin`.
  - **Pratinjau PDF Terisolasi Tenant untuk Role OPD/KPB (Tanpa Membuka Modul eLABEL):**
  - `GET /sipat/aset/{aset}/sertifikat-pdf` (`sipat.aset.sertifikat-pdf` → `AsetTanahController@viewSertifikatPdf`): Memverifikasi kepemilikan via `TenantScope` & `checkAsetOwnership($aset)`, lalu melakukan streaming PDF sertifikat tertaut NIBAR kanonikal secara *read-only* dari disk privat `local` (fallback `public`).
  - `GET /vehicles/{vehicle}/bpkb-pdf` (`vehicles.bpkb-pdf` → `VehicleController@viewBpkbPdf`): Memverifikasi kepemilikan via `TenantScope` & guard `opd_id`/`sub_opd_id`, lalu melakukan streaming PDF BPKB yang cocok nomor mesin & rangkanya secara *read-only*.
  - `resources/views/sipat/aset/modal.blade.php` & `resources/views/vehicles/show.blade.php`: Role `superadmin`/`admin` tetap menggunakan tautan eLABEL eksisting, sedangkan role `opd`/`kpb` diarahkan ke endpoint preview PDF terisolasi tenant dan tombol katalog/box/edit eLABEL disembunyikan.
- Pengujian akses peran ditambahkan di `tests/Feature/ElabelAccessControlTest.php`.

### 2.9 Penguatan RBAC Prioritas 1 (Settings, Pinjam Pakai, Import Kendaraan, & Bulk Proses BPN)
- **Pengaturan Sistem (`Admin\SettingController` & `UpdateSettingRequest`):** Dikunci eksklusif untuk `role:superadmin` baik di middleware controller maupun `UpdateSettingRequest::authorize()`.
- **Kendaraan Pinjam Pakai (`KendaraanPinjamPakaiController` & `KendaraanPinjamPakai`):**
  - Mengimplementasikan `HasMiddleware` dengan `auth` untuk seluruh aksi serta `role:superadmin,admin` untuk `import` dan `downloadImportTemplate`.
  - Menambahkan scope `KendaraanPinjamPakai::scopeForUser()` (fail-safe `1 = 0` jika `opd_id`/`sub_opd_id` null) dan guard `authorizeOwnership()` pada `show`, `edit`, `update`, `kembalikan`, dan `destroy`, serta penguncian `opd_id` dan validasi kepemilikan `vehicle_id` untuk role `opd`/`kpb`.
  - Tombol impor di `resources/views/vehicles/pinjam_pakai/index.blade.php` disembunyikan bagi non-`superadmin,admin`.
- **Import Kendaraan (`Erandis\VehicleController`):** Endpoint `import`, `importLegacy`, `importPreview`, dan `downloadTemplate` dikunci ke `role:superadmin,admin`, dan tombol toolbar di `resources/views/vehicles/index.blade.php` diselaraskan dengan peran pengguna.
- **Bulk Update Proses BPN (`SipatService::bulkUpdateStatus` & `AsetTanahController::bulkStoreProses`):**
  - Query resolusi `nibar_list` pada `SipatService` diganti dari `DB::table('aset_tanah')` mentah ke `$this->getAsetQuery()` agar selalu terisolasi tenant.
  - `AsetTanahController::bulkStoreProses()` kini memvalidasi kepemilikan baik `aset_ids` maupun `nibar_list` (termasuk mencegah celah nilai `NULL` pada `opd_id`/`sub_opd_id`).
- Pengujian akses ditambahkan di `tests/Feature/PriorityOneRbacTest.php`.

---

## 3. 🛡️ Integritas Data, Transaksi & Relasi Lintas Modul

### 3.1 Aturan Integritas Luas Tanah Bersertifikat (SIPAT & e-LABEL)
Seluruh tanah bersertifikat di tabel `aset_tanah` **wajib sama persis** dengan luas fisik pada sertifikat di `elabel_sertifikat_tanah`. Aturan ini dijamin dua arah secara otomatis:
- `AsetTanahObserver::saving()`: Mengunci dan memastikan nilai `luas` di `AsetTanah` selalu mengikuti luas sertifikat e-Label jika sertifikat resmi telah terbit.
- `ElabelSertifikatObserver::saved()`: Otomatis menyinkronkan nilai `luas` pada `AsetTanah` jika data luas pada sertifikat e-Label ditambahkan atau diperbarui.
- **Audit Command:** Jalankan perintah audit integritas berkala via terminal:
  ```bash
  php artisan sipat:sync-luas-sertifikat
  ```

### 3.2 Aturan Integritas Kepemilikan OPD Sertifikat Tanah (SIPAT ↔ e-LABEL)
Sertifikat tanah di tabel `elabel_sertifikat_tanah` yang memiliki NIBAR di `aset_tanah` (KIB A) **wajib 100% mengacu pada OPD pemilik aset tanah di SIPAT** (`aset_tanah.opd_id` & `opd.nama`). Aturan kepemilikan instansi ini dikunci dan disinkronkan secara dua arah:
- `AsetTanahObserver::saved()`: Setiap kali data aset tanah KIB A disimpan atau diperbarui OPD-nya, sistem otomatis menyinkronkan kolom `sipat_opd_id` dan nama `dinas` pada sertifikat di e-Label yang memiliki NIBAR identik (`nibar = kode_aset`). Sinkronisasi dijalankan di dalam blok `\App\Models\Elabel\ElabelSertifikat::withoutEvents(...)` guna mencegah *circular observer trigger*.
- `ElabelSertifikatObserver::saving()`: Ketika berkas sertifikat di e-Label hendak disimpan/diperbarui, jika sertifikat memiliki NIBAR yang terdaftar pada katalog `AsetTanah`, nilai `sipat_opd_id` dan teks `dinas` otomatis dipaksa mengikuti instansi OPD pemilik di Aset Tanah SIPAT.
- **Relasi Eloquent Model:** Model `ElabelSertifikat` terhubung langsung ke `AsetTanah` melalui relasi kanonikal NIBAR:
  ```php
  public function asetTanah(): BelongsTo
  {
      return $this->belongsTo(\App\Models\AsetTanah::class, 'nibar', 'kode_aset');
  }
  ```
- **Proteksi Form Antarmuka (`resources/views/elabel/sertifikat/edit.blade.php`):** Pada formulir edit sertifikat, jika berkas terhubung ke NIBAR KIB A ber-OPD, pilihan dropdown OPD dikunci otomatis (`<input type="hidden" name="sipat_opd_id">` + input text disabled dengan badge `<i class="bi bi-lock-fill"></i> Mengacu KIB A` dan teks informasi `<i class="bi bi-shield-check"></i> Terkunci sesuai Master Aset Tanah`).
- **Artisan Command Audit Kepemilikan OPD:**
  ```bash
  php artisan sipat:sync-opd-sertifikat {--dry-run}
  ```
  - Memeriksa selisih OPD antara sertifikat e-Label (`sipat_opd_id`) dan aset tanah KIB A (`aset_tanah.opd_id`).
  - Menampilkan tabel verifikasi selisih: ID Sertifikat, NIBAR, No. Sertifikat, OPD Sertifikat (Saat Ini), dan OPD Aset Tanah (Tujuan).
  - Opsi `--dry-run` digunakan untuk audit tanpa menyimpan perubahan.
  - Mode eksekusi langsung memperbarui seluruh selisih via query SQL JOIN massal serta memicu pembersihan cache `SipatService::invalidateDashboardCache()`.

### 3.3 Penyelarasan Relasi Sertifikat Kanonikal & Deteksi Duplikasi BPN (`AsetTanahService`)
- **Penghapusan Dead Code:** Menghapus pemanggilan properti palsu `$aset->no_sertifikat` langsung pada model `AsetTanah` (kolom ini tersimpan di tabel `elabel_sertifikat_tanah` sebagai `no_sertipikat`).
- **Kunci Kanonikal Resmi NIBAR (`getAsetDetailsForModal`):** Menghubungkan aset tanah ke arsip sertifikat e-Label **hanya** melalui kunci kanonikal resmi NIBAR (`nibar = kode_aset`). Menghilangkan pencarian kabur (*fuzzy match* `LIKE %nama_aset%` ke `nama_pemilik`) guna mengeliminasi risiko *false positive* (salah menghubungkan sertifikat tanah milik aset lain).
- **Deteksi Duplikasi BPN (`getDuplicateAsetList`):** Mengaktifkan deteksi duplikasi nomor sertifikat BPN dengan mengambil data `no_sertipikat` dari tabel `elabel_sertifikat_tanah` yang terhubung dengan `aset_tanah.kode_aset`.

### 3.3 Aturan Arsitektur Modul Gedung & Bangunan (KIB C)
Modul KIB C mengelola gedung dan bangunan pemerintah daerah sesuai Permendagri No. 19/2016 jo. Permendagri No. 7/2024:
- **Tabel Basis Data:** `aset_bangunan` (terhubung ke `opd` via `opd_id`, dan ke `aset_tanah` via `aset_tanah_id` nullable).
- **Pengamanan Hukum:** Bangunan menunjuk ke bidang tanah KIB A tempatnya berdiri via NIBAR/`aset_tanah_id`. Pada model `AsetTanah`, relasi `bangunan()` dideklarasikan sebagai `hasMany(Bangunan::class, 'aset_tanah_id')`.
- **Standarisasi Permendagri No. 7/2024:** Menangani klasifikasi rumah jabatan/dinas tipe Khusus s/d E dengan batas standar luas bangunan dan tanah, serta pencatatan nama & NIP pejabat penghuni.
- **AI Smart Semantic Import:** Mengadopsi arsitektur `BangunanImportService` dan `BangunanMultiSheetImport` dengan kamus sinonim semantik teks (`similar_text >= 65%`) untuk impor fleksibel dari file Excel Simda/SIPD/Dinas ke tabel `aset_bangunan`.
- **Pusat Laporan mPDF:** Render laporan 18 kolom KIB C standar Permendagri dalam format A4-Landscape dengan KOP surat resmi dan lembar pengesahan tanda tangan ganda.
- **Observer & Audit Log:** `BangunanObserver` mencatat aktivitas perubahan snapshot ke tabel `activities` (`module_id = 4, module_key = 'bangunan'`) serta menginvalidasi cache `bangunan.stats.*`.
- **Fitur Hapus Semua Data (Truncate):** Endpoint `DELETE /bangunan/truncate` (`BangunanController@truncate`) dengan konfirmasi SweetAlert2 ganda. Menghapus berkas lampiran `storage/bangunan/foto` & `storage/bangunan/dokumen`, mengosongkan tabel `aset_bangunan` (atau scoped OPD bila dipicu role OPD), mereset cache statistik `bangunan.stats.*`, serta mencatat jejak audit `activities` (`module_id = 4, module_key = 'bangunan'`).

### 3.4 Proteksi Dependensi Data Master & Guard Cascade Delete
Mencegah terjadinya *cascade delete* database yang dapat melenyapkan data historis secara tidak sengaja:
- **Master Status Proses (`StatusProsesController@destroy`):** Memeriksa dependensi `ProsesAset::where('id_status', $id)->count()`. Menolak penghapusan jika status masih digunakan oleh catatan aset tanah aktif.
- **Master OPD Terpadu (`OpdController@destroy` & `truncate`):** Memeriksa dependensi pada `asetTanahs()`, `bangunans()`, `vehicles()`, `ebmdVehicles()`, `subOpds()`, dan dokumen `elabel_*`. Menolak penghapusan jika OPD masih menaungi aset aktif di modul mana pun.
- **Master OPD SIPAT Legacy (`MasterSipatOpdController`):** Seluruh aksi secara transparan dialihkan (`redirect`) ke antarmuka Master OPD Terpadu di `/opds`.
- **Master Data Wilayah (`MasterDataWilayahController`):**
  - Mengganti seluruh pemanggilan `$request->all()` dengan data tervalidasi `$validated = $request->validate(...)` guna mencegah celah *mass assignment*.
  - Menambahkan guard dependensi relasi:
    - `kecamatanDestroy`: Memvalidasi catatan aset aktif di `aset_tanah` serta keberadaan `Camat` aktif sebelum menghapus kecamatan.
    - `desaDestroy`: Memvalidasi keterkaitan pada `surat_skpt` dan `KepalaDesa` sebelum menghapus desa/kelurahan.
    - `desaBulkDestroy`: Mendukung penghapusan massal data desa/kelurahan terpilih dengan verifikasi dependensi otomatis (*batch constraint check*).
    - `kadesDestroy`: Memvalidasi penggunaan pejabat kepala desa pada dokumen `surat_skpt`.
    - `camatDestroy`: Memvalidasi penggunaan pejabat camat pada dokumen `surat_skpt`.
    - `pemohonDestroy`: Memvalidasi penggunaan pemohon pada dokumen `surat_skpt`.
  - Otomatis memicu pembersihan cache `SipatService::invalidateDashboardCache()` pada setiap mutasi data kecamatan.
  - **Modernisasi UI/UX Tab Desa / Kelurahan (`resources/views/master/wilayah/index.blade.php`):**
    - Toolbar Pencarian & Filter real-time (nama Desa/Kelurahan atau Kecamatan) dengan debounce input dan tombol reset instan.
    - Dropdown filter ganda: berdasarkan Kecamatan dan Jenis (Semua, Desa, Kelurahan).
    - Control Bar ringkasan statistik cepat (Total Kecamatan, Total Desa, jumlah terfilter, jumlah terpilih) dan tombol Aksi Massal (Bulk Actions dropdown & direct Hapus Terpilih).
    - Restrukturisasi tabel: Checkbox Select All & per-baris, penomoran adaptif paginasi, badge jenis terformat (Desa soft blue vs Kelurahan soft slate/indigo), dan tombol aksi minimalis (pensil edit & tong sampah hapus dengan efek hover bahaya).
    - Paginasi komprehensif: Penunjuk halaman aktif (*Page X of Y*), tombol navigasi pintar (`<`, `>`, dan nomor halaman dengan elipsis), serta pemilih jumlah baris per halaman (10, 25, 50, 100 baris).
  - **Pemutakhiran Master Desa Se-Kabupaten Donggala (`MasterDesaDonggalaSeeder`):**
    - Sinkronisasi 167 desa dan 9 kelurahan definitif Permendagri No. 137/2017 jo. Permendagri No. 72/2019 ke tabel `desa`.
    - Mengoreksi penempatan desa yang tertukar (seperti pemindahan `Lumbudolo` ke Kecamatan Banawa Tengah, standarisasi ejaan `Tibo`, `Tambu`, dsb).
    - Menetapkan klasifikasi `jenis = 'Kelurahan'` pada 9 kelurahan resmi di Kecamatan Banawa (Boneoge, Boya, Ganti, Gunung Bale, Kabonga Besar, Kabonga Kecil, Labuan Bajo, Maleni, Tanjung Batu).

### 3.5 Atomisitas Transaksi & Pembersihan Berkas Fisik
- **Transaksi Aset Baru (`AsetTanahService::storeAset`):** Dibungkus penuh dalam `DB::transaction()` untuk menjamin atomisitas pembuatan aset tanah baru dan riwayat status BPN awal (*All-or-Nothing*).
- **Penghapusan Bersih (`AsetTanahService::deleteAset`):** Dibungkus dalam `DB::transaction()` dan secara otomatis mendeteksi serta menghapus berkas fisik lampiran dari disk (`Storage::disk('public')->delete(...)`) sebelum baris database dihapus, mencegah terjadinya penumpukan berkas sampah yatim (*orphaned files*).
- **Pendaftaran Tanah Belum Tercatat (`TanahTakTercatatController`):** Pembuatan aset tanah usulan dan status awal dibungkus dalam `DB::transaction()`. Memanggil `ProsesAset::create()` dengan key kolom resmi: `id_status`, `tanggal_proses`, dan `tgl_mulai` untuk mencegah galat database field default value.

### 3.6 Normalisasi Otomatis Master Wilayah Kecamatan (`PopulateAsetTanahKecamatanCommand`)
- **Artisan Command:**
  ```bash
  php artisan sipat:populate-kecamatan {--dry-run} {--sync-legacy}
  ```
- **Fungsi:** Mendeteksi string kecamatan pada field `peruntukan` dan `nama_aset` untuk aset tanah yang belum terisi `kecamatan_id` (null atau 0), serta menyelaraskan data lama via opsi `--sync-legacy`.
- **Aturan Pencocokan Majemuk (*Longest String First*):**
  - Memprioritaskan string terpanjang: `Banawa Selatan` / `Banawa Tengah` dievaluasi sebelum `Banawa`.
  - `Sindue Tobata` / `Sindue Tombusabora` dievaluasi sebelum `Sindue`.
  - `Balaesang Tanjung` dievaluasi sebelum `Balaesang`.
  - Normalisasi variasi spasi (`Rio Pakava` vs `Riopakava`).
  - Negative lookahead pada `Labuan` (mengecualikan kelurahan `Labuan Bajo`).
- Memicu invalidasi cache `SipatService::invalidateDashboardCache()` agar statistik dashboard wilayah langsung terbarukan.

### 3.7 Pemetaan Otomatis Master Desa/Kelurahan (`PopulateAsetTanahDesaCommand`)
- **Artisan Command:**
  ```bash
  php artisan sipat:populate-desa {--dry-run}
  ```
- **Fungsi:** Mendeteksi dan memasangkan kolom `desa_id` pada tabel `aset_tanah` berdasarkan teks pada field `alamat` yang dicocokkan secara ketat dengan master data `desa`.
- **Protokol Pencegahan Salah Pasang (Anti-Collision & Ambiguity Guard):**
  - **Pencocokan Nama Terpanjang (*Longest String Match First*):** Nama desa multi-kata dievaluasi terlebih dahulu sebelum nama tunggal (contoh: `Labuan Panimba` / `Labuan Kungguma` / `Labuan Toposo` dievaluasi sebelum `Labuan`; `Kabonga Kecil` / `Kabonga Besar` sebelum `Kabonga`; `Toaya Vunta` sebelum `Toaya`; `Lero Tatari` sebelum `Lero`; `Kaliburu Kata` sebelum `Kaliburu`).
  - **Ambiguity Guard (Lewati Kata Ambigu):** Jika teks alamat hanya menyebutkan kata dasar ambigu tanpa kata penjelas kedua (contoh hanya tertulis `Wani` tanpa Satu/Dua/Tiga/Lumbumpetigo atau hanya `Wombo` tanpa Kalonggo/Mpanau), sistem secara sengaja **melewatkan pencocokan otomatis** guna mencegah salah pasang, sehingga tetap aman untuk dipilih manual oleh operator.
  - **Pencocokan Batas Kata Ketat (*Word Boundary* `\b...\b`):** Mencegah kata parsial terambil tidak sengaja.
  - Memicu invalidasi cache `SipatService::invalidateDashboardCache()`.

### 3.8 Filter Wilayah Desa/Kelurahan & Two-Way Dynamic Sync
- **Katalog Aset (`sipat/aset/index.blade.php`), Pusat Laporan (`sipat/laporan/index.blade.php`), & Tanah Belum Tercatat (`tanah_tak_tercatat/index.blade.php`):**
  - Dilengkapi filter dropdown `desa_id` yang terhubung langsung ke master 167 desa & 9 kelurahan definitif se-Kabupaten Donggala.
  - **Opsi Khusus:** `-- Semua Desa/Kel. --` (semua aset) dan `[Tanpa Desa / Kosong]` (menyaring aset dengan `desa_id IS NULL` via `whereNull('desa_id')`).
  - **Two-Way Dynamic Sync (Sinkronisasi Dinamis Dua Arah):**
    - Saat Kecamatan dipilih/berubah: Dropdown desa otomatis menyaring hanya desa di kecamatan tersebut dan mereset nilai lama untuk mencegah tabrakan filter.
    - Saat Desa dipilih langsung dari daftar umum (tanpa memilih kecamatan): Sistem secara otomatis mendeteksi atribut `data-kec` pada desa tersebut dan menyelaraskan pilihan dropdown Kecamatan.
  - **Dukungan Pencarian Teks Bebas (`search` / `q`):** Ikut mencocokkan string nama desa via relasi `orWhereHas('wilayahDesa')` dan `orWhereHas('wilayahKecamatan')`.
  - **Formulir Transaksi:** Dropdown pemilihan kecamatan dan desa disematkan secara dinamis pada formulir Tambah Aset (`create.blade.php`), Ubah Aset (`edit.blade.php`), serta modal pendaftaran Tanah Belum Tercatat (`tanah_tak_tercatat/index.blade.php`).

### 3.9 Master Nama Aset Tanah (KIB A), Status Pencatatan & Two-Way Synchronization
- **Tabel Basis Data:** `master_nama_aset` (`id`, `kode_barang`, `nama` UNIQUE, `kelompok`, `deskripsi`, `urutan`, `is_active`, `timestamps`).
- **Relasi Database:**
  - Foreign key `nama_aset_id` pada tabel `aset_tanah` menunjuk ke `master_nama_aset(id)` dengan `onDelete('set null')`.
  - Model `AsetTanah`: `masterNamaAset(): BelongsTo`. Kolom `nama_aset_id` terdaftar di `$fillable`.
  - Model `MasterNamaAset`: `asetTanah(): HasMany`. Menyediakan scope `scopeActive()` dan `scopeOrdered()`.
- **Integrasi Penuh Status Pencatatan (Tercatat KIB A vs Tanah Belum Tercatat):**
  - Pada formulir Tambah Aset (`create.blade.php`): Tersedia saklar/radio opsi `status_pencatatan` (`TERCATAT_KIB_A` vs `USULAN_BELUM_TERCATAT`). Jika memilih usulan tanah belum tercatat, input NIBAR menjadi opsional dan sistem otomatis men-generate NIBAR sementara (`DRAFT-YYYYMMDD-XXXX`).
  - Pada formulir Ubah Aset (`edit.blade.php`): Menampilkan banner peringatan status draft/usulan jika aset berstatus `USULAN_BELUM_TERCATAT`, menyediakan dropdown `status_pencatatan`, dan tombol "Kembali" yang secara cerdas mendeteksi konteks (`from=tanah-tak-tercatat`).
  - Pada Tanah Belum Tercatat (`tanah_tak_tercatat/index.blade.php`): Modal pendaftaran baru terintegrasi penuh dengan dropdown `nama_aset_id`, `kecamatan_id`, dan `desa_id`.
- **Two-Way Synchronization (Zero Breaking Changes di Lingkungan Production):**
  - Kolom teks warisan `aset_tanah.nama_aset` **tetap dipertahankan dan disinkronkan secara dua arah** dengan `nama_aset_id`.
  - Pada `StoreAsetTanahRequest` dan `UpdateAsetTanahRequest` (`prepareForValidation`):
    - Jika operator memilih `nama_aset_id`, teks `nama_aset` otomatis diisi dari `master_nama_aset.nama`.
    - Jika input teks `nama_aset` dikirimkan tanpa `nama_aset_id`, sistem secara cerdas melakukan `firstOrCreate` ke tabel master dan mengaitkan ID-nya.
  - Pada `AsetTanahService` (`syncNamaAsetPayload`): Sinkronisasi payload data dilakukan sebelum `store` atau `update`.
  - Pada `MasterNamaAsetController@update`: Jika nama master diubah, seluruh catatan aset tanah terkait otomatis diperbarui (`AsetTanah::where('nama_aset_id', $id)->update(['nama_aset' => $nama])`), menjamin laporan PDF/Excel legacy, pencarian cepat `LIKE %nama_aset%`, dan audit log tetap sinkron dan konsisten 100%.
- **Proteksi Hapus (Guard Dependency):** `MasterNamaAsetController@destroy` menolak penghapusan master nama aset yang masih digunakan oleh catatan `aset_tanah`. Operator diarahkan untuk menonaktifkan statusnya (`toggleStatus`).
- **Formulir Transaksi & Sidebar:** Dropdown `<select name="nama_aset_id">` terpasang pada `create.blade.php`, `edit.blade.php`, serta modal pendaftaran pada Tanah Belum Tercatat (`tanah_tak_tercatat/index.blade.php`), dan link navigasi terdaftar pada sidebar Master Data di bawah grup Klasifikasi & Jenis.

### 3.10 Aturan Integritas Skema Relasi Fisik
- `onDelete('cascade')`: Pada relasi foreign key `opd_id` di tabel `users` (penghapusan instansi menghapus user terkait).
- `onDelete('set null')`: Pada kolom foreign key `user_id` di tabel `activities` untuk menjaga keutuhan riwayat audit trail meskipun akun pengguna yang bersangkutan dihapus dari sistem.
- `UserObserver::deleting`: Secara otomatis menghapus berkas fisik `avatar` dari storage disk saat akun pengguna dihapus.

---

## 4. 📜 Sistem Audit Trail & Log Aktivitas Terpadu

### 4.1 Konsolidasi Tiga Sumber Log & Struktur Diff Data (Tahap 1A — Revisi R2)
Sistem mengonsolidasikan jejak audit lintas modul secara *read-only* melalui `ActivityController` (khusus `role:superadmin`) yang mendelegasikan pembacaan ke `App\Services\ActivityLogService`, dengan validasi `ActivityIndexRequest` dan `ActivityDetailRequest`:
- `activities`: Log aktivitas E-RANDIS, SIPAT, Pemanfaatan BMD (`module_id = 2, module_key = 'pemanfaatan'`), Bangunan KIB C (`module_key = 'bangunan'` → kategori `Lainnya`), dan sistem umum.
- `elabel_activity_logs`: Log aktivitas modul pengarsipan eLABEL.
- `audit_logs`: Log aktivitas historis modul SIPAT (deskripsi kontekstual dihitung di SQL/PHP secara aman untuk JSON rusak).

Identitas unik setiap baris menggunakan pasangan `(source, id)`. Pada daftar tanpa pencarian (`$page * $perPage <= 5000`), digunakan **Two-Phase Top-K Per-Source Candidate Merge** (ambil kandidat ringan `(id, created_at)` per sumber → urutkan deterministik → hidrasi `<= 20` baris terpilih via Primary Key) dengan agregasi hitung `GROUP BY module_key, module_id` pada `activities`. Pada pencarian teks (`$search !== ''`), digunakan **`searchWithConsistentSanitization()`** yang membagi kecocokan per tabel menjadi **Set A** (aman murni SQL) dan **Set B** (berpotensi sensitif, dipindai keyset-streaming `O(500)` tanpa batas 5.000 kandidat; *fail-closed* bersih pada `50.000` dengan `searchWarning` tanpa hasil parsial) menggunakan parameter binding (`ESCAPE '!'`) dan normalisasi collation MySQL.

**Penonaktifan Penghapusan (P0 Tahap 1A):** Endpoint `DELETE /activities/clear` dipertahankan kompatibilitas rutenya namun **dinonaktifkan total** (selalu mengembalikan HTTP `403` tanpa operasi tulis/hapus/truncate) dan kontrol hapus dihilangkan dari antarmuka untuk mencegah penghapusan lintas modul pada tabel `activities`.

**Perekaman Data Sebelum vs Sesudah:**
Didukung penuh oleh kolom `old_data` dan `new_data` bertipe `longText` pada tabel `activities` dan `elabel_activity_logs` (migrasi `2026_09_04_000001_add_data_fields_to_elabel_activity_logs_table`).

### 4.2 Eloquent Observers & Sanitasi Keamanan
- `VehicleObserver`, `UserObserver`, dan `OpdObserver` menangani event:
  - `created`: Mencatat payload data baru (`new_data`).
  - `deleted` / `deleting`: Mencatat snapshot data lama (`old_data`).
  - `updated`: Mengekstrak diff kolom sebelum (`getOriginal`) dan sesudah (`getChanges`), secara cerdas mengabaikan timestamp internal `updated_at`.
- **Sanitasi Kredensial (Tulis & Baca — Revisi R2):** Atribut `password`, `plain_password`, dan `remember_token` dieliminasi saat perekaman. Saat pembacaan daftar/detail (`GET /activities` & `GET /activities/{source}/{id}`), `ActivityLogService::sanitizePayload()` dan `sanitizeInlineText()` memakai pencocokan langsung khusus kunci sensitif (bounded length `0..32`, mendukung `password`, `token`, `secret`, `authorization`, `api_key`, `API-Key`, `private_key`, `otp`, `pin`, `jwt`, `session_id`, `cookie`, pemisah `=`/`:`/`:=`/`=>`, kunci berkutip JSON bersarang, awalan kalimat seperti `Verifikasi: token=...`, query string URL, serta `Bearer`/`Basic`). Respons JSON detail dikirim dengan header `Cache-Control: private, no-store, max-age=0`.
- **Helper SIPAT:** Method `Activity::logSipat($description, $type, $oldData, $newData)` mendukung pencatatan data sebelum dan sesudah yang dimanfaatkan oleh `AsetTanahService` dan `TanahTakTercatatController`.

### 4.3 UI/UX Tabel Log & Modal Diff Dual-Mode (Tahap 1A — Revisi R2)
- **Tabel Ramping:** Menampilkan 6 filter tab (`Semua Modul`, `E-RANDIS`, `SIPAT`, `eLABEL`, `Pemanfaatan BMD` hijau, `Lainnya` netral) yang mereset `page` sambil menjaga `search`, memisahkan badge **aksi eksplisit** (`Penambahan Data`, `Pembaruan Data`, `Penghapusan Data`, dll.) dari **label payload netral** (`Perbandingan`, `Data sesudah`, `Data sebelum`, `Pesan Log`), banner peringatan `searchWarning` bila pencarian *fail-closed*, serta status pelaku/timestamp historis jujur (tanpa mengarang label `"Sistem"` atau waktu saat ini).
- **Modal Diff Dual-Mode via Fetch Aman:** Atribut HTML mentah `data-before`/`data-after` dihapus. Detail diambil dari `GET /activities/{source}/{id}`, dirender murni dengan DOM API & `textContent` (*zero `innerHTML`*), dilengkapi `AbortController` + guard `activeRequestId` + guard transisi `modalOpenSeq`/`activeHideSeq` (mencegah event `hidden.bs.modal` terlambat membatalkan pembukaan modal baru), loading/error/retry state, peringatan aman untuk JSON rusak, dan pembeda tipe nilai (`null`, `false`, `true`, `0`, `""`, nested object/array).

---

## 5. ⚡ Performa, Caching & Sinkronisasi Database

### 5.1 Strategi Targeted Cache Invalidation
Untuk mencegah penurunan performa akibat kueri agregasi berat berulang, data statistik di-cache menggunakan key dinamis:
- **Statistik Dashboard Kendaraan:** `dashboard.stats.[role].[opd_id]`
- **Ringkasan Modul Laporan E-RANDIS:** `reports.summary.{role}.{scope}`
- **Statistik Dashboard SIPAT:** Dikelola oleh `SipatService`

**Aturan Invalidation:**
- Seluruh aksi CRUD kendaraan dan OPD menggunakan helper terpusat `VehicleService::invalidateDashboardStats()`.
- Mutasi data tanah, status BPN, dan wilayah menggunakan `SipatService::invalidateDashboardCache()`.
- **DILARANG KERAS** menggunakan `Cache::flush()` global karena akan menghapus cache pengaturan sistem (`setting.{key}`) dan sesi aplikasi lainnya.

### 5.2 Utilitas Replikasi Staging & Database Restore
- **Restore Dump Database (`BackupController@restoreSql`):** Utilitas unggah dan restore database komprehensif dari berkas `.sql`, `.gz`, atau `.zip` dump database MySQL/MariaDB.
- **Replikasi Real-Time Staging (`BackupController@syncDbStream`, `syncDb`, & `RunSyncDbBg`):**
  - Mengalirkan replikasi penuh dari `db_sipat_terpadu` ke `db_sipat_staging`.
  - Menggunakan arsitektur **Server-Sent Events (SSE) streaming per-tabel** via perintah:
    ```bash
    mysqldump --single-transaction --quick --extended-insert --add-drop-table
    ```
  - Menampilkan progress visual real-time per tabel ke antarmuka pengguna tanpa jeda/hang, bebas dari risiko HTTP 504 Gateway Timeout (Cloudflare / Nginx), dan menjamin staging 100% identik dengan basis data sumber.

---

## 6. 🗄️ Skema Database Utama

### 6.1 Tabel Core & E-RANDIS
- **users:**
  - `id` (PK, BigInt)
  - `name`, `email`, `password`
  - `role` (String: `superadmin`, `admin`, `opd`, `kpb`)
  - `opd_id` (Nullable ForeignId ke `opds.id`, ON DELETE CASCADE)
  - `sub_opd_id` (Nullable ForeignId ke `sub_opds.id`, ON DELETE SET NULL) — Menunjuk ke unit kerja KPB.
  - `avatar` (String, Nullable)
  - `plain_password` (Text, Nullable, terenkripsi AES-256 via cast `encrypted`)
- **opds:** Master data unit kerja instansi Pengguna Barang E-RANDIS (`id`, `nama`, `singkatan`, `alamat`, `aktif`).
- **sub_opds:** Master data Sub-OPD / Kuasa Pengguna Barang (KPB) di bawah dinas induk (`id`, `opd_id` [FK ke `opds.id`], `nama`, `kode_sub`, `jenis` [puskesmas, uptd, bagian, sekolah, rsud, lainnya], `alamat`, `nama_pimpinan`, `nip_pimpinan`, `aktif`).
- **vehicles:**
  - `id` (PK, BigInt)
  - `no_polisi` (String, Unique) — Nomor plat kendaraan.
  - `nomor_register` (String, Nullable, Unique) — Nomor register internal aset (unik global jika diisi).
  - `merk`, `tipe`, `warna`, `no_rangka`, `no_mesin` — Detail fisik aset.
  - `tahun_pembuatan`, `tgl_perolehan`, `nilai_perolehan` — Akuntansi perolehan aset.
  - `stnk_ada`, `bpkb_ada` (String: 'Ada' / 'Tidak') — Kelengkapan berkas legalitas.
  - `status` (String: 'Tersedia', 'Dipinjam', 'Nonaktif') — Status operasional.
  - `kondisi` (String: 'Baik', 'Rusak Ringan', 'Rusak Berat', 'Hilang', 'Dalam Penelusuran') — Kondisi fisik kendaraan.
  - `opd` (String) & `pemegang` (String) — Riwayat penanggung jawab.
  - `opd_id` (Nullable FK ke `opds.id`, ON DELETE SET NULL)
  - `sub_opd_id` (Nullable FK ke `sub_opds.id`, ON DELETE SET NULL) — Alokasi ke Sub-OPD / KPB.
  - `vehicle_type_id` (Nullable FK ke `vehicle_types.id`, ON DELETE SET NULL)
- **activities:** Log audit sistem (`id`, `user_id` [FK Set Null], `type`, `description`, `old_data` [longText], `new_data` [longText], `created_at`).
- **settings:** Konfigurasi web/CMS (`id`, `key`, `value`, `group`), termasuk dukungan logo ganda:
  - `site_logo`: Logo Kiri (Lambang Daerah Pemerintah Kabupaten Donggala).
  - `site_logo_right`: Logo Kanan (Logo Instansi BPKAD / Khusus).

### 6.2 Tabel Modul SIPAT (Pertanahan)
- **opd (Model `OpdSipat`):** Master data OPD khusus modul pertanahan (`id`, `nama`, `aktif`).
- **aset_tanah:**
  - `id_aset` (PK, BigInt)
  - `kode_aset` (String) — NIBAR resmi atau kode aset usulan.
  - `status_pencatatan` (Enum: `TERCATAT_KIB_A`, `USULAN_BELUM_TERCATAT`) — Pemisah aset resmi KIB A vs usulan/draft.
  - `nama_aset`, `peruntukan` (String)
  - `luas` (Double) — Luas bidang tanah dalam m² (terkunci ke sertifikat fisik jika terbit).
  - `alamat` (Text)
  - `lat`, `lng` (Double) — Titik koordinat GPS.
  - `geojson` (Text / JSON) — Poligon spasial batas bidang tanah.
  - `opd_id` (FK ke `opds.id`), `sub_opd_id` (FK ke `sub_opds.id`), `opd` (String raw name fallback)
  - `kecamatan_id` (FK ke `kecamatan.id`), `desa_id` (FK ke `desa.id`)
  - `dasar_perolehan`, `harga_perolehan`, `tanggal_perolehan`, `keterangan`
- **status_proses:** Master tahapan proses sertifikat BPN (`id_status` [PK, unsignedInt], `nama_status`, `urutan`, `warna`, `kategori` [string multi-kategori legacy/sync]).
- **kategori_proses:** Master pengelompokan kategori proses BPN dinamis (`id` [PK], `kode` [string, unique], `nama` [string], `deskripsi` [text, nullable], `exclude_target` [boolean], `includes_unprocessed` [boolean], `warna` [string], `urutan` [int], `is_system` [boolean], `is_active` [boolean]). Dilengkapi saklar saklar pengecualian target tahunan (`exclude_target`) dan penyertaan aset belum diproses (`includes_unprocessed`).
- **kategori_status_pivot:** Tabel pivot relasi many-to-many antara kategori dinamis dan status BPN (`id`, `kategori_id` [FK ke `kategori_proses.id`], `status_id` [FK ke `status_proses.id_status`]).
- **sipat_target_sertifikat:** Penetapan target pensertifikatan tahunan (`id`, `tahun`, `aset_tanah_id` [FK ke `aset_tanah.id_aset`], `target_jumlah`, `keterangan`, `created_at`, `updated_at`). Relasi OPD diturunkan langsung dari `asetTanah->opdRelation`.
- **proses_aset:** Riwayat tahapan pengurusan sertifikat BPN (`id_proses`, `id_aset`, `status_proses_id`, `id_status`, `tanggal_proses`, `tgl_mulai`, `keterangan`, `dokumen`). Status aktif diambil dari relasi baris terbaru (`latestProses`).
- **surat_skpt:** Dokumen Surat Keterangan Pendaftaran Tanah (`id`, `aset_tanah_id`, `nomor_surat`, `tanggal_surat`, `pemohon_id`, `camat_id`, `kades_id`, `keterangan`).
- **Tabel Legacy Terbackup:** `opd_legacy_backup` dan `opd_mappings_legacy_backup` (pensiun pasca konsolidasi ke `opds`).

### 6.3 Tabel Modul eLABEL & Universal Dynamic Archive Engine
- **Katalog Berkas Fisik Legacy:**
  - `elabel_boxes`: Box penyimpanan fisik berkas BPKB.
  - `elabel_box_years`: Tahun berkas di dalam box BPKB.
  - `elabel_bpkb`: Katalog fisik berkas BPKB (`id`, `box_id`, `plate_number`, `no_bpkb`, `nibar`, `vehicle_type`, `status`, `sipat_opd_id`, `pdf_path`).
  - `elabel_bpkb_deletes`: Riwayat penyerahan/penghapusan BPKB keluar (*soft deleted*) termasuk pelestarian `sipat_opd_id` dan retensi riwayat restore (`restored_at`, `restored_by`, `restore_note`).
  - `elabel_sertifikat_boxes`: Box penyimpanan fisik berkas sertifikat tanah.
  - `elabel_sertifikat_tanah`: Katalog sertifikat tanah resmi (`id`, `no_sertipikat`, `tanggal_sertifikat`, `nibar`, `status_penggunaan`, `spesifikasi`, `luas`, `tanggal_perolehan`, `nilai_perolehan`, `nama_pemilik`, `cara_perolehan`, `alamat`, `lokasi`, `dinas`, `box_id`, `pdf_path`, `sipat_opd_id`). Model `ElabelSertifikat` memiliki relasi kanonikal `asetTanah()` (`belongsTo(AsetTanah::class, 'nibar', 'kode_aset')`) dan relasi `box()`.
  - `elabel_surat_penyerahan_boxes`: Box fisik penyimpanan berkas surat penyerahan.
  - `elabel_surat_penyerahan`: Berita acara penyerahan berkas fisik aset.
  - `elabel_loans`: Riwayat permintaan scan digital ber-watermark (`loan_type = 'scan_digital'`) dan peminjaman fisik BPKB (`loan_type = 'pinjam_fisik'`) lengkap dengan `tanggal_pinjam`, `tanggal_rencana_kembali`, `tanggal_kembali_aktual`, `returned_by`, `return_note`, `ba_pinjam_path`, dan `ba_kembali_path`.
- **Universal Dynamic Archive Engine (e-Arsip Dinamis Multi-Entitas):**
  - `archive_types`: Master jenis & skema form builder arsip dinamis (`id`, `kode`, `nama`, `deskripsi`, `icon`, `warna_badge`, `schema_fields` [JSON], `is_active`).
  - `archive_boxes`: Manajemen box fisik universal (`id`, `archive_type_id`, `nomor_box`, `barcode_code`, `lokasi_rak`, `tahun`, `kapasitas_maksimal`, `keterangan`, `created_by`).
  - `archive_items`: Dokumen berkas arsip dinamis (`id`, `archive_type_id`, `archive_box_id`, `opd_id`, `nomor_dokumen`, `nama_dokumen`, `tahun_dokumen`, `metadata` [JSON], `file_scan_pdf`, `status`, `keterangan`, `input_by`).
  - `archive_attachments`: Berkas lampiran pendukung multi-file (`id`, `archive_item_id`, `field_name`, `file_title`, `file_path`, `file_type`, `file_size`).
  - `archive_loans`: Layanan permohonan peminjaman & scan berkas dinamis (`id`, `archive_item_id`, `user_id`, `opd_id`, `requester_name`, `jenis_layanan`, `tanggal_pinjam`, `tanggal_kembali`, `status_persetujuan`, `keperluan`, `catatan_admin`, `approved_by`, `approved_at`).

---

## 7. ⚙️ Backend Architecture, Services & Aturan Validasi

### 7.1 Lapisan Layanan (*Service Layer*)
Seluruh logika kalkulasi dan query bisnis wajib dienkapsulasi di dalam kelas Service:
- `UnifiedAssetSearchService` (`app/Services/`): Layanan pencarian publik terpadu (*Unified Asset Search*) untuk Landing Page lintas 3 modul (Kendaraan Dinas, Sertifikat Tanah, dan Arsip Dokumen) dengan proteksi data privat (*Public Data Privacy*), deteksi relasi multi-modul, serta kalkulasi statistik live berbasis cache.
- `VehicleService` (`app/Services/`): Kalkulasi statistik dashboard kendaraan, manajemen cache kendaraan, helper penomoran plat nomor, validasi registrasi unik global, dan aturan mutasi kendaraan.
- `VehicleService` (`app/Services/Erandis/VehicleService.php`): Bisnis, format nopol, cache statistik dashboard, dan sinkronisasi data kendaraan dinas.
- `VehicleImportService` (`app/Services/Erandis/VehicleImportService.php`): Eksekusi pemetaan dan impor AI Smart Import Excel.
- `VehicleQueryService` (`app/Services/Erandis/VehicleQueryService.php`): Query builder terpaginasi dan penyaringan kendaraan dinas.
- `ReportService` (`app/Services/Erandis/ReportService.php`): Orkestrasi ringkasan data laporan E-RANDIS (mendukung data riil `vehicles` dan data historis e-BMD `ebmd_vehicles`) serta pemanggilan strategy aktif.
- `ReportGenerationService` (`app/Services/Erandis/ReportGenerationService.php`): Pembuatan berkas ekspor dan PDF laporan kendaraan dinas.
- `ReportDocumentSettingService` (`app/Services/Erandis/ReportDocumentSettingService.php`): Pengaturan dokumen, kop surat, dan penanda tangan laporan kendaraan.
- `SipatService` (`app/Services/Sipat/SipatService.php`): Menyediakan statistik ringkasan pertanahan, agregasi capaian BPN, cache dashboard SIPAT, dan sebaran wilayah kecamatan/OPD.
- `LaporanService` (`app/Services/Sipat/LaporanService.php`): Mesin pengolah laporan pertanahan resmi: resolusi judul 3 baris dinamis (termasuk deteksi spesifik wilayah desa/kelurahan), ekspor Excel 12/13 kolom bersertifikat, penataan lembar pengesahan tanda tangan ganda, serta kueri laporan yang selaras dengan seluruh kombinasi filter pertanahan (`search`/`q`, `opd_id`, `kecamatan_id`, `desa_id`, `kategori_status`, `status[]`, `tanggal_perolehan`, `sort_by`, `sort_order`).
- `AsetTanahService` (`app/Services/Sipat/AsetTanahService.php`):
  - Memiliki method kanonikal `buildAsetQuery(array $filters)` yang digunakan bersama oleh daftar aset terpaginasi (`getPaginatedAset`) dan tombol ekspor data (`AsetTanahController::index`), menjamin hasil ekspor Excel (`.xlsx`) dan Cetak PDF (`.pdf`) 100% presisi dan identik dengan data filter aktif di tabel layar (termasuk filter `desa_id` dan `kecamatan_id`).
  - Kueri Master Aset Tanah diurutkan menggunakan `CASE` SQL agar aset ber-NIBAR resmi selalu di urutan paling atas dan usulan draft (`DRAFT-`, `BELUM-`, null, `-`) di paling bawah.
  - Menggunakan **Eloquent Query Scopes** pada Model `AsetTanah` (`scopeSudahBersertifikat`, `scopeDalamProses`, `scopeBermasalah`, `scopeBelumBersertifikat`, dan `scopeFilterKategoriStatus`) sebagai *Single Source of Truth (SSOT)* filter status pertanahan.
  - Menghubungkan modal detail aset ke arsip `elabel_sertifikat_tanah` via relasi kanonikal `nibar = kode_aset` serta mendeteksi duplikasi nomor sertifikat BPN.
  - Frontend `sipat/aset/index.blade.php` dilengkapi listener interaktif `.btn-export-action` yang menyalin seluruh parameter filter form aktif (`FormData`) secara real-time saat pengguna mengklik tombol unduh/cetak.
- `DynamicArchiveService` (`app/Services/Elabel/DynamicArchiveService.php`): Service layer inti **Universal Dynamic Archive Engine** untuk validasi skema form dinamis, penanganan berkas scan PDF utama & lampiran pendukung, penomoran kode box otomatis (`BOX-{KODE}-{NUM}`), audit trail aktivitas arsip dinamis, serta penyedia data menu otomatis sidebar (`getActiveTypesForSidebar`) dengan sistem caching terversi yang dilindungi `try-catch` dan *graceful database fallback*.
- **Dynamic Archive Observer (`ArchiveTypeObserver`):** Menjamin pembaruan otomatis menu navigasi sidebar & offcanvas mobile (`invalidateSidebarCache`) secara atomik tanpa memicu `Cache::flush()` global saat jenis arsip baru ditambahkan, diubah, atau dihapus. Dokumen arsip (`ArchiveItem`) tidak memicu invalidasi cache sidebar untuk menjaga performa simpan/upload berkas yang tinggi.
- `ElabelSmartBpkbExtractorController`: Modul isolasi pembacaan isi dokumen PDF BPKB otomatis (*Smart PDF Extractor & OCR*) pada rute `/elabel/bpkb-smart-extractor` dengan verifikasi 4 aturan presisi (Pencocokan Nopol 100% Persis, Proteksi Berkas Ganda, dan Dry-Run Audit Preview).
- `UnifiedAiService` (`app/Services/UnifiedAiService.php`): Orkestrasi multi-provider AI (OpenAI-compatible / OpenRouter / 9router & Google Gemini) yang melayani endpoint `/ai/status`, `/ai/ask`, dan `/ai/generate-summary` dengan auto-detection dan fallback.
- `OpenAiService` (`app/Services/OpenAiService.php`): Integrasi protokol OpenAI Chat Completions untuk OpenRouter, 9router, DeepSeek, Groq, OpenAI resmi, dll.
- `GeminiAiService` (`app/Services/GeminiAiService.php`): Integrasi Google Gemini Cloud AI via `GEMINI_API_KEY`.
- `AiContextRetrieverService` (`app/Services/Ai/AiContextRetrieverService.php`): Service RAG *read-only* terisolasi yang mengumpulkan ringkasan statistik faktual (kendaraan, tanah, BPKB, OPD) dan data spesifik berdasarkan prompt pengguna serta posisi halaman aktif, dilengkapi *guardrails* keamanan ketat yang mencegah segala bentuk manipulasi data.
- `Admin\AiSettingController` (`app/Http/Controllers/Admin/AiSettingController.php`): Pengontrol antarmuka manajemen AI khusus Superadmin (`/settings/ai`) dengan proteksi SSRF, masking API Key, dan uji koneksi AJAX real-time.

### 7.2 Arsitektur Modul Laporan E-RANDIS (*Strategy & Registry Pattern*)
Dibangun secara modular dan fleksibel:
- `Erandis\ReportController`: Menangani HTTP request halaman laporan, preview AJAX, ekspor Excel, dan cetak browser.
- `ReportRegistry`: Registry terpusat yang memetakan identifier tipe laporan ke kelas Strategy yang sesuai.
- `ReportStrategy`: Kontrak *interface/abstract* bersama untuk seluruh strategi laporan kendaraan, mendukung `referenceQuery` lintas tenant dan pemilihan model dinamis (`Vehicle` vs `EbmdVehicle`).
- **Kelas Strategi Laporan:** `VehicleStatusReport`, `OpdAssetReport`, `DocumentValidityReport`, dan `DuplicateVehicleReport` (seluruh strategi kini menyertakan kolom `no_mesin` / No. Mesin dan `no_rangka` / No. Rangka pada pratinjau, cetak, PDF, dan Excel).
- `DynamicReportExport`: Kelas induk abstrak ekspor Excel (menyertakan informasi filter dan sumber data pada header).
- `DynamicQueryReportExport` & `DynamicCollectionReportExport`: Subclass pembeda antara streaming kueri hemat memori (`FromQuery`) untuk laporan standar dan ekspor berbasis koleksi (`FromCollection`) untuk laporan dengan pengayaan data.
- `Erandis\ReportDocumentSettingService`: Mengelola relasi konfigurasi dokumen cetak (`report_export_settings`, `report_letterheads`, `report_signatories`) dengan fallback terprogram agar ekspor PDF tidak pernah gagal saat konfigurasi database kosong.

### 7.3 Validasi Kelas Permintaan (*Form Request Validation*)
Penyimpanan dan pembaruan data wajib menggunakan kelas Form Request:
- `Erandis\StoreVehicleRequest` / `Erandis\UpdateVehicleRequest`: Validasi data fisik kendaraan dan isolasi otomatis `opd_id` untuk pengguna ber-role OPD.
- `StoreUserRequest` / `UpdateUserRequest`: Validasi manajemen akun pengguna, role, dan enkripsi password.
- `StoreSuratSkptRequest`: Validasi pembuatan berkas SKPT dengan integritas relasi pejabat (camat, kepala desa, dan pemohon).
- `Erandis\ReportFilterRequest`: Validasi filter laporan kendaraan (sumber data `real`/`ebmd`, status, OPD, tahun) serta mengunci `opd_id` akun OPD agar tidak dapat disusupi via parameter URL.

### 7.4 Konvensi Middleware & Akses Rute (Laravel 12 Standard)
Semua Controller wajib mengimplementasikan interface `HasMiddleware` dengan sintaks statis `middleware()`:
```php
// ✅ BENAR (Laravel 12 Best Practice)
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class ContohController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }
}
```

---

## 8. 📄 Standardisasi Laporan, Dokumen Cetak & Ekspor Resmi

### 8.1 Format 12/13 Kolom Laporan Aset Tanah (SIPAT)
Format tabel laporan pertanahan diselaraskan persis dengan format cetak resmi Pemerintah Kabupaten Donggala:
- **12 Kolom Standar Resmi:**
  1. `NO.`
  2. `Kode Aset / NIBAR`
  3. `Nama Barang` (`nama_aset`)
  4. `Lokasi` (`alamat`)
  5. `Kecamatan` (`wilayahKecamatan.nama` / `kecamatan`)
  6. `Bidang` (`peruntukan`)
  7. `Luas (m²)` (`luas`)
  8. `Nilai (Rp)` (`harga_perolehan`)
  9. `Tanggal Perolehan` (`tanggal_perolehan`)
  10. `Cara Perolehan` (`dasar_perolehan`)
  11. `Status` (`latestProses.statusProses.nama_status`)
  12. `Keterangan` (Murni catatan `$row->keterangan`, dilarang keras fallback ke nama barang).
- **Dukungan Dinamis 13 Kolom (Sub-Kolom `No. Sertifikat`):**
  - Ketika filter `kategori_status === 'sudah_bersertifikat'` aktif, dokumen cetak dan ekspor otomatis berekspansi menjadi 13 kolom dengan menyisipkan sub-kolom `No. Sertifikat` di bawah grup header `Aset Sudah Bersertifikat` persis di antara sub-kolom `Bidang` dan `Luas (m²)`:
    `Bidang` | `No. Sertifikat` | `Luas (m²)` | `Nilai (Rp)`
  - Nomor sertifikat diambil secara efisien melalui eager loading relasi `sertifikatElabel` (`$row->sertifikatElabel?->no_sertipikat ?? '-'`).
- **Implementasi Kanal Output:**
  1. **Tampilan Web (`sipat/laporan/index.blade.php`):** Desain modern 2-kolom (`.report-shell`) yang memisahkan panel filter dinamis dan kartu ringkasan hasil query (Total Bidang, Total Luas m², Total Nilai Rp) di sisi kiri, serta kartu aksi ekspor cepat (Pratinjau PDF, Unduh PDF, Unduh Excel, Cetak Browser, dan Tab Rekapitulasi per OPD) di sisi kanan.
  2. **Cetak / Unduh PDF (`sipat/laporan/print_pdf.blade.php`):** Merender 12 kolom atau 13 kolom dinamis (dengan sub-kolom `No. Sertifikat` `colspan="4"` di grup header dan total baris `colspan="7"`) dengan tata letak A4-Landscape presisi 100%.
  3. **Ekspor Excel (`LaporanService::exportExcel`):** Kolom A s.d. M (13 kolom), KOP A:M, `Kecamatan` (E), sub-kolom `Bidang` (F), `No. Sertifikat` (G), `Luas (m²)` (H), `Nilai (Rp)` (I), merge total `A:G`, dan blok tanda tangan pada kolom `J:M`.
  - Untuk kategori lainnya (Semua/Rekap Umum, Belum Diproses, Dalam Proses, Bermasalah/Sengketa), struktur 12 kolom standar tetap dipertahankan.

### 8.2 Mesin Judul Dinamis 3 Baris & Mode Judul
- **Tata Naskah Resmi 3 Baris (`LaporanService::resolveReportTitleLines`):**
  - **Baris 1:** Kategori / Status Laporan (contoh: `LAPORAN ASET TANAH SUDAH BERSERTIFIKAT`).
  - **Baris 2:** Nama Instansi OPD (contoh: `DINAS PENDIDIKAN DAN KEBUDAYAAN`) atau fallback `PEMERINTAH KABUPATEN DONGGALA` jika memilih seluruh OPD.
  - **Baris 3:** Lokasi Wilayah & Tahun (contoh: `KECAMATAN BANAWA TAHUN 2026` atau `TAHUN 2026`).
  - Format ini mengeliminasi tahun mengambang sendirian (*orphan year*) dan mencegah pembungkusan teks sembarangan.
- **Fleksibilitas 3 Mode Judul:**
  - `auto`: Otomatis digenerate sesuai filter aktif (default).
  - `master`: Memilih dari master judul yang telah tersimpan.
  - `manual`: Mengetik judul kustom bebas.

### 8.3 Format Penanda Tangan Ganda (*Dual Signatories*) & KOP Surat Resmi
- **Pengesahan Berdampingan:** Lembar pengesahan laporan SIPAT menampilkan dua penanda tangan berdampingan:
  - **Sisi Kiri:** Pejabat Pengurus Barang / Bidang Aset (`kop_pejabat1_*`).
  - **Sisi Kanan:** Pengguna Barang / Kepala Badan BPKAD (`kop_pejabat2_*`) dengan titimangsa lokasi (`kop_kota_ttd`) dan tanggal cetak.
- **Sanitasi Format NIP:** Menghapus duplikasi prefiks otomatis menjadi `NIP. [Nomor]`.
- **Ruang Tanda Tangan Lapang:** Menggunakan baris khusus pemisah tanda tangan (`signature-space-row` / `ttd-space-row` setinggi 75px pada CSS PDF) untuk mencegah runtuhnya elemen kosong (*collapsing empty div*) pada mPDF, serta menyisipkan 4 baris berjarak 16pt pada lembar kerja Excel.
- **Resolusi Jalur Logo Fisik:** Logo KOP Pemda dimuat melalui path fisik lokal (`public/storage/kop/...` atau fallback `images/logo.png`), aman saat di-render oleh mPDF maupun disematkan sebagai drawing object pada file Excel.
- **Stabilitas Memori mPDF:** Ekspor PDF dataset penuh (1.190+ baris aset tanah) diperkuat dengan konfigurasi `pcre.backtrack_limit` (15M) dan alokasi memori `1024M` agar terhindar dari galat pemutusan regex backtrack.
- **Master Pengaturan KOP Surat:** Dikelola terpusat di `/master-data/kop-surat` (route name: `master.kop-settings.index`) dengan pratinjau live berdampingan.

### 8.4 Optimasi Ekspor E-RANDIS & Konfigurasi Dokumen Cetak
- **Trigger Ekspor:** `exportExcel()`, `exportPdf()`, dan `printReport()` aktif pada antarmuka laporan kendaraan.
- **Data Guard & Chunking:** Batas guard PDF ditetapkan pada 3.500 baris, menggunakan teknik *table chunking* (100 baris per sub-tabel) guna mencegah batas memori dan PCRE backtrack limit pada mPDF.
- **Kolom Jenis Kendaraan:** Kolom "Jenis Kendaraan" (`jenis`) ditampilkan konsisten di seluruh strategi laporan E-RANDIS (Status, Distribusi OPD, STNK/Dokumen, Duplikasi) pada Pratinjau Web, Cetak Browser, PDF, dan Excel.
- **Integrasi Pengaturan Cetak:** Tabel `report_letterheads` dan `report_signatories` diselaraskan dengan identitas resmi Pemerintah Kabupaten Donggala (BPKAD Banawa). Dikelola melalui rute `/settings/reports` yang terhubung langsung dari menu navigasi E-RANDIS dan Pengaturan Sistem.

### 8.5 Penanganan Safety Dokumen SKPT
- Pada `SuratController@pdfSkpt`, penamaan unduhan menggunakan fallback aman `$skpt->nomor_surat ?? $skpt->id` (mencegah galat runtime PHP `Undefined variable $id`).
- Mengganti seluruh fungsi usang `esc()` pada template SKPT dengan helper standar Laravel `e()`.

---

## 9. 🎨 Design System, Estetika & Standar UI/UX

### 9.1 Skema Warna & Prinsip Estetika Formal
- **Nuansa Formal Instansi:** Memprioritaskan kombinasi **Navy (`#1E40AF`), Putih, dan Slate Gray** yang bersih, berwibawa, dan profesional.
- **Tipografi:** Plus Jakarta Sans untuk keterbacaan teks modern, dipadukan dengan Monospace untuk plat kendaraan, NIBAR, dan kode register.

### 9.2 Sentuhan Vanilla SCSS & Animasi Mikro Premium
Seluruh peningkatan visual kustom diisolasi pada file [`resources/sass/components/_vanilla-touches.scss`](file:///home/arifhyde98/Projek/Aset_terpadu/resources/sass/components/_vanilla-touches.scss):
1. **Elevasi Kartu (`.hover-elevate`):** Kartu statistik dashboard dan widget terangkat secara halus (`translateY(-5px)`) disertai bayangan lembut saat disentuh kursor.
2. **Dropdown Liquid Smooth (`.dropdown-menu`):** Dropdown menu bertransisi meluncur lembut dari atas (`translateY(12px)`) dibarengi efek fade-in.
3. **Efek Sapuan Kilat (`.btn-premium-glow`):** Tombol aksi utama memancarkan animasi kilatan cahaya halus dari kiri ke kanan saat disorot kursor.
4. **Skeleton Shimmer (`.skeleton-shimmer`):** Efek bayangan memuat data (shimmer loader) menggantikan spinner kaku pada proses pencarian AJAX dan kalkulasi data.
5. **Bouncy Liquid Modal (`.modal`):** Dialog modal muncul dengan animasi mengembang elastis (kurva `cubic-bezier(0.34, 1.56, 0.64, 1)` dari `scale(0.96)` ke `scale(1)`).
6. **Glassmorphism Navbar (`#navbar-main`):** Navbar portal utama bertransisi menjadi panel kaca semi-transparan (`backdrop-filter: blur(12px)`) ketika halaman digulir vertikal (`.scrolled`).

### 9.3 Standar Ergonomi Interaksi, Konfirmasi Hapus & Formulir
- **Standardisasi Modal SweetAlert2 Tunggal:**
  - Menghilangkan atribut inline `onsubmit="return confirm(...)"` pada form yang telah memiliki class `.delete-confirm`.
  - Mencegah kemunculan dialog konfirmasi ganda (dialog native browser disusul modal SweetAlert2) sehingga seluruh aksi hapus konsisten menggunakan modal SweetAlert2 tunggal.
- **Eliminasi Auto-Submit Agresif:**
  - Menghapus listener debounce auto-submit reload pada input pencarian teks (`q`) dan judul manual (`manual_title`) pada halaman laporan agar kursor tidak kehilangan fokus (*focus lost*) saat pengguna sedang mengetik. Form disubmit melalui tombol **Enter** atau tombol **Terapkan Filter**.
- **Sticky Table Header Solid:** Header tabel pratinjau diberi warna latar belakang solid (`--bs-tertiary-bg`) sehingga teks data di bawahnya tidak terlihat tembus pandang saat tabel digulir ke bawah.
- **Interaktivitas AJAX Laporan Kendaraan:** Fungsi JS `sortByField(field)` untuk pengurutan kolom tabel AJAX dan `handleTypeChange()` untuk pergantian jenis laporan berjalan mulus tanpa memicu error console peramban.

### 9.4 Optimasi Layout Dashboard & Formulir Proteksi Instansi
- **Proporsi Card Breakdown Dashboard (`resources/views/home.blade.php`):** Rincian metrik pada kartu e-RANDIS, eLABEL, dan Layanan Aktif distandarkan menggunakan tipografi `0.81rem`, utility class `text-nowrap`, serta padding adaptif `p-3 p-xxl-4` guna mencegah pemotongan teks atau pembungkusan baris (*unwanted text wrapping*) pada resolusi layar kerja.
- **Formulir Edit Terproteksi (`resources/views/elabel/sertifikat/edit.blade.php`):** Pilihan dropdown instansi OPD secara visual bertransformasi menjadi field terkunci (*read-only / disabled*) berlabel badge `<i class="bi bi-lock-fill"></i> Mengacu KIB A` serta hidden input ketika dokumen sertifikat terhubung dengan NIBAR aset tanah KIB A.

### 9.5 Arsitektur Navigasi Sidebar & Pengaturan Terpadu (Single-Door Administration)
Untuk menjaga kebersihan antarmuka dan menghindari duplikasi menu di berbagai modul, struktur menu navigasi sidebar (`resources/views/layouts/partials/sidebar.blade.php`) dan mobile drawer (`resources/views/layouts/partials/bottom-nav.blade.php`) disatukan ke dalam arsitektur **Master Data & Pengaturan Terpadu**:
1. **Modul Operasional Aset Murni (Clean Asset Ops):**
   - **SIPAT (Aset Tanah):** Hanya berfokus pada Data Aset Tanah, Tanah Belum Tercatat, Target Pensertifikatan, Peta GIS, Laporan, Cetak SKPT, dan Rekonsiliasi Arsip. Seluruh master data lawas dipindahkan ke Master Data Terpadu.

### 9.6 Refactoring Tabel Manajemen Data OPD / Instansi (`resources/views/opds/index.blade.php`)
Tampilan tabel Manajemen Data OPD / Instansi dioptimalkan agar lebih rapi, compact, dan tidak terlalu melebar tanpa mengubah fungsi, query, route, controller, atau skema data:
1. **Struktur Kolom (6 Kolom Fix):** `NO` | `NAMA INSTANSI / OPD` | `SINGKATAN` | `RINGKASAN ASET` | `AKUN ADMIN` | `AKSI`.
2. **Eliminasi Kolom Alamat di Listing:** Kolom ALAMAT disembunyikan dari tabel utama (tetap aman di DB dan modal edit).
3. **Header Ringkasan Aset:** Header diganti menjadi `Ringkasan Aset` dengan badge icon-only + angka (`📍 10`, `🏢 5`, `🚗 25`, `📁 235`, `🌿 2`) tanpa teks nama aset, serta dilengkapi atribut `title` keterangan aset saat di-hover.
4. **Truncate Akun Admin & Badge Status:** Username/Email admin menggunakan `text-truncate` (max 190px) dengan tooltip full email serta badge status `● AKTIF` di bawahnya.
5. **Kerapian Kolom OPD & Singkatan:** Nama OPD menjadi kolom utama (38% width, max 2 baris line-clamp), Singkatan dibuat fixed badge (`110px`).
6. **Aksi Compact & Safe Delete Dropdown:** Tombol Edit utama dipertahankan di luar, sedangkan aksi sekunder (`Jadikan Sub-OPD` & `Hapus OPD`) dikelompokkan dalam dropdown `⋮` untuk mencegah salah klik tombol hapus.
7. **Multi-Select Checkbox Integration:** Checkbox seleksi massal diintegrasikan secara menyatu pada header & cell `NO` tanpa menambah lebar kolom secara tak perlu.

### 9.7 Sistem Pengaturan Template Admin Layout Swappable (`/settings/admin-template`)
Diimplementasikan arsitektur *Admin Template Switcher* yang memungkinkan pengguna memilih 4 jenis variasi layout antarmuka visual yang berbeda tanpa mengubah kode modul:
1. **Classic Navy (Default):** Layout standar institusional dengan sidebar vertikal navy.
2. **Executive Dark:** Theme sidebar slate dark (`#0f172a`) dengan aksen cyan & emerald.
3. **Horizontal Floating Topbar:** Tanpa sidebar kiri, memberikan 100% lebar desktop untuk data tabel.
4. **Glassmorphism Futuristic:** Sidebar efek kaca transparan (*backdrop blur*) dengan gradien indigo-purple.
- Preferensi disimpan di kolom `users.admin_template`, `session('admin_template')`, dan `localStorage` (mencegah *flicker* peramban). Ditrigger melalui tombol modal navbar `<i class="bi bi-layout-text-window-reverse"></i>`.
   - **Bangunan (KIB C):** Berfokus pada Data Bangunan, Peta GIS Bangunan (dengan 4 basemap layer, loading overlay, empty state, auto-apply filter, floating stats, dark mode popup, dan tooltip marker), dan Laporan KIB C.
   - **E-RANDIS (Kendaraan Dinas):** Berfokus pada Data Kendaraan Dinas, Laporan Kendaraan, dan Rekonsiliasi BPKB.
   - **eLABEL (Arsip & Box):** Berfokus pada Dokumen BPKB, Sertifikat Tanah, Surat Penyerahan, Kategori Arsip Dinamis, dan Layanan Peminjaman.
2. **Master Data Terpadu (`/opds`, `/sub-opds`, `/master-data/wilayah`, `/status-proses`, `/vehicle-types`, `/master-data/import`, `/elabel/dynamic/types`):**
   - Menjadi satu-satunya pintu pengelolaan referensi sistem tingkat kabupaten:
     - **Instansi & Unit Kerja:** Master OPD Terpadu (`opds`) dan Sub-OPD / KPB (`sub_opds`).
     - **Wilayah Administratif:** Kecamatan, Desa, Pejabat Camat & Kades (`master-data/wilayah`).
     - **Klasifikasi & Jenis:** Status Proses Sertifikat, Jenis Kendaraan Dinas, dan Kategori Form Arsip Dinamis.
     - **Integrasi Data:** Import Data SIPAT.
   - Diproteksi secara ketat menggunakan middleware dan `@if(auth()->check() && in_array(auth()->user()->role->value, ['superadmin', 'admin']))` sehingga pengguna tingkat OPD/KPB tidak terganggu oleh opsi administratif.
3. **Pengaturan Sistem (Global Administration):**
   - Dikhususkan bagi **Superadmin** untuk manajemen pengguna (`/users`), konfigurasi identitas/logo aplikasi (`/settings`), konfigurasi mesin AI Assistant & Gateway (`/settings/ai`), format cetak & KOP surat (`/settings/reports` & `/master-data/kop-surat`), backup/restore database (`/settings/backups`), dan log aktivitas terpadu (`/activities`).

---

## 10. 📦 Peta Fitur Penuh (Full Feature Stack)

### 10.1 Modul E-RANDIS (Manajemen Kendaraan Dinas)
- **Pencarian Publik Landing Page (`/` dan `/vehicle-search`):** Antarmuka pencarian kendaraan dinas bagi masyarakat dengan auto-formatting plat nomor via `VehicleService::formatPlateNumber()`.
- **Sub-Modul Kendaraan Pinjam Pakai (`/vehicles/pinjam-pakai`):** Pendataan Naskah Perjanjian Pinjam Pakai (NPPP / BAST) kendaraan dinas untuk Instansi Vertikal (Kejaksaan, Polres, KPU, Bawaslu, Kodim, dll.) maupun antar OPD sesuai Permendagri No. 19/2016 jo. Permendagri 7/2024 & Permendagri 47/2021. Dilengkapi kalkulasi otomatis sisa hari, notifikasi jatuh tempo (≤30 hari), pengunggahan PDF BAST, fitur pengembalian aset 1-klik, dan **AI Smart Semantic Import Excel** (`/vehicles/pinjam-pakai/import`).
- **Komponen Searchable Dropdown Terpadu (TomSelect):** Seluruh elemen `<select>` pada modul kendaraan eRANDIS (`/vehicles`, `/vehicles/create`, `/vehicles/edit`, `/vehicles/pinjam-pakai`, dll.) telah diredesain menggunakan **TomSelect** (`searchable-select`). Dilengkapi dukungan pencarian real-time, kompatibilitas mode terang/gelap, sinkronisasi otomatis pada modal Bootstrap (`shown.bs.modal`), penanganan event `change` native secara aman, serta helper JavaScript terpusat (`window.initSearchableSelects`, `window.setSearchableSelectValue`, `window.syncSearchableSelectOptions`).
- **AI Smart Import Excel (`/vehicles/import`):** Impor kendaraan massal dengan analisis header semantik otomatis, pemilihan sheet pertama yang valid, visualisasi sampel 3 baris pratinjau, dan eksekusi berbasis `import_token` yang aman.
- **Diagnosis & Resolusi Duplikasi Kendaraan & OPD:** Algoritma deteksi duplikasi komprehensif pada Data Real maupun Data e-BMD (suffix impor `(2)`, plat nomor identik, nomor rangka identik, dan nomor mesin identik) dilengkapi aksi penggabungan data (merge) tanpa kehilangan kolom penting serta konsolidasi OPD terintegrasi.
- **Rekonsiliasi BPKB Kendaraan (`/vehicles/rekon-bpkb`):** Fitur verifikasi silang kepemilikan berkas fisik BPKB di eLABEL dengan data inventaris fisik kendaraan di E-RANDIS.
- **Rekonsiliasi Kendaraan 3-Arah Terpadu (`/settings/rekon-kendaraan`):** Fitur rekonsiliasi segitiga (3-Way Reconciliation) antara master e-BMD (KIB B), unit Real Fisik (eRANDIS), dan dokumen arsip BPKB (e-Label). Dilengkapi pipa pembersihan & normalisasi karakter khusus (`*`, `-`, `.`, `/`, spasi), pencocokan bertingkat (No. Rangka, No. Mesin, No. Polisi), matriks klasifikasi (Triple Match, Dual Match, Discrepancy, Unmatched), ekspor CSV/Excel berstandar UTF-8 BOM, serta inisialisasi NIBAR individual maupun batch secara transaksional (`DB::transaction`).
- **Sanitasi Identifier Kendaraan (`/vehicles/sanitize-identifiers` & `/vehicles/sanitize-swapped-identifiers`):** Pembersihan massal karakter khusus nomor rangka & mesin (kapitalisasi standar) serta perbaikan posisi nomor mesin/rangka yang tertukar, mendukung isolasi target tabel (`real` maupun `ebmd`).
- **Laporan Komprehensif Kendaraan (`/reports`):** Laporan status kendaraan, sebaran per OPD, validitas STNK/dokumen, dan analisis duplikasi dengan ekspor Excel, PDF mPDF (chunked), dan pengaturan kop/penanda tangan dinamis.

### 10.2 Modul SIPAT (Administrasi Pertanahan)
- **Katalog Aset Tanah (`/sipat/aset`):**
  - Pendataan aset tanah KIB A Pemkab Donggala, luas, peruntukan, dasar perolehan, koordinat GPS, dan batas bidang.
  - **Filter Kategori Aset Presisi:** Menyaring status pertanahan dengan sinkronisasi presisi (opsi *Belum Bersertifikat* / `belum_diproses` selaras 100% dengan metrik Dashboard Utama: Total - Bersertifikat - Kendala - Target = tepat 669 bidang).
  - **Filter Status BPN Multi-Select Dinamis:** Checkbox status proses menyesuaikan secara dinamis dengan Kategori Aset yang sedang aktif dan otomatis reset jika kategori berganti. Dilengkapi isolasi lapisan z-index (`.filter-card-container` dengan `z-index: 25` dan `.dropdown-menu` `z-index: 1050`) untuk memastikan menu centang status mengapung sempurna di atas kartu tabel tanpa terpotong (*clipped*) oleh *stacking context* template *backdrop-filter*.
  - **Session Filter Persistence (User-Scoped, 15-Min TTL):** Filter aktif tersimpan per User ID dengan batas kedaluwarsa 15 menit, dibersihkan otomatis saat logout.
  - **Ekspor & Impor 2 Tab:** Ekspor Excel & PDF sesuai filter aktif, serta modal impor 2 tab (Unggah Aset Baru & Pembaruan Status BPN Massal).
- **Target Pensertifikatan & Pemetaan Spasial GIS (`/sipat/target-pensertifikatan`):**
  - Pengelolaan KPI target pensertifikatan tanah tahunan.
  - **5 Kotak Metrik Ringkasan:** Total Target Bidang, Belum Diproses, Sedang Proses, Realisasi (Tercapai), dan Capaian Target Pemda (%).
  - **Ekspor Kinerja Target:** Ekspor Excel berlabel resmi (`/sipat/target-pensertifikatan/export-excel`) dan unduh dokumen PDF formal (`/sipat/target-pensertifikatan/export-pdf`).
  - Peta spasial GIS interaktif (Leaflet.js & Shapefile/GeoJSON) untuk visualisasi poligon bidang tanah target.
- **Tanah Belum / Tak Tercatat (`/sipat/tanah-tak-tercatat`):**
  - Pengelolaan khusus bidang tanah yang belum masuk KIB A atau belum memiliki NIBAR definitif (`DRAFT-YYYYMMDD-XXXX`).
  - **Dashboard Breakdown:** Pemisahan jelas antara Tanah Keseluruhan (1.189 bidang), Tercatat KIB A (1.188 bidang), dan Belum Tercatat (1 bidang).
  - Promosi usulan menjadi NIBAR resmi khusus Superadmin/Admin.
- **Rekonsiliasi Sertifikat Tanah SIPAT ↔ eLABEL (`/sipat/rekonsiliasi`):** Fitur audit silang untuk mencocokkan aset tanah bersertifikat di SIPAT dengan fisik sertifikat resmi yang telah diarsipkan di eLABEL.
- **Progres Pengurusan Sertifikat BPN:** Pencatatan tahapan pengurusan sertifikat tanah (Pendaftaran, Pengukuran, PBT, Surat Keputusan, hingga Terbit Sertifikat) dengan histori lengkap.
- **Modul Surat Tanah (SKPT & Batas):** Pembuatan Surat Keterangan Pendaftaran Tanah resmi dengan ekspor PDF mPDF, Word (.docx), dan cetak langsung.
- **Peta Aset Tanah Spasial (`/sipat/peta`):** Visualisasi marker dan batas poligon seluruh sebaran aset tanah daerah.
  - **Rendering Engine (`renderMapFeatures`):** Fungsi inti yang merender data spasial sebagai poligon GeoJSON (zoom ≥15) atau circle marker (zoom <15) dengan adaptive zoom switching otomatis.
  - **Filter Interaktif Real-time:** Filter OPD Pengelola dan Status BPN langsung merender ulang peta tanpa reload, dengan counter bidang terfilter.
  - **Drawer Detail Aset Slide-over:** Panel geser kanan (desktop) / bottom sheet (mobile) menampilkan NIBAR, status, luas dokumen vs spasial, OPD, alamat, koordinat, dan info kecamatan dinamis.
  - **Navigasi Rute GPS (OpenRouteService):** Rute real-time dari lokasi pengguna ke aset dengan estimasi jarak/waktu untuk 3 moda transportasi (Mobil, Sepeda, Jalan Kaki).
  - **Alat Ukur Spasial (Turf.js):** Pengukuran jarak garis dan luas area interaktif langsung di peta dengan feedback toast notification.
  - **Impor Massal Poligon GIS:** Upload SHP (.zip) atau GeoJSON dengan field mapper otomatis dan preview pencocokan NIBAR sebelum simpan.
  - **Ekspor GeoJSON:** Unduh seluruh data poligon bidang tanah dalam format GeoJSON FeatureCollection.
  - **Label Aset Permanen:** Toggle tampilan label nama aset di peta.
  - **4 Basemap Layer:** Google Hybrid Satellite, OpenStreetMap, Esri Topographic, CartoDB Dark Mode.
  - **Mobile Responsive:** FAB floating buttons, drawer bottom sheet, dan adaptive UI untuk perangkat mobile.
- **Rekapitulasi Pensertifikatan Aset Tanah per OPD (`/sipat/laporan/rekap-opd`):** Halaman dan dokumen rekapitulasi progres pensertifikatan seluruh instansi OPD Pemkab Donggala dengan ekspor Excel, unduh PDF A4-L, dan cetak browser.
- **Master Wilayah & Status Proses Dinamis:**
  - Master Kecamatan & Desa Kabupaten Donggala terhubung langsung ke sebaran aset tanah (`/master-data/wilayah`).
  - Master Status Proses BPN & Kategori Dinamis (`/master-data/status-proses`): Antarmuka modern Enterprise Grade dengan *Segmented Control Tabs*, sinkronisasi URL state (`?tab=kategori`), tombol aksi ergonomis sentuh (36px+), chip penanda pengecualian target tahunan (`Ex-Target`), proteksi gembok visual kategori bawaan sistem (`is_system`), serta modal interaktif form multi-kategori berbasis *2-column grid cards*.
  - Master KOP Surat & Pejabat Penanda Tangan Pemda (`/master-data/kop-surat`).
- **Visualisasi Dashboard & Landing Page:**
  - Widget distribusi aset Top 5 OPD dengan doughnut chart representasi 100% di dashboard SIPAT.
  - Tabel sebaran lengkap 54 OPD dan 16 Kecamatan dengan pencarian cepat (*live search*).
  - Integrasi 2 Donut Chart berdampingan di Landing Page (`/`) dengan modal interaktif full-featured (`#modalSebaranOpdLanding` dan `#modalSebaranKecamatanLanding`).

### 10.3 Modul eLABEL (Pengarsipan & Universal Dynamic Archive)
- **[Data awal BMD untuk Arsip Bidang](docs/elabel/seeder-bmd.md)**. `ArchiveBmdSeeder` menargetkan Unit 1 (`BPKAD-BIDANG-ASET`). Pratinjau menjadi mode bawaan. Pemasangan eksplisit membuat jenis dengan versi pertama melalui `ArchiveTypeVersionService` serta templat dengan kode tetap melalui parameter opsional `initialCode` di `ArchiveDossierTemplateService::create`. Kedua layanan mencatat audit aktor dalam transaksi yang sama. Seeder umum dan pembuatan templat lewat web tetap seperti semula.
- **Katalog & Box Berkas Fisik BPKB:**
  - Pengarsipan fisik dokumen BPKB Kendaraan ke dalam box arsip berlabel barcode.
  - Paginasi dinamis dan optimasi performa query (eager loading `box`, `inputUser`, `opdSipat`, kontrol `per_page`: 15, 25, 50, 100, Semua, serta pagination bar mirip modul SIPAT) pada rute `/elabel/bpkb`.
  - **Sistem Filter Toolbar Lengkap & Terpadu:**
    - **Filter Status Scan PDF:** Penyaringan data BPKB yang **Belum Ada Scan PDF** (`pdf_status=no_pdf`) dan **Sudah Ada Scan PDF** (`pdf_status=has_pdf`). Membantu petugas arsip BPKAD mengidentifikasi dokumen fisik yang belum didigitalisasi.
    - **Filter Box Fisik:** Penyaringan arsip berdasarkan box penyimpanan (`box_id`).
    - **Filter Tahun:** Penyaringan dokumen BPKB berdasarkan tahun penerbitan/pengadaan (`year`).
    - **Filter OPD / Instansi:** Penyaringan kendaraan berdasarkan unit kerja penanggung jawab (`opd_id`).
    - **Filter Status Fisik:** Penyaringan ketersediaan arsip (*Tersedia*, *Dipinjam*).
    - **Filter Status NIBAR:** Penyaringan berkas berdasarkan kelengkapan kode aset daerah (*Ada NIBAR* / *Tanpa NIBAR*).
    - **Chip Indikator Filter Aktif:** Menyajikan ringkasan parameter yang sedang aktif dengan tombol hapus filter cepat.
    - **Ekspor Excel Terfilter Sinkron:** Tombol *Export Excel* otomatis membawa seluruh parameter filter yang aktif (sehingga jika filter *Belum Ada PDF* aktif, file Excel yang terunduh khusus berisi daftar BPKB yang belum di-scan) serta menyertakan kolom OPD dan Status Scan PDF.
    - **Filter Lanjutan Kolapsibel & Bersih:** Baris kedua filter (Tahun, OPD, Status Fisik, NIBAR, Per Page) dikemas dalam panel kolapsibel (`#advancedFilters`) dengan tombol toggle `bi-sliders` dan otomatis terbuka (`show`) jika terdapat filter lanjutan yang sedang aktif, menjaga tampilan tetap ringkas dan tidak membebani ruang vertikal.
    - **Optimasi UI Tabel & Form:** Kolom *Pemegang / Dinas* dilengkapi batas lebar aman (`max-width: 220px;`) dan elipsis (*text-truncate*) berserta tooltip judul (*hover tooltip*); kolom *Aksi* diproteksi `white-space: nowrap;` mencegah tombol bergeser bertingkat; serta form *Create* & *Edit* BPKB dilengkapi kapitalisasi otomatis plat nomor (`text-transform: uppercase` + inline sanitizer) dan dropdown OPD terintegrasi searchable select (*TomSelect*).
    - **Modal Detail & Edit Terintegrasi (Single Reusable Modal):** Fitur lihat detail data dan ubah data BPKB di halaman katalog BPKB (`/elabel/bpkb`) kini dikemas dalam bentuk modal interaktif in-page (`#modalDetailBpkb` dan `#modalEditBpkb`) tanpa meninggalkan halaman atau mereset filter/posisi tabel. Menggunakan arsitektur *single reusable modal* dengan pengikatan dataset ringan (`data-bpkb`) pada baris tabel (zero latency), mendukung pembukaan detail via klik plat nomor, transisi instan dari modal detail ke modal edit, integrasi TomSelect OPD dan pratinjau scan PDF, serta menjaga logika controller backend (`update()`) dan validasi `UpdateElabelBpkbRequest` tetap utuh 100%.
    - **Peningkatan UX Pencarian Terpadu:** Bilah pencarian katalog BPKB dilengkapi tombol bersihkan kata kunci instan (`[x]` `#btnClearSearch`) yang otomatis memulihkan katalog dalam 1 klik, *keyboard shortcut* cepat (`/` dan `Ctrl+K` / `Cmd+K`) untuk fokus instan, tombol `Escape` untuk membatalkan pencarian, *keyword highlighting* teks kuning (`<mark>`) pada seluruh data baris tabel yang cocok dengan kata kunci pencarian, indikator spinner saat proses submit, serta *empty state* informatif yang menyediakan tombol langsung "Reset Pencarian".
    - **Fitur Hapus File Scan BPKB (Salah Upload / Koreksi Dokumen):** Tersedia tombol khusus untuk menghapus berkas scan fisik BPKB secara aman jika salah upload:
      - Di Modal Edit (`#btnDeletePdfInEdit`) dan checkbox `delete_pdf` pada form edit mandiri (`edit.blade.php`).
      - Di Modal Detail (`#detailPdfDeleteBtn`) dan halaman detail (`show.blade.php`).
      - Di Modal Review OCR Staging (`#btnRejectAndDeleteOcrPdf`) dengan opsi "Salah Upload & Hapus File Scan" yang membatalkan rekomendasi AI sekaligus menghapus berkas fisik yang salah diunggah dalam 1 klik.
      - Didukung endpoint khusus `POST /elabel/bpkb/{id}/delete-pdf` (`elabel.bpkb.delete-pdf`) yang membersihkan file dari disk lokal/publik, mengosongkan `pdf_path`, membatalkan status pending staging OCR, dan mencatat riwayat audit log.
    - **Log Aktivitas Null-Safe (Pencarian Anti Error 500):** Penanganan timestamp `created_at` pada `ActivityController` dan view `activities/index.blade.php` telah diamankan secara *null-safe* menggunakan fallback Carbon, mencegah fatal error (`Call to a member function translatedFormat() on null`) saat pencarian mencocokkan log lama atau log dengan timestamp kosong.
  - Tabel utama menyajikan kolom identifikasi lengkap kendaraan: Nomor Polisi / Tahun, Identitas Dokumen (BPKB/NIBAR), Nomor Mesin & Nomor Rangka (font monospace), Spesifikasi (Merk/Tipe/Warna), Pemegang/Dinas, Box Fisik, Status, dan Aksi.
  - Fitur pemecahan (*split*) dan penggabungan (*merge*) box arsip.
  - Cetak label stiker barcode box fisik (`/elabel/boxes/{id}/label`).
- **Katalog BPKB Keluar / Soft-Deleted (`/elabel/bpkb-deleted`):**
  - Pencatatan dokumen BPKB yang keluar/dihapus permanen (`Penjualan`, `Dihibahkan`, `Kendaraan hilang`, `Kendaraan tidak ditemukan`, `Lainnya` — opsi `Di pinjam` telah ditutup dan diarahkan penuh ke `/elabel/peminjaman`) dengan transaksi DB (`DB::transaction`), pelestarian `sipat_opd_id`, proteksi terhadap BPKB yang sedang berstatus `Dipinjam` atau terikat FK `elabel_loans`, upload dokumen pendukung (`pdf/jpg/png`, max 5MB), halaman detail (`/elabel/bpkb-deleted/{id}`), filter status (`Aktif Keluar` / `Riwayat Sudah Dikembalikan` / `Semua`), export Excel terfilter, dan fitur pemulihan (*restore*) yang mengembalikan file PDF ke `elabel/bpkb/`, memvalidasi keberadaan `box_id`, serta mengarsipkan jejak restore (`restored_at`, `restored_by`, `restore_note`) tanpa menghapus riwayat audit.
- **Smart BPKB PDF Extractor & OCR (`/elabel/bpkb-smart-extractor`):**
  - Ekstraksi otomatis isi dokumen PDF BPKB dengan pencocokan nopol 100% persis dan proteksi berkas ganda.
  - Pratinjau PDF tab baru dan verifikasi hasil sebelum disimpan.
- **Sertifikat Tanah Fisik & Box (`/elabel/sertifikat`, `/elabel/sertifikat-boxes`):**
  - Penyimpanan fisik sertifikat tanah, penataan box fisik khusus sertifikat, operasi split/merge box, dan impor Excel.
  - Sinkronisasi otomatis dua arah untuk luas fisik tanah dan instansi kepemilikan OPD dengan modul SIPAT (dilengkapi command audit terminal `php artisan sipat:sync-opd-sertifikat {--dry-run}`).
  - Proteksi form edit sertifikat dengan penguncian dropdown OPD otomatis dan badge `Mengacu KIB A` untuk berkas yang terhubung dengan NIBAR aset tanah KIB A.
  - **Integritas Penataan Box Berbasis Kecamatan:** Tombol pendaftaran eLabel dari SIPAT (`modal.blade.php`) dan controller input (`ElabelSertifikatController@create`) terhubung kanonikal dengan nama kecamatan resmi (`wilayahKecamatan->nama`). Method `resolveSertifikatBoxId` memprioritaskan box eksisting kecamatan (<40 berkas/box), mendukung penataan multi-kecamatan per box (misal *Labuan, Tanantovea*), mewariskan lokasi multi-kecamatan induk saat membuat box lanjutan (misal `ST-06 (2)`), serta mengeliminasi fallback acak ke `ST-01`. Wilayah serumpun Sindue Bersaudara disatukan di Box `ST-04 (2)` (*Sindue, Sindue Tobata, Sindue Tombusabora*) dan box lanjutan Sirenja/Dampelas diselaraskan di Box `ST-02 (3)` (*Dampelas, Sirenja*).
- **Ringkasan Footer Statistik Berkas (BPKB & Sertifikat Tanah):**
  - Penyajian indikator statistik ringkas di bagian bawah footer tabel katalog BPKB (`/elabel/bpkb`) dan Sertifikat Tanah (`/elabel/sertifikat`) yang menampilkan statistik realtime total berkas terdaftar, jumlah berkas yang memiliki NIBAR (Kode Aset), serta jumlah berkas yang telah memiliki lampiran digital (file PDF/scan) beserta persentasenya.
- **Surat Penyerahan & Box Penyerahan (`/elabel/surat-penyerahan`, `/elabel/surat-penyerahan-boxes`):**
  - Administrasi berita acara penyerahan fisik berkas aset dan penataan box fisik surat penyerahan.
- **Alur Peminjaman Fisik & Request Scan BPKB (`/elabel/peminjaman`):**
  - Mendukung 2 jenis layanan dalam satu antarmuka terfilter (`scan_digital` dan `pinjam_fisik`).
  - `scan_digital`: Permintaan scan PDF BPKB dengan watermark otomatis Ghostscript (status `Menunggu` → `Disetujui` / `Ditolak`, status BPKB tetap `Tersedia`).
  - `pinjam_fisik`: Peminjaman fisik BPKB dengan pelacakan `tanggal_pinjam`, `tanggal_rencana_kembali`, indikator keterlambatan (*overdue*), unggah tanda terima serah terima (`ba_pinjam_path`) & pengembalian (`ba_kembali_path`), perubahan otomatis `elabel_bpkb.status` (`Tersedia` → `Dipinjam` → `Tersedia`), tombol pintas **Pinjamkan Fisik** langsung dari Katalog BPKB (`#modalPinjamFisikBpkb`), dan proses pengembalian via `/elabel/peminjaman/{id}/return`. Dilengkapi perintah migrasi data lama idempotent `php artisan elabel:migrate-borrowed-bpkb {--dry-run}` (`MigrateLegacyBorrowedBpkbCommand`) untuk menyalin data BPKB Keluar beralasan `Di pinjam` ke modul peminjaman fisik. Spesifikasi lengkap terdokumentasi di `resources/features/peminjaman-dan-bpkb-keluar/requirements.md`.
- **Universal Dynamic Archive Engine (e-Arsip Dinamis):**
  - **Visual Form Builder (`/elabel/dynamic/types`):** Pembuatan master jenis arsip kustom berbasis schema JSON (mendukung input teks, angka, tanggal, dropdown, checkbox, dan lampiran).
  - **Manajemen Box Universal (`/elabel/dynamic/boxes`):** Penataan box fisik dengan penomoran otomatis (`BOX-{KODE}-{NUM}`), barcode, rak, dan tahun.
  - **Katalog Berkas Dinamis (`/elabel/dynamic/items`):** Pengarsipan dokumen dinamis multi-lampiran dengan pencarian metadata JSON dan viewer PDF terintegrasi.
  - **Layanan Peminjaman Dokumen (`/elabel/dynamic/loans`):** Alur permohonan pinjam berkas fisik atau request scan dokumen oleh operator OPD dengan persetujuan admin.
  - **Menu & Submenu Sidebar Otomatis (Grup Mandiri per Kategori):** Setiap kategori arsip dinamis aktif otomatis dibuatkan grup menu collapsible mandiri (seperti halnya Dokumen BPKB dan Sertifikat Tanah) lengkap dengan icon kustom, warna tema, submenu Katalog Dokumen (`/elabel/dynamic/items?type_id={id}`), dan submenu Box Arsip (`/elabel/dynamic/boxes?type_id={id}`). Sedangkan menu **ARSIP DINAMIS** difokuskan khusus untuk pengaturan sistem (*Master Kategori & Form*, *Semua Berkas*, *Manajemen Box*, dan *Layanan Peminjaman*) dan diproteksi ketat hanya dapat diakses oleh role **Superadmin** (baik pada visibilitas menu sidebar & mobile bottom-nav maupun pembatasan controller middleware `role:superadmin`).
  - **Antarmuka Terkontekstualisasi & Modal Input Terintegrasi:** Saat pengguna mengakses menu kategori spesifik (contoh: *SK Penghapusan* via `type_id={id}`), seluruh elemen antarmuka otomatis menyesuaikan diri: judul halaman, breadcrumb, toolbar (`Input {kode} Baru` & `Box {kode}`), pencarian & filter dengan hidden `type_id`, tombol reset yang mempertahankan kategori aktif, serta kolom tabel "Kategori" yang otomatis disembunyikan. Penambahan data berkas ([`#createItemModal`](file:///home/arifhyde98/Projek/Aset_terpadu/resources/views/elabel/dynamic/items/index.blade.php)) dan box fisik ([`#createBoxModal`](file:///home/arifhyde98/Projek/Aset_terpadu/resources/views/elabel/dynamic/boxes/index.blade.php)) keduanya menggunakan **Modal Popup** responsif langsung di halaman katalog, konsisten dengan standar modul Kendaraan dan Aset Tanah.
- **Struktur Modular Form Request (`app/Http/Requests/Elabel/`):**
  - Seluruh validasi request eLABEL telah dipindahkan ke subdirektori modular `App\Http\Requests\Elabel` (`StoreElabelBpkbRequest`, `UpdateElabelBpkbRequest`, `StoreElabelSertifikatRequest`, `UpdateElabelSertifikatRequest`, `StoreElabelSuratPenyerahanRequest`, `UpdateElabelSuratPenyerahanRequest`).

### 10.4 Modul Administrasi, Asisten AI & Manajemen Pengguna
- **Asisten Pintar AI (Google Gemini Cloud AI Integration):**
  - Floating Widget interaktif (`resources/views/layouts/partials/ai-floating-widget.blade.php`) di seluruh antarmuka internal aplikasi.
  - Konsultasi dan Q&A seputar regulasi BMD, panduan fitur, serta ringkasan data aset via endpoint `/ai/ask` dan `/ai/generate-summary` yang ditenagai oleh `GeminiAiService` (model Google Gemini 1.5 Flash).
- **Manajemen Akun Terpadu (`/users`):** Pengelolaan seluruh akun pengguna (Superadmin, Admin, Admin OPD).
- **Detail Kredensial Interaktif:** Tombol ikon mata (`bi bi-eye`) pada tabel pengguna untuk membuka modal kredensial akun.
- **Lihat / Sembunyikan Kata Sandi:** Toggle password (`bi-eye` / `bi-eye-slash`) untuk membaca kata sandi pengguna secara aman via dekripsi AES-256.
- **Salin Kredensial Cepat:** Tombol 1-klik untuk menyalin Email dan Password ke clipboard guna mempermudah pendistribusian akun ke admin OPD.
- **Reset Password Otomatis:** Pembuatan password acak berformat `DGL-XXXX` dengan sinkronisasi langsung ke database terenkripsi dan konfirmasi notifikasi SweetAlert2.

### 10.5 Portal Terpadu & Unified Asset Search
- **Landing Page Publik (`/`):** Portal pencarian terpadu publik untuk memeriksa keberadaan kendaraan dinas, sertifikat tanah, dan dokumen arsip daerah.
- **Proteksi Privasi Publik:** Informasi sensitif disaring otomatis sehingga data yang tampil ke publik aman dan sesuai ketentuan keterbukaan informasi.
- **Statistik Terpadu:** Endpoint JSON statistik live (`/api/public/stats`) berbasis cache yang menyajikan capaian aset tanah, kendaraan, dan arsip secara terpadu.

---

## 11. 🗺️ Peta Rute Aplikasi (Route Map)

| Modul | Metode | URI | Controller@Method | Akses | Keterangan |
|---|---|---|---|---|---|
| **Terpadu** | GET | `/` | `LandingPageController@index` | Publik | Portal Terpadu Landing Page & Unified Asset Search |
| **Terpadu** | GET | `/search/vehicles` | `LandingPageController@searchVehicles` | Publik | Endpoint AJAX Pencarian Publik Kendaraan |
| **Terpadu** | GET | `/search/land` | `LandingPageController@searchLand` | Publik | Endpoint AJAX Pencarian Publik Sertifikat Tanah |
| **Terpadu** | GET | `/search/archives` | `LandingPageController@searchArchives` | Publik | Endpoint AJAX Pencarian Publik Arsip Aset |
| **Terpadu** | GET | `/api/public/stats` | `LandingPageController@getStats` | Publik | Endpoint JSON Statistik Ringkasan Portal |
| **Terpadu** | GET | `/vehicle-search` | `LandingPageController@searchVehicles` | Publik | Alias kompatibilitas pencarian kendaraan |
| **AI** | GET | `/ai/status` | `AiAssistantController@status` | Auth | Cek status ketersediaan Google Gemini AI |
| **AI** | POST | `/ai/ask` | `AiAssistantController@ask` | Auth | Tanya-jawab asistensi data aset cerdas AI |
| **AI** | POST | `/ai/generate-summary` | `AiAssistantController@generateSummary` | Auth | Generate ringkasan cerdas data aset |
| **System** | GET | `/api/health-check` | `HealthCheckController@check` | Publik | Endpoint monitoring status & koneksi aplikasi |
| **E-RANDIS** | Resource | `/vehicles` | `Erandis\VehicleController` | Auth | CRUD Kendaraan Dinas |
| **E-RANDIS** | POST | `/vehicles/import` | `Erandis\VehicleController@import` | Auth | Eksekusi AI Smart Import Excel |
| **E-RANDIS** | GET | `/vehicles/export` | `Erandis\VehicleController@export` | Auth | Ekspor data inventaris kendaraan ke Excel |
| **E-RANDIS** | GET | `/vehicles/rekon-bpkb` | `Erandis\VehicleController@rekonBpkb` | Auth | Halaman Rekonsiliasi BPKB E-RANDIS vs eLABEL |
| **E-RANDIS** | GET | `/vehicles/check-duplicates` | `Erandis\VehicleController@checkDuplicates` | Auth | Deteksi duplikasi data kendaraan dinas |
| **E-RANDIS** | POST | `/vehicles/resolve-duplicate-vehicle` | `Erandis\VehicleController@resolveDuplicateVehicle` | Auth | Resolusi / merge plat nomor kendaraan ganda |
| **E-RANDIS** | POST | `/vehicles/resolve-duplicate-opd` | `Erandis\VehicleController@resolveDuplicateOpd` | Auth | Resolusi duplikasi instansi OPD E-RANDIS |
| **E-RANDIS** | GET | `/master-data/opd-mapping` | `Master\MasterOpdMappingController@index` | Auth | Hub pemetaan instansi SIPAT ↔ E-RANDIS |
| **E-RANDIS** | POST | `/master-data/opd-mapping/refresh` | `Master\MasterOpdMappingController@refresh` | Auth | Sinkronisasi & pemindaian cerdas otomatis pemetaan OPD SIPAT ↔ E-RANDIS |
| **E-RANDIS** | Resource | `/vehicle-types` | `Erandis\VehicleTypeController` | Auth | CRUD Master Jenis Kendaraan Dinas |
| **E-RANDIS** | Resource | `/opds` | `Erandis\OpdController` | Auth | CRUD Master OPD Kendaraan Dinas |
| **E-RANDIS** | POST | `/opds/merge` | `Erandis\OpdController@merge` | Superadmin, Admin | Peleburan & Penggabungan Massal OPD E-RANDIS |
| **E-RANDIS** | POST | `/opds/convert-to-sub-opd` | `Erandis\OpdController@convertToSubOpd` | Superadmin, Admin | Konversi OPD Menjadi Sub-OPD (KPB) di Bawah Dinas Induk |
| **E-RANDIS** | Resource | `/sub-opds` | `Erandis\SubOpdController` | Auth | CRUD Master Sub-OPD / Kuasa Pengguna Barang (KPB) |
| **E-RANDIS** | GET | `/sub-opds/by-opd/{opdId}` | `Erandis\SubOpdController@getByOpd` | Auth | API JSON Chained Dropdown Sub-OPD per OPD Induk |
| **E-RANDIS** | GET | `/reports` | `Erandis\ReportController@index` | Auth | Dashboard Modul Laporan Kendaraan |
| **E-RANDIS** | GET | `/reports/preview` | `Erandis\ReportController@preview` | Auth | Pratinjau AJAX Laporan Kendaraan |
| **E-RANDIS** | GET | `/reports/export` | `Erandis\ReportController@export` | Auth | Ekspor Excel Laporan Kendaraan |
| **E-RANDIS** | GET | `/reports/print` | `Erandis\ReportController@print` | Auth | Cetak Browser Laporan Kendaraan |
| **E-RANDIS** | GET | `/reports/pdf` | `Erandis\ReportController@pdf` | Auth | Unduh PDF formal laporan mPDF |
| **E-RANDIS** | GET | `/reports/settings` | `Erandis\ReportSettingController@index` | Superadmin | Pengaturan KOP, TTD, & Ekspor Laporan |
| **SIPAT** | GET | `/sipat/aset` | `Sipat\AsetTanahController@index` | Auth | Daftar Master Aset Tanah KIB A |
| **SIPAT** | POST | `/sipat/aset/{aset}/proses` | `Sipat\AsetTanahController@storeProses` | Auth | Tambah entri riwayat status proses BPN |
| **SIPAT** | PUT | `/sipat/aset/{aset}/proses/{proses}` | `Sipat\AsetTanahController@updateProses` | Auth | Perbarui entri riwayat status proses BPN |
| **SIPAT** | DELETE | `/sipat/aset/{aset}/proses/{proses}` | `Sipat\AsetTanahController@destroyProses` | Auth | Hapus entri riwayat status proses BPN |
| **SIPAT** | POST | `/sipat/aset/bulk-proses` | `Sipat\AsetTanahController@bulkStoreProses` | Auth | Pembaruan status proses BPN massal |
| **SIPAT** | GET | `/sipat/aset/check-duplicates` | `Sipat\AsetTanahController@checkDuplicates` | Auth | Diagnosis duplikasi data aset tanah |
| **SIPAT** | POST | `/sipat/aset/resolve-duplicate-aset` | `Sipat\AsetTanahController@resolveDuplicateAset` | Auth | Resolusi penggabungan aset tanah duplikat |
| **SIPAT** | GET | `/sipat/tanah-tak-tercatat` | `Sipat\TanahTakTercatatController@index` | Auth | Pengelolaan Tanah Belum / Tak Tercatat |
| **SIPAT** | POST/PUT | `/sipat/tanah-tak-tercatat/*` | `Sipat\TanahTakTercatatController` | Auth | CRUD Tanah Belum Tercatat & Validasi NIBAR |
| **SIPAT** | GET | `/sipat/target-pensertifikatan` | `Sipat\TargetSertifikatController@index` | Auth | Target Pensertifikatan & GIS Map |
| **SIPAT** | POST/PUT/DEL | `/sipat/target-pensertifikatan/*` | `Sipat\TargetSertifikatController` | Auth | CRUD Target Pensertifikatan (Restricted) |
| **SIPAT** | GET | `/sipat/target-pensertifikatan/export-excel` | `Sipat\TargetSertifikatController@exportExcel` | Auth | Ekspor Excel Laporan Kinerja Target |
| **SIPAT** | GET | `/sipat/target-pensertifikatan/export-pdf` | `Sipat\TargetSertifikatController@exportPdf` | Auth | Unduh PDF Resmi Capaian Target Pensertifikatan |
| **SIPAT** | GET | `/sipat/rekonsiliasi` | `Sipat\RekonsiliasiController@index` | Auth | Rekonsiliasi Aset Bersertifikat SIPAT vs eLABEL |
| **SIPAT** | GET | `/sipat/laporan` | `Sipat\LaporanController@index` | Auth | Pusat Laporan Rincian Aset KIB A (11/12 Kolom) |
| **SIPAT** | GET | `/sipat/laporan/export/xlsx` | `Sipat\LaporanController@exportXlsx` | Auth | Ekspor Excel Laporan KIB A (.xlsx) |
| **SIPAT** | GET | `/sipat/laporan/preview-pdf` | `Sipat\LaporanController@previewPdf` | Auth | Pratinjau Dokumen PDF Formal Laporan |
| **SIPAT** | GET | `/sipat/laporan/download-pdf` | `Sipat\LaporanController@downloadPdf` | Auth | Unduh Berkas PDF Resmi Laporan (mPDF A4-L) |
| **SIPAT** | GET | `/sipat/laporan/rekap-opd` | `Sipat\LaporanController@rekapOpd` | Auth | Rekapitulasi Pensertifikatan per OPD (Web) |
| **SIPAT** | GET | `/sipat/laporan/rekap-opd/export-xlsx` | `Sipat\LaporanController@exportRekapOpdXlsx` | Auth | Ekspor Excel Rekapitulasi per OPD (.xlsx) |
| **SIPAT** | GET | `/sipat/laporan/rekap-opd/download-pdf` | `Sipat\LaporanController@downloadRekapOpdPdf` | Auth | Unduh PDF Rekapitulasi per OPD (mPDF A4-L) |
| **SIPAT** | GET | `/sipat/laporan/rekap-opd/print` | `Sipat\LaporanController@printRekapOpd` | Auth | Cetak Dokumen Browser Rekapitulasi per OPD |
| **SIPAT** | GET | `/sipat/surat/skpt` | `Sipat\SuratController@skpt` | Auth | Modul Pembuatan Surat SKPT |
| **SIPAT** | GET | `/sipat/peta` | `Sipat\PetaController@index` | Auth | Peta Interaktif Sebaran Aset Spasial |
| **SIPAT** | POST | `/sipat/peta/import-poligon` | `Sipat\PetaController@importPoligon` | Auth | Unggah Poligon Spasial GeoJSON/Shapefile |
| **SIPAT** | Resource | `/master-data/nama-aset` | `Master\MasterNamaAsetController` | Superadmin, Admin | CRUD Master Nama Aset Tanah (KIB A) |
| **SIPAT** | PATCH | `/master-data/nama-aset/{id}/toggle` | `Master\MasterNamaAsetController@toggleStatus` | Superadmin, Admin | Saklar Aktif/Nonaktif Master Nama Aset |
| **SIPAT** | Resource | `/master-data/status-proses` | `Master\StatusProsesController` | Auth | CRUD Master Status & Kategori BPN |
| **SIPAT** | POST | `/master-data/status-proses/kategori` | `Master\StatusProsesController@storeKategori` | Superadmin, Admin | Tambah Master Kategori Proses Baru |
| **SIPAT** | PUT | `/master-data/status-proses/kategori/{id}` | `Master\StatusProsesController@updateKategori` | Superadmin, Admin | Perbarui Master Kategori Proses & Saklar Target |
| **SIPAT** | DELETE | `/master-data/status-proses/kategori/{id}` | `Master\StatusProsesController@destroyKategori` | Superadmin, Admin | Hapus Kategori Proses Kustom |
| **SIPAT** | Resource | `/master-data/opd-sipat` | `Master\MasterSipatOpdController` | Auth | CRUD Master OPD Modul SIPAT |
| **SIPAT** | GET/POST | `/master-data/kop-surat` | `Master\KopSettingsController` | Superadmin, Admin | Pengaturan KOP Surat Resmi & Pejabat Pemda |
| **SIPAT** | GET | `/master-data/wilayah` | `Master\MasterDataWilayahController@index` | Auth | Master Kecamatan, Desa, Camat, Kades, Pemohon |
| **SIPAT** | POST | `/master-data/wilayah/desa/bulk-destroy` | `Master\MasterDataWilayahController@desaBulkDestroy` | Superadmin, Admin | Penghapusan Massal Desa/Kelurahan Terpilih |
| **SIPAT** | GET | `/sipat/dashboard` | `Sipat\SipatDashboardController@index` | Auth | Dashboard Utama SIPAT |
| **SIPAT** | GET | `/master-data/import` | `Sipat\SipatImportController@index` | Auth | Halaman Impor Data Aset & Update Status BPN |
| **SIPAT** | GET | `/master-data/log-aktivitas` | `Admin\AuditLogsController@index` | Superadmin | Dialihkan ke `/activities?module=sipat` |
| **SIPAT** | GET | `/master-data/log-aktivitas/{id}` | `Admin\AuditLogsController@show` | Superadmin | Detail audit SIPAT tersanitasi melalui ActivityLogService |
| **eLABEL** | POST | `/elabel/dashboard/cleanup-logs` | `Elabel\ElabelDashboardController@cleanupActivityLogs` | Nonaktif | Pembersihan dinonaktifkan pada B1. Admin dan Superadmin menerima 403. |
| **eLABEL** | GET | `/elabel/dashboard` | `Elabel\ElabelDashboardController@index` | Auth | Dashboard Utama eLABEL |
| **eLABEL** | GET | `/elabel/bpkb` | `Elabel\ElabelBpkbController@index` | Auth | Katalog Fisik BPKB |
| **eLABEL** | GET | `/elabel/bpkb-deleted` | `Elabel\ElabelBpkbDeletedController@index` | Auth | Arsip BPKB Keluar (*Soft Deleted*), Filter Riwayat & Restore |
| **eLABEL** | GET | `/elabel/bpkb-deleted/{id}` | `Elabel\ElabelBpkbDeletedController@show` | Auth | Detail Arsip BPKB Keluar & Status Restore |
| **eLABEL** | POST | `/elabel/bpkb-deleted/{id}/restore` | `Elabel\ElabelBpkbDeletedController@restore` | Auth | Pemulihan BPKB ke Katalog Aktif (dengan Retensi Audit) |
| **eLABEL** | GET | `/elabel/bpkb-smart-extractor` | `Elabel\ElabelSmartBpkbExtractorController@index` | Auth | Halaman Smart BPKB PDF Extractor |
| **eLABEL** | GET | `/elabel/bpkb-smart-extractor/preview` | `Elabel\ElabelSmartBpkbExtractorController@previewPdf` | Auth | Pratinjau PDF lokal di tab baru |
| **eLABEL** | GET | `/elabel/boxes/{id}/label` | `Elabel\ElabelBoxController@label` | Auth | Cetak Label Barcode Box BPKB |
| **eLABEL** | GET | `/elabel/sertifikat` | `Elabel\ElabelSertifikatController@index` | Auth | Katalog Fisik Sertifikat Tanah |
| **eLABEL** | GET | `/elabel/sertifikat-boxes` | `Elabel\ElabelSertifikatBoxController@index` | Auth | Manajemen Box Fisik Sertifikat Tanah |
| **eLABEL** | GET | `/elabel/surat-penyerahan` | `Elabel\ElabelSuratPenyerahanController@index` | Auth | Katalog Berkas Surat Penyerahan Aset |
| **eLABEL** | GET | `/elabel/surat-penyerahan-boxes` | `Elabel\ElabelSuratPenyerahanBoxController@index` | Auth | Manajemen Box Berkas Surat Penyerahan |
| **eLABEL** | POST | `/elabel/sertifikat/import` | `Elabel\ElabelSertifikatController@import` | Auth | Impor Excel Berkas Sertifikat Tanah |
| **eLABEL** | GET | `/elabel/peminjaman` | `Elabel\ElabelLoanController@index` | Auth | Permohonan Peminjaman Fisik & Request Scan BPKB |
| **eLABEL** | POST | `/elabel/peminjaman/{id}/return` | `Elabel\ElabelLoanController@markReturned` | Auth | Pengembalian Fisik BPKB (`Dipinjam` → `Tersedia`) |
| **eLABEL** | GET | `/elabel/peminjaman/{id}/view-ba/{type}` | `Elabel\ElabelLoanController@viewBa` | Auth | Pratinjau Tanda Terima / BA Pinjam & Kembali |
| **eLABEL** | Resource | `/elabel/dynamic/types` | `Elabel\Dynamic\ArchiveTypeController` | Superadmin | Form Builder & Jenis Arsip Dinamis |
| **eLABEL** | Resource | `/elabel/dynamic/boxes` | `Elabel\Dynamic\ArchiveBoxController` | Auth | Manajemen Box Fisik Universal & Barcode |
| **eLABEL** | GET | `/elabel/dynamic/boxes/{id}/label` | `Elabel\Dynamic\ArchiveBoxController@label` | Auth | Cetak Stiker Label Barcode Box Dinamis |
| **eLABEL** | Resource | `/elabel/dynamic/items` | `Elabel\Dynamic\ArchiveItemController` | Auth | Katalog & Input Berkas Arsip Dinamis |
| **eLABEL** | GET | `/elabel/dynamic/items/export` | `Elabel\Dynamic\ArchiveItemController@export` | Auth | Ekspor Excel Katalog Arsip Dinamis |
| **eLABEL** | GET | `/elabel/dynamic/items/{id}/view-pdf` | `Elabel\Dynamic\ArchiveItemController@viewPdf` | Auth | Viewer Berkas Scan PDF Arsip Dinamis |
| **eLABEL** | GET/POST | `/elabel/dynamic/loans` | `Elabel\Dynamic\ArchiveLoanController` | Auth | Layanan Peminjaman & Scan Arsip Dinamis |
| **System** | GET | `/users` | `Admin\UserController@index` | Superadmin, Admin | Manajemen Pengguna & Kredensial Akun |
| **System** | GET | `/activities` | `Admin\ActivityController@index` | Superadmin | Audit Trail Terpadu 3 Sumber (`ActivityLogService`, pagination DB, filter 6 tab) |
| **System** | GET | `/activities/{source}/{id}` | `Admin\ActivityController@show` | Superadmin | Detail Log Tersanitasi (`private, no-store`, allowlist sumber & ID positif) |
| **System** | DELETE | `/activities/clear` | `Admin\ActivityController@clear` | Superadmin (Nonaktif) | Ditolak HTTP `403` selama Tahap 1A (proteksi penghapusan lintas modul) |
| **System** | POST | `/settings/backups/sync-db` | `Admin\BackupController@syncDb` | Auth | Trigger background sinkronisasi DB Staging |
| **System** | GET | `/settings/backups/sync-db-status` | `Admin\BackupController@syncDbStatus` | Auth | Polling status sinkronisasi DB Staging |
| **System** | POST | `/settings/backups/restore-sql` | `Admin\BackupController@restoreSql` | Auth | Unggah & restore dump database SQL |
| **System** | GET | `/settings/ai` | `Admin\AiSettingController@index` | Superadmin | Antarmuka Manajemen & Konfigurasi Mesin AI Assistant |
| **System** | POST | `/settings/ai` | `Admin\AiSettingController@update` | Superadmin | Simpan Konfigurasi AI (SSRF Guard & Credential Masking) |
| **System** | POST | `/settings/ai/test` | `Admin\AiSettingController@testConnection` | Superadmin | Uji Koneksi Langsung (AJAX Live Test & Latency) |
| **System** | GET | `/settings/rekon-kendaraan` | `Admin\VehicleReconciliationSettingController@index` | Superadmin, Admin | Rekonsiliasi Kendaraan 3-Arah (e-BMD ↔ Real Fisik ↔ BPKB) |
| **System** | POST | `/settings/rekon-kendaraan/initialize` | `Admin\VehicleReconciliationSettingController@initialize` | Superadmin, Admin | Inisialisasi NIBAR Single Item Terpadu |
| **System** | POST | `/settings/rekon-kendaraan/batch-initialize` | `Admin\VehicleReconciliationSettingController@batchInitialize` | Superadmin, Admin | Inisialisasi NIBAR Massal (Batch Sync) |
| **System** | GET | `/settings/rekon-kendaraan/export` | `Admin\VehicleReconciliationSettingController@export` | Superadmin, Admin | Ekspor Hasil Analisis Rekonsiliasi ke CSV/Excel UTF-8 |
| **Bangunan** | GET | `/bangunan` | `Bangunan\BangunanController@index` | Auth | Katalog Data Gedung & Bangunan (KIB C) |
| **Bangunan** | POST | `/bangunan` | `Bangunan\BangunanController@store` | Auth | Tambah Data Gedung & Bangunan Baru |
| **Bangunan** | GET | `/bangunan/create` | `Bangunan\BangunanController@create` | Auth | Form Tambah Bangunan Baru |
| **Bangunan** | GET | `/bangunan/{bangunan}` | `Bangunan\BangunanController@show` | Auth | Detail Profil Gedung & Bangunan KIB C |
| **Bangunan** | PUT/PATCH | `/bangunan/{bangunan}` | `Bangunan\BangunanController@update` | Auth | Perbarui Data Gedung & Bangunan |
| **Bangunan** | DELETE | `/bangunan/{bangunan}` | `Bangunan\BangunanController@destroy` | Superadmin, Admin | Hapus Satu Data Bangunan |
| **Bangunan** | DELETE | `/bangunan/truncate` | `Bangunan\BangunanController@truncate` | Auth | Hapus / Kosongkan Semua Data Bangunan (Uji Coba Fitur) |
| **Bangunan** | GET | `/bangunan/peta` | `Bangunan\BangunanPetaController@index` | Auth | Peta Spasial GIS Sebaran Gedung & Bangunan |
| **Bangunan** | GET | `/bangunan/peta/geojson` | `Bangunan\BangunanPetaController@geojson` | Auth | API GeoJSON Spasial Gedung & Bangunan |
| **Bangunan** | GET | `/bangunan/laporan` | `Bangunan\BangunanLaporanController@index` | Auth | Pusat Pelaporan Dokumen KIB C (18 Kolom) |
| **Bangunan** | GET | `/bangunan/laporan/pdf` | `Bangunan\BangunanLaporanController@exportPdf` | Auth | Unduh Berkas PDF Resmi Laporan KIB C (mPDF A4-L) |
| **Bangunan** | POST | `/bangunan/import/preview` | `Bangunan\BangunanImportController@preview` | Auth | AI Smart Semantic Import: Pratinjau & Pemetaan Kolom Excel |
| **Bangunan** | POST | `/bangunan/import/execute` | `Bangunan\BangunanImportController@execute` | Auth | AI Smart Semantic Import: Eksekusi Impor Data ke Database |

---

## 12. 🚨 Aturan Kritis untuk Sesi AI Berikutnya

1. **Jangan Asumsikan Konteks:** Selalu gunakan `view_file` untuk memeriksa kode terkini sebelum melakukan modifikasi atau perbaikan bug.
2. **Kepatuhan Standar Desain:** Peningkatan visual kustom wajib diletakkan di `resources/sass/components/_vanilla-touches.scss`. Patuhi token warna formal instansi pemerintah (Navy, Putih, Slate Gray).
3. **Bahasa Indonesia Baku & Profesional:** Seluruh interaksi UI, judul tabel, label formulir, pesan validasi, notifikasi SweetAlert2, dan anotasi kode wajib menggunakan Bahasa Indonesia yang formal dan konsisten.
4. **Keamanan Otorisasi `HasMiddleware`:** Seluruh *Controller* baru wajib mengimplementasikan interface `HasMiddleware` dengan sintaks standar Laravel 12 (`new Middleware(...)`).
5. **No Destructive DB Operations:** Dilarang keras menyarankan *Soft Deletes* jika tidak ada pada skema tabel asli. Hormati arsitektur foreign key `ON DELETE SET NULL` pada tabel audit dan `CASCADE` pada relasi instansi pengguna. Jangan pernah mengeksekusi `migrate:fresh` atau `migrate:reset`.
6. **Wajib Memperbarui Dokumentasi (.md):** Setiap kali ada penambahan fitur, perubahan skema database/migrasi, penambahan rute, atau refaktorisasi arsitektur, agen AI **WAJIB** langsung memperbarui dokumen [`AI_HANDOVER.md`](file:///home/arifhyde98/Projek/Aset_terpadu/AI_HANDOVER.md), [`PROJECT_MASTER.md`](file:///home/arifhyde98/Projek/Aset_terpadu/PROJECT_MASTER.md), serta file spesifikasi fitur terkait sebelum mengakhiri sesi kerja.

---

## 13. 📌 Status Perencanaan & Fitur Baru yang Selesai
- **Silent Background OCR Staging & Selective Review BPKB (SELESAI - Production Safe):**
  - **Dokumen Desain & Rencana:** [`PLAN_BPKB_BACKGROUND_OCR_STAGING.md`](docs/rencana/PLAN_BPKB_BACKGROUND_OCR_STAGING.md) & [`resources/features/bpkb-ocr-staging/requirements.md`](file:///home/arif/Projek/SIPAT_Terpadu/resources/features/bpkb-ocr-staging/requirements.md).
  - **Skema Migrasi:** `database/migrations/2026_10_01_000001_create_elabel_bpkb_ocr_staging_table.php` (Tabel transit `elabel_bpkb_ocr_staging`).
  - **Model & Relasi:** `App\Models\Elabel\ElabelBpkbOcrStaging` terhubung ke `App\Models\Elabel\ElabelBpkb` via `latestPendingOcr()`.
  - **Mesin Ekstraksi:** `App\Services\Elabel\BpkbOcrExtractionService` (Membaca file PDF langsung dari server, dukungan multimodal AI Gemini Vision dengan graceful fallback ke heuristic local pdftotext engine).
  - **Background Worker:** `App\Console\Commands\ElabelBpkbScanWorker` (`php artisan elabel:bpkb-scan-worker {--limit=20} {--sleep=1}`).
  - **Controller & API Endpoints:** `App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController` (`summary`, `review`, `apply`, `reject`, `trigger-scan`).
  - **Antarmuka Pengguna (UI/UX):**
    - Banner & Filter Pill Cepat di atas tabel katalog BPKB saat ada data saran scan pending.
    - Badge glowing *Saran Scan* pada baris nomor polisi BPKB.
    - Tombol aksi cepat *Tinjau Rekomendasi Hasil Scan AI*.
    - Modal interaktif `#modalReviewOcr`: Pratinjau PDF di sisi kiri dan tabel checklist selektif di sisi kanan (bisa diedit sebelum diterapkan).
    - Tombol *Scan Ulang AI* langsung dari Modal Edit BPKB.
    - Audit log otomatis tercatat di `elabel_activity_logs`.
  - **Status:** *Selesai, diuji pada database produksi tanpa mengubah atau mengganggu alur backend/frontend yang sudah ada.*

- **Perbaikan Cache Pratinjau PDF BPKB (`viewPdf`) (17 Des 2026 - Production Safe):**
  - Menambahkan header anti-cache (`Cache-Control: no-store, no-cache, must-revalidate, max-age=0`, `Pragma: no-cache`, `Expires: 0`) pada `ElabelBpkbController@viewPdf` agar browser/proxy tidak menayangkan PDF lama dari cache setelah penggantian atau hapus-upload ulang scan BPKB.
  - Menambahkan parameter *cache-buster* `?v=<updated_at>_<md5_pdf_path>` pada seluruh pemanggilan route `elabel.bpkb.view-pdf` (`elabel/bpkb/index.blade.php`, `edit.blade.php`, `show.blade.php`, `vehicles/show.blade.php`, dan `ElabelBpkbOcrStagingController@review`).

- **Paket A0 Manajemen Arsip Terpadu — Inventarisasi & Cakupan Backup Privat Dinamis (22 Des 2026 - Non-Destruktif):**
  - **Layanan & Perintah Inventarisasi Baca-Saja:** `App\Services\Elabel\DynamicArchiveInventory` & `App\Console\Commands\ArchiveInventoryCommand` (`php artisan archive:inventory {--json}`) untuk memindai jumlah baris 5 tabel inti arsip dinamis, referensi hilang, referensi bersama, path ambigu/di luar `dynamic/`, berkas yatim, serta konflik disk `local` vs `public` tanpa mengubah data maupun file.
  - **Cakupan Backup Privat Dinamis:** `config/backup.php` kini menyertakan `storage_path('app/private/dynamic')` (aman untuk `config:cache`), direktori dilacak via `storage/app/private/dynamic/.gitignore`, dan `AppServiceProvider` memastikan direktori privat tersedia otomatis saat `CommandStarting` (`backup:run`).
  - **Suite Uji Awal A0:** `ArchiveInventoryCommandTest`, `ArchiveBaselineNavigationTest`, `ElabelSpecialArchiveProtectionTest`, dan `ArchiveBackupAndRestoreProofTest`.

- **Paket A1 Manajemen Arsip Terpadu — Sakelar Fitur & Restrukturisasi Navigasi (22 Des 2026 - Non-Destruktif):**
  - **Konfigurasi Sakelar Fitur (`config/archives.php`):** Menambahkan `ARSIP_BIDANG_ENABLED=false` (bawaan nonaktif), daftar unit pilot `ARSIP_BIDANG_PILOT_UNITS`, dan batas penyimpanan/unggahan bawaan yang aman untuk `config:cache`.
  - **Layanan & Middleware Pembatas Fitur:** `App\Services\Elabel\Dynamic\ArchiveFeatureFlag` (pembacaan terpusat `config('archives.*')` dan aturan unit pilot) serta middleware `App\Http\Middleware\EnsureArchiveFeatureEnabled` (alias `archive.feature` di `bootstrap/app.php`) yang terpisah dari pemeriksaan izin role.
  - **Query Kategori & Pembangun Navigasi Per Kelompok:** Mengekstrak pengambilan kategori dinamis ber-cache terversi ke `App\Services\Elabel\Dynamic\ArchiveTypeQuery` (didelegasikan dari `DynamicArchiveService` & `ArchiveTypeObserver`), dan merestrukturisasi `App\Services\Elabel\ArchiveNavigation` (scoped singleton per request di `AppServiceProvider`) dengan pemisahan metode per 8 kelompok menu, dukungan konteks unit/kemampuan, serta fallback aman + `Log::warning` saat kategori gagal dimuat.
  - **Suite Uji A1:** `ArchiveNavigationTest` dan `ArchiveFeatureFlagTest`.

- **Paket A2 Manajemen Arsip Terpadu — Unit Pengelola, Peran `admin_arsip`, Audit & Pembatas Lintas Modul (22 Des 2026 - Non-Destruktif):**
  - **Skema Migrasi Idempoten (`2026_12_22_000001_create_archive_units_and_events_tables`):** Menambahkan tabel `archive_units` (FK `opd_id` RESTRICT ke `opds`, `UNIQUE(opd_id, kode)`), `archive_unit_users` (penugasan dengan `revoked_at`, `UNIQUE(unit_id, user_id)`), dan `archive_events` (audit terstruktur dengan indeks `(unit_id, occurred_at, id)`). Ditambahkan guard hapus OPD di `OpdController::destroy()` & `truncate()`.
  - **Peran & Pembatas Lintas Modul:** Menambahkan `UserRole::ADMIN_ARSIP` (`admin_arsip`, tersembunyi/ditolak di `StoreUserRequest`/`UpdateUserRequest`/`UserController`/`SsoAuthenticate` saat `ARSIP_BIDANG_ENABLED=false`), middleware global web `RestrictAdminArsip` (memblokir seluruh modul non-arsip, publik, AI, API, dan 3 katalog khusus), middleware `archive.unit` (`ResolveArchiveUnit`), serta redirect login ke `elabel.dashboard` tanpa loop.
  - **Layanan, Policy & Menu 29:** `ArchiveUnitContext` (verifikasi penugasan segar per request sehingga pencabutan berlaku segera walau sesi terbuka/cache hangat), `ArchiveUnitService`, `ArchiveEventLogger` (sanitasi kredensial & isi file), `ArchiveSummaryQuery`, `ArchiveUnitPolicy` (terdaftar eksplisit di `AppServiceProvider`), `ArchiveUnitController` (Menu 29 `GET/POST /elabel/dynamic/units`, `PATCH /elabel/dynamic/units/{unit}`, `GET/PUT /elabel/dynamic/units/{unit}/members`, dan `POST /elabel/dynamic/active-unit` di balik `archive.feature`), serta cabang dashboard terbatas `elabel.dashboard-unit` di `ElabelDashboardController::index()` sebelum kueri katalog lama.
  - **Suite Uji A2:** `ArchiveUnitAccessTest` dan `ArchiveRoleBoundaryTest`.

- **Paket A3 Manajemen Arsip Terpadu — Versi Jenis Arsip, Form Builder, Lokasi Fisik & Konfigurasi Penyimpanan (22 Des 2026 - Non-Destruktif):**
  - **Skema Migrasi Idempoten (`2026_12_22_000002_add_archive_versions_locations_and_settings`):** Menambahkan `unit_id` transisi (nullable) pada `archive_types`, `archive_boxes`, `archive_items`; menambahkan `rack_id`, `shelf_no`, `active` pada `archive_boxes`; serta membuat tabel `archive_type_versions`, `archive_rooms`, `archive_racks`, `archive_folders`, dan `archive_storage_settings` dengan FK `RESTRICT` dan indeks unik per induk.
  - **Model, Policy & Layanan:** `ArchiveTypeVersion`, `ArchiveRoom`, `ArchiveRack`, `ArchiveFolder`, `ArchiveStorageSetting`, `ArchiveTypePolicy` (terdaftar eksplisit di `AppServiceProvider`), `ArchiveTypeVersionService` (penerbitan versi immutable v1→v2+, sanitasi kolom Form Builder & daftar ikon aman, larangan hapus jenis terpakai), serta `ArchiveStorageService` (hierarki Ruangan → Rak → Box → Map dengan guard ruangan/rak terisi, isolasi lintas unit, dan batas unggahan sistem).
  - **Controller, Rute & Menu (Menu 08–13 & 30–32 di balik `archive.feature` + `archive.unit:required`):** `ArchiveFormBuilderController` (`categories`, `forms`, `POST types/{type}/versions`), `ArchiveLocationController` (`rooms`, `racks`, `folders`, `labels`), `ArchiveStorageSettingController` (`storage-settings`), serta penguatan guard hapus box pada `ArchiveTypeController::destroy()`.
  - **Suite Uji A3:** `ArchiveSchemaUpgradeTest`, `ArchiveTypeVersionTest`, dan `ArchiveLocationTest`.

- **Paket A4 Manajemen Arsip Terpadu — Registrasi 3 Bentuk, Berkas Privat Berversi, Hak Per Objek & Belum Digitalisasi (22 Des 2026 - Non-Destruktif):**
  - **Skema Migrasi Idempoten (`2026_12_22_000003_add_archive_registration_versions_and_grants`):** Memperluas `archive_items` (`register_no`, `type_version_id`, `folder_id`, `medium`, `access_level`, `lifecycle`, `registered_at`, `lock_version` + indeks unik/komposit), memperluas `archive_attachments` (`kind`, `logical_key`, `version`, `disk`, `mime`, `checksum`, `uploaded_by`, `verified_at` + `UNIQUE(archive_item_id, logical_key, version)`), serta membuat tabel `archive_item_grants`.
  - **Layanan & Policy:** `ArchiveFileService` (penyimpanan privat `dynamic/{unit_id}/{uuid}.{ext}`, validasi magic bytes PDF/JPG/PNG + SHA-256 + cleanup file baru saja saat rollback), `ArchiveRegistrationService` (aturan 3 bentuk fisik/elektronik/keduanya, kapasitas box `lockForUpdate()`, nomor register ULID buatan server, validasi metadata terhadap skema versi asal & tolak kunci asing, optimistic locking `lock_version` 409), `ArchiveGrantService`, `ArchiveCatalogQuery` (isolasi unit, visibilitas sensitif, filter Menu 24 `digital=missing`), serta `ArchiveItemPolicy` (terdaftar eksplisit di `AppServiceProvider`, berlaku ketat termasuk bagi Superadmin untuk dokumen sensitif).
  - **Controller & Rute (Menu 01, 04, 24 di balik `archive.feature` + `archive.unit:required`):** `ArchiveCatalogController` (`register`, `catalog`, `catalog/export`, `catalog/{item}`, `items/{item}/versions`, `items/{item}/versions/{version}/download`, `PUT items/{item}/grants`).
  - **Suite Uji A4:** `ArchiveRegistrationTest`, `ArchiveFileVersionTest`, dan `ArchiveGrantTest`.

- **Paket A5 Manajemen Arsip Terpadu — Perpindahan, Peminjaman, Pengembalian, Arsip Keluar, Pemulihan & Riwayat Aktivitas (22 Des 2026 - Non-Destruktif):**
  - **Skema Migrasi Idempoten (`2026_12_22_000004_add_archive_movements_exits_and_loan_fields`):** Memperluas `archive_loans` (`due_on`, `returned_at`, `returned_by`, `return_condition` + indeks), serta membuat tabel `archive_movements` dan `archive_exits` dengan FK `RESTRICT`.
  - **Layanan Transaksional & Penguncian Deterministik:** `ArchiveMovementService` (urutan kunci `item -> boxes ascending -> loans`), `ArchiveLoanService` (mesin status `pending -> approved -> returned/rejected`, cegah persetujuan/pengembalian ganda 409, pertahankan slot box saat dipinjam, deteksi keterlambatan `Asia/Makassar`), dan `ArchiveExitService` (simpan snapshot lokasi, lepas slot box, pertahankan berkas/riwayat, pemulihan wajib slot valid & tolak pemulihan berulang 409). Aksi `DELETE` lama pada `ArchiveLoanController::destroy()` kini ditolak untuk menjaga integritas riwayat.
  - **Controller & Rute (Menu 14–21 & 28 di balik `archive.feature` + `archive.unit:required`):** `ArchiveOperationsController` (`movements`, `services`, `services/{loan}/approve|reject|returned`, `returns`, `exits`, `items/{item}/exit`, `exits/{exit}/restore`, `reports/activity`).
  - **Suite Uji A5:** `ArchiveLoanConcurrencyTest`, `ArchiveMovementTest`, dan `ArchiveExitTest`.

- **Tahap Hardening A5.1 (A5.1-A s/d A5.1-D — 23 Des 2026, Lulus Audit Final Codex V2 & Terintegrasi ke Production):**
  - **A5.1-A (Kompatibilitas, Pilot & Integritas Unit):** `ArchiveSchemaReadiness` (request-scoped, cek tabel & kolom sekali per tabel), `EnsureArchiveSchemaReady` & urutan prioritas middleware (`CheckRole -> EnsureArchiveFeatureEnabled -> EnsureArchiveSchemaReady -> SubstituteBindings`), `UtcDatetimeCast` (konsistensi UTC/WITA tanpa mengubah timezone global), aktivasi eksplisit `ArchiveUnitService::activateUnit()` ber-`lockForUpdate()`, kewajiban konteks unit `_archive_unit_id`/`X-Archive-Unit-Id` di `ResolveArchiveUnit`, serta perlindungan `OpdController::destroy()`/`truncate()`.
  - **A5.1-B (Isolasi Jalur Lama, Keamanan File & Dokumen Sensitif):** `ArchiveLegacyGuard` (memblokir objek ber-`unit_id` dan referensi silang pada seluruh controller dinamis lama baik fitur ON maupun OFF), `ArchiveFileService::safeDeleteUnreferencedFile()` + `DB::afterCommit()` pada `DynamicArchiveService`, penyaringan `ArchiveCatalogQuery::applyVisibilityScope()` + otorisasi per ability (`edit`/`loan`) di `ArchiveOperationsController`, serta pemisahan `active_physical_loans_count` vs `pending_scan_requests_count` pada `ArchiveSummaryQuery`.
  - **A5.1-C (Navigasi & UI Web A3–A5):** Pembaruan `sidebar.blade.php`, `horizontal-topbar.blade.php`, `bottom-nav.blade.php`, `AppServiceProvider`, dan `ArchiveNavigation` untuk isolasi penuh `admin_arsip` + konteks unit aktif; penyelesaian formulir web A3–A5 (`forms/index`, `locations/boxes`, `catalog/create` metadata dinamis + map, `catalog/show` edit/upload versi/grants/exit, `operations/services`, `dashboard-unit`) yang seluruhnya menyertakan `_archive_unit_id`.
  - **A5.1-D (Inventarisasi, Backup/Restore Aktual & Regresi):** Pemisahan `compatibility_mirrored_references` dari `shared_references` pada `DynamicArchiveInventory`, perbaikan keterulangan `ArchiveBackupAndRestoreProofTest` dari salinan bersih + uji Spatie `backup:run` & restore SQL aktual ke database kedua terisolasi.
  - **Suite Uji A5.1:** `ArchiveSchemaCompatibilityTest`, `ArchivePilotUnitGateTest`, `ArchiveLegacyIsolationTest`, `ArchiveSensitiveOperationsTest`, `ArchiveWebWorkflowTest`, `ArchiveInventoryCommandTest`, `ArchiveBackupAndRestoreProofTest`, dan `ArchiveFormBuilderValidationTest`.
- **Penutupan A0–A5, Migrasi Production, Pilot Terbatas & Koreksi Form Builder Pasca-UAT (23 Des 2026 — Commit `a63d705`):**
  - Migrasi A2–A5 selesai pada `db_sipat_terpadu` (`55` migrasi `Ran`, `72` tabel, `10/10` tabel baseline identik SHA-256) setelah backup resmi pra-migrasi terverifikasi restore (`2026-12-23-09-55-34.zip`).
  - Pilot terbatas aktif hanya pada Unit ID `1` (`BPKAD-BIDANG-ASET` — `BIDANG ASET`, `ARSIP_BIDANG_ENABLED=true`, `ARSIP_BIDANG_PILOT_UNITS=1`); UAT operasional petugas lapangan pada pilot masih berlangsung, dan **Paket A6.1 V4 (Berkas Kegiatan Manual)** telah dimigrasikan serta diaktifkan untuk Unit ID `1`, dilanjutkan **Paket A6.1.1 V2 (Penyempurnaan UX Berkas Kegiatan)** yang telah lulus audit independen & terintegrasi ke source code.
  - Perbaikan Form Builder pasca-UAT (lulus audit Codex): validasi unik `kode` dengan `bail`/`string` + penanganan race `UniqueConstraintViolationException` khusus `archive_types.kode`, pemulihan baris metadata gagal validasi + opsi `"0"` + error per baris, pemisahan old input form buat vs publikasi versi, serta modal Panduan Pengisian.
  - Lihat ringkasan lengkap di `docs/elabel/handover-arsip-bidang-menuju-a6.md` dan arsip audit di `docs/elabel/audit/`.

- **Paket A6.1 Manajemen Arsip Terpadu — Berkas Kegiatan Manual (V4 Lulus Audit Independen & Aktif di Pilot Unit ID 1 — Commit `3b5280b`):**
  - **Keputusan Arsitektur Pemilik Sistem:** Modul Manajemen Arsip Bidang bersifat independen dan universal; **tidak ada integrasi, referensi, kolom `special_source`/`special_id`, pencarian, maupun ketergantungan** terhadap BPKB, Sertifikat Tanah, atau Surat Penyerahan. Seluruh dokumen Berkas Kegiatan bersumber eksklusif dari `archive_items` milik unit aktif.
  - **Status Operasional Production:** Source code A6.1 V4 terintegrasi penuh (commit `3b5280b`; laporan audit di `docs/elabel/audit/2026-12-23-audit-final-a6.1-v4.md`), migrasi database (`2026_12_23_000001_create_archive_dossiers_tables`, Batch `29`) selesai (`74` tabel, `56` migrasi `Ran`, backup pra-migrasi `db_sipat_terpadu_pre_a61_2026-12-23-20-36-20-WITA.sql.gz` terverifikasi restore), dan sakelar `ARSIP_BIDANG_DOSSIER_ENABLED=true` aktif terbatas untuk unit pilot ID `1` (`BPKAD-BIDANG-ASET`). UAT teknis otomatis AGY & Codex lulus `14/14`.
  - **Paket A6.1.1 — Penyempurnaan Pasca-UAT Berkas Kegiatan *(V2 Lulus Audit Independen Codex, Audit Pascaintegrasi 12/12, & UAT Teknis Terisolasi; Source Code Terintegrasi; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:**
    - Tanpa perubahan struktur database dan tanpa migrasi baru. Arsip laporan audit: `docs/elabel/audit/2026-12-23-audit-final-a6.1.1-v2.md`.
    - Menetapkan **Standar Panduan Penggunaan Fitur Baru Manajemen Arsip Bidang**: panduan penggunaan, penjelasan setiap proses, petunjuk langkah berikutnya kontekstual (non-`.alert`), contoh pengisian pekerjaan pemerintahan, keadaan kosong informatif (belum ada data vs hasil filter kosong), serta aksesibilitas/kontras Light & Dark Mode dan responsivitas desktop/tablet/mobile tanpa geser tabel horizontal.
    - Penyempurnaan Daftar & Detail Berkas Kegiatan: tombol `Panduan Penggunaan` & modal bersama `#modalDossierGuide`, alur visual 5 langkah non-wizard, 5 panduan langkah berikutnya (Kondisi A–E) tanpa membocorkan dokumen sensitif tersembunyi, UI **Edit Persyaratan** (`#modalEditEntry` dengan `lock_version` & pemulihan V4) dan **Hapus Persyaratan Kosong** (`remove_slot=1` dengan SweetAlert2; tolak `409` jika tertaut visible dan pesan netral `403` jika tertaut sensitif tersembunyi), pencegahan race pencarian (`searchSeq` + `AbortController` + guard kirim), panduan formulir tambah/edit kegiatan & persyaratan, pintasan `Tambah Arsip` tab baru + status pencarian pada modal tautkan dokumen, badge status fisik (`Dokumen Keluar` / `Sedang Dipinjam`) khusus pengguna berizin, dialog konfirmasi **Tutup Kegiatan** 3 kondisi (`Lengkap` / `Belum Lengkap` / `Belum Dinilai`) dengan `focusCancel` & fallback aman, riwayat aktivitas Bahasa Indonesia informatif terotorisasi, serta tata letak kartu responsif (`d-lg-none` persyaratan untuk mobile/tablet, `d-md-none` daftar & riwayat mobile).
    - **Hasil Pengujian Terisolasi V2:** `ArchiveDossierTest` (`19` tes / `861` asersi pada SQLite & MySQL 8.0 tanpa/dengan cache), regresi penuh MySQL `Archive|Elabel` (`143` tes / `2.415` asersi), `32` kombinasi visual Chrome audit Codex, serta UAT teknis terisolasi AGY (`10/10` PASS + `7/7` simulasi JS race). **Catatan:** penerimaan operasional petugas lapangan di production tetap terpisah dan belum dikonfirmasi.
    - **Backlog Minor UX (di luar perubahan roadmap):** `UX-P3-01` (kontras tombol `Edit` di tema gelap), `UX-P3-02` (gulir horizontal internal tabel daftar & riwayat pada lebar `768px`), dan `UX-P3-03` (petunjuk singkat klik `Cari` setelah kembali dari tab `Tambah Arsip`).
  - **Paket A6.2 — Templat Berkas Kegiatan *(V2 Lulus Audit Independen Codex, Terintegrasi, Dimigrasikan Batch `30`, & Aktif Terbatas di Pilot Unit ID `1`; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:**
    - **Sakelar & Kesiapan Skema Independen:** `config/archives.php` (`ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=false` bawaan; aktif di `.env` production `ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=true` terbatas untuk pilot Unit ID `1`), `ArchiveFeatureFlag::isDossierTemplateEnabled()`, middleware `archive.feature:dossier_template` & `archive.schema:dossier_template` (`ArchiveSchemaReadiness::missingForDossierTemplate()`), serta whitelist `RestrictAdminArsip::ALLOWED_DOSSIER_TEMPLATE_ROUTES`. Arsip audit: `docs/elabel/audit/2026-12-23-audit-final-a6.2-v2.md`.
    - **Skema Migrasi Idempoten (`2026_12_23_000002_create_archive_dossier_templates_tables`, Batch `30` — Selesai di Production: `76` tabel, `57` migrasi `Ran`):** Menambahkan tabel `archive_dossier_templates` (`unit_id` RESTRICT, `kode` unik per unit `TMP-XXXXXX`, `nama`, `deskripsi`, `active`, `created_by`, `updated_by`, `deactivated_by`, `deactivated_at` UTC, `lock_version`) dan `archive_dossier_template_items` (`template_id` CASCADE, `expected_label`, `required`, `sort_order`). Tidak mengubah tabel A6.1 (`archive_dossiers`, `archive_dossier_entries`) dan tidak memiliki relasi dengan dokumen aktual maupun ketiga katalog khusus.
    - **Komponen & Mekanisme Snapshot:** `ArchiveDossierTemplate`, `ArchiveDossierTemplateItem`, `ArchiveDossierTemplatePolicy` (terdaftar eksplisit di `AppServiceProvider`), `ArchiveDossierTemplateService`, `ArchiveDossierTemplateController` (`elabel.dynamic.dossier-templates.*` pintasan sidebar tersedia sejak 26 Desember), pembaruan `ArchiveDossierService::create()` (pembuatan manual ditegakkan ketat di server; mode `template` memverifikasi `template_lock_version` pratinjau dan menyalin snapshot persyaratan secara atomik dalam satu transaksi DB, menolak templat nonaktif/lintas unit/versi usang, tanpa menyalin dokumen/lampiran/tautan/grant/data sensitif), serta antarmuka panduan sesuai standar A6.1.1 (pratinjau persyaratan, pemulihan penuh modal edit + batas 50 baris UI, empty state informatif, responsif mobile/tablet, Light & Dark Mode).
    - **Suite Uji Permanen:** `tests/Feature/ArchiveDossierTemplateTest.php` (`8` tes / `175` asersi; gabungan bersama `ArchiveDossierTest` = `27` tes / `1.036` asersi pada SQLite & MySQL 8.0 tanpa/dengan cache aktif; regresi penuh MySQL `Archive|Elabel` = `151` tes / `2.590` asersi; `12` kombinasi Chrome Codex).
  - **Roadmap & Tahap Berikutnya:**
    - `A6.1.1` — Penyempurnaan pasca-UAT *(V2 lulus audit & terintegrasi di commit `1215edc`; penerimaan operasional petugas belum dikonfirmasi)*
    - `A6.2` — Templat Berkas Kegiatan *(V2 lulus audit, terintegrasi, dimigrasikan Batch `30`, & aktif terbatas pada pilot Unit ID `1`; penerimaan operasional petugas belum dikonfirmasi)*
    - **`BACKLOG-01` & `BACKLOG-02` *(V2 Selesai, Lulus Audit Independen & Pascaintegrasi Codex, Terintegrasi — Pengujian Printer Fisik Belum Dilakukan)***:
      - `BACKLOG-01` — Cetak QR Label Box Mandiri Arsip Bidang: generator QR lokal pure-PHP ISO/IEC 18004 (`ArchiveQrCodeService`, tanpa layanan eksternal, batas UTF-8 `<= 128 byte`, penolakan karakter kontrol, dukungan kode `"0"`), policy `ArchiveBoxPolicy`, query `ArchiveBoxQuery` (validasi keunikan identitas efektif QR secara global + pemblokiran duplikat/konflik secara netral `409 Conflict` & proteksi transaksi/kunci saat simpan box), rute `elabel.dynamic.labels.print-single` & `print-batch` (whitelist `RestrictAdminArsip`), tata letak cetak A4 hemat tinta responsif untuk kode panjang hingga 100 karakter (`repeat(2, minmax(0, 1fr))`, `minmax(0, 1fr) 34mm`, `table-layout: fixed`, `overflow-wrap: anywhere`, quiet zone 4 modul terjaga; terverifikasi Chrome PDF + `jsQR` `63/63` & `10/10`), serta penanganan baris legacy tak valid secara graceful per baris pada `locations/labels.blade.php` & `locations/boxes.blade.php` tanpa melemahkan `ArchiveLegacyGuard`. Arsip audit: `docs/elabel/audit/2026-12-24-audit-final-backlog-01-02-v2.md`.
      - `BACKLOG-02` — Privasi Informasi Box: mengganti `withCount('items')` tanpa filter pada `ArchiveLocationController::boxesIndex()` & `labelsIndex()` dengan `visible_items_count` berbasis `ArchiveCatalogQuery::applyVisibilityScope()`, menghilangkan jumlah/daftar dokumen pada label fisik, mempertahankan validasi kapasitas fisik aktual dengan pesan penolakan netral pada `ArchiveRegistrationService`, `ArchiveMovementService`, dan `ArchiveExitService`, memastikan kegagalan cetak tidak mencatat event `box_label_printed`, serta memperluas suite uji permanen `ArchiveBoxLabelAndPrivacyTest` (`8` tes / `166` asersi; regresi MySQL `159` tes / `2.756` asersi; `45` asersi privasi Codex). Tanpa migrasi baru dan tanpa perubahan `.env`; pengujian pada printer fisik belum dilakukan.
    - **`A6.3` — Stock Opname *(V3 aktif di pilot Unit 1, batch 31, rilis awal 24 Desember 2026)***:
      - Terintegrasi sebagai tab **Stock Opname** pada Menu 11 Manajemen Box (`elabel.dynamic.inventories.*`, pintasan sidebar tersedia sejak 26 Desember) di balik sakelar independen `ARSIP_BIDANG_INVENTORY_ENABLED=true` (pilot Unit 1, bawaan nonaktif) dan `archive.schema:inventory` (`ArchiveSchemaReadiness::missingForInventory()`), serta whitelist `RestrictAdminArsip::ALLOWED_INVENTORY_ROUTES`.
      - Skema migrasi idempoten (`2026_12_24_000001_create_archive_inventories_tables.php`): `archive_inventories` (dengan `unique(['unit_id','kode'])`, `unique('active_box_id')` sebagai penjaga konkurensi atomik sesi aktif ganda per box, `expected_box_snapshot`, `lock_version`, waktu UTC / tampilan WITA) dan `archive_inventory_lines` (dengan `unique(['inventory_id','archive_item_id'])`, snapshot `expected_location` tidak berubah, 6 status hasil termasuk verifikasi peminjaman fisik aktif untuk `dipinjam`, catatan lokasi aktual untuk `salah_lokasi` & temuan `unexpected_found`, `result_history`, serta deteksi *live drift* tanpa mengubah dokumen induk).
      - Komponen: `ArchiveInventory`, `ArchiveInventoryLine`, `ArchiveInventoryPolicy`, `ArchiveInventoryQuery`, `ArchiveInventoryService`, `ArchiveInventoryController`, 4 FormRequest, pemindaian QR lokal browser (`getUserMedia` + `BarcodeDetector` dengan fallback manual/pilih box, tanpa layanan eksternal), panduan penggunaan & alur visual 5 langkah standar A6.1.1, penyaringan audit trail Menu 28 (`ArchiveOperationsController`), serta suite uji permanen `ArchiveInventoryTest` (`14` tes, SQLite 224 asersi dan MySQL 223 asersi + uji dua koneksi MySQL serentak).
      - V3 mewajibkan `review_token` saat menyimpan hasil baris. Ambil dari detail terbaru untuk petugas, dokumen dan versi sesi yang sama. Perubahan kondisi sebelum penyimpanan menolak data lama (409 JSON). Petugas harus memuat ulang lalu memeriksa dan memilih hasil kembali. Uji dua koneksi MySQL mencakup perpindahan saat simpan dan saat tutup.
      - V2 memisahkan catatan awal dan akhir. Keduanya hanya terlihat bagi petugas yang masih memiliki cakupan penuh dan tidak dapat dicari. Simpan catatan khusus dokumen pada barisnya.
      - Saat menutup sesi, sistem memeriksa ulang lokasi, status siklus dan pinjaman terhadap pemeriksaan terakhir. Dokumen masuk ditinjau terpisah dengan versi sesi dan token daftar. Perubahan daftar mengharuskan tinjauan ulang. Daftar awal tetap utuh.
      - Kode QR dan pilihan box harus cocok. Menutup dialog membatalkan pemindaian dan verifikasi tertunda. Uji kamera fisik masih diperlukan. Migrasi A6.3 selesai di production pada batch 31. Pemeriksaan runtime mengonfirmasi Unit 1 aktif dan Unit 2 nonaktif.
      - [Catatan eksekusi dan bukti uji A6.3 V3](docs/elabel/audit/2026-12-24-eksekusi-a6.3-v3-menuju-a7.md). Uji formulir Chrome ke Laravel lulus pada dua lebar layar. Commit `2550591` terpasang di production dan terverifikasi pada main GitHub.
    - A7 dan A8 aktif di pilot Unit 1 sejak batch 32. Pemilik menutup UAT A9 untuk Unit 1 pada 27 Desember 2026.
    - **[Penyimpanan fisik Arsip Bidang P1 dan P2](docs/elabel/audit/2026-12-27-penyimpanan-fisik.md)** · Pengembangan selesai pada 27 Desember 2026. R2 `d2a7e14` lulus audit teknis. Penerimaan lapangan khusus penyimpanan belum tercatat. Pilot tetap Unit 1, tanpa migrasi atau perubahan penempatan otomatis.
      - **P1** menambahkan Atur Lokasi di Daftar Box melalui `PATCH elabel/dynamic/unit-boxes/{box}/location`. Server memeriksa unit, izin, perubahan lokasi sejak formulir dibuka, tingkat yang dipilih dan sesi stock opname. Perubahan posisi dicatat sekali tanpa mengubah QR atau memindahkan masing-masing dokumen. Daftar, label dan riwayat menyaring relasi lintas unit.
      - **P2** menambahkan filter ruangan, rak dan tingkat pada registrasi serta pratinjau lokasi hingga map. `?format=location_options` memuat ulang daftar tanpa membuang draf. Map yang hilang memerlukan konfirmasi. Box tetap wajib untuk Fisik dan Fisik & Digital. P3 ditunda.
      - **Verifikasi akhir** mencakup 257 tes per basis data, 4.727 asersi SQLite dan 4.726 asersi MySQL 8, delapan uji transaksi bersamaan, Chrome, dua tes Node, build dan lint. [Lembar UAT Unit 1](docs/elabel/audit/uat-penyimpanan-unit-1.md).




## Pemulihan berkas BPKB

Gunakan BpkbFileService untuk pratinjau dan penyalinan terverifikasi. Jalankan audit sebelum pemulihan. Lihat [prosedur berkas](docs/elabel/bpkb-file-recovery.md).

## Pengarsipan dan peminjaman BPKB

Gunakan BpkbArchiveService untuk keluar, pulih dan hapus permanen. Pertahankan induk berstatus Dihapus dan gunakan active() pada katalog. Riwayat peminjaman fisik dipertahankan. Lihat [siklus BPKB](docs/elabel/bpkb-lifecycle.md).

Jika ID katalog dipakai kembali, periksa identitas dan kronologi arsip Penjualan sesuai aturan di BpkbArchiveService. Pemulihan penjualan lama yang memenuhi syarat memakai ID baru. Uji kedua urutan pemulihan dengan ElabelBpkbReusedIdTest.
