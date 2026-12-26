# Laporan Implementasi Kandidat UX Arsip Bidang V3

- **Tanggal:** 26 Desember 2026
- **Cabang kandidat:** `dev/hydrogen-ux-arsip-bidang-v3` (worktree terisolasi `/tmp/sipat_ux_v3`)
- **Commit dasar:** `8adf2fa` (`docs/validasi-neon-arsip-v22`, di atas `f315141` V2.2)
- **Status:** **Kandidat UX V3 selesai untuk audit independen Codex** — **belum dinyatakan siap production** sebelum audit akhir Codex (termasuk MySQL 8 terisolasi dengan grant DBA) dan UAT A9 bersama petugas.

---

## 1. Daftar Commit dan Perubahan

| Urutan | Commit | Paket | Ringkasan Perubahan |
|---|---|---|---|
| Base | `8adf2fa` | Acuan | Dokumen validasi Neon dan rencana navigasi V3 (`docs/elabel/rencana-navigasi-arsip-bidang-v3.md`) |
| 1 | `d4fdd6f` | **P1** | Perbaikan status & lokasi arsip keluar (`Keluar dari penyimpanan`, `Elektronik`, `Lokasi belum tercatat`) pada desktop & seluler, pengeluaran arsip keluar dari `applyMissingDigitalScope()`, penyelarasan kartu dashboard ke `exits.index?state=open`, tautan lokal `Masih keluar` / `Semua riwayat`, pintasan `#form-exit-arsip` pada detail, pencegahan dua menu aktif bersamaan, fokus kartu seluler saat kembali dari detail, serta `ArchiveUxV3P1ConsistencyTest`. |
| 2 | `ce0b092` | **P2** | Penambahan layanan `ArchiveLocalNavigation` dan partial `resources/views/elabel/dynamic/partials/local-nav.blade.php` (tautan GET murni tanpa JS dengan `aria-label` dan `aria-current="page"`) pada 22 halaman saudara (Katalog & Arsip Keluar, Berkas & Templat, Registrasi & Impor + deteksi asal `batches.show`, Penyimpanan Fisik, Layanan & Pengembalian, Laporan, Retensi JRA, Pengaturan Arsip), serta `ArchiveUxV3P2LocalNavigationTest`. |
| 3 | `6226470` | **P3** | Penyederhanaan `ArchiveNavigation` menjadi struktur 5 kelompok (maks. 14 tautan Superadmin, 13 tautan Admin & Admin Arsip, tanpa kueri `ArchiveTypeQuery` per render menu dan tanpa penambahan tautan saat jenis arsip bertambah), konsisten pada sidebar Classic, Horizontal topbar, dan navigasi seluler, penyesuaian asersi navigasi lama (`ArchiveNavigationTest`, `ArchiveBaselineNavigationTest`, `ArchiveDossierTest`, `ArchiveWebWorkflowTest`), serta `ArchiveUxV3P3FiveGroupNavigationTest`. |
| 4 | `b5d12d0` | **P4** | Pintasan `Unggah Scan` pada antrean Belum Digitalisasi dengan modal bersama `#modalQuickScanUpload`, pemeriksaan ulang izin + status keluar + konflik versi serentak di server (`ArchiveFileService::uploadVersion(..., $requireNoExistingPrimary)` -> `409 Conflict` tanpa versi ganda atau file yatim), penjagaan filter & clamp halaman valid pasca-unggah, auto-focus `#uploadNewVersionFile` di detail, pemilih unit pada header khusus Arsip Bidang (`partials/unit-header-bar.blade.php`) bagi pengguna >1 unit sah dengan perlindungan formulir belum disimpan, serta `ArchiveUxV3P4OperatorConvenienceTest`. |
| 5 | `2e070db` | **Tes P3** | Penyesuaian asersi sakelar fitur navigasi pada `ArchiveBatchTest` dan `ArchiveReportTest` agar memverifikasi struktur menu 5 kelompok dan tab lokal V3 tanpa melemahkan isolasi unit maupun gerbang fitur. |
| 6 | `09bc4a4` | **Polish P4** | Perbaikan pembungkusan teks (`flex-wrap`, `text-break`) pada `unit-header-bar.blade.php` berdasarkan inspeksi visual Chrome seluler `360 px`. |
| 7 | *(commit dokumentasi ini)* | **Dok** | Laporan implementasi V3 dan pemutakhiran dokumentasi pengembangan di cabang terisolasi. |

