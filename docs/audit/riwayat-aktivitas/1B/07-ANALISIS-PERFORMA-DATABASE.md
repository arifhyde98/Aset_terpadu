# 07 — ANALISIS PERFORMA DATABASE (WBS 1B.4)

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Sumber Baseline:** `docs/audit/riwayat-aktivitas/1A/04-PERFORMANCE-BENCHMARK.md` (MySQL `8.0.46` privat terisolasi, *median steady-state*, tanpa indeks baru) dan pembacaan langsung `app/Services/ActivityLogService.php`.  
**Catatan:** Eksperimen DDL/indeks pada database production **dilarang**; estimasi di bawah wajib diverifikasi melalui benchmark MySQL 8 privat terisolasi ber-`IsolatedDatabaseGuard` pada Paket B.

---

## 1. Baseline Performa & Target Kajian

| Skala | Skenario | Baseline 1A R2 (Median) | Target Kajian 1B | Status vs Target |
|---:|---|---:|---:|:---:|
| 10.000 | Daftar (`list_all_page_1`) | `49,72 ms` (`17` q) | `< 300 ms` (pertahankan) | ✅ Lulus |
| 100.000 | Daftar (`list_all_page_1`) | `124,07 ms` (`17` q) | `< 1.000 ms` (pertahankan) | ✅ Lulus |
| 10.000 | Pencarian (`search_description`) | `590,25 ms` (`20` q) | `< 300 ms` | ❌ Belum tercapai |
| 100.000 | Pencarian (`search_description`) | **`4.492,52 ms`** (`20` q) | **`< 1.500 ms`** | ❌ **3× di atas target** |
| 100.000 | Detail (`detail_activities`) | `1,06 ms` (`1` q) | `< 50 ms` | ✅ Lulus |

---

## 2. Bedah Akar Masalah Berdasarkan Kode & `EXPLAIN`

### A. Penyebab Utama Pencarian `4.492,52 ms` pada 100.000 Baris
1. **Amplifikasi 36–38× Ekspresi `JSON_VALID`/`JSON_TYPE`/`JSON_EXTRACT` pada `audit_logs` (`3.769,36 ms` = 84% total waktu!):**
   - `buildAuditLogDescriptionSql()` (`ActivityLogService.php:1705-1755`) memanggil `jsonExtractScalarForAuditSql()` (`:1760-1771`) untuk 4 kunci (`nama_aset`, `id_aset`, `jenis_dokumen`, `nama`), masing-masing dievaluasi 2× (`IS NOT NULL` dan `CONCAT`), dengan `JSON_VALID` + `JSON_TYPE(JSON_EXTRACT)`×2 + `JSON_UNQUOTE(JSON_EXTRACT)` pada kolom **`TEXT`**.
   - `buildSensitiveIndicatorSql($descExpr)` (`ActivityLogService.php:956-965`) menyisipkan `$descExpr` **~38 kali** dalam satu `WHERE` (27 `sensitiveSpellings()` + 6 `SENSITIVE_SEGMENTS` + `'basic'` + `'='` + `':'` + `'bearer'` + `'basic'`).
   - Ekspresi masif ini dievaluasi ulang baris demi baris sebanyak **3 scan penuh** (Set A Count `1.756,16 ms`, Set A List `315,53 ms`, Set B Probe `1.697,67 ms`).
2. **Leading-Wildcard `LIKE '%term%' ESCAPE '!'` + `LOWER(...)`:**
   - Diterapkan pada `users.name`, `users.email`, dan `description` di ketiga tabel (`ActivityLogService.php:709-716,928-935`), melumpuhkan seluruh indeks B-Tree dan menambah beban CPU *case-folding* per baris (pada MySQL `utf8mb4_unicode_ci`, `LOWER()` juga redundan; hanya perlu di SQLite).
3. **Triple-Scan per Tabel:**
   - Set A Count + Set A Top-K List + Set B Keyset-Streaming (`WHERE id > $lastId ORDER BY id LIMIT 500`) masing-masing melakukan *full scan* tersendiri walau hasil Set B = 0 baris (`activities`: `381,48 ms`; `elabel_activity_logs`: `164,66 ms`).

