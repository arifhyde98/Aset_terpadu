# P4 — Laporan Perbaikan Duplikasi Modal (P4A) & Penyederhanaan Katalog serta Detail Arsip (P4B)

- **Tanggal:** 28 Desember 2026
- **Acuan Instruksi:** [24-REVIEW-P3B-1-PERINTAH-P4.md](24-REVIEW-P3B-1-PERINTAH-P4.md) dan [09-REVIEW-P0-PERINTAH-P1.md](09-REVIEW-P0-PERINTAH-P1.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT CODEX**
- **Batas Ruang Lingkup Terjaga:** `0` perubahan pada backend, database, controller, service, policy, middleware, route, wizard registrasi (`create.blade.php`), dashboard (`dashboard-unit.blade.php`), layout global, arsip khusus, konfigurasi, maupun penyimpanan; `0` pekerjaan P5; `0` commit, push, maupun deployment.

---

## 1. Baseline Lokal Sebelum P4

- **Commit HEAD / Branch:** `1b0e673` pada `main`
- **Berkas berubah sebelum P4 (warisan P1–P3B.1 yang diterima Codex):**
  - `app/Http/Controllers/Elabel/ElabelDashboardController.php`
  - `app/Services/Elabel/ArchiveLocalNavigation.php`
  - `app/Services/Elabel/ArchiveNavigation.php`
  - `app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php`
  - `resources/css/pages/_arsip-bidang.scss`
  - `resources/views/elabel/dashboard-unit.blade.php`
  - `resources/views/elabel/dynamic/catalog/create.blade.php`
  - `resources/views/elabel/dynamic/partials/unit-header-bar.blade.php`
  - `resources/views/layouts/partials/{bottom-nav,horizontal-topbar,sidebar}.blade.php`
  - `tests/Feature/{ArchiveInventoryTest,ArchiveMenuSeparationTest,ArchivePilotUnitGateTest,ArchiveRoleBoundaryTest,ArchiveUnitAccessTest,ArchiveUxV3P3FiveGroupNavigationTest,ArchiveWebWorkflowTest}.php`
- **Berkas belum terlacak sebelum P4:**
  - `docs/elabel/analisis-penyederhanaan-manajemen-arsip.md`
  - `docs/elabel/ux-simplification/` (dokumen 01–24, `evidence/`, `prototype-p3a/`, CSV observasi)
  - `tests/Feature/ArchiveUxSimplificationP1NavigationTest.php`
  - `tests/Feature/ArchiveUxSimplificationP2HomeTest.php`
  - `tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php`
  - `tests/js/arsip-register-wizard.test.mjs`
- **Salinan Cadangan Pra-P4:** Seluruh berkas target disalin ke [`evidence/p4/`](../../README.md#arsip-pengembangan "evidence/p4/") (`*.before-p4`) sebelum penyuntingan, serta salinan pasca-P4A (`*.after-p4a`) dan diff terpisah (`p4a.diff`, `p4b.diff`) untuk pemulihan independen.

---

## 2. Hasil P4A — Perbaikan Duplikasi Modal (UX-P0-010 & UX-P0-011)

### 2.1 Reproduksi Sebelum Perbaikan
Tes DOM [`ArchiveUxSimplificationP4AModalDeduplicationTest.php`](../../../tests/Feature/ArchiveUxSimplificationP4AModalDeduplicationTest.php) dijalankan sebelum penyuntingan Blade dan mereproduksi kedua cacat secara persis ([`p4a-phpunit-before-fix.log`](../../README.md#arsip-pengembangan "evidence/p4/p4a-phpunit-before-fix.log")):
1. **UX-P0-011 (Katalog):** `#modalCatalogQuickView` dirender **2 kali** (1 salinan terselip di dalam `<form method="GET">` filter sekitar baris 137, 1 salinan tingkat halaman di baris 339).
2. **UX-P0-010 (Detail):** `#modalShowServiceRequest`, `#modalShowMovement`, `#modalShowExitItem` dan skripnya dirender **2 kali** untuk 1 versi berkas dan **3 kali** untuk 2 versi berkas (dan N+1 kali untuk N versi berkas yang dapat dipratinjau) karena `@include('elabel.dynamic.catalog.partials.show-operation-modals')` berada di dalam loop `primaryVersions`.

### 2.2 Perbaikan yang Diterapkan (P4A)
1. **UX-P0-011 ([`resources/views/elabel/dynamic/catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php)):**
   - Menghapus **hanya** salinan `#modalCatalogQuickView` yang berada di dalam `<form method="GET">` filter.
   - Mempertahankan satu-satunya `#modalCatalogQuickView` (beserta `#catalogQuickViewContent` dan `#modalCatalogQuickViewTitle`) pada tingkat halaman di luar daftar/form.
   - Mempertahankan filter `digital=missing`, tombol `Terapkan`, `Reset`, paginasi, dan `#modalQuickScanUpload`.
   - Menambahkan penjagaan pengiriman ganda (`isQuickScanSubmitting`) pada `#quickScanUploadForm` dan meresetnya saat modal ditutup agar dijamin tepat satu pengiriman per aksi.
2. **UX-P0-010 ([`resources/views/elabel/dynamic/catalog/show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php)):**
   - Menghapus `@include('elabel.dynamic.catalog.partials.show-operation-modals')` dari dalam loop `@forelse($item->primaryVersions as $ver)`.
   - Mempertahankan `@include('elabel.dynamic.catalog.partials.show-operation-modals')` tunggal di tingkat halaman serta seluruh hak `@can('preview', $item)` dan `@can('download', $item)` per versi berkas.
   - Audit selektor & listener: `modalShowServiceRequest`, `modalShowMovement`, `modalShowExitItem`, `modalArchivePreview`, judul, form, dan event listener (`js-open-show-service-modal`, `js-open-show-movement-modal`, `js-open-show-exit-modal`, `js-archive-preview-btn`) kini terikat tepat satu kali tanpa bergantung pada urutan elemen ganda.

### 2.3 Verifikasi P4A Sesudah Perbaikan
- **PHPUnit DOM P4A (`ArchiveUxSimplificationP4AModalDeduplicationTest`):** **PASS (`3/3` tes, `103` asersi)** ([`p4a-phpunit-after-fix.log`](../../README.md#arsip-pengembangan "evidence/p4/p4a-phpunit-after-fix.log")):
  - `#modalCatalogQuickView`, `#catalogQuickViewContent`, `#modalCatalogQuickViewTitle` muncul tepat `1` kali di luar `<form method="GET">` baik pada katalog normal maupun `digital=missing`; 4 tab quick view (`role="tab"`, `role="tabpanel"`) terverifikasi.
  - Uji `0`, `1`, dan `3` versi berkas pada halaman detail: setiap ID modal, judul, dan form muncul tepat `1` kali; tombol pratinjau & unduh tetap berjumlah sesuai versi berkas.
  - Uji izin berbeda (hanya `view_metadata`, `view_metadata + read_file` tanpa `download`, `view_metadata + read_file + download`, `view_metadata + loan`, elektronik aktif, dan arsip keluar): modal yang diizinkan muncul `1` kali, yang dilarang `0` kali.
- **JS Modal P4A ([`tests/js/arsip-catalog-modals.test.mjs`](../../../tests/js/arsip-catalog-modals.test.mjs)):** **PASS (`3/3` tes)** ([`p4a-js-modals.log`](../../README.md#arsip-pengembangan "evidence/p4/p4a-js-modals.log")):
  - Membuka Dokumen A (respons lambat) lalu segera Dokumen B (respons cepat): permintaan A dibatalkan (`AbortController`), respons lambat A yang tiba belakangan tidak menimpa konten B.
  - Tutup modal membersihkan konten dan mengembalikan fokus keyboard ke tombol pemicu; buka ulang memuat data segar.
  - Unggah scan cepat dan modal operasi detail menerapkan penjagaan satu pengiriman per aksi dan memulihkan fokus saat ditutup.

---

## 3. Hasil P4B — Penyederhanaan Katalog dan Detail Arsip

### 3.1 Katalog Arsip ([`resources/views/elabel/dynamic/catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php))
- **Pintu Pencarian & Urutan Informasi:** Memperjelas kolom pencarian (`Cari Dokumen` · placeholder `Perihal, Nomor Dokumen, atau Nomor Register`) serta menyusun kolom desktop dan kartu mobile agar mendahulukan **Perihal & Nomor Dokumen** (termasuk tahun, jenis, nomor register), **Lokasi Penyimpanan** (box + map tanpa kueri tambahan), **Bentuk & Ketersediaan Fisik**, **Kondisi File**, dan **Tindakan**.
- **Kejujuran Status Peminjaman (Tanpa N+1):** Karena `ArchiveCatalogController::index()` tidak memuat relasi `loans` (dan backend tidak boleh diubah di P4), katalog **tidak pernah menyimpulkan "Tersedia" dari status `Aktif` saja**:
  - Dokumen elektronik → `Non-fisik (elektronik)`.
  - Dokumen keluar → `Keluar dari penyimpanan`.
  - Dokumen fisik/keduanya aktif atau inaktif → keterangan netral `Status pinjam: lihat detail`.
- **Kemampuan Existing Utuh:** Filter `q`, `type_id`, `medium`, `tahun`, `digital=missing`, tombol `Terapkan`/`Reset`, paginasi, `Ekspor CSV`, `Tambah Arsip`, `Panduan PDF`, `Panduan Superadmin`, navigasi lokal, `Ringkas` (`data-qv-register-no`), `Unggah Scan` (`data-register-no`), dan `Buka`/`Buka Detail` (tautan murni tanpa JS) seluruhnya dipertahankan.

### 3.2 Detail Arsip & Partial ([`show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php), [`show-operation-modals.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php), [`quick-view-modal-body.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php), [`_arsip-bidang.scss`](../../../resources/css/pages/_arsip-bidang.scss))
- **Ringkasan 4 Kartu Atas:** Menampilkan secara langsung **Lokasi Penyimpanan** (ruangan/rak/tingkat/box/map atau status keluar/elektronik), **Status Peminjaman**, **Kondisi File** (jumlah versi hanya saat `@can('readFile', $item)`), dan **Bentuk & Akses**.
- **Status Peminjaman Akurat Sesuai Hak Akses:**
  - Elektronik → `Non-fisik (elektronik)`.
  - Keluar → `Keluar dari katalog aktif`.
  - Pinjaman fisik aktif (`$hasActivePhysicalLoan === true`) → `Sedang dipinjam fisik`.
  - Tidak ada pinjaman aktif dan pengguna memiliki izin `edit` (sehingga server benar-benar mengecek `$hasActivePhysicalLoan`) → `Tidak ada pinjaman fisik aktif`.
  - Pengguna tanpa izin `edit` (mis. hanya `view_metadata` pada dokumen sensitif) → keterangan netral `Status pinjaman belum ditampilkan`.
- **Penyelarasan Istilah P4B:** Menggunakan **`Informasi Dokumen`** (mempertahankan label `(Skema vN)` dan memetakan label bidang skema yang ramah dibaca), **`Ubah Informasi`**, dan **`Riwayat File`** (mempertahankan `Unggah Versi Berkas Baru`, `Pratinjau`, `Unduh`, `Hak Akses Per Objek`, serta `grant-review-card` untuk tinjauan pencabutan izin tanpa JS).
- **Pemisahan Tindakan Berisiko (`Keluarkan dari katalog aktif`):**
  - Dikeluarkan dari deretan tombol aksi utama.
  - Disediakan satu pintu **`Tindakan lain`** berbasis elemen native `<details class="arsip-other-actions-menu">` di kepala halaman (tanpa JS) yang mengarah ke `#form-exit-arsip` (dan membuka `#modalShowExitItem` bila JS aktif).
  - Bagian `#form-exit-arsip` memakai `<details id="form-exit-arsip">` dengan teks `Tindakan lain · Keluarkan dari katalog aktif` yang otomatis `open` saat terjadi galat validasi `reason` atau `modal_source=show_exit`, sehingga pesan galat dan formulir tetap langsung ditemukan tanpa JS.
  - Sebelum konfirmasi (baik di `<details id="form-exit-arsip">` maupun `#modalShowExitItem`), ditampilkan nomor register, alasan wajib, dampak pelepasan slot box fisik (atau keterangan elektronik), penegasan bahwa riwayat dan file tetap tersimpan serta dapat dipulihkan dari menu Arsip Keluar, tombol batal, dan penguncian otomatis saat pinjaman fisik aktif.
  - Untuk dokumen berstatus `keluar`, seluruh tombol aksi aktif disembunyikan dan tersedia tautan pemulihan `Pulihkan di Arsip Keluar` (bagi pengguna berhak `edit`).
  - Nilai awal jenis layanan (`pinjam_fisik` / `scan_digital`) dan aturan persetujuan **tidak diubah** (tetap menunggu P5).

### 3.3 Catatan Ketergantungan Backend untuk Keputusan Codex
1. **Status pinjaman fisik langsung di baris katalog:** Saat ini `ArchiveCatalogController::index()` belum memuat status pinjaman fisik aktif per item, sehingga P4B menampilkan keterangan netral `Status pinjam: lihat detail` untuk menjaga aturan `0` perubahan backend dan `0` kueri N+1. Jika Codex menyetujui pada fase berikutnya, penambahan `withExists` pinjaman fisik aktif pada `ArchiveCatalogController::index()` akan memungkinkan tampilan status pinjaman langsung di daftar katalog.
2. **Status pinjaman bagi pengguna tanpa izin `edit` di detail:** Saat ini `ArchiveCatalogController::show()` hanya mengecek `$hasActivePhysicalLoan` ketika `$isNotExited && $canEditItem`. Pengguna sensitif parsial (`view_metadata`/`loan` tanpa `edit`) saat ini melihat keterangan netral `Status pinjaman belum ditampilkan`.

---

## 4. Ringkasan Pengujian & Bukti

| Pengujian | Status | Hasil | Bukti |
|---|---|---|---|
| **P4A Sebelum Perbaikan** (`ArchiveUxSimplificationP4AModalDeduplicationTest`) | **FAIL (Reproduksi)** | `0/3` lulus (`3` gagal: duplikasi `#modalCatalogQuickView` 2x, `#modalShowServiceRequest` 2x & 3x) | [`p4a-phpunit-before-fix.log`](../../README.md#arsip-pengembangan "evidence/p4/p4a-phpunit-before-fix.log") |
| **P4A Sesudah Perbaikan** (`ArchiveUxSimplificationP4AModalDeduplicationTest`) | **PASS** | `3/3` tes, `103` asersi | [`p4a-phpunit-after-fix.log`](../../README.md#arsip-pengembangan "evidence/p4/p4a-phpunit-after-fix.log") |
| **P4A + P4B Terarah** (`P4AModalDeduplicationTest` + `P4BCatalogDetailTest`) | **PASS** | `6/6` tes, `168` asersi (mencakup 3 peran, 2 unit, N+1 check, pinjaman aktif, elektronik, keluar, sensitif parsial/dicabut/kedaluwarsa, tinjauan pencabutan tanpa JS, galat tanpa JS) | [`p4-targeted-phpunit.log`](../../README.md#arsip-pengembangan "evidence/p4/p4-targeted-phpunit.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel`** (SQLite terisolasi, FK ON, env bersih) | **PASS** | **`285/285` tes, `5.409` asersi**, `57,971s`, memori `123.50 MB` (+6 tes, +171 asersi dari P3B.1) | [`phpunit-full.log`](../../README.md#arsip-pengembangan "evidence/p4/phpunit-full.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel`** (MySQL 8 privat) | **NOT TESTED** | Terhalang sandbox (tidak ada akses MySQL lokal `127.0.0.1:3306`) | Langkah uji di Bagian 6 |
| **JS Terpisah** (`arsip-catalog-modals`, `arsip-register-wizard`, `arsip-remote-select`) | **PASS** | **`10/10` tes lulus** (`3/3` modal P4A, `6/6` wizard P3B.1, `1/1` remote select) | [`js-all.log`](../../README.md#arsip-pengembangan "evidence/p4/js-all.log") |
| **JS `arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | Terhalang sandbox (membutuhkan biner Chrome/Chromium) | Langkah uji di Bagian 6 |
| **Build Vite Terisolasi** (`/tmp/p4_build_copy`, `npm run build`) | **PASS** | `1,90s` — `app-5MF7wCG6.css` (`420.81 kB`), `app-DvcJEp4x.js` (`266.08 kB`) | [`vite-build.log`](../../README.md#arsip-pengembangan "evidence/p4/vite-build.log") |
| **Chrome Desktop `1366×768` & Mobile `360×800`** (JS aktif & tanpa JS) | **NOT TESTED** | Biner Chrome tidak tersedia di sandbox | Langkah uji di Bagian 6 |
| **PHP Lint & `git diff --check`** | **PASS** | Bersih tanpa galat sintaks atau whitespace | — |

---

## 5. Daftar Berkas P4 (Dipisahkan P4A vs P4B)

### 5.1 Berkas Khusus P4A
- **Diubah:**
  1. [`resources/views/elabel/dynamic/catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php) *(hapus duplikasi `#modalCatalogQuickView`, tambah penjagaan double-submit unggah cepat)*
  2. [`resources/views/elabel/dynamic/catalog/show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php) *(hapus `@include show-operation-modals` di dalam loop `primaryVersions`)*
- **Baru:**
  3. [`tests/Feature/ArchiveUxSimplificationP4AModalDeduplicationTest.php`](../../../tests/Feature/ArchiveUxSimplificationP4AModalDeduplicationTest.php)
  4. [`tests/js/arsip-catalog-modals.test.mjs`](../../../tests/js/arsip-catalog-modals.test.mjs)

### 5.2 Berkas Khusus P4B
- **Diubah:**
  1. [`resources/views/elabel/dynamic/catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php)
  2. [`resources/views/elabel/dynamic/catalog/show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php)
  3. [`resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php)
  4. [`resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php)
  5. [`resources/css/pages/_arsip-bidang.scss`](../../../resources/css/pages/_arsip-bidang.scss)
  6. [`tests/Feature/ArchiveWebWorkflowTest.php`](../../../tests/Feature/ArchiveWebWorkflowTest.php) *(penyelarasan 2 teks heading yang disetujui P4B tanpa melemahkan asersi)*
- **Baru:**
  7. [`tests/Feature/ArchiveUxSimplificationP4BCatalogDetailTest.php`](../../../tests/Feature/ArchiveUxSimplificationP4BCatalogDetailTest.php)
  8. [`docs/elabel/ux-simplification/25-P4-HASIL.md`](25-P4-HASIL.md) & [`docs/elabel/ux-simplification/evidence/p4/`](../../README.md#arsip-pengembangan "evidence/p4/")

---

## 6. Risiko Tersisa & Langkah Verifikasi Independen untuk Codex

1. **MySQL 8 privat (NOT TESTED di sandbox):**
   Jalankan pada salinan MySQL 8 privat dengan env bersih:
   ```bash
   ARSIP_BIDANG_ENABLED=false ARSIP_BIDANG_PILOT_UNITS="" ARSIP_BIDANG_DOSSIER_ENABLED=false ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=false ARSIP_BIDANG_INVENTORY_ENABLED=false ARSIP_BIDANG_BATCH_ENABLED=false ARSIP_BIDANG_REPORTS_ENABLED=false ARSIP_BIDANG_RETENTION_ENABLED=false vendor/bin/phpunit --filter='Archive|Elabel'
   ```
   Ekspektasi: `285/285` lulus.
2. **Tes JS lengkap (termasuk draft guard Chrome):**
   ```bash
   node --test tests/js/arsip-catalog-modals.test.mjs tests/js/arsip-register-wizard.test.mjs tests/js/arsip-remote-select.test.mjs tests/js/arsip-unit-draft-guard.test.mjs
   ```
3. **Verifikasi Chrome Desktop `1366×768` & Mobile `360×800` (JS aktif & tanpa JS):**
   - Gunakan hasil build Vite terbaru (`app-5MF7wCG6.css`) pada lingkungan uji agar gaya `.arsip-other-actions-menu` dan `.arsip-danger-details` aktif.
   - Uji katalog: pencarian, filter, paginasi, buka Quick View dokumen A lalu B (simulasi lambat), 4 tab, tutup & fokus keyboard, unggah scan cepat.
   - Uji detail: ringkasan 4 kartu, `<details>` `Tindakan lain` di desktop & mobile `360×800` (tanpa luapan horizontal), modal layanan/pemindahan/keluar, pratinjau & unduh multi-versi, pinjaman aktif, elektronik, keluar, sensitif parsial, serta uji tanpa JS untuk error validasi `#form-exit-arsip` (otomatis `open`) dan kartu tinjauan pencabutan izin.
4. **Build `public/build` workspace utama:** Sengaja tidak diubah selama pengembangan agar selaras dengan kebijakan aset aktif; perlu dibuild saat integrasi/rilis.

---

## 7. Prosedur Pemulihan Terpisah (P4B Saja atau P4A + P4B)

### 7.1 Memulihkan Hanya P4B (Tetap Mempertahankan P4A)
```bash
cp docs/elabel/ux-simplification/evidence/p4/index.blade.php.after-p4a resources/views/elabel/dynamic/catalog/index.blade.php
cp docs/elabel/ux-simplification/evidence/p4/show.blade.php.after-p4a resources/views/elabel/dynamic/catalog/show.blade.php
cp docs/elabel/ux-simplification/evidence/p4/show-operation-modals.blade.php.before-p4 resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php
cp docs/elabel/ux-simplification/evidence/p4/quick-view-modal-body.blade.php.before-p4 resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php
cp docs/elabel/ux-simplification/evidence/p4/_arsip-bidang.scss.before-p4 resources/css/pages/_arsip-bidang.scss
cp docs/elabel/ux-simplification/evidence/p4/ArchiveWebWorkflowTest.php.before-p4 tests/Feature/ArchiveWebWorkflowTest.php
rm -f tests/Feature/ArchiveUxSimplificationP4BCatalogDetailTest.php
```

### 7.2 Memulihkan Seluruh P4 (P4A + P4B) ke Keadaan Akhir P3B.1
```bash
cp docs/elabel/ux-simplification/evidence/p4/index.blade.php.before-p4 resources/views/elabel/dynamic/catalog/index.blade.php
cp docs/elabel/ux-simplification/evidence/p4/show.blade.php.before-p4 resources/views/elabel/dynamic/catalog/show.blade.php
cp docs/elabel/ux-simplification/evidence/p4/show-operation-modals.blade.php.before-p4 resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php
cp docs/elabel/ux-simplification/evidence/p4/quick-view-modal-body.blade.php.before-p4 resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php
cp docs/elabel/ux-simplification/evidence/p4/_arsip-bidang.scss.before-p4 resources/css/pages/_arsip-bidang.scss
cp docs/elabel/ux-simplification/evidence/p4/ArchiveWebWorkflowTest.php.before-p4 tests/Feature/ArchiveWebWorkflowTest.php
rm -f tests/Feature/ArchiveUxSimplificationP4AModalDeduplicationTest.php tests/Feature/ArchiveUxSimplificationP4BCatalogDetailTest.php tests/js/arsip-catalog-modals.test.mjs
```

---

**Pekerjaan P4 (P4A dan P4B) dihentikan di sini untuk audit independen dan keputusan Codex. Tidak melakukan commit, push, deployment, maupun pengerjaan P5.**
