# 35 — Tanggapan Finalisasi Tahap 1B Paket B3 R2

**Tanggal:** 30 Desember 2026  
**Direktur Proyek:** Codex  
**Orkestrator & Eksekutor:** Neon  
**Acuan Audit:** [34-AUDIT-DIREKTUR-B3-R1.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/34-AUDIT-DIREKTUR-B3-R1.md)  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Salinan Terisolasi Baru:** `/tmp/sipat_1b_b3_r2`  
**Status Akhir:** **`READY FOR FINAL B3 APPROVAL`**

---

## 1. Identitas Artefak Revisi B3 R2

| Artefak | Nilai / Lokasi |
|---|---|
| **Patch Lengkap R2** | [b3-revised-r2.patch](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b3-revised-r2.patch) *(24 berkas, +2.747 / -319 baris terhadap baseline `09e6b8c`)* |
| **SHA-256 `b3-revised-r2.patch`** | `ea7729469c18379747fc1e7621e12a0ae393beec3c877bad04592eae5933617b` |
| **Verifikasi `git apply --check`** | **LULUS (exit 0)** pada salinan bersih `/tmp/sipat_1b_b3_r2_verify` dari `git archive 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196` |
| **Matriks Pencatatan Revisi** | [36-B3-MATRIKS-PENCATATAN-REVISI-R2.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/36-B3-MATRIKS-PENCATATAN-REVISI-R2.md) |
| **Artefak Awal** | `b3-isolated.patch`, `b3-revised-r1.patch`, patch regresi Direktur, serta dokumen `28`–`34` **tetap utuh tanpa diubah**. |

---

## 2. Reproduksi Sebelum Perbaikan vs Sesudah Perbaikan

Perintah reproduksi pada salinan baru `/tmp/sipat_1b_b3_r2` setelah menerapkan `b3-revised-r1.patch` + `b3-r1-director-regression.patch`:

```sh
vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --filter test_director_r1 tests/Feature/Phase1bB3/AuthAndBulkReconciliationRecordingTest.php
```

| Kondisi | Hasil Aktual |
|---|---|
| **SEBELUM perbaikan R2 (SQLite `:memory:`)** | `Tests: 2, Assertions: 2, Failures: 2.` (`test_director_r1_failed_login_does_not_identify_target_as_actor` gagal `1 is null`; `test_director_r1_repeated_delivery_of_one_reconciliation_summary` gagal `2 is identical to 1`). |
| **SESUDAH perbaikan R2 (SQLite `:memory:`)** | **`OK (2 tests, 2 assertions)`** — 0 gagal. |
| **SESUDAH perbaikan R2 (MySQL `8.0.46` privat)** | Termasuk dalam suite B3 lengkap: **`OK (23 tests, 113 assertions)`** — 0 gagal, 0 *skipped*. |

---

## 3. Rincian 3 Koreksi Terarah

1. **Identitas Pelaku Saat Login Gagal (`AuthActivityListener::handleFailed`)**
   - Pelaku ditetapkan tidak dikenal (`actor_id = NULL`, `actor_name = NULL`, `actor_type = 'unknown'`) sehingga `activities.user_id` dan `activity_event_projections.actor_id` bernilai `NULL` pada kejadian `Failed`.
   - Referensi akun yang dituju (`target_user_id`, `target_email`) disimpan terpisah pada metadata tanpa kredensial/password.
   - `Login` yang berhasil tetap menangkap identitas lengkap pengguna terverifikasi di sumber dan proyeksi B2.
2. **Pencegahan Duplikasi Saat Operasi Logis Diulang (`ActivityRecordingService` + `ActivityRecordData`)**
   - Menambahkan `$idempotencyKey` pada `ActivityRecordData` dan pembuatan kunci operasi logis otomatis di `recordBatch()` (`batch:{module}:{action}:{correlation_id}`).
   - Menyediakan **2 lapis pengaman**:
     - *Dengan tabel kandidat* `database/migrations_candidates/phase1b_b3/2026_12_30_000005_create_activity_idempotency_keys_table.php` (`UNIQUE(idempotency_key)` atomik di tingkat database).
     - *Tanpa skema tambahan (kompatibel B1 & `activity_b2.enabled=false`)*: `findExistingIdempotentRecord()` mendeteksi entri batch ber-`idempotency_key` sama pada `activities.new_data` sehingga pengiriman ulang lintas request tetap menghasilkan 1 entri.
   - Dua peristiwa bisnis sah dengan `correlation_id` yang sama tetap memiliki `event_uuid` berbeda dan keduanya tercatat.
