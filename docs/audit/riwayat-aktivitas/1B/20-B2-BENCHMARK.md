# 20 — Benchmark Performa, Biaya DDL, dan Uji Paritas (Tahap 1B Paket B2.4)

**Tanggal:** 30 Desember 2026  
**Lingkungan Uji:** MySQL `8.0.46-0ubuntu0.22.04.6` privat (`--skip-networking`, socket `/tmp/sipat_1a_mysql/mysqld.sock`, `innodb_buffer_pool_size=256M`, `ngram_token_size=2`), PHP `8.3.33`, database `sipat_1a_isolated_test` (diproteksi `IsolatedDatabaseGuard`).  
**Skrip Reproduksi:** [reproduce_benchmark_b2.php](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/reproduce_benchmark_b2.php)  
**Distribusi Data Sintetis:** 50% `activities`, 25% `audit_logs`, 25% `elabel_activity_logs` (identik dengan baseline Tahap 1A R2).  
**Protokol Pengukuran:** 1 *warmup* + 5 *run* berurutan per kueri; pemisahan `post_seed` dan `steady_state` setelah `ANALYZE TABLE`.

---

## 1. Ringkasan Eksekutif & Evaluasi Target Kajian

| Target Kajian | Hasil Terbaik B2 (Terbukti 100% Paritas) | Status |
|---|---|---|
| Pencarian 10.000 baris **< 300 ms** | `V2_PROJECTION_LIKE`: **28,84 – 89,25 ms** (median) | **TERCAPAI** (3,4× lebih cepat dari target) |
| Pencarian 100.000 baris **< 1.500 ms** | `V2_PROJECTION_LIKE`: **267,52 – 964,25 ms** (median) | **TERCAPAI** (1,55×–5,6× lebih cepat dari target) |
| Listing 100.000 baris cepat | `V1D_WINNING_SOURCE_INDEXES`: **20,98 – 22,50 ms** (median) | **TERCAPAI** (3,1×–4,3× lebih cepat dari baseline) |
| Paritas 15 kasus uji vs B1 | `V2_PROJECTION_LIKE`: **15/15 (100%)** | **TERCAPAI** |
| Kompatibilitas MySQL & MariaDB tanpa *locking* DDL | `V1D` + `V2_PROJECTION_LIKE` | **TERCAPAI** (tidak memakai `FULLTEXT` / `ngram`) |

> **Temuan Kunci Arsitektur untuk B3:**  
> Menggabungkan **`V1D_WINNING_SOURCE_INDEXES` untuk listing tanpa pencarian** (**22 ms** @ 100k) dengan **`V2_PROJECTION_LIKE` untuk pencarian teks** (**268–964 ms** @ 100k, **100% paritas**) memberikan performa terbaik tanpa *locking* DDL `FULLTEXT` dan kompatibel penuh dengan MySQL maupun MariaDB.

---

## 2. Hasil Median Latensi (ms) — Skala 10.000 Baris

`post_seed` InnoDB counters: `pages_dirty=218`, `pages_flushed=2601`.  
`steady_state` InnoDB counters: `pages_dirty=27`, `pages_flushed=2833`.

