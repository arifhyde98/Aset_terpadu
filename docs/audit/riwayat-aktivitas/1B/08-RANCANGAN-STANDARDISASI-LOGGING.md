# 08 — RANCANGAN STANDARDISASI LOGGING

**Tahap:** 1B Paket A (Section 7 SPK)  
**Tanggal:** 30 Desember 2026  
**Status:** Rancangan arsitektur menggunakan kapabilitas Laravel 12 existing (**tanpa menginstal Spatie Laravel Activitylog** dan **tanpa mengubah `ActivityLogService`** di Paket A).

---

## 1. Pemisahan Tegas Layanan Baca vs Tulis

| Layanan | Tanggung Jawab | Status |
|---|---|---|
| **`ActivityLogService`** (`app/Services/ActivityLogService.php`) | **Baca-saja**: pagination, filter tab, pencarian konsisten, pengambilan detail tersanitasi, normalisasi tampilan. | Eksisting — **TIDAK diubah di Paket A** |
| **`ActivityRecordingService`** *(baru di Paket B)* | **Satu pintu penulisan**: validasi skema event, sanitasi write-time terpusat, pengambilan snapshot identitas historis (1B.1), pembuatan `event_uuid` & `correlation_id`, penyimpanan ke tabel sumber + proyeksi `activity_event_projections`, serta manajemen `audit_fallback`. | Usulan Paket B3 |
| **`ActivityAdminJournalService`** *(baru di Paket B)* | **Append-only** khusus tata kelola retensi, hold, persetujuan, dan blokir penghapusan (`activity_admin_journals`). | Usulan Paket B2 |
| **`ActivitySanitizer`** *(ekstraksi utilitas bersama)* | Menyatukan daftar nama sensitif (`SENSITIVE_SUBSTRINGS` + `SENSITIVE_SEGMENTS` + tambahan PII opsional `nik`/`npwp`/`npwp_nik` untuk ekspor) agar aturan `ActivityLogService`, `ActivityRecordingService`, dan `ArchiveEventLogger` identik 100%. | Usulan Paket B3 |

---

## 2. Arsitektur Komponen Berbasis Laravel 12 Existing

```text
Controller / Service / Command / Job / Auth Listener
        │
        ▼ (DTO ActivityRecordData)
ActivityRecordingService
  ├─ 1. Cek ActivityBatchContext (cegah DUPLICATE Observer)
  ├─ 2. Tangkap snapshot pelaku (actor_id, name, role, opd_id, opd_name, actor_type)
  │     (dilarang fallback Auth::id() ?: 1)
  ├─ 3. Sanitasi write-time via ActivitySanitizer (description <= 255/500, old_data, new_data)
  ├─ 4. Pastikan event_uuid & correlation_id
  ├─ 5. Daftarkan eksekusi ke DB::afterCommit() untuk log bisnis rutin
  │     (atau dalam transaksi fail-closed khusus jurnal administratif)
  └─ 6. Tulis ke tabel sumber + activity_event_projections
        └─ Jika gagal (log bisnis): tulis ke kanal Log::channel('audit_fallback')
```

### Evaluasi Masing-Masing Pola Laravel
1. **`ActivityRecordingService` + DTO `ActivityRecordData`:**
   - Menjamin seluruh pemanggil wajib menyebutkan `module_key` eksplisit (menghapus default berbahaya `'erandis'` di `Activity::log()`), `action_key`, `subject_type`, `subject_id`, `description`, `old_data`, `new_data`.
   - Memotong `description` secara aman sesuai batas kolom (`VARCHAR(255)` di `activities`) agar tidak gagal pada `strict=true` MySQL.
2. **Eloquent Observer + Trait `HasAuditableDiff` (`app/Traits/` — baru):**
   - Menyeragamkan ekstraksi diff (`created`, `updated`, `deleted`), otomatis mengabaikan `updated_at` & `remember_token`, dan **selalu menyertakan `subject_id` (PK)** termasuk pada event `updated`.
   - Digunakan untuk `Vehicle`, `EbmdVehicle`, `KendaraanPinjamPakai`, `Opd`, `User`, `Bangunan`, `PemanfaatanBmd`, `PemanfaatanMitra`.
3. **Domain Events & Listeners (`app/Events/`, `app/Listeners/` — baru):**
   - **Auth Events bawaan Laravel:** daftarkan listener untuk `Login`, `Logout`, `Failed`, `Lockout`, dan `PasswordReset` (mencatat IP, email/ID, tanpa password/token!).
   - **Domain Events lintas modul:** `OpdMerged`, `NibarReconciled`, `CrossModuleAssetSynced` (menghubungkan satu `correlation_id` di SIPAT, E-RANDIS, dan eLABEL).
