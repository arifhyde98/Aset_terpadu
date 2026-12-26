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

Lihat `git rev-parse HEAD` pada cabang `dev/hydrogen-ux-arsip-bidang-v3` di worktree `/tmp/sipat_ux_v3`.

---

## 10. Revisi UX V3.1 (Tindak Lanjut Audit Independen Codex F01–F05)

**Tanggal:** 27 Desember 2026 · **Acuan audit:** `6e08812` (`AUDIT-UX-V3.md`)

Seluruh lima temuan audit Codex (F01–F05) telah diperbaiki dalam commit terpisah per temuan:

| ID | Commit | Ringkasan Perbaikan | Bukti Verifikasi |
|---|---|---|---|
| **F01** | `070e458` | Menonaktifkan tombol `Ganti Unit` saat pilihan sama/kosong, mencegah `submit` (`e.preventDefault()`) pada klik & Enter untuk unit sama, serta melacak status draf per formulir (`dirtyForms = new Set()`) dengan pemeriksaan `!ev.defaultPrevented` agar pembatalan submit formulir lain tidak menghapus penanda draf. | Chrome headless pada Manajemen Ruangan: `initialBtnDisabled=true`, `sameSubmitPrevented=true`, `cancelPrevented=true`, `restoredUnitValue="1"`, `draftPreserved=true`, `disabledAfterCancel=true`, `confirmAllowed=true` (`0` JS error). |
| **F02** | `cc689d3` | Menyelaraskan [unit-header-bar.blade.php](../../../resources/views/elabel/dynamic/partials/unit-header-bar.blade.php) dan [units/index.blade.php](../../../resources/views/elabel/dynamic/units/index.blade.php) memakai `ArchiveUnitContext::resolveActiveUnit(..., operationalOnly: true)` dan `isReselectRequired()`, sehingga unit terpilih konsisten pada alur `katalog -> units.index -> katalog` dan tidak menebak unit tersisa saat wajib pilih ulang aktif. | `ArchiveUxV31RevisionTest` + Chrome headless (`f02Catalog=true`, `f02Units.hasUnit1=true`, `hasBelumDipilih=false`). |
| **F03** | `2ee4d43` | Menambahkan `ArchiveCatalogQuery::quickScanState()` (`eligible`, `needs_review`, `complete`, `ineligible`) sehingga tombol `Unggah Scan` hanya tampil untuk dokumen fisik/keduanya yang bersih (tanpa versi utama dan tanpa `file_scan_pdf`); data lama tidak konsisten menampilkan badge `Perlu Tinjau` menuju detail. `ArchiveFileService::uploadVersion()` membedakan pesan `409` untuk path lama tanpa versi, versi tanpa path, dan konflik unggah serentak, tanpa mengubah data lama dan tetap membersihkan file baru gagal. | `ArchiveUxV31RevisionTest` (5 kombinasi path/versi) + diagnostik Codex: `Lone path + no versions, displayed triggers=0`, `409` pesan khusus data lama, `0` file yatim. |
| **F04** | `a575d8e` | Menghilangkan kueri N+1 per baris pada [ArchiveCatalogController.php](../../../app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php) & [catalog/index.blade.php](../../../resources/views/elabel/dynamic/catalog/index.blade.php) dengan menghitung metadata tampilan sekali per item dan hak `edit` dokumen sensitif dalam satu kueri batch `ArchiveItemGrant` (`O(1)`). `POST` tetap memverifikasi `Gate::authorize('edit', $item)` di server. | Pengukuran HTML Belum Digitalisasi (`n=1 / 5 / 25`): **V3 sebelum `47 / 63 / 143` kueri (`unitQueries: 5 / 13 / 53`) → V3.1 sesudah `43 / 43 / 43` kueri (`unitQueries: 3 / 3 / 3`)**, dan maksimal `+1` kueri batch untuk campuran sensitif. |
| **F05** | `cc88429` | Menyelaraskan judul dan keterangan layanan di [services.blade.php](../../../resources/views/elabel/dynamic/operations/services.blade.php) (`Arsip Dikembalikan` khusus pinjaman fisik dikembalikan, `Permintaan Scan Menunggu`, `Permintaan Scan Digital`, `Pinjaman Fisik Terlambat (WITA)`) serta menyelaraskan tab aktif `Sedang Dipinjam` di [ArchiveLocalNavigation.php](../../../app/Services/Elabel/ArchiveLocalNavigation.php) untuk URL langsung `?overdue=1`. | `ArchiveUxV31RevisionTest` (5 skenario filter termasuk `status=returned`, `?overdue=1`, `scan_digital`, dan rentang tanggal). |

### Ringkasan Pengujian Akhir V3.1

- **PHPUnit `Archive|Elabel` (SQLite terisolasi, `DB_FOREIGN_KEYS=true`):** **240 / 240 tes lulus, 4.288 asersi** (0 gagal, 0 error, 0 dilewati).
- **Regresi Tom Select F02-R1 & F02-R2 (`node tests/js/arsip-remote-select.test.mjs`):** **Lulus**.
- **Vite Build (`npm run build`) & `git diff --check`:** **Lulus bersih** (`0` migrasi baru, `0` perubahan rute/API lama).
- **Chrome Headless (F01 & F02):** **Lulus** (`errors: []`).
- **MySQL 8 terisolasi (`e_randis_php_testing`):** Tetap belum dapat dijalankan dari akun lokal (`auth_socket` pada `root@localhost`, tanpa membaca kredensial production); diserahkan ke audit ulang Codex menggunakan instance MySQL 8 terisolasi.
- **Production & Tiga Arsip Lama:** `/home/arif/Projek/SIPAT_Terpadu` tetap utuh di `f315141` (`git status` bersih); BPKB, Sertifikat Tanah, Surat Penyerahan, SIPAT, E-RANDIS, SSO, dan pilot Unit 1 tidak diubah. UAT A9 tetap terbuka.