3. **Konsistensi Audit `syncDb`, `syncDbStream`, `restoreSql`, dan `RunSyncDbBg`**
   - `BackupController::syncDb`, `BackupController::syncDbStream`, dan `BackupController::restoreSql` kini mencatat permintaan wajib audit (`database.sync_requested` / `database.restore_requested`, `isMandatoryAudit=true`) beserta identitas pemohon dan `correlation_id` di dalam `DB::transaction()` **sebelum** efek eksternal dijalankan (membatalkan operasi jika jurnal wajib gagal).
   - `RunSyncDbBg` mengganti `Activity::log` dengan `ActivityRecordingService` (`--correlation-id`, `--actor-id`) dan mencatat hasil akhir (`database.sync_completed` / `database.sync_failed`), dengan fallback tersanitasi ke `audit_fallback` jika pencatatan hasil terputus.
   - Seluruh pengujian backup/sync/restore dijalankan dengan **simulasi** (`Storage::fake` + subclass `dispatchBackgroundSyncCommand` / `executeRestoreCommand`), tanpa menjalankan sinkronisasi atau restore nyata.

---

## 4. Matriks Pengujian Lengkap (SQLite & MySQL `8.0.46` Privat)

Lingkungan MySQL: `8.0.46-0ubuntu0.22.04.6`, `--skip-networking`, `sql_mode=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Migrasi Git penuh dijalankan lalu 4 langkah kandidat B2 dipasang (`schema_status=complete`).

| Kelompok Uji | SQLite `:memory:` | MySQL `8.0.46` Privat | Penjelasan *Skipped* |
|---|---|---|---|
| `--filter test_director_r1` | **2/2 lulus** (2 asersi) | Termasuk di B3 | — |
| **1A + B1** (`ActivityLogServiceTest`, `IsolatedDatabaseGuardTest`, `ActivityLogTest`, `Phase1bB1*`) | **57/57** | **56/57 lulus, 1 skipped** (1.040 asersi) | MySQL skip: `ActivityLogTest.php:657` (uji drop tabel khusus SQLite `:memory:`) |
| **`ActivitySearchCollationTest`** | **1 skipped** (khusus MySQL) | **1/1 lulus** (4 asersi) | SQLite skip: uji kolasi MySQL |
| **B2 + Direktur + user MySQL terbatas** (`Phase1bB2*`) | **24/25 lulus, 1 skipped** | **25/25 lulus** (1.631 asersi) | SQLite skip: `ActivityAdminJournalTest::test_restricted_mysql_user_can_only_select_and_insert` (khusus MySQL) |
| **B3 + Direktur R1/R2 + jalur bisnis** (`Phase1bB3*`) | **23/23 lulus** | **23/23 lulus** (113 asersi) | Tidak ada |
| **TOTAL GABUNGAN** | **106 tes: 104 lulus, 2 skipped (2.781 asersi)** | **106 tes: 105 lulus, 1 skipped (2.788 asersi)** | **0 gagal, 0 galat pada kedua mesin** |

---

## 5. Pernyataan Kepatuhan Mutlak

- Kode aplikasi aktif pada `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Database produksi / `.env` / cache global disentuh: **TIDAK**
- `git commit`, `git push`, atau *deployment* dilakukan: **TIDAK**
- Operasi backup, sync, atau restore nyata dijalankan: **TIDAK**
- Tahap B4 dimulai: **TIDAK**
- Artefak awal (`b3-isolated.patch`, `b3-revised-r1.patch`, dokumen `28`–`34`) diubah: **TIDAK**