**Migrasi baru:** `0` (tidak ada perubahan skema database).
**Perubahan rute/API lama:** `0` rute dihapus atau diubah kontraknya.

---

## 2. Perbandingan Menu Sebelum dan Sesudah

### Sebelum (V2.2 — `f315141`)
- **8 kelompok** (`Registrasi Arsip`, `Katalog Dokumen`, `Penyimpanan Fisik`, `Layanan Arsip`, `Arsip Keluar`, `Digitalisasi`, `Laporan`, `Pengaturan`).
- **30 tautan tetap (Superadmin)** dan **28 tautan tetap (Admin / Admin Arsip)** + **1 tautan per jenis arsip aktif**.
- Dengan 15 jenis arsip aktif: **45 tautan (Superadmin)** dan **43 tautan (Admin / Admin Arsip)** per tampilan navigasi.
- Mengalami kondisi **2 menu aktif bersamaan** pada `catalog.index?digital=missing&type_id=<id>`.

### Sesudah (Kandidat V3 — `dev/hydrogen-ux-arsip-bidang-v3`)

| Kelompok | Menu Utama | Tujuan di Halaman (Navigasi Lokal P2) |
|---|---|---|
| **Katalog & Registrasi** | Katalog Arsip · Registrasi & Impor · Berkas Kegiatan · Templat Berkas Kegiatan | Katalog: Seluruh Arsip, Belum Digitalisasi, Kategori Dinamis, Masih keluar, Semua riwayat (+ Berkas Kegiatan). Registrasi: Tambah Arsip, Import Massal, Upload Massal. Berkas: Daftar Dokumen, Berkas Kegiatan, Templat Berkas Kegiatan. |
| **Penyimpanan Fisik** | Lokasi & Box · Pemindahan Arsip · Stock Opname | Lokasi & Box: Daftar Box, Ruangan, Rak, Map, Cetak Label (+ Stock Opname di Daftar Box). Pemindahan dan Stock Opname tetap terpisah. |
| **Layanan Arsip** | Layanan & Peminjaman | Semua Permintaan, Peminjaman Fisik, Sedang Dipinjam, Pengembalian, Dikembalikan. |
| **Laporan & Retensi** | Laporan Arsip · Retensi (JRA) · Riwayat Aktivitas | Laporan: Rekapitulasi Arsip, Laporan Penyimpanan, Laporan Peminjaman, Riwayat Aktivitas. Retensi (JRA): Tinjauan Retensi, Aturan Retensi (JRA) — independen dari sakelar laporan. |
| **Pengaturan Arsip** | Jenis & Form Builder · Konfigurasi Penyimpanan · Unit & Izin Sensitif *(Superadmin)* | Jenis & Form Builder, Konfigurasi Penyimpanan, serta Unit Pengelola Arsip & Izin Dokumen Sensitif (khusus Superadmin). |

- **Total maksimum:** **14 tautan (Superadmin)** dan **13 tautan (Admin / Admin Arsip)**.
- **Jumlah pada 0, 1, dan 15 jenis arsip aktif:** tetap **14 / 13 tautan** (pengurangan 31 / 30 tautan pada 15 jenis).
- **Menu aktif:** tepat **1 tautan induk aktif** pada navigasi utama dan **1 tab aktif (`aria-current="page"`)** pada navigasi lokal.
- Konsisten pada **sidebar Classic**, **Horizontal topbar**, dan **navigasi seluler (`bottom-nav`)**.

---

## 3. Status Penyelesaian P0–P4

