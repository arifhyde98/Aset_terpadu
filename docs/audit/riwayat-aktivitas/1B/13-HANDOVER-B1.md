# 13 — HANDOVER TAHAP 1B PAKET B1 (ISOLATED IMPLEMENTATION)

**Status Akhir:** `READY FOR DIRECTOR B1 REVIEW`  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Orkestrator & Eksekutor)  
**Acuan Keputusan Direktur:** [12-KEPUTUSAN-DIREKTUR-PAKET-A.md](12-KEPUTUSAN-DIREKTUR-PAKET-A.md)

---

## 1. Identitas Lingkungan & Artefak Patch

| Item | Nilai |
|---|---|
| Workspace production (tidak diubah) | `/home/arif/Projek/SIPAT_Terpadu` |
| SHA Baseline Git HEAD | `6729afcd8b926aea0ea524b12f0b7840583497fa` |
| Salinan kerja terisolasi | `/tmp/sipat_1b_b1` (dibuat via `git archive`, tanpa `.env` dan tanpa data `storage` production; `APP_KEY` acak sementara; `vendor/composer` dan `vendor/bin` terisolasi agar autoloader memuat `/tmp/sipat_1b_b1/app/`) |
| Lokasi Patch | `docs/audit/riwayat-aktivitas/1B/b1-isolated.patch` |
| SHA-256 Patch | `2d466845d34e1368c3a46d3bbfe79bd6e3f3ae3201e91915699c2883206751d1` |
| `git diff --check` (salinan terisolasi) | **LULUS** (0 galat spasi/baris) |
| `git apply --check` (dry-run production) | **LULUS (`GIT_APPLY_CHECK_OK`)** |
| PHP Runtime / Laravel / PHPUnit | PHP `8.3.33`, Laravel `12.67.0`, PHPUnit `11.5.56` |
| Engine Uji Terisolasi | SQLite `:memory:` (`3.37.2`) & MySQL privat `8.0.46-0ubuntu0.22.04.6` (`--skip-networking`, `/tmp/sipat_1a_mysql/mysqld.sock`, DB `sipat_1a_isolated_test`) |

---

## 2. Root Cause & Ringkasan Perbaikan per Sub-Paket

### B1.1 — Pengamanan Penghapusan Log eLABEL
- **Root Cause:** `ElabelDashboardController::cleanupActivityLogs()` (`routes/elabel.php:194`) mengizinkan `superadmin` dan `admin` menghapus permanen `elabel_activity_logs` berusia >180 hari tanpa arsip dingin, pratinjau, maupun persetujuan; UI dashboard juga menampilkan tombol penghapusan beserta hitung `$oldActivity180Count`.
- **Perbaikan:**
  - `app/Http/Controllers/Elabel/ElabelDashboardController.php`: menghapus `ACTIVITY_RETENTION_DAYS`, `$oldActivity180Count`, dan seluruh jalur `delete()`; `cleanupActivityLogs()` selalu mengembalikan HTTP `403` (JSON menyertakan `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff`; web via `abort(403)`).
  - `resources/views/elabel/dashboard.blade.php`: menghapus form & tombol `Bersihkan Log Lama`.
  - Nama rute `elabel.dashboard.cleanup-logs` dipertahankan untuk kompatibilitas. Blokir `activities.clear` Tahap 1A tetap utuh (`403`).

