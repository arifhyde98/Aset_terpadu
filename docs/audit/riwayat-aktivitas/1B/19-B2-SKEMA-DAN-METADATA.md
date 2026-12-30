# 19 — Skema Kandidat dan Checklist Metadata Produksi (Tahap 1B Paket B2)

**Tanggal:** 30 Desember 2026  
**Baseline Git:** `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`  
**Mandat Acuan:** [18-MANDAT-NEON-B2.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/18-MANDAT-NEON-B2.md)  
**Status:** Prototipe terisolasi — **belum diterapkan ke produksi**

---

## 1. Pemisahan Sumber Fakta

| Sumber Fakta | Apa yang Terbukti | Apa yang Tidak Terbukti |
|---|---|---|
| **Migrasi Git (`database/migrations/`)** | Definisi awal tabel `activities`, `audit_logs`, `elabel_activity_logs`, `users`, `opds`, `sub_opds`, serta indeks/foreign key yang tertulis di repositori. | Apakah skema aktual produksi mengalami perubahan manual di luar Git, *drift* tipe kolom, collation berbeda, atau trigger eksisting. |
| **Uji & Benchmark Sintetis (MySQL 8.0.46 privat `/tmp/sipat_1a_mysql/` & SQLite `:memory:`)** | Perilaku constraint unik, trigger `BEFORE UPDATE`/`BEFORE DELETE`, hak akses user MySQL terbatas (`SELECT, INSERT`), konkurensi *hash chain* (`GET_LOCK`), durasi DDL, locking `ALGORITHM=INPLACE, LOCK=NONE`, dan performa 100/10k/100k baris sintetis. | Volume baris aktual produksi, distribusi panjang deskripsi produksi, latensi disk/CPU server produksi, dan versi exact MySQL/MariaDB server produksi. |
| **Metadata Produksi Nyata** | **BELUM DIVERIFIKASI** (akses database produksi dilarang pada Paket B2). | Seluruh butir pada checklist Bagian 2 wajib disetujui dan dijalankan pemilik sistem sebelum DDL nyata B3. |

---

## 2. Checklist Pemeriksaan Metadata Produksi Minimum (Pra-DDL)

Checklist ini **tidak meminta** username, password, payload JSON, alamat IP, *user agent*, maupun isi baris data pengguna. Hanya metadata struktural dan kapasitas agregat:

1. **Identitas Mesin Database:** versi exact MySQL/MariaDB (`SELECT VERSION()`), *distribution*, dan dukungan `ngram` parser (Catatan: MariaDB **tidak** mendukung `WITH PARSER ngram`).
2. **Mode SQL & Zona Waktu:** `@@sql_mode`, `@@time_zone`, `@@system_time_zone`, serta apakah aplikasi menyimpan `created_at` dalam waktu lokal (`Asia/Makassar`/WITA) atau UTC.
3. **Engine & Collation:** `ENGINE`, `TABLE_COLLATION` untuk `activities`, `audit_logs`, `elabel_activity_logs`, `users`, `opds`, `sub_opds`.
4. **Tipe Kolom & Primary Key:** tipe exact `id`, `user_id`, `created_at`, `description`, `old_data`, `new_data` pada ketiga tabel sumber (terutama potensi perbedaan `INT UNSIGNED` pada `audit_logs.id` & `elabel_activity_logs.id` dibanding `BIGINT UNSIGNED` pada `activities.id`).
5. **Indeks, Foreign Key, & Trigger Eksisting:** hasil `information_schema.STATISTICS`, `KEY_COLUMN_USAGE`, dan `TRIGGERS` untuk ketiga tabel sumber guna mencegah duplikasi indeks atau benturan nama trigger.
6. **Estimasi Volume & Ukuran Fisik:** `TABLE_ROWS`, `DATA_LENGTH`, dan `INDEX_LENGTH` dari `information_schema.TABLES` untuk memperkirakan durasi DDL dan kebutuhan ruang disk sebelum membuat tabel proyeksi.
7. **Kewenangan Akun DDL vs Akun Aplikasi:** verifikasi apakah akun migrasi memiliki privilege `TRIGGER` (dan apakah `log_bin_trust_function_creators` aktif bila binary logging aktif), serta kesiapan memisahkan akun runtime aplikasi terbatas (`SELECT, INSERT` saja untuk `activity_admin_journals`).