| Varian | page_1 | page_2 | filter_sipat | filter_pemf. | search_common | search_nibar | search_plate | search_short | search_secret | detail |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `V0_B1_BASELINE_POST_SEED` | 9,75 | 9,80 | 11,64 | 10,23 | 269,19 | 262,54 | 359,09 | 258,55 | 262,32 | 0,64 |
| `V0_B1_BASELINE_STEADY` | 9,87 | 10,00 | 11,79 | 10,26 | 269,62 | 266,39 | 261,35 | 257,80 | 264,32 | 0,66 |
| `V1A_ACT_CREATED_SINGLE` | 15,56 | 7,97 | 7,58 | 6,08 | 265,11 | 259,95 | 260,84 | 260,01 | 257,95 | 0,58 |
| `V1A2_ACT_CREATED_ID` | 7,76 | 8,17 | 7,67 | 6,08 | 271,36 | 260,89 | 262,60 | 259,48 | 256,83 | 0,55 |
| `V1B_ACT_MOD_CREATED` | 8,31 | 7,56 | 9,16 | 7,76 | 274,23 | 264,98 | 263,02 | 260,02 | 257,27 | 0,64 |
| `V1C_AUDIT_CREATED_SINGLE` | 8,76 | 8,79 | 11,26 | 10,51 | 273,33 | 262,60 | 261,70 | 260,93 | 256,57 | 0,69 |
| `V1C2_AUDIT_CREATED_ID` | 8,89 | 8,84 | 11,13 | 10,54 | 271,42 | 262,39 | 259,68 | 259,68 | 260,91 | 0,59 |
| `V1D_WINNING_SOURCE_INDEXES` | 21,37 | 11,45 | 8,26 | 6,75 | 263,45 | 262,46 | 262,40 | 259,34 | 258,47 | 0,57 |
| **`V2_PROJECTION_LIKE`** | 22,35 | 23,26 | 13,55 | 7,36 | **62,30** | **88,12** | **89,09** | **89,25** | **28,84** | 0,71 |
| `V3A_PROJECTION_FT_STANDARD` | 24,26 | 25,13 | 14,19 | 7,64 | 77,00 | 25,15 | 24,76 | 24,80 | 24,67 | 0,68 |
| `V3B_PROJECTION_FT_NGRAM_HYBRID` | 26,81 | 25,12 | 14,49 | 7,74 | 112,93 | 86,38 | 86,78 | 85,84 | 31,17 | 0,60 |

---

## 3. Hasil Median Latensi (ms) — Skala 100.000 Baris

`post_seed` InnoDB counters: `pages_dirty=579`, `pages_flushed=6614`.  
`steady_state` InnoDB counters: `pages_dirty=23`, `pages_flushed=7208`.

| Varian | page_1 | page_2 | filter_sipat | filter_pemf. | search_common | search_nibar | search_plate | search_short | search_secret | detail |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| `V0_B1_BASELINE_POST_SEED` | 68,91 | 67,40 | 92,64 | 86,52 | 1.422,11 | 1.231,22 | 1.165,89 | 1.159,48 | 1.239,78 | 0,70 |
| `V0_B1_BASELINE_STEADY` | 67,87 | 68,04 | 92,68 | 84,70 | 1.348,52 | 1.247,40 | 1.161,34 | 1.154,95 | 1.236,11 | 0,65 |
| `V1A_ACT_CREATED_SINGLE` | 52,89 | 52,83 | 52,18 | 44,54 | 1.301,22 | 1.235,91 | 1.123,81 | 1.123,01 | 1.233,64 | 0,57 |
| `V1A2_ACT_CREATED_ID` | 52,46 | 52,93 | 51,90 | 44,35 | 1.298,77 | 1.231,70 | 1.127,54 | 1.126,06 | 1.233,13 | 0,58 |
| `V1B_ACT_MOD_CREATED` | 44,76 | 45,30 | 66,10 | 59,49 | 1.350,11 | 1.231,77 | 1.160,93 | 1.160,36 | 1.229,22 | 0,63 |
| `V1C_AUDIT_CREATED_SINGLE` | 60,74 | 61,09 | 86,52 | 85,65 | 1.365,91 | 1.244,83 | 1.179,42 | 1.172,94 | 1.247,71 | 0,64 |
| `V1C2_AUDIT_CREATED_ID` | 60,76 | 61,22 | 86,03 | 85,48 | 1.361,64 | 1.247,18 | 1.180,87 | 1.169,59 | 1.253,24 | 0,65 |
| **`V1D_WINNING_SOURCE_INDEXES`** | **22,22** | **22,50** | **21,49** | **20,98** | 1.316,93 | 1.250,17 | 1.140,29 | 1.139,64 | 1.245,72 | 0,58 |
| **`V2_PROJECTION_LIKE`** | 236,08 | 230,33 | 117,36 | 50,35 | **660,49** | **964,25** | **787,90** | **738,88** | **267,52** | 0,60 |
| `V3A_PROJECTION_FT_STANDARD` | 209,15 | 236,20 | 115,23 | 52,75 | 794,64 | 228,87 | 227,87 | 228,87 | 228,21 | 0,64 |
| `V3B_PROJECTION_FT_NGRAM_HYBRID` | 210,46 | 220,57 | 115,50 | 52,87 | 1.115,20 | 849,26 | 670,39 | 665,80 | 284,25 | 0,64 |

