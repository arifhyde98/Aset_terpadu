# 01 — BASELINE DAN DEPENDENSI

**Tahap:** 1B Paket A — Integritas dan Retensi Riwayat Aktivitas Terpadu  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Technical Lead & Orkestrator)  
**Mode:** Audit baca-saja (*read-only*) + dokumentasi perencanaan. **Kode aplikasi dan database production tidak diubah maupun diakses.**

---

## 1. Baseline Git & Rilis

| Aspek | Nilai Terverifikasi | Sumber Bukti |
|---|---|---|
| HEAD | `6729afc` (`feat: add specifications for Stage 1B on history protection and retention`) | `git log -n 5 --oneline` |
| Commit sebelumnya | `8df3171` (`feat: add backup reader configuration and implement access control for private files`) | `git log -n 5 --oneline` |
| Commit Tahap 1A | `55196df` (`feat: stabilisasi riwayat aktivitas terpadu dan pengamanan detail tahap 1A`) | `git log -n 5 --oneline` |
| Kondisi workspace awal | Bersih (0 berkas terlacak berubah sebelum Paket A) | `git status --short` |
| Acuan utama Tahap 1B | `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md`, `resources/features/riwayat-aktivitas-1b/requirements.md` | Pembacaan langsung |

---

## 2. Runtime, Stack, & Konfigurasi Kritis

