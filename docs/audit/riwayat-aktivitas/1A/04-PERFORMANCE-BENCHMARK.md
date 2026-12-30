# 04 — PERFORMANCE BENCHMARK & EXPLAIN (REVISI R2)

**Tahap:** 1A.4 + Revisi R1.4 + Verifikasi R2.4  
**Tanggal:** 30 Desember 2026  
**Skrip Reproduksi R2:** [`reproduce_benchmark_r2.php`](reproduce_benchmark_r2.php) *(terproteksi `IsolatedDatabaseGuard`)*  
**Lingkungan Uji:** PHP `8.3.33`, Laravel `12.67.0`, MySQL `8.0.46-0ubuntu0.22.04.6` privat terisolasi (`--skip-networking`, socket `/tmp/sipat_1a_mysql/mysqld.sock`, DB `sipat_1a_isolated_test`, `@@datadir=/tmp/sipat_1a_mysql/data/`).  
**Metode:** `1` warm-up + `5` pengukuran berulang (urutan asli `raw_times_ms` disimpan sebelum diurutkan), memisahkan fase `post_seed` vs `steady_state` dengan pencatatan status InnoDB *dirty pages* dan `fsync`. **Tanpa indeks baru dan tanpa migrasi database.**

---

## 1. Perbandingan Lintas Revisi (Median `steady_state`, ms)

| Skala | Skenario | Baseline 1A Awal | 1A Final (UNION ALL) | R1 (Top-K) | **R2 (Top-K + Set A/B)** | Query (R2) | Peak Real / Alloc (R2) |
|---:|---|---:|---:|---:|---:|---:|---:|
| 100 | `list_all_page_1` | `66.07` (`67 q`) | `25.73` (`12 q`) | `22.42` | **`22.24`** | `17` | `40.68 / 46.50 MB` |
| 100 | `search_description` | `63.65` (`67 q`) | `24.22` (`12 q`) | `34.42` | **`148.18`** | `20` | `41.89 / 46.50 MB` |
| 100 | `detail_activities` | N/A | `0.99` | `1.00` | **`0.95`** | `1` | `41.89 / 46.50 MB` |
| 10.000 | `list_all_page_1` (`< 300 ms`) | `4,295.57` (`5,017 q`) | `137.71` | `49.21` | **`49.72`** ✅ | `17` | `40.71 / 48.50 MB` |
| 10.000 | `list_all_page_2` | — | — | `49.90` | **`50.10`** | `17` | `41.02 / 48.50 MB` |
| 10.000 | `filter_sipat` | `4,256.91` | `114.32` | `54.98` | **`55.44`** | `16` | `41.04 / 48.50 MB` |
| 10.000 | `filter_pemanfaatan` | N/A | `36.64` | `97.96` | **`39.18`** | `15` | `41.05 / 48.50 MB` |
| 10.000 | `search_description` | `4,372.90` | `214.93` | `357.05` | **`590.25`** | `20` | `42.02 / 50.50 MB` |
| 10.000 | `detail_activities` | N/A | `0.89` | `0.98` | **`0.96`** | `1` | `42.02 / 50.50 MB` |
| 100.000 | `list_all_page_1` (`< 1.000 ms`) | N/A | `11,152.03` | `125.39` | **`124.07`** ✅ | `17` | `40.71 / 48.50 MB` |
| 100.000 | `list_all_page_2` | — | — | `125.50` | **`124.89`** | `17` | `41.02 / 48.50 MB` |
| 100.000 | `filter_sipat` | N/A | `988.50` | `183.33` | **`178.44`** | `16` | `41.04 / 48.50 MB` |
| 100.000 | `filter_pemanfaatan` | N/A | `168.40` | `165.43` | **`161.97`** | `15` | `41.05 / 48.50 MB` |
| 100.000 | `search_description` | N/A | `2,294.06` | `3,372.15` | **`4,492.52`** | `20` | `42.02 / 50.50 MB` |
| 100.000 | `detail_activities` | N/A | `1.12` | `0.99` | **`1.06`** | `1` | `42.02 / 50.50 MB` |

---

## 2. Urutan Pengukuran Asli (`raw_times_ms`) & Diagnostik InnoDB (R2)

### Skala 10.000 Baris
- `post_seed` (`Innodb_buffer_pool_pages_dirty`: `822` → `808`, `fsyncs`: `22.885` → `22.893`):
  - `warmup_ms`: `132.19`, `raw_times_ms`: `[30.73, 30.52, 29.66, 29.59, 29.29]` (median **`29.66 ms`**).