### B. Bottleneck Daftar Tanpa Pencarian (`124,07 ms` @ 100k)
- `activities` `GROUP BY module_key, module_id`: **`68,16 ms`** (`type=ALL`, `Using temporary`) karena tidak ada indeks yang memuat kedua kolom bersama.
- `activities` Top-20: **`14,79 ms`** (`key=activities_module_id_created_at_index`, `Using index; Using filesort`) karena `created_at` bukan kolom terdepan.
- Filter modul `activities`: `LOWER(TRIM(COALESCE(activities.module_key, '')))` (`buildActivitiesModuleKeySql`, `:1652-1688`) bersifat **non-sargable** sehingga tidak bisa melakukan *range seek* pada indeks `(module_key, created_at)`.
- `audit_logs` Top-20: **`13,95 ms`** (`type=ALL; Using filesort`) karena tidak memiliki indeks `created_at`.
- `elabel_activity_logs` Top-20: sudah **`0,40 ms`** (`Backward index scan; Using index`, `rows=20`).

---

## 3. Evaluasi & Keputusan Per Indeks (Hanya Berdasarkan Bukti)

| Indeks Usulan | Bottleneck Sasaran (`EXPLAIN`) | Estimasi Dampak @ 100k | Ukuran / Beban Tulis | Kompatibilitas MySQL 8 / MariaDB | Keputusan |
|---|---|---|---|---|:---:|
| `activities (created_at, id)` | Top-20 global (`14,79 ms`, `Using filesort`) | `~0,4 ms` (*backward index scan*, 20 baris) | ~1,6 MB / 100k; biaya append sangat kecil; `ALGORITHM=INPLACE, LOCK=NONE` | Penuh | **REKOMENDASI** |
| `activities (module_key, module_id, created_at, id)` | `GROUP BY` count (`68,16 ms`, `type=ALL; Using temporary`) + filter modul sargable | Count `~2–5 ms`; filtered Top-20 `~0,5 ms` *(setelah `buildActivitiesModuleKeySql` dibuat sargable)* | ~3,0 MB / 100k (dapat menggantikan `(module_key, created_at)` setelah verifikasi) | Penuh | **REKOMENDASI** |
| `audit_logs (created_at, id)` | Top-20 (`13,95 ms`, `type=ALL; Using filesort`) + cutoff retensi 1B.3 | `~0,4 ms` | ~1,2 MB / 100k; **0 beban tulis** (tabel legacy read-only) | Penuh | **REKOMENDASI** |
| `elabel_activity_logs (created_at, id)` | Top-20 (sudah `0,40 ms`, `Using index`) | **~0 ms** (InnoDB otomatis menyisipkan PK `id` di *leaf node* `elabel_activity_logs_created_at_index`) | Redundan ~1,2 MB | Penuh | **SKIP / TOLAK** |

---

## 4. Perbandingan Solusi Percepatan Pencarian

| Opsi | Mekanisme | Estimasi Pencarian @ 100k | Akurasi & Anti-Oracle | Kompatibilitas MySQL 8 / MariaDB | Risiko DDL & Storage | Verdict |
|---|---|---|---|---|---|---|
| **A. Generated Column (`VIRTUAL` / `STORED`)** | `GENERATED ALWAYS AS (CONCAT(... JSON_EXTRACT ...))` di `audit_logs` | `~300–600 ms` (tetap perlu scan Set A/B) | Buruk — SQL tidak dapat meniru regex `sanitizeInlineText()` PHP | **Buruk** — MySQL 8 menolak `FULLTEXT` di generated column (`ERROR 3106`); perbedaan edge-case JSON MariaDB; `STORED` butuh `ALGORITHM=COPY` | Tinggi (mengubah `audit_logs`) | **TIDAK DIREKOMENDASIKAN** |
| **B. Kolom Fisik `sanitized_summary` di 3 Tabel Sumber** | Teks tersanitasi disimpan di masing-masing tabel lama | `~300–450 ms` via `LIKE` 3 tabel + `LEFT JOIN users` | Baik (bila semua penulis tersanitasi) | Tinggi (`TEXT`/`VARCHAR`) | Sedang–Tinggi (DDL pada 3 tabel lama) | Alternatif cadangan |
| **C. Tabel Proyeksi Terpadu `activity_event_projections`** *(1B.1 + 1B.4)* | 1 tabel kompak berisi identitas historis + `sanitized_description` + `search_text` tersanitasi | **`< 150 ms` (`LIKE`)** / **`< 20 ms` (`FULLTEXT`)** | **Sangat Baik** (pra-sanitasi saat tulis → 0 scan Set A/B, 0 `JSON_EXTRACT`, 0 `LEFT JOIN users`) | **Sangat Baik** (InnoDB standar + `FULLTEXT` didukung MySQL 8 & MariaDB 10.x) | **Rendah** (zero DDL tabel lama; ~40–60 MB / 100k; `+1 INSERT` ~0,2–0,5 ms) | **DIREKOMENDASIKAN** |

