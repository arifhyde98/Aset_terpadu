# 05 — RANCANGAN JURNAL ADMINISTRATIF (WBS 1B.2)

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Status:** Rancangan arsitektur untuk tinjauan Direktur Proyek (**belum diimplementasikan**).

---

## 1. Tujuan & Pemisahan Tegas

Jurnal administratif (`activity_admin_journals`) adalah buku catatan tata kelola riwayat aktivitas yang **terpisah secara fisik dan logis** dari `activities`, `audit_logs`, dan `elabel_activity_logs`.

- **Tidak pernah** menjadi kandidat pratinjau maupun penghapusan retensi.
- **Tidak pernah** terikat `ON DELETE CASCADE` ke `users`, `opds`, atau tabel log sumber mana pun.
- **Dilarang** menyimpan kredensial, token, maupun salinan mentah `old_data`/`new_data` bisnis. Hanya mencatat ringkasan kuantitatif dan referensi bukti (`evidence_ref`).
- **Terpisah hak baca dan tulis:** hanya layanan `ActivityAdminJournalService` yang dapat menambahkan entri; tidak ada rute `UPDATE` atau `DELETE` di aplikasi.

---

## 2. Katalog Jenis Kejadian Wajib (`14` Event)

| # | `event_type` | Pemicu | `outcome_status` |
|---:|---|---|---|
| 1 | `retention_preview_requested` | Simulasi / pratinjau retensi dijalankan | `success` \| `incomplete` \| `denied` |
| 2 | `retention_request_submitted` | Permohonan pengelolaan riwayat resmi diajukan | `pending` \| `denied` |
| 3 | `retention_request_approved` | Penyutuju (berbeda dari pemohon) menyetujui manifest | `approved` \| `denied` |
| 4 | `retention_request_rejected` | Penyutuju menolak permohonan | `rejected` |
| 5 | `retention_request_cancelled` | Pemohon/admin membatalkan permohonan (atau batal otomatis karena kebijakan berubah) | `cancelled` |
| 6 | `retention_policy_created` | Kebijakan retensi baru dibuat | `success` |
| 7 | `retention_policy_updated` | Versi kebijakan retensi diperbarui (membatalkan persetujuan lama) | `success` |
| 8 | `retention_hold_placed` | Penahanan pemeriksaan/sengketa (*hold*) dipasang | `success` |
| 9 | `retention_hold_released` | Penahanan dilepaskan dengan alasan dan bukti | `success` |
| 10 | `deletion_attempt_blocked` | Percobaan memanggil `DELETE /activities/clear`, `POST /elabel/dashboard/cleanup-logs`, atau eksekusi tanpa mandat | `blocked_403` |
| 11 | `retention_execution_started` | *(Khusus Paket C)* Eksekusi penghapusan selektif bersyarat dimulai | `started` |
| 12 | `retention_execution_completed` | *(Khusus Paket C)* Eksekusi selesai & terverifikasi atomik | `completed` |
| 13 | `retention_execution_failed` | *(Khusus Paket C)* Eksekusi dibatalkan / gagal (dicatat di luar transaksi yang rollback) | `failed` |
| 14 | `history_restored` / `audit_config_changed` | Pemulihan selektif dari arsip dingin atau perubahan konfigurasi audit/jurnal | `success` \| `failed` |

---

## 3. Skema Tabel `activity_admin_journals`

