# P3B.1 — Laporan Perbaikan Konsistensi Refresh Lokasi (R01) & Keterbacaan Mobile (R02)

- **Tanggal:** 28 Desember 2026
- **Acuan Instruksi:** [22-REVIEW-P3B-PERINTAH-P3B-1.md](22-REVIEW-P3B-PERINTAH-P3B-1.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT CODEX** *(0 perubahan pada backend, database, controller, service, policy, middleware, route, maupun layout global; bukti P3B di `evidence/p3b/` tetap utuh; 0 commit/push/deployment; tidak mengerjakan P4)*

---

## 1. Ringkasan Perbaikan per Temuan

### R01 · Penjagaan Konsistensi Penyegaran Lokasi & Ringkasan Tahap 3
- **Berkas:** [`resources/views/elabel/dynamic/catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php)
- **Perbaikan:**
  1. **Status penyegaran di luar panel lipat:** Elemen `#archiveRefreshStatus` dipindahkan keluar dari `<details id="archiveLocationFilterDetails">` agar status *"Memuat ulang..."* maupun peringatan penahanan tetap terlihat meski panel filter lokasi ditutup.
  2. **Penjagaan terpusat (`isLocationRefreshInFlight` & `isRelevantRefreshPending()`):**
     - Menahan masuk Tahap 3 dan pengiriman formulir pada **seluruh jalur**: tombol `Lanjut` (`#btnWizardStep2Next`), indikator langkah 3 (`#wizardStepBtn3`), ketikan `Enter`, dan event `submit` langsung (sebelum `isSubmitting = true`).
     - Menampilkan peringatan terlihat pada `#archiveRefreshStatus` (`role="alert"`) saat petugas mencoba meninjau atau menyimpan sebelum penyegaran selesai.
  3. **Keamanan respons asinkron:**
     - Pada `.finally()`, `isLocationRefreshInFlight` dan status tombol hanya dilepas jika `mySeq === refreshSeq`, sehingga respons lama yang selesai lebih dulu/belakangan tidak dapat menimpa data baru maupun membuka kunci permintaan yang masih berjalan.
     - Jika respons gagal atau dibatalkan (termasuk saat beralih ke bentuk `elektronik` yang memanggil `abortPendingRefresh()`), kunci langsung dilepas agar formulir tidak pernah macet.
     - Jika karena alasan apa pun respons baru tiba saat pengguna berada di Tahap 3, `renderReviewSummary()` otomatis diperbarui — atau jika box/map hilang, pengguna dikembalikan ke Tahap 2 agar konfirmasi ulang tetap berjalan.

### R02 · Penyempurnaan Keterbacaan & Tata Letak Ponsel (`360×800`)
- **Berkas:** [`resources/views/elabel/dynamic/catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php), [`resources/css/pages/_arsip-bidang.scss`](../../../resources/css/pages/_arsip-bidang.scss)
- **Perbaikan:**
  1. **Label indikator langkah pendek di layar sempit tanpa luapan teks:**
     - Pada `< 576px` (`d-sm-none`), tombol langkah menampilkan **`Identitas`**, **`Lokasi & Akses`**, dan **`Periksa`**; pada layar lebih lebar (`d-none d-sm-inline`) tetap menampilkan label lengkap, sementara atribut `aria-label` lengkap, judul bagian penuh, fokus keyboard, dan `aria-current="step"` tetap dipertahankan.
     - Menambahkan `min-width: 0; overflow: hidden;` pada `.arsip-wizard-step-btn` dan `.arsip-wizard-step-text` (`overflow-wrap: break-word; max-width: 100%`) tanpa memperkecil sasaran sentuh (`min-height: 48px`). Label tombol *Lanjut* & *Kembali* juga diringkas pada `< 576px`.
  2. **Menghapus pengulangan identitas unit secara aman:**
     - Memeriksa `$unitHeaderAlreadyShown` (kondisi yang sama dengan pemuatan `unit-header-bar` pada layout). Saat kepala unit sudah tampil, baris duplikat `Unit Aktif:` pada judul registrasi tidak lagi dirender; bila tampilan dibuka tanpa kepala unit, identitas unit tetap tampil.
     - Memadatkan margin/padding vertikal lokal pada kepala registrasi, stepper, dan judul Tahap 1 agar kolom **Jenis Arsip** naik ke atas bilah navigasi bawah (`y < 743px`) pada `360×800` sambil tetap menjaga akses lokal **Tambah Arsip / Import Massal / Upload Massal**.

---

## 2. Bukti Pengujian Sebelum & Sesudah Koreksi

Seluruh bukti tersimpan di [`evidence/p3b-1/`](../../README.md#arsip-pengembangan "evidence/p3b-1/") tanpa menimpa [`evidence/p3b/`](../../README.md#arsip-pengembangan "evidence/p3b/"):

| Pengujian | Sebelum Koreksi (P3B) | Sesudah Koreksi (P3B.1) | Bukti |
|---|---|---|---|
| **JS `tests/js/arsip-register-wizard.test.mjs`** (6 skenario: Enter/Ubah/XSS/klik ganda, Elektronik/batal jenis, **R01 refresh tertunda + lokasi ID sama**, **R01 map hilang**, **R01 dua respons terbalik**, **R01 gagal → coba ulang & batal Elektronik**) | **FAIL (`4/6` lulus, `2/6` gagal)** — mereproduksi bug R01 (Langkah 3 & submit tidak tertahan, respons lama membuka kunci prematur) | **PASS (`6/6` lulus, `226.85 ms`)** — 0 submit lolos selama refresh, ringkasan 100% sama dengan lokasi terbaru, tepat 1 submit sah lolos setelah tinjauan | Sebelum: [js-wizard-before-fix.log](../../README.md#arsip-pengembangan "evidence/p3b-1/js-wizard-before-fix.log")<br>Sesudah: [js-wizard-after-fix.log](../../README.md#arsip-pengembangan "evidence/p3b-1/js-wizard-after-fix.log") |
| **JS `tests/js/arsip-remote-select.test.mjs`** | PASS (`1/1`) | **PASS (`1/1`, `12.36 s`)** | [js-remote-select.log](../../README.md#arsip-pengembangan "evidence/p3b-1/js-remote-select.log") |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | NOT TESTED (sandbox) | **NOT TESTED** (butuh Chrome di luar sandbox) | Jalankan oleh Codex |
| **PHPUnit Regresi Penuh `Archive\|Elabel` (SQLite terisolasi, FK ON, env bersih)** | PASS (`279/279`, `5.230` asersi) | **PASS (`279/279`, `5.238` asersi, `49.923s`)** *(+8 asersi R01/R02 di `ArchiveUxSimplificationP3RegistrationTest`)* | [phpunit-full.log](../../README.md#arsip-pengembangan "evidence/p3b-1/phpunit-full.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel` (MySQL 8 privat)** | PASS oleh Codex (`279/279`) | **NOT TESTED** (terhalang sandbox `127.0.0.1:3306`) | Jalankan oleh Codex |
| **Build Frontend Terisolasi (`/tmp/p3b1_build_copy`, `npm run build`)** | PASS (`2.76 s`) | **PASS (`1.68 s`)** — `app-eTJ_JncK.css` (`419.56 kB`), `app-DvcJEp4x.js` (`266.08 kB`) | [vite-build.log](../../README.md#arsip-pengembangan "evidence/p3b-1/vite-build.log") |
| **Chrome `360×800` & `1366×768` (JS aktif & tanpa JS)** | Diuji Codex pada P3B | **NOT TESTED** (biner Chrome tidak tersedia di sandbox) | Langkah uji di Bagian 3 |
| **PHP Lint & `git diff --check`** | PASS | **PASS** (bersih) | — |

---

## 3. Panduan Verifikasi Independen untuk Codex

1. **MySQL 8 privat:** Jalankan `php artisan test --filter='Archive|Elabel'` pada database uji MySQL 8 (flag `ARSIP_BIDANG_*=false`) — ekspektasi `279/279` lulus.
2. **Tes JS lengkap:**
   ```bash
   node --test tests/js/arsip-register-wizard.test.mjs tests/js/arsip-remote-select.test.mjs tests/js/arsip-unit-draft-guard.test.mjs
   ```
3. **Chrome `360×800` & `1366×768` (dengan hasil build CSS P3B.1, JS aktif & tanpa JS):**
   - Pastikan pada `360×800` teks anak pada ketiga tombol `.arsip-wizard-step-btn` (`Identitas`, `Lokasi & Akses`, `Periksa`) tidak melampaui batas tombol (`child.right <= button.right`), tidak ada pengulangan `Unit Aktif:`, dan batas bawah kontrol `#archiveTypeSelect` berada di atas bilah navigasi bawah (`< 743px`).
   - Pastikan fokus kesalahan, akses keyboard, pilihan file saat *Ubah*, serta jalur tanpa JS tetap bekerja normal.

---

## 4. Daftar Berkas & Risiko Tersisa

### 4.1 Berkas Khusus P3B.1
- **Diubah:**
  1. `resources/views/elabel/dynamic/catalog/create.blade.php`
  2. `resources/css/pages/_arsip-bidang.scss`
  3. `tests/js/arsip-register-wizard.test.mjs`
  4. `tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php`
- **Baru:**
  5. `docs/elabel/ux-simplification/evidence/p3b-1/` (`create.blade.php.before-p3b1`, `_arsip-bidang.scss.before-p3b1`, `arsip-register-wizard.test.mjs.before-p3b1`, `p3b-1.diff`, `js-wizard-before-fix.log`, `js-wizard-after-fix.log`, `js-remote-select.log`, `phpunit-full.log`, `vite-build.log`)
  6. `docs/elabel/ux-simplification/23-P3B-1-HASIL.md`

### 4.2 Risiko Tersisa
1. **Build `public/build` di workspace utama belum diperbarui:** Seperti pada P3B, perubahan `_arsip-bidang.scss` perlu dibuild di workspace saat tahap integrasi/rilis agar tampilan browser lokal memuat CSS terbaru.
2. **Pengukuran piksel Chrome `360×800` & MySQL 8 belum dijalankan di sandbox:** Memerlukan verifikasi independen Codex.
3. **Evaluasi petugas nyata belum dilakukan:** Tetap diperlukan sebelum peluncuran luas (`20-HASIL-UJI-PETUGAS.md`).

---

## 5. Prosedur Pemulihan Terbatas P3B.1 Saja

Untuk mengembalikan hanya koreksi P3B.1 ke keadaan akhir P3B tanpa membatalkan P1–P3B:

```bash
cp docs/elabel/ux-simplification/evidence/p3b-1/create.blade.php.before-p3b1 resources/views/elabel/dynamic/catalog/create.blade.php
cp docs/elabel/ux-simplification/evidence/p3b-1/_arsip-bidang.scss.before-p3b1 resources/css/pages/_arsip-bidang.scss
cp docs/elabel/ux-simplification/evidence/p3b-1/arsip-register-wizard.test.mjs.before-p3b1 tests/js/arsip-register-wizard.test.mjs
```

Lalu hapus 8 baris asersi P3B.1 di bagian akhir metode `test_p3b_create_view_renders_single_form_with_nojs_full_visibility_and_safe_wizard_markup` pada `tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php`.

---

**Pekerjaan P3B.1 dihentikan di sini untuk audit independen dan keputusan Codex. Tidak melanjutkan ke P4 tanpa instruksi Codex.**
