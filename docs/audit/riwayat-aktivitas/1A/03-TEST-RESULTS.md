# 03 — TEST RESULTS (REVISI R2)

**Tahap:** 1A.6 + Revisi R1 + Revisi R2  
**Tanggal:** 30 Desember 2026  
**Versi Runtime:** PHP `8.3.33`, Laravel `12.67.0`, PHPUnit `11.5.56`, MySQL `8.0.46-0ubuntu0.22.04.6` (privat terisolasi `--skip-networking`, socket `/tmp/sipat_1a_mysql/mysqld.sock`, DB `sipat_1a_isolated_test`, `@@datadir=/tmp/sipat_1a_mysql/data/`), SQLite `3.37.2` (`:memory:`), Chrome headless `154.0.8037.57` (profil sementara terisolasi).

Seluruh perintah uji PHP dijalankan dengan `DB_URL=` kosong eksplisit dan dijaga oleh `IsolatedDatabaseGuard` (verifikasi pra-koneksi + probe PDO tulis aktual).

---

## 1. Ringkasan Eksekusi Pengujian (Revisi R2)

| Kelompok Pengujian | Lingkungan | Total | Pass | Fail | Skipped | Assertions | Status |
|---|---|---:|---:|---:|---:|---:|:---:|
| `IsolatedDatabaseGuardTest` (Unit, R1.3 + R2.3) | PHP CLI (tanpa DB) | 5 | 5 | 0 | 0 | 29 | **PASS** |
| `ActivityLogServiceTest` (Unit, R1.1–R1.2 + R2.1) | PHP CLI | 7 | 7 | 0 | 0 | 108 | **PASS** |
| `ActivityLogTest` (Feature, incl. R2.1 & R2.2: 4.999 / 5.000 / 5.001 / campuran 5.001+1) | SQLite `:memory:` | 13 | 13 | 0 | 0 | 212 | **PASS** |
| `ActivityLogTest` + `ArchiveRoleBoundaryTest` + `PemanfaatanBmdTest` + `PriorityOneRbacTest` | MySQL `8.0.46` terisolasi | 27 | 26 | 0 | 1 skipped* | 378 | **PASS** |
| Uji Mixed Collation (`general_ci` + `unicode_ci` + `0900_ai_ci`) | MySQL `8.0.46` terisolasi | 1 | 1 | 0 | 0 | — | **PASS** |
| Dashboard HTTP Smoke (`/home`, `/sipat/dashboard`, `/erandis/dashboard`, `/elabel/dashboard`, `/activities`) | MySQL `8.0.46` terisolasi | 5 | 5 | 0 | 0 | — | **PASS** |
| `npm run build` (Vite v6.4.2) | Lokal | 1 | 1 | 0 | 0 | — | **PASS** |
| Browser Halaman Penuh & Visual (R2.5: 1366 px & 390 px, light & dark, 2 endpoint detail nyata, keyboard/Escape, retry, race guard) | Chrome `154.0.8037.57` headless (profil sementara) | 15 cek UI | 15 | 0 | 0 | — | **PASS*** |

*\*`test_missing_optional_tables_are_handled_gracefully` di-skip pada MySQL dan dijaga `IsolatedDatabaseGuard::assertCurrentConnectionSafe(true)` (drop tabel hanya diizinkan pada SQLite `:memory:`).*  
*\*\*Catatan `failedRequests` pada browser test: `consoleErrors=[]`, `pageExceptions=[]` pada `/activities`. Satu entri HTTP `500` berasal dari `GET /home` pasca-login pada DB fixture UI minimal yang hanya memuat tabel aktivitas/pengguna (bukan error halaman `/activities`). Detail lengkap di [`11-TANGGAPAN-AUDIT-R2.md`](11-TANGGAPAN-AUDIT-R2.md).*

---

## 2. Reproduksi Sebelum Perbaikan R2 (Bukti Awal)

1. `sanitizeInlineText()` melewatkan `Verifikasi: token=CONTOHUJI` (nilai contoh bocor pada teks dan HTML daftar/detail).
2. `findRedactedOnlySearchExclusions()` dibatasi `5.000` kandidat sehingga hasil pencarian nilai token tersamarkan inkonsisten (`0` vs `1` / `4999` saat diuji ulang sebelum perbaikan).
3. `IsolatedDatabaseGuard` sebelumnya menerima URL sintetis yang mengalihkan SQLite `:memory:` ke file dummy bila diuji lewat `ConfigurationUrlParser`.

Seluruh tiga kasus di atas kini tertutup oleh tes permanen di `IsolatedDatabaseGuardTest`, `ActivityLogServiceTest`, dan `ActivityLogTest`.

---

## 3. Cakupan Pengujian Baru pada Revisi R2

- **R2.3 (`IsolatedDatabaseGuardTest`):** menolak `connections.*.url`, `env('DB_URL')`, konfigurasi `read`/`write` terpisah pada semua driver, ketidakcocokan hasil `ConfigurationUrlParser`, serta probe `PRAGMA database_list` SQLite berbasis file dan parameter MySQL non-privat.
- **R2.1 (`test_r2_prefix_label_does_not_bypass_inline_sanitization_in_http_responses`):** awalan kalimat (`Verifikasi: token=...`), JSON dalam deskripsi (`Payload: {"nested":{"token":"..."}}`), query string URL, teks biasa, serta payload bertingkat terverifikasi tersamarkan penuh pada daftar HTML, detail JSON, dan pencarian.
- **R2.2 (`test_r2_search_anti_oracle_remains_consistent_past_5000_candidates`):** menguji `4.999`, `5.000`, `5.001` kandidat khusus nilai rahasia (seluruhnya mengembalikan `0`), serta data campuran `5.001` rahasia + `1` kecocokan sah (mengembalikan tepat `1` hasil sah tanpa membocorkan rahasia).
- **R2.5 (Browser penuh + perbaikan race `hidden.bs.modal`):** memverifikasi seluruh 15 cek fungsional/UI, 6 tangkapan layar desktop/modal/mobile (light & dark), dan menemukan serta memverifikasi perbaikan race transisi `hidden.bs.modal` pada `resources/views/activities/index.blade.php`.
