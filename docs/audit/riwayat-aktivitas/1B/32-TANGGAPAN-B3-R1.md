# 32 — Tanggapan Revisi Terarah Tahap 1B Paket B3 R1

**Tanggal:** 30 Desember 2026  
**Direktur Proyek:** Codex  
**Orkestrator & Eksekutor:** Neon  
**Acuan Audit:** [31-AUDIT-DIREKTUR-B3.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/31-AUDIT-DIREKTUR-B3.md)  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Salinan Terisolasi Baru:** `/tmp/sipat_1b_b3_r1`  
**Status Akhir:** **`READY FOR FINAL DIRECTOR B3 APPROVAL`**

---

## 1. Identitas Artefak Revisi B3 R1

| Artefak | Nilai / Lokasi |
|---|---|
| **Patch Lengkap R1** | [b3-revised-r1.patch](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b3-revised-r1.patch) *(22 berkas, +2.254 / -307 baris terhadap baseline `09e6b8c`)* |
| **SHA-256 `b3-revised-r1.patch`** | `180e6a68cea3605035a28970aed091cf4f892ae50392bcb8df24cdaf66713267` |
| **Verifikasi `git apply --check`** | **LULUS (exit 0)** pada salinan bersih `/tmp/sipat_1b_b3_r1_verify` dari `git archive 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196` |
| **Matriks Pencatatan Revisi** | [33-B3-MATRIKS-PENCATATAN-REVISI.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/33-B3-MATRIKS-PENCATATAN-REVISI.md) |
| **Artefak Awal** | `b3-isolated.patch`, `b3-director-regression.patch`, serta dokumen `28`–`31` **tetap utuh tanpa diubah**. |

---

## 2. Reproduksi Sebelum Perbaikan vs Sesudah Perbaikan

Perintah reproduksi pada salinan baru `/tmp/sipat_1b_b3_r1` setelah menerapkan `b3-isolated.patch` + `b3-director-regression.patch`:

```sh
vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --filter test_director tests/Feature/Phase1bB3/ActivityRecordingCoreTest.php
```

| Kondisi | Hasil Aktual |
|---|---|
| **SEBELUM perbaikan R1 (SQLite `:memory:`)** | `Tests: 4, Assertions: 9, Failures: 4.` (semua 4 tes Direktur gagal persis sesuai Dokumen 31). |
| **SESUDAH perbaikan R1 (SQLite `:memory:`)** | **`OK (4 tests, 12 assertions)`** — 0 gagal. |
| **SESUDAH perbaikan R1 (MySQL `8.0.46` privat)** | Termasuk dalam suite B3 lengkap: **`OK (18 tests, 92 assertions)`** — 0 gagal, 0 *skipped*. |

---

## 3. Rincian 5 Koreksi Teknis

1. **Transaksi Perubahan Hak Akses Pengguna (`UserController::update` & `UserObserver::updated`)**
   - `UserController::update()` kini membungkus `$user->update($validated)` di dalam `DB::transaction()`.
   - `UserObserver::updated()` menandai `isMandatoryAudit: true` untuk perubahan `role`, `opd_id`, maupun `sub_opd_id` (KPB).
   - Teruji pada jalur controller nyata (`UserController::update`): kegagalan `ActivityAdminJournalService::append` membatalkan perubahan role (`OPD` tetap `OPD`), perubahan `opd_id`, dan perubahan `sub_opd_id` tanpa meninggalkan record di `activities`.
2. **Konsistensi Penghapusan Backup & Jurnal (`BackupController::destroy`)**
   - Menggunakan pola 3 fase dengan `correlation_id` yang sama: (1) catat niat wajib audit (`backup.delete_requested`, `isMandatoryAudit=true`) di dalam `DB::transaction()` **sebelum** menyentuh storage, (2) eksekusi `$disk->delete()` + cek nilai kembali/eksepsi, (3) catat hasil akhir (`backup.deleted` atau `backup.delete_failed`).
   - Teruji via simulasi `Storage::fake` dan mock `FilesystemAdapter`: kegagalan jurnal mempertahankan berkas cadangan; kegagalan disk mencatat `backup.delete_failed` secara aman. Operasi backup/restore/sync nyata tidak dijalankan.
