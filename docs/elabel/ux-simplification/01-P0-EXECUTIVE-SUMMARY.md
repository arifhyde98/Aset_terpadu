# P0 — Ringkasan Eksekutif Audit Baseline UX Manajemen Arsip

- **Tanggal Audit:** 28 Desember 2026
- **Commit Baseline (`HEAD`):** `1b0e673` (`main` / `origin/main` — *Merge origin/main: gabungkan perbaikan katalog eLABEL dan audit Pemanfaatan R3-R6*)
- **Lingkungan Pengujian:** PHP `8.3.33`, Laravel `12.67.0`, Node `v22.23.2`, npm `10.9.8`, Vite `6.4.2`, SQLite `DB_FOREIGN_KEYS=true` (terisolasi di `/tmp/p0_archive_test.sqlite`)
- **Status Fase P0:** **PARTIAL** *(seluruh audit kode, inventaris, matriks akses, dampak lintas modul, pengujian PHPUnit SQLite 266/266, tes JS Tom Select, dan build Vite terisolasi selesai; verifikasi MySQL 8 dan browser Chrome desktop/mobile terhalang isolasi sandbox tanpa akses soket MySQL/biner Chrome)*
- **Rekomendasi P1:** **CONDITIONAL GO P1**

---

## 1. Ringkasan Inventaris Aktual Arsip Bidang

| Komponen | Jumlah Aktual | Keterangan |
|---|---:|---|
| Fitur Terpetakan | **29** | 26 fitur wajib P0 + 3 fitur tambahan aktual (Lihat Ringkas 4-tab, Panduan PDF Admin/Superadmin, Pemisahan Legacy Dynamic Archive) |
| Rute Arsip Bidang (`archive.feature`) | **107** | Ditambah `1` rute bersama `elabel.dashboard` = **108 rute** (terpisah dari `27` rute Legacy Dynamic & `80` rute 3 Arsip Khusus; total `215` rute `/elabel/*`) |
| Controller | **13** | `12` controller `Dynamic/Archive*` operasional + `ElabelDashboardController` (`dynamicDashboard` & cabang `admin_arsip` pada `index`). (`4` controller Legacy Dynamic tetap terpisah) |
| Service | **34** | `32` service di `app/Services/Elabel/Dynamic/` + `ArchiveNavigation` & `ArchiveLocalNavigation` |
| Policy | **9** | `ArchiveUnitPolicy`, `ArchiveTypePolicy`, `ArchiveBoxPolicy`, `ArchiveItemPolicy`, `ArchiveDossierPolicy`, `ArchiveDossierTemplatePolicy`, `ArchiveInventoryPolicy`, `ArchiveBatchPolicy`, `ArchiveRetentionPolicy` |
| Model Eloquent | **26** | Seluruhnya di `app/Models/Elabel/Dynamic/` |
| FormRequest | **27** | Seluruhnya di `app/Http/Requests/Elabel/Dynamic/` |
| Blade View Arsip Bidang | **46** | `45` berkas di `resources/views/elabel/dynamic/` (di luar `11` view Legacy Dynamic) + `resources/views/elabel/dashboard-unit.blade.php` |
| File Pengujian Otomatis | **55** | `53` berkas PHPUnit `Archive*`/`Elabel*` (`266` metode tes) + `2` berkas JS (`tests/js/*.mjs`) |

---

## 2. Verifikasi Independen 9 Temuan Awal Codex

Seluruh temuan awal dari `docs/elabel/analisis-penyederhanaan-manajemen-arsip.md` diverifikasi langsung terhadap kode sumber aktual:

| # | Temuan Awal Codex | Status Verifikasi | ID Temuan | Bukti Kode Aktual |
|---|---|---|---|---|
| 1 | Perbedaan tujuan `Dashboard Arsip` dan `Dashboard Arsip Bidang` berdasarkan role | **CONFIRMED** | `UX-P0-001` | `ElabelDashboardController.php` L69–73 (`elabel.dashboard` merender `renderUnitDashboard()` bagi `admin_arsip`, tetapi merender dashboard 3 arsip khusus bagi `admin`/`superadmin`); `sidebar.blade.php` L62–76, `horizontal-topbar.blade.php` L40–45, `bottom-nav.blade.php` L129–151 menampilkan kedua tautan berdampingan untuk `admin`/`superadmin`. |
| 2 | Struktur 5 kelompok navigasi dengan maks. 14 tautan Superadmin & 13 tautan Admin/Admin Arsip | **CONFIRMED** | `UX-P0-002` | `ArchiveNavigation.php` L57–63 & L113–303: 5 kelompok (`catalog` ≤4, `storage` ≤3, `services` =1, `reports` ≤3, `settings` ≤3 Superadmin / ≤2 Admin & Admin Arsip) = total maks. **14 / 13 tautan**. Terverifikasi pula oleh `ArchiveUxV3P3FiveGroupNavigationTest`. |
| 3 | Nilai awal jenis layanan tetap memilih `pinjam_fisik` pada konteks permintaan scan digital | **CONFIRMED** | `UX-P0-003` | `resources/views/elabel/dynamic/operations/services.blade.php` L46: `$oldJenis = (string) old('jenis_layanan', $jenisFilter === 'pinjam_fisik' ? 'pinjam_fisik' : 'pinjam_fisik');` — kedua cabang ternary mengembalikan `'pinjam_fisik'`. |
| 4 | Penempatan tombol `Keluarkan Arsip` berpotensi disalahartikan sebagai peminjaman | **CONFIRMED** | `UX-P0-004` | `resources/views/elabel/dynamic/catalog/show.blade.php` L13–33 menempatkan `Ajukan Layanan`, `Pindahkan`, dan `Keluarkan Arsip` sejajar pada header atas, ditambah kartu kedua di L123–136. |
| 5 | Kondisi skema belum siap ditampilkan seperti pengguna belum punya penugasan unit | **CONFIRMED** | `UX-P0-005` | `ElabelDashboardController.php` L46–52 mengembalikan `'accessibleUnits' => collect()` tanpa indikator `schemaReady => false`; `dashboard-unit.blade.php` L45–53 selalu menampilkan *"Belum Ada Penugasan Unit Pengelola Arsip — Hubungi Superadmin"*. |
| 6 | Belum tersedianya hitungan khusus pengajuan pinjaman fisik yang menunggu pada dashboard | **CONFIRMED** | `UX-P0-006` | `ArchiveSummaryQuery.php` L29–120 hanya menghitung `active_physical_loans_count`, `pending_scan_requests_count`, dan `overdue_loans_count`; tidak ada hitungan `pinjam_fisik` berstatus `pending`. |
| 7 | Penyajian `Belum Digitalisasi` sebagai pekerjaan operasional meski fisik boleh tanpa file | **CONFIRMED** | `UX-P0-007` | `dashboard-unit.blade.php` L111–137 menempatkan `Belum Digitalisasi` dengan warna peringatan (`text-warning`) di bawah `Pekerjaan Operasional`, padahal `create.blade.php` L63 menyatakan *"Fisik (Box wajib, berkas opsional)"*. |
| 8 | Risiko kehilangan input ketika pengguna harus membuat jenis atau box terlebih dahulu | **PARTIALLY CONFIRMED** | `UX-P0-008` | Untuk box kosong saat JS aktif, P2 Penyimpanan Fisik (`d2a7e14`) sudah menyediakan `linkOpenBoxesTab` (`target="_blank"`) + `btnRefreshBoxOptions` tanpa menghapus draf (`create.blade.php` L132–225). Namun risiko kehilangan input **tetap terjadi** untuk: (a) ganti/buat jenis arsip di tengah pengisian, (b) penggunaan tanpa JS (`archiveBoxEmptyNotice` berkelas `d-none`), dan (c) input file yang hilang saat validasi gagal. |
| 9 | Pengguna berpotensi tidak memahami konsekuensi registrasi dokumen sensitif | **CONFIRMED** | `UX-P0-009` | `create.blade.php` L250–260 hanya menampilkan `<select>` polos `INTERNAL/TERBATAS/RAHASIA/SANGAT RAHASIA` tanpa penjelasan pra-simpan. Pasca-simpan (`ArchiveCatalogController.php` L380–388), non-Superadmin diarahkan ke katalog dengan flash sukses yang **otomatis tertutup dalam 5 detik** (`alerts.blade.php` L2 `data-auto-dismiss="true"`), berisiko kehilangan nomor register. |

---

## 3. Temuan Tambahan Penting Hasil Audit Kode P0

Selain verifikasi 9 temuan Codex, audit P0 menemukan **7 temuan teknis & UX baru** yang wajib diperhitungkan sebelum/saat implementasi P1–P8:

- **`UX-P0-010` (HIGH):** Duplikasi `@include('elabel.dynamic.catalog.partials.show-operation-modals')` pada `resources/views/elabel/dynamic/catalog/show.blade.php` **L172** (di dalam loop `@forelse($item->primaryVersions)`) dan **L281**. Dokumen dengan `N` versi file pratinjau merender `N + 1` salinan modal dan skrip dengan ID DOM identik (`#modalShowService`, `#modalShowMovement`, `#modalShowExitItem`).
- **`UX-P0-011` (MEDIUM):** `#modalCatalogQuickView` ditempatkan di dalam `<form method="GET">` pada `resources/views/elabel/dynamic/catalog/index.blade.php` **L138–150** (di dalam kolom tombol filter). Bergantung penuh pada `relocateModals()` JS di `app.blade.php` L92–100.
- **`UX-P0-012` (MEDIUM):** Ketidakkonsistenan kepala halaman unit — `unit-header-bar.blade.php` tidak memiliki tautan kembali ke Beranda Unit (`elabel.dynamic.dashboard` / `elabel.dashboard`), dan pada halaman `dashboard-unit.blade.php` sendiri `unit-header-bar` disembunyikan (`app.blade.php` L52) sehingga tata letak pemilih unit berbeda antar halaman.
- **`UX-P0-013` (MEDIUM):** Kebocoran `.env` lokal ke dalam `APP_ENV=testing` ketika menjalankan PHPUnit tanpa override eksplisit `ARSIP_BIDANG_*=false`, menyebabkan 2 kegagalan palsu (`ArchiveFeatureFlagTest` & `ArchiveSchemaCompatibilityTest`).
- **`UX-P0-014` (LOW):** Ketidaksinkronan dokumentasi proyek (`PROJECT_MASTER.md` & `ATURAN_PENAMBAHAN_FITUR.md`) yang menyebut direktori `resources/sass/`, sedangkan implementasi aktual dan `vite.config.js` menggunakan `resources/css/` (`resources/css/pages/_arsip-bidang.scss`).
- **`UX-P0-015` (LOW):** Peringatan deprecasi Dart Sass (`335` peringatan diringkas) pada kompilasi `bootstrap/scss` saat `npm run build` (tidak memblokir build, namun perlu dicatat sebagai baseline).
- **`UX-P0-016` (LOW):** Migrasi historis non-SQLite (`2026_09_15_110000_unify_master_opd_tables` dan `2026_09_30_000001_create_master_nama_aset_table`) menggunakan sintaks khusus MySQL (`SET FOREIGN_KEY_CHECKS=0` / `SET SESSION sql_mode = ''`), sehingga penyiapan database uji SQLite terisolasi memerlukan prosedur bootstrap khusus.

---

## 4. Ringkasan Baseline Pengujian Otomatis

| Pengujian | Status | Ringkasan Hasil |
|---|---|---|
| PHPUnit `Archive\|Elabel` (SQLite terisolasi, FK ON, env bersih) | **PASS** | **266 / 266 tes lulus**, **4.857 asersi**, `0` gagal, `0` error, `0` dilewati (`47.503s`) |
| PHPUnit `Archive\|Elabel` (MySQL 8 terisolasi) | **NOT TESTED** | Terhalang sandbox: `ERROR 2003 (HY000): Can't connect to MySQL server on '127.0.0.1:3306' (111)` |
| JS `tests/js/arsip-remote-select.test.mjs` | **PASS** | **1 / 1 lulus** (`12.35s`) — `service`, `movement`, `upload` |
| JS `tests/js/arsip-unit-draft-guard.test.mjs` | **NOT TESTED** | Terhalang sandbox: biner Chrome (`/opt/google/chrome/google-chrome`) tidak dapat dieksekusi di dalam sandbox |
| Build Frontend (`npm run build` di `/tmp/p0_build_copy`) | **PASS** | **Lulus (`1.71s`)** — Vite `6.4.2`, `119` modul, `app-DvbQidkY.css` (`416.45 kB`), `app-DvcJEp4x.js` (`266.08 kB`) |
| Browser Desktop `1366×768` & Mobile `360×800` | **NOT TESTED** | Terhalang sandbox (biner Chrome tidak dapat dijalankan; referensi historis V4.3 & P1–P2 Penyimpanan Fisik dicatat terpisah) |
| Jalur Tanpa JavaScript (S24) | **PASS (PHPUnit/Kode)** | Terverifikasi melalui `ArchiveUxV41ModalRevisionTest` (tinjauan pencabutan izin tanpa JS), `ArchiveRegistrationLocationTest`, dan audit DOM Blade |

---

## 5. Daftar Dokumen Audit P0

1. [01-P0-EXECUTIVE-SUMMARY.md](01-P0-EXECUTIVE-SUMMARY.md) — Ringkasan eksekutif & verifikasi 9 temuan Codex.
2. [02-P0-FEATURE-INVENTORY.md](02-P0-FEATURE-INVENTORY.md) — Inventaris lengkap 29 fitur, rute, controller, service, Blade, JS, policy, tabel, dan dampak UX.
3. [03-P0-USER-JOURNEY.md](03-P0-USER-JOURNEY.md) — Simulasi 4 persona dan audit alur kerja end-to-end `S01`–`S24`.
4. [04-P0-ROLE-ACCESS-MATRIX.md](04-P0-ROLE-ACCESS-MATRIX.md) — Matriks akses lintas role dan peta 14 mekanisme keamanan & isolasi wajib.
5. [05-P0-DEPENDENCY-IMPACT.md](05-P0-DEPENDENCY-IMPACT.md) — Audit ketergantungan lintas modul dan klasifikasi berkas A / B / C.
6. [06-P0-TEST-BASELINE.md](06-P0-TEST-BASELINE.md) — Baseline pengujian otomatis, pembanding historis V4.3, dan hambatan lingkungan.
7. [07-P0-RISK-REGISTER.md](07-P0-RISK-REGISTER.md) — Register 16 temuan (`UX-P0-001`..`UX-P0-016`), matriks risiko P1–P8, dan evaluasi sakelar fitur UI.
8. [08-P0-EXECUTION-RECOMMENDATION.md](08-P0-EXECUTION-RECOMMENDATION.md) — Rekomendasi eksekusi P1, keputusan yang dibutuhkan dari Codex, dan kriteria kesiapan.
