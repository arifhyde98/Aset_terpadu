# 21 — Hasil Pengujian dan Prosedur Pemulihan (Tahap 1B Paket B2)

**Tanggal:** 30 Desember 2026  
**Baseline Git:** `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`  
**Salinan Terisolasi:** `/tmp/sipat_1b_b2`  
**Guard Isolasi:** `Tests\Support\IsolatedDatabaseGuard` (`APP_ENV=testing`, `DB_URL=""`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`)

---

## 1. Ringkasan Matriks Pengujian Aktual

Status ditulis jujur berdasarkan eksekusi nyata (`lulus`, `gagal`, `terhalang`, `belum diuji`).

| Suite / Skenario | Lingkungan | Hasil Aktual | Status |
|---|---|---|---|
| **Baseline B1 (57 tes: 45 Feature + 12 Unit)** tanpa skema B2 | SQLite `:memory:` | 57/57 lulus, 1.043 asersi (0 gagal) | **lulus** |
| **Gabungan 1A + B1 + B2 (73 tes)** dengan skema B2 & `ACTIVITY_B2_ENABLED=false`/override | SQLite `:memory:` | 72/73 lulus, 2.632 asersi, 1 *skipped* (khusus user MySQL terbatas) | **lulus** |
| **Suite B2 lengkap (16 tes)** termasuk **B07**, **B08**, **B2.3**, **B2.4 paritas**, **B2.5** | MySQL `8.0.46` privat (`--skip-networking`, `ngram_token_size=2`) | **16/16 lulus, 1.595 asersi** (0 gagal, 0 skipped, durasi 3m 0s) | **lulus** |
| **B08 User MySQL terbatas (`SELECT, INSERT` saja pada `activity_admin_journals`)** | MySQL `8.0.46` privat | `INSERT` & `SELECT` berhasil; `UPDATE`, `DELETE`, `DROP TABLE` ditolak privilege (`command denied`) & trigger | **lulus** |
| **B08 Konkurensi jurnal (3 worker PHP paralel × 10 entri = 30 entri)** | MySQL `8.0.46` privat | `{"valid":true,"checked_count":30,"errors":[]}` — 0 *fork* rantai SHA-256 | **lulus** |
| **B2.4 Paritas 15 kueri vs B1 (skala 10.000 baris)** | MySQL `8.0.46` privat | `V2_PROJECTION_LIKE`: **15/15 lulus**; `V3A_FT_STANDARD`: **7/15 gagal**; `V3B_FT_NGRAM_HYBRID`: **1/15 gagal** (`A1`) | **lulus (V2)** |
| **Regresi 57 tes 1A+B1 dengan skema B2 terpasang pada MySQL privat** | MySQL `8.0.46` privat | Terhenti karena `ActivityLogTest` mengalami *error* (`EEE`) pada skema sisa benchmark dan kontensi lock `mysqld` saat diagnosa di sandbox | **terhalang** |

> **Catatan Kejujuran:**  
> Pada SQLite `:memory:`, seluruh 57 tes 1A+B1 lulus tanpa maupun dengan skema aditif B2. Pada MySQL privat, seluruh 16 tes B2 + user terbatas + konkurensi + benchmark 100/10k/100k lulus penuh. Eksekusi ulang 57 tes 1A+B1 terhadap MySQL privat dengan skema B2 belum dinyatakan lulus (`terhalang`) dan harus dijalankan ulang pada database MySQL kosong khusus CI sebelum integrasi B3.

---

## 2. Bukti Pengujian Per Paket

### 2.1 B07 / B2.1 (`ActivityProjectionIdentityTest`)
- **Skema tanpa `actor_email`:** `Schema::hasColumn('activity_event_projections', 'actor_email')` = `false`.
- **Tabrakan ID lintas sumber:** `source_id=7` pada `activities`, `audit_logs`, dan `elabel_activity_logs` tersimpan sebagai 3 baris unik dengan `event_uuid` berbeda namun `correlation_id` sama (terpisah dari `event_uuid`). Duplikat `(source_table, source_id)` ditolak `QueryException`.
- **Ketahanan identitas historis:** setelah nama/email user diubah lalu akun dihapus, dan `rebuildSearchText()` dijalankan dengan versi sanitizer `r2.1-v2`, `event_uuid`, `actor_id`, `actor_name`, `actor_role`, `actor_opd_id`, `actor_opd_name`, dan `actor_identity_status='captured'` tetap 100% utuh.
- **Data historis lama tanpa bukti:** disimpan dengan `actor_identity_status='unavailable'`, `actor_name=NULL`, `actor_type='unknown'`, tanpa backfill dari tabel `users`.
- **Sanitasi pra-simpan & fallback B1:** token/rahasia diganti `[DISAMARKAN]` sebelum masuk proyeksi dan tidak muncul di pencarian. Saat flag non-aktif atau proyeksi *lagging*, `ActivityProjectionSearchService` otomatis kembali ke `ActivityLogService` (B1).

### 2.2 B08 / B2.2 (`ActivityAdminJournalTest` + `test_journal_concurrency.php`)
- **Rantai SHA-256 & sanitasi:** `sequence_no=1` berawal dari `GENESIS_HASH`; entri berikutnya terikat `prev_hash`. `token=` dan `api_key` tersamarkan. `verifyChainIntegrity()` mengembalikan `valid=true`.
- **Proteksi `UPDATE`/`DELETE`:** ditolak pada model Eloquent (`LogicException`), ditolak pada raw SQL oleh trigger DB (`QueryException`), dan pada MySQL privat akun terbatas `sipat_b2_app_restricted` hanya berhasil melakukan `SELECT`/`INSERT` sementara `UPDATE`, `DELETE`, dan `DROP` ditolak.
- **Transaksi atomik:** kegagalan bisnis setelah `append()` membatalkan baik mutasi bisnis (`b2_tx_probe`) maupun entri jurnal.
- **Konkurensi paralel MySQL:** 3 proses PHP paralel masing-masing menulis 10 entri bersamaan menggunakan `GET_LOCK` → 30 entri terbentuk dengan `sequence_no` 1–30 kontigu tanpa *fork* dan `verifyChainIntegrity()` valid 100%.
- **Fallback lokal (`AuditFallbackLogger`):** hanya menulis metadata minimal tersanitasi; ketika path tujuan tidak dapat ditulisi, mengembalikan `written=false` tanpa melempar rahasia atau merusak jalur utama.

### 2.3 B2.3 (`ActivityRetentionFoundationTest`)
- Default kebijakan `is_active=false`, `retention_days=NULL`, `timezone='Asia/Makassar'` → seluruh record `ineligible (policy_inactive)`.
- Duplikat `(policy_code, version)` dan `(request_id, source_table, source_id)` ditolak `QueryException`.
- Pemisahan tugas **maker-checker** (`requested_by == approved_by`) ditolak di aplikasi (`LogicException`) dan trigger DB (`QueryException`).
- `activity_admin_journals` ditolak permanen sebagai kandidat retensi (aplikasi & trigger DB).
- Timestamp `NULL`, modul ambigu (`other`), dan status *hold* tak dikenal (`mystery_status`) diperlakukan **fail-closed** (`protected`).
- Konversi zona waktu (`Asia/Makassar` → UTC) terbukti akurat.
- Tidak ada rute `activities/retention`, `activity-retention`, atau `activity_retention`.

### 2.4 B2.4 Paritas (`ActivitySearchParityTest` + `benchmark_b2.php`)
- `ActivityProjectionSearchService` mode `like` lulus **100% (16/16 kueri PHPUnit SQLite & MySQL, serta 15/15 kueri benchmark 10k MySQL)** untuk potongan kata, singkatan, NIBAR, nomor polisi, nol di depan, karakter wildcard LIKE (`%`, `_`, `!`), kata pendek (`DN`, `SK`, `A1`), nama pelaku, label kredensial (`token=`), dan rahasia tersamarkan (wajib 0 hasil).

### 2.5 B2.5 (`B2CompatibilityAndRecoveryTest`)
- Deteksi skema: `absent` → kegagalan tengah langkah → `partial` (tabel proyeksi & jurnal ada, retensi belum) → reinstall idempotent → `complete` (seluruh data bukti jurnal & proyeksi sebelum gangguan tetap utuh).
- Pemulihan *disable-first*: mematikan `activity_b2.enabled=false` langsung mengembalikan pembacaan ke jalur B1 tanpa menghapus tabel/data `activity_admin_journals` maupun `activity_event_projections`.

---

## 3. Prosedur Pemulihan Operasional (Prioritas *Disable-First*)

1. **Matikan fitur terlebih dahulu:** setel `ACTIVITY_B2_ENABLED=false` (dan `ACTIVITY_B2_USE_PROJECTION_SEARCH=false`) pada konfigurasi lingkungan dan segarkan config cache secara terarah. Jalur baca langsung kembali ke `ActivityLogService` (B1).
2. **Jangan jalankan rollback DDL otomatis:** jangan menjatuhkan `activity_admin_journals` maupun `activity_event_projections`, karena keduanya menyimpan bukti audit dan identitas historis.
3. **Periksa skema parsial bila instalasi terhenti:** panggil `B2CandidateSchemaManager::inspectStructure()` (baca-saja) untuk melihat tabel/kolom/trigger mana yang belum lengkap, lalu lanjutkan instalasi secara idempotent setelah akar masalah diselesaikan.
4. **Pertahankan pengaman B1:** larangan penghapusan aktivitas (`activities.clear` & `dashboard.cleanup-logs`), pemblokiran `ImportElabelDataCommand`, dan konsolidasi `/master-data/log-aktivitas` tetap harus aktif dalam kondisi pemulihan apa pun.