### B1.2 — Pengamanan `ImportElabelDataCommand`
- **Root Cause:** Perintah `elabel:import-data` menonaktifkan `FOREIGN_KEY_CHECKS` dan menjalankan **11 operasi `truncate()`** (`elabel_boxes`, `elabel_box_years`, `elabel_bpkb`, `elabel_bpkb_deletes`, `elabel_sertifikat_boxes`, `elabel_sertifikat_tanah`, `elabel_surat_penyerahan_boxes`, `elabel_surat_penyerahan`, `elabel_loans`, `elabel_loan_histories`, `elabel_activity_logs`) serta membaca sumber hardcoded `elabel.*` tanpa guard lingkungan.
- **Perbaikan:**
  - `app/Console/Commands/ImportElabelDataCommand.php`: menambahkan `guardIsolatedExecution()` dan validator statis `assertIsolatedContext()` di **baris pertama `handle()` sebelum koneksi DB pertama**.
  - Default-deny: wajib `APP_ENV=testing`, `configurationIsCached() === false`, flag eksplisit `--allow-isolated-test-import`, `cache/session=array`, `queue=sync`, `DB_URL` & `connections.*.url` kosong, tanpa `read`/`write` split, driver `mysql`, socket di `/tmp/sipat_*`, DB sumber & tujuan bukan daftar terlarang (`db_sipat_terpadu`, `db_sipat_staging`, `elabel`, `e_randis_php_testing`, `mysql`, `information_schema`, `performance_schema`, `sys`), cocok pola `/^sipat_[a-z0-9_]*isolated[a-z0-9_]*$/i`, valid SQL identifier, berbeda satu sama lain, serta verifikasi probe PDO tulis (`DATABASE()`, `@@skip_networking = 1`, `@@socket`, `@@datadir`).
  - Mengganti hardcoded `elabel.*` dengan koneksi & DB sumber tervalidasi (`--source-connection`, `--source-db`).

### B1.3 — Pengamanan Dashboard SIPAT & Isolasi Cache
- **Root Cause:**
  1. `SipatService` memilih `audit_logs.*` (membocorkan `old_data`, `new_data`, `ip_address`, `user_agent`, dan `entity='users'`) yang langsung dikirim JSON oleh `SipatDashboardController`.
  2. Pembatasan `audit_logs` sebelumnya memakai `users.opd_id` / `audit_logs.user_id` (salah jika pelaku pindah OPD atau entri tak terpetakan).
  3. `getDashboardCacheKey()` jatuh ke `sipat_dashboard_stats_global` ketika akun `opd`/`kpb` memiliki `opd_id`/`sub_opd_id = null` (cache 600 detik).
  4. Sumber fallback `proses_aset` tidak fail-closed untuk unit kosong dan mengarang `'Administrator'`.
  5. `invalidateDashboardCache()` tidak menginvalidasi kunci `kpb_*` maupun seluruh unit ketika dipanggil tanpa argumen.
- **Perbaikan:**
  - `app/Services/Sipat/SipatService.php`:
    - `resolveDashboardScope()` dijalankan **sebelum** membaca/menulis cache; akun `opd`/`kpb` tanpa unit sah (`denied`) langsung mengembalikan `emptyDashboardStats()` tanpa menyentuh cache global.
    - Versi kunci baru `sipat_dashboard_stats_v2_{epoch}_{scope}` sehingga cache legacy teracuni diabaikan; `invalidateDashboardCache(?int $opdId = null, ?int $subOpdId = null)` menghapus kunci `opd`, `kpb` anak dari `sub_opds`, dan menaikkan `sipat_dashboard_cache_version` saat invalidasi global (tanpa `Cache::flush()`).
    - Menambahkan `getPortalDashboardStats()` (agregat kabupaten penuh, `recentLogs => []`) dan mengarahkan `UnifiedAssetSearchService::getPortalStats()` serta `LandingPageController::index()` ke metode ini.
    - `resolveSafeRecentLogs()` menghilangkan `audit_logs.*`, `old_data`, `new_data`, `ip_address`, `user_agent`, `users.email`, dan `entity='users'`; pembatasan tenant OPD/KPB **murni berdasarkan kepemilikan objek `aset_tanah`** (`aset_tanah`, `proses_aset`, `dokumen_aset`, `pengamanan_fisik`); catatan tak terpetakan dikeluarkan; teks disanitasi ulang memakai `ActivityLogService::sanitizeInlineText()`; `user_name` kosong/fallback memakai `'Pelaku tidak diketahui'`.
  - `app/Http/Controllers/Sipat/SipatDashboardController.php`: mengoper `auth()->user()` eksplisit serta menambahkan header `Cache-Control: private, no-store, max-age=0`, `Pragma: no-cache`, `X-Content-Type-Options: nosniff` untuk HTML dan JSON.
  - `resources/views/sipat/dashboard.blade.php`: mengganti fallback `'Sistem'` menjadi `'Pelaku tidak diketahui'` dan menangani `created_at` kosong.