| Paket | Status | Ringkasan Bukti |
|---|---|---|
| **P0 — Persiapan** | **Selesai** | Worktree terisolasi `/tmp/sipat_ux_v3`, SQLite terisolasi 82 tabel (`0` item awal), reproduksi `NeonValidationTest.php` identik (`outside [1,1,1,1,1,1]`, `restored [1,1,1,0,1,0]`, 45/43 tautan, 2 menu aktif), regresi awal SQLite `226/226` (3.840 asersi) & JS lulus. |
| **P1 — Perbaikan inkonsistensi** | **Selesai** | Urutan angka pasca-keluar `[1, 0, 0, 1, 1, 1]`, pasca-pulih `[1, 1, 1, 0, 1, 0]`, siklus keluar kedua `[1, 0, 0, 1, 2, 1]`. Lokasi & status terpisah dan identik di desktop/seluler/detail. Kartu dashboard mengarah ke `exits.index?state=open`. Tidak ada menu aktif ganda. Fokus kembali ke kartu seluler ditangani. |
| **P2 — Navigasi dalam halaman** | **Selesai** | Tautan GET murni bergaya tab terpasang pada 8 area navigasi lokal (22 halaman saudara) dengan `aria-label` dan `aria-current="page"`, mempertahankan filter aman, mereset paginasi, dan mematuhi sakelar fitur + hak akses. |
| **P3 — Penyederhanaan menu** | **Selesai** | 5 kelompok menu di `ArchiveNavigation`, maks. 14/13 tautan stabil untuk 0/1/15 jenis, tanpa kueri jenis per render menu, Retensi JRA independen dari sakelar laporan, sinkron di Classic/Horizontal/Mobile. |
| **P4 — Kenyamanan operator** | **Selesai** | Pintasan `Unggah Scan` + modal bersama dengan pemeriksaan ulang izin, status keluar, dan konflik versi `409` di server (tanpa versi ganda/file yatim), penjagaan filter & clamp halaman valid, serta pemilih unit di header khusus Arsip Bidang (>1 unit) dengan perlindungan formulir belum disimpan. |

---

## 4. Hasil Pengujian

| Pengujian | Lingkungan | Hasil | Rincian |
|---|---|---|---|
| **PHPUnit `Archive\|Elabel` (Regresi Penuh)** | SQLite terisolasi (`DB_FOREIGN_KEYS=true`, `array` cache/session, `sync` queue, `Storage::fake`) | **Lulus** | **236 tes, 4.215 asersi** (0 gagal, 0 error, 0 dilewati) |
| **PHPUnit P1 (`ArchiveUxV3P1ConsistencyTest`)** | SQLite terisolasi | **Lulus** | 3 tes (siklus keluar/pulih/keluar ke-2, lokasi & CSV/JSON, menu aktif tunggal, berkas rusak vs belum dipindai, inaktif, isolasi sensitif/unit) |
| **PHPUnit P2 (`ArchiveUxV3P2LocalNavigationTest`)** | SQLite terisolasi | **Lulus** | 2 tes (seluruh 8 area navigasi lokal, detail batch impor/unggah, batas superadmin, retensi & aktivitas saat laporan mati) |
| **PHPUnit P3 (`ArchiveUxV3P3FiveGroupNavigationTest`)** | SQLite terisolasi | **Lulus** | 3 tes (0/1/15 jenis pada 3 navigasi, sakelar laporan vs retensi vs fitur mati, unit di luar pilot) |
| **PHPUnit P4 (`ArchiveUxV3P4OperatorConvenienceTest`)** | SQLite terisolasi | **Lulus** | 2 tes (visibilitas tombol Unggah Scan, unggah cepat & clamp halaman, konflik unggah bersamaan 409, konflik keluar 409, pencabutan izin 403, header 1 unit vs >1 unit, tab lama dicabut, isolasi BPKB) |
| **Regresi Tom Select F02-R1 & F02-R2** | `node tests/js/arsip-remote-select.test.mjs` | **Lulus** | `ALL F02-R1 & F02-R2 REMOTE SELECT TESTS PASSED (service, movement, upload)!` |
| **Build Aset Frontend** | `npm run build` (Vite 6.4.2) | **Lulus** | Build bersih di `/tmp/sipat_ux_v3/public/build` |
| **Cek Diff & Whitespace** | `git diff --check` | **Lulus** | 0 peringatan whitespace/konflik |
| **PHPUnit `Archive\|Elabel` pada MySQL 8** | `127.0.0.1:3306` / `e_randis_php_testing` | **Terhalang (Grant DBA)** | Akses `root@localhost` ditolak (`SQLSTATE[HY000] [1698] Access denied`, auth_socket); tidak membaca/menyalin kredensial production. Menunggu verifikasi MySQL 8 oleh Codex/DBA dengan akun uji khusus. |

---

## 5. Bukti Tampilan Desktop dan Mobile

Verifikasi browser dilakukan dengan **Google Chrome headless** terhadap server PHP terisolasi lokal (`127.0.0.1:18089`, database SQLite sintetis dengan 2 unit uji, 15 jenis arsip, 1 dokumen siap pindai, dan 1 dokumen keluar):

