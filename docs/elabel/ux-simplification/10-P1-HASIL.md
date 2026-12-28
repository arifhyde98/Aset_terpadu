# P1 — Laporan Hasil Penyederhanaan Bahasa dan Navigasi

- **Tanggal:** 28 Desember 2026
- **Basis Kode:** `1b0e673` (`main` / `origin/main`)
- **Acuan Instruksi:** [09-REVIEW-P0-PERINTAH-P1.md](09-REVIEW-P0-PERINTAH-P1.md)
- **Status P1:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BELUM SIAP DIGABUNG** *(menunggu verifikasi independen Codex pada MySQL 8 terisolasi, tes JS `arsip-unit-draft-guard.test.mjs`, serta bukti visual Chrome desktop `1366×768`, mobile `360×800`, dan tanpa JavaScript yang terhalang sandbox)*
- **Rekomendasi:** **HOLD MERGE — LANJUT AUDIT CODEX (MySQL 8 & Chrome)** sebelum keputusan persetujuan merge P1 / lanjut P2.

---

## 1. Daftar Lengkap Berkas yang Berubah & Ditambahkan

### A. Kode Aplikasi (7 Berkas — Sesuai Batasan P1)
1. `app/Services/Elabel/ArchiveNavigation.php` — Memperbarui 4 label yang disetujui (`Cari & Tambah Arsip`, `Tambah Arsip`, `Cek Fisik Arsip`, `Pengaturan Penyimpanan`) dengan tetap mempertahankan 5 kelompok, urutan, URL, penanda aktif tunggal, dan batas tautan `14/13/13`.
2. `app/Services/Elabel/ArchiveLocalNavigation.php` — Menyelaraskan 2 label navigasi lokal (`Cek Fisik Arsip` pada tab Penyimpanan Fisik, `Pengaturan Penyimpanan` pada tab Pengaturan Arsip). Akses `Import Massal` dan `Upload Massal` pada tab registrasi tetap utuh.
3. `resources/views/layouts/partials/sidebar.blade.php` — Memisahkan label pintu masuk dashboard per peran (`Arsip Khusus` → `elabel.dashboard` dan `Beranda Arsip Bidang` → `elabel.dynamic.dashboard` untuk `superadmin`/`admin`; `Beranda Arsip Bidang` → `elabel.dashboard` untuk `admin_arsip`).
4. `resources/views/layouts/partials/horizontal-topbar.blade.php` — Menyelaraskan label & tooltip dashboard per peran persis sama dengan Sidebar Classic.
5. `resources/views/layouts/partials/bottom-nav.blade.php` — Mempertahankan tombol ringkas `Arsip` di bilah bawah dengan `aria-label` kontekstual per peran, mengganti kartu dashboard offcanvas (`Arsip Khusus` + `BPKB, Sertifikat & Surat` untuk `superadmin`/`admin`; `Arsip Bidang` + `Beranda Unit` menggantikan `Dokumen & Box` untuk `admin_arsip`).
6. `resources/views/elabel/dynamic/partials/unit-header-bar.blade.php` — Menambahkan tautan GET polos `Beranda Arsip Bidang` (`data-arsip-home-link="1"`) **di luar** formulir ganti unit (`.js-arsip-unit-switcher-form`), mengarah ke `elabel.dashboard` untuk `admin_arsip` dan `elabel.dynamic.dashboard` untuk `superadmin`/`admin`. Berfungsi tanpa JavaScript dan tidak mengirim formulir ganti unit.
7. `resources/views/elabel/dashboard-unit.blade.php` — Menyelaraskan judul beranda menjadi `Beranda Arsip Bidang` (badge `Unit Aktif`) tanpa mengubah susunan kartu maupun logika data.

