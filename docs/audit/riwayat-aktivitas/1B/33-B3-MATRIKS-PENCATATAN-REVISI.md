# 33 — Matriks Pencatatan Revisi (Tahap 1B Paket B3 R1)

**Tanggal:** 30 Desember 2026  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Acuan:** [29-B3-MATRIKS-PENCATATAN.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/29-B3-MATRIKS-PENCATATAN.md) & [31-AUDIT-DIREKTUR-B3.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/31-AUDIT-DIREKTUR-B3.md)  
*(Dokumen 29 dipertahankan sebagai artefak awal; dokumen ini adalah matriks revisi mutakhir R1.)*

---

## 1. Perbaikan Kepemilikan & Konsistensi Transaksi R1

| Jalur | Pemanggil Aktual | Penanggung Jawab & Mekanisme R1 | Kelas | `module_key` | Status R1 |
|---|---|---|---|---|---|
| **Ubah Role / OPD / KPB Akun** | `UserController::update` → `UserObserver::updated` | `UserController::update` membungkus `$user->update()` di dalam `DB::transaction()`; `UserObserver::updated` memicu `isMandatoryAudit=true` bila `role`, `opd_id`, atau `sub_opd_id` berubah. | **Wajib Audit** | `system` | **Diperbaiki (R1)** |
| **Hapus Akun** | `UserController::destroy` → `UserObserver::deleted` | `DB::transaction()` + `UserDeletionContextStore` + jurnal wajib di transaksi sama + hapus avatar di `DB::afterCommit()`. | **Wajib Audit** | `system` | **Teruji (R1)** |
| **Hapus Berkas Backup** | `BackupController::destroy` | **Fase 1:** catat niat (`backup.delete_requested`, `isMandatoryAudit=true`) dalam `DB::transaction()` *sebelum* hapus disk. **Fase 2:** eksekusi `$disk->delete()` + cek hasil aktual. **Fase 3:** catat hasil (`backup.deleted` atau `backup.delete_failed`). | **Wajib Audit (2-Fase)** | `system` | **Diperbaiki (R1)** |
| **Sync Staging / Restore DB** | `BackupController::syncStaging` / `restore` | Mencatat aktivitas & jurnal wajib `system` (`sync`/`restore`) setelah validasi/eksekusi. *(Pengujian menggunakan simulasi; operasi nyata dilarang pada B3.)* | **Wajib Audit** | `system` | **Diperbaiki (B3)** |
| **Jurnal Wajib B2 Aktif** | `ActivityRecordingService::record` | Jika `isMandatoryAudit=true` dan `activity_b2.enabled=true` tetapi tabel `activity_admin_journals` hilang → **lempar `RuntimeException`** (*fail-closed*). Jika `activity_b2.enabled=false` → tetap kompatibel B1. | **Fail-Closed** | Semua | **Diperbaiki (R1)** |
| **UUID Event vs Proyeksi** | `ActivityRecordingService` → `ActivityProjectionService::projectRecord` | Satu `event_uuid` diteruskan dari `ActivityRecordingService` ke `activity_event_projections` dan `activity_admin_journals`, tetap terpisah dari `correlation_id`. | **Konsisten** | Semua | **Diperbaiki (R1)** |
| **Penggabungan OPD** | `VehicleService::mergeMultipleOpds` *(dibedakan dari `mergeOpds`)* | `VehicleService::mergeMultipleOpds` mencatat ringkasan `merge` via `ActivityRecordingService::recordBatch` (`isMandatoryAudit=true`). `mergeOpds` tetap dibedakan sebagai penggabungan pasangan OPD tunggal pada layanan kendaraan. | **Wajib Audit (Batch)** | `erandis` | **Diklarifikasi (R1)** |
| **Rekonsiliasi NIBAR & OPD** | `EbmdReconciliationController::adjustOpd` & `executeReconciliation` | `recordBatch` dipanggil **di dalam `DB::transaction()` sebelum `DB::commit()`** bersama `IntegrationAuditLog::insert()`. `module_key` dipetakan sesuai kategori: `tanah→sipat`, `bangunan→bangunan`, `vehicle/ebmd_vehicle→erandis`. | **Batch Atomik (`correlation_id`)** | Dinamis sesuai kategori | **Diperbaiki (R1)** |

---

## 2. Jalur Lain & Cakupan Tertunda

- **Auth Events (`AuthActivityListener`):** `Login`, `Logout`, `Failed`, `Lockout`, `PasswordReset` (`isMandatoryAudit=true` pada `PasswordReset`), tanpa password/token.
- **Observer Modul Lain:** `VehicleObserver`, `OpdObserver`, `BangunanObserver`, `PemanfaatanBmdObserver` (semuanya dengan `skipWhenBatchSuppressed: true`).
- **Arsip Dinamis (`DynamicArchiveService::logActivity`):** memakai `ActivityRecordingService` pada `elabel_activity_logs` tanpa `Auth::id() ?: 1`.
- **Jalur Lama yang Belum Dimigrasi:** pemanggil `Activity::logSipat` & `ElabelActivityLog::create` pada `AsetTanahService`, `BpkbArchiveService`, `SipatImportController`, `TargetSertifikatController` tetap kompatibel B1 dan dijadwalkan untuk migrasi bertahap.
- **Ditunda ke B4:** tab UI `Bangunan` & `Sistem`, integrasi read-only `archive_events`, dan kebijakan retensi aktif.
