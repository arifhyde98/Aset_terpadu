# 09 — ANALISIS DAMPAK PRODUCTION & RENCANA ROLLBACK

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Peringatan:** Direktori `/home/arif/Projek/SIPAT_Terpadu` dilayani langsung oleh Nginx production. Paket A **tidak mengubah kode maupun database production**. Dokumen ini menganalisis risiko eksisting dan dampak perubahan Paket B sebelum mendapat persetujuan Direktur.

---

## 1. Risiko Eksisting di Production Saat Ini (Hasil Audit Paket A)

| Severity | Risiko Aktif di Production | Lokasi Kode (`file:line`) | Tindakan Direkomendasikan |
|:---:|---|---|---|
| **P0** | Penghapusan log eLABEL >180 hari masih aktif & terbuka bagi `admin` | `routes/elabel.php:194`, `ElabelDashboardController.php:167-189` | Nonaktifkan di **Paket B1** (HTTP `403`, hapus tombol UI) |
| **P0** | `GET /sipat/dashboard` AJAX mengembalikan `audit_logs.*` mentah tanpa sanitasi & tanpa fail-closed bila `opd_id`/`sub_opd_id` null | `SipatDashboardController.php:30-32`, `SipatService.php:467-492` | Perbaiki di **Paket B1** (zero migration) |
| **P0** | `GET /master-data/log-aktivitas` & `{id}` bypass sanitasi 1A, terbuka bagi `admin`, *blind search oracle* | `routes/sipat.php:113-114`, `AuditLogsController.php:11-78` | Batasi ke `superadmin` + redirect/sanitasi di **Paket B1** |
| **P0** | `ImportElabelDataCommand` menjalankan `truncate()` pada `elabel_activity_logs` tanpa guard environment | `app/Console/Commands/ImportElabelDataCommand.php:309` | Tambah guard `production` di **Paket B1** |
| **P1** | `UserObserver::deleting()` menghapus avatar & mencatat log palsu sebelum DB `ON DELETE RESTRICT` menolak hapus user | `app/Observers/UserObserver.php:73-88`, `UserController.php:143` | Pindahkan ke `deleted()` / `DB::afterCommit()` di **Paket B1** |
| **P1** | 15+ titik eLABEL & `Vehicle3WayReconciliationService` memalsukan pelaku ke User ID `#1` (`Auth::id() ?: 1`) | `ElabelBpkbController.php:946`, `Vehicle3WayReconciliationService.php:84,111`, dll. | Ganti ke `null` + `actor_type` di **Paket B1/B3** |
| **P1** | `routes/web.php:115` menangkap rute 2-segmen baru di bawah `/activities/*` | `routes/web.php:115` | Tambah `whereIn`/`whereNumber` di **Paket B1** |
| **P1** | `config/database.php` tidak mengunci `timezone` koneksi MySQL (risiko selisih 8 jam `TIMESTAMP` vs `DATETIME`) | `config/database.php:42-78`, `config/app.php:68` | Verifikasi `@@time_zone` production sebelum Paket B4 |
| **P1** | `routes/console.php` hanya menjalankan worker `--queue=arsip-exports` (tidak ada worker `default`) | `routes/console.php:24-29`, `config/queue.php:16` | Jangan kirim job 1B ke `default` tanpa worker |
| **P1** | `users.opd_id` menggunakan `ON DELETE CASCADE` (hapus OPD dapat menghapus user & memutus `activities.user_id`) | `2026_05_15_102006:16`, `2026_05_15_111446:16` | Evaluasi guard hapus OPD + `is_active` pada `users` |
| **P2** | `BackupController::syncDbStream()`/`restoreSql()` memakai `-p<pass>` di CLI & fallback `'admin123'`; API key AI plaintext di `settings` | `BackupController.php:211,249,396-403`, `AiSettingController.php:161,175` | Tindak lanjut pengamanan infrastruktur terpisah |

---

## 2. Analisis Dampak Perubahan Paket B terhadap Production