### B. Pengujian Otomatis (5 Berkas)
8. `tests/Feature/ArchiveUxSimplificationP1NavigationTest.php` *(baru)* — `4` tes baru (`+180` asersi) menggunakan `DOMDocument`/`DOMXPath` yang memverifikasi pasangan teks + `href` + `aria-label` per elemen pada 3 navigasi, 3 peran (`superadmin`, `admin`, `admin_arsip`), fitur aktif/mati, 0/1/multi unit, posisi tautan beranda di luar `<form>` ganti unit, isolasi `opd`/`kpb`/tamu, dan keutuhan modul lain (SIPAT, eRANDIS, Pemanfaatan, BPKB).
9. `tests/Feature/ArchiveMenuSeparationTest.php` — Penyesuaian asersi label lama `Dashboard Arsip Bidang` / `Dashboard Manajemen Arsip` → `Arsip Khusus` & `Beranda Arsip Bidang` sambil tetap menguji rute dan isolasi.
10. `tests/Feature/ArchiveRoleBoundaryTest.php` — Penyesuaian asersi judul `Dashboard Manajemen Arsip` → `Beranda Arsip Bidang` + penambahan `assertDontSee('Arsip Khusus')`.
11. `tests/Feature/ArchiveUxV3P3FiveGroupNavigationTest.php` — Penambahan asersi `assertNotContains('Cek Fisik Arsip', $labels)` untuk unit di luar pilot.
12. `tests/Feature/ArchiveInventoryTest.php` — Penyesuaian asersi tab lokal `Stock Opname` → `Cek Fisik Arsip` pada `unit-boxes.index`.
13. `tests/Feature/ArchiveWebWorkflowTest.php` — Penyesuaian asersi `Registrasi & Impor` → `Tambah Arsip` + penambahan verifikasi `Cari & Tambah Arsip` & `Pengaturan Penyimpanan`.

### C. Dokumentasi (2 Berkas)
14. `docs/elabel/ux-simplification/07-P0-RISK-REGISTER.md` — Koreksi entri `UX-P0-011` sesuai Keputusan #2 Codex (konfirmasi dua salinan `#modalCatalogQuickView` pada `catalog/index.blade.php` baris 137 & 339 untuk dihapus pada P4).
15. `docs/elabel/ux-simplification/10-P1-HASIL.md` *(baru)* — Laporan hasil pelaksanaan P1 ini.

### D. Konfirmasi Batasan Ketat P1
- **0 perubahan** pada `routes/`, `database/migrations/`, `app/Policies/`, `app/Http/Middleware/`, `app/Http/Controllers/`, `app/Http/Requests/`, `config/`, `phpunit.xml`, `resources/css/`, `resources/js/`, `catalog/index.blade.php` (`UX-P0-011`), `catalog/show.blade.php` (`UX-P0-010`), `operations/services.blade.php` (`UX-P0-003`), maupun modul SIPAT/eRANDIS/Pemanfaatan/3 Arsip Khusus.
- **0 commit, 0 push, 0 deployment.**

---

## 2. Perbandingan Sebelum dan Sesudah (Label & Tujuan Rute per Peran)

### A. Pintu Masuk Dashboard (Classic Sidebar · Horizontal Topbar · Mobile Bottom Nav & Offcanvas)

