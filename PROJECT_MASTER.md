# 📘 PROJECT MASTER DOCUMENTATION: SIPAT TERPADU
### (E-RANDIS, SIPAT, & eLABEL)

**[Finalisasi Manajemen Arsip Bidang P0–P8](docs/elabel/ux-simplification/28-AUDIT-GABUNGAN.md)** · 28 Desember 2026 · Pemilik menerima penyederhanaan navigasi, beranda, registrasi, katalog, layanan dan penyimpanan. Regresi MySQL privat lulus 289 tes. Paket siap dirilis tanpa migrasi baru.

**[Rilis production 26 Desember 2026](docs/elabel/audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](docs/elabel/audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

**UX Modal Arsip Bidang V4–V4.3 (`main`)** · [Laporan Implementasi V4–V4.3](docs/elabel/audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md) · Lulus audit independen Codex V4.3 (`246/246` tes SQLite & MySQL 8, `18/18` klik modal Chrome, `6/6` tinjauan pencabutan tanpa JS, 2 tes JS lulus, 0 migrasi baru). Mencakup Lihat Ringkas 4 tab, modal Tambah Lokasi (*Simpan & Tambah Lagi*), modal Pulihkan Arsip, modal Layanan/Pindahkan/Keluarkan Arsip di Detail, serta modal Kelola Izin berproteksi masa berlaku, konflik dua tab, dan tinjauan server-side tanpa JS. Implementasi `7ed25d0` sudah masuk ke `origin/main`.

**Riwayat UX Arsip Bidang V3.2 (`dev/hydrogen-ux-arsip-bidang-v3`)** · [Rencana Navigasi V3](docs/elabel/rencana-navigasi-arsip-bidang-v3.md) · [Laporan Implementasi V3 & Revisi V3.1/V3.2](docs/elabel/audit/2026-12-26-implementasi-ux-arsip-bidang-v3.md) · Selesai di worktree terisolasi `/tmp/sipat_ux_v3` (P0–P4 + revisi F01–F05 + revisi V3.2 F01-R1 & F05-R1, 5 kelompok menu maks. 14/13 tautan, `241/241` tes SQLite `Archive|Elabel` / `4.405` asersi lulus, tes browser Chrome F01-R1 & JS Tom Select lulus, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

**Riwayat UX Arsip Bidang V2.2 (`dev/hydrogen-ux-arsip-bidang-v2`)** · [Laporan V1](docs/elabel/audit/2026-12-26-hasil-ux-arsip-bidang.md) · [Laporan Revisi V2/V2.1/V2.2 (F01–F05, F02-R1 & F02-R2)](docs/elabel/audit/2026-12-26-revisi-ux-arsip-bidang-v2.md) · Selesai pada worktree terisolasi `/tmp/sipat_ux_v2` (226/226 tes `Archive|Elabel` lulus dengan SQLite FK aktif, 3.840 asersi, tes JS F02-R1/F02-R2 lulus, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

Dokumen ini merupakan ringkasan eksekutif dan arsitektur tingkat tinggi (*High-Level Architecture Master*) untuk platform **SIPAT Terpadu**. 

> **🔗 REFERENSI TEKNIS UTAMA:**
> - Untuk rincian baris kode, detail controller/service, skema database lengkap per kolom, dan aturan teknis mendalam: **WAJIB merujuk ke [`AI_HANDOVER.md`](file:///home/arifhyde98/Projek/Aset_terpadu/AI_HANDOVER.md)** (*Single Source of Truth*).
> - Untuk alur dan protokol penambahan fitur baru: **WAJIB membaca [`ATURAN_PENAMBAHAN_FITUR.md`](file:///home/arifhyde98/Projek/Aset_terpadu/ATURAN_PENAMBAHAN_FITUR.md)**.

---

## 📑 Daftar Isi
1. [Project Overview](#1-project-overview)
2. [Tech Stack](#2-tech-stack)
3. [System Architecture & Core Patterns](#3-system-architecture--core-patterns)
4. [Folder Structure](#4-folder-structure)
5. [Database Architecture & Relations](#5-database-architecture--relations)
6. [Coding Conventions & Standards](#6-coding-conventions--standards)
7. [Frontend Rules & Design System](#7-frontend-rules--design-system)
8. [Existing Features & Implementation Status](#8-existing-features--implementation-status)
9. [Deployment & Operations](#9-deployment--operations)

---

## 1. Project Overview

- **Nama Project:** SIPAT Terpadu (Sistem Informasi Pertanahan Aset Tanah, Kendaraan Dinas, dan Labelisasi Dokumen).
- **Tujuan Utama:** Mengintegrasikan pengelolaan aset tanah (SIPAT), kendaraan dinas (E-RANDIS), serta sistem labelisasi dan pengarsipan fisik dokumen berharga (eLABEL) dalam satu platform terpadu, *real-time*, akuntabel, dan aman di lingkungan Pemerintah Daerah (Pemerintah Kabupaten Donggala).
- **Modul Utama:**
  1. **E-RANDIS (Modul Kendaraan Dinas):** Pendataan fisik, riwayat penggunaan/pemegang, pelacakan kondisi, audit trail mutasi, rekonsiliasi berkas BPKB, serta impor/ekspor data kendaraan dinas lintas OPD.
  2. **SIPAT (Modul Aset Tanah & Pertanahan):** Pengelolaan legalitas sertifikasi aset tanah KIB A, pencatatan histori progres pensertifikatan BPN, penerbitan dokumen resmi SKPT (Surat Keterangan Pendaftaran Tanah), audit rekonsiliasi sertifikat e-Label, peta GIS sebaran spasial, serta pusat pelaporan resmi 11/12 kolom.
  3. **eLABEL (Modul Labelisasi & Universal Dynamic Archive Engine):** Digitalisasi dan pengarsipan fisik dokumen berharga (BPKB Kendaraan, Sertifikat Tanah, dan Surat Penyerahan) ke dalam box arsip khusus. Dilengkapi cetak barcode label, manajemen BPKB keluar (*soft deleted & restore*), split/merge box, scan request/peminjaman dokumen, OCR/PDF Smart Extractor BPKB, serta mesin arsip dinamis multi-kategori berbasis form builder kustom JSON.
  4. **Modul Gedung & Bangunan (KIB C):** Pendataan inventaris bangunan dan gedung pemerintah daerah sesuai Permendagri No. 19/2016 jo. Permendagri No. 7/2024, pengamanan hukum tertaut ke tanah KIB A (SIPAT), dokumen perizinan PBG/IMB ke eLABEL, klasifikasi standarisasi rumah jabatan/dinas tipe Khusus s/d E, visualisasi peta GIS sebaran gedung, mesin AI Smart Semantic Import, dan pusat pelaporan KIB C resmi 18 kolom mPDF.
- **User Target & Tingkatan Akses:**
  - `Superadmin`: Developer / Administrator Root Global (akses seluruh sistem, sinkronisasi staging DB, dan konfigurasi master).
  - `Admin`: Pengelola Aset BPKAD / Administrator BMD Daerah (verifikasi target, kontrol data lintas instansi, dan ekspor laporan resmi).
  - `OPD`: Operator Pengelola Aset tingkat unit kerja instansi/dinas (Pengguna Barang, akses instansi induk).
  - `KPB`: Operator Kuasa Pengguna Barang (Sub-OPD seperti Puskesmas, UPTD, Bagian Setda, terisolasi ketat pada data unit kerjanya).
- **Status Project:** Production-Ready (Fase Pemeliharaan, Optimasi Performa, & Integrasi Terpadu).

---

## 2. Tech Stack

- **Framework Core:** Laravel 12
- **PHP Version:** PHP 8.2+
- **Database Engine:** MySQL / MariaDB (Teroptimasi indeks B-Tree) & PostgreSQL / Supabase Compatible
  - Seluruh migrasi Laravel Blueprint bersifat idempoten (`Schema::hasTable(...)`).
  - *Aturan Baku:* Dilarang keras mengeksekusi `migrate:fresh` atau `migrate:reset` pada environment aktif.
- **Asset Bundler:** Vite
- **UI Framework:** Bootstrap 5 (Disesuaikan secara terpusat via SCSS modular)
- **Library & Package Esensial:**
  - `Maatwebsite/Excel` (Laravel Excel): Pengolahan impor dan ekspor data massal (.xlsx, .csv).
  - `mPDF`: Render dokumen PDF formal server-side (Laporan KIB A, Laporan Kendaraan, Surat SKPT, dan Laporan Target Sertifikat).
  - `Leaflet.js`, `turf.min.js`, & `shp.js`: Rendering peta spasial interaktif GIS, batas poligon GeoJSON, dan Shapefile (.shp/.dbf).
  - `SweetAlert2`: Sistem peringatan interaktif, modal diff, dan konfirmasi aksi CRUD tunggal.
  - `Bootstrap Icons`: Ikonografi antarmuka terpadu (NPM/Vite lokal).
  - `@fontsource/plus-jakarta-sans`: Tipografi utama modern.
- **Artificial Intelligence Engine:**
  - **Unified AI Gateway (`UnifiedAiService`):** Orkestrasi multi-provider AI (OpenAI-Compatible / OpenRouter / 9router & Google Gemini) dengan auto-detection dan graceful fallback.
  - **OpenAI-Compatible Service (`OpenAiService`):** Koneksi ke gateway OpenRouter / 9router / DeepSeek / OpenAI via `OPENAI_API_KEY`.
  - **Google Gemini Cloud AI (`GeminiAiService`):** Menggunakan API model stabil Google Gemini (seperti `gemini-1.5-flash`) via `GEMINI_API_KEY`.
  - **Ollama Engine (`OllamaService`):** Fallback LLM lokal (seperti model `qwen2.5:7b`) untuk lingkungan tanpa koneksi internet langsung.
- **Deployment Target:** Server Lokal / VPS Linux (Nginx + PHP-FPM 8.2+ & MySQL/MariaDB).
- **CI/CD Pipeline:** GitHub Actions (`.github/workflows/deploy.yml`) memicu script `deploy.sh` via remote SSH Key pada branch `main`.

---

## 3. System Architecture & Core Patterns

- **Arsitektur Dasar:** Monolith (MVC Laravel) terintegrasi dengan pemisahan rute per modul di direktori `routes/`:
  - `routes/web.php` (Landing Page, Portal Publik Terpadu, Auth, User, AI Assistant, Health Check, & System Settings)
  - `routes/erandis.php` (Kendaraan Dinas, Rekon BPKB, & Laporan E-RANDIS)
  - `routes/sipat.php` (Aset Tanah, Target Pensertifikatan, Rekonsiliasi, SKPT, Master Wilayah, & Peta GIS)
  - `routes/elabel.php` (Katalog BPKB, BPKB Keluar, Sertifikat, Box Arsip, Smart Extractor, & Dynamic Archive)

- **Pola Desain & Integrasi Utama:**
  1. **Service Layer Pattern:** Memisahkan kalkulasi bisnis rumit dan query dari Controller ke kelas Service khusus:
     - `UnifiedAssetSearchService`: Layanan pencarian portal publik terpadu 3 modul dengan perlindungan privasi data.
     - `VehicleService`: Bisnis dan cache kendaraan dinas.
     - `AsetTanahService` (`App\Services\Sipat\`): Query katalog pertanahan (SQL Case NIBAR, query scopes, dan relasi kanonikal e-Label).
     - `ReportService`: Orkestrasi laporan modular E-RANDIS.
     - `LaporanService`: Mesin pengolah laporan KIB A resmi, resolusi judul 3 baris dinamis, dan penataan lembar pengesahan tanda tangan ganda.
     - `DynamicArchiveService` (`App\Services\Elabel\`): Engine formulir dan penyimpanan berkas arsip dinamis multi-lampiran.
     - `UnifiedAiService` & `OpenAiService`: Integrasi multi-provider AI (OpenRouter / 9router & Google Gemini) untuk floating widget asisten cerdas BMD.
  2. **Strategy & Registry Pattern (Modul Laporan E-RANDIS):**
     - Memetakan jenis laporan ke kelas strategi mandiri (`VehicleStatusReport`, `OpdAssetReport`, `DocumentValidityReport`, `DuplicateVehicleReport`) via `ReportRegistry`.
     - Mendukung pemisahan sumber data riil (`vehicles`) vs data e-BMD (`ebmd_vehicles`).
  3. **Master OPD Tunggal Terpadu (`opds`):**
     - Konsolidasi seluruh master instansi ke dalam 1 tabel tunggal `opds` sebagai *single source of truth* untuk seluruh modul (SIPAT, Bangunan, E-RANDIS, eLABEL, Arsip Dinamis).
     - Menghapus kompleksitas tabel jembatan `opd_mappings` dan tabel `opd` lama (dialihkan ke `opd_mappings_legacy_backup` dan `opd_legacy_backup`).
     - Dukungan penuh hierarki Sub-OPD (Kuasa Pengguna Barang) untuk modul pertanahan dan bangunan via kolom `sub_opd_id`.
     - Backward compatibility terjamin lewat proxy `OpdSipat extends Opd` dan alias relasi Eloquent `opdSipat()` serta `opdRelation()`.
   4. **Data Isolation (Tenant Isolation):**
      - E-RANDIS: Implementasi `TenantScope` (Global Scope) pada model `Vehicle` dan `EbmdVehicle`. Jika `opd_id` bernilai null, sistem mengunci akses (*fail-safe*).
      - SIPAT: Mengadopsi arsitektur multi-tenancy ketat sesuai blueprint E-RANDIS via `TenantScope` global pada `AsetTanah`, isolasi mutasi data lewat `checkAsetOwnership()` controller guard, validasi form request terkunci (`StoreAsetTanahRequest`, `UpdateAsetTanahRequest`, `BulkStoreProsesRequest`), pembatasan form input UI Blade berbasis akun instansi, dan isolasi filter laporan/target capaian.
      - eLABEL: Akses penuh modul eLABEL (rute, controller, menu navigasi, dan konteks AI) dikunci eksklusif untuk `superadmin` dan `admin` (Admin Aset/BMD), dengan `Dynamic/ArchiveTypeController` khusus `superadmin`.
  5. **Observer Pattern & Audit Trail Terpadu:**
     - `VehicleObserver`, `UserObserver`, dan `OpdObserver` menangani perekaman snapshot data sebelum (`old_data`) dan sesudah (`new_data`) ke tabel `activities`.
     - Sanitasi otomatis membersihkan data kredensial (`password`, `plain_password`, `remember_token`).
     - Modul SIPAT menggunakan helper `Activity::logSipat()`, dan modul eLABEL mencatat ke `elabel_activity_logs`.
  6. **Autentikasi dan otorisasi Laravel 12**
     - Seluruh controller menggunakan interface `HasMiddleware` dengan deklarasi `new Middleware('auth')` dan `new Middleware('role:superadmin,admin')`.
     - Middleware SSO dan alias `sso` dihapus pada rilis 26 Desember 2026.
     - Superadmin dan Admin memegang otoritas penuh mutasi kritis; pengguna ber-role OPD berstatus *read-only* pada master data dan target penetapan.
  7. **Bidirectional Cross-Module Integrity (SIPAT ↔ eLABEL):**
     - Sinkronisasi dua arah otomatis antara data aset tanah KIB A (`AsetTanah`) dan sertifikat fisik e-Label (`ElabelSertifikat`) untuk luas fisik tanah serta instansi kepemilikan OPD via `AsetTanahObserver` dan `ElabelSertifikatObserver`.
     - Didukung utilitas terminal: `php artisan sipat:sync-luas-sertifikat` dan `php artisan sipat:sync-opd-sertifikat {--dry-run}`.

---

## 4. Folder Structure

Struktur direktori proyek mengadopsi arsitektur modular yang rapi:

```text
Aset_terpadu/
├── app/
│   ├── Enums/            # Nilai enum statis (UserRole, VehicleStatus, VehicleCondition).
│   ├── Http/
│   │   ├── Controllers/
│   │   │   ├── Admin/    # Controller sistem & administrasi (User, Profile, Setting, Backup, Activity, AuditLogs).
│   │   │   ├── Bangunan/ # Controller modul bangunan/gedung (KIB C).
│   │   │   ├── Elabel/   # Controller pengarsipan & Dynamic Archive (Bpkb, Sertifikat, Box, Smart Extractor).
│   │   │   ├── Erandis/  # Controller kendaraan dinas & laporan (Vehicle, VehicleType, Report, ReportSetting, SubOpd).
│   │   │   ├── Master/   # Controller data master lintas modul (MasterData, Wilayah, OpdMapping, MasterSipatOpd, StatusProses, KopSettings).
│   │   │   ├── Sipat/    # Controller pertanahan (AsetTanah, Dashboard, Import, TargetSertifikat, Surat, Laporan, Peta, Rekonsiliasi).
│   │   │   └── ...       # Controller root (Auth, LandingPage, AiAssistant, HealthCheck).
│   │   ├── Middleware/   # Middleware aplikasi, CheckRole, dan SsoAuthenticate.
│   │   └── Requests/     # FormRequest validasi terpusat (Admin/, Bangunan/, Elabel/, Erandis/, Sipat/, dan Shared).
│   ├── Models/           # Model Eloquent (Vehicle, AsetTanah, Opd, SubOpd, OpdSipat, OpdMapping, SuratSkpt, dsb).
│   │   ├── Elabel/       # Model khusus eLABEL (ElabelBpkb, ElabelBox, ElabelLoan, dll).
│   │   └── Dynamic/      # Model Universal Dynamic Archive (ArchiveType, ArchiveBox, ArchiveItem, dll).
│   ├── Observers/        # Observer database (VehicleObserver, UserObserver, OpdObserver, AsetTanahObserver, dll).
│   ├── Reports/          # Kelas Strategy, Registry, dan Export Excel laporan E-RANDIS.
│   └── Services/         # Lapisan logika bisnis inti.
│       ├── Bangunan/     # Service khusus Bangunan KIB C.
│       ├── Elabel/       # Service khusus eLABEL (DynamicArchiveService, ElabelDuplicateService).
│       ├── Erandis/      # Service khusus E-RANDIS (VehicleService, VehicleImport, VehicleQuery, ReportService, dll).
│       ├── Sipat/        # Service khusus SIPAT (AsetTanahService, SipatService, LaporanService).
│       └── ...           # Shared Service (UnifiedAssetSearchService, GeminiAiService, OllamaService).
│
├── database/
│   ├── migrations/       # Skema migrasi idempoten (Schema::hasTable).
│   └── seeders/          # Database seeders (ReportSettingSeeder, DynamicArchiveSeeder, dll).
│
├── resources/
│   ├── sass/             # SCSS Modular (7-1 Pattern):
│   │   ├── components/   # Tombol, Kartu, Tabel, Modal Bouncy, & _vanilla-touches.scss.
│   │   ├── abstracts/    # Variabel warna & mixins.
│   │   └── app.scss      # Titik masuk utama kompilasi SCSS.
│   ├── js/               # Inisialisasi Vite, Leaflet, SweetAlert2, dan script interaktif.
│   └── views/
│       ├── elabel/       # Template Blade modul pengarsipan dokumen fisik & dinamis.
│       ├── sipat/        # Template Blade modul pertanahan KIB A, peta, & laporan resmi.
│       ├── reports/      # Template Blade pratinjau & PDF laporan kendaraan dinas.
│       ├── layouts/      # Layout bersama & partials (ai-floating-widget, sidebar, footer).
│       └── ...           # Landing page, dashboard, dan halaman autentikasi.
│
├── routes/
│   ├── web.php           # Portal publik, autentikasi, AI assistant, health-check, dan pengaturan sistem.
│   ├── erandis.php       # Rute manajemen kendaraan dinas & rekon BPKB.
│   ├── sipat.php         # Rute manajemen pertanahan SIPAT, rekap OPD, & target sertifikat.
│   └── elabel.php        # Rute pengarsipan eLABEL & e-Arsip dinamis.
│
└── storage/
    └── app/public/       # Berkas upload fisik (avatar, scan PDF, KOP surat, dan lampiran arsip).
```

---

## 5. Database Architecture & Relations

### 5.1 Skema Relasional Modul Terpadu
- **Master OPD Terpadu:** Tabel tunggal `opds` menaungi seluruh aset dan dokumen lintas modul (`id`, `nama`, `singkatan`, `alamat`, `aktif`). Tabel legacy `opd` dan `opd_mappings` dipensiunkan dan dibackup ke `opd_legacy_backup` serta `opd_mappings_legacy_backup`.
- **Pertanahan (SIPAT):**
  - `aset_tanah` terhubung ke `opds` via `opd_id` dan `sub_opds` via `sub_opd_id`, dilengkapi kolom koordinat GPS (`lat`, `lng`), `geojson` batas poligon, dan relasi wilayah `kecamatan_id` & `desa_id`.
  - `sipat_target_sertifikat` mencatat target pensertifikatan tahunan yang berelasi dengan `aset_tanah`.
  - `status_proses` mencatat master status tahapan proses sertifikat BPN.
  - `kategori_proses` & `kategori_status_pivot`: Pengelompokan dinamis kategori proses BPN dengan saklar pengecualian target tahunan (`exclude_target`) dan penyertaan aset belum diproses (`includes_unprocessed`).
  - `proses_aset` mencatat histori langkah pensertifikatan BPN yang menunjuk ke `aset_tanah`.
  - `surat_skpt` mencatat berkas Surat Keterangan Pendaftaran Tanah yang terhubung ke `aset_tanah` serta pejabat pengesah (camat, kepala desa, dan pemohon).
- **Pengarsipan Berkas Fisik (eLABEL):**
  - `elabel_bpkb` dan `elabel_sertifikat_tanah` menunjuk ke box arsip fisiknya (`elabel_boxes` / `elabel_sertifikat_boxes`) dan terhubung ke `opd` (`sipat_opd_id`) untuk kepemilikan dokumen. Khusus `elabel_sertifikat_tanah`, model `ElabelSertifikat` memiliki relasi kanonikal `asetTanah()` (`nibar = kode_aset`) dengan sinkronisasi luas tanah dan kepemilikan OPD dua arah otomatis.
  - `elabel_bpkb_deletes` mencatat histori berkas BPKB keluar (*soft deleted*).
  - `elabel_loans` mengelola peminjaman/request scan berkas fisik oleh OPD dengan persetujuan admin.
- **Universal Dynamic Archive Engine (e-Arsip Dinamis):**
  - `archive_types`: Master tipe arsip dengan form builder kustom berbasis skema JSON (`schema_fields`).
  - `archive_boxes`: Box penyimpanan fisik dinamis universal dengan kode barcode otomatis (`BOX-{KODE}-{NUM}`).
  - `archive_items`: Data berkas arsip dengan metadata fleksibel (`metadata` JSON) dan berkas scan PDF utama.
  - `archive_attachments`: Multi-lampiran dokumen pendukung.
  - `archive_loans`: Alur permohonan pinjam berkas fisik dan scan berkas dinamis.
- **Akun & Kredensial:**
  - `users` menyimpan akun pengguna, dilengkapi kolom `plain_password` terenkripsi dua arah (AES-256 via cast `encrypted`) untuk kebutuhan distribusi akun ke OPD oleh Superadmin.

### 5.2 Strategi Pengindeksan (*Indexing Strategy*)
Indeks B-Tree diterapkan secara presisi pada kolom kunci asing dan filter pencarian: `opd_id`, `sipat_opd_id`, `box_id`, `archive_type_id`, `kecamatan_id`, `kode_aset`, nomor plat polisi, serta kolom status operasional guna menjaga latensi kueri tetap di bawah 100ms pada dataset besar.

---

## 6. Coding Conventions & Standards

1. **Implicit Route Model Binding:** Seluruh controller di modul SIPAT (`AsetTanahController`, dll) dan eLABEL wajib menggunakan Route Model Binding (contoh: `AsetTanah $aset`, `SuratSkpt $skpt`) agar kode controller ringkas dan deklaratif.
2. **Validasi Terpusat (Form Request):** Seluruh input formulir wajib divalidasi melalui kelas `FormRequest` terpisah (seperti `StoreVehicleRequest`, `StoreSuratSkptRequest`). Dilarang menggunakan validasi *inline* mentah `$request->all()`.
3. **Strict Type Declarations:** Semua method controller, service, dan repository wajib mendeklarasikan tipe parameter dan *return type* secara eksplisit.
4. **Bahasa Indonesia Baku (Dokumentasi & UI):** Seluruh blok PHPDoc, label antarmuka, notifikasi SweetAlert2, dan judul tabel ditulis dalam Bahasa Indonesia baku yang profesional.
5. **Idempoten & Non-Destructive Migrations:** Modifikasi skema tabel selalu menggunakan pengecekan keberadaan tabel/kolom (`Schema::hasTable`, `Schema::hasColumn`).

---

## 7. Frontend Rules & Design System

- **Palet Warna Formal Instansi:**
  - Warna Dominan: **Navy (`#1E40AF`)**, Putih Bersih, dan Slate Gray yang stabil dan berwibawa.
  - Tidak menggunakan warna neon atau skema warna yang merusak citra formal pemerintahan.
- **Sentuhan Mikro & Animasi Premium ([`_vanilla-touches.scss`](file:///home/arifhyde98/Projek/Aset_terpadu/resources/sass/components/_vanilla-touches.scss)):**
  1. Elevasi Kartu Halus (`.hover-elevate`): Kartu statistik terangkat `translateY(-5px)` dengan bayangan lembut saat disentuh kursor.
  2. Dropdown Liquid Smooth (`.dropdown-menu`): Animasi transisi meluncur lembut dari atas (`translateY(12px)`).
  3. Efek Sapuan Kilat (`.btn-premium-glow`): Sapuan kilatan cahaya metalik halus pada tombol aksi utama.
  4. Skeleton Shimmer (`.skeleton-shimmer`): Kerangka visual berkilau untuk feedback loading data AJAX.
  5. Bouncy Liquid Modal (`.modal`): Dialog modal mengembang elastis dengan kurva transisi mewah.
  6. Glassmorphism Navbar (`#navbar-main`): Panel kaca semi-transparan (`blur(12px)`) saat halaman digulir.
- **Format Tampilan Data:**
  - Mata Uang: Format rupiah akuntansi baku (`Rp 150.000.000`).
  - Identitas Aset: Plat nomor kendaraan, NIBAR, dan kode register menggunakan font monospace (`.plate-number`).
- **Ergonomi & Aksesibilitas:**
  - Kolom pertama tabel penting dikunci (`position: sticky`) pada perangkat seluler.
  - Header tabel laporan menggunakan latar solid (`--bs-tertiary-bg`) agar tidak tembus pandang saat digulir vertikal.
  - Konfirmasi hapus konsisten menggunakan modal SweetAlert2 tunggal (menghapus konfirmasi bawaan browser ganda).

---

## 8. Existing Features & Implementation Status

Seluruh fitur berikut telah selesai diimplementasikan (**DONE**) dan beroperasi penuh di lingkungan produksi:

### 8.1 Modul E-RANDIS (Kendaraan Dinas)
| Fitur | Status | Deskripsi & Implementasi |
|---|:---:|---|
| **Manajemen Kendaraan (CRUD)** | `DONE` | Pengelolaan data kendaraan dinas, filter status operasional & kondisi fisik, plat nomor unik, modal CRUD tersentralisasi, dan pembatasan isolasi `TenantScope` OPD. |
| **AI Smart Import Excel** | `DONE` | Impor data massal cerdas via `VehicleImport` dengan pencocokan kesamaan semantik header Excel, pratinjau 3 sampel baris, dan eksekusi aman berbasis `import_token`. |
| **Diagnosis & Resolusi Duplikasi** | `DONE` | Algoritma deteksi duplikasi komprehensif pada Data Real & e-BMD (suffix `(2)`, plat identik, nomor rangka identik, dan nomor mesin identik) dengan aksi konsolidasi/merge data aman. |
| **Sanitasi Identifier & Tukar Posisi** | `DONE` | Fitur 'Generate' pembersihan massal karakter khusus nomor rangka/mesin dan perbaikan posisi tertukar dengan isolasi target tabel (`real` dan `ebmd`). |
| **Rekonsiliasi BPKB Kendaraan** | `DONE` | Fitur verifikasi silang kepemilikan berkas fisik BPKB di eLABEL dengan data inventaris fisik kendaraan di E-RANDIS (`/vehicles/rekon-bpkb`). |
| **Rekonsiliasi Kendaraan 3-Arah (e-BMD ↔ Fisik ↔ BPKB)** | `DONE` | Rekonsiliasi segitiga terpadu di menu Pengaturan (`/settings/rekon-kendaraan`) dengan pembersihan & normalisasi karakter khusus (`*`, `-`, `.`, `/`, spasi), pencocokan berbasis No. Rangka, No. Mesin, No. Polisi, ekspor CSV UTF-8 BOM, serta inisialisasi NIBAR individual maupun batch ke master e-BMD, Real Fisik, dan BPKB e-Label secara aman & transaksional (`DB::transaction`). |
| **Modul Laporan Modular** | `DONE` | Format laporan fleksibel berbasis Strategy Pattern (Status, Distribusi OPD, STNK, Duplikasi), kolom jenis kendaraan, No. Mesin, dan No. Rangka terpadu, pratinjau AJAX, cetak browser, Excel, dan PDF mPDF ber-chunking. |

### 8.2 Modul SIPAT (Administrasi Pertanahan)
| Fitur | Status | Deskripsi & Implementasi |
|---|:---:|---|
| **Master Aset Tanah (CRUD)** | `DONE` | Pendataan lengkap tanah daerah KIB A, luas m², peruntukan, dasar & harga perolehan, koordinat GPS, serta batas poligon spasial. |
| **Tanah Belum / Tak Tercatat** | `DONE` | Pengelolaan tanah usulan non-KIB A, generate NIBAR sementara format `DRAFT-YYYYMMDD-XXXX`, dan promosi status ke NIBAR resmi oleh Superadmin/Admin. |
| **Target Pensertifikatan & GIS Map** | `DONE` | Penetapan KPI target sertifikasi tahunan, 5 kotak metrik ringkasan (Total Target, Belum Diproses, Sedang Proses, Realisasi, Capaian %), filter 3 arah, ekspor Excel & PDF resmi, dan visualisasi spasial Leaflet GIS. |
| **Rekonsiliasi Sertifikat SIPAT vs eLABEL** | `DONE` | Audit silang pencocokan NIBAR aset tanah bersertifikat di SIPAT dengan fisik berkas sertifikat yang tersimpan di eLABEL (`/sipat/rekonsiliasi`). |
| **Progres Pensertifikatan BPN (CRUD)** | `DONE` | Pencatatan, pembaruan, dan penghapusan rekam jejak tahapan pengurusan sertifikat BPN (Pengukuran, PBT, SK, hingga Terbit Sertifikat) dengan otorisasi multi-tenancy OPD/KPB dan audit trail. |
| **Modul Surat Tanah (SKPT)** | `DONE` | Pembuatan Surat Keterangan Pendaftaran Tanah resmi dengan integrasi data pejabat pengesah (camat & kepala desa) serta ekspor mPDF, Word (.docx), dan cetak langsung. |
| **Peta Interaktif Spasial** | `DONE` | Visualisasi interaktif sebaran marker dan poligon GeoJSON bidang tanah di wilayah Kabupaten Donggala. Rendering engine `renderMapFeatures` dengan adaptive zoom switching (poligon pada zoom ≥15, circle marker pada zoom <15), filter OPD & Status BPN real-time, drawer detail aset slide-over (desktop) / bottom sheet (mobile), navigasi rute GPS real-time (OpenRouteService), alat ukur jarak & luas spasial (Turf.js) dengan toast feedback, impor massal SHP/GeoJSON, ekspor GeoJSON, toggle label aset permanen, 4 basemap layer, FAB mobile, dark mode support, dan breadcrumb navigasi. |
| **Impor Aset Tanah & Status BPN** | `DONE` | Modal impor 2 tab: Unggah aset baru dan pembaruan massal tahapan status proses sertifikasi BPN via template Excel resmi. |
| **Widget Distribusi OPD (Breakdown)** | `DONE` | Widget dashboard Top 5 OPD dengan doughnut chart representasi 100%, multi-segment progress bar, breakdown status (Bersertifikat, Proses, Belum), dan link filter cepat. |
| **Tabel Sebaran Aset per OPD & Wilayah** | `DONE` | Rekapitulasi komprehensif seluruh 54 OPD dan 16 Kecamatan di Dashboard SIPAT, dilengkapi live search JavaScript, progres bar sertifikasi, dan footer total akumulasi. |
| **Pusat Laporan & Ekspor 11/12 Kolom** | `DONE` | Format cetak standar Pemkab Donggala 11 kolom dan 12 kolom dinamis (sub-kolom `No. Sertifikat` terhubung ke e-Label), antarmuka web modern 2-kolom (`.report-shell`) dengan kartu ringkasan dan kartu aksi ekspor, mesin judul dinamis 3 baris (mode auto/master/manual), ekspor Excel streaming, serta pengesahan penanda tangan ganda (*Dual Signatories*) berdampingan yang terintegrasi dengan Master KOP Surat Pemda (`/master-data/kop-surat`). |
| **Ekspor Presisi Data Aset Tanah** | `DONE` | Integrasi kueri kanonikal tunggal `buildAsetQuery` pada tombol ekspor data aset tanah (`.xlsx` & `.pdf`), menjamin data hasil ekspor 100% presisi dan identik terhadap filter aktif (OPD, Kecamatan, Kategori Status, Status BPN multi-centang, Pencarian cepat, dan Urutan/Sort). |
| **Filter Status Terpadu (SSoT Master Status)** | `DONE` | Sentralisasi relasi kategori filter terhadap Master Status Proses (`StatusProses::CATEGORY_MAP` & `SPECIAL_CATEGORIES`), otomatisasi sinkronisasi penambahan status baru dari master tanpa edit kode, serta proteksi integritas pengecualian Target Pensertifikatan (`whereDoesntHave('targetSertifikat')`). |
| **Filter Desa & Kelurahan Terpadu** | `DONE` | Penambahan filter wilayah desa/kelurahan (`desa_id`) pada katalog data aset tanah dan pusat laporan KIB A yang selaras dengan master data 167 desa & 9 kelurahan se-Kabupaten Donggala. Dilengkapi opsi `[Tanpa Desa / Kosong]` (`whereNull`), deteksi kata kunci pada pencarian cepat, sinkronisasi dinamis dua arah (*Two-Way Dynamic Sync*) terhadap dropdown kecamatan, dan pengawalan otomatis saat ekspor Excel/PDF. |
| **Master Kategori & Status Dinamis** | `DONE` | Pengelolaan kategori proses dan status BPN dinamis 2-tab (`/master-data/status-proses`) dengan antarmuka enterprise (*Segmented Control*, sinkronisasi URL state `?tab=kategori`, tombol aksi ergonomis sentuh 36px+, visual chip `Ex-Target`, proteksi gembok visual `is_system`, dan form modal multi-kategori *2-column grid cards*), saklar `exclude_target` (mengecualikan aset target pensertifikatan tahun berjalan) dan `includes_unprocessed` (menyertakan aset tanpa riwayat proses), serta integrasi otomatis ke filter katalog aset tanah. |
| **Master Nama Aset Tanah (KIB A)** | `DONE` | Sentralisasi pemilihan nama dan klasifikasi aset tanah via master data terpadu (`master_nama_aset` & kolom `nama_aset_id` pada `aset_tanah`). Dilengkapi antarmuka manajemen CRUD di `/master-data/nama-aset`, saklar aktif/nonaktif, integrasi form transaksi `create`, `edit`, dan pendaftaran tanah belum tercatat (`tanah-tak-tercatat`), proteksi hapus dependensi relasi, serta sinkronisasi dua arah (*Two-Way Sync*) dengan kolom string warisan `nama_aset` untuk menjamin zero breaking changes pada laporan dan pencarian legacy di lingkungan production. |
| **Modernisasi UI/UX Master Wilayah (Tab Desa/Kel)** | `DONE` | Pembaruan komponen UI/UX tab Desa/Kelurahan pada `/master-data/wilayah`: Filter Bar real-time (pencarian nama/kecamatan, filter kecamatan, filter jenis: All/Desa/Kelurahan, tombol tambah), Control Bar (statistik cepat & aksi massal / Bulk Actions), tabel data modern (checkbox massal, penomoran terpaginasi, badge jenis terformat Desa vs Kelurahan, tombol aksi ikonik dengan hover bahaya), serta Paginasi Komprehensif (navigasi halaman `< >`, indikator *Page X of Y*, dan rows per page: 10, 25, 50, 100) terintegrasi dengan endpoint bulk delete `master.desa.bulkDestroy`. |

### 8.3 Modul eLABEL (Pengarsipan Dokumen & Dynamic Archive)
| **[Seeder BMD Arsip Bidang](docs/elabel/seeder-bmd.md)** | `DONE` | Tersedia 25 jenis dokumen beserta kolom dinamis dan 22 templat kegiatan untuk Unit 1. Pemasangan manual melalui pratinjau dan pemeriksaan hak petugas. Status ini mencatat kesiapan kode, pemasangan data dilakukan terpisah. |
| **Katalog & Box BPKB** | `DONE` | Penyimpanan fisik berkas BPKB ke dalam box arsip, paginasi dinamis & optimasi query N+1 (eager loading `opdSipat`, kontrol `per_page`: 15, 25, 50, 100, Semua), sistem filter form terpadu (Status PDF: *Belum Ada PDF* / *Sudah Ada PDF*, Box, Tahun, OPD, Status Ketersediaan, Status NIBAR, & Pencarian Teks), panel kolapsibel filter lanjutan (`#advancedFilters`) dengan auto-expand state, pemangkasan teks aman (*text-truncate* + tooltip) pada kolom Pemegang/Dinas, grup tombol aksi sebaris (`white-space: nowrap`), kapitalisasi otomatis input plat nomor, integrasi pencarian cepat dropdown OPD (*TomSelect*), chip indikator filter aktif, ekspor Excel terfilter sinkron, pencetakan label barcode box, modernisasi fitur **Lihat Data (Detail)** dan **Edit Data** menjadi *Single Reusable Modal* (`#modalDetailBpkb` & `#modalEditBpkb`) berbasis pengikatan dataset instan (`data-bpkb`) tanpa reload halaman, serta **Peningkatan UX Pencarian Terpadu** (tombol bersihkan kata kunci instan `[x]`, pintasan keyboard `/` & `Ctrl+K`, pembatalan tombol `Escape`, penyorotan kata kunci `<mark>` pada baris hasil tabel, dan empty state pencarian bersahabat). |
| **Katalog BPKB Keluar (*Soft Deleted*)** | `DONE` | Modul pencatatan arsip BPKB keluar dengan transaksi DB, pelestarian relasi `sipat_opd_id`, validasi dokumen pendukung (`max:5MB`), halaman detail (`bpkb_deleted/show.blade.php`), ekspor Excel terfilter, serta fitur pemulihan (*restore*) ber-retensi audit (`restored_at`, `restored_by`, `restore_note`) tanpa menghapus riwayat keluar (`/elabel/bpkb-deleted`). |
| **Smart BPKB PDF Extractor & OCR** | `DONE` | Pemindaian otomatis dokumen PDF BPKB pada server/PC lokal dengan pencocokan nopol 100% presisi, proteksi berkas ganda, pratinjau PDF tab baru, dan verifikasi dry-run. |
| **Silent Background OCR Staging & Selective Review BPKB** | `DONE` | Pemindaian asinkron senyap dokumen scan PDF BPKB di latar belakang server (Command: `php artisan elabel:bpkb-scan-worker`) dengan penampungan ke tabel transit `elabel_bpkb_ocr_staging`. Dilengkapi indikator banner review cepat, badge pada baris BPKB, tombol pemicu scan on-demand pada Modal Edit, serta Modal Review berdampingan (PDF Viewer di sisi kiri & tabel checklist selektif interaktif di sisi kanan) untuk menerapkan data hasil bacaan AI ke database produksi secara aman (*zero destructive & human-in-the-loop*). |
| **Sertifikat Tanah Fisik & Box** | `DONE` | Penyimpanan fisik sertifikat tanah, sinkronisasi otomatis luas tanah dan kepemilikan instansi OPD dua arah dengan modul SIPAT, operasi split/merge box, impor Excel, penguncian OPD form edit sesuai KIB A, serta audit command `sipat:sync-opd-sertifikat`. |
| **Surat Penyerahan Dokumen & Box** | `DONE` | Administrasi berita acara penyerahan fisik berkas aset dan penataan box arsip terkait (`/elabel/surat-penyerahan`). |
| **Peminjaman Fisik & Request Scan BPKB** | `DONE` | Layanan ganda pada `/elabel/peminjaman` untuk **Request Scan PDF ber-watermark** (`scan_digital`) dan **Peminjaman Fisik BPKB** (`pinjam_fisik`) dengan perubahan status `Tersedia` ↔ `Dipinjam`, jadwal pinjam/target kembali & indikator keterlambatan (*overdue*), unggah tanda terima pinjam/kembali (`ba_pinjam_path`, `ba_kembali_path`), serta alur pengembalian (`/elabel/peminjaman/{id}/return`). |
| **Universal Dynamic Archive Engine** | `DONE` | Mesin e-Arsip dinamis multi-kategori dengan form builder kustom berbasis skema JSON, manajemen box universal barcode (`BOX-{KODE}-{NUM}`), viewer scan PDF, multi-lampiran, layanan peminjaman berkas, integrasi menu otomatis sidebar & mobile nav dengan caching terversi tanpa beban database, serta proteksi menu dan form builder terpusat khusus untuk role **Superadmin**. |

### 8.4 Modul Gedung & Bangunan (KIB C)
| Fitur | Status | Deskripsi & Implementasi |
|---|:---:|---|
| **Katalog Inventaris Bangunan (KIB C)** | `DONE` | Pengelolaan data inventaris gedung pemerintah daerah sesuai Permendagri No. 19/2016 jo. Permendagri No. 7/2024, relasi KIB A, foto fisik, dokumen PBG/IMB, dan filter multi-tenancy. |
| **Hapus Semua Data Bangunan (Truncate)** | `DONE` | Fitur pengosongan data massal di `/bangunan/truncate` dengan modal konfirmasi SweetAlert2 ganda dan loading state. Menghapus berkas fisik lampiran (`storage/bangunan/foto` & `storage/bangunan/dokumen`), mengosongkan tabel `aset_bangunan`, mereset cache statistik, dan mencatat jejak audit `activities`. Mendukung isolasi multi-tenancy OPD. |
| **AI Smart Semantic Import** | `DONE` | Impor fleksibel berkas Excel multi-sheet Simda/SIPD ke tabel `aset_bangunan` dengan analisis pencocokan sinonim semantik KIB C (`similar_text >= 65%`). |
| **Peta Spasial GIS Gedung** | `DONE` | Visualisasi interaktif sebaran gedung & bangunan se-Kabupaten Donggala dengan 4 basemap layer, marker clusters, drawer detail, dan filter wilayah/kondisi. |
| **Pusat Pelaporan KIB C (18 Kolom)** | `DONE` | Format cetak dokumen resmi KIB C standar Permendagri 18 kolom dengan ekspor PDF via mPDF dan tanda tangan ganda KOP surat pemda. |

### 8.5 Portal Terpadu, Asisten AI & Fitur Lintas Modul
| Fitur | Status | Deskripsi & Implementasi |
| **Asisten Pintar AI & Gateway Hub** | `DONE` | Floating widget interaktif di seluruh halaman internal untuk Q&A regulasi BMD dan analisis data aset via `UnifiedAiService` & `AiContextRetrieverService` (RAG read-only terisolasi). Menyuntikkan statistik riil (kendaraan, tanah, BPKB, OPD) & posisi halaman dengan batasan mutlak STRICT READ-ONLY (kebal manipulasi/penghapusan data). Mendukung multi-provider OpenAI-Compatible (9Router, OpenRouter, DeepSeek, Groq, OpenAI resmi) dan Google Gemini Cloud dengan auto-detection & graceful fallback. |
| **Antarmuka Pengaturan AI Terpusat (`/settings/ai`)** | `DONE` | Dedicated UI khusus Superadmin untuk konfigurasi engine AI, pilihan provider aktif, Base URL, API Key masking, nama model, timeout, kustomisasi system prompt persona, preset 1-klik (9Router, OpenRouter, DeepSeek, Groq, OpenAI), proteksi anti-SSRF, rate-limiting, dan fitur AJAX Live Test Connection langsung dari browser. |
| **Unified Asset Portal & Search** | `DONE` | Portal pencarian publik landing page lintas 3 modul (Kendaraan, Tanah, Arsip) via `UnifiedAssetSearchService`, proteksi data privat, dan statistik live berbasis cache. |
| **Landing Sebaran OPD & Kecamatan** | `DONE` | Dua diagram Donut interaktif berdampingan di halaman muka dengan modal pop-up interaktif full-featured (tabel 54 OPD & 16 Kecamatan tanpa memenuhi halaman). |
| **Master OPD Terpadu (Tunggal)** | `DONE` | Konsolidasi master instansi ke tabel tunggal `opds` dengan dukungan Sub-OPD (`sub_opds`) untuk seluruh modul (SIPAT, Bangunan, Kendaraan, e-Label), badge counter terpadu, dan merger aman lintas entitas. |
| **Navigasi Sidebar & Pengaturan Terpadu** | `DONE` | Penataan ulang struktur navigasi sidebar & mobile drawer menjadi arsitektur satu pintu: modul aset murni untuk operasional, grup **Master Data Terpadu** (OPD, Sub-OPD, Wilayah, Klasifikasi, Import) dan **Pengaturan Sistem** (User, Konfigurasi, Cetak, KOP, Backup, Log) khusus Admin/Superadmin tanpa duplikasi menu. |
| **Audit Trail / Log Aktivitas Terpadu** | `DONE` | Tahap 1A dan [B1](docs/audit/riwayat-aktivitas/1B/17-INTEGRASI-B1.md) terintegrasi. B1 membatasi akses log lama, memisahkan cache dashboard menurut unit, memblokir pembersihan eLABEL dan menjaga konsistensi penghapusan pengguna. Tahap 1A menyediakan pembacaan *read-only* terpusat via `ActivityLogService` (Two-Phase Top-K `49.72 ms` di 10k / `124.07 ms` *steady-state* di 100k tanpa migrasi; pencarian anti-oracle Set A/B *keyset-streaming* konsisten melampaui 5.000 kandidat dengan *fail-closed* `50.000`), sanitasi inline khusus kunci sensitif (awalan kalimat/JSON/query), pemisahan aksi eksplisit dari label payload netral, penonaktifan `DELETE /activities/clear` (`403`), detail tersanitasi `GET /activities/{source}/{id}` (`private, no-store`), guard transisi modal `hidden.bs.modal`, dan `IsolatedDatabaseGuard` ber-probe PDO tulis + penolakan URL/`read`/`write`. |

### 8.6 Modul Administrasi Sistem & Keamanan
| Fitur | Status | Deskripsi & Implementasi |
|---|:---:|---|
| **Replikasi Staging Real-Time (SSE)** | `DONE` | Utilitas sinkronisasi basis data dari `db_sipat_terpadu` ke `db_sipat_staging` berbasis Server-Sent Events (SSE) streaming per-tabel yang bebas dari batas timeout HTTP. |
| **Manajemen Pengguna & Kredensial** | `DONE` | Pengelolaan akun pengguna, modal kredensial interaktif dengan tombol mata (`bi-eye`), penyimpanan terenkripsi dua arah (AES-256 via cast `encrypted`), 1-klik salin akun, dan reset password otomatis. |
| **Master KOP Surat & Pejabat Pemda** | `DONE` | Pengaturan terpusat KOP surat resmi instansi, spesimen nama/NIP dua pejabat penanda tangan, titimangsa, dan logo daerah di `/master-data/kop-surat`. |
| **Monitoring API & Health Check** | `DONE` | Endpoint pengecekan status server dan kesehatan koneksi basis data di `/api/health-check`. |
| **Pengerasan Keamanan & Otentikasi** | `DONE` | Penutupan rute registrasi publik (`/register`), pemasangan rate-limiting throttle (5 req/menit) pada login & reset password, pembersihan password default `admin123` dari seeder & migrasi, serta penyediaan CLI command `sipat:reset-superadmin`. |
| **Penguncian RBAC Modul eLABEL** | `DONE` | Seluruh rute (`/elabel/*`), 15 controller eLABEL, menu navigasi (sidebar, mobile bottom-nav, horizontal topbar), `DynamicArchiveService`, dan konteks AI eLABEL dikunci khusus untuk `superadmin` dan `admin` (BMD); role `opd` dan `kpb` diblokir otomatis. |
| **Penguatan RBAC Prioritas 1** | `DONE` | Penguncian `/settings` ke `superadmin`, pemasangan `auth` + isolasi tenant (`scopeForUser` & `authorizeOwnership`) pada `KendaraanPinjamPakai`, pembatasan import kendaraan ke `superadmin,admin`, serta penutupan bypass `nibar_list` pada bulk proses BPN SIPAT. |

---

## 9. Deployment & Operations

1. **Simbolik Tautan Storage:**
   Jalankan perintah ini setelah instalasi pertama di server baru untuk membuka akses berkas publik:
   ```bash
   php artisan storage:link
   ```
2. **Izin Tulis Direktori (File Permissions):**
   Pastikan direktori unggahan berkas memiliki izin tulis (*writable*) oleh user web server (`www-data` / `nginx`):
   - `storage/app/public/`
   - `public/uploads/report/`
   - `public/uploads/settings/`
   - `public/uploads/elabel/`
3. **Kompilasi Aset Frontend (Vite):**
   Setiap kali melakukan pembaruan berkas SCSS di `resources/sass/` atau JS di `resources/js/`, kompilasi bundle produksi:
   ```bash
   npm run build
   ```
4. **Database Seeder Awal:**
   Pastikan seeder konfigurasi default dijalankan pada database yang baru disiapkan:
   ```bash
   php artisan db:seed --class=ReportSettingSeeder
   php artisan db:seed --class=DynamicArchiveSeeder
   ```
5. **Optimasi Aplikasi Produksi:**
   Jalankan komando optimasi cache Laravel untuk performa maksimal:
   ```bash
   php artisan optimize
   ```

## Pemulihan berkas BPKB

Gunakan BpkbFileService untuk pratinjau dan penyalinan terverifikasi. Jalankan audit sebelum pemulihan. Lihat [prosedur berkas](docs/elabel/bpkb-file-recovery.md).

## Inventarisasi & Backup Arsip Dinamis (Paket A0–A5)

- **Paket A0:** Perintah baca-saja `php artisan archive:inventory` (`DynamicArchiveInventory`) mengaudit 5 tabel inti arsip dinamis dan direktori `dynamic/` pada disk `local`/`public`. Cakupan `config/backup.php` mencakup `storage/app/private/dynamic` dengan jaminan pembuatan direktori sebelum `backup:run` (aman saat `config:cache`).
- **Paket A1:** Konfigurasi sakelar fitur `config/archives.php` (`ARSIP_BIDANG_ENABLED=false`), layanan `ArchiveFeatureFlag`, middleware `archive.feature` (`EnsureArchiveFeatureEnabled`), ekstraksi `ArchiveTypeQuery` ber-cache terversi, serta restrukturisasi `ArchiveNavigation` per kelompok (scoped per request dengan fallback aman saat kategori gagal).
- **Paket A2:** Skema idempoten `archive_units`, `archive_unit_users`, dan `archive_events`, peran `UserRole::ADMIN_ARSIP` dengan middleware pembatas lintas modul `RestrictAdminArsip`, konteks unit segar per permintaan (`ArchiveUnitContext`), Menu 29 (`ArchiveUnitController` & `ArchiveUnitPolicy` di balik `archive.feature`), proteksi hapus OPD, dan Dashboard Arsip terbatas untuk `admin_arsip`.
- **Paket A3:** Skema idempoten `archive_type_versions`, `archive_rooms`, `archive_racks`, `archive_folders`, `archive_storage_settings` + kolom transisi `unit_id`/`rack_id`/`shelf_no`/`active`; layanan `ArchiveTypeVersionService` & `ArchiveStorageService`; `ArchiveTypePolicy`; serta Menu 08–13 & 30–32 (`categories`, `rooms`, `racks`, `folders`, `labels`, `forms`, `types/{type}/versions`, `storage-settings`) di balik `archive.feature`.
- **Paket A4:** Skema idempoten perluasan `archive_items` & `archive_attachments` + `archive_item_grants`; `ArchiveFileService`, `ArchiveRegistrationService`, `ArchiveGrantService`, `ArchiveCatalogQuery`, `ArchiveItemPolicy`; serta Menu 01 (`register`), Menu 04 (`catalog` + CSV export), Menu 24 (`?digital=missing`), versi file privat, dan `grants` di balik `archive.feature`.
- **Paket A5:** Skema idempoten `archive_movements`, `archive_exits`, dan perluasan `archive_loans`; layanan ber-lock `ArchiveMovementService`, `ArchiveLoanService`, `ArchiveExitService`; larangan hapus riwayat pinjaman; serta Menu 14–21 & 28 (`movements`, `services`, `returns`, `exits`, `reports/activity`) di balik `archive.feature`. Lihat [panduan eksekusi](docs/elabel/eksekusi-arsip-bidang.md).
- **Tahap Hardening A5.1 & Penutupan A0–A5 (23 Des 2026 — Commit `a63d705`):** Lulus audit independen Codex V2 (MySQL 117/117, cache 24/24, SQLite 85/85) dan audit pasca-UAT Form Builder (SQLite 92/92). Migrasi A2–A5 terpasang di production (`55` migrasi `Ran`, `72` tabel, backup pra-migrasi `2026-12-23-09-55-34.zip` terverifikasi restore), pilot terbatas aktif pada Unit ID `1` (`BPKAD-BIDANG-ASET` — `BIDANG ASET`), UAT operasional masih berjalan. Lihat [handover menuju A6](docs/elabel/handover-arsip-bidang-menuju-a6.md), [rancangan A5.1](docs/elabel/hardening-arsip-bidang-a5.1.md), dan arsip audit di `docs/elabel/audit/`.
- **Paket A6.1 — Berkas Kegiatan Manual (V4 Lulus Audit, Dimigrasikan & Aktif di Pilot Unit ID 1 — Commit `3b5280b`):** Tab Berkas Kegiatan pada Menu 04 (`elabel.dynamic.catalog.index`) bersumber eksklusif dari `archive_items` (independen penuh tanpa integrasi/referensi BPKB, Sertifikat Tanah, atau Surat Penyerahan; tanpa kolom `special_source`/`special_id`). Migrasi `archive_dossiers` & `archive_dossier_entries` selesai di production (`74` tabel, `56` migrasi `Ran`, Batch `29`), `ARSIP_BIDANG_DOSSIER_ENABLED=true` aktif untuk pilot Unit ID `1`, dan UAT teknis AGY & Codex lulus `14/14`.
- **Paket A6.1.1 — Penyempurnaan Pasca-UAT Berkas Kegiatan *(V2 Lulus Audit Independen Codex, Audit Pascaintegrasi 12/12, & UAT Teknis Terisolasi; Source Code Terintegrasi; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:** Tanpa perubahan skema/migrasi baru ([laporan audit V2](docs/elabel/audit/2026-12-23-audit-final-a6.1.1-v2.md)); menerapkan **Standar Panduan Penggunaan Fitur Baru Manajemen Arsip Bidang** (panduan penggunaan, penjelasan proses, petunjuk langkah berikutnya kontekstual non-`.alert`, contoh pengisian pemerintahan, keadaan kosong informatif, aksesibilitas kontras Light/Dark Mode, serta kartu responsif mobile/tablet), melengkapi UI Edit & Hapus Persyaratan Kosong (`remove_slot=1`), pesan netral `403` pada slot sensitif tersembunyi, pencegahan race pencarian (`searchSeq` + `AbortController`), konfirmasi penutupan 3 kondisi, badge status fisik berizin, riwayat aktivitas Bahasa Indonesia informatif, serta memperluas `ArchiveDossierTest` menjadi `19` tes (`861` asersi; regresi MySQL `143` tes / `2.415` asersi; `32` kombinasi Chrome Codex; UAT teknis terisolasi `10/10` PASS). Backlog minor UX (tidak mengubah roadmap): `UX-P3-01` (kontras tombol `Edit` tema gelap), `UX-P3-02` (gulir horizontal internal tabel daftar & riwayat di `768px`), dan `UX-P3-03` (petunjuk singkat klik `Cari` setelah tab `Tambah Arsip`).
- **Paket A6.2 — Templat Berkas Kegiatan *(V2 Lulus Audit Independen Codex, Terintegrasi, Dimigrasikan Batch `30`, & Aktif Terbatas di Pilot Unit ID `1`; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:** Menyediakan pengelolaan templat persyaratan per unit (`archive_dossier_templates`, `archive_dossier_template_items`, `76` tabel / `57` migrasi `Ran`, `ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=true` terbatas pilot Unit ID `1`, pintasan sidebar tersedia sejak 26 Desember; [laporan audit V2](docs/elabel/audit/2026-12-23-audit-final-a6.2-v2.md)) serta pilihan **Buat Manual** (ditegakkan ketat di server) atau **Gunakan Templat** dengan pratinjau persyaratan ber-`template_lock_version` pada Tambah Berkas Kegiatan. Pembuatan dari templat memakai mekanisme **snapshot transaksional** (tidak menyalin dokumen aktual, lampiran, tautan, grant, atau data sensitif; perubahan/penonaktifan templat tidak memengaruhi berkas kegiatan yang sudah dibuat), dilindungi `lock_version`, pemulihan penuh modal edit + batas 50 baris UI, isolasi antarunit, audit trail, standar panduan A6.1.1, serta `ArchiveDossierTemplateTest` (`27` tes / `1.036` asersi bersama `ArchiveDossierTest`; regresi MySQL `151` tes / `2.590` asersi; `12` kombinasi Chrome Codex).
- **BACKLOG-01 & BACKLOG-02 — Cetak QR Label Box Mandiri & Privasi Informasi Box *(V2 Selesai, Lulus Audit Independen & Pascaintegrasi Codex, Terintegrasi — Pengujian Printer Fisik Belum Dilakukan)*:** Tanpa migrasi baru dan tanpa perubahan `.env` ([laporan audit V2](docs/elabel/audit/2026-12-24-audit-final-backlog-01-02-v2.md)); menambahkan generator QR lokal ISO/IEC 18004 (`ArchiveQrCodeService` tanpa layanan eksternal, batas `<= 128 byte` UTF-8 & tanpa karakter kontrol, mendukung `"0"`), `ArchiveBoxPolicy`, `ArchiveBoxQuery` (deteksi global identitas QR ambigu/duplikat dengan penolakan netral `409 Conflict`, penanganan graceful per baris untuk data legacy tak valid, serta proteksi transaksi & kunci saat simpan box), rute cetak individual & batch (`elabel.dynamic.labels.print-single` / `print-batch`), tampilan cetak A4 hemat tinta bebas metadata dokumen yang aman untuk kode panjang 7–100 karakter (`minmax(0, 1fr)`, `table-layout: fixed`, `overflow-wrap: anywhere`; terverifikasi Chrome PDF + `jsQR` `63/63` & `10/10`), mengganti `withCount('items')` mentah dengan `visible_items_count` terotorisasi pada daftar box & label, menetralkan pesan kapasitas penuh pada registrasi/pindah/pemulihan sambil mempertahankan validasi kapasitas fisik aktual, serta suite uji permanen `ArchiveBoxLabelAndPrivacyTest` (`8` tes / `166` asersi; regresi MySQL `159` tes / `2.756` asersi; `45` asersi privasi Codex). Pengujian cetak pada printer fisik belum dilakukan.
- **Paket A6.3 — Stock Opname Arsip Bidang *(V3 aktif di pilot Unit 1, batch 31, rilis awal 24 Desember 2026)*:** Terintegrasi sebagai tab Stock Opname pada Menu 11 Manajemen Box (`elabel.dynamic.inventories.*`, pintasan langsung tersedia sejak 26 Desember) di balik sakelar independen `ARSIP_BIDANG_INVENTORY_ENABLED=true` (pilot Unit 1) dan kesiapan skema `archive.schema:inventory`. Migrasi idempoten `archive_inventories` (termasuk `unique('active_box_id')` pencegah sesi aktif ganda serentak & `lock_version`) dan `archive_inventory_lines` (snapshot `expected_location` tanpa dokumen murni elektronik/keluar, 6 status hasil dengan verifikasi peminjaman aktif & pencatatan salah lokasi tanpa mengubah dokumen induk, deteksi *live drift*, riwayat perubahan hasil, perlindungan `view_metadata` + grant aktif pada progres/penutupan/Menu 28, pemindai QR kamera lokal + fallback manual/daftar box, panduan penggunaan standar A6.1.1, serta `ArchiveInventoryTest`).
- **Kelanjutan Arsip Bidang** — A7 dan A8 aktif di pilot Unit 1 pada batch 32. Pemilik menutup UAT A9 untuk Unit 1 pada 27 Desember 2026.
- **[Penyimpanan fisik Arsip Bidang P1 dan P2](docs/elabel/audit/2026-12-27-penyimpanan-fisik.md)** · Pengembangan selesai 27 Desember 2026. R2 `d2a7e14` lulus audit teknis. Petugas dapat mengatur posisi box lama dan mencari box lewat ruangan, rak serta tingkat saat registrasi. Pilot tetap Unit 1. UAT penyimpanan belum tercatat. P3 ditunda.

## Pengarsipan dan peminjaman BPKB

Gunakan BpkbArchiveService untuk keluar, pulih dan hapus permanen. Pertahankan induk berstatus Dihapus dan gunakan active() pada katalog. Riwayat peminjaman fisik dipertahankan. Lihat [siklus BPKB](docs/elabel/bpkb-lifecycle.md).

Jika ID katalog dipakai kembali, periksa identitas dan kronologi arsip Penjualan sesuai aturan di BpkbArchiveService. Pemulihan penjualan lama yang memenuhi syarat memakai ID baru. Uji kedua urutan pemulihan dengan ElabelBpkbReusedIdTest.

## Modul Pemanfaatan BMD (Permendagri 19/2016 jo. 7/2024)

- **Implementasi & Penguatan Audit (27 Desember 2026):** Modul terisolasi pada `routes/pemanfaatan.php`, `app/Http/Controllers/Pemanfaatan/`, `app/Models/Pemanfaatan/`, `app/Services/Pemanfaatan/`, dan `resources/views/pemanfaatan/` dengan 7 tabel aditif (`pemanfaatan_mitra`, `pemanfaatan_bmd`, `pemanfaatan_objek`, `pemanfaatan_tahapan`, `pemanfaatan_pembayaran`, `pemanfaatan_dokumen`, `pemanfaatan_sequences`) tanpa mengubah tabel modul lain.
- **Penutupan Temuan Audit P1-01 s/d P1-07 & P2-01/02:**
  - Isolasi penuh OPD & KPB (termasuk `sub_opd_id` pada `Bangunan` dan kepemilikan aset master saat simpan/edit/lookup).
  - Kunci mutasi OPD/KPB setelah usulan diproses/disetujui/aktif; koreksi kontrak aktif oleh Admin/Superadmin wajib `alasan_koreksi` berjejak audit.
  - Validasi ketat objek & bukti kontrak aktif serta syarat Tanah KIB A untuk BGS/BSG saat tambah maupun edit.
  - Realisasi RKUD hanya menghitung setoran terverifikasi (`verified_at IS NOT NULL`) & tidak dibatalkan (`cancelled_at IS NULL`) berbasis tanggal penerimaan kas (`COALESCE(tanggal_bayar, verified_at)`).
  - Larangan hapus permanen pembayaran terverifikasi maupun hapus lunak kontrak berhistori — digantikan mekanisme pembatalan ber-alasan (`cancel_reason`, `cancelled_by`, `cancelled_at`).
  - Penyesuaian Pasal 155 Permendagri No. 7 Tahun 2024: Pinjam Pakai maks. 5 tahun kalender eksak, dapat diperpanjang lanjutan dengan pertimbangan, dan tenggat pengajuan maks. 2 bulan sebelum berakhir.
  - Penguncian baris (`lockForUpdate`) untuk mencegah irisan periode objek aset (termasuk konflik `kendaraan_pinjam_pakai` E-RANDIS), mempertahankan kontrak induk `aktif` saat penerus efektif di masa depan (`disetujui`), alokasi nomor atomik (`pemanfaatan_sequences`), serta endpoint `/pemanfaatan/lookup-aset`.
- **Penutupan Temuan Audit R3 (28 Desember 2026 — `R3-01` s/d `R3-04`):**
  - `R3-01`: Penyatuan validasi urutan tanggal induk-penerus (`mulai penerus > akhir induk`) dan penguncian keluarga kontrak berurutan ID konsisten pada proses perpanjangan, edit penerus, edit induk, dan aktivasi.
  - `R3-02`: Pengamanan `activateDueSuccessorsWithReport()` (hanya mengaktifkan penerus sah berinduk aktif yang periodenya selesai, menahan dan mencatat induk hilang/dihapus/dibatalkan atau penerus kedaluwarsa, memperbarui status + histori sistem + cache), perintah Artisan `pemanfaatan:activate-due-successors`, dan pendaftaran scheduler harian pukul `00:05` WITA (`withoutOverlapping(15)`).
  - `R3-03`: Penolakan persetujuan/aktivasi/edit/perpanjangan pemanfaatan sebagian tanah/bangunan bila kapasitas master kosong/nol/negatif, serta kewajiban luas eksplisit positif tanpa substitusi diam-diam luas master (alur draft tetap dijaga).
  - `R3-04`: Operasi counter atomik MySQL (`INSERT ... ON DUPLICATE KEY UPDATE` + `LAST_INSERT_ID`), retry terbatas pada transaksi terluar, urutan kunci konsisten, dan *current read* `PemanfaatanObjek::lockForUpdate()` untuk perebutan objek paralel.
- **Penutupan Temuan Audit R4 (28 Desember 2026 — `R4-01` s/d `R4-03`):**
  - `R4-01` & `R4-02`: Penyatuan aturan aktivasi manual (`updatePemanfaatan()`) dan otomatis (`activateDueSuccessorsWithReport()`) melalui `evaluateSuccessorActivationEligibility()`, menolak aktivasi manual sebelum tanggal efektif atau setelah kedaluwarsa tanpa mengubah status/histori, serta mengalihkan status induk ke `diperpanjang` secara atomik beserta histori dan invalidasi cache pada aktivasi manual jatuh tempo.
  - `R4-03`: Validasi ulang objek, kapasitas master terbaru, dan benturan periode pada saat aktivasi otomatis/manual (mengecualikan kontrak penerus & induknya), dengan penahanan idempoten yang terisolasi per pasangan.
- **Penutupan Temuan Audit R5 (28 Desember 2026 — `R5-01` & `R5-02`):**
  - `R5-01`: Kontrak yang sudah dibatalkan (`isCancelled()` berdasarkan `status = dibatalkan` maupun `cancelled_at IS NOT NULL`) terkunci dari edit/reaktivasi/terminasi/pembatalan berulang pada FormRequest, Service (setelah `lockForUpdate`), Controller, dan UI `show.blade.php` tanpa menghilangkan bukti pembatalan awal.
  - `R5-02`: Status `dibatalkan` disisihkan dari dropdown formulir tambah/edit dan ditolak pada CRUD biasa (`StorePemanfaatanRequest`, `UpdatePemanfaatanRequest`, `createPemanfaatan()`, `updatePemanfaatan()`), sehingga pembatalan hanya sah melalui aksi resmi `pemanfaatan.cancel` yang mencatat alasan, pelaku, waktu, dan histori.
- **Penutupan Temuan Audit R6 (28 Desember 2026 — `R6-01` & `R6-02`):**
  - `R6-01`: `PemanfaatanController::destroyTahapan()` mengunci kontrak & baris tahapan dalam transaksi (`lockForUpdate()`) dan menolak penghapusan permanen histori pada kontrak `isCancelled()`, selaras dengan penyembunyian tombol hapus tahapan di `show.blade.php`.
  - `R6-02`: `PemanfaatanController::destroy()` mengunci kontrak dalam transaksi (`lockForUpdate()`) dan menolak *soft delete* pada kontrak `isCancelled()`, selaras dengan penyembunyian tombol edit & hapus di `index.blade.php`, sambil mempertahankan penghapusan draf sah.
- **Verifikasi:** `AuditR2Test`..`AuditR6Test` + `PemanfaatanBmdTest` + `PriorityOneRbacTest` lulus `35/35` tes (`361` asersi, 0 dilewati), uji konkurensi paralel (`80/80` prefix baru, `80/80` prefix existing, `160` unik lintas putaran, `20/20` kontrak paralel objek berbeda, `1` sukses + `3` ditolak bisnis pada perebutan 1 objek, `0` kegagalan akhir), `php artisan schedule:list`, `npm run build`, dan `git diff --check` lulus. Laporan lengkap di `docs/audit/pemanfaatan/r6/TANGGAPAN-AUDIT-R6.md`.