---

## 3. Prinsip Isolasi Migrasi Kandidat

Seluruh DDL prototipe B2 ditempatkan di **`database/migrations_candidates/phase1b_b2/`**, **terpisah dari** `database/migrations/`, sehingga perintah `php artisan migrate` tidak dapat menjalankannya secara tidak sengaja sebelum persetujuan Direktur dan Pemilik Sistem.

Seluruh fitur B2 juga dikendalikan *feature flag* pada **`config/activity_b2.php`** dengan nilai bawaan **`ACTIVITY_B2_ENABLED=false`**.

| Berkas Migrasi Kandidat | Tabel / Objek | Tujuan |
|---|---|---|
| `2026_12_30_000001_create_activity_event_projections_table.php` | `activity_event_projections` | Proyeksi pencarian tersanitasi + snapshot identitas historis (B2.1). |
| `2026_12_30_000002_create_activity_admin_journals_table.php` | `activity_admin_journals` + 2 trigger | Jurnal administratif *append-only* berantai SHA-256 (B2.2). |
| `2026_12_30_000003_create_activity_retention_foundation_tables.php` | 4 tabel fondasi retensi + 4 trigger | Kebijakan non-aktif default, *hold*, permohonan *maker-checker*, dan kandidat (B2.3). |
| `2026_12_30_000004_add_activity_source_timeline_indexes.php` | 3 indeks non-redundan sumber | Optimasi listing/filter `activities` dan `audit_logs` tanpa `FULLTEXT` (B2.4). |

Seluruh migrasi kandidat tidak menjatuhkan tabel/trigger secara otomatis pada `down()` untuk mencegah kehilangan bukti identitas historis atau jurnal administratif.

---

## 4. Desain B2.1 — `activity_event_projections` (Identitas Historis & Proyeksi)

### 4.1 Pemisahan Identitas & Kunci Unik
- `event_uuid CHAR(36) UNIQUE`: identitas baris proyeksi yang terpisah dari `correlation_id`.
- `correlation_id CHAR(36) NULL INDEX`: pengait opsional lintas modul/kejadian.
- `UNIQUE (source_table, source_id)`: mencegah tabrakan ID lintas `activities`, `audit_logs`, dan `elabel_activity_logs` serta menjamin *upsert* idempotent.

### 4.2 Kolom Identitas Historis Terproteksi (Tanpa `actor_email`)
- `actor_identity_status`: `'captured' | 'system' | 'unavailable'`.
- `actor_id`, `actor_name`, `actor_role`, `actor_opd_id`, `actor_opd_name`, `actor_opd_source`, `actor_type`, `identity_recorded_at`.
- **Keputusan `actor_email`:** sengaja **tidak disalin** ke tabel proyeksi guna meminimalkan duplikasi data pribadi. Untuk paritas pencarian B1 pada data historis lama berstatus `'unavailable'`, `ActivityProjectionSearchService` tetap dapat melakukan `LEFT JOIN users` terbatas pada baris `'unavailable'` tanpa mengisi ulang kolom identitas historis di tabel proyeksi.
- **Tanpa Backfill dari Profil Saat Ini:** record historis lama tanpa snapshot eksplisit saat kejadian wajib berstatus `'unavailable'` dengan `actor_name`/`role`/`opd` bernilai `NULL`.

### 4.3 Kolom Proyeksi Pencarian yang Dapat Dibangun Ulang
- `sanitized_description TEXT`, `sanitized_search_text MEDIUMTEXT`, `sanitizer_version VARCHAR(32)`, `projected_at`, `search_rebuilt_at`.
- Disanitasi memakai ulang `ActivityLogService::sanitizeInlineText()` (R2.1) **sebelum** disimpan — tidak ada mesin sanitasi kedua.
- `rebuildSearchText()` hanya memperbarui kolom pencarian dan `sanitizer_version`, tanpa menyentuh `event_uuid` maupun seluruh kolom `actor_*`.

---

## 5. Desain B2.2 — `activity_admin_journals` (Jurnal Administratif *Append-Only*)

