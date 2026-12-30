# 24 — Tanggapan Revisi Terarah Tahap 1B Paket B2 R1

**Tanggal:** 30 Desember 2026  
**Direktur Proyek:** Codex  
**Orkestrator & Eksekutor:** Neon  
**Acuan Audit:** [23-AUDIT-DIREKTUR-B2.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/23-AUDIT-DIREKTUR-B2.md)  
**Baseline Git:** `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0`  
**Salinan Terisolasi Baru:** `/tmp/sipat_1b_b2_r1`  
**Status Akhir:** **`READY FOR FINAL DIRECTOR B2 APPROVAL`**

---

## 1. Identitas Artefak Revisi R1

| Artefak | Nilai / Lokasi |
|---|---|
| **Patch Lengkap R1** | [b2-revised-r1.patch](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b2-revised-r1.patch) *(27 berkas, +4.553 / -5 baris terhadap baseline `51c1947`)* |
| **SHA-256 `b2-revised-r1.patch`** | `4e27ba2148ecb17c910987c929c5b28f4a3ad6ca63c68c933b775e41ed2b2011` |
| **Verifikasi `git apply --check`** | **LULUS (exit 0)** pada salinan bersih `/tmp/sipat_1b_b2_r1_verify` dari `git archive 51c19475a0992aa7ad2a7b47f70c989b4c3e37c0` |
| **Skrip Benchmark & Paritas R1** | [reproduce_benchmark_b2_r1.php](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/reproduce_benchmark_b2_r1.php) |
| **Artefak Awal** | `b2-isolated.patch`, `b2-director-regression.patch`, `reproduce_benchmark_b2.php`, serta dokumen `18`–`23` **tetap utuh tanpa diubah**. |

---

## 2. Reproduksi Sebelum Perbaikan vs Sesudah Perbaikan

Perintah reproduksi pada salinan baru `/tmp/sipat_1b_b2_r1` (SQLite `:memory:` setelah menerapkan `b2-isolated.patch` + `b2-director-regression.patch`):

```bash
vendor/bin/phpunit --bootstrap vendor/autoload.php --do-not-cache-result --filter test_director tests/Feature/Phase1bB2
```

| Kondisi | Hasil Aktual |
|---|---|
| **SEBELUM perbaikan R1** | `Tests: 4, Assertions: 5, Failures: 3.` (`test_director_retention_scope` mengembalikan `[1,2,3,4]`, `test_director_missing_source_and_orphan_do_not_cancel` gagal `true is false`, `test_director_missing_source_unique_index_is_partial` gagal `'complete' vs 'partial'`). |
| **SESUDAH perbaikan R1 (SQLite `:memory:`)** | **`OK (4 tests, 5 assertions)`** — 0 gagal. |
| **SESUDAH perbaikan R1 (MySQL `8.0.46` privat)** | Termasuk dalam suite B2 lengkap: **`OK (23 tests, 1626 assertions)`** — 0 gagal, 0 *skipped*. |

---

## 3. Rincian 4 Koreksi Teknis

1. **Validasi Cakupan Retensi (`ActivityRetentionFoundationService.php`)**
   - Validasi `source_id > 0` (`InvalidArgumentException`).
   - Membatasi `source_table` ke `ActivityLogService::ALLOWED_SOURCES`; sumber tak dikenal → `protected` (`unknown_source_table`).
   - Validasi konsistensi sumber vs modul (`audit_logs` wajib `sipat`, `elabel_activity_logs` wajib `elabel`; jika tidak cocok → `protected` `source_module_mismatch`).
   - Irisan cakupan modul kebijakan (`$policy->module_key`) dan permohonan (`$request->module_key`) diterapkan tegas (`policy_request_scope_conflict` / `outside_module_scope`).
   - Cakupan OPD: `opd_id` kosong saat permohonan dibatasi OPD → `protected` (`unknown_opd_origin`); OPD berbeda → `ineligible` (`outside_opd_scope`).
   - Uji positif tetap lulus: rekaman sah (`activities`, `sipat`, OPD `10`) tetap berstatus `candidate` dengan `exclusion_reason = null`.

2. **Deteksi Kelengkapan Proyeksi Anti-Join (`ActivityProjectionService.php`)**
   - `countLaggingSources()` kini menghitung **`missing`** (baris sumber tanpa pasangan proyeksi) dan **`orphan`** (baris proyeksi tanpa pasangan sumber) melalui `LEFT JOIN ... WHERE NULL` per tabel sumber.
   - `complete` hanya bernilai `true` bila `missing === 0`, `orphan === 0`, dan `projCount === srcCount` pada seluruh sumber.
   - Menyertakan `check_duration_ms`, `total_missing`, dan `total_orphan`.
   - Ditambahkan tes regresi yang membuktikan saat 1 ID ditukar (total tetap sama), `ActivityProjectionSearchService::search()` otomatis jatuh kembali ke jalur cadangan B1 (tanpa kunci `engine`) dengan pasangan `(source, id)`, urutan, dan `counts` 100% identik.

