# 15 — TANGGAPAN FINAL CORRECTION B1 R1

**Status Akhir:** `READY FOR FINAL DIRECTOR B1 APPROVAL`  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Orkestrator & Eksekutor)  
**Acuan Audit Direktur:** [14-AUDIT-DIREKTUR-B1.md](14-AUDIT-DIREKTUR-B1.md)

---

## 1. Identitas Patch & Artefak

| Item | Nilai |
|---|---|
| Baseline Git HEAD | `6729afcd8b926aea0ea524b12f0b7840583497fa` |
| Salinan kerja terisolasi | `/tmp/sipat_1b_b1` |
| Patch awal Neon (tidak diubah) | `docs/audit/riwayat-aktivitas/1B/b1-isolated.patch` — SHA-256 `2d466845d34e1368c3a46d3bbfe79bd6e3f3ae3201e91915699c2883206751d1` |
| **Patch revisi lengkap R1** | `docs/audit/riwayat-aktivitas/1B/b1-revised-r1.patch` |
| **SHA-256 `b1-revised-r1.patch`** | `3f2e802aac26e142d72ae96b5f87f3c337e05e300fffa9a317a44794ac5809cb` |
| Ukuran diff (`b1-revised-r1.patch`) | `17` berkas, `+2.728 / -231` |
| `git diff --check` (salinan terisolasi) | **LULUS** (0 galat whitespace) |
| `git apply --check` (dry-run production) | **LULUS (`GIT_APPLY_CHECK_R1_OK`)** |

---

## 2. Ringkasan Dua Koreksi Terarah

### Koreksi 1 — B1.3: Invalidasi Cache OPD Induk & Subunit Tak Dikenal
- **Berkas:** `app/Services/Sipat/SipatService.php` (`invalidateDashboardCache`)
- **Akar masalah:** Ketika `invalidateDashboardCache(null, $subOpdId)` dipanggil hanya dengan ID subunit/KPB, cache KPB diperbarui tetapi cache OPD induk (`sipat_dashboard_stats_v2_{epoch}_opd_{parentOpdId}`) tetap hangat.
- **Perbaikan:**
  - Ketika `$subOpdId > 0` dan `$opdId` tidak diberikan, layanan mencari `opd_id` induk yang sah pada tabel `sub_opds` (terlindung `Schema::hasTable('sub_opds')`).
  - Bila `parentOpdId > 0` ditemukan, kunci legacy & v2 `opd_{parentOpdId}` ikut dilupakan bersama kunci `kpb_{subOpdId}`, `global`, dan `portal`.
  - Bila subunit tidak dikenal / induk tidak dapat ditentukan, layanan menaikkan `sipat_dashboard_cache_version` (`$version + 1`) sehingga seluruh cakupan SIPAT (OPD, KPB, global, portal) terbarui tanpa memanggil `Cache::flush()`. Cache di luar SIPAT tetap utuh.
- **Tes permanen tambahan:** `Phase1bB1SipatDashboardSecurityTest::test_cache_invalidation_handles_unknown_sub_opd_safely_without_touching_unrelated_cache()` + perluasan asersi `parent OPD` dari patch Direktur.

### Koreksi 2 — B1.5: Penyimpanan Snapshot Pelaku via `WeakMap` Scoped Service
- **Berkas baru:** `app/Services/UserDeletionContextStore.php`
- **Berkas diubah:** `app/Providers/AppServiceProvider.php`, `app/Observers/UserObserver.php`
- **Akar masalah:** `UserObserver` sebelumnya menyimpan snapshot dalam properti instance `$pendingDeletions`. Registrasi observer berbasis kelas di `AppServiceProvider` memungkinkan Laravel `Dispatcher` membuat instance `UserObserver` berbeda antara event `deleting` dan `deleted`, sehingga konteks pelaku awal dapat hilang dan jatuh ke `auth()` saat `deleted`.
- **Perbaikan:**
  - Menambahkan `App\Services\UserDeletionContextStore` berbasiskan `WeakMap<User, array>` yang didaftarkan sebagai `scoped` di `AppServiceProvider::register()`. Tidak menempelkan atribut pada model (aman dari save/serialisasi) dan tidak memakai daftar statis berbasis `spl_object_id`.
  - `UserObserver::deleting()` memanggil `$this->deletionContexts->put($user, ...)` (menimpa konteks lama bila terjadi percobaan ulang pada instance yang sama). Tidak menghapus avatar dan tidak menulis log di `deleting()`.
  - `UserObserver::deleted()` memanggil `$this->deletionContexts->pull($user)` (langsung menghapus entri agar tidak pernah terpakai ulang), menjaga kasus *self-delete* (`actor_id === user_id → null`), mencatat tepat satu log `activities` dalam transaksi aktif (ikut rollback bila gagal sesudahnya), dan menghapus avatar hanya di `DB::afterCommit()` dengan `try/catch` + `Log::warning` pemulihan.