- **Error konsol/halaman:** `0` (`errors: []`).
- **Desktop `1366×768` · Classic · Terang (`catalog.index`):**
  - Jumlah tautan sidebar Arsip Bidang: **14** (dengan 15 jenis aktif).
  - Tab lokal aktif (`aria-current="page"`): **1** (`Seluruh Arsip`).
  - Header pemilih unit tampil (`UNIT-UJI-1 — Bidang Uji Satu`), lokasi dokumen keluar tampil **`Keluar dari penyimpanan`** dengan badge **`Keluar`**.
  - Tidak ada gulir horizontal halaman (`scrollWidth: 1358 <= innerWidth: 1366`).
- **Desktop `1366×768` · Horizontal · Gelap (`catalog.index?digital=missing`):**
  - Tab lokal aktif: **`Belum Digitalisasi`**.
  - Tombol **`Unggah Scan`** tampil pada dokumen fisik aktif; dokumen keluar tidak muncul.
  - Modal `#modalQuickScanUpload` terbuka (`modalShown: true`), kontras tema gelap terbaca baik, `overflowX: false`.
- **Mobile `360×800` · Classic · Terang (`catalog.index`) & Gelap (`services.index`):**
  - Jumlah tautan navigasi seluler Arsip Bidang: **14**, kartu seluler tampil (`2` kartu), `scrollWidth: 360 === innerWidth: 360` (`overflowX: false`).
  - Temuan inspeksi visual awal berupa pemotongan teks panjang pada `unit-header-bar.blade.php` di `360 px` telah diperbaiki pada commit `09bc4a4`.

---

## 6. Bukti Ketiga Arsip Lama Tetap Terisolasi

- Tidak ada perubahan file pada controller, model, view, atau rute **BPKB**, **Sertifikat Tanah**, **Surat Penyerahan**, **SIPAT**, maupun **E-RANDIS**.
- Seluruh pengujian regresi `Elabel*`, `ArchiveLegacyIsolationTest`, `ArchiveMenuSeparationTest`, dan `ArchiveRoleBoundaryTest` lulus di dalam rangkaian `236/236` tes.
- `ArchiveUxV3P4OperatorConvenienceTest` memverifikasi secara eksplisit bahwa `elabel.bpkb.index` tidak merender header unit Arsip Bidang (`data-arsip-unit-header="1"`).
- `ArchiveUxV3P3FiveGroupNavigationTest` memverifikasi bahwa saat `archives.enabled=false`, 3 katalog khusus tetap tampil utuh pada navigasi Superadmin/Admin.

---

## 7. Temuan yang Belum Terselesaikan

1. **Verifikasi PHPUnit pada MySQL 8 terisolasi (`e_randis_php_testing`):** Terhalang hak akses akun MySQL lokal (`auth_socket` pada `root@localhost`); perlu dijalankan pada tahap audit Codex dengan kredensial khusus database pengujian.
2. **UAT A9 bersama petugas Bidang Aset (Unit 1):** Masih terbuka sesuai ketentuan rilis (pengukuran waktu kerja sebelum vs sesudah, kamera/printer fisik, dan persetujuan operasional petugas atas struktur 5 kelompok).
3. **Verifikasi visual lanjutan zoom 200% & pembaca layar penuh:** Atribut semantik (`aria-label`, `aria-current="page"`, `for`/`id`, `tabindex="-1"`, fokus modal) sudah terpasang dan diuji di DOM/PHPUnit/Chrome; evaluasi pembaca layar nyata (NVDA/VoiceOver) disarankan pada audit/UAT.

---

## 8. Bukti Production Tetap Utuh

- Direktori workspace utama `/home/arif/Projek/SIPAT_Terpadu` tidak dimodifikasi:
  - `git -C /home/arif/Projek/SIPAT_Terpadu status --short` -> kosong (bersih).
  - `git -C /home/arif/Projek/SIPAT_Terpadu rev-parse HEAD` -> `f31514197b17d0c27e54bb17403d2652ccf5fdd8` (`main` / `origin/main`).
- Tidak ada merge, push, migrasi, perubahan `.env` production, maupun deployment yang dijalankan.
- Pilot tetap Unit 1 dan SSO tetap dihapus.

---

## 9. Commit Kandidat Akhir untuk Audit Codex

Lihat `git rev-parse HEAD` pada cabang `dev/hydrogen-ux-arsip-bidang-v3` di worktree `/tmp/sipat_ux_v3` (seluruh rangkaian P1–P4 berakhir di commit kode `09bc4a4`, diikuti commit dokumentasi laporan ini).