- Kolom utama: `journal_uuid UNIQUE`, `sequence_no UNIQUE`, `correlation_id`, `event_type`, snapshot `actor_*`, `target_type`, `target_id`, `summary` (tersanitasi), `metadata` (JSON tersanitasi), `prev_hash CHAR(64)`, `entry_hash CHAR(64) UNIQUE`, `is_retention_exempt DEFAULT 1`, `recorded_at`.
- **Proteksi Multi-Lapis:**
  1. Level model Eloquent (`ActivityAdminJournal`): menolak `updating`, `deleting`, dan `forceDeleting` (`LogicException`).
  2. Level database: trigger `trg_aaj_block_update` (`BEFORE UPDATE`) dan `trg_aaj_block_delete` (`BEFORE DELETE`) menolak mutasi dengan `SIGNAL SQLSTATE '45000'` (MySQL) / `RAISE(ABORT, ...)` (SQLite).
  3. Level *privilege* MySQL (terbukti pada uji B2): akun runtime terbatas hanya diberi `SELECT, INSERT` pada `activity_admin_journals`.
  4. Serialisasi rantai SHA-256: `GET_LOCK('sipat_activity_admin_journal_chain', ?)` + `FOR UPDATE` pada MySQL mencegah *fork* rantai saat penulisan paralel.
- **Batas Perlindungan (Jujur & Eksplisit):**
  - Jurnal **tidak** diklaim *immutable* mutlak terhadap akun **DBA/`root` MySQL**, akses **OS shell**, maupun proses **`restore` cadangan SQL**, karena kewenangan tersebut dapat menonaktifkan trigger, menghapus tabel, atau menimpa seluruh berkas database.
- **Transaksi Atomik & `audit_fallback`:**
  - Bukti audit wajib ditulis **di dalam transaksi bisnis yang sama** (bukan hanya callback `afterCommit` + log berkas).
  - Channel lokal baru **`audit_fallback`** ditambahkan pada `config/logging.php` (hanya mencatat metadata minimal tersanitasi saat jalur tulis gagal, tanpa kredensial/payload mentah).

---

## 6. Desain B2.3 — Fondasi Tabel Retensi (Tanpa Endpoint & Tanpa Penghapusan)

- `activity_retention_policies`: `UNIQUE(policy_code, version)`, bawaan `is_active = false`, `retention_days = NULL`, `timezone = 'Asia/Makassar'`. Tanpa keputusan pemilik sistem, seluruh riwayat dipertahankan.
- `activity_retention_holds`: `hold_code UNIQUE`, cakupan `global | module | opd | record`, status `active | released | unknown`. Status atau cakupan tak dikenal bersifat **fail-closed** (`protected`).
- `activity_retention_requests`: `request_uuid UNIQUE`, FK `policy_id`, `cutoff_at`, `cutoff_timezone`. Pemisahan tugas **maker-checker** (`approved_by != requested_by`) ditegakkan baik di aplikasi maupun trigger DB (`trg_arr_maker_checker_insert` & `trg_arr_maker_checker_update`).
- `activity_retention_candidates`: `UNIQUE(request_id, source_table, source_id)`, FK `request_id`. Trigger DB (`trg_arc_block_journal_insert` & `trg_arc_block_journal_update`) menolak permanen `source_table = 'activity_admin_journals'`.
- Tidak ada rute HTTP, controller, *scheduler*, atau logika penghapusan data sumber pada paket B2.

---

## 7. Alternatif yang Dievaluasi

1. **Menambah kolom snapshot langsung di 3 tabel sumber (`activities`, `audit_logs`, `elabel_activity_logs`):** ditolak karena memaksa DDL pada 3 tabel aktif dengan skema berbeda-beda serta mencampur data historis yang tidak dapat diubah dengan proyeksi teks pencarian yang perlu dibangun ulang saat aturan sanitasi berubah.
2. **Menggunakan `FULLTEXT` (standar maupun `ngram`) pada tabel proyeksi:** ditolak berdasarkan bukti B2.4 (lihat [20-B2-BENCHMARK.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/20-B2-BENCHMARK.md)).
3. **Mengadopsi `spatie/laravel-activitylog`:** ditunda sesuai keputusan Direktur Tahap 1A.