- **Tes permanen tambahan:** Kedua tes dari `b1-director-regression.patch` (`test_director_deleting_context`, `test_director_delete_controller_success`) + `test_retry_after_fk_rejection_and_rollback_does_not_reuse_stale_actor_context()` (menguji percobaan ulang setelah FK reject pada instance sama dan setelah rollback pada instance segar + memastikan entri `WeakMap` sudah ter-`pull`).

---

## 3. Bukti Sebelum vs Sesudah Perbaikan

### A. Sebelum Perbaikan (Setelah Menerapkan `b1-director-regression.patch` pada `b1-isolated.patch`)
Perintah pada SQLite `:memory:` (`Phase1bB1SipatDashboardSecurityTest` + `Phase1bB1UserObserverConsistencyTest`):
- Hasil: **`13 tests, 278 assertions, 2 failures`**
  1. `Phase1bB1SipatDashboardSecurityTest::test_cache_invalidation_covers_kpb_without_flushing_unrelated_keys` → **`parent OPD`: `Failed asserting that 2 is identical to 3.`**
  2. `Phase1bB1UserObserverConsistencyTest::test_director_deleting_context` → **`Failed asserting that 2 is identical to 1.`**
  3. `test_director_delete_controller_success` → LULUS.

### B. Sesudah Perbaikan (Revisi R1)

| Lingkungan | Suite | Hasil |
|---|---|---|
| Pemeriksaan sintaks `php -l` (6 berkas PHP R1) | `UserDeletionContextStore`, `AppServiceProvider`, `UserObserver`, `SipatService`, 2 berkas tes | **LULUS (0 galat)** |
| **SQLite `:memory:`** (`APP_ENV=testing`, `DB_URL=`, `cache/session=array`, `queue=sync`, `PRAGMA foreign_keys = ON` pada tes Observer) | 3 berkas Tahap 1A + 4 berkas B1 + regresi Direktur + 2 tes tambahan | **OK — `57` tes, `1.043` asersi, `0` gagal, `0` error** |
| **MySQL `8.0.46` privat** (`--skip-networking`, `/tmp/sipat_1a_mysql/mysqld.sock`, DB `sipat_1a_isolated_test`, FK nyata `ON DELETE RESTRICT`, `IsolatedDatabaseGuard`) | 3 berkas Tahap 1A + 4 berkas B1 + regresi Direktur + 2 tes tambahan | **OK — `57` tes, `1.040` asersi, `0` gagal, `0` error, `1` skip** *(tes hapus tabel opsional khusus SQLite)* |

Instance MySQL privat telah dimatikan (`mysqladmin shutdown`) dan direktori `/tmp/sipat_1a_mysql` telah dibersihkan.

---

## 4. Daftar Lengkap Berkas pada `b1-revised-r1.patch` (`17` berkas)

1. `app/Console/Commands/ImportElabelDataCommand.php`
2. `app/Http/Controllers/Admin/AuditLogsController.php`
3. `app/Http/Controllers/Admin/UserController.php`
4. `app/Http/Controllers/Elabel/ElabelDashboardController.php`
5. `app/Http/Controllers/LandingPageController.php`
6. `app/Http/Controllers/Sipat/SipatDashboardController.php`
7. `app/Observers/UserObserver.php` *(diperbarui R1)*
8. `app/Providers/AppServiceProvider.php` *(diperbarui R1)*
9. `app/Services/Sipat/SipatService.php` *(diperbarui R1)*
10. `app/Services/UnifiedAssetSearchService.php`
11. `app/Services/UserDeletionContextStore.php` *(baru R1)*
12. `resources/views/elabel/dashboard.blade.php`
13. `resources/views/sipat/dashboard.blade.php`
14. `tests/Feature/Phase1bB1ElabelProtectionTest.php`
15. `tests/Feature/Phase1bB1LegacyAuditLogsConsolidationTest.php`
16. `tests/Feature/Phase1bB1SipatDashboardSecurityTest.php` *(diperbarui R1)*
17. `tests/Feature/Phase1bB1UserObserverConsistencyTest.php` *(diperbarui R1)*

---

## 5. Pernyataan Kepatuhan Batasan

- Patch awal `b1-isolated.patch` diubah: **TIDAK** (SHA-256 tetap `2d466845d34e1368c3a46d3bbfe79bd6e3f3ae3201e91915699c2883206751d1`)
- Dokumen audit Direktur `14-AUDIT-DIREKTUR-B1.md` / `b1-director-regression.patch` diubah: **TIDAK**
- Kode production `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Database production diakses/disentuh: **TIDAK**
- Migrasi / commit / push / deployment / B2 dilakukan: **TIDAK**

**Status Akhir:** `READY FOR FINAL DIRECTOR B1 APPROVAL`