| Komponen | Nilai / Konfigurasi | Implikasi bagi Tahap 1B | Bukti |
|---|---|---|---|
| PHP | Constraint `^8.2`; runtime lokal `8.3.33` | Mendukung enum, DTO `readonly`, strict types | `composer.json:9-27`, `1A/01-PREFLIGHT-AUDIT.md` |
| Laravel Framework | Constraint `^12.0`; runtime `12.67.0` | Arsitektur slim `bootstrap/app.php`, `HasMiddleware` | `composer.json:9-27`, `bootstrap/app.php:1-55` |
| PHPUnit | `11.5.56` | Pengujian terisolasi di SQLite `:memory:` & MySQL privat | `1A/01-PREFLIGHT-AUDIT.md`, `phpunit.xml:21-32` |
| MySQL Binary | `8.0.46-0ubuntu0.22.04.6` | Mendukung `ALGORITHM=INPLACE`, `FULLTEXT`, trigger; melarang `FULLTEXT` pada generated column (`ERROR 3106`) | `1A/01-PREFLIGHT-AUDIT.md` |
| SQLite Library | `3.37.2` | Mendukung `json_valid`, `json_extract`, `json_type` | `1A/01-PREFLIGHT-AUDIT.md` |
| `app.timezone` | `Asia/Makassar` (WITA / UTC+8) | Batas waktu retensi bisnis berada di WITA | `config/app.php:68` |
| `database.connections.mysql.timezone` | **Tidak dikonfigurasi** (mengikuti `@@time_zone = SYSTEM`) | **Risiko selisih 8 jam** bila `TIMESTAMP` (`activities.created_at`) dibanding `DATETIME` (`audit_logs`, `elabel_activity_logs`) pada server berbeda zona waktu | `config/database.php:42-78` |
| Charset/Collation koneksi | `utf8mb4` / `utf8mb4_unicode_ci`, `strict=true`, `engine=null` | Tabel warisan bisa memiliki kolasi berbeda (`CONVERT ... COLLATE` tetap diperlukan pada `UNION ALL`) | `config/database.php:54-58` |
| `queue.default` | `database` (`retry_after=90`, `after_commit=false`) | **`routes/console.php:24-29` hanya menjalankan worker `--queue=arsip-exports`**; tidak ada worker terjadwal untuk antrean `default` | `config/queue.php:16,38-45`, `routes/console.php:24-29` |
| Backup Otomatis | Spatie Backup (`backup:run` 00:00 WITA, `backup:clean` 01:00 WITA) | Full DB dump harian + `storage/app/public`, `storage/app/private/elabel`, `storage/app/private/dynamic`; batas 30 GB & retensi bertingkat s.d. 2 tahun (komentar `> 7 hari` di `routes/console.php:15` tidak akurat) | `config/backup.php:27-31,92-94,335-370`, `routes/console.php:12-16` |
| `phpunit.xml` | `DB_CONNECTION=mysql`, `DB_DATABASE=e_randis_php_testing`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` (tanpa `force="true"`) | Wajib override eksplisit + `IsolatedDatabaseGuard` sebelum tes DB | `phpunit.xml:21-32`, `1A/04-PERFORMANCE-BENCHMARK.md` |

### Berkas Rute & Middleware Global (`bootstrap/app.php:1-55`)
- **6 berkas rute aktif** (tidak ada `routes/api.php`): `routes/web.php`, `routes/elabel.php`, `routes/sipat.php`, `routes/erandis.php`, `routes/bangunan.php`, `routes/pemanfaatan.php`.
- **Middleware global `web`:** `RestrictAdminArsip` (`app/Http/Middleware/RestrictAdminArsip.php:1-275`) memblokir `admin_arsip` dengan HTTP 403 di luar allowlist Arsip Bidang dan mencatat `role_boundary_denied` ke `archive_events` (`:248-274`).
- **Alias middleware:** `role` (`CheckRole`), `archive.feature`, `archive.schema`, `archive.unit`.
- **Catatan `CheckRole` (`app/Http/Middleware/CheckRole.php:36-44`):** `SUPERADMIN` melewati semua pemeriksaan `role:*`; untuk role selain `admin_arsip`, akses tidak sah selalu mengembalikan **redirect 302 ke `/home`**, bahkan untuk permintaan JSON (`expectsJson()`).

---

## 3. Inventaris 5 Tabel Log & Relasi Skema Aktual (Bukti Migrasi)

Tidak ada migrasi yang menetapkan `engine`, `charset`, atau `collation` khusus; seluruhnya mewarisi default MySQL/InnoDB dan konfigurasi koneksi.

| Tabel | Migrasi | PK | `user_id` & FK | Kolom Waktu & Tipe | Kolom Payload | Indeks Aktual | Dibaca `ActivityLogService`? |
|---|---|---|---|---|---|---|---|
| `activities` | `2026_05_15_110128:14-20`, `2026_08_21_125608:11-16`, `2026_08_22_104843:14-17`, `2026_08_22_110441:14-17` | `id` `BIGINT UNSIGNED` | `BIGINT UNSIGNED NULL`, FK `users(id)` **`ON DELETE SET NULL`** | `created_at`, `updated_at` (`TIMESTAMP NULL`) | `old_data`, `new_data` (`LONGTEXT NULL`) | `PRIMARY(id)`, `(user_id)`, `(module_id, created_at)`, `(module_key, created_at)` | **Ya** |
| `audit_logs` | `2026_05_01_000005:15-27` | `id` `INT UNSIGNED` | `INT UNSIGNED NULL` (**tanpa FK**, tipe tidak cocok `users.id` `BIGINT`) | `created_at` (`DATETIME NULL`) | `old_data`, `new_data` (`TEXT NULL` — maks. 64 KB, bukan JSON/LONGTEXT) | `PRIMARY(id)`, **`(user_id)` saja** (tidak ada indeks `created_at`!) | **Ya** (legacy read-only; 0 penulis aktif di kode) |
| `elabel_activity_logs` | `2026_08_20_000000:316-336`, `2026_09_04_000001:14-21` | `id` `INT UNSIGNED` | `BIGINT UNSIGNED NULL`, FK `users(id)` **`ON DELETE RESTRICT`, `ON UPDATE SET NULL`** | `created_at` (`DATETIME NULL`) | `old_data`, `new_data` (`LONGTEXT NULL`) | `PRIMARY(id)`, `(user_id)`, `(action)`, `(module)`, `(created_at)` | **Ya** |
| `archive_events` | `2026_12_22_000001:41-57` | `id` `BIGINT UNSIGNED` | `actor_id` `BIGINT UNSIGNED NULL`, FK `users(id)` `nullOnDelete`; `unit_id` FK `archive_units(id)` `nullOnDelete` | `occurred_at` (`TIMESTAMP NOT NULL` UTC via `UtcDatetimeCast`), `timestamps()` | `old_data`, `new_data` (`JSON NULL`) | `PRIMARY(id)`, `(unit_id, occurred_at, id)`, `(actor_id, occurred_at)` | **TIDAK** (terpisah di `/elabel/dynamic/reports/activity`) |
| `integration_audit_logs` | `2026_05_01_000005:31-48` | `id` `INT UNSIGNED` | Tidak ada FK (`created_by VARCHAR(100) NULL`) | `created_at` (`DATETIME NULL`) | `changes` (`TEXT NULL`), `error_message` (`TEXT NULL`) | `PRIMARY(id)`, `idx_event_id`, `idx_nibar`, `idx_sync_status`, `idx_created_at` | **TIDAK** (dikecualikan dari retensi aktivitas) |

**Catatan Penting Skema Terkait:**
- **`activities`:** `module_id` (`TINYINT UNSIGNED DEFAULT 1`), `module_key` (`VARCHAR(32) DEFAULT 'erandis'`), `description` (`VARCHAR(255)`), `type` (`VARCHAR(255) DEFAULT 'info'`). Tidak memiliki kolom `subject_type`, `subject_id`, `ip_address`, `user_agent`, maupun `correlation_id`.
- **Perbedaan keterangan di dokumen 1A:** `1A/04-PERFORMANCE-BENCHMARK.md:67` menyebut kolom payload `audit_logs` sebagai `LONGTEXT`, padahal DDL migrasi aktual `2026_05_01_000005:21-22` adalah `TEXT NULL`.
- **`users`:** Tidak memiliki kolom `is_active` maupun `SoftDeletes` (`deleted_at`). FK `users.opd_id` → `opds(id)` menggunakan **`ON DELETE CASCADE`** (`2026_05_15_102006:16`, `2026_05_15_111446:16`), sedangkan `sub_opd_id` → `sub_opds(id)` menggunakan `ON DELETE SET NULL`.
- **FK `ON DELETE RESTRICT` pada `users(id)`:** Selain `elabel_activity_logs.user_id`, ada 7 tabel lain yang menahan penghapusan akun: `elabel_boxes.created_by`, `elabel_bpkb.input_by`, `elabel_bpkb_deletes.deleted_by`, `elabel_loans.requester_id`, `elabel_loans.approved_by`, `elabel_loan_histories.changed_by`, `archive_unit_users.user_id`, `archive_item_grants.user_id`.

---

## 4. Observer & Infrastruktur Laravel Eksisting

**Observer terdaftar di `app/Providers/AppServiceProvider.php:29-48` (9 observer):**

| Model | Observer | Baris Registrasi | Menulis Activity Log? | Tujuan |
|---|---|---|---|---|
| `Vehicle` | `VehicleObserver` | `:30` | **Ya** (`Activity::log`, `erandis`) | Audit CRUD `vehicles` + cache |
| `Opd` | `OpdObserver` | `:31` | **Ya** (`Activity::log`, `erandis`) | Audit CRUD `opds` + auto-create akun admin |
| `User` | `UserObserver` | `:32` | **Ya** (`Activity::log`, `erandis`) | Audit CRUD `users` + hapus avatar (`deleting`) |
| `AsetTanah` | `AsetTanahObserver` | `:35` | **Tidak** | Sync `luas`/OPD ke eLABEL + cache |
| `ProsesAset` | `ProsesAsetObserver` | `:36` | **Tidak** | Invalidasi cache SIPAT |
| `ElabelSertifikat` | `ElabelSertifikatObserver` | `:39` | **Tidak** | Sync `luas`/OPD ke `aset_tanah` via `withoutEvents` + cache |
| `ArchiveType` | `ArchiveTypeObserver` | `:42` | **Tidak** | Invalidasi cache sidebar |
| `Bangunan` | `BangunanObserver` | `:45` | **Ya** (`Activity::log`, `moduleId=4, moduleKey='bangunan'`) | Audit CRUD `aset_bangunan` + cache |
| `PemanfaatanBmd` | `PemanfaatanBmdObserver` | `:48` | **Ya** (`Activity::log`, `moduleId=2, moduleKey='pemanfaatan'`) | Audit CRUD `pemanfaatan_bmd` + cache |

**Kesiapan infrastruktur Laravel:**
- `app/Events/`, `app/Listeners/`, dan `app/Traits/` **belum ada** di repositori (dapat dibuat bersih pada Paket B).
- `app/Jobs/` hanya berisi `ProcessArchiveExportJob` (`queue = arsip-exports`).
- `app/Policies/` hanya berisi 9 policy di bawah `app/Policies/Elabel/Dynamic/*`; **belum ada Policy** untuk `Activity`, `AuditLog`, `ElabelActivityLog`, `User`, `Setting`, maupun `Backup`.
- `config/logging.php:16,48-68` memakai `stack → single` (`laravel.log`); belum ada kanal fallback `audit_fallback`.

---

## 5. Peta Permukaan Baca / Tulis / Hapus Log Eksisting

| Permukaan | Rute (`file:line`) | Controller / Service | Akses | Tabel | Sanitasi Baca? | Status Risiko |
|---|---|---|---|---|---|---|
| Riwayat Aktivitas Terpadu (1A) | `GET /activities`, `GET /activities/{source}/{id}`, `DELETE /activities/clear` (`routes/web.php:114-116`) | `ActivityController`, `ActivityLogService` | `superadmin` | `activities`, `audit_logs`, `elabel_activity_logs` | **Ya** | Aman (`clear` = 403); **konflik rute line 115** (tanpa constraint) |
| Legacy SIPAT Audit Logs | `GET /master-data/log-aktivitas`, `GET /master-data/log-aktivitas/{id}` (`routes/sipat.php:113-114`) | `AuditLogsController` (`:11-78`) | `superadmin, admin` | `audit_logs` | **TIDAK** | **Tinggi** — bypass sanitasi, raw `old_data`/`new_data`/`ip_address`, unescaped `LIKE` |
| Dashboard eLABEL & Cleanup Log | `GET /elabel/dashboard` (`routes/elabel.php:6`), `POST /elabel/dashboard/cleanup-logs` (`routes/elabel.php:194`) | `ElabelDashboardController` (`:26,71-189`) | `superadmin, admin` (cleanup) | `elabel_activity_logs` (**DELETE!**) | **TIDAK** | **Kritis (P0)** — penghapusan aktif >180 hari masih terbuka untuk `admin` |
| SIPAT Dashboard AJAX | `GET /sipat/dashboard` (`routes/web.php:56`) | `SipatDashboardController` (`:30-32`), `SipatService` (`:467-492`) | Semua role `auth` | `audit_logs` (`audit_logs.*`) | **TIDAK** | **Tinggi** — bocor `old_data`/`new_data` termasuk `entity='users'`, tidak fail-closed jika `opd_id` null |
| Dashboard Utama & E-RANDIS | `GET /home`, `GET /erandis/dashboard` (`routes/web.php:55,57`) | `HomeController` (`:40-151`) | `auth` | `activities`, `elabel_activity_logs` | **TIDAK** | **Sedang** — deskripsi mentah, `admin` melihat log sistem global |
| Riwayat Arsip Bidang | `GET /elabel/dynamic/reports/activity` (`routes/elabel.php:110`) | `ArchiveOperationsController::activityIndex` (`:420-589`) | `superadmin, admin, admin_arsip` | `archive_events` | Parsial (write-time) | JSON tanpa `no-store`, write-time `ArchiveEventLogger` hanya 10 exact keys |

---

## 6. Baseline Performa Tahap 1A R2 (Acuan 1B.4)

Sumber: `docs/audit/riwayat-aktivitas/1A/04-PERFORMANCE-BENCHMARK.md` (MySQL `8.0.46` privat terisolasi, median `steady_state`, tanpa indeks baru):

| Skala | Skenario | Median (ms) | Jumlah Query | Catatan Kritis |
|---:|---|---:|---:|---|
| 10.000 | `list_all_page_1` | `49,72 ms` | `17` | Lulus target `< 300 ms` |
| 10.000 | `search_description` | `590,25 ms` | `20` | Di atas target kajian `< 300 ms` |
| 10.000 | `detail_activities` | `0,96 ms` | `1` | Sangat cepat |
| 100.000 | `list_all_page_1` | `124,07 ms` | `17` | Lulus target `< 1.000 ms` |
| 100.000 | `filter_sipat` | `178,44 ms` | `16` | `module_key` non-sargable |
| 100.000 | `filter_pemanfaatan` | `161,97 ms` | `15` | `module_key` non-sargable |
| 100.000 | `search_description` | **`4.492,52 ms`** | `20` | **84% (`3.769,36 ms`) berasal dari `audit_logs`** |
| 100.000 | `detail_activities` | `1,06 ms` | `1` | Sangat cepat |

---

## 7. Pemisahan Bukti Statis vs Bukti Runtime (`UNVERIFIED`)

- **Bukti Pemeriksaan Statis (terverifikasi 100% di Paket A):** seluruh definisi migrasi, FK, indeks, registrasi observer, rute, controller, service, middleware, form request, dan konfigurasi yang dirujuk `file:line`.
- **Bukti Runtime yang Dirujuk dari Tahap 1A (lingkungan terisolasi):** hasil benchmark R2 (`1A/04-PERFORMANCE-BENCHMARK.md`), hasil tes SQLite/MySQL R2.1 (`1A/13-FINAL-CORRECTION-R2.1.md`: 35 tes SQLite / 22 tes MySQL).
- **Item `UNVERIFIED` (membutuhkan pemeriksaan runtime DB production di luar cakupan Paket A):**
  1. Jumlah baris aktual, ukuran fisik (MB), dan pertumbuhan bulanan tiap tabel log di `db_sipat_terpadu`.
  2. Charset/collation aktual tabel legacy di `db_sipat_terpadu` dan nilai efektif `@@time_zone` serta `@@sql_mode`.
  3. Provenansi penulis lama, integritas JSON, dan distribusi `user_id` yatim pada tabel historis `audit_logs` production.
  4. Ada/tidaknya baris `activities` lama dengan `module_key='erandis'` yang sebenarnya milik modul SIPAT (akibat default migrasi `2026_08_21_125608`).
  5. Durasi lock DDL aktual pada server production saat pembuatan indeks di Paket B.
