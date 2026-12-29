# P3B — Laporan Implementasi Registrasi Arsip Tiga Langkah (Variasi B)

- **Tanggal:** 28 Desember 2026
- **Acuan Instruksi:** [20-PERINTAH-P3B-REGISTRASI.md](20-PERINTAH-P3B-REGISTRASI.md)
- **Referensi UX:** [prototype-p3a/variasi-b-tiga-langkah.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-b-tiga-langkah.html")
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT CODEX** *(0 perubahan pada controller, service, request, policy, middleware, route, database, maupun layout global; 0 commit/push/deployment; tidak mengerjakan P4; belum mengklaim variasi B lebih cepat atau terbukti lebih mudah sebelum evaluasi petugas nyata di `20-HASIL-UJI-PETUGAS.md`)*

---

## 1. Ringkasan Perubahan P3B

1. **Formulir Registrasi ([`resources/views/elabel/dynamic/catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php)):**
   - Mempertahankan **satu formulir aktif** `#archiveRegisterForm` (`method="POST"`, `enctype="multipart/form-data"`, `action="{{ route('elabel.dynamic.register.store') }}"`, `@csrf`, `_archive_unit_id`, `novalidate`), seluruh `name` input, seluruh ID elemen existing, endpoint penyegaran lokasi (`format=location_options`), unggahan file asli (`#archivePrimaryFile`), konfirmasi ganti jenis, konfirmasi map hilang (`#archiveLostFolderGate`), proteksi `beforeunload`, dan perilaku redirect/izin setelah berhasil.
   - **Tidak menyalin** mesin simulasi, timer, data latihan, pemilih peran, maupun nomor register buatan; **tidak menambah** kolom `opd_id` atau `keterangan`; **tidak menggunakan** penyimpanan permanen browser.
   - **Progresif & Aman Tanpa JavaScript:** Secara bawaan HTML, Tahap 1 (`#wizardStep1`), Tahap 2 (`#wizardStep2`), dan tombol kirim akhir (`#wizardFinalActions`) tampil utuh; indikator langkah (`#archiveWizardStepper`), tombol navigasi tahap (`type="button"`), dan Tahap 3 (`#wizardStep3`) mulai dengan `d-none` dan hanya diaktifkan di dalam blok `try/catch` setelah inisialisasi JS berhasil (jika gagal, otomatis memanggil `fallbackToFullForm()`).
   - **Tahap 1 · Identitas & Informasi Khusus:** Jenis Arsip (`old`/`type_id` tetap dipertahankan), Bentuk Dokumen, Nomor, Tahun, Perihal, dan Metadata Tambahan Dinamis. Jika tidak ada jenis aktif, panduan pengelola tetap tampil seperti sebelumnya.
   - **Tahap 2 · Penyimpanan & Akses:** Penyimpanan Fisik dengan panel filter lokasi lipat (`<details id="archiveLocationFilterDetails">`) yang tidak memblokir pemilihan box langsung, pemberitahuan khusus saat bentuk `elektronik` (`#archiveElectronicNotice`), unggah berkas digital asli (`#archivePrimaryFile`), tingkat akses (`#archiveAccessLevel`), serta peringatan pra-simpan dokumen sensitif (`#archiveSensitiveNotice`) yang membedakan `terbatas` vs `rahasia`/`sangat_rahasia`.
   - **Tahap 3 · Periksa & Simpan:** Membangun ringkasan seluruh nilai terbaru (termasuk metadata khusus, lokasi fisik atau keterangan non-box untuk Elektronik, nama & ukuran file asli, dan tingkat akses) sepenuhnya memakai `textContent` (aman dari XSS). Menyediakan tombol **Ubah** (`type="button"`) per bagian tanpa menghapus nilai maupun `FileList` pada `#archivePrimaryFile`.
   - **Validasi, `Enter`, & Simpan Ganda:** Validasi tahap menyelaraskan aturan `RegisterArchiveItemRequest` & `ArchiveRegistrationService` (termasuk metadata dinamis non-checkbox). Tombol `Enter` sebelum Tahap 3 dicegah mengirim `POST` dan memindahkan ke tahap berikutnya. Penjagaan tahap dan konfirmasi map hilang terintegrasi pada handler `submit` **sebelum** `isSubmitting = true`, sehingga validasi gagal tidak mengunci tombol kirim dan klik ganda menghasilkan maksimal 1 pengiriman.
   - **Pemulihan Kesalahan Server:** Blade menghitung `data-initial-error-step` (`1` untuk kesalahan identitas/metadata, `2` untuk box/map/file/akses, atau `1` untuk kesalahan umum) serta menampilkan ringkasan `#archiveServerErrorSummary` yang selalu terlihat (termasuk pengingat memilih ulang berkas digital). Saat JS aktif, tahap pertama yang salah dibuka otomatis dan fokus diarahkan ke kolom `.is-invalid` pertama.

2. **Gaya Terbatas Registrasi ([`resources/css/pages/_arsip-bidang.scss`](../../../resources/css/pages/_arsip-bidang.scss)):**
   - Menambahkan kelas khusus `.arsip-wizard-stepper`, `.arsip-wizard-step-btn` (`min-height: 48px`), `.arsip-review-dl`, dan `.arsip-filter-details` sepenuhnya di dalam lingkup `.arsip-bidang-scope` (0 perubahan CSS global).

3. **Pengujian Otomatis Baru:**
   - [`tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php`](../../../tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php) (`+3` tes fitur, `+55` asersi)
   - [`tests/js/arsip-register-wizard.test.mjs`](../../../tests/js/arsip-register-wizard.test.mjs) (`+2` tes JS terhadap skrip asli `create.blade.php`)

---

## 2. Hasil Pengujian & Bukti Penerimaan

Seluruh bukti mentah dan pembanding tersimpan pada [`evidence/p3b/`](../../README.md#arsip-pengembangan "evidence/p3b/"):

| Kategori Pengujian | Status | Hasil Aktual | Bukti |
|---|---|---|---|
| **PHPUnit Terarah P3B** (`ArchiveUxSimplificationP3RegistrationTest`, `ArchiveRegistrationTest`, `ArchiveRegistrationLocationTest`, `ArchiveSensitiveOperationsTest` — SQLite FK ON, env bersih) | **PASS** | **`13 / 13` tes lulus, `247` asersi (`2.876s`)** | [phpunit-targeted.log](../../README.md#arsip-pengembangan "evidence/p3b/phpunit-targeted.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel`** (SQLite terisolasi, FK ON, `PRAGMA foreign_key_check = 0`, flag `ARSIP_BIDANG_*=false`) | **PASS** | **`279 / 279` tes lulus, `5.230` asersi (`50.410s`, `123.50 MB`)** | [phpunit-full.log](../../README.md#arsip-pengembangan "evidence/p3b/phpunit-full.log") |
| **PHPUnit Regresi Penuh `Archive\|Elabel` (MySQL 8 privat)** | **NOT TESTED** | Terhalang sandbox (`127.0.0.1:3306` tidak dapat diakses dari sandbox). | Lihat Bagian 3 untuk perintah Codex |
| **JS `tests/js/arsip-register-wizard.test.mjs`** (skrip asli `create.blade.php`: Enter, Ubah menjaga file & nilai, XSS, klik ganda, Elektronik, batal ganti jenis) | **PASS** | **`2 / 2` tes lulus (`81.68 ms`)** | [js-register-wizard.log](../../README.md#arsip-pengembangan "evidence/p3b/js-register-wizard.log") |
| **JS `tests/js/arsip-remote-select.test.mjs`** | **PASS** | **`1 / 1` tes lulus (`12.36 s`)** | [js-remote-select.log](../../README.md#arsip-pengembangan "evidence/p3b/js-remote-select.log") |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | Membutuhkan biner Chrome/Chromium di luar sandbox. | Jalankan langsung oleh Codex |
| **Build Frontend Terisolasi (`/tmp/p3b_build_copy`, `npm run build`)** | **PASS** | **Lulus (`2.76 s`)** — `app-BCI56NGL.css` (`419.44 kB`), `app-DvcJEp4x.js` (`266.08 kB`). `public/build` workspace tidak diubah. | [vite-build.log](../../README.md#arsip-pengembangan "evidence/p3b/vite-build.log") |
| **PHP Lint (`php -l`) & `git diff --check`** | **PASS** | `0` galat sintaks, `0` peringatan whitespace | Bersih |
| **Browser Chrome `360×800` & `1366×768` (JS aktif & tanpa JS, keyboard, error server, tampilan setelah simpan)** | **NOT TESTED** | Biner Chrome tidak tersedia di sandbox. | Lihat Bagian 3 untuk langkah uji Codex |
| **Evaluasi Manusia (5 pemula + 2 admin)** | **NOT TESTED (Belum Dilakukan)** | Akan didokumentasikan terpisah di `20-HASIL-UJI-PETUGAS.md` sebelum peluncuran luas. | — |

---

## 3. Cara Verifikasi Independen untuk Codex (MySQL 8 & Chrome)

1. **MySQL 8 privat:** Jalankan rangkaian `php artisan test --filter='Archive|Elabel'` pada salinan/database uji MySQL 8 (dengan `ARSIP_BIDANG_*=false` bersih) — ekspektasi `279 / 279` tes lulus.
2. **JS Draft Guard & Wizard:**
   ```bash
   node --test tests/js/arsip-register-wizard.test.mjs tests/js/arsip-remote-select.test.mjs tests/js/arsip-unit-draft-guard.test.mjs
   ```
3. **Chrome `360×800` & `1366×768` (JS aktif & No-JS):**
   - Buka `GET /elabel/dynamic/register` sebagai `Admin Arsip` (1 unit & multi-unit) pada `360×800` dan `1366×768`.
   - Verifikasi dengan JS aktif: `data-wizard-active="1"`, langkah `1 → 2 → 3`, tombol `Enter` di Tahap 1/2 tidak memicu `POST`, `Ubah` menjaga nilai & file terpilih, klik ganda menghasilkan 1 `POST`, dokumen sensitif menampilkan peringatan pra-simpan & redirect sesuai izin, pergantian unit saat draf kotor memunculkan konfirmasi.
   - Verifikasi tanpa JS: `#wizardStep1`, `#wizardStep2`, dan `#archiveRegisterSubmitBtn` tampil penuh; kirim form fisik & elektronik tetap diproses server Laravel dan error validasi menampilkan `#archiveServerErrorSummary`.

---

## 4. Daftar Berkas Berubah & Risiko Tersisa

### 4.1 Berkas Khusus P3B
- **Diubah:**
  1. `resources/views/elabel/dynamic/catalog/create.blade.php`
  2. `resources/css/pages/_arsip-bidang.scss`
- **Baru:**
  3. `tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php`
  4. `tests/js/arsip-register-wizard.test.mjs`
  5. `docs/elabel/ux-simplification/evidence/p3b/` (`git-status-before-p3b.txt`, `create.blade.php.before`, `_arsip-bidang.scss.before`, `p3b.diff`, `phpunit-targeted.log`, `phpunit-full.log`, `js-register-wizard.log`, `js-remote-select.log`, `vite-build.log`)
  6. `docs/elabel/ux-simplification/21-P3B-HASIL.md`

### 4.2 Risiko Tersisa
1. **Aset CSS terkompilasi belum dibangun di workspace utama:** Karena `_arsip-bidang.scss` diperbarui, `npm run build` di workspace perlu dijalankan pada tahap rilis (atau saat disetujui Codex) agar gaya `.arsip-wizard-stepper` termuat di browser production/staging.
2. **Verifikasi visual Chrome nyata & MySQL 8 belum dijalankan di sandbox:** Menunggu audit independen Codex untuk tangkapan layar `360×800`/`1366×768` (dengan & tanpa JS) serta tes `arsip-unit-draft-guard.test.mjs`.
3. **Evaluasi manusia belum dilakukan:** Sesuai catatan dokumen 20, observasi 5 pemula dan 2 admin tetap diperlukan sebelum peluncuran luas dan akan dicatat terpisah di `20-HASIL-UJI-PETUGAS.md`.
4. **Temuan lintas lingkup yang tetap tidak diubah di P3B:** Kueri `$opds` yang tidak dipakai di `ArchiveCatalogController::create()` dan keselarasan pesan izin `terbatas` di `ArchiveCatalogController::store()` tetap tidak disentuh karena berada di luar batas berkas P3B.

---

## 5. Prosedur Pemulihan (Rollback) Khusus P3B Saja

Untuk membatalkan hanya perubahan P3B sambil mempertahankan seluruh pekerjaan P1, P1.1, P2, P2.1, P3A, dan P3A.1:

```bash
cp docs/elabel/ux-simplification/evidence/p3b/create.blade.php.before resources/views/elabel/dynamic/catalog/create.blade.php
cp docs/elabel/ux-simplification/evidence/p3b/_arsip-bidang.scss.before resources/css/pages/_arsip-bidang.scss
rm -f tests/Feature/ArchiveUxSimplificationP3RegistrationTest.php tests/js/arsip-register-wizard.test.mjs
```

Tidak ada migrasi database, perubahan route, controller, policy, maupun aset `public/build` yang perlu dibatalkan.

---

**Pekerjaan P3B dihentikan di sini untuk audit independen dan keputusan Codex. Tidak melanjutkan ke P4 tanpa instruksi Codex.**