---

## 5. Evaluasi `FULLTEXT` & Strategi Hibrida Domain Aset Daerah

### Keterbatasan `FULLTEXT` Default InnoDB untuk Data SIPAT Terpadu
1. **`innodb_ft_min_token_size = 3`:** Token 1–2 karakter **dibuang diam-diam**, mematahkan pencarian `DN` (kode wilayah Sulteng), `SK`, `A1`, `RT`, `RW`, `No`, `ID`, `Jl`, dan `KIB A`. Mengubahnya butuh konfigurasi server global + restart + rebuild indeks.
2. **Pemecahan Tanda Baca (`.`, `/`, `-`):** NIBAR `12.01.01.01.0001` dipecah menjadi `12` (dibuang), `01` (dibuang), `01` (dibuang), `01` (dibuang), `0001`. Pencarian `"12.01.01"` atau nomor SK `188.45/12/BPKAD/2026` menghasilkan **0 baris**.
3. **Stopwords (`innodb_ft_enable_stopword = ON`):** Kata pendek seperti `in`, `on`, `at`, `by`, `as`, `de` diabaikan.
4. **Tanpa Infix Wildcard (`%term%`):** Mode Boolean hanya mendukung prefix (`term*`), bukan potongan tengah (mis. `234` dalam `1234`).
5. **Parser `ngram` (`WITH PARSER ngram`):** Mengatasi 2 huruf & infix di MySQL 8.0, **tetapi tidak tersedia di MariaDB** (merusak portabilitas) dan membengkakkan ukuran indeks 3–5×.
6. **Wajib Anti-Oracle:** `FULLTEXT` **hanya boleh** mengindeks kolom `search_text` yang **sudah disanitasi**, tidak pernah kolom mentah.

### Strategi Pencarian Hibrida pada `activity_event_projections` (Paket B)
1. **Rute `FULLTEXT` (`MATCH(search_text) AGAINST (... IN BOOLEAN MODE)`):** Dipakai otomatis bila setiap kata pencarian memiliki panjang ≥ 3 karakter dan bebas pemisah kode (`.`, `/`, `-`, `_`) — estimasi `< 20 ms` @ 100k baris.
2. **Rute `LIKE` Kompak (Fallback Akurat):** Dipakai otomatis untuk kode pendek (≤ 2 karakter), nomor polisi (`DN 1234 AB`), NIBAR (`12.01.01...`), nomor SK, atau pencarian potongan tengah — hanya memindai 1 tabel kompak tersanitasi tanpa `JSON_EXTRACT`, tanpa `LEFT JOIN users`, dan tanpa scan Set A/B berlapis (estimasi `< 150 ms` @ 100k baris, jauh di bawah target `1.500 ms`).
3. **Verifikasi Wajib Paket B:** Seluruh proyeksi waktu (`< 300 ms` @ 10k, `< 1.500 ms` @ 100k), ukuran tabel, dan beban tulis harus dibuktikan ulang menggunakan skrip benchmark MySQL 8 privat terisolasi (`IsolatedDatabaseGuard`) sebelum diterapkan ke production.

---

## 6. Perkiraan Dampak Ukuran & Kecepatan Tulis (100.000 Baris)

- **3 indeks baru pada tabel existing:** ~`5,8 MB` total (`1,6 + 3,0 + 1,2 MB`); dampak tulis minimal (tabel `audit_logs` = 0 tulis).
- **Tabel `activity_event_projections` (termasuk `FULLTEXT`):** ~`40–60 MB` per 100.000 baris; tambahan `1 INSERT` per event (~`0,2–0,5 ms` di dalam transaksi/afterCommit).
- **Strategi backfill aman:** Baris historis lama yang diproyeksikan untuk pencarian (`search_text`) wajib ditandai `identity_status = 'legacy_live_lookup'` / `'unavailable'` — **tidak pernah** mengarang snapshot role/OPD lama.
