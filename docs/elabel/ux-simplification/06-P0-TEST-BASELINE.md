# P0 — Baseline Pengujian Otomatis & Perbandingan Historis

Dokumen ini mencatat seluruh hasil pengukuran baseline pengujian P0 pada lingkungan terisolasi sebelum perubahan kode P1–P8, dibandingkan terhadap referensi historis audit UX V4.3 (`27 Desember 2026`) dan Penyimpanan Fisik P1–P2 (`d2a7e14`).

---

## 1. Spesifikasi Lingkungan & Verifikasi Isolasi

- **Commit (`HEAD`):** `1b0e673` (`main` / `origin/main`)
- **PHP:** `8.3.33` (CLI, Zend OPcache)
- **Laravel:** `12.67.0`
- **PHPUnit:** `11.5.56`
- **Node.js / npm / Vite:** `v22.23.2` / `10.9.8` / `6.4.2`
- **Driver Database Tersedia di PHP:** `pdo_sqlite`, `sqlite3`, `pdo_mysql`, `mysqli`, `pdo_pgsql`
- **Status Cache Konfigurasi (`bootstrap/cache/`):** Tidak terdapat `config.php` maupun `routes-*.php` (bebas override cache production).
- **Verifikasi Isolasi Efektif:**
  - Database SQLite uji dibuat khusus di `/tmp/p0_archive_test.sqlite` (`DB_CONNECTION=sqlite`, `DB_FOREIGN_KEYS=true`, `PRAGMA foreign_key_check = 0`) dan langsung dihapus setelah pengujian selesai.
  - `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `Storage::fake('local')`.
  - Build frontend diuji pada salinan kerja terisolasi di `/tmp/p0_build_copy` lalu dihapus sehingga `public/build` workspace utama tetap utuh.
  - **Temuan Penting Isolasi (`UX-P0-013`):** Menjalankan PHPUnit dengan `APP_ENV=testing` saja **tidak cukup** karena `.env` lokal proyek mendefinisikan `ARSIP_BIDANG_ENABLED=true` dan sub-fitur aktif. Tanpa override eksplisit `ARSIP_BIDANG_*=false`, 2 tes gagal palsu (`ArchiveFeatureFlagTest` & `ArchiveSchemaCompatibilityTest`). Dengan env bersih, **100% lulus (`266/266`)**.

---

## 2. Inventaris File Pengujian Terkait Archive & Elabel

- **PHPUnit Feature Tests (`tests/Feature/`):** **53 berkas** (`44` berkas `Archive*.php` + `9` berkas `Elabel*.php`), total **266 metode tes**.
- **JavaScript Tests (`tests/js/`):** **2 berkas** (`arsip-remote-select.test.mjs`, `arsip-unit-draft-guard.test.mjs`).

---

## 3. Hasil Pengujian Baseline P0

| Jenis Pengujian | Status | Total Tes | Asersi | Passed | Failed | Skipped | Durasi | Catatan / Error / Hambatan |
|---|---|---:|---:|---:|---:|---:|---:|---|
| **PHPUnit `Archive\|Elabel` — SQLite (FK ON, env bersih)** | **PASS** | `266` | `4.857` | `266` | `0` | `0` | `47.503s` | Memori puncak `121.50 MB`. Seluruh 266 tes lulus tanpa error/warning. |
| **PHPUnit `Archive\|Elabel` — SQLite (FK ON, tanpa override `ARSIP_BIDANG_*`)** *(Diagnostik isolasi)* | **FAIL (Env Leak)** | `266` | `4.848` | `264` | `2` | `0` | `51.361s` | 2 gagal karena `.env` lokal bocor ke `APP_ENV=testing`: `ArchiveFeatureFlagTest` (L28) & `ArchiveSchemaCompatibilityTest` (L361, 37 kueri > 20). |
| **PHPUnit `Archive\|Elabel` — MySQL 8 Terisolasi** | **NOT TESTED** | — | — | — | — | — | — | **Terhalang sandbox:** `mysql -h 127.0.0.1` gagal dengan `ERROR 2003 (HY000): Can't connect to MySQL server on '127.0.0.1:3306' (111)`. |
| **JS — `tests/js/arsip-remote-select.test.mjs`** | **PASS** | `1` | — | `1` | `0` | `0` | `12.35s` | `ALL F02-R1 & F02-R2 REMOTE SELECT TESTS PASSED (service, movement, upload)!` |
| **JS — `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED (Blocked)** | `1` | — | `0` | `1` | `0` | `0.013s` | **Terhalang sandbox:** `AssertionError: Chrome/Chromium binary is required to run F01-R1 browser regression test` (`/opt/google/chrome/google-chrome` tidak dapat diakses dari sandbox). |
| **Build Frontend Terisolasi (`npm run build`)** | **PASS** | `1` | — | `1` | `0` | `0` | `1.71s` | Vite `6.4.2`, `119` modul terkompilasi (`app-DvbQidkY.css` `416.45 kB`, `app-DvcJEp4x.js` `266.08 kB`, `manifest.json` `15.29 kB`). Warning: `335` peringatan deprecasi Dart Sass (`@import`, `if()`, `color-functions`) dari Bootstrap 5. |
| **Browser Desktop `1366×768`** | **NOT TESTED** | — | — | — | — | — | — | **Terhalang sandbox:** biner Chrome tidak dapat dieksekusi di dalam sandbox. Tidak ada screenshot P0 baru yang dibuat. |
| **Browser Mobile `360×800`** | **NOT TESTED** | — | — | — | — | — | — | **Terhalang sandbox:** biner Chrome tidak dapat dieksekusi di dalam sandbox. |
| **Pengujian Tanpa JavaScript (S24)** | **PASS (PHPUnit/DOM)** | — | — | — | — | — | — | Jalur server-side tanpa JS terverifikasi pada `ArchiveUxV41ModalRevisionTest` (tinjauan pencabutan izin tanpa JS), `ArchiveUxV3P2LocalNavigationTest` (tab GET murni), dan `ArchiveRegistrationLocationTest` (field fisik tetap aktif). Verifikasi visual browser no-JS menunggu lingkungan dengan Chrome. |

---

## 4. Pembanding Historis (UX V4.3 → Penyimpanan Fisik P1–P2 → Baseline P0)

| Metrik | Audit UX V4.3 (`7ed25d0`, 27 Des 2026) | Penyimpanan Fisik P1–P2 (`d2a7e14`, 27 Des 2026) | Baseline P0 (`1b0e673`, 28 Des 2026) | Selisih / Penyebab |
|---|---:|---:|---:|---|
| PHPUnit SQLite `Archive\|Elabel` | `246 / 246` (`4.482` asersi) | `257 / 257` (`4.727` asersi) | **`266 / 266` (`4.857` asersi)** | **+20 tes / +375 asersi** dibanding V4.3 (tambahan tes Penyimpanan Fisik P1–P2, Seeder BMD Unit 1 `ArchiveBmdSeederTest`, dan Surat Penyerahan). |
| PHPUnit MySQL 8 `Archive\|Elabel` | `246 / 246` (`4.481` asersi) | `257 / 257` (`4.726` asersi) | **NOT TESTED** *(sandbox)* | Perlu dijalankan ulang di lingkungan staging dengan MySQL 8 terisolasi sebelum merge P1. |
| JS `arsip-remote-select.test.mjs` | Lulus | Lulus | **PASS** | Konsisten lulus. |
| JS `arsip-unit-draft-guard.test.mjs` | Lulus | Lulus | **NOT TESTED** *(sandbox)* | Membutuhkan biner Chrome/Chromium. |
| Browser Chrome Desktop & Mobile | `18/18` modal + `6/6` no-JS grant review | Lulus (konfirmasi map, tingkat, fallback) | **NOT TESTED** *(sandbox)* | Membutuhkan biner Chrome/Chromium di luar sandbox untuk screenshot P0. |

---

## 5. Catatan Teknis Bootstrap SQLite Terisolasi (`UX-P0-016`)

Saat membangun database SQLite uji dari nol untuk `Archive|Elabel`, dua migrasi historis proyek di luar Arsip Bidang (`2026_09_15_110000_unify_master_opd_tables.php` dan `2026_09_30_000001_create_master_nama_aset_table.php`) gagal di SQLite karena memuat pernyataan khusus MySQL (`SET FOREIGN_KEY_CHECKS=0;` dan `SET SESSION sql_mode = '';`). Sesuai prosedur audit V2.2, database SQLite uji harus menandai kedua migrasi tersebut pada tabel `migrations`, menjalankan sisa migrasi, lalu menyelaraskan FK `opd(id) → opds(id)` & `aset_tanah(id) → aset_tanah(id_aset)` + `VACUUM` + `PRAGMA foreign_key_check = 0`.
