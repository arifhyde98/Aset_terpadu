# P0 — Rekomendasi Eksekusi & Keputusan Menuju P1

- **Rekomendasi Status:** **CONDITIONAL GO P1**
- **Basis Verifikasi:** Commit `1b0e673`, PHPUnit SQLite terisolasi `266/266` lulus (`4.857` asersi), `arsip-remote-select.test.mjs` lulus, Vite build terisolasi lulus (`1.71s`), 0 perubahan kode aplikasi, 0 perubahan database existing.

---

## 1. Alasan Rekomendasi `CONDITIONAL GO P1`

Proyek siap melangkah ke **P1 (Bahasa dan Navigasi)** dengan **2 syarat pra-merge / pra-rilis** yang perlu dipenuhi karena batasan lingkungan sandbox pada P0:

1. **Mengapa GO (Fondasi Kuat & Terbukti):**
   - Seluruh 9 temuan awal Codex telah diverifikasi secara independen dengan bukti kode aktual (`8 CONFIRMED`, `1 PARTIALLY CONFIRMED`).
   - Seluruh 266 tes PHPUnit `Archive|Elabel` pada SQLite ber-FK aktif lulus 100% (`4.857` asersi, 0 gagal, 0 error, 0 dilewati).
   - Batas keamanan & isolasi lintas modul (14 mekanisme keamanan, 9 Policy, `RestrictAdminArsip`, `ResolveArchiveUnit`, `.arsip-bidang-scope`) sangat matang dan terdokumentasi penuh.
   - Ruang lingkup P1 terisolasi dengan risiko rendah–sedang (hanya label navigasi, pembeda 2 dashboard, dan tautan kembali ke beranda unit pada `unit-header-bar.blade.php`, tanpa migrasi dan tanpa perubahan URL).

2. **Mengapa CONDITIONAL (Syarat Sebelum Merge P1 / Masuk P2):**
   - **Syarat 1 — Baseline MySQL 8 Terisolasi:** Karena sandbox tidak dapat menjangkau `127.0.0.1:3306`, Codex atau eksekutor pada lingkungan staging MySQL 8 perlu menjalankan sekali `php artisan test --filter='Archive|Elabel'` terhadap database MySQL 8 terisolasi (dengan `ARSIP_BIDANG_*=false`) agar baseline MySQL tercatat sebelum P1 di-merge.
   - **Syarat 2 — Baseline Visual Browser Chrome & Screenshot P0:** Karena `/opt/google/chrome/google-chrome` tidak dapat dieksekusi di dalam sandbox, `tests/js/arsip-unit-draft-guard.test.mjs` dan pengambilan screenshot baseline `1366×768` & `360×800` ke `docs/elabel/ux-simplification/evidence/p0/` perlu dijalankan pada lingkungan staging yang memiliki akses Chrome sebelum perbandingan visual P1/P2 dilakukan.

---

## 2. Daftar Temuan yang Memerlukan Keputusan Codex

Sebelum eksekusi P1 dimulai, mohon keputusan Technical Reviewer (Codex) atas 5 poin berikut:

1. **Prioritas Perbaikan Bug DOM `UX-P0-010` (`catalog/show.blade.php` L172 & L281):**
   - Saat ini `@include('elabel.dynamic.catalog.partials.show-operation-modals')` dirender ganda (di dalam loop `primaryVersions` dan di bawah halaman).
   - *Pertanyaan:* Apakah perbaikan 1 baris ini ditangani pada **P4 (Katalog & Detail)** sesuai peta fase, atau dieksekusi sebagai **hotfix kecil terpisah sebelum P4**?
2. **Prioritas Perbaikan `UX-P0-011` (`catalog/index.blade.php` L138–150):**
   - `#modalCatalogQuickView` berada di dalam `<form method="GET">` filter. Direkomendasikan diperbaiki pada **P4**. Mohon konfirmasi.
3. **Konfirmasi Penamaan Akhir Label P1:**
   - Usulan dari dokumen Codex:
     - `Dashboard Arsip` (Admin/Superadmin) → **`Arsip Khusus — BPKB, Sertifikat, Surat Penyerahan`** (atau versi ringkas di sidebar/mobile: `Arsip Khusus`).
     - `Dashboard Arsip Bidang` → **`Arsip Bidang — Beranda Unit`** (atau `Beranda Arsip Bidang`).
     - Kelompok 1: `Katalog & Registrasi` → `Cari & Tambah Arsip`; `Registrasi & Impor` → `Tambah Arsip`; `Stock Opname` → `Cek Fisik Arsip`; `Konfigurasi Penyimpanan` → `Pengaturan Penyimpanan`.
   - *Pertanyaan:* Mohon konfirmasi label baku akhir yang digunakan untuk memperbarui asersi `ArchiveNavigationTest` & `ArchiveUxV3P3FiveGroupNavigationTest` di P1.
4. **Konfirmasi Tidak Menambah Feature Flag UI:**
   - Sesuai evaluasi objektif di [07-P0-RISK-REGISTER.md](07-P0-RISK-REGISTER.md), disarankan **tidak menambah feature flag UI baru** dan mengandalkan rollback per fase. Mohon persetujuan.
5. **Isolasi Env PHPUnit (`UX-P0-013`):**
   - Apakah `phpunit.xml` tetap tidak diubah (cukup lewat env CLI `ARSIP_BIDANG_*=false`), atau disetujui penambahan default `<env name="ARSIP_BIDANG_ENABLED" value="false"/>` dkk. di `phpunit.xml` pada tahap persiapan P1?

---

## 3. Rencana Kerja P1 (Hanya Setelah Persetujuan Codex)

Apabila Codex memberikan persetujuan `GO P1`:
1. Buat cabang kerja terisolasi (mis. `dev/ux-simplification-p1`) dari `main` (`1b0e673`).
2. Perbarui label di `ArchiveNavigation.php`, `ArchiveLocalNavigation.php`, `sidebar.blade.php`, `horizontal-topbar.blade.php`, dan `bottom-nav.blade.php`.
3. Tambahkan tautan kembali ke Beranda Unit pada `unit-header-bar.blade.php` dengan mempertahankan seluruh proteksi draf JS & fallback non-JS.
4. Sesuaikan ekspektasi label pada tes navigasi tanpa melemahkan pemeriksaan rute, jumlah tautan (14/13), izin peran, atau isolasi 3 arsip khusus.
5. Jalankan penuh PHPUnit SQLite + MySQL 8, 2 tes JS, build Vite, dan verifikasi browser Classic/Horizontal/Mobile `360×800` & `1366×768` + 1 alur baca SIPAT/eRANDIS/Pemanfaatan.

---

## 4. Konfirmasi Penghentian Fase P0

- Seluruh 8 dokumen wajib P0 telah selesai disusun di `docs/elabel/ux-simplification/`.
- **0 file kode aplikasi diubah.**
- **0 migrasi dijalankan pada database existing.**
- **Tidak ada commit, push, deployment, maupun implementasi P1–P8.**
- Menunggu hasil review dan instruksi berikutnya dari Codex.