3. **Pemeriksaan Indeks Unik, Susunan Kolom, & Pemulihan Aman (`B2CandidateSchemaManager.php` & migrasi `000001`)**
   - `EXPECTED_INDEXES` didefinisikan untuk seluruh 6 tabel kandidat B2 (nama indeks, flag `unique`, dan urutan kolom eksak).
   - `listTableIndexes()` diimplementasikan untuk MySQL (`information_schema.STATISTICS` urut `SEQ_IN_INDEX`) dan SQLite (`PRAGMA index_list` + `PRAGMA index_info`).
   - `inspectStructure()` melaporkan `missing_indexes` dan `mismatched_indexes` per tabel; hilangnya `uq_aep_source` langsung mengubah status menjadi `partial`.
   - `ensureProjectionIndexesSafe()` pada `up()` migrasi `000001`: memulihkan indeks unik yang hilang tanpa menghapus data bila tidak ada duplikat; **menghentikan aman (`RuntimeException`)** tanpa menyentuh baris proyeksi maupun jurnal administratif jika ditemukan duplikat.

4. **Penyesuaian Fixture Elabel (`tests/Feature/Phase1bB1ElabelProtectionTest.php`)**
   - Menambahkan kolom wajib sesuai migrasi penuh `2026_08_20_000000_create_elabel_tables.php` tanpa melonggarkan constraint/FK maupun `sql_mode`: `elabel_boxes.created_by`, `elabel_bpkb_deletes.deleted_by` & `reason`, `elabel_sertifikat_boxes.lokasi`, `elabel_surat_penyerahan_boxes.lokasi`, serta `elabel_activity_logs.user_id`.
   - Menyelaraskan `ensureSqliteSchema()` pada file tes yang sama agar fixture identik lulus di SQLite dan MySQL `STRICT_TRANS_TABLES`.

---

## 4. Matriks Pengujian Aktual (SQLite & MySQL `8.0.46` Privat Bersih)

Lingkungan MySQL: `8.0.46-0ubuntu0.22.04.6`, `--skip-networking`, `sql_mode=ONLY_FULL_GROUP_BY,STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION`. Database uji regresi **terpisah** dari database benchmark. Seluruh migrasi Git dijalankan penuh lalu 4 langkah kandidat B2 dipasang (`schema_status=complete`).

| Suite / Pengujian | Lingkungan | Hasil | Penjelasan *Skipped* |
|---|---|---|---|
| `--filter test_director tests/Feature/Phase1bB2` | SQLite `:memory:` | **4/4 lulus** (5 asersi) | Tidak ada |
| Gabungan **1A + B1 + B2 + Direktur** | SQLite `:memory:` | **79/80 lulus, 1 skipped** (2.663 asersi) | `ActivityAdminJournalTest::test_restricted_mysql_user_can_only_select_and_insert` (khusus MySQL; **lulus** pada MySQL di bawah) |
| **57 tes 1A + B1** (`ACTIVITY_B2_ENABLED=false`) | MySQL `8.0.46` privat bersih + migrasi Git penuh + skema B2 | **56/57 lulus, 1 skipped** (1.040 asersi, 0 gagal, 0 galat) | `ActivityLogTest.php:657` (`Pengujian drop tabel opsional hanya diizinkan pada SQLite :memory:.`) |
| **23 tes B2 + Direktur + user MySQL terbatas** | MySQL `8.0.46` privat bersih | **23/23 lulus** (1.626 asersi, 0 gagal, 0 skipped) | Tidak ada |
| Konkurensi jurnal (3 worker paralel × 10 entri) | MySQL `8.0.46` privat bersih | **valid 30/30, `errors: []`** | Tidak ada |

---

## 5. Benchmark & Uji Paritas R1 (Pemeriksaan Kelengkapan **AKTIF**)

Skrip: [reproduce_benchmark_b2_r1.php](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/reproduce_benchmark_b2_r1.php) · MySQL `8.0.46`, `bypassCompletenessCheck = false`, 1 *warmup* + 5 *run* berurutan. Kandidat yang dipertahankan: **V1D** (daftar/filter) dan **V2 LIKE** (pencarian).

### 5.1 Ringkasan Latensi (ms)

