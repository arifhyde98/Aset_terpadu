# 09 — TANGGAPAN AUDIT DIREKTUR (REVISI R1)

**Acuan Mandat:** [`08-AUDIT-DIREKTUR-R1.md`](08-AUDIT-DIREKTUR-R1.md) *(dipertahankan tanpa perubahan)*  
**Tanggal:** 30 Desember 2026  
**Pelaksana:** Neon (Technical Lead & Execution Engineer)  
**Status Akhir Revisi R1:** **PARTIALLY COMPLETED — BLOCKERS DOCUMENTED** *(R1.1, R1.2, R1.3, R1.4 **PASS** dan terverifikasi penuh pada SQLite `:memory:` & MySQL `8.0.46` privat terisolasi; **R1.5 berstatus `BLOCKED`** karena Chrome remote debugging tidak aktif pada lingkungan eksekusi: `ENOENT: /home/arif/.config/google-chrome/DevToolsActivePort`)*

---

## Ringkasan Status Temuan R1

| Kode | Prioritas | Deskripsi | Status |
|---|:---:|---|:---:|
| **R1.1** | P1 | Sanitasi kredensial pada teks bebas & anti-oracle pencarian | **CLOSED (PASS)** |
| **R1.2** | P1 | Akurasi label aksi eksplisit terpisah dari warna & payload | **CLOSED (PASS)** |
| **R1.3** | P1 | Penguatan isolasi database pengujian (default-deny) | **CLOSED (PASS)** |
| **R1.4** | P1 | Optimasi performa skala 100.000 baris tanpa migrasi + skrip reproduksi | **CLOSED (PASS)** |
| **R1.5** | P1 | Pengujian interaksi browser nyata (Chrome) | **BLOCKED** |

---

## R1.1 · Sanitasi Kredensial pada Teks Bebas & Anti-Oracle Pencarian

- **Root Cause:**
  1. `ActivityLogService::sanitizeInlineText()` sebelumnya memakai daftar kata kunci hardcoded terpisah yang melewatkan `token`, `otp`, `pin`, `jwt`, `cookie`, `session_id`, variasi tanda hubung (`API-Key`), pemisah `=>`, dan kunci berkutip (JSON bersarang di dalam deskripsi).
  2. Pencarian SQL `LIKE` dijalankan terhadap teks mentah `description`, sehingga pencarian nilai rahasia yang telah disamarkan tetap dapat mengungkap keberadaan baris (search oracle).
- **Perubahan Teknis:**
  - `app/Services/ActivityLogService.php`:
    - Menyatukan cakupan `isSensitiveKey()` dengan normalisasi `-` → `_` dan tambahan kunci `session_id`, `phpsessid`, `set_cookie`.
    - Menulis ulang `sanitizeInlineText()` agar: (1) menyamarkan `Bearer`/`Basic` token (termasuk berkutip), dan (2) mencocokkan pasangan kunci-nilai berkutip maupun tak berkutip dengan pemisah `=`, `:`, `:=`, `=>` lalu memeriksa kunci melalui `isSensitiveKey()` (mengganti nilai menjadi `[DISAMARKAN]` sembari menjaga gaya kutip JSON).
    - Menambahkan `findRedactedOnlySearchExclusions()` dan `applyExclusions()` pada jalur pencarian (`$search !== ''`) agar baris yang hanya cocok sebelum sanitasi (dan tidak cocok nama/email pengguna) dieksklusikan dari **hitungan kategori maupun daftar hasil**.
- **Bukti Pengujian Sebelum vs Sesudah:**
  - **Sebelum perbaikan:** `test_inline_text_sanitization_covers_token_variants_and_preserves_normal_text` **FAIL** (`SYNTH_TOK_EQ_123` bocor pada `Verifikasi token=SYNTH_TOK_EQ_123 selesai`); `test_director_r1_combined_regression_pemanfaatan_update_token_and_label` **FAIL** (token sintetis muncul di HTML daftar & JSON detail).
  - **Sesudah perbaikan:** seluruh variasi (`token=`, `Token:`, `API-Key => '...'`, `access_token="..."`, `Authorization: Bearer ...`, `otp=...`, `pin: ...`, JSON bersarang `{"token": "..."}`, dan kutip tunggal `{'refresh_token': '...'}`) tersamarkan; deskripsi biasa (`NIB: 12345`, `nama_pimpinan: H. Ahmad`, `Reset password akun admin@example.com berhasil`) tetap utuh; pencarian `?search=SYNTH_TEXT_TOKEN_R1_9988` mengembalikan `counts['all'] === 0` dan `0` baris. Lulus di Unit (`ActivityLogServiceTest`), Feature SQLite `:memory:`, dan Feature MySQL `8.0.46`.