3. **Jurnal Wajib *Fail-Closed* (`ActivityRecordingService::record`)**
   - Bila `isMandatoryAudit=true` dan `config('activity_b2.enabled') === true` tetapi tabel `activity_admin_journals` tidak tersedia, layanan melempar `RuntimeException` sehingga transaksi bisnis ikut *rollback*.
   - Bila `config('activity_b2.enabled') === false` (bawaan production), jalur B1 tetap berjalan normal tanpa membutuhkan tabel B2.
4. **Satu Peristiwa Satu UUID Konsisten (`ActivityRecordingService` & `ActivityProjectionService`)**
   - `ActivityProjectionService::projectRecord()` kini menerima `?string $eventUuid` dan menyimpannya pada saat insert awal (serta mempertahankannya pada *upsert* ulang).
   - `ActivityRecordingService` meneruskan `$eventUuid` yang sama ke proyeksi B2 dan metadata jurnal, sementara dua peristiwa sah dengan `correlation_id` sama tetap memiliki `event_uuid` berbeda.
5. **Klasifikasi & Transaksi Rekonsiliasi Lintas Modul (`EbmdReconciliationController` & `VehicleService`)**
   - Menambahkan `resolveActivityModuleForCategory()` (`tanah→sipat`, `bangunan→bangunan`, `vehicle/ebmd_vehicle→erandis`, lainnya→`other`).
   - Memindahkan `ActivityRecordingService::recordBatch()` ke **dalam `DB::transaction()` sebelum `DB::commit()`** pada `adjustOpd()` dan `executeReconciliation()`, menyertakan `correlation_id` pada `summaryPayload` agar tetap terbaca setelah request berakhir.
   - Pada [33-B3-MATRIKS-PENCATATAN-REVISI.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/33-B3-MATRIKS-PENCATATAN-REVISI.md), `mergeMultipleOpds` dibedakan jelas dari `mergeOpds`.

---

## 4. Matriks Pengujian Lengkap (SQLite & MySQL `8.0.46` Privat)

Lingkungan MySQL: `8.0.46-0ubuntu0.22.04.6`, `--skip-networking`, `sql_mode=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Migrasi Git dijalankan penuh diikuti 4 langkah kandidat B2 (`schema_status=complete`).

| Kelompok Uji | SQLite `:memory:` | MySQL `8.0.46` Privat | Penjelasan *Skipped* |
|---|---|---|---|
| `--filter test_director ActivityRecordingCoreTest` | **4/4 lulus** (12 asersi) | Termasuk di B3 | — |
| **1A + B1** (`ActivityLogServiceTest`, `IsolatedDatabaseGuardTest`, `ActivityLogTest`, `Phase1bB1*`) | **57/57** | **56/57 lulus, 1 skipped** (1.040 asersi) | MySQL skip: `ActivityLogTest.php:657` (uji drop tabel khusus SQLite `:memory:`) |
| **`ActivitySearchCollationTest` (eksplisit)** | **1 skipped** (khusus MySQL) | **1/1 lulus** (4 asersi) | SQLite skip: uji kolasi MySQL |
| **B2 + Direktur + user MySQL terbatas** (`Phase1bB2*`) | **24/25 lulus, 1 skipped** | **25/25 lulus** (1.631 asersi) | SQLite skip: `ActivityAdminJournalTest::test_restricted_mysql_user_can_only_select_and_insert` (khusus MySQL) |
| **B3 + Direktur + jalur bisnis R1** (`Phase1bB3*`) | **18/18 lulus** | **18/18 lulus** (92 asersi) | Tidak ada |
| **TOTAL GABUNGAN** | **101 tes: 99 lulus, 2 skipped (2.760 asersi)** | **101 tes: 100 lulus, 1 skipped (2.767 asersi)** | **0 gagal, 0 galat pada kedua mesin** |

---

## 5. Pernyataan Kepatuhan Mutlak

- Kode aplikasi aktif pada `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Database produksi / `.env` / cache global disentuh: **TIDAK**
- `git commit`, `git push`, atau *deployment* dilakukan: **TIDAK**
- Tahap B4 dimulai: **TIDAK**
- Artefak awal (`b3-isolated.patch`, `b3-director-regression.patch`, dokumen `28`–`31`) diubah: **TIDAK**