4. **Pencegahan Pencatatan Ganda (`ActivityBatchContext` + `withoutEvents()`):**
   - Pada operasi massal (`sanitizeIdentifiers`, `fixSwappedIdentifiers`, `mergeVehicles`, `mergeMultipleOpds`, `convertOpdsToSubOpd`, `EbmdReconciliationController`, `BangunanImportService`, `SipatImportController`), bungkus mutasi loop di dalam `ActivityBatchContext::suppress(fn () => ...)` atau `withoutEvents()`, lalu tulis **1 entri batch terstruktur** yang memuat `correlation_id`, jumlah baris, dan daftar ID/NIBAR terdampak (atau ringkasan terukur bila terlalu besar).
5. **Transaksi & `DB::afterCommit()`:**
   - **Log bisnis rutin** dijalankan via `DB::afterCommit()` (atau pada event `deleted()`, bukan `deleting()`). Menutup bug `UserObserver::deleting()` yang menulis log palsu saat `DELETE FROM users` ditolak `ON DELETE RESTRICT`.
   - **Jurnal administratif (`activity_admin_journals`)** tetap ditulis di dalam transaksi agar kegagalan jurnal membatalkan operasi tata kelola (*fail-closed*).
6. **Penanganan Kegagalan Penulisan Log:**
   - Tambahkan kanal `audit_fallback` (`daily`, `storage/logs/audit-fallback.log`, `days=90`) pada `config/logging.php`.
   - Jika penulisan log bisnis gagal setelah commit, transaksi bisnis **tidak** dibatalkan; error + payload tersanitasi ditulis ke `audit_fallback` dengan level `critical` untuk rekonsiliasi.
   - Jika penulisan **jurnal administratif** gagal, transaksi wajib **rollback** (*fail-closed*).

---

## 3. Standardisasi Taksonomi Modul & Aksi

| `module_key` | Label UI | Cakupan |
|---|---|---|
| `erandis` | E-RANDIS | `Vehicle`, `EbmdVehicle`, `KendaraanPinjamPakai`, `VehicleType`, impor/rekon/sanitasi E-RANDIS |
| `sipat` | SIPAT | `AsetTanah`, `ProsesAset`, `PengamananFisik`, dokumen, `SuratSkpt`, `TargetSertifikat`, `TanahTakTercatat`, impor/GIS/command `sipat:*` |
| `elabel` | eLABEL | BPKB, Sertifikat, Surat Penyerahan, Box, Loan, OCR, Dynamic Archive (+ evaluasi integrasi read-only `archive_events`) |
| `pemanfaatan` | Pemanfaatan BMD | Kontrak, Objek, Mitra, Tahapan, Dokumen, Pembayaran/Setoran RKUD, Scheduler penerus |
| `bangunan` | Bangunan KIB C | `Bangunan`, AI Smart Import, truncate *(memisahkan dari tab `Lainnya`)* |
| `system` | Sistem & Master | Auth (`login`/`logout`/`failed`/`password_reset`), User, Profil, Role, Setting, AI Setting, Backup/Sync/Restore, Kop, Master OPD/Sub-OPD/Wilayah/Status/Nama Aset |
| `other` | Lainnya | Kunci asing / data legacy yang tidak dapat diklasifikasikan pasti |

**Penyelarasan `action_key` di `ActivityLogService::resolveExplicitAction()`:**
Tambahkan pemetaan eksplisit untuk `purge`, `return`, `login`, `logout`, `login_failed`, `lockout`, `password_reset`, `sync`, `truncate`, `backup`, `restore`, `hold`, `release_hold`, dan `download`.

---

## 4. Evaluasi Integrasi Read-Only `archive_events`

`archive_events` (`2026_12_22_000001:41-57`) sudah memiliki desain paling matang di aplikasi (`actor_id`, `unit_id`, `subject_type`, `subject_id`, `request_id`, `old_data`/`new_data JSON`, UTC `occurred_at`). Rekomendasi:
- **Jangan** memindahkan atau menghapus `archive_events`, dan **jangan** memasukkannya ke cakupan retensi aktivitas umum (Arsip Bidang memiliki siklus JRA A8 sendiri).
- Pada Paket B3/B4, evaluasi opsi menambahkan `archive_events` sebagai **sumber baca opsional (read-only)** khusus Superadmin pada `/activities` atau menautkannya secara jelas dari tab `eLABEL` (dengan tetap menjaga `RestrictAdminArsip` memblokir `admin_arsip` dari `/activities`).
