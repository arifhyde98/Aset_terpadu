# 04 — ARSITEKTUR IDENTITAS HISTORIS (WBS 1B.1)

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Status:** Rancangan arsitektur untuk tinjauan Direktur Proyek (**belum diimplementasikan**).

---

## 1. Masalah & 7 Skenario Siklus Hidup Pelaku

Saat ini, seluruh 3 tabel yang dibaca `/activities` hanya menyimpan `user_id` lalu melakukan `LEFT JOIN users` pada waktu baca (`ActivityLogService.php`). Akibatnya:

| # | Skenario | Kondisi Aktual pada Skema & Kode | Dampak Integritas |
|---|---|---|---|
| 1 | **Nama pengguna berubah** | `users.name` dibaca *live* via `LEFT JOIN` | Seluruh log lama ikut berganti nama pelaku (revisi sejarah). |
| 2 | **Pengguna berpindah OPD / Sub-OPD** | Tidak ada snapshot `opd_id`/`opd_name` di tabel log | Aktivitas lama tampak berasal dari OPD baru, merusak audit unit kerja. |
| 3 | **Role pengguna berubah** | Tidak ada snapshot `role` di tabel log | Tidak dapat membuktikan apakah pelaku berwenang (`superadmin`/`admin`/`opd`) saat aksi terjadi. |
| 4 | **Akun dinonaktifkan** | Tabel `users` **belum memiliki kolom `is_active` maupun `SoftDeletes`** (`app/Models/User.php:27-50`) | Tidak tersedia mekanisme nonaktif tanpa hapus; admin terdorong menghapus akun. |
| 5 | **Akun dihapus** | `activities.user_id` → **`ON DELETE SET NULL`** (`2026_05_15_110128:16`); `audit_logs.user_id` → **tanpa FK**; `elabel_activity_logs.user_id` → **`ON DELETE RESTRICT`** (`2026_08_20_000000:331-335`) + 7 tabel lain; `users.opd_id` → **`ON DELETE CASCADE`** (`2026_05_15_102006:16`) | Di `activities`, identitas hilang permanen (`Pelaku tidak diketahui`). Di `elabel_activity_logs`, penghapusan akun ditolak DB setelah `UserObserver::deleting()` terlanjur menghapus avatar & menulis log palsu! Hapus OPD dapat memicu cascade ke `users`. |
| 6 | **Background job** | `RunSyncDbBg.php:59` (`exec()`), `ProcessArchiveExportJob` | `auth()->id()` menjadi `null` → pelaku hilang (atau dipalsukan ke ID `1` pada 15+ titik eLABEL). |
| 7 | **Proses sistem / scheduler / CLI** | `ActivateDuePemanfaatanSuccessorsCommand`, `ResetSuperadminPasswordCommand`, 4 command `sipat:*` | Tidak ada pembeda `system` / `scheduler` / `cli_command` vs `unknown`. |

---

## 2. Perbandingan 3 Alternatif Arsitektur

