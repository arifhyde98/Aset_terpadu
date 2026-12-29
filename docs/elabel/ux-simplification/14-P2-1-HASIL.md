# P2.1 — Laporan Penyempurnaan Beranda Arsip Bidang (R01, R02, R03)

- **Tanggal:** 28 Desember 2026
- **Basis Kode:** `1b0e673` + perubahan lokal P1, P1.1, P2A, dan P2B
- **Acuan Instruksi:** [13-REVIEW-P2-PERINTAH-P2-1.md](13-REVIEW-P2-PERINTAH-P2-1.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BELUM SIAP DIGABUNG / BELUM LANJUT P3** *(menunggu audit independen Codex pada MySQL 8, Chrome `360×800`/`1366×768`/No-JS, tes JS `arsip-unit-draft-guard.test.mjs`, serta hasil uji pemahaman petugas nyata sebelum menetapkan rancangan P3)*

---

## 1. Ringkasan Perubahan Per Temuan (R01 · R02 · R03)

- **Bukti diff khusus P2.1:** [evidence/p2-1/p2-1.diff](../../README.md#arsip-pengembangan "evidence/p2-1/p2-1.diff")

### R01 · Penyelarasan Angka Statistik dengan Tujuan Klik
- **Berkas:** `resources/views/elabel/dashboard-unit.blade.php`
- **Perbaikan:**
  1. **Kartu `Belum Digitalisasi` (`data-summary-card="digital_missing"`):** Kini menonjolkan angka utama **`$summary['digital_missing_count']`** yang cocok 100% dengan daftar tujuan `elabel.dynamic.catalog.index?digital=missing`. Keterangan diubah menjadi kalimat operasional resmi: **`"Untuk arsip fisik, unggah file bersifat opsional saat registrasi."`** (menghapus klaim *"arsip fisik tetap sah tanpa scan"*). Jumlah dokumen yang sudah memiliki file (`digital_complete_count`) dipindahkan sebagai keterangan terpisah di kartu `Seluruh Dokumen`.
  2. **Pemisahan `Lokasi & Box` vs `Arsip Keluar` (tanpa tautan bersarang):**
     - Verifikasi `ArchiveLocationController::boxesIndex()` → `ArchiveBoxQuery::forUnitWithVisibleCount()` mengonfirmasi bahwa daftar box memuat seluruh box pada `unit_id` tanpa filter aktif bawaan — **100% setara** dengan `ArchiveSummaryQuery` (`box_count`).
     - Dibuat dua kartu terpisah: **`Lokasi & Box`** (`data-summary-card="boxes"`, angka `box_count` + kapasitas total → `elabel.dynamic.unit-boxes.index`) dan **`Arsip Keluar`** (`data-summary-card="exits"`, angka `exited_documents_count` → `elabel.dynamic.exits.index?state=open`).
     - Terverifikasi `0` tautan bersarang (`//main//a//a === 0`).

### R02 · Prioritas Pekerjaan Positif, Antrean Kosong Ringkas, Keterbacaan Mobile & Kelengkapan Sumber
- **Berkas:** `resources/views/elabel/dashboard-unit.blade.php`
- **Perbaikan:**
  1. **Tugas positif di urutan awal DOM:** Tugas bernilai `> 0` (`$positiveTasks`) dirender lebih dahulu sebagai kartu utama dengan urutan prioritas ketat: **`overdue` → `pending_physical` → `pending_scan` → `open_inventories`** (jika `inventory` aktif). Tugas bernilai `0` (`$zeroTasks`) ditempatkan di bawahnya sebagai tautan ringkas (`btn-sm`) dengan badge `0` sehingga seluruh filter tetap 1-klik tanpa memenuhi layar dengan 4 kartu besar nol.
  2. **Ringkas vertikal untuk ponsel `360×800`:** Memadatkan padding/margin (`py-2 py-md-3`, `mb-2`, `p-3`, baris pencarian 1 baris horizontal, placeholder pendek `"Nomor atau perihal"` dengan label `"Cari Dokumen Arsip"` tetap terlihat) tanpa mengecilkan target sentuh `.arsip-touch-btn` (`min-height: 44px`). Menghapus duplikasi tombol `Semua Layanan` dan `Penyimpanan Fisik` di bagian bawah.
  3. **Pemeriksaan kelengkapan seluruh sumber antrean:** Setiap metrik relevan (`overdue_loans_count`, `pending_physical_loans_count`, `pending_scan_requests_count`, dan `open_inventories_count` khusus bila `$inventoryReady`) diperiksa eksplisit (`array_key_exists` & `!== null`).
     - Jika semua sumber tersedia & semua bernilai `0`: tampilkan **`"Tidak ada tugas tertunda yang terlihat untuk Anda."`** (`data-home-queue-empty="1"`).
     - Jika ada sumber yang hilang/`null`: tampilkan peringatan **`"Sebagian informasi antrean tidak tersedia saat ini. Periksa daftar layanan secara langsung."`** (`data-home-queue-incomplete="1"`), **tidak** menyatakan kosong, dan menampilkan tanda **`—`** (`data-queue-unavailable="1"`), **tidak pernah** menampilkan `0`.

### R03 · Bukti Pengujian, Pengukuran Performa & Persiapan Uji Pemahaman
- **Pengujian Otomatis (`tests/Feature/ArchiveUxSimplificationP2HomeTest.php`):**
  - Menambahkan verifikasi `services.index` JSON `total === 28` sesudah pencabutan izin sensitif (tindak lanjut catatan review Codex).
  - Menambahkan `test_p2_1_r01_summary_cards_align_numbers_labels_and_target_urls_without_nested_links` (angka berbeda untuk tiap metrik, pasangan teks + angka + `href`, kecocokan total JSON tujuan, 0 tautan bersarang).
  - Menambahkan `test_p2_1_r02_positive_tasks_first_dom_order_empty_queue_and_unavailable_sources` (urutan DOM 1 tugas positif, multi tugas positif, antrean kosong, dan sumber hilang/`null`).
- **Pengukuran Performa & Kueri:** [evidence/p2-1/perf-benchmark.txt](../../README.md#arsip-pengembangan "evidence/p2-1/perf-benchmark.txt")
- **Lembar Observasi Uji Pemahaman (Kosong):** [evidence/p2-1/lembar-observasi-uji-pemahaman-p2.md](evidence/p2-1/lembar-observasi-uji-pemahaman-p2.md) — Status: **BELUM DILAKUKAN** (siap pakai untuk 5 petugas baru & 2 admin berpengalaman, tanpa hasil simulasi).

---

## 2. Perbandingan Sebelum (P2) dan Sesudah (P2.1)

| Aspek | Sebelum (P2) | Sesudah (P2.1) |
|---|---|---|
| Kartu `Kelengkapan Digital` / `Belum Digitalisasi` | Menonjolkan `digital_complete_count` sambil membuka `?digital=missing`; teks *"arsip fisik tetap sah tanpa scan"* | Menonjolkan **`digital_missing_count`** dengan label **`Belum Digitalisasi`** → `?digital=missing`; teks *"Untuk arsip fisik, unggah file bersifat opsional saat registrasi."* (`digital_complete_count` terpisah di `Seluruh Dokumen`) |
| Kartu `Box` & `Arsip Keluar` | Digabung dalam 1 kartu menonjolkan jumlah box namun membuka `exits.index?state=open` | Dipisah menjadi 2 kartu independen: **`Lokasi & Box`** (`box_count` → `unit-boxes.index`) dan **`Arsip Keluar`** (`exited_documents_count` → `exits.index?state=open`), 0 tautan bersarang |
| Urutan Antrean di DOM | Selalu 4 kartu besar tetap (`overdue` 0 di atas meski `pending_physical` 28) | **Tugas positif (`> 0`) di urutan awal DOM** (`overdue → pending_physical → pending_scan → open_inventories`), tugas `0` diringkas jadi tautan baris kecil |
| Pesan Antrean Kosong | *"Semua permintaan sudah ditangani."* (hanya cek `has_unit` + `pending_physical`) | ***"Tidak ada tugas tertunda yang terlihat untuk Anda."*** — hanya tampil bila **seluruh** sumber relevan tersedia & `0`; sumber hilang tampil `—` + peringatan |
| Placeholder Pencarian & Ruang Mobile | *"Cari nomor register, nomor surat, atau perihal..."* + tombol bertumpuk | **`"Nomor atau perihal"`** dengan label tetap terlihat, 1 baris ringkas, target sentuh tetap `≥ 44px` |

---

## 3. Pengukuran Jumlah Kueri & Waktu Render (R03)

Pengukuran dijalankan pada SQLite terisolasi (`/tmp/p21_archive_test.sqlite`, data sintetis 30 dokumen, 30 pinjaman, 2 box, 1 sesi cek fisik terbuka, 2 putaran pemanasan + 7 putaran terukur):

| Target Pengukuran | Jumlah Kueri Aktual | Median Waktu | Min – Maks |
|---|---:|---:|---:|
| `ArchiveSummaryQuery::forUnit()` (P2.1) | **`13` kueri** | **`2,23 ms`** | `2,17 ms – 2,26 ms` |
| Render penuh `GET /elabel/dashboard` (P2.1) | **`54` kueri** | **`28,42 ms`** | `27,84 ms – 28,91 ms` |

> **Catatan Keterbatasan Pembanding:** Pengukuran waktu render langsung P1 pada mesin yang sama tidak dijalankan karena working tree aktif memuat perubahan P2.1 (tanpa mengubah/mengembalikan file lokal). Secara struktural kueri `ArchiveSummaryQuery`, 3 kueri `ArchiveLoan` pada P0/P1 telah digabung menjadi 1 kueri agregasi pada P2B/P2.1 (`−2` kueri). Waktu eksekusi aktual di MySQL 8 perlu diverifikasi pada tahap audit Codex.

---

## 4. Hasil Pengujian P2.1

| Pengujian | Status | Hasil Aktual P2.1 | Pembanding P2 |
|---|---|---|---|
| **PHPUnit `Archive\|Elabel` (SQLite terisolasi, FK ON, boolean flags `false`)** | **PASS** | **`276 / 276` tes lulus, `5.152` asersi** (`49.275s`, `123.50 MB`) | `274 / 274` (`5.110` asersi) |
| **PHPUnit `Archive\|Elabel` (MySQL 8 terisolasi)** | **NOT TESTED** | Terhalang sandbox (`ERROR 2003` pada `127.0.0.1:3306`) | `274 / 274` (`5.109` asersi — Codex) |
| **JS `tests/js/arsip-remote-select.test.mjs`** | **PASS** | **`1 / 1` lulus** (`12.34s`) | `1 / 1` lulus (`12.31s`) |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | Memerlukan biner Chrome di luar sandbox | `1 / 1` lulus (Codex) |
| **Build Frontend Terisolasi (`/tmp/p21_build_copy`, `npm run build`)** | **PASS** | **Lulus (`1.68s`)** — hash aset identik (`app-DvbQidkY.css`, `app-DvcJEp4x.js`) | Lulus (`3.23s`) |
| **PHP Lint (`php -l`) & `git diff --check`** | **PASS** | `0` syntax error, `0` whitespace warning | Bersih |
| **Browser Chrome (`360×800`, `1366×768`, No-JS, keyboard, ganti unit, draf)** | **NOT TESTED** | Biner `/opt/google/chrome/google-chrome` tidak dapat dieksekusi di dalam sandbox | `15` tangkapan layar oleh Codex |
| **Uji Pemahaman Petugas (5 baru + 2 berpengalaman)** | **NOT TESTED (Belum Dilakukan)** | Lembar observasi kosong disiapkan di `evidence/p2-1/lembar-observasi-uji-pemahaman-p2.md` | Belum dilakukan |

---

## 5. Daftar Berkas Berubah Khusus P2.1

1. `resources/views/elabel/dashboard-unit.blade.php` *(R01 & R02)*
2. `tests/Feature/ArchiveUxSimplificationP2HomeTest.php` *(R01, R02 & R03 — `+2` tes baru, `+42` asersi)*
3. `docs/elabel/ux-simplification/evidence/p2-1/p2-1.diff` *(baru)*
4. `docs/elabel/ux-simplification/evidence/p2-1/perf-benchmark.txt` *(baru)*
5. `docs/elabel/ux-simplification/evidence/p2-1/lembar-observasi-uji-pemahaman-p2.md` *(baru)*
6. `docs/elabel/ux-simplification/14-P2-1-HASIL.md` *(baru)*

*(0 perubahan pada controller, service, policy, middleware, route, database, konfigurasi, CSS/JS global, maupun modul lain; 0 pekerjaan P3–P8; 0 commit/push/deploy.)*

---

## 6. Prosedur Pembatalan (Rollback) Khusus P2.1 Saja

Untuk membatalkan hanya perubahan P2.1 sambil mempertahankan P1, P1.1, P2A, dan P2B:

```bash
git apply -R docs/elabel/ux-simplification/evidence/p2-1/p2-1.diff
```

Lalu hapus 2 metode tes baru (`test_p2_1_r01_*` & `test_p2_1_r02_*`) di `tests/Feature/ArchiveUxSimplificationP2HomeTest.php` serta sesuaikan kembali string pesan antrean kosong bila kembali ke versi P2. Tidak ada migrasi database atau perubahan aset build yang perlu dibatalkan.

---

**Pekerjaan P2.1 dihentikan di sini untuk audit independen Codex. Tidak melanjutkan ke P3 tanpa instruksi Codex.**