### B1.4 — Konsolidasi Halaman Log Legacy `/master-data/log-aktivitas`
- **Root Cause:** `AuditLogsController` terbuka untuk `admin`, mengembalikan `old_data`/`new_data` mentah + `ip_address` tanpa `no-store`, melakukan pencarian `LIKE` mentah pada payload JSON, dan mengarang `'Sistem / Admin'` di Blade.
- **Perbaikan (`app/Http/Controllers/Admin/AuditLogsController.php`):**
  - Membatasi middleware ke `auth` dan `role:superadmin`.
  - `index()`: redirect ke `route('activities.index', ['module' => 'sipat', ...])` dengan header `private, no-store` (meneruskan `search` maks. 200 karakter; filter lama `entity`/`action` diabaikan dan didokumentasikan).
  - `show($id)`: validasi regex `/^[1-9][0-9]*$/` (`422` jika invalid), memanggil `ActivityLogService::findDetail(SOURCE_AUDIT_LOGS, (int) $id)` (sumber terkunci `audit_logs`, sanitasi R2.1 penuh, `404` jika hilang, `200 ['data' => $detail]` dengan header `private, no-store`). **Tidak membuat mesin sanitasi kedua.**
  - **Perubahan kontrak respons `master.logs.show`:** kini membungkus detail tersanitasi dalam kunci `data` mengikuti kontrak `activities.show` (`GET /activities/audit_logs/{id}`), tanpa `ip_address`/`user_agent`. Pemeriksaan pemanggil menunjukkan hanya `resources/views/master/logs/index.blade.php:23,52,200` yang memanggil `master.logs.*` (kini otomatis dialihkan).

### B1.5 — Konsistensi Penghapusan Pengguna (`UserObserver`)
- **Root Cause:** `UserObserver::deleting()` menghapus berkas avatar dari disk `public` dan mencatat `Activity::log("Menghapus akun pengguna...")` *sebelum* SQL `DELETE FROM users` dieksekusi. Ketika FK `elabel_activity_logs_user_id_foreign` (`ON DELETE RESTRICT`) menolak atau transaksi di-rollback sesudahnya, avatar sudah hilang permanen dan log palsu tetap tersimpan.
- **Perbaikan:**
  - `app/Observers/UserObserver.php`: `deleting()` hanya menyimpan snapshot konteks pelaku & objek pada `$pendingDeletions[spl_object_id($user)]`. Log aktivitas ditulis di `deleted()` (ikut rollback bila transaksi batal sesudahnya). Penghapusan avatar dijadwalkan di `DB::afterCommit()` dalam `try/catch`; kegagalan storage (return `false` atau exception) tidak menggagalkan transaksi pengguna yang sudah commit dan mencatat `Log::warning` terstruktur dengan panduan pemulihan manual berkas yatim.
  - `app/Http/Controllers/Admin/UserController.php`: membungkus `$user->delete()` dalam `DB::transaction()` dan menangkap `QueryException` (`SQLSTATE 23000` / kode `1451` / pesan `foreign key`) agar mengembalikan redirect pesan galat bersih. FK production **tidak diubah**.

---

## 3. Daftar Berkas Berubah (`15` berkas: `+2.506 / -231`)