| Kriteria | Alternatif A: Kolom Snapshot pada Tabel Existing (`activities`, `elabel_activity_logs`, `audit_logs`) | **Alternatif B: Tabel Pendamping Identitas Historis (`activity_event_projections`)** | Alternatif C: Metadata Historis pada Payload JSON (`old_data`/`new_data`) |
|---|---|---|---|
| **Integritas data** | Tinggi (satu baris atomik per tabel) | **Tinggi** (kunci unik `(source_table, source_id)` + tanpa FK `CASCADE` ke `users`) | Sedang (tercampur dengan diff bisnis, mudah tertimpa/hilang saat payload `null`) |
| **Performa baca** | Baik (hindari `LEFT JOIN users`) | **Sangat Baik** (satu tabel kompak; sekaligus menyatukan indeks pencarian 1B.4!) | Buruk (butuh `JSON_EXTRACT` pada `LONGTEXT`/`TEXT`, memicu *bottleneck* seperti `audit_logs`) |
| **Performa tulis** | Baik (0 `INSERT` tambahan) | Baik (`+1 INSERT` ringan ~0,2–0,5 ms; dapat digabung dengan proyeksi pencarian 1B.4) | Baik (0 `INSERT` tambahan) |
| **Kompleksitas implementasi** | Sedang (3 migrasi DDL berbeda, wajib seragamkan 3 skema & model) | **Sedang** (1 migrasi aditif terpusat, dikelola `ActivityRecordingService`) | Rendah–Sedang (harus menyentuh struktur JSON di semua modul) |
| **Risiko terhadap production** | **Tinggi** (`ALTER TABLE` pada 3 tabel aktif & legacy `audit_logs`) | **Rendah** (zero DDL pada tabel lama; rollback aman tanpa menyentuh tabel sumber) | Rendah (zero DDL), namun merusak kontrak diff UI lama |
| **Kompatibilitas data lama** | Baik (`NULL` untuk baris lama) | **Sangat Baik** (baris lama tetap utuh; ditandai `identity_status='legacy_unknown'`) | Rendah (mencampuri format `old_data`/`new_data` lama di modal diff) |
| **Kebutuhan penyimpanan** | Rendah (~20–30 MB / 100k baris) | Sedang (~40–60 MB / 100k baris bila digabung teks pencarian tersanitasi 1B.4) | Rendah (~15–25 MB / 100k baris) |
| **Kemudahan pemulihan** | Tinggi (satu tabel per sumber) | Tinggi (sinkron dengan `(source_table, source_id)`; harus ikut dihapus atomik pada 1B.5) | Sedang (sulit diekstrak bila JSON rusak) |

---

## 3. Rekomendasi Arsitektur: **Alternatif B (Tabel Pendamping Terpadu)**

Dipilih **Alternatif B** — diwujudkan dalam **1 tabel pendamping aditif `activity_event_projections`** (menggabungkan **Identitas Historis 1B.1** dan **Indeks Proyeksi Pencarian Tersanitasi 1B.4**) agar tidak memerlukan dua tabel pendamping terpisah dan cukup `+1 INSERT` per aktivitas. *(Alternatif pemisahan murni `activity_actor_snapshots` vs `activity_search_index` tetap dapat dipilih Direktur apabila ingin memisahkan siklus hidup identitas dari indeks pencarian.)*

### Rancangan Atribut Minimum `activity_event_projections` (WBS 1B.1 + 1B.4)