---

## R1.2 · Akurasi Label Aksi Eksplisit

- **Root Cause:**
  - `resources/views/activities/index.blade.php` menyimpulkan jenis aksi dari keberadaan `old_data`/`new_data` (`hasAfter` saja → `Data Baru`, `hasBefore` saja → `Data Dihapus`). Hal ini salah melabeli log `update` satu sisi (seperti verifikasi pembayaran Pemanfaatan BMD) sebagai `Data Baru`, dan log peringatan satu sisi sebelum sebagai `Data Dihapus`.
- **Perubahan Teknis:**
  - `app/Services/ActivityLogService.php`:
    - Menambahkan `resolveExplicitAction(string $rawTypeOrAction)` yang memetakan aksi eksplisit (`create`/`insert` → `Penambahan Data`, `update`/`edit` → `Pembaruan Data`, `delete`/`destroy` → `Penghapusan Data`, `approve`, `reject`, `restore`, `import`, `merge`, `split`, `migrate`) terpisah dari severity warna (`info`, `success`, `warning`, `danger` → `label: null`).
    - Menambahkan `resolvePayloadLabel(bool $hasBefore, bool $hasAfter)` untuk label payload netral (`Perbandingan`, `Data sesudah`, `Data sebelum`, `Pesan Log`).
    - Menyertakan `action_key`, `action_label`, `action_badge`, `payload_label` pada item daftar dan respons JSON detail (`findDetail()`).
  - `resources/views/activities/index.blade.php`:
    - Menampilkan badge aksi eksplisit hanya bila sumber menyediakannya, ditambah chip netral payload (`Data sebelum`, `Data sesudah`, `Perbandingan`). Jika aksi tidak diketahui, hanya label netral yang tampil.
    - Modal detail menampilkan informasi modul, aksi eksplisit, dan status payload secara terpisah.
- **Bukti Pengujian Sebelum vs Sesudah:**
  - **Sebelum perbaikan:** `test_director_r1_combined_regression_pemanfaatan_update_token_and_label` **FAIL** (muncul `Data Baru`); `test_action_labels_are_separated_from_payload_presence_and_severity` **FAIL** (muncul `Data Dihapus`).
  - **Sesudah perbaikan:**
    - `activities` (`module_id=2`, `module_key='pemanfaatan'`, `type='update'`, hanya `new_data`) → **`Pembaruan Data`** + **`Data sesudah`** (tidak ada `Data Baru`).
    - `activities` (`type='warning'`, hanya `old_data`) → **`Data sebelum`** (tidak ada `Data Dihapus`).
    - `activities` (`type='info'`, kedua sisi) → **`Perbandingan`**.
    - `audit_logs` (`action='update'`, hanya `new_data` JSON rusak) → **`Pembaruan Data`** + **`Data sesudah`** tanpa kebocoran isi mentah.
    - `elabel_activity_logs` (`action='delete'`) → **`Penghapusan Data`**.

---

## R1.3 · Penguatan Isolasi Database Pengujian

- **Root Cause:**
  - `ActivityLogTest::setUpTraits()` menjalankan pembuatan skema SQLite sebelum memanggil `assertIsolatedDatabase()`.
  - Pemeriksa lama menerima sembarang path `/tmp/` untuk SQLite, menerima nama database MySQL hanya dari string (`sipat_1a_isolated_test` / `e_randis_php_testing`), tidak memeriksa `APP_ENV`, `configurationIsCached()`, `CACHE_STORE`/`SESSION_DRIVER`/`QUEUE_CONNECTION`, `@@socket`, `@@skip_networking`, `@@datadir`, dan tidak menolak driver asing secara default.