1. `app/Http/Controllers/Elabel/ElabelDashboardController.php` (`B1.1`)
2. `resources/views/elabel/dashboard.blade.php` (`B1.1`)
3. `app/Console/Commands/ImportElabelDataCommand.php` (`B1.2`)
4. `app/Services/Sipat/SipatService.php` (`B1.3`)
5. `app/Http/Controllers/Sipat/SipatDashboardController.php` (`B1.3`)
6. `app/Services/UnifiedAssetSearchService.php` (`B1.3`)
7. `app/Http/Controllers/LandingPageController.php` (`B1.3`)
8. `resources/views/sipat/dashboard.blade.php` (`B1.3`)
9. `app/Http/Controllers/Admin/AuditLogsController.php` (`B1.4`)
10. `app/Observers/UserObserver.php` (`B1.5`)
11. `app/Http/Controllers/Admin/UserController.php` (`B1.5`)
12. `tests/Feature/Phase1bB1ElabelProtectionTest.php` *(baru)*
13. `tests/Feature/Phase1bB1SipatDashboardSecurityTest.php` *(baru)*
14. `tests/Feature/Phase1bB1LegacyAuditLogsConsolidationTest.php` *(baru)*
15. `tests/Feature/Phase1bB1UserObserverConsistencyTest.php` *(baru)*

---

## 4. Matriks Pengujian Seluruh Peran

| Endpoint | Guest | OPD | KPB | Admin Arsip | Admin | Superadmin |
|---|---|---|---|---|---|---|
| `POST /elabel/dashboard/cleanup-logs` | `302 /login` / `401` JSON | `302 /home` | `302 /home` | `403` | **`403`** (`no-store`) | **`403`** (`no-store`) |
| `DELETE /activities/clear` (1A) | `302 /login` | `302 /home` | `302 /home` | `403` | `302 /home` | **`403`** (`no-store`) |
| `GET /sipat/dashboard` (HTML/AJAX) | `302 /login` | Scoped `opd_id` (unit null → `0` & `[]`) | Scoped `sub_opd_id` (unit null → `0` & `[]`) | `403` (via `RestrictAdminArsip`) | Global tanpa `users`/payload/IP/UA | Global tanpa `users`/payload/IP/UA |
| `GET /master-data/log-aktivitas` | `302 /login` | `302 /home` | `302 /home` | `403` | `302 /home` | `302` → `activities.index?module=sipat` (`no-store`) |
| `GET /master-data/log-aktivitas/{id}` | `401` JSON | `302 /home` | `302 /home` | `403` | `302 /home` | `200` tersanitasi / `422` / `404` (`no-store`) |

---

## 5. Bukti Pengujian Sebelum vs Sesudah Perbaikan

### A. Sebelum Perbaikan (Baseline `6729afc` pada SQLite `:memory:`)
Menjalankan 4 berkas tes B1 terhadap kode baseline `6729afc` menghasilkan **`18 tests, 80 assertions, 12 failures, 4 errors, 1 risky`**:
- `cleanup-logs` mengembalikan `302` (berhasil menghapus log) bukan `403`, dan HTML dashboard masih memuat tombol hapus.
- `sipat.dashboard` tidak memiliki `no-store`, OPD B melihat log aset OPD A saat pelaku berpindah OPD, user unit kosong menerima cache global `999999`, fallback `proses_aset` membocorkan seluruh data lintas OPD, invalidasi KPB gagal (`1 !== 2`), dan `getPortalDashboardStats()` belum ada.
- `AuditLogsController` mengizinkan `admin`, tidak redirect, dan mengembalikan payload mentah.
- `UserObserver` menghapus avatar saat DELETE ditolak FK dan saat rollback setelah `deleted`, serta gagal dengan unhandled `RuntimeException: Disk read-only` ketika storage gagal.

### B. Sesudah Perbaikan (Salinan Terisolasi `/tmp/sipat_1b_b1`)

| Suite Pengujian | SQLite `:memory:` | MySQL `8.0.46` Privat (`--skip-networking`) |
|---|---|---|
| Regresi Tahap 1A (`ActivityLogServiceTest`, `IsolatedDatabaseGuardTest`, `ActivityLogTest`) + B1 (`Phase1bB1*Test` ×4) | **OK — `53` tes, `1.013` asersi, `0` gagal, `0` error** | **OK — `53` tes, `1.010` asersi, `0` gagal, `0` error, `1` skip** *(tes hapus tabel opsional khusus SQLite)* |
| Pemeriksaan sintaks `php -l` (13 berkas PHP) | **LULUS (0 galat)** | — |

