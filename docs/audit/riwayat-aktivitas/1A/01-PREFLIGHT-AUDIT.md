# 01 — PREFLIGHT AUDIT & BASELINE

**Tahap:** 1A.1 — Preflight Audit & Baseline  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Technical Lead & Execution Engineer)  
**Lingkungan:** Local Workspace (`/home/arif/Projek/SIPAT_Terpadu`)

---

## 1. Baseline Git & Perubahan Lokal Pengguna

Pemeriksaan `git status --short` dan `git diff --stat` sebelum perubahan Tahap 1A:

```text
 M app/Services/Elabel/Dynamic/ArchiveFileService.php
 M config/archives.php
?? docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md
?? docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md
?? resources/features/riwayat-aktivitas/
```

Statistik diff awal:
- `app/Services/Elabel/Dynamic/ArchiveFileService.php`: +16 baris
- `config/archives.php`: +1 baris

Checksum SHA-256 baseline disimpan untuk verifikasi akhir:
- `app/Services/Elabel/Dynamic/ArchiveFileService.php`: `c477e2497628131177dd23749a0fea9932da6628472b05959b3e343dda9468df`
- `config/archives.php`: `af7b8c4dd51b7cda1614d3830a11b9991ed58ca2f00dbc23d58a5d1d0627904c`
- `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md`: `17a62c868a277aeaa44115b8e282eeb6238e097175a06b169b0938056ac3a89c`
- `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md`: `ef0f648fbe26736583e1d4caf8391bf995fb060c053f370d0e514836ae60bc00`

Seluruh berkas tersebut di luar cakupan Tahap 1A dan **tidak diubah, diformat, dikembalikan, maupun di-stash**.

---

## 2. Versi Runtime & Konfigurasi Efektif

- **PHP:** `8.3.33` (ekstensi `mysqli`, `mysqlnd`, `PDO`, `pdo_mysql`, `pdo_pgsql`, `pdo_sqlite`, `sqlite3`)
- **Laravel Framework:** `12.67.0`
- **PHPUnit:** `11.5.56`
- **MySQL Server Binary:** `mysqld Ver 8.0.46-0ubuntu0.22.04.6`
- **SQLite Library:** `3.37.2` (mendukung `json_valid`, `json_extract`, `json_type`)
- **`bootstrap/cache/`:** hanya berisi `.gitignore`, `packages.php`, `services.php` — **`config.php` tidak ada** (`configurationIsCached() === false`)
- **`AGENTS.md`:** tidak ditemukan di root repository
- **Konfigurasi efektif `.env` (tanpa nilai sensitif):**
  - `APP_ENV=production`
  - `DB_CONNECTION=mysql`
  - `DB_DATABASE=db_sipat_terpadu`
  - `DB_HOST=127.0.0.1`
  - `CACHE_STORE=database`
  - `SESSION_DRIVER=file`
  - `QUEUE_CONNECTION=database`
- **`phpunit.xml`:** mengatur `DB_CONNECTION=mysql`, `DB_DATABASE=e_randis_php_testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` (tanpa atribut `force="true"`).

**Implikasi Isolasi Pengujian:** Seluruh pengujian dan benchmark dijalankan dengan override environment eksplisit ke:
1. SQLite `:memory:` (`DB_CONNECTION=sqlite DB_DATABASE=:memory: CACHE_STORE=array SESSION_DRIVER=array QUEUE_CONNECTION=sync`).
2. MySQL 8.0.46 privat terisolasi di `/tmp/sipat_1a_mysql` dengan `--skip-networking`, socket `/tmp/sipat_1a_mysql/mysqld.sock`, database `sipat_1a_isolated_test`.

Database aktif `db_sipat_terpadu` tidak disentuh.

---

## 3. Audit Sumber Log, Model & Struktur Migrasi

| Tabel | Migrasi Utama | Primary Key | Tipe `user_id` | Kolom Modul | Kolom Payload | Tipe `created_at` |
|---|---|---|---|---|---|---|
| `activities` | `2026_05_15_110128`, `2026_08_21_125608`, `2026_08_22_104843`, `2026_08_22_110441` | `id` (BIGINT UNSIGNED) | `BIGINT UNSIGNED NULL` (FK `set null`) | `module_id` (`TINYINT UNSIGNED`, default `1`), `module_key` (`VARCHAR(32)`, default `'erandis'`) | `old_data` (`LONGTEXT NULL`), `new_data` (`LONGTEXT NULL`) | `TIMESTAMP NULL` |
| `audit_logs` | `2026_05_01_000005` | `id` (INT UNSIGNED) | `INT UNSIGNED NULL` (index `user_id`) | tidak ada (selalu SIPAT) | `old_data` (`TEXT NULL`), `new_data` (`TEXT NULL`) | `DATETIME NULL` |
| `elabel_activity_logs` | `2026_08_20_000000`, `2026_09_04_000001` | `id` (INT UNSIGNED) | `BIGINT UNSIGNED NULL` (FK `restrict`) | `module` (`VARCHAR(80)` — submodul seperti `BPKB`, `bpkb`, `eLABEL Sertifikat`, `Box Surat Penyerahan`, dll.) | `old_data` (`LONGTEXT NULL`), `new_data` (`LONGTEXT NULL`) | `DATETIME NULL` |