| Kolom | Tipe Data | Null | Keterangan |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED PK` | NO | Auto increment |
| `journal_uuid` | `CHAR(36)` UNIQUE | NO | Identitas unik entri jurnal |
| `operation_id` | `CHAR(36)` | YES | Menyatukan seluruh siklus 1 permohonan (`submitted → approved → executed/failed`) |
| `event_type` | `VARCHAR(64)` | NO | Salah satu kode pada §2 |
| `actor_id` | `BIGINT UNSIGNED` | YES | **Tanpa FK `CASCADE`/`SET NULL`** |
| `actor_name` | `VARCHAR(255)` | YES | Snapshot nama pelaku saat kejadian |
| `actor_role` | `VARCHAR(40)` | YES | Snapshot enum role |
| `actor_opd_id` | `BIGINT UNSIGNED` | YES | Snapshot `opd_id` |
| `actor_opd_name` | `VARCHAR(255)` | YES | Snapshot nama OPD |
| `actor_type` | `VARCHAR(32)` | NO | `user` \| `system` \| `cli_command` \| `unknown` |
| `policy_version` | `VARCHAR(40)` | YES | Nomor & versi kebijakan retensi aktif |
| `target_module` | `VARCHAR(32)` | YES | Modul cakupan (`erandis`, `sipat`, `elabel`, `pemanfaatan`, `bangunan`, `system`, `all`) |
| `scope_summary` | `JSON` | YES | Ringkasan terstruktur (batas tanggal, zona waktu, jumlah per sumber: `diperiksa`, `kandidat`, `dikecualikan`). **Dilarang memuat kredensial atau payload mentah.** |
| `reason` | `TEXT` | YES | Alasan operasional / dasar persetujuan / pesan galat tersanitasi |
| `evidence_ref` | `VARCHAR(255)` | YES | Referensi manifest SHA-256 / ID berkas arsip dingin / nomor surat |
| `outcome_status` | `VARCHAR(32)` | NO | `success`, `pending`, `approved`, `rejected`, `cancelled`, `blocked_403`, `incomplete`, `started`, `completed`, `failed`, `denied` |
| `prev_hash` | `CHAR(64)` | YES | `entry_hash` baris sebelumnya (*tamper-evident hash chain*) |
| `entry_hash` | `CHAR(64)` | NO | SHA-256 dari payload kanonikal baris + `prev_hash` |
| `occurred_at` | `DATETIME(6)` | NO | Waktu kejadian UTC (konversi WITA saat tampil) |
| `created_at` | `DATETIME(6)` | NO | Waktu dicatat (**tanpa `updated_at` dan tanpa `deleted_at`**) |

**Indeks:** `UNIQUE(journal_uuid)`, `INDEX(operation_id, occurred_at)`, `INDEX(event_type, occurred_at)`, `INDEX(actor_id, occurred_at)`, `INDEX(outcome_status, occurred_at)`.

---

## 4. Mekanisme *Append-Only* & Perlindungan Berlapis

### A. Tingkat Aplikasi (Laravel)
1. **Model Read/Append-Only (`ActivityAdminJournal`):**
   - Menonaktifkan `UPDATED_AT = null` dan tanpa `SoftDeletes`.
   - Di `booted()`: event `updating`, `deleting`, dan `forceDeleting` selalu melempar `LogicException('Jurnal administratif bersifat append-only dan tidak dapat diubah atau dihapus.')`.
2. **Satu Pintu Penulisan (`ActivityAdminJournalService::append()`):**
   - Memvalidasi `event_type` terhadap allowlist.
   - Menolak/menyaring kunci sensitif pada `scope_summary` dan `reason`.
   - Menghitung `prev_hash` dan `entry_hash` di dalam penguncian berurutan ringan (menggunakan kunci `GET_LOCK` atau transaksi baris sentinel agar rantai hash tetap konsisten saat dua penulisan bersamaan).
3. **Fail-Closed untuk Operasi Tata Kelola:**
   - Jika penulisan jurnal administratif gagal (mis. DB penuh / error), permohonan retensi, perubahan kebijakan, atau perubahan hold **wajib dibatalkan (rollback)** dan mengembalikan HTTP 500/503 yang jelas.
   - Untuk kegagalan pasca-rollback pada Paket C, pencatatan `retention_execution_failed` dilakukan pada transaksi/koneksi terpisah *setelah* transaksi utama dibatalkan, disertai fallback file log terpisah (`audit_fallback`).

### B. Evaluasi Perlindungan Tingkat Database
1. **Trigger MySQL/MariaDB:**
   - `BEFORE UPDATE ON activity_admin_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_admin_journals is append-only';`
   - `BEFORE DELETE ON activity_admin_journals FOR EACH ROW SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'activity_admin_journals is append-only';`
   - *Catatan kompatibilitas:* Trigger didukung penuh pada MySQL 8.0 dan MariaDB 10.x; **tidak didukung** oleh sintaks SQLite yang identik sehingga di tes SQLite tetap diuji lewat guard model + trigger sintaks khusus SQLite (`RAISE(ABORT, ...)`).
2. **Pemisahan Akun Database (Least Privilege):**
   - Akun DB operasional aplikasi secara ideal hanya memiliki `SELECT, INSERT` pada `activity_admin_journals` (tanpa `UPDATE`, `DELETE`, `TRUNCATE`, `DROP`, `ALTER`, `TRIGGER`), sementara akun migrasi/DBA dipisah. *(Konfigurasi user DB berada di ranah infrastruktur, memerlukan keputusan pemilik sistem.)*
3. **Verifikasi Integritas Berkala:**
   - Perintah baca-saja `php artisan activity:verify-journal-chain` (direncanakan di Paket B) memverifikasi ulang `prev_hash` → `entry_hash` dan melaporkan jika ada celah atau baris yang berubah.

---

## 5. Batas Perlindungan (Pernyataan Transparan — Wajib)

> **PERINGATAN JUJUR:** Jurnal `activity_admin_journals` dirancang sebagai **append-only dan tamper-evident**, **BUKAN immutable mutlak**.

Batas teknis yang tetap ada:
1. Akun database dengan hak administratif penuh (`root`, `ALL PRIVILEGES`, `SUPER`, `TRIGGER`, `DROP`) dapat menonaktifkan/menghapus trigger, mengubah baris, atau menjalankan `TRUNCATE`/`DROP TABLE`.
2. Pengguna dengan akses shell OS / server dapat memodifikasi berkas database, kode aplikasi, atau menjalankan `BackupController::restoreSql()` (`app/Http/Controllers/Admin/BackupController.php:333-443`) yang menimpa seluruh database termasuk tabel jurnal.
3. **Mitigasi Tambahan yang Direkomendasikan:**
   - Simpan *digest* harian (`last_entry_hash` + `row_count` + `journal_uuid`) ke penyimpanan terpisah di luar database aktif (mis. berkas log *append-only* terpisah / salinan *offsite* / penyimpanan WORM bila tersedia).
   - Catat kejadian `restoreSql` dan perubahan konfigurasi audit sebelum dan sesudah operasi pada kanal eksternal tersebut.