### C. Bukti Integritas Data & Isolasi Database
- `IsolatedDatabaseGuard::assertCurrentConnectionSafe()` lulus di seluruh tes SQLite `:memory:` dan MySQL `8.0.46` privat (`@@skip_networking = 1`, `@@socket = /tmp/sipat_1a_mysql/mysqld.sock`, `@@datadir = /tmp/sipat_1a_mysql/data/`, `DATABASE() = sipat_1a_isolated_test`).
- Seluruh record `elabel_activity_logs` berusia 400 hari, 200 hari, dan 5 hari identik 100% sebelum dan sesudah pengujian `cleanup-logs`.
- `Artisan::call('elabel:import-data')` terbukti mengembalikan exit code `1` dengan **`0` query dieksekusi** dan 11 tabel sintetis `elabel_*` tetap utuh 100%.
- Instance MySQL privat telah dimatikan (`mysqladmin shutdown`) dan direktori `/tmp/sipat_1a_mysql` telah dihapus bersih.

---

## 6. Dampak terhadap Modul Lain & Risiko Tersisa

- **Modul terdampak & kompatibilitas:**
  - `HomeController` (`/home`), `UnifiedAssetSearchService::getPortalStats()`, dan `LandingPageController` (`/`): tetap menyajikan agregat kabupaten penuh (bahkan bila dibuka oleh user OPD yang login) tanpa `recentLogs`.
  - `AsetTanahObserver` & `ProsesAsetObserver`: tetap memanggil `invalidateDashboardCache()` tanpa argumen dan kini turut menginvalidasi seluruh cache KPB via epoch version.
- **Risiko tersisa (di luar cakupan B1):**
  - `CheckRole.php:36-44` masih mengembalikan `302 /home` (bukan `403` JSON) untuk role `admin`/`opd`/`kpb` pada permintaan JSON (konsisten dengan Tahap 1A; perlu keputusan terpisah bila ingin diubah).
  - Pembersihan `HomeController` (`/home` & `/erandis/dashboard`) dan `ElabelDashboardController::index()` dari deskripsi log yang belum disanitasi serta label `'Sistem'` belum masuk cakupan B1 ini (dijadwalkan B3).
  - Jika penghapusan avatar gagal setelah commit (`Log::warning`), berkas yatim tetap berada di `storage/app/public/avatars/...` dan harus dibersihkan manual oleh administrator berdasarkan konteks log (`user_id`, `email`, `avatar_path`).
  - Seluruh gap `MISSING`/`DUPLICATE` B3, DDL indeks/proyeksi B2, dan pratinjau retensi B4 belum dikerjakan sesuai mandat.

---

## 7. Prosedur Rollback (Tetap Memblokir Penghapusan)

Jika patch B1 telah diterapkan di production dan kemudian perlu dibatalkan sebagian:
1. **Jangan** mengembalikan `ElabelDashboardController::cleanupActivityLogs()`, `resources/views/elabel/dashboard.blade.php`, `ImportElabelDataCommand.php` (guard awal), maupun `ActivityController::clear()` ke versi lama yang memungkinkan penghapusan log.
2. Kembalikan berkas `B1.3` / `B1.4` / `B1.5` secara selektif dengan `git apply -R` hanya pada berkas terkait.
3. Tidak ada migrasi database atau perubahan struktur tabel dalam patch B1, sehingga tidak diperlukan rollback skema.
4. Untuk cache SIPAT, cukup biarkan kunci `v2` terabaikan atau hapus kunci spesifik `sipat_dashboard_cache_version` (jangan menjalankan `Cache::flush()` global).

---

**Pernyataan Akhir:**
- Kode production `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Patch diterapkan ke workspace production: **TIDAK**
- Database production diakses/disentuh: **TIDAK**
- Migrasi dilakukan: **TIDAK**
- Commit / push / deployment dilakukan: **TIDAK**
- Status Akhir: **`READY FOR DIRECTOR B1 REVIEW`**