**Catatan Penting Migrasi & Struktur:**
1. **`module_id` vs `module_key`:** `Activity` hanya mendefinisikan konstanta `MODULE_ERANDIS = 1`, `MODULE_SIPAT = 2`, `MODULE_ELABEL = 3`.
   - `PemanfaatanBmdObserver` dan `PemanfaatanPembayaranController` memanggil `Activity::log(..., Activity::MODULE_SIPAT, 'pemanfaatan', ...)` → `module_id = 2` dengan `module_key = 'pemanfaatan'`.
   - `BangunanObserver` dan `BangunanController` memanggil `Activity::log(..., moduleId: 4, moduleKey: 'bangunan', ...)` → `module_id = 4` dengan `module_key = 'bangunan'`.
   - `Vehicle3WayReconciliationService::initializeNibar()` memanggil `Activity::create(['user_id', 'action', 'description'])` tanpa `module_id`/`module_key` sehingga bergantung pada default tabel (`module_id = 1`, `module_key = 'erandis'`). Catatan: kolom `action` tidak ada di skema `activities` dan tidak masuk `$fillable`, sehingga diabaikan oleh Eloquent.
2. **Konsekuensi default migrasi `2026_08_21_125608`:** Kolom `module_key` memiliki default `'erandis'` dan `module_id` default `1`. Oleh karena itu, log historis lama yang ditulis sebelum kolom modul ada bisa saja tersimpan sebagai `('erandis', 1)`. Tidak dilakukan penulisan balik pada Tahap 1A; klasifikasi mengikuti `module_key` yang konsisten dan tidak lagi mengklasifikasi ulang deskripsi berdasarkan kata `'sertifikat'`, `'sipat'`, atau `'aset tanah'`.
3. **Potensi Tabrakan ID:** Ketiga tabel memiliki `id` auto-increment independen. Identitas unik baris wajib menggunakan pasangan `(source, id)`.
4. **Potensi Collation & Tipe Data pada `UNION ALL`:**
   - `activities.created_at` (`TIMESTAMP`) digabung dengan `audit_logs.created_at` & `elabel_activity_logs.created_at` (`DATETIME`).
   - Kolom string lintas tabel dinormalisasi menggunakan `CONVERT(... USING utf8mb4) COLLATE <collation_koneksi>` pada MySQL/MariaDB untuk menghindari error `1267 Illegal mix of collations`.
5. **Tabel `integration_audit_logs`:** Tabel terpisah untuk audit integrasi NIBAR, tidak termasuk dalam ruang lingkup pembacaan Riwayat Aktivitas Terpadu eksisting.

---

## 4. Pemetaan Seluruh Pemanggil Log

### A. `Activity::log()` / `Activity::create()` / `Activity::logSipat()`
- **E-RANDIS (`module_id=1, module_key='erandis'` atau default):**
  - `VehicleObserver` (`created`, `updated`, `deleted`)
  - `UserObserver` (`created`, `updated`, `deleting`)
  - `OpdObserver` (`created`, `updated`, `deleted`)
  - `VehicleService` (merge OPD, convert Sub-OPD)
  - `VehicleController` (pembersihan karakter, tukar posisi, import AI/legacy, duplikasi, sinkron e-BMD)
  - `OpdController` (hapus massal OPD)
  - `SubOpdController` (tambah/ubah/hapus Sub-OPD)
  - `KendaraanPinjamPakaiController` (import AI)
  - `EbmdReconciliationController` (penyesuaian OPD, eksekusi rekonsiliasi)
  - `Vehicle3WayReconciliationService` (`Activity::create(...)`)
  - `AiSettingController`, `BackupController`, `RunSyncDbBg` (aktivitas sistem)
- **SIPAT (`Activity::logSipat()` → `module_id=2, module_key='sipat'`):**
  - `AsetTanahService` (8 titik: tambah/ubah/hapus aset, proses BPN, pengamanan, dokumen)
  - `AsetTanahController` (bulk status, ubah/hapus proses/dokumen)
  - `TanahTakTercatatController`, `SipatImportController`, `TargetSertifikatController`, `PetaController`, `StatusProsesController`
