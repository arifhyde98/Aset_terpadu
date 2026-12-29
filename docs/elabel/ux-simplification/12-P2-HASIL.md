# P2 — Laporan Hasil P1.1, P2A (Beranda Berbasis Pekerjaan), dan P2B (Hitungan Pinjaman Menunggu)

- **Tanggal:** 28 Desember 2026
- **Basis Kode:** `1b0e673` (`main` / `origin/main`) + perubahan P1 lokal
- **Acuan Instruksi:** [11-REVIEW-P1-PERINTAH-P2.md](11-REVIEW-P1-PERINTAH-P2.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BELUM SIAP DIGABUNG** *(menunggu verifikasi independen Codex pada MySQL 8 terisolasi, tes JS `arsip-unit-draft-guard.test.mjs`, bukti browser interaktif Chrome `1366×768` & `360×800` + tanpa JS, serta evaluasi pemahaman pengguna pasca-P2 sebelum masuk P3)*

---

## 1. Ringkasan Hasil Per Tahap (P1.1 · P2A · P2B)

### A. Tahap P1.1 — Koreksi Minor Review P1
- **Bukti diff tahap:** [evidence/p1-1/p1-1.diff](../../README.md#arsip-pengembangan "evidence/p1-1/p1-1.diff")
- **Perubahan:**
  1. `resources/views/layouts/partials/bottom-nav.blade.php` — Mengganti subjudul kartu mobile `Arsip Khusus` untuk Admin/Superadmin dari `"BPKB, Sertifikat & Surat"` (yang terpotong pada `360 px`) menjadi subjudul ringkas **`"Dokumen aset"`**, sambil mempertahankan judul `Arsip Khusus`, `aria-label="Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan)"`, dan tujuan `elabel.dashboard` tanpa mengubah CSS global.
  2. `resources/views/elabel/dashboard-unit.blade.php` — Menyelaraskan tombol `"Stock Opname"` → **`"Cek Fisik Arsip"`** dan kartu `"Stock Opname Berjalan"` → **`"Cek Fisik Berjalan"`** dengan tetap mempertahankan rute, filter `?state=open`, dan sakelar `inventory`.
  3. `tests/Feature/ArchiveUxSimplificationP1NavigationTest.php` — Menambahkan asersi pasangan teks + `href` + `aria-label` untuk `"Dokumen aset"` serta tes baru `test_p1_1_dashboard_cek_fisik_labels_follow_inventory_feature_flag` (kondisi fitur aktif & mati).
- **Hasil Regresi Terarah P1.1 (sebelum masuk P2):** **PASS** — **`42 / 42` tes lulus, `845` asersi** (`9.705s`, SQLite FK ON).

### B. Tahap P2A — Redesign Beranda Berbasis Pekerjaan
- **Bukti diff tahap:** [evidence/p2/p2a.diff](../../README.md#arsip-pengembangan "evidence/p2/p2a.diff")
- **Perubahan:**
  1. `app/Http/Controllers/Elabel/ElabelDashboardController.php` — Hanya menyentuh `renderUnitDashboard()` (dashboard khusus `index()` tidak diubah): mengirim flag eksplisit `schemaReady` (`false`/`true`) dan `reselectRequired` ke `elabel.dashboard-unit`.
  2. `resources/views/elabel/dashboard-unit.blade.php` — Menyusun ulang beranda dengan 4 kondisi halaman yang tegas:
     - **Kondisi 1 (`data-home-state="schema-not-ready"`):** Menampilkan *"Layanan Arsip Belum Siap — Hubungi pengelola aplikasi"*, tanpa lencana `"Unit Aktif"` dan tanpa statistik nol.
     - **Kondisi 2 (`data-home-state="no-unit"`):** Menampilkan *"Belum Ada Unit yang Dapat Digunakan — Minta Superadmin memeriksa penugasan dan aktivasi unit"*, tanpa lencana `"Unit Aktif"`.
     - **Kondisi 3 (`data-home-state="select-unit"`):** Menampilkan pemilih unit (`POST active-unit` + `@csrf`) langsung di tengah kartu untuk multi-unit maupun kondisi `reselectRequired=true`.
     - **Kondisi 4 (`data-home-state="active-unit"`):**
       1. *Identitas Unit & Ganti Unit:* Menampilkan kode + nama unit sekali saja (tanpa duplikasi); pemilih `Ganti Unit` hanya muncul bila pengguna punya >1 unit atau `reselectRequired`.
       2. *Pencarian & Aksi Inti:* Form GET `q` ke `catalog.index` + tombol `Tambah Arsip`, `Peminjaman`, dan `Catat Pengembalian`.
       3. *Perlu Ditindaklanjuti:* Memisahkan 4 antrean kerja (`Pinjaman Terlambat (WITA)`, `Pengajuan Pinjam Menunggu`, `Permintaan Scan Menunggu`, dan `Cek Fisik Berjalan` bila `inventory` aktif) tanpa menjumlahkan kategori tumpang-tindih. Menampilkan banner *"Semua permintaan sudah ditangani."* (`data-home-queue-empty="1"`) hanya bila seluruh sumber relevan berhasil dimuat dan semuanya nol, sambil tetap menyediakan tautan ke `Semua layanan`.
       4. *Ringkasan Unit (Informasi, bukan kesalahan):* `Seluruh Dokumen`, `Pinjaman Fisik Aktif`, `Kelengkapan Digital` (netral — menegaskan arsip fisik tetap sah tanpa scan, tautan ke `?digital=missing`), dan `Penyimpanan & Arsip Keluar` (tautan ke `exits.index?state=open`).
       5. *Alat & Akses Lainnya:* `Semua Layanan`, `Penyimpanan Fisik`, `Berkas Kegiatan`, `Impor Data`, `Unggah Massal`, `Cek Fisik Arsip`, 3 Laporan, dan `Riwayat Aktivitas` sesuai fitur aktif dan izin.
     - Seluruh formulir & tautan adalah HTML GET/POST standar yang bekerja tanpa JavaScript, tanpa perubahan CSS global maupun dependensi baru.

### C. Tahap P2B — Hitungan Pinjaman Fisik Menunggu
- **Bukti diff tahap:** [evidence/p2/p2b.diff](../../README.md#arsip-pengembangan "evidence/p2/p2b.diff")
- **Perubahan:**
  1. `app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php`:
     - Menambahkan `'pending_physical_loans_count' => 0` pada struktur `$empty` (unit null / skema pra-A3).
     - Menggabungkan 4 metrik `ArchiveLoan` (`active_physical_loans_count`, `pending_physical_loans_count`, `pending_scan_requests_count`, `overdue_loans_count`) ke dalam **1 kueri SQL agregasi tunggal** (`SUM(CASE WHEN ... THEN 1 ELSE 0 END)`) di atas `ArchiveLoan::query()->whereHas('item', $loanItemFilter)`, menggunakan penyaring visibilitas item dan zona waktu `Asia/Makassar` (WITA) yang identik 100% dengan `ArchiveOperationsController::servicesIndex()`.
  2. Tautan beranda `Pengajuan Pinjam Menunggu` mengarah langsung ke `route('elabel.dynamic.services.index', ['jenis_layanan' => 'pinjam_fisik', 'status' => 'pending'])`.

---

## 2. Daftar Lengkap Berkas yang Berubah & Ditambahkan (P1.1 + P2A + P2B)

*(Melanjutkan perubahan P1 pada working tree yang sama; tanpa commit/push/deploy.)*

- **Berkas aplikasi disentuh pada P1.1 / P2A / P2B (4 berkas):**
  1. `resources/views/layouts/partials/bottom-nav.blade.php` *(P1.1)*
  2. `resources/views/elabel/dashboard-unit.blade.php` *(P1.1 + P2A)*
  3. `app/Http/Controllers/Elabel/ElabelDashboardController.php` *(P2A — hanya `renderUnitDashboard()`)*
  4. `app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php` *(P2B)*
- **Berkas pengujian (4 berkas):**
  5. `tests/Feature/ArchiveUxSimplificationP2HomeTest.php` *(baru — `3` tes komprehensif P2A & P2B)*
  6. `tests/Feature/ArchiveUxSimplificationP1NavigationTest.php` *(penambahan tes P1.1)*
  7. `tests/Feature/ArchivePilotUnitGateTest.php` *(penyesuaian teks pesan ketiadaan unit baru)*
  8. `tests/Feature/ArchiveUnitAccessTest.php` *(penyesuaian 2 asersi teks pesan ketiadaan unit baru)*
- **Bukti & Dokumentasi (4 berkas):**
  9. `docs/elabel/ux-simplification/evidence/p1-1/p1-1.diff`
  10. `docs/elabel/ux-simplification/evidence/p2/p2a.diff`
  11. `docs/elabel/ux-simplification/evidence/p2/p2b.diff`
  12. `docs/elabel/ux-simplification/12-P2-HASIL.md`
- **Konfirmasi batasan ketat:** 0 migrasi, 0 perubahan route/policy/middleware/validasi/aturan transaksi, 0 perubahan CSS/JS global, 0 pekerjaan P3–P8.

---

## 3. Perbandingan Jumlah Kueri (`ArchiveSummaryQuery::forUnit`)

| Versi | Kueri `ArchiveLoan` | Total Kueri `forUnit()` (SQLite) | Kompleksitas terhadap Jumlah Dokumen/Pinjaman |
|---|---:|---:|---|
| **Sebelum (P0/P1)** | `3` kueri terpisah (`active`, `pending_scan`, `overdue`) | `15` kueri *(est. `16` jika tambah `count()` baru)* | `O(1)` |
| **Sesudah (P2B)** | **`1` kueri agregasi ANSI SQL** (`active`, `pending_physical`, `pending_scan`, `overdue`) | **`13` kueri** (**−2 kueri** dibanding P0) | **`O(1)`** — teruji identik (`13` kueri pada Unit A dengan 35+ pinjaman/dokumen maupun Unit B dengan 3 pinjaman) |

---

## 4. Hasil Pengujian & Perbandingan Terhadap P0 / P1

| Pengujian | Status | Hasil P2 | Pembanding P1 | Pembanding P0 |
|---|---|---|---|---|
| **PHPUnit `Archive\|Elabel` (SQLite terisolasi, FK ON, boolean flags `false`)** | **PASS** | **`274 / 274` tes, `5.110` asersi** (`49.558s`, `121.50 MB`) | `270 / 270` (`5.037` asersi) | `266 / 266` (`4.857` asersi) |
| **PHPUnit `Archive\|Elabel` (MySQL 8 terisolasi)** | **NOT TESTED** | — *(terhalang sandbox `127.0.0.1:3306`)* | `270 / 270` (`5.036` asersi — Codex) | `266 / 266` (`4.856` asersi — Codex) |
| **JS `tests/js/arsip-remote-select.test.mjs`** | **PASS** | **`1 / 1` lulus** (`12.31s`) | `1 / 1` lulus | `1 / 1` lulus |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | — *(memerlukan Chrome di luar sandbox)* | `1 / 1` lulus (terpisah — Codex) | `1 / 1` lulus (Codex) |
| **Build Frontend Terisolasi (`/tmp/p2_build_copy`, `npm run build`)** | **PASS** | **Lulus (`3.23s`)** — hash aset identik (`app-DvbQidkY.css`, `app-DvcJEp4x.js`) | Lulus (`12.38s`) | Lulus (`1.71s`) |
| **PHP Lint (`php -l`) & `git diff --check`** | **PASS** | `0` syntax error, `0` whitespace warning | Bersih | Bersih |
| **Browser Chrome Interaktif (`1366×768`, `360×800`, No-JS) & Screenshot** | **NOT TESTED** | — *(biner Chrome tidak dapat dieksekusi di dalam sandbox)* | `48` render HTML statis oleh Codex | `NOT TESTED` (sandbox) |

---

## 5. Temuan Terbuka & Risiko Tersisa

1. **Verifikasi MySQL 8 Terisolasi (`NOT TESTED` di sandbox):** Perlu dijalankan Codex terhadap working tree saat ini untuk memastikan kueri agregasi `SUM(CASE WHEN ...)` pada `ArchiveSummaryQuery` dan seluruh `274` tes lulus identik di MySQL 8.0.46.
2. **Verifikasi Browser Chrome Interaktif (`NOT TESTED` di sandbox):** Perlu dijalankan di luar sandbox (dengan server uji aktif) untuk memverifikasi:
   - Subjudul `"Dokumen aset"` pada kartu mobile `360×800` tidak terpotong.
   - Seluruh 4 kondisi Beranda (`schema-not-ready`, `no-unit`, `select-unit`, `active-unit`) pada `1366×768`, `360×800`, dan tanpa JavaScript.
   - Uji interaktif `arsip-unit-draft-guard.test.mjs` (dijalankan terpisah) serta klik tautan `Beranda Arsip Bidang` saat formulir registrasi berisi draf.
3. **Titik Evaluasi Pasca-P2 (sebelum P3):** Sesuai dokumen analisis utama & `11-REVIEW-P1-PERINTAH-P2.md`, uji pemahaman pengguna (mencari surat, memulai registrasi, menemukan permintaan menunggu tanpa menyebut nama menu) perlu dilakukan sebelum menetapkan rancangan akhir formulir bertahap P3.

---

## 6. Prosedur Pembatalan (Rollback) Per Tahap

Seluruh perubahan bersifat non-destruktif tanpa migrasi database dan dapat dibatalkan per tahap tanpa menyentuh data:

- **Batalkan P2B saja (kembalikan `ArchiveSummaryQuery` ke sebelum P2B):**
  ```bash
  git checkout -- app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php
  ```
- **Batalkan P2A + P2B (pertahankan P1 & P1.1):**
  ```bash
  git checkout -- app/Http/Controllers/Elabel/ElabelDashboardController.php \
    app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php \
    tests/Feature/ArchivePilotUnitGateTest.php \
    tests/Feature/ArchiveUnitAccessTest.php
  rm -f tests/Feature/ArchiveUxSimplificationP2HomeTest.php
  # Lalu terapkan ulang hanya bagian P1.1 pada resources/views/elabel/dashboard-unit.blade.php dari evidence/p1-1/p1-1.diff
  ```
- **Batalkan seluruh P1.1 + P2A + P2B (kembali ke kondisi P1):**
  Terapkan `git apply -R` berurutan untuk `evidence/p2/p2b.diff`, `evidence/p2/p2a.diff`, dan `evidence/p1-1/p1-1.diff`, lalu hapus `tests/Feature/ArchiveUxSimplificationP2HomeTest.php`.

---

**Pekerjaan P1.1, P2A, dan P2B dihentikan di sini untuk audit independen Codex. Tidak melanjutkan ke P3 tanpa instruksi Codex.**
