# 30 — Implementasi dan Pengujian Tahap 1B Paket B3

**Tanggal:** 30 Desember 2026  
**Direktur Proyek:** Codex  
**Orkestrator & Eksekutor:** Neon  
**Mandat Acuan:** [28-MANDAT-NEON-B3.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/28-MANDAT-NEON-B3.md)  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Salinan Terisolasi:** `/tmp/sipat_1b_b3`  
**Status Akhir:** **`READY FOR DIRECTOR B3 REVIEW`**

---

## 1. Identitas Artefak B3

| Artefak | Nilai / Lokasi |
|---|---|
| **Patch B3 Terisolasi** | [b3-isolated.patch](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b3-isolated.patch) *(20 berkas, +2.000 / -300 baris terhadap baseline `09e6b8c`)* |
| **SHA-256 `b3-isolated.patch`** | `a91381a4daab58952ae7d990ad7e27f60c226370677d1c67c4a37fe734312a56` |
| **Verifikasi `git apply --check`** | **LULUS (exit 0)** pada salinan bersih `/tmp/sipat_1b_b3_verify` dari `git archive 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196` |
| **Matriks Pencatatan B3** | [29-B3-MATRIKS-PENCATATAN.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/29-B3-MATRIKS-PENCATATAN.md) |

---

## 2. Arsitektur yang Diimplementasikan

1. **Pemisahan Layanan Baca vs Tulis:**
   - `ActivityLogService` dipertahankan khusus baca-saja (hanya ditambah pemetaan aksi eksplisit baru di `resolveExplicitAction()` dan pendelegasian sanitasi ke `ActivitySanitizer`).
   - `ActivityRecordingService` + DTO `ActivityRecordData` menjadi pusat satu pintu penulisan dengan `module_key` & `action_key` eksplisit, pemotongan aman deskripsi (`<= 255` karakter UTF-8 untuk `STRICT_TRANS_TABLES`), dan pemisahan `event_uuid` vs `correlation_id`.
2. **Sanitasi Terpusat Tunggal (`ActivitySanitizer`):**
   - Diekstrak dari `ActivityLogService` R2.1 sehingga jalur baca dan jalur tulis memakai aturan penyamaran yang 100% identik tanpa mesin sanitasi kedua.
3. **Snapshot Identitas Pelaku Jujur:**
   - `ActivityRecordingService::resolveActorSnapshot()` menangkap `actor_id`, `actor_name`, `actor_role`, `actor_opd_id`, `actor_opd_name`, `actor_opd_source`, `actor_type`. Menghapus bug `Auth::id() ?: 1` pada `DynamicArchiveService`.
4. **Pencegahan Duplikasi (`ActivityBatchContext`):**
   - Operasi massal kendaraan (`VehicleController::sanitizeIdentifiers`, `sanitizeSwappedIdentifiers`, `VehicleService::mergeOpds`, `EbmdReconciliationController`) menekan Observer per baris (`skipWhenBatchSuppressed`) dan mencatat 1 entri ringkasan ber-`correlation_id`.
5. **Konsistensi Transaksi, Rollback, dan Pemulihan:**
   - Penulisan sumber utama berada dalam transaksi bisnis aktif; bukti wajib (`UserObserver::deleted`, `OpdObserver::deleted`, `AuthActivityListener::handlePasswordReset`, `BackupController` delete/sync/restore, `VehicleService::mergeOpds`) menulis ke `activity_admin_journals` di transaksi yang sama bila B2 aktif (rollback jika jurnal gagal).
   - Proyeksi B2 (`activity_event_projections`) dijalankan di `DB::afterCommit()` saat B2 aktif; kegagalan proyeksi tidak membatalkan transaksi bisnis dan dicatat tersanitasi ke kanal `audit_fallback`.
   - Saat B2 non-aktif (bawaan production), penulisan hanya masuk ke 3 tabel sumber lama tanpa gagal.

---

## 3. Matriks Hasil Pengujian Aktual

### 3.1 SQLite `:memory:` (Gabungan 1A + B1 + B2 + B3)
- **Perintah:** `vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result tests/Unit/ActivityLogServiceTest.php tests/Unit/IsolatedDatabaseGuardTest.php tests/Feature/ActivityLogTest.php tests/Feature/Phase1bB1* tests/Feature/Phase1bB2* tests/Feature/Phase1bB3*`
- **Hasil:** **92 tes: 91 lulus, 1 *skipped* (2.728 asersi, 0 gagal, 0 galat).**
- ***Skipped*:** `ActivityAdminJournalTest::test_restricted_mysql_user_can_only_select_and_insert` (khusus MySQL; lulus penuh pada pengujian MySQL di bawah).

### 3.2 MySQL `8.0.46` Privat (`--skip-networking`, `STRICT_TRANS_TABLES`, Migrasi Git Penuh + 4 Langkah B2)

| Suite | Hasil | Asersi | *Skipped* |
|---|---|---|---|
| **1A + B1 (`ACTIVITY_B2_ENABLED=false`)** | **56/57 lulus** (0 gagal, 0 galat) | 1.040 | 1 (`ActivityLogTest.php:657` — uji drop tabel khusus SQLite `:memory:`) |
| **B2 + Direktur + user MySQL terbatas** | **25/25 lulus** (0 gagal, 0 *skipped*) | 1.631 | 0 |
| **B3 (`tests/Feature/Phase1bB3*`)** | **10/10 lulus** (0 gagal, 0 *skipped*) | 60 | 0 |
| **Uji Kolasi `DB_COLLATION=utf8mb4_0900_ai_ci` (`ActivityLogTest`)** | **22/23 lulus** (0 gagal, 0 galat) | 489 | 1 (`ActivityLogTest.php:657`) |

---

## 4. Cara Reproduksi di Salinan Baru

```sh
git archive 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196 | tar -x -C /tmp/sipat_b3_review
cd /tmp/sipat_b3_review
git apply /home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b3-isolated.patch
# Siapkan vendor lokal salinan, .env testing SQLite :memory:, dan jalankan:
vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result \
  tests/Unit/ActivityLogServiceTest.php tests/Unit/IsolatedDatabaseGuardTest.php \
  tests/Feature/ActivityLogTest.php tests/Feature/Phase1bB1* tests/Feature/Phase1bB2* tests/Feature/Phase1bB3*
```

---

## 5. Risiko Tersisa & Cara Menonaktifkan Perubahan

- **Cakupan pemanggil lama:** pemanggil lama pada `AsetTanahService`, `BpkbArchiveService`, `SipatImportController`, dan `TargetSertifikatController` masih memakai `Activity::logSipat` / `ElabelActivityLog::create` sehingga tetap kompatibel penuh dengan pembacaan B1 dan dapat dimigrasikan bertahap tanpa *breaking change*.
- **Cara menonaktifkan cepat saat pemulihan:**
  1. Pastikan `ACTIVITY_B2_ENABLED=false` agar `ActivityRecordingService` tidak memicu penulisan proyeksi/jurnal B2.
  2. Jika diperlukan pengembalian kode terarah, *revert* patch B3 mengembalikan seluruh Observer & controller ke pemanggil `Activity::log` / `Activity::create` tanpa mengubah struktur tabel sumber maupun data historis.
- **Kepatuhan:** tidak ada perubahan kode aktif, database, `.env`, cache, migrasi, commit, push, maupun deployment di `/home/arif/Projek/SIPAT_Terpadu`.