| Metrik | 10.000 Baris (med / max) | 100.000 Baris (med / max) | Jalur (`engine`) |
|---|---:|---:|---|
| Biaya `countLaggingSources()` saja (lengkap) | 36,45 / 36,72 | 301,82 / 302,59 | — |
| `V1D` `page_1` | 4,86 / 5,07 | 22,48 / 22,58 | `fallback:b1` (listing) |
| `V1D` `page_2` | 4,92 / 5,28 | 22,06 / 22,98 | `fallback:b1` (listing) |
| `V1D` `filter_sipat` | 4,42 / 5,12 | 22,23 / 22,40 | `fallback:b1` (listing) |
| `V1D` `filter_pemanfaatan` | 3,79 / 3,99 | 21,15 / 21,33 | `fallback:b1` (listing) |
| `V2 LIKE` `search_common_p1` | 99,02 / 99,70 | 985,55 / 1.144,13 | `projection:like` |
| `V2 LIKE` `search_common_p2` (halaman lanjut) | 99,39 / 100,69 | 918,20 / 1.447,09 | `projection:like` |
| `V2 LIKE` `search_nibar` | 124,75 / 126,84 | **1.283,34 / 1.503,55** | `projection:like` |
| `V2 LIKE` `search_plate` | 125,83 / 137,83 | 999,72 / 1.083,17 | `projection:like` |
| `V2 LIKE` `search_short_sk` | 148,57 / 216,37 | 1.020,36 / 1.218,27 | `projection:like` |
| `V2 LIKE` `search_secret` | 65,83 / 66,59 | 567,50 / 580,76 | `projection:like` |
| `V2 LIKE` `search_email` | 100,56 / 102,34 | 927,34 / 930,54 | `projection:like` |
| `V2 LIKE` `filter_sipat_search` | 77,72 / 78,60 | 715,08 / 720,54 | `projection:like` |
| `V2 LIKE` `filter_erandis_search` | 72,94 / 74,73 | 608,88 / 614,63 | `projection:like` |
| `V2 LIKE` `filter_elabel_search` | 77,11 / 77,55 | 710,53 / 725,57 | `projection:like` |
| `V2 LIKE` `filter_pemanfaatan_search` | 72,45 / 72,49 | 642,53 / 643,87 | `projection:like` |

### 5.2 Jalur Cadangan Saat Tertinggal (`missing=1, orphan=1`, Total Sama)

| Skala | `check_ms` | `search_nibar` (med / max) | `search_plate` (med / max) | `engine` | Paritas vs B1 |
|---|---:|---:|---:|---|---|
| 10.000 | 64,02 ms | 307,07 / 315,69 ms | 315,66 / 345,06 ms | `fallback:b1` | **true** |
| 100.000 | 331,04 ms | 1.555,61 / 1.572,08 ms | 1.451,65 / 1.459,35 ms | `fallback:b1` | **true** |

### 5.3 Paritas Penuh vs B1 & Batas `MAX_VERIFIABLE_SET_B`

- **10.000 baris:** **21 / 21 (100%) `ALL_MATCH`** (termasuk `page 2`, `sipat`, `erandis`, `elabel`, `pemanfaatan`, email pelaku, `token=`, wildcard `%`/`_`/`!`, kata pendek `DN`/`SK`/`A1`, dan rahasia tersamarkan). Tidak ada `search_warning`.
- **100.000 baris:** **21 / 21 (100%) `ALL_MATCH`**. Tidak ada `search_warning` (batas `MAX_VERIFIABLE_SET_B` = 50.000 pada B1 tidak terpicu pada dataset uji ini).
- **Catatan kejujuran performa untuk B3:** pada 100.000 baris, seluruh median pencarian V2 LIKE (pemeriksaan kelengkapan aktif) tetap di bawah 1.500 ms (`567,50 – 1.283,34 ms`), namun 1 *run* `search_nibar` mencapai maksimum **`1.503,55 ms`** karena biaya anti-join langsung `countLaggingSources()` sebesar `~301,82 ms`. Pada B3, disarankan mengganti pemeriksaan anti-join penuh di *hot path* pencarian dengan penanda sinkronisasi transaksional (*sync watermark*) yang tetap divalidasi secara periodik.

---

## 6. Pernyataan Kepatuhan Mutlak

- Kode aplikasi aktif pada `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Database produksi / `.env` / cache global disentuh: **TIDAK**
- `git commit`, `git push`, atau *deployment* dilakukan: **TIDAK**
- Tahap B3 dimulai: **TIDAK**
- Artefak awal (`b2-isolated.patch`, `b2-director-regression.patch`, `reproduce_benchmark_b2.php`, dokumen `18`–`23`) diubah: **TIDAK**