| Komponen Paket B | Jenis Perubahan | Risiko Lock / Downtime | Kompatibilitas Kode Lama | Mitigasi |
|---|---|---|---|---|
| **B1 — Pengamanan P0** | Kode PHP & Blade saja (**0 migrasi**) | Tidak ada (tanpa DDL) | Penuh | Backup file rilis, uji SQLite & MySQL privat, deployment bertahap |
| **B2 — 3 Indeks Baru** (`activities`, `audit_logs`) | DDL `CREATE INDEX` aditif | **Rendah–Sedang** tergantung jumlah baris `activities` & `audit_logs` | Penuh (tidak mengubah kolom/query lama) | Gunakan `ALGORITHM=INPLACE, LOCK=NONE`; uji ukuran & durasi di MySQL 8 privat dulu; jalankan saat jam sepi setelah `backup:run` terverifikasi |
| **B2 — Tabel Aditif Baru** (`activity_event_projections`, `activity_admin_journals`, `activity_retention_*`) | DDL `CREATE TABLE` aditif | **Sangat Rendah** (tidak mengunci tabel existing) | Penuh (kode lama tidak membaca tabel baru) | Pastikan seluruh migrasi idempoten (`if (!Schema::hasTable(...))`) |
| **B2 — Trigger Append-Only** (`activity_admin_journals`) | DDL `CREATE TRIGGER` pada tabel baru | Tidak ada dampak ke tabel lama | Penuh | Diuji pada MySQL 8 privat & MariaDB bila relevan |
| **B3 — `ActivityRecordingService` & Observers** | Kode PHP + kanal `audit_fallback` | Tidak ada (tanpa DDL) | Penuh | Log bisnis dibungkus `DB::afterCommit()` + `audit_fallback` agar transaksi bisnis tidak pernah gagal akibat error log |
| **B4 — UI Pratinjau Retensi** | Rute baru + Blade + FormRequest | Tidak ada (read-only / tanpa hapus) | Penuh | Didaftarkan sebelum `routes/web.php:115`; tetap tanpa endpoint hapus |
| **Arsip Dingin (Persiapan Paket C)** | Direktori `storage/app/private/activity-archives` | Tidak ada | Penuh | Pisahkan dari `storage/app/backups` dan masukkan eksplisit ke `config/backup.php:27-31` bila ingin ikut ter-backup |

---

## 3. Rencana Rollback per Tahap Paket B

1. **Rollback B1 (Pengamanan P0):**
   - Kembalikan berkas PHP/Blade yang diubah ke commit sebelumnya **kecuali** pemblokiran `DELETE /activities/clear` dan `POST /elabel/dashboard/cleanup-logs` yang **wajib tetap dikunci HTTP `403`**.
   - Tidak ada rollback database.
2. **Rollback B2 (Skema Aditif & Indeks):**
   - Jika terjadi masalah performa tulis: `DROP INDEX` hanya untuk indeks baru yang bermasalah (tidak menyentuh indeks lama).
   - Tabel baru (`activity_event_projections`, `activity_retention_*`) dapat diabaikan oleh kode lama (atau di-drop jika benar-benar belum terisi data operasional).
   - **Khusus `activity_admin_journals`:** apabila sudah berisi catatan tata kelola nyata, **wajib diekspor & diarsipkan** sebelum tindakan rollback apa pun; jangan di-drop sembarangan.
3. **Rollback B3 (Standardisasi Penulisan):**
   - Kembalikan pemanggil ke `Activity::log()` / observer sebelumnya via git release rollback; data yang sudah tertulis di `activities`, `elabel_activity_logs`, dan `activity_event_projections` tetap valid dan dapat dibaca `ActivityLogService`.
   - Tidak ada kehilangan data bisnis.
4. **Rollback B4 (Pratinjau Retensi):**
   - Tutup rute `/activities/retention*` (return 404/503) atau rollback kode controller/view. Tidak menyentuh log sumber.
5. **Peringatan Pemulihan Paket C (Kelak):**
   - Mengembalikan kode **tidak mengembalikan** log yang sudah terhapus. Penghapusan fisik di Paket C tetap terkunci sampai uji pemulihan backup terisolasi (`C06`) lulus.