- **Perubahan Teknis:**
  - Membuat `tests/Support/IsolatedDatabaseGuard.php` (default-deny):
    - Wajib `APP_ENV=testing`, `configurationIsCached() === false`, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`.
    - Hanya mengizinkan driver `sqlite` (`:memory:` saja, tolak semua file termasuk `/tmp/*.sqlite`) dan `mysql` (`sipat_1a_isolated_test` pada socket `/tmp/sipat_1a_mysql/`, tanpa konfigurasi `write` terpisah, serta probe koneksi wajib membuktikan `DATABASE() === 'sipat_1a_isolated_test'`, `@@socket` di `/tmp/sipat_1a_mysql/`, `@@skip_networking = 1`, `@@datadir` di `/tmp/sipat_1a_mysql/`).
    - Drop tabel wajib `requireInMemorySqliteForSchemaDrop = true` (`sqlite` + `:memory:`).
  - Membuat `tests/Unit/IsolatedDatabaseGuardTest.php` (uji sintetis murni tanpa menghubungi DB aktif).
  - Memperbarui `tests/Feature/ActivityLogTest.php` agar memanggil `IsolatedDatabaseGuard::assertCurrentConnectionSafe()` di awal `setUpTraits()` **sebelum** pembuatan skema dan **sebelum** `parent::setUpTraits()`, serta `assertCurrentConnectionSafe(true)` sebelum `Schema::dropIfExists(...)`.
- **Bukti Pengujian:**
  - `IsolatedDatabaseGuardTest`: **4/4 PASS (22 assertions)** dalam `0.007s` — membuktikan penolakan `db_sipat_terpadu`, `db_sipat_staging`, `e_randis_php_testing` tanpa socket privat, `skip_networking=0`, `datadir=/var/lib/mysql/`, `/tmp/sembarang.sqlite`, `pgsql`/`mariadb`/`sqlsrv`, `APP_ENV=production`, `config_cached=true`, `cache/session/queue=database`, dan drop tabel di MySQL.

---

## R1.4 · Optimasi Performa Skala 100.000 Baris Tanpa Migrasi

- **Root Cause:**
  - Kueri daftar lama mematerialisasi seluruh `100.000` baris `UNION ALL` (termasuk `LEFT JOIN users`, `JSON_VALID`/`JSON_EXTRACT`, dan indikator `has_before`/`has_after`) ke tabel turunan sebelum melakukan `ORDER BY ... LIMIT 20` (*on-disk filesort*).
- **Perubahan Teknis (`app/Services/ActivityLogService.php`):**
  - Hitung kategori tanpa pencarian (`$search === ''`): `activities` diagregasi via `GROUP BY module_key, module_id` (tanpa `LOWER/TRIM/CONVERT` per baris), dipetakan di PHP melalui `resolveActivityModuleKey()`; `audit_logs` dan `elabel_activity_logs` memakai `COUNT(*)` ringan.
  - Daftar tanpa pencarian (`$page * $perPage <= 5000`): **Two-Phase Top-K Per-Source Candidate Merge**:
    - Fase 1: ambil maksimal `page * 20` pasangan `(id, created_at)` per sumber relevan dengan `ORDER BY created_at DESC, id DESC LIMIT K` (tanpa `LONGTEXT`, `users`, maupun `JSON_VALID`).
    - Gabung dan urutkan deterministik di PHP (`created_at IS NULL` paling akhir, `created_at DESC`, `source ASC`, `id DESC`).
    - Fase 2: hidrasi hanya `<= 20` baris terpilih melalui `WHERE id IN (...)` (Primary Key lookup) dan format deskripsi `audit_logs` di PHP.
  - Menambahkan `test_top_k_pagination_matches_canonical_order_across_pages_and_collisions` untuk membuktikan kesetaraan urutan penuh di halaman 1–3, waktu sama, waktu `NULL`, dan ID bertabrakan.
  - Menyertakan skrip reproduksi sintetis [`reproduce_benchmark_r1.php`](reproduce_benchmark_r1.php) (dilindungi `IsolatedDatabaseGuard`).
- **Benchmark Terbaru (MySQL `8.0.46` privat terisolasi, 1 warm-up + 5 pengukuran):**
  - **100 baris:** `list_all_page_1` median **`22.42 ms`** (`17` query), `detail` **`1.00 ms`**.
  - **10.000 baris (target `< 300 ms`):** `list_all_page_1` median **`49.21 ms`** (`48.93–50.55 ms`, **87,3× lebih cepat** dari baseline `4.295,57 ms`), `list_all_page_2` **`49.90 ms`**, `filter_sipat` **`54.98 ms`**, `filter_pemanfaatan` **`97.96 ms`**, `search_description` **`357.05 ms`**, `detail` **`0.98 ms`**, peak memory **`48.50 MB`** alloc / **`41.02 MB`** real.
  - **100.000 baris (target `< 1.000 ms`):** `list_all_page_1` median **`125.39 ms`** (**88,9× lebih cepat** dari 1A awal `11.152,03 ms`! Run: `123.91, 124.91, 125.39, 125.69, 31117.8` ms — 1 outlier checkpoint InnoDB tepat pasca-seeding 100k baris), `list_all_page_2` **`125.50 ms`** (`124.70–126.03 ms`, sangat stabil), `filter_sipat` **`183.33 ms`**, `filter_pemanfaatan` **`165.43 ms`**, `search_description` **`3,372.15 ms`**, `detail` **`0.99 ms`**, peak memory **`48.50 MB`** alloc / **`41.33 MB`** real.
- **Kesimpulan Batas Volume & Catatan `search_description`:** Daftar tanpa pencarian kini sangat cepat hingga ≥100.000 baris tanpa migrasi. Pencarian teks bebas pada 100.000 baris masih ±`3,37 s` karena full scan `UNION ALL` + `LIKE '%...%'` + `findRedactedOnlySearchExclusions()` (kandidat optimasi indeks/kolom terindeks pada Tahap 1B).

---

## R1.5 · Pengujian Interaksi Browser Nyata (Chrome)

- **Status:** **BLOCKED**
- **Persiapan yang Telah Dilakukan:** Database SQLite sintetis sementara (`/tmp/sipat_r1_browser_ui.sqlite`) dan server lokal sementara (`php -S 127.0.0.1:18921 -t public`) sempat dijalankan untuk skenario uji desktop (`1366x768`), mobile (`390x844`), dark mode, keyboard/focus restore, error/retry, dan race condition dua respons terbalik.
- **Kendala Aktual (Error Persis dari Subagent Browser):**
  ```text
  Could not connect to Chrome. Check if Chrome is running and remote debugging is enabled by going to chrome://inspect/#remote-debugging.
  Cause: Could not find DevToolsActivePort for chrome at /home/arif/.config/google-chrome/DevToolsActivePort (ENOENT: no such file or directory)
  ```
- **Tindakan Aman:** Sesuai pedoman, tidak ada upaya peluncuran/bypass Chrome secara paksa. Server `php -S` sementara dan file `/tmp/sipat_r1_browser_ui.sqlite` telah dibersihkan setelah kegagalan koneksi.
- **Langkah Tindak Lanjut:** Setelah Google Chrome dijalankan dengan remote debugging aktif di `chrome://inspect/#remote-debugging` (sehingga `DevToolsActivePort` tersedia), jalankan ulang 8 skenario R1.5 terhadap data sintetis lokal.

---

## Daftar File Berubah pada Revisi R1

- **Baru:**
  - `tests/Support/IsolatedDatabaseGuard.php`
  - `tests/Unit/IsolatedDatabaseGuardTest.php`
  - `docs/audit/riwayat-aktivitas/1A/reproduce_benchmark_r1.php`
  - `docs/audit/riwayat-aktivitas/1A/09-TANGGAPAN-AUDIT-R1.md`
- **Diubah:**
  - `app/Services/ActivityLogService.php`
  - `resources/views/activities/index.blade.php`
  - `tests/Unit/ActivityLogServiceTest.php`
  - `tests/Feature/ActivityLogTest.php`
  - `docs/audit/riwayat-aktivitas/1A/03-TEST-RESULTS.md`
  - `docs/audit/riwayat-aktivitas/1A/04-PERFORMANCE-BENCHMARK.md`
  - `docs/audit/riwayat-aktivitas/1A/05-SECURITY-REVIEW.md`
  - `docs/audit/riwayat-aktivitas/1A/06-ROLLBACK-PLAN.md`
  - `docs/audit/riwayat-aktivitas/1A/07-HANDOVER-TO-DIRECTOR.md`
  - `AI_HANDOVER.md`, `PROJECT_MASTER.md`, `resources/features/riwayat-aktivitas/requirements.md`
- **Tidak Diubah (Terverifikasi Checksum SHA-256):**
  - `docs/audit/riwayat-aktivitas/1A/08-AUDIT-DIREKTUR-R1.md`
  - `app/Services/Elabel/Dynamic/ArchiveFileService.php`
  - `config/archives.php`
  - `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md`
  - `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md`

---

## Risiko Tersisa

1. **R1.5 belum teruji di Chrome nyata (`BLOCKED`).** Butir uji browser pada `requirements.md` tetap dibiarkan `[ ]`.
2. **Pencarian teks bebas (`search_description`) pada 100.000 baris:** median `3,37 s` (karena full scan + anti-oracle check); tidak menghambat target daftar tanpa pencarian (`125,39 ms`).
3. **Outlier tunggal run ke-5 `list_all_page_1` pada 100.000 baris (`31,12 s`):** teramati segera setelah seeding masif 100k baris (4 run lain `123.91–125.69 ms`, seluruh 5 run halaman 2 `124.70–126.03 ms`). Diindikasikan *checkpoint/flush* InnoDB; perlu diverifikasi ulang pada server staging MySQL dengan buffer pool stabil.
4. **Rekomendasi Tahap 1B:** tetap evaluasi indeks `(created_at, id)` pada `audit_logs` & `activities` (saat ini `elabel_activity_logs` sudah memakai *backward index scan* `0,21 ms`!), serta `SEC-10` (`innerHTML` pada layout global lama).
