# 29 — Matriks Pencatatan Terstandar (Tahap 1B Paket B3)

**Tanggal:** 30 Desember 2026  
**Baseline Git:** `09e6b8c8c855b179b0ccb92b639d4f8b8edd1196`  
**Acuan:** [02-MATRIKS-KELENGKAPAN-AKTIVITAS.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/02-MATRIKS-KELENGKAPAN-AKTIVITAS.md), [08-RANCANGAN-STANDARDISASI-LOGGING.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/08-RANCANGAN-STANDARDISASI-LOGGING.md), [12-KEPUTUSAN-DIREKTUR-PAKET-A.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/12-KEPUTUSAN-DIREKTUR-PAKET-A.md), [28-MANDAT-NEON-B3.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/28-MANDAT-NEON-B3.md)

---

## 1. Prinsip Penanggung Jawab Tunggal (*Single Owner*)

1. **Satu pintu penulisan:** seluruh jalur terstandar B3 menulis melalui `ActivityRecordingService::record()` / `recordBatch()` dengan DTO `ActivityRecordData` (mewajibkan `module_key`, `action_key`, `description` eksplisit).
2. **Pemisahan kelas kejadian:**
   - **Wajib Audit (`isMandatoryAudit = true`):** ditulis ke tabel sumber DAN `activity_admin_journals` (bila B2 aktif & tabel tersedia) **di dalam transaksi bisnis yang sama** (*fail-closed*).
   - **Rutin (`isMandatoryAudit = false`):** ditulis ke tabel sumber dalam transaksi bisnis; proyeksi B2 bersifat turunan di `DB::afterCommit()` dengan pemulihan tersanitasi ke `audit_fallback`.
   - **Batch / Massal:** loop mutasi dibungkus `ActivityBatchContext::suppress()` sehingga Observer tidak menggandakan log per baris, lalu menulis 1 entri ringkasan ber-`correlation_id`.

---

## 2. Matriks Jalur Terstandar & Status Implementasi B3

| Modul / Area | Aksi Bisnis | Penanggung Jawab Tunggal | Kelas | `module_key` | `action_key` | Status B3 |
|---|---|---|---|---|---|---|
| **Sistem / Akun** | Buat akun (`UserObserver::created`) | `UserObserver` → `ActivityRecordingService` | Rutin | `system` | `create` | **Diterapkan (B3)** |
| **Sistem / Akun** | Ubah profil/role/OPD (`UserObserver::updated`) | `UserObserver` → `ActivityRecordingService` | Wajib Audit bila `role`/`opd_id` berubah | `system` | `update` | **Diterapkan (B3)** |
| **Sistem / Akun** | Hapus akun (`UserObserver::deleted`) | `UserObserver` (`UserDeletionContextStore`) → `ActivityRecordingService` | **Wajib Audit** | `system` | `delete` | **Diterapkan (B3)** |
| **Sistem / Auth** | Login, Logout, Gagal Login, Lockout | `AuthActivityListener` → `ActivityRecordingService` | Rutin *(tanpa password)* | `system` | `login`/`logout`/`login_failed`/`lockout` | **Diterapkan (B3)** |
| **Sistem / Auth** | Reset Password (`PasswordReset`) | `AuthActivityListener` → `ActivityRecordingService` | **Wajib Audit** *(tanpa password/token)* | `system` | `password_reset` | **Diterapkan (B3)** |
| **Sistem / OPD** | Buat/ubah/hapus OPD (`OpdObserver`) | `OpdObserver` → `ActivityRecordingService` | Wajib Audit pada `deleted` | `system` | `create`/`update`/`delete` | **Diterapkan (B3)** |
| **Sistem / Backup** | Unduh backup | `BackupController::download` → `ActivityRecordingService` | Rutin | `system` | `download` | **Diterapkan (B3)** |
| **Sistem / Backup** | Hapus backup, Sync staging, Restore DB | `BackupController` → `ActivityRecordingService` | **Wajib Audit** | `system` | `delete`/`sync`/`restore` | **Diterapkan (B3)** |
| **E-RANDIS** | Tambah/ubah/hapus kendaraan tunggal | `VehicleObserver` → `ActivityRecordingService` (`skipWhenBatchSuppressed`) | Rutin | `erandis` | `create`/`update`/`delete` | **Diterapkan (B3)** |
| **E-RANDIS** | Pembersihan massal rangka/mesin & tukar posisi | `VehicleController` (`ActivityBatchContext::suppress`) → `recordBatch` | Batch | `erandis` | `bulk_update` | **Diterapkan (B3)** |
| **E-RANDIS** | Penggabungan OPD (`VehicleService::mergeOpds`) | `VehicleService` → `recordBatch` | **Wajib Audit** | `erandis` | `merge` | **Diterapkan (B3)** |
| **E-RANDIS / Rekonsiliasi** | Penyesuaian OPD & rekonsiliasi NIBAR | `EbmdReconciliationController` → `recordBatch` | Batch (`correlation_id`) | `erandis` | `reconcile` | **Diterapkan (B3)** |
| **Bangunan KIB C** | Tambah/ubah/hapus bangunan | `BangunanObserver` → `ActivityRecordingService` | Rutin | `bangunan` | `create`/`update`/`delete` | **Diterapkan (B3)** |
| **Pemanfaatan BMD** | Tambah/ubah/hapus pemanfaatan | `PemanfaatanBmdObserver` → `ActivityRecordingService` | Rutin | `pemanfaatan` | `create`/`update`/`delete` | **Diterapkan (B3)** |
| **eLABEL / Arsip Dinamis** | Aktivitas Arsip Bidang Dinamis (`logActivity`) | `DynamicArchiveService` → `ActivityRecordingService` (`elabel_activity_logs`) | Rutin *(hapus `Auth::id() ?: 1`)* | `elabel` | eksplisit | **Diterapkan (B3)** |
| **SIPAT / eLABEL BPKB** | Pemanggil lama `Activity::logSipat` & `ElabelActivityLog::create` (`AsetTanahService`, `BpkbArchiveService`, `SipatImportController`, `TargetSertifikatController`) | Tetap kompatibel pada 3 sumber lama melalui `Activity::log` / `ElabelActivityLog` | Rutin / Batch | `sipat`/`elabel` | eksisting | **Belum dimigrasi (kompatibel B1, target lanjutan B3/B4)** |

---

## 3. Dokumentasi Cakupan Khusus (Bangunan, Sistem, dan `archive_events`)

1. **Bangunan KIB C (`bangunan`):** pencatatan melalui `BangunanObserver` kini memakai `ActivityRecordingService` dengan `module_key = 'bangunan'` dan `subject_id`. Penambahan tab UI khusus `Bangunan` pada `/activities` **tetap ditunda** sesuai Mandat 28 §5.
2. **Sistem (`system`):** `UserObserver`, `OpdObserver`, `AuthActivityListener`, dan `BackupController` kini mencatat dengan `module_key = 'system'`. Pada tampilan UI `/activities` B1 saat ini, `module_key = 'system'` tetap terkelompok aman di kategori `Lainnya` sampai persetujuan perubahan UI di B4.
3. **Arsip Bidang Dinamis (`archive_events`):** tabel `archive_events` memiliki skema terpisah dengan kebijakan JRA unit arsip sendiri. Sesuai Mandat 28 §5 & Keputusan 12, `archive_events` **tidak** digabung ke tabel `activities`, **tidak** ditampilkan lintas unit secara otomatis, dan perluasan akses arsip ditunda ke B4.