- **Pemanfaatan BMD (`module_id=2, module_key='pemanfaatan'`):**
  - `PemanfaatanBmdObserver` (`created`, `updated`, `deleted`)
  - `PemanfaatanPembayaranController` (`verify`, `cancel`)
- **Bangunan KIB C (`module_id=4, module_key='bangunan'`):**
  - `BangunanObserver` (`created`, `updated`, `deleted`)
  - `BangunanController` (`truncate`) — kini akan masuk kategori `Lainnya` (`other`) karena belum ada tab khusus Bangunan pada ruang lingkup Tahap 1A.

### B. `elabel_activity_logs` (`ElabelActivityLog::create`)
- `ElabelDashboardController`, `ElabelBpkbController`, `ElabelBpkbOcrStagingController`, `ElabelBoxController`, `ElabelSertifikatController`, `ElabelSertifikatBoxController`, `ElabelSuratPenyerahanController`, `ElabelSuratPenyerahanBoxController`, `ElabelLoanController`, `ElabelSmartBpkbExtractorController`, `DynamicArchiveService`, `BpkbArchiveService`, `MigrateLegacyBorrowedBpkbCommand`.

### C. `audit_logs`
- Tidak ditemukan penulis aktif di kode aplikasi saat ini (hanya dibaca oleh `ActivityController`, `AuditLogsController`, dan `SipatService`). Tetap diperlakukan sebagai sumber historis SIPAT.

---

## 5. Rute, Middleware & Pemanggil UI

- **Rute eksisting (`routes/web.php`):**
  - `GET activities` → `Admin\ActivityController@index` (`activities.index`)
  - `DELETE activities/clear` → `Admin\ActivityController@clear` (`activities.clear`)
- **Middleware controller:** `auth`, `role:superadmin` (via `HasMiddleware`).
  - `CheckRole`: Superadmin lolos; `admin_arsip` mendapat HTTP 403; role lain (`admin`, `opd`, `kpb`) di-redirect ke `route('home')`.
  - `RestrictAdminArsip` (global `web`): memblokir seluruh rute `/activities*` untuk `admin_arsip` dengan HTTP 403.
- **Pemanggil `activities.clear`:** hanya `resources/views/activities/index.blade.php` (tidak ada pemanggil lain di `app/`, `resources/`, `routes/`, `tests/`).
- **Pemanggil `activities.index`:** `sidebar.blade.php`, `horizontal-topbar.blade.php`, `bottom-nav.blade.php`, dan `tests/Feature/ArchiveRoleBoundaryTest.php`.
- **Ketidaksesuaian dokumentasi terdeteksi:** `AI_HANDOVER.md` baris 859 menulis hak akses `/activities` sebagai `Superadmin, Admin`, padahal implementasi aktual controller menggunakan `role:superadmin`. Dokumentasi akan diselaraskan pada akhir Tahap 1A.

---

## 6. Temuan Awal pada Implementasi Lama (Baseline)

1. **P0 — Penghapusan Lintas Modul:** `ActivityController::clear()` memanggil `Activity::truncate()` untuk pilihan E-RANDIS, yang ikut mengosongkan log SIPAT, Pemanfaatan BMD, Bangunan, dan log sistem lain dalam tabel `activities`.
2. **P1 — Akurasi Klasifikasi:** Tab `Pemanfaatan BMD` dan `Lainnya` belum tersedia; `resolveModuleKey()` mengklasifikasi ulang deskripsi `'erandis'` berbasis kata `'sertifikat'`/`'sipat'`/`'aset tanah'` sehingga rawan salah kategori.
3. **P1 — Performa & Memori:** `index()` memuat seluruh baris `activities`, `elabel_activity_logs`, dan `audit_logs` lengkap dengan `old_data`/`new_data` ke Collection PHP sebelum memfilter dan melakukan pagination; juga memanggil `Schema::hasColumn()` di dalam iterasi `map()` per baris `activities`!
4. **P1 — Keamanan Detail & XSS:** Seluruh `before_data` dan `after_data` disematkan mentah ke atribut HTML `data-before` / `data-after` tanpa sanitasi kredensial di server; `renderDiffTable()` di Blade menggunakan `innerHTML` dengan nilai dinamis yang tidak di-escape.
5. **P1 — Kejujuran Data Historis:** Timestamp `NULL` diganti `Carbon::now()`, pelaku kosong/tidak tersedia ditulis `'Sistem'`, dan JSON rusak diam-diam diubah menjadi `null` tanpa indikator status.