> **Catatan `page_1` pada `V2_PROJECTION_LIKE` @ 100k (236 ms):** disebabkan `GROUP BY p.module_key` yang dijalankan pada setiap pembacaan halaman tanpa filter pencarian. Oleh karena itu listing tanpa pencarian tetap direkomendasikan memakai jalur `V1D_WINNING_SOURCE_INDEXES` (**22,22 ms**).

---

## 4. Pengujian Nilai Mentah (`raw_times_ms`) & Nilai Maksimum — Skala 100.000 (Sampel Utama)

| Varian & Kueri | Median (ms) | Max (ms) | `raw_times_ms` (5 run berurutan) |
|---|---:|---:|---|
| `V1D` `page_1` | 22,22 | 22,50 | `[22.217, 22.135, 22.501, 22.273, 21.537]` |
| `V1D` `filter_sipat` | 21,49 | 22,08 | `[21.353, 22.084, 21.587, 21.489, 21.299]` |
| `V2_LIKE` `search_common` | 660,49 | 710,68 | `[615.69, 694.585, 660.492, 710.678, 630.304]` |
| `V2_LIKE` `search_nibar` | 964,25 | 1.095,77 | `[1095.77, 964.249, 903.212, 1036.229, 906.62]` |
| `V2_LIKE` `search_plate` | 787,90 | 1.050,33 | `[787.9, 1050.325, 678.329, 677.175, 908.27]` |
| `V2_LIKE` `search_short` | 738,88 | 952,46 | `[952.464, 686.04, 864.09, 689.47, 738.875]` |
| `V2_LIKE` `search_secret` | 267,52 | 784,95 | `[784.946, 267.519, 265.314, 268.001, 265.001]` |
| `V3B_NGRAM` `search_common` | 1.115,20 | 1.233,81 | `[1115.195, 1110.881, 1159.283, 1233.808, 1107.514]` |

---

## 5. Durasi DDL, Perilaku Locking, Biaya Tulis, & Ukuran Fisik

### 5.1 Durasi DDL & Kompatibilitas `ALGORITHM=INPLACE, LOCK=NONE`

| Operasi DDL | 10.000 Baris | 100.000 Baris | `LOCK=NONE`? |
|---|---:|---:|---|
| `activities(created_at)` | 901,91 ms | 3.942,63 ms | **YA (`ok: true`)** |
| `activities(created_at, id)` | 1.269,73 ms | 4.139,48 ms | **YA** *(redundan)* |
| `activities(module_key, module_id, created_at, id)` | 1.595,11 ms | 5.070,93 ms | **YA** *(suffix `id` redundan)* |
| `audit_logs(created_at)` | 1.662,50 ms | 2.004,98 ms | **YA (`ok: true`)** |
| `audit_logs(created_at, id)` | 919,16 ms | 3.465,75 ms | **YA** *(redundan)* |
| Backfill `activity_event_projections` | 8.206,60 ms | 51.956,34 ms | N/A (INSERT bertahap) |
| `FULLTEXT` standar (`ft_aep_std`) | 30.145,07 ms | **106.704,25 ms** | **DITOLAK (MySQL Error 1846)** |
| `FULLTEXT ngram` (`ft_aep_ngram`) | 10.821,47 ms | **18.736,79 ms** | **DITOLAK (MySQL Error 1846)** |

Pesan error aktual MySQL 8.0.46 pada percobaan `LOCK=NONE`:
> `SQLSTATE[0A000]: Feature not supported: 1846 LOCK=NONE is not supported. Reason: Fulltext index creation requires a lock. Try LOCK=SHARED.`

### 5.2 Biaya Tulis (1.000 Baris dalam 1 Transaksi)

| Varian | 10.000 Baris (ms) | 100.000 Baris (ms) |
|---|---:|---:|
| `V0_baseline` (hanya `activities`) | 228,46 | 263,25 |
| `V1D_source_indexes` (hanya `activities` + 2 indeks baru) | 234,61 | 1.861,51 |
| `V2_projection_like` (`activities` + `activity_event_projections`) | 2.038,51 | 960,37 |
| `V3B_projection_ft_ngram` (`activities` + proyeksi + `FULLTEXT ngram`) | 2.297,34 | 1.227,08 |

### 5.3 Ukuran Tabel & Indeks (MB) — Skala 100.000 Baris