| Kolom | Tipe Data (MySQL 8 / MariaDB) | Null | Keterangan |
|---|---|---|---|
| `id` | `BIGINT UNSIGNED PK` | NO | Auto increment |
| `event_uuid` | `CHAR(36)` UNIQUE | NO | Identitas bisnis unik lintas tabel |
| `correlation_id` | `CHAR(36)` | YES | Menautkan operasi batch / lintas modul |
| `source_table` | `VARCHAR(32)` | NO | `activities` / `elabel_activity_logs` / `audit_logs` |
| `source_id` | `BIGINT UNSIGNED` | NO | PK pada tabel sumber (`UNIQUE(source_table, source_id)`) |
| `module_key` | `VARCHAR(32)` | NO | Klasifikasi kanonikal (`erandis`, `sipat`, `elabel`, `pemanfaatan`, `bangunan`, `system`, `other`) |
| `action_key` | `VARCHAR(40)` | YES | Aksi terstandar (`create`, `update`, `delete`, `purge`, `return`, `login`, `logout`, dll.) |
| `subject_type` | `VARCHAR(100)` | YES | Kelas/entitas objek (mis. `Vehicle`, `AsetTanah`) |
| `subject_id` | `VARCHAR(64)` | YES | ID/NIBAR objek terdampak |
| `actor_id` | `BIGINT UNSIGNED` | YES | **TANPA FK `CASCADE`/`SET NULL`** agar tetap utuh walau akun dihapus |
| `actor_name` | `VARCHAR(255)` | YES | Snapshot nama tampilan pada waktu kejadian |
| `actor_email` | `VARCHAR(255)` | YES | Snapshot email (untuk pencarian) |
| `actor_role` | `VARCHAR(40)` | YES | Snapshot enum `UserRole` pada waktu kejadian |
| `actor_opd_id` | `BIGINT UNSIGNED` | YES | Snapshot `opd_id` (tanpa FK) |
| `actor_opd_name` | `VARCHAR(255)` | YES | Snapshot nama OPD pada waktu kejadian |
| `actor_sub_opd_id` | `BIGINT UNSIGNED` | YES | Snapshot `sub_opd_id` jika KPB |
| `actor_sub_opd_name` | `VARCHAR(255)` | YES | Snapshot nama Sub-OPD jika KPB |
| `actor_opd_source` | `VARCHAR(32)` | NO | `opds` \| `sub_opds` \| `archive_units` \| `none` \| `unknown` |
| `actor_type` | `VARCHAR(32)` | NO | `user` \| `system` \| `scheduler` \| `queue_job` \| `cli_command` \| `unknown` |
| `identity_status` | `VARCHAR(32)` | NO | `captured_snapshot` \| `legacy_live_lookup` \| `unavailable` |
| `sanitized_description` | `VARCHAR(500)` | NO | Deskripsi telah disanitasi saat tulis (setara aturan `ActivityLogService`) |
| `search_text` | `TEXT` | NO | Gabungan teks pencarian tersanitasi (deskripsi + nama/email/OPD snapshot + subject ID/NIBAR) |
| `event_occurred_at` | `DATETIME(6)` | YES | Waktu kejadian ter-normalisasi (UTC atau WITA konsisten — tetapkan 1 standar!) |
| `recorded_at` | `DATETIME(6)` | NO | Waktu snapshot dicatat |

**Indeks:** `UNIQUE(source_table, source_id)`, `UNIQUE(event_uuid)`, `INDEX(module_key, event_occurred_at, source_table, source_id)`, `INDEX(actor_id, event_occurred_at)`, `INDEX(actor_opd_id, event_occurred_at)`, `FULLTEXT(search_text)`.

---

## 4. Aturan Anti-Backfill Palsu & Perlindungan Siklus Akun

1. **Dilarang mengisi ulang identitas historis lama dari profil `users` saat ini.** Baris `activities`, `audit_logs`, dan `elabel_activity_logs` yang sudah ada sebelum tanggal efektif Paket B tidak memiliki bukti nama/role/OPD pada saat kejadian. Saat ditampilkan:
   - Jika `identity_status = 'captured_snapshot'`, tampilkan snapshot historis.
   - Untuk baris lama tanpa snapshot, tampilkan status jujur **`legacy_live_lookup`** (label bahwa nama/email diambil dari profil terkini jika masih ada) atau **`unavailable` / `Pengguna tidak tersedia (ID #X)`** bila akun sudah tidak ada.
2. **Jangan melonggarkan FK `elabel_activity_logs_user_id_foreign` (`ON DELETE RESTRICT`).**
3. **Perbaikan Wajib Siklus Akun (Paket B1–B2):**
   - Hapus seluruh `Auth::id() ?: 1` → gunakan `null` dengan `actor_type = 'system'` / `'cli_command'` / `'unknown'`.
   - Perbaiki `UserObserver::deleting()` agar penghapusan avatar dan penulisan log dipindah ke **`deleted()` / `DB::afterCommit()`** sehingga tidak rusak saat FK `ON DELETE RESTRICT` menolak hapus.
   - Evaluasi penambahan kolom `is_active` (nonaktif akun tanpa hapus) pada `users` di tahap terpisah agar riwayat eLABEL tetap aman dan akun keluar tidak dapat login.
   - Teruskan `--actor_id` secara eksplisit pada perintah latar belakang seperti `RunSyncDbBg`.
