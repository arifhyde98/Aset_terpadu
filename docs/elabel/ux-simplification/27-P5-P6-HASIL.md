# 27 — Laporan Akhir Gabungan P5, P6, dan Penyelesaian Kecil P4

- **Tanggal:** 28 Desember 2026
- **Acuan Instruksi:** [26-PERINTAH-GABUNGAN-P5-P6.md](26-PERINTAH-GABUNGAN-P5-P6.md) dan [analisis-penyederhanaan-manajemen-arsip.md](../analisis-penyederhanaan-manajemen-arsip.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT AKHIR CODEX**
- **Batas Ruang Lingkup Terjaga:** `0` perubahan pada backend, database, controller, service, policy, middleware, route, konfigurasi, layout global, arsip khusus, maupun `public/build` aktif; `0` commit, push, atau deployment; seluruh bukti P0–P4 tetap utuh.

---

## 1. Baseline Lokal Sebelum P5–P6

- **Commit HEAD / Branch:** `1b0e673` pada `main` (melanjutkan keadaan akhir P4 dengan 285 tes / 5.409 asersi).
- **Salinan Cadangan Pra-P5–P6:** Seluruh berkas target disalin ke [`evidence/p5-p6/`](../../README.md#arsip-pengembangan "evidence/p5-p6/") (`*.before-p5`) sebelum penyuntingan, serta diff terpisah khusus perbaikan nilai awal jenis layanan (`p5-1-jenis-layanan.diff`) dan salinan `services.blade.php.after-p5-1`.

---

## 2. Ringkasan Perubahan per Bagian

### 2.1 P5.1 — Perbaikan Nilai Awal Jenis Layanan (Diff Terpisah: [`p5-1-jenis-layanan.diff`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-1-jenis-layanan.diff"))
- **Reproduksi Sebelum Perbaikan:** [ArchiveUxSimplificationP5ServiceTypeTest.php](../../../tests/Feature/ArchiveUxSimplificationP5ServiceTypeTest.php) mereproduksi bug pada `services.blade.php` baris 46 (`$jenisFilter === 'pinjam_fisik' ? 'pinjam_fisik' : 'pinjam_fisik'`) di mana saat filter `jenis_layanan=scan_digital` aktif, formulir tetap memilih `pinjam_fisik` ([`p5-1-before-fix.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-1-before-fix.log")).
- **Perbaikan ([`services.blade.php`](../../../resources/views/elabel/dynamic/operations/services.blade.php), [`show-operation-modals.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php)):**
  1. Urutan prioritas nilai awal `jenis_layanan`: **(a)** jika dokumen terpilih `elektronik`, selalu `scan_digital` (dengan opsi `pinjam_fisik` dan input `due_on` dinonaktifkan sejak render HTML untuk jalur tanpa JS); **(b)** jika ada `old('jenis_layanan')` yang sah setelah validasi gagal, pertahankan; **(c)** ikuti konteks filter halaman (`scan_digital` atau `pinjam_fisik`); **(d)** fallback ke nilai awal lama `pinjam_fisik`.
  2. Memperbaiki sinkronisasi medium saat dokumen diganti lewat pemilih jarak jauh (`onSelect`) maupun `<select>` native (`change`), sehingga beralih dari dokumen elektronik ke fisik kembali mengaktifkan `pinjam_fisik` dan `due_on`.
  3. Memastikan `#serviceDueOn` hanya berlaku untuk `pinjam_fisik` (disembunyikan, dinonaktifkan, dan dikosongkan pada `scan_digital`).
- **Verifikasi:** **PASS (`1/1` tes, `15` asersi)** ([`p5-1-after-fix.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-1-after-fix.log")).

### 2.2 P5.2 — Penyederhanaan Layanan & Pengembalian
- **[`resources/views/elabel/dynamic/operations/services.blade.php`](../../../resources/views/elabel/dynamic/operations/services.blade.php):**
  - Menambahkan pintasan filter GET murni (berfungsi tanpa JS): **Antrean Persetujuan**, **Pinjam Menunggu**, **Scan Menunggu**, **Sedang Dipinjam**, **Terlambat**, dan **Terima Kembali Fisik**.
  - Membedakan aksi dan konfirmasi secara jelas: **`Setujui Pinjam`** (pinjam fisik, diikuti langkah **Terima Kembali** di halaman Pengembalian), **`Selesaikan Scan`** (scan digital, tenggat ditampilkan `Tidak berlaku (scan)`, tanpa pengembalian fisik), dan **`Tolak`**.
  - Menjaga hak akses dengan `@can('loan', $loan->item)` pada tombol keputusan dan tautan pengembalian, menambahkan jalur `<noscript>` untuk setujui/tolak tanpa JS, serta menambahkan penjagaan klik ganda pada `#archiveServiceRequestForm` dan `#loanDecisionForm`.
- **[`resources/views/elabel/dynamic/operations/returns.blade.php`](../../../resources/views/elabel/dynamic/operations/returns.blade.php):**
  - Menambahkan tautan kembali ke *Sedang Dipinjam* dan *Permintaan Dokumen*, menampilkan nomor dokumen di samping register/nama/box asal/tenggat, membatasi form pengembalian dengan `@can('loan', $loan->item)`, dan menambahkan penjagaan klik ganda (`.js-return-form`).

### 2.3 P5.3 — Penyederhanaan Penyimpanan (Box, Map, Pemindahan, Cek Fisik)
- **[`locations/boxes.blade.php`](../../../resources/views/elabel/dynamic/locations/boxes.blade.php) & [`locations/folders.blade.php`](../../../resources/views/elabel/dynamic/locations/folders.blade.php):**
  - Menambahkan pencarian cepat lokal (Nomor Box / Jenis / Status Penempatan untuk Box; Kode / Nama / Box untuk Map) yang **hanya menggunakan data terotorisasi di DOM** tanpa menambah kueri maupun data sensitif tersembunyi, plus kartu mobile untuk daftar Map.
- **[`operations/movements.blade.php`](../../../resources/views/elabel/dynamic/operations/movements.blade.php):**
  - Mempertahankan ringkasan **asal → tujuan** sebelum konfirmasi, menambahkan contoh alasan sintetis, panduan prasyarat & hasil setelah simpan, serta penjagaan klik ganda pada `#archiveMovementForm`.
- **[`inventories/index.blade.php`](../../../resources/views/elabel/dynamic/inventories/index.blade.php) & [`inventories/show.blade.php`](../../../resources/views/elabel/dynamic/inventories/show.blade.php):**
  - Menambahkan kelas `.arsip-bidang-scope`, jalur `<details>` mulai cek fisik tanpa JS (berisi prasyarat & dampak penundaan lokasi box), serta legenda `<details>` arti status pemeriksaan dan langkah tindak lanjut.

### 2.4 P6 — Bantuan Kontekstual Tanpa JS (`<details class="arsip-help-details">`)
- Menambahkan panel `<details>` ringkas yang berfungsi tanpa JS dan tidak mengganggu jalur cepat admin berpengalaman di sepanjang alur kerja:
  - **Beranda** ([`dashboard-unit.blade.php`](../../../resources/views/elabel/dashboard-unit.blade.php)): alur harian & batas izin; hanya menyebut *Cek Fisik Arsip* bila `$inventoryReady` aktif (tidak pernah mengarah ke fitur mati).
  - **Registrasi** ([`catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php)): ditempatkan **di bawah `</form>`** (0 px perubahan pada tinggi atas-lipatan `360×800` P3B.1) berisi contoh sintetis, penjelasan tingkat akses, cara perbaikan galat, dan langkah setelah simpan.
  - **Katalog** ([`catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php)): contoh pencarian sintetis, visibilitas dokumen sensitif, dan langkah lanjut.
  - **Detail, Layanan, Pengembalian, Pemindahan, Box, Map, Cek Fisik**: petunjuk prasyarat, perbaikan galat konflik versi, contoh sintetis, dan hasil setelah simpan pada masing-masing titik kerja tanpa pengulangan.

### 2.5 Penyelesaian Kecil P4 — Satu Pintu “Tindakan lain” di Detail
- **[`resources/views/elabel/dynamic/catalog/show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php):**
  - Merapikan duplikasi ringkasan `"Tindakan lain"` menjadi **tepat satu** `<summary>` `"Tindakan lain"` (pada `.arsip-other-actions-menu` di kepala halaman yang mengarah ke `#form-exit-arsip` tanpa JS dan membuka `#modalShowExitItem` dengan JS).
  - Bagian `<details id="form-exit-arsip">` menggunakan ringkasan `"Keluarkan dari katalog aktif (formulir langsung)"`, tetap otomatis `open` saat galat validasi atau hash `#form-exit-arsip`, serta mempertahankan konfirmasi, pembatalan, penguncian saat pinjaman aktif, pemulihan, dan pembatasan izin.

---

## 3. Ringkasan Pengujian & Bukti

| Pengujian | Status | Hasil | Bukti |
|---|---|---|---|
| **P5.1 Sebelum Perbaikan** (`ArchiveUxSimplificationP5ServiceTypeTest`) | **FAIL (Reproduksi)** | `0/1` lulus — bug baris 46 tereproduksi (`scan_digital` terpilih `0`) | [`p5-1-before-fix.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-1-before-fix.log") |
| **P5.1 Sesudah Perbaikan** (`ArchiveUxSimplificationP5ServiceTypeTest`) | **PASS** | `1/1` tes, `15` asersi | [`p5-1-after-fix.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-1-after-fix.log") |
| **Tes Terarah P4 + P5 + P6** (`P4A`, `P4B`, `P5ServiceType`, `P5P6OperationsStorageHelp`) | **PASS** | `10/10` tes, `247` asersi (mencakup 3 peran, 2 unit, fitur opsional mati, pinjaman ganda 409, pengeluaran saat dipinjam 409, pindah box penuh/lintas unit/elektronik 422, konsistensi slot & riwayat, tepat 1 pintu `Tindakan lain`) | [`p5-p6-targeted-phpunit.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/p5-p6-targeted-phpunit.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel`** (SQLite terisolasi, FK ON, env bersih) | **PASS** | **`289/289` tes, `5.488` asersi**, `53,030s`, memori `123.50 MB` (+4 tes, +79 asersi dari P4) | [`phpunit-full.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/phpunit-full.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel`** (MySQL 8 privat) | **NOT TESTED** | Terhalang sandbox (tidak ada akses soket/port MySQL `127.0.0.1:3306`) | Jalankan oleh Codex |
| **JavaScript Terpisah** (`arsip-services-movements`, `arsip-catalog-modals`, `arsip-register-wizard`, `arsip-remote-select`) | **PASS** | **`12/12` tes lulus** (`2/2` P5 layanan/pemindahan, `3/3` P4 modal, `6/6` P3B.1 wizard, `1/1` remote select) | [`js-all.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/js-all.log") |
| **JS `arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | Terhalang sandbox (membutuhkan biner Chrome/Chromium) | Jalankan oleh Codex |
| **Build Vite Terisolasi** (`/tmp/p5p6_build_copy`, `npm run build`) | **PASS** | `1,70s` — `app-wYGkulB9.css` (`421.06 kB`), `app-DvcJEp4x.js` (`266.08 kB`) | [`vite-build.log`](../../README.md#arsip-pengembangan "evidence/p5-p6/vite-build.log") |
| **Chrome `1366×768` & `360×800`** (JS aktif & tanpa JS) | **NOT TESTED** | Biner Chrome tidak tersedia di sandbox | Jalankan oleh Codex |
| **PHP Lint & `git diff --check`** | **PASS** | Bersih tanpa galat sintaks atau whitespace | — |

---

## 4. Daftar Berkas Khusus Paket P5–P6

- **Diubah:**
  1. [`resources/views/elabel/dynamic/operations/services.blade.php`](../../../resources/views/elabel/dynamic/operations/services.blade.php)
  2. [`resources/views/elabel/dynamic/operations/returns.blade.php`](../../../resources/views/elabel/dynamic/operations/returns.blade.php)
  3. [`resources/views/elabel/dynamic/operations/movements.blade.php`](../../../resources/views/elabel/dynamic/operations/movements.blade.php)
  4. [`resources/views/elabel/dynamic/locations/boxes.blade.php`](../../../resources/views/elabel/dynamic/locations/boxes.blade.php)
  5. [`resources/views/elabel/dynamic/locations/folders.blade.php`](../../../resources/views/elabel/dynamic/locations/folders.blade.php)
  6. [`resources/views/elabel/dynamic/inventories/index.blade.php`](../../../resources/views/elabel/dynamic/inventories/index.blade.php)
  7. [`resources/views/elabel/dynamic/inventories/show.blade.php`](../../../resources/views/elabel/dynamic/inventories/show.blade.php)
  8. [`resources/views/elabel/dynamic/catalog/show.blade.php`](../../../resources/views/elabel/dynamic/catalog/show.blade.php)
  9. [`resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php`](../../../resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php)
  10. [`resources/views/elabel/dynamic/catalog/index.blade.php`](../../../resources/views/elabel/dynamic/catalog/index.blade.php)
  11. [`resources/views/elabel/dynamic/catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php)
  12. [`resources/views/elabel/dashboard-unit.blade.php`](../../../resources/views/elabel/dashboard-unit.blade.php)
  13. [`resources/css/pages/_arsip-bidang.scss`](../../../resources/css/pages/_arsip-bidang.scss)
- **Baru:**
  14. [`tests/Feature/ArchiveUxSimplificationP5ServiceTypeTest.php`](../../../tests/Feature/ArchiveUxSimplificationP5ServiceTypeTest.php)
  15. [`tests/Feature/ArchiveUxSimplificationP5P6OperationsStorageHelpTest.php`](../../../tests/Feature/ArchiveUxSimplificationP5P6OperationsStorageHelpTest.php)
  16. [`tests/js/arsip-services-movements.test.mjs`](../../../tests/js/arsip-services-movements.test.mjs)
  17. [`docs/elabel/ux-simplification/27-P5-P6-HASIL.md`](27-P5-P6-HASIL.md) & [`docs/elabel/ux-simplification/evidence/p5-p6/`](../../README.md#arsip-pengembangan "evidence/p5-p6/")

---

## 5. Sisa Risiko & Panduan Audit Akhir Codex

1. **MySQL 8 privat, `arsip-unit-draft-guard.test.mjs`, dan Chrome `1366×768` & `360×800` (JS aktif & tanpa JS):** Belum dapat dieksekusi di sandbox; memerlukan verifikasi independen Codex menggunakan hasil build CSS terbaru (`app-wYGkulB9.css`).
2. **Simulasi berurutan vs konkurensi nyata & uji petugas:** Tes PHPUnit memverifikasi aturan penolakan pinjaman ganda dan pengeluaran saat dipinjam secara berurutan pada transaksi tunggal; uji beban/konkurensi nyata dan evaluasi petugas lapangan tetap di luar lingkup pengujian otomatis ini.
3. **Aset `public/build` workspace utama:** Sengaja tidak diubah selama pengembangan agar sesuai kebijakan; perlu dibuild saat integrasi/rilis.

---

## 6. Prosedur Pemulihan Paket P5–P6 Saja (Kembali ke Keadaan Akhir P4)

```bash
cp docs/elabel/ux-simplification/evidence/p5-p6/services.blade.php.before-p5 resources/views/elabel/dynamic/operations/services.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/returns.blade.php.before-p5 resources/views/elabel/dynamic/operations/returns.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/movements.blade.php.before-p5 resources/views/elabel/dynamic/operations/movements.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/boxes.blade.php.before-p5 resources/views/elabel/dynamic/locations/boxes.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/folders.blade.php.before-p5 resources/views/elabel/dynamic/locations/folders.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/inventories-index.blade.php.before-p5 resources/views/elabel/dynamic/inventories/index.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/inventories-show.blade.php.before-p5 resources/views/elabel/dynamic/inventories/show.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/show.blade.php.before-p5 resources/views/elabel/dynamic/catalog/show.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/index.blade.php.before-p5 resources/views/elabel/dynamic/catalog/index.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/create.blade.php.before-p5 resources/views/elabel/dynamic/catalog/create.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/dashboard-unit.blade.php.before-p5 resources/views/elabel/dashboard-unit.blade.php
cp docs/elabel/ux-simplification/evidence/p5-p6/_arsip-bidang.scss.before-p5 resources/css/pages/_arsip-bidang.scss
rm -f tests/Feature/ArchiveUxSimplificationP5ServiceTypeTest.php tests/Feature/ArchiveUxSimplificationP5P6OperationsStorageHelpTest.php tests/js/arsip-services-movements.test.mjs
```

---

**Seluruh paket P5, P6, dan penyelesaian kecil P4 dihentikan di sini untuk audit akhir Codex. Tidak ada commit, push, maupun deployment yang dilakukan.**