| Peran & Kondisi | Lokasi | Sebelum (P0) | Sesudah (P1) | Tujuan Rute |
|---|---|---|---|---|
| **Superadmin / Admin** (fitur aktif) | Sidebar & Topbar | `Dashboard Arsip` · `Dashboard Arsip Bidang` | **`Arsip Khusus`** *(tooltip: BPKB, Sertifikat Tanah, Surat Penyerahan)* · **`Beranda Arsip Bidang`** | `elabel.dashboard` · `elabel.dynamic.dashboard` |
| **Superadmin / Admin** (fitur aktif) | Mobile Offcanvas | `Dashboard Arsip` (`Dokumen & Box`) · `Arsip Bidang` (`Dashboard Unit`) | **`Arsip Khusus`** (`BPKB, Sertifikat & Surat`) · **`Arsip Bidang`** (`Beranda Unit`, `aria-label="Beranda Arsip Bidang"`) | `elabel.dashboard` · `elabel.dynamic.dashboard` |
| **Superadmin / Admin** (fitur mati) | Sidebar, Topbar, Mobile | `Dashboard Arsip` | **`Arsip Khusus`** *(tidak ada `Beranda Arsip Bidang`)* | `elabel.dashboard` |
| **Admin Arsip** (fitur aktif) | Sidebar & Topbar | `Dashboard Arsip` | **`Beranda Arsip Bidang`** *(tanpa `Arsip Khusus`)* | `elabel.dashboard` |
| **Admin Arsip** (fitur aktif) | Mobile Offcanvas | `Dashboard Arsip` (`Dokumen & Box`) | **`Arsip Bidang`** (`Beranda Unit`, `aria-label="Beranda Arsip Bidang"`) | `elabel.dashboard` |
| **Semua Peran Arsip** | Bilah Bawah Mobile | `Arsip` *(tanpa `aria-label` khusus)* | `Arsip` + `aria-label` kontekstual (`Beranda Arsip Bidang` bagi `admin_arsip`; `Arsip Khusus (...)` bagi `admin`/`superadmin`) | `elabel.dashboard` |
| **Semua Peran Arsip** (halaman unit non-beranda) | `unit-header-bar.blade.php` | Tidak ada tautan kembali | **`Beranda Arsip Bidang`** *(anchor GET polos di luar `<form>` ganti unit)* | `elabel.dashboard` (`admin_arsip`) / `elabel.dynamic.dashboard` (`admin`/`superadmin`) |

### B. 5 Kelompok Navigasi Utama & Navigasi Lokal (Jumlah Tetap `14 / 13 / 13`)

| Area | Sebelum (P0) | Sesudah (P1) | Rute Tujuan (Tetap) |
|---|---|---|---|
| Judul Kelompok 1 | `Katalog & Registrasi` | **`Cari & Tambah Arsip`** | — |
| Tautan 2 Kelompok 1 | `Registrasi & Impor` | **`Tambah Arsip`** *(Impor & Upload Massal tetap di tab lokal)* | `elabel.dynamic.register.create` |
| Tautan 3 Kelompok 2 & Tab Lokal Lokasi | `Stock Opname` | **`Cek Fisik Arsip`** | `elabel.dynamic.inventories.index` |
| Tautan 2 Kelompok 5 & Tab Lokal Pengaturan | `Konfigurasi Penyimpanan` | **`Pengaturan Penyimpanan`** | `elabel.dynamic.storage-settings.index` |
| 4 Kelompok Lain | `Penyimpanan Fisik`, `Layanan Arsip`, `Laporan & Retensi`, `Pengaturan Arsip` | **Tetap tidak berubah** | Tetap |

---

## 3. Hasil Pengujian & Perbandingan Terhadap Baseline P0

| Pengujian | Status | Hasil P1 | Pembanding P0 | Keterangan |
|---|---|---|---|---|
| **PHPUnit `Archive\|Elabel` (SQLite terisolasi, FK ON, boolean flags `false`)** | **PASS** | **`270 / 270` tes, `5.037` asersi**, `0` gagal, `0` error (`48.163s`, `121.50 MB`) | `266 / 266` tes, `4.857` asersi (`47.503s`) | **+4 tes, +180 asersi** dari `ArchiveUxSimplificationP1NavigationTest`. 0 regresi. |
| **PHPUnit `Archive\|Elabel` (MySQL 8 terisolasi)** | **NOT TESTED** | — | `266 / 266` tes, `4.856` asersi (`44.190s` — hasil Codex) | Terhalang sandbox (`ERROR 2003` pada `127.0.0.1:3306`). Wajib dijalankan Codex sebelum merge. |
| **JS `tests/js/arsip-remote-select.test.mjs`** | **PASS** | **`1 / 1` lulus** (`12.72s`) | `1 / 1` lulus (`12.35s`) | `service`, `movement`, `upload` lulus. |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | — | `1 / 1` lulus (hasil Codex di luar sandbox) | Memerlukan biner Chrome/Chromium di luar sandbox. Wajib dijalankan ulang oleh Codex untuk memverifikasi perilaku draft guard dengan tautan beranda baru. |
| **Build Frontend Terisolasi (`/tmp/p1_build_copy`, `npm run build`)** | **PASS** | **Lulus (`12.38s`)** — Vite `6.4.2`, `119` modul, `app-DvbQidkY.css` (`416.45 kB`), `app-DvcJEp4x.js` (`266.08 kB`) | Lulus (`1.71s`) | Hash aset identik (0 perubahan CSS/JS). |
| **PHP Lint (`php -l`) & `git diff --check`** | **PASS** | `0` syntax error, `0` whitespace warning | Bersih | Seluruh file PHP & diff bersih. |
| **Isolasi Modul Lain (SIPAT, eRANDIS, Pemanfaatan, BPKB)** | **PASS (PHPUnit)** | `sipat.dashboard`, `erandis.dashboard`, `pemanfaatan.index`, `elabel.bpkb.index` → `200 OK` dengan menu utuh | — | Catatan: `pemanfaatan.dashboard` memakai fungsi SQL MySQL `YEAR()` sehingga pada SQLite diuji lewat `pemanfaatan.index` + verifikasi tautan `pemanfaatan.dashboard`. |
| **Browser Chrome (`1366×768`, `360×800`, Tanpa JS) & Screenshot `evidence/p0/`, `evidence/p1/`** | **NOT TESTED** | — | `NOT TESTED` (sandbox) | Biner `/opt/google/chrome/google-chrome` tidak dapat dieksekusi di dalam sandbox. |

