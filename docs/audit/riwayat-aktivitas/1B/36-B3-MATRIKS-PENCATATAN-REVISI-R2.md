# 36 — Matriks Pencatatan Revisi R2 (Tahap 1B Paket B3 Final)

**Tanggal:** 30 Desember 2026  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Acuan:** [33-B3-MATRIKS-PENCATATAN-REVISI.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/33-B3-MATRIKS-PENCATATAN-REVISI.md) & [34-AUDIT-DIREKTUR-B3-R1.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/34-AUDIT-DIREKTUR-B3-R1.md)  
*(Dokumen 29 dan 33 dipertahankan sebagai bukti historis; dokumen ini memperbarui matriks sesuai perbaikan R2.)*

---

## 1. Pembaruan Jalur R2

| Jalur | Pemanggil Aktual | Mekanisme Terstandar R2 | Kelas | `module_key` | Status R2 |
|---|---|---|---|---|---|
| **Login Gagal (`Failed`)** | `AuthActivityListener::handleFailed` | Pelaku ditetapkan **tidak dikenal** (`user_id = NULL`, `actor_id = NULL`, `actor_type = 'unknown'`). Referensi akun target (`target_user_id`, `target_email`) disimpan terpisah di metadata tanpa kredensial. `Login` berhasil tetap mencatat identitas pengguna terverifikasi. | Rutin | `system` | **Diperbaiki & Teruji (R2)** |
| **Idempotensi Ringkasan Batch** | `ActivityRecordingService::recordBatch` (`EbmdReconciliationController`, `VehicleController`, `VehicleService`) | Kunci operasi logis `batch:{module}:{action}:{correlation_id}` (atau `idempotencyKey` eksplisit) mencegah duplikasi lintas request/retry. Mendukung tabel kandidat `activity_idempotency_keys` (`database/migrations_candidates/phase1b_b3/`) maupun fallback kompatibel B1 di `activities.new_data` saat tabel kandidat belum dipasang. Dua peristiwa sah dengan `correlation_id` sama tetap tercatat terpisah. | Batch / Idempotent | Dinamis | **Diperbaiki & Teruji (R2)** |
| **Sinkronisasi Background (`syncDb` → `app:sync-db-bg`)** | `BackupController::syncDb` & `RunSyncDbBg` | `BackupController::syncDb` mencatat niat wajib (`database.sync_requested`, `isMandatoryAudit=true`) **sebelum** memicu proses background (membatalkan jika jurnal gagal) serta meneruskan `--correlation-id` dan `--actor-id`. `RunSyncDbBg` mengganti `Activity::log` dengan `ActivityRecordingService` untuk mencatat `database.sync_completed` / `database.sync_failed` (plus `audit_fallback` jika audit hasil gagal). *(Di simulasi.)* | **Wajib Audit (2-Fase)** | `system` | **Diperbaiki & Teruji Simulasi (R2)** |
| **Sinkronisasi Stream (`syncDbStream`)** | `BackupController::syncDbStream` | Mencatat niat wajib (`database.sync_requested`) **sebelum** eksekusi `SHOW TABLES`/`mysqldump`, lalu mencatat hasil (`database.sync_completed` / `database.sync_failed`) dengan `correlation_id` sama (plus `audit_fallback` jika audit hasil terputus). | **Wajib Audit (2-Fase)** | `system` | **Diperbaiki (R2)** |
| **Restore Database (`restoreSql`)** | `BackupController::restoreSql` | Mencatat niat wajib (`database.restore_requested`) **sebelum** `executeRestoreCommand()`, lalu mencatat hasil (`database.restore_completed` / `database.restore_failed`) dengan `correlation_id` sama. Jika pencatatan hasil gagal pasca-restore, fallback ke `audit_fallback` & beri peringatan UI. *(Di simulasi tanpa restore nyata.)* | **Wajib Audit (2-Fase)** | `system` | **Diperbaiki & Teruji Simulasi (R2)** |

---

## 2. Jalur Lain yang Tetap Berlaku

Seluruh jalur pada [33-B3-MATRIKS-PENCATATAN-REVISI.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/33-B3-MATRIKS-PENCATATAN-REVISI.md) (`UserController::update/destroy`, `BackupController::destroy/download`, `EbmdReconciliationController::adjustOpd/executeReconciliation`, `VehicleObserver`, `OpdObserver`, `BangunanObserver`, `PemanfaatanBmdObserver`, `DynamicArchiveService`, dan `mergeMultipleOpds` vs `mergeOpds`) tetap berlaku tanpa perubahan regresi.