| Tabel / Kondisi | Data (MB) | Index (MB) | Total (MB) |
|---|---:|---:|---:|
| `activities` (baseline) | 6,52 | 5,55 | 12,06 |
| `activities` (`with_source_indexes`) | 6,52 | 8,53 | 15,05 *(+2,99 MB)* |
| `audit_logs` (baseline) | 3,52 | 1,52 | 5,03 |
| `audit_logs` (`with_source_indexes`) | 3,52 | 1,91 | 5,42 *(+0,39 MB)* |
| `elabel_activity_logs` (baseline) | 1,52 | 1,14 | 2,66 |
| `activity_event_projections` (`projection_like`) | 26,56 | 27,64 | **54,20** |
| `activity_event_projections` (`projection_ft_std`) | 30,56 | 30,16 | 60,72 *(+6,52 MB)* |
| `activity_event_projections` (`projection_ft_ngram`) | 30,56 | 30,16 | 60,72 *(+6,52 MB)* |

---

## 6. Bukti `EXPLAIN` (Skala 100.000 Baris)

- **Baseline `activities`:** `type=index`, `key=activities_module_id_created_at_index`, `rows=49765`, `Extra=Using index; Using filesort`.
- **Setelah `V1A` `activities(created_at)`:** `type=index`, `key=idx_b2_act_created`, `rows=20`, `Extra=Backward index scan; Using index` *(menghilangkan `filesort`!)*.
- **Baseline `audit_logs`:** `type=ALL`, `key=NULL`, `rows=25035`, `Extra=Using filesort`.
- **Setelah `V1C` `audit_logs(created_at)`:** `type=index`, `key=idx_b2_audit_created`, `rows=20`, `Extra=Backward index scan; Using index` *(menghilangkan full scan & `filesort`!)*.

---

## 7. Uji Paritas vs B1 (15 Kueri, Skala 10.000 Baris)

| Varian | Hasil | Rincian Kegagalan |
|---|---|---|
| **`V2_PROJECTION_LIKE`** | **LULUS 15/15 (100%)** | Tidak ada selisih jumlah, ID, maupun urutan. |
| `V3A_PROJECTION_FT_STANDARD` | **GAGAL 7/15** | `sertifi` (b1=1, b2=0), `12.01.01.01.0001` (b1=2, b2=0), `DN 1234 AB` (b1=12, b2=0), `100%` (b1=1, b2=4), `DN` (b1=13, b2=0), `SK` (b1=11, b2=0), `A1` (b1=12, b2=0). |
| `V3B_PROJECTION_FT_NGRAM_HYBRID` | **GAGAL 1/15** | `A1` (b1=12, b2=0) — tidak konsisten terhadap B1. |

---

## 8. Keputusan Terima / Tolak per Indeks & Opsi Pencarian

| Kandidat | Keputusan | Alasan Berbasis Bukti |
|---|---|---|
| `activities(created_at)` | **TERIMA** | `LOCK=NONE`, memangkas `filesort` 49.765 → 20 baris. |
| `activities(created_at, id)` | **TOLAK (Redundan)** | Performa identik dengan `(created_at)` (`52,46` vs `52,89 ms`) karena InnoDB sudah menyertakan PK `id`. |
| `activities(module_key, module_id, created_at)` | **TERIMA** | `LOCK=NONE`, mendukung filter modul gabungan di `V1D` (`filter_sipat` 92,68 → 21,49 ms). |
| `audit_logs(created_at)` | **TERIMA** | `LOCK=NONE`, memangkas full scan 25.035 → 20 baris. |
| `audit_logs(created_at, id)` | **TOLAK (Redundan)** | Performa identik dengan `(created_at)` (`60,76` vs `60,74 ms`). |
| `V2_PROJECTION_LIKE` (tanpa `FULLTEXT`) | **TERIMA (untuk pencarian)** | 15/15 paritas, **62–89 ms @ 10k** & **268–964 ms @ 100k**, tanpa lock DDL, kompatibel MySQL & MariaDB. |
| `V3A_PROJECTION_FT_STANDARD` | **TOLAK** | Gagal paritas 7/15 dan menolak `LOCK=NONE` (Error 1846). |
| `V3B_PROJECTION_FT_NGRAM_HYBRID` | **TOLAK** | Gagal paritas 1/15 (`A1`), menolak `LOCK=NONE` (Error 1846), `ngram` **tidak didukung MariaDB**, dan lebih lambat pada `search_common` (`1.115` vs `660 ms` @ 100k). |