- `steady_state` (`dirty`: `4` → `0`, `fsyncs`: `23.397` → `23.406`):
  - `list_all_page_1`: `warmup=98.47`, `raw=[71.67, 50.32, 49.29, 49.59, 49.72]` (median **`49.72 ms`**).
  - `search_description`: `warmup=596.84`, `raw=[600.75, 599.94, 590.25, 583.11, 589.28]` (median **`590.25 ms`**).

### Skala 100.000 Baris (Investigasi Outlier `31,12 s` R1)
- `post_seed` (`dirty`: **`5.519` → `4.138`**, `fsyncs`: **`28.720` → `29.700`**, `+980` fsync):
  - `warmup_ms`: **`22,524.89 ms`**, `raw_times_ms`: `[128.62, 129.56, 127.23, 288.28, 131.19]` (median **`129.56 ms`**).
- `steady_state` (`dirty`: **`2.992` → `370`**, `fsyncs`: **`30.338` → `31.910`**, `+1.572` fsync):
  - `list_all_page_1`: `warmup=12,202.17`, `raw=[6016.25, 123.54, 124.07, 125.54, 123.08]` (median **`124.07 ms`**).
  - `list_all_page_2`: `warmup=127.33`, `raw=[124.89, 125.12, 122.8, 123.98, 125.95]` (median **`124.89 ms`**).
  - `filter_sipat`: `warmup=179.07`, `raw=[180.14, 176.79, 182.77, 176.53, 178.44]` (median **`178.44 ms`**).
  - `filter_pemanfaatan`: `warmup=159.71`, `raw=[162.14, 163.36, 161.48, 161.97, 160.58]` (median **`161.97 ms`**).
  - `search_description`: `warmup=4,410.36`, `raw=[4545.88, 4492.52, 4368.79, 4388.55, 4520.77]` (median **`4,492.52 ms`**).
  - `detail_activities`: `warmup=6.11`, `raw=[1.27, 0.97, 1.03, 1.22, 1.06]` (median **`1.06 ms`**).

**Kesimpulan outlier `31,12 s`:** Lonjakan hanya terjadi saat *InnoDB buffer pool* sedang menguras ribuan *dirty pages* dan ratusan–ribuan `fsync` pasca-seeding. Setelah mengendap, seluruh skenario sangat konsisten di kisaran `122,8–182,77 ms`.

---

## 3. Analisis `EXPLAIN` & Penyebab Waktu Pencarian (100.000 Baris, R2)

- **`list_all_page_1` (Top-K):**
  - `activities` count: `68.16 ms` (`type=ALL`, `rows=44456`, `Using temporary`).
  - `audit_logs` count: `3.53 ms` (`type=index`, `key=user_id`, `Using index`).
  - `elabel_activity_logs` count: `3.16 ms` (`type=index`, `key=elabel_activity_logs_created_at_index`, `Using index`).
  - `activities` Top-20: `14.79 ms` (`key=activities_module_id_created_at_index`, `Using index; Using filesort`).
  - `audit_logs` Top-20: `13.95 ms` (`type=ALL`, `Using filesort`).
  - `elabel_activity_logs` Top-20: `0.40 ms` (`Backward index scan; Using index`, `rows=20`).
  - Hidrasi 20 baris terpilih: `0.67 ms` (`range` `PRIMARY` + `eq_ref` `users`).
- **`search_description` (Set A / Set B anti-oracle konsisten):**
  - `activities` (3 query): `148.18 + 162.08 + 71.22 = 381.48 ms`.
  - `elabel_activity_logs` (3 query): `64.30 + 80.88 + 19.48 = 164.66 ms`.
  - **`audit_logs` (3 query): `1,756.16 + 315.53 + 1,697.67 = 3,769.36 ms` (84% total waktu pencarian)** — disebabkan evaluasi dinamis `JSON_VALID`/`JSON_EXTRACT` pada `LONGTEXT` karena `audit_logs` tidak memiliki kolom `description` tersimpan.

## 4. Rekomendasi Tahap 1B (Tanpa Migrasi di 1A)

1. `audit_logs`: tambahkan kolom ringkasan/`description` tersimpan dan indeks komposit `(created_at, id)`.
2. `activities`: indeks `(created_at, id)` dan `(module_key, module_id, created_at, id)`.
3. `elabel_activity_logs`: indeks `(created_at, id)`.
4. Evaluasi indeks pencarian (`FULLTEXT` atau tabel proyeksi pencarian terpadu) bila volume pencarian menembus puluhan/ratusan ribu baris.