---

## 11. Revisi UX V3.2 (Tindak Lanjut Audit Ulang Codex F01-R1 & F05-R1)

**Tanggal:** 27 Desember 2026 · **Acuan audit:** `2c66276` (`AUDIT-UX-V3.1.md`)

Dua temuan tersisa dari audit ulang V3.1 telah diperbaiki dalam commit terpisah per temuan beserta bukti gagal-sebelum dan lulus-sesudah:

| ID | Commit | Ringkasan Perbaikan | Bukti Verifikasi |
|---|---|---|---|
| **F01-R1** | `284df72` | Menghapus pelepasan `dirtyForms` pada listener `submit` awal di [unit-header-bar.blade.php](../../../resources/views/elabel/dynamic/partials/unit-header-bar.blade.php) dan menggantinya dengan pelacakan `dirtyForms` + `inFlightForms`, pemeriksaan bubble `window.addEventListener('submit')` (khusus formulir non-async), penjagaan tombol `Enter` untuk pilihan unit sama, serta siklus event kustom (`arsip:form-submitting`, `arsip:form-submit-failed`, `arsip:form-clean`) dan `data-arsip-async-form="1"` pada [uploads/index.blade.php](../../../resources/views/elabel/dynamic/uploads/index.blade.php) (termasuk penanganan `error`, `abort`, `timeout`, dan HTTP `422`). | Chrome headless (2 unit sintetis + 1 berkas terpetakan `REG-V32-001.pdf`): **Sebelum** gagal saat in-flight/network error/HTTP 422 (`confirms=0`, `prevented=false`, pindah ke unit `2`). **Sesudah** lulus seluruh skenario (`same_unit_click_and_enter`, `before_upload_cancel`, `during_upload_cancel`, `after_network_error_cancel`, `after_422_cancel`, `after_failure_confirm`, `other_form_dirty_after_upload_reset`, `after_success_no_confirm`, kunci idempotensi identik lintas percobaan ulang, `errors: []`) + tes regresi browser otomatis [arsip-unit-draft-guard.test.mjs](../../../tests/js/arsip-unit-draft-guard.test.mjs). |
| **F05-R1** | `87b34c1` | Menyeragamkan pembacaan parameter `overdue` di [ArchiveOperationsController.php](../../../app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php) (`$request->boolean('overdue')`) dan [services.blade.php](../../../resources/views/elabel/dynamic/operations/services.blade.php) (`filter_var(..., FILTER_VALIDATE_BOOLEAN)`) serta menyertakan `date_from`/`date_to` pada `$hasActiveFilters`. | **Sebelum:** `?overdue=false`/`off`/`no` mengembalikan JSON `total=1` (filter mati) tetapi judul tetap `Pinjaman Fisik Terlambat (WITA)` dengan banner terlambat aktif. **Sesudah:** HTML & JSON konsisten untuk `""`, `0`, `false`, `off`, `no` (`total=1`, `Permintaan Dokumen`, tab `Semua Permintaan`, tanpa banner) dan `1`, `true`, `yes`, `on` (`total=0`, `Pinjaman Fisik Terlambat (WITA)`, tab `Sedang Dipinjam`, banner aktif), termasuk kombinasi `status=returned`, `jenis_layanan=scan_digital`, rentang tanggal, dan URL lama + tes fitur [ArchiveUxV32RevisionTest.php](../../../tests/Feature/ArchiveUxV32RevisionTest.php). |

### Ringkasan Pengujian Akhir V3.2

- **PHPUnit `Archive|Elabel` (SQLite terisolasi, `DB_FOREIGN_KEYS=true`):** **241 / 241 tes lulus, 4.405 asersi** (0 gagal, 0 error, 0 dilewati).
- **Tes Regresi Browser Chrome F01-R1 (`node --test tests/js/arsip-unit-draft-guard.test.mjs`):** **Lulus** (`1/1`, `0` JS error).
- **Regresi Tom Select F02-R1 & F02-R2 (`node --test tests/js/arsip-remote-select.test.mjs`):** **Lulus** (`1/1`).
- **Vite Build (`npm run build`) & `git diff --check`:** **Lulus bersih** (`0` migrasi baru, `0` perubahan rute/API lama).
- **Batas Pengujian (MySQL 8 terisolasi):** Instance MySQL 8 terisolasi tidak dijalankan dari lingkungan ini; diserahkan ke audit ulang Codex menggunakan instance MySQL 8 terisolasi.
- **Production & Tiga Arsip Lama:** `/home/arif/Projek/SIPAT_Terpadu` tetap utuh di `f315141` (`git status` bersih); tanpa merge, push, migrasi, atau deployment. Struktur lima kelompok menu tetap dipertahankan. UAT A9 tetap terbuka.