---

## 4. Kendala & Hal yang Belum Diuji (Untuk Verifikasi Codex)

1. **MySQL 8 Terisolasi:** Tidak dapat dijangkau dari sandbox (`127.0.0.1:3306` ditolak). Perlu dijalankan oleh Codex terhadap salinan P1 untuk membandingkan dengan baseline MySQL `266/266` (`4.856` asersi) dan memastikan target `270/270` lulus.
2. **Browser Chrome Visual & Interaktif (`1366×768`, `360×800`, No-JS):** Tidak dapat dijalankan di dalam sandbox. Termasuk:
   - Pengambilan tangkapan layar pembanding `evidence/p0/` vs `evidence/p1/` untuk Sidebar Classic, Horizontal Topbar, dan Mobile Bottom Nav (3 peran, fitur aktif & mati).
   - Verifikasi visual tidak adanya teks terpotong pada `unit-header-bar.blade.php` dengan tautan baru `Beranda Arsip Bidang` di layar `360×800`.
   - Eksekusi `node --test tests/js/arsip-unit-draft-guard.test.mjs` dan uji interaktif meninggalkan formulir berisi draf saat mengklik tautan `Beranda Arsip Bidang` (catatan: secara teknis tautan beranda adalah `<a href>` navigasi biasa seperti tautan sidebar/local-nav; tidak mengirim form ganti unit dan tidak mengganggu event `submit` `.js-arsip-unit-switcher-form`).

---

## 5. Prosedur Pemulihan (Rollback) Khusus P1

Jika diperlukan pembatalan hanya perubahan P1 tanpa menyentuh file dokumentasi P0 atau perubahan lokal lainnya:

```bash
git checkout -- \
  app/Services/Elabel/ArchiveNavigation.php \
  app/Services/Elabel/ArchiveLocalNavigation.php \
  resources/views/layouts/partials/sidebar.blade.php \
  resources/views/layouts/partials/horizontal-topbar.blade.php \
  resources/views/layouts/partials/bottom-nav.blade.php \
  resources/views/elabel/dynamic/partials/unit-header-bar.blade.php \
  resources/views/elabel/dashboard-unit.blade.php \
  tests/Feature/ArchiveMenuSeparationTest.php \
  tests/Feature/ArchiveRoleBoundaryTest.php \
  tests/Feature/ArchiveUxV3P3FiveGroupNavigationTest.php \
  tests/Feature/ArchiveInventoryTest.php \
  tests/Feature/ArchiveWebWorkflowTest.php
rm -f tests/Feature/ArchiveUxSimplificationP1NavigationTest.php
```

Tidak ada migrasi database atau perubahan aset build production yang perlu dipulihkan.

---

**Pekerjaan P1 dihentikan di sini untuk audit independen Codex. Tidak melanjutkan ke P2 tanpa instruksi Codex.**
