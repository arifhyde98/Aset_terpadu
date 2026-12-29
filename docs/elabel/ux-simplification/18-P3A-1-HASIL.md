# P3A.1 — Hasil Perbaikan Prototipe Pembanding Registrasi Arsip

- **Tanggal:** 28 Desember 2026
- **Acuan Instruksi:** [17-REVIEW-P3A-PERINTAH-P3A-1.md](17-REVIEW-P3A-PERINTAH-P3A-1.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT CODEX** *(belum ada izin P3B, 0 perubahan pada aplikasi existing/database/aturan Git, 0 commit/push/deployment, lembar uji manusia tetap kosong tanpa memilih pemenang)*

---

## 1. Ringkasan Perbaikan P3A.1

### 1.1 Pembatalan Hasil Simpan Kedaluwarsa & Snapshot Tervalidasi
- **Berkas:** [prototype-p3a/assets/p3a-ui.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-ui.js")
- **Perbaikan:**
  1. Menambahkan `pendingSubmitTimer`, token `submitEpoch`, dan fungsi `cancelPendingSubmit()` yang dipanggil oleh `resetDraft()` maupun saat meninggalkan draf. Timer dibatalkan dengan `clearTimeout` dan callback lama langsung diabaikan apabila `myEpoch !== submitEpoch`.
  2. Mengambil snapshot tidak-berubah (`snapshotState`, `snapshotUnit`, `snapshotRole`) sebelum menjadwalkan timer `450 ms`, sehingga callback tidak lagi membaca `state` hidup yang dapat berubah.
  3. Menambahkan `setSubmittingLock(true/false)` selama simulasi berlangsung untuk mengunci pemilih unit, pemilih peran, seluruh kontrol formulir, serta perpindahan langkah wizard — sambil tetap menjaga tombol **Reset** (`#btnResetSim`) selalu aktif agar petugas dapat membatalkan simulasi simpan kapan saja.

### 1.2 Lampiran Sintetis Sepenuhnya & Perlindungan Kirim URL
- **Berkas:** [variasi-a-satu-halaman.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-a-satu-halaman.html"), [variasi-b-tiga-langkah.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-b-tiga-langkah.html"), [tanpa-js-statis.html](../../README.md#arsip-pengembangan "prototype-p3a/tanpa-js-statis.html"), [p3a-engine.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-engine.js"), [p3a-ui.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-ui.js")
- **Perbaikan:**
  1. Menghapus total `<input type="file">` pada ketiga halaman dan menghapus cabang `local-input` serta pembacaan ukuran berkas lokal pada JS.
  2. Mengganti dengan pemilih lampiran sintetis `#archiveMockFileSelect` yang memuat contoh PDF (`latihan-surat-tugas-001.pdf`, `latihan-sk-penghapusan-2026.pdf`) dan gambar JPG (`latihan-scan-halaman1.jpg`) dari `P3A_DATA.mockFiles`, lengkap dengan tombol **Hapus** (`#btnClearFile`) dan validasi fokus langsung ke `#archiveMockFileSelect`.
  3. **Perlindungan URL saat JS gagal / nonaktif:**
     - Pada Variasi A & B: tombol `#btnSubmitSimulation` disetel `disabled` di HTML statis (diaktifkan oleh `p3a-ui.js` saat siap) dan input teks/select tidak menyerialisasi parameter ke query string.
     - Pada `tanpa-js-statis.html`: tidak memakai `method="get"` maupun tombol `type="submit"`, sehingga halaman murni menjadi ilustrasi statis tanpa risiko nilai formulir keluar ke bilah alamat browser.

### 1.3 Penyederhanaan Tampilan Awal Mobile (`360×800`) yang Setara untuk A & B
- **Berkas:** [sipat-p3a.css](../../README.md#arsip-pengembangan "prototype-p3a/assets/sipat-p3a.css"), [variasi-a-satu-halaman.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-a-satu-halaman.html"), [variasi-b-tiga-langkah.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-b-tiga-langkah.html"), [tanpa-js-statis.html](../../README.md#arsip-pengembangan "prototype-p3a/tanpa-js-statis.html")
- **Perbaikan:**
  1. Memadatkan pita simulasi menjadi 1 baris ringkas pada layar ponsel (`Simulasi pelatihan — data tidak disimpan` + lencana `VARIASI A` / `VARIASI B`).
  2. Menyatukan topbar dan kepala halaman (menghapus judul & tombol kembali yang berulang) menjadi 1 bilah terpadu yang identik pada Variasi A dan Variasi B: nama variasi, lencana unit aktif ringkas, tombol **Reset** (`min-height: 44px`), dan tombol **Pengaturan** (`min-height: 44px`, `aria-expanded`) yang membuka laci `#simSettingsDrawer`.
  3. Memindahkan pengalih Unit Simulasi, Peran Simulasi, tautan `Ringkasan Prototipe` (`#btnSimLeave`), dan navigasi antarvariasi ke dalam laci `#simSettingsDrawer` (tertutup secara bawaan).
  4. Seluruh target sentuh (`.sipat-header-btn`, `.btn`, `.form-select`, `.form-input`, `.wizard-step-btn`) dipertahankan `>= 44px` agar label **Jenis Arsip** dan kontrol `#archiveTypeSelect` langsung terlihat utuh sebelum menggulir pada layar `360×800`.

### 1.4 Pengujian Otomatis yang Dapat Dijalankan Ulang
Seluruh skrip tersimpan di [`prototype-p3a/tests/`](../../README.md#arsip-pengembangan "prototype-p3a/tests/") tanpa dependensi npm eksternal (hanya Node.js `>= 22`):
- **Panduan & Perintah:** [prototype-p3a/tests/README.md](../../README.md#arsip-pengembangan "prototype-p3a/tests/README.md")
- **Tes Logika & Statis:** [prototype-p3a/tests/test-logic.mjs](../../README.md#arsip-pengembangan "prototype-p3a/tests/test-logic.mjs")
- **Tes DOM & Interaksi Nyata:** [prototype-p3a/tests/test-dom-interactions.mjs](../../README.md#arsip-pengembangan "prototype-p3a/tests/test-dom-interactions.mjs")
- **Tes Viewport & Tangkapan Layar Chrome (untuk verifikasi Codex):** [prototype-p3a/tests/test-chrome-viewport.mjs](../../README.md#arsip-pengembangan "prototype-p3a/tests/test-chrome-viewport.mjs")

---

## 2. Hasil Pengujian P3A.1

Bukti log tersimpan pada [`evidence/p3a-1/`](../../README.md#arsip-pengembangan "evidence/p3a-1/") (`test-logic.log`, `test-dom-interactions.log`, `test-chrome-viewport.log`).

| Kategori & Skenario | Variasi | Status | Bukti / Hasil Aktual |
|---|---|---|---|
| **Tes Logika & Audit Statis** (`test-logic.mjs`: 0 URL eksternal, 0 `fetch`/`XHR`, 0 storage permanen, 0 `<input type="file">`, 0 `local-input`, 0 `POST`/`method="get"`, aturan Fisik/Elektronik/Gabungan, prasyarat box vs filter kosong, box mismatch, map hilang, sensitif, ganti unit) | A, B, Tanpa JS | **PASS** | **`3 / 3` subtest lulus (`78.80 ms`)** — [test-logic.log](../../README.md#arsip-pengembangan "evidence/p3a-1/test-logic.log") |
| **Simpan → Reset dalam `50 ms` → tunggu `650 ms`** (tidak ada panel sukses, nomor register, data lama, atau tombol terkunci; `savedSeq === 0`) | A & B | **PASS** | Lulus untuk Variasi A (`717.4 ms`) dan Variasi B (`710.5 ms`) — [test-dom-interactions.log](../../README.md#arsip-pengembangan "evidence/p3a-1/test-dom-interactions.log") |
| **Simpan → Reset `50 ms` → Simpan draf baru segera + klik ganda + Input Arsip Berikutnya** (tepat 1 hasil sah untuk draf baru, unit/peran terkunci saat simpan) | A & B | **PASS** | Lulus untuk Variasi A (`718.0 ms`) dan Variasi B (`735.1 ms`) |
| **Lampiran sintetis (PDF & JPG), tombol Hapus, fokus validasi ke `#archiveMockFileSelect`, batal & setujui ganti jenis** | A & B | **PASS** | Lulus untuk Variasi A (`11.7 ms`) dan Variasi B (`10.0 ms`) |
| **Navigasi Wizard (`Enter` 1→2→3, `Kembali` jaga nilai tanpa simpan, batal tinggalkan draf)** | B | **PASS** | Lulus (`7.1 ms`) — total **`7 / 7` tes DOM lulus (`2.98 s`)** |
| **Chrome Visual & Pengukuran Batas Bawah `Jenis Arsip` (`360×800` & `1366×768`)** (`test-chrome-viewport.mjs`) | A, B, Tanpa JS | **NOT TESTED** | Biner Chrome/Chromium tidak dapat dieksekusi di sandbox — [test-chrome-viewport.log](../../README.md#arsip-pengembangan "evidence/p3a-1/test-chrome-viewport.log"). Skrip siap dijalankan langsung oleh Codex. |
| **Uji Pengguna Manusia (5 pemula + 2 admin, urutan A/B & B/A)** | A vs B | **NOT TESTED (Belum Dilakukan)** | Lembar observasi pada [16-P3A-HASIL.md](16-P3A-HASIL.md) tetap kosong; tidak ada pemilihan pemenang. |
| **Whitespace & Kebersihan Diff (`git diff --check`)** | Semua | **PASS** | Bersih (`0` peringatan). |

---

## 3. Catatan P3B yang Dipertahankan

- Kolom `opd_id` dan `keterangan` **tetap tidak ditambahkan** pada prototipe (selaras dengan formulir aktif `create.blade.php`).
- Evaluasi kueri `$opds` di `ArchiveCatalogController::create()` serta penyelarasan pesan izin `terbatas` vs `rahasia`/`sangat_rahasia` pada `ArchiveCatalogController::store()` tetap dicatat sebagai bahan keputusan fase **P3B** (tanpa mengubah otorisasi maupun menjanjikan hak membuka detail dokumen sensitif setelah simpan).

---

## 4. Daftar Berkas Berubah & Baru Khusus P3A.1

**Diperbarui (hanya dalam `prototype-p3a/`):**
1. `docs/elabel/ux-simplification/prototype-p3a/assets/p3a-engine.js`
2. `docs/elabel/ux-simplification/prototype-p3a/assets/p3a-ui.js`
3. `docs/elabel/ux-simplification/prototype-p3a/assets/sipat-p3a.css`
4. `docs/elabel/ux-simplification/prototype-p3a/index.html`
5. `docs/elabel/ux-simplification/prototype-p3a/variasi-a-satu-halaman.html`
6. `docs/elabel/ux-simplification/prototype-p3a/variasi-b-tiga-langkah.html`
7. `docs/elabel/ux-simplification/prototype-p3a/tanpa-js-statis.html`

**Baru:**
8. `docs/elabel/ux-simplification/prototype-p3a/tests/README.md`
9. `docs/elabel/ux-simplification/prototype-p3a/tests/test-logic.mjs`
10. `docs/elabel/ux-simplification/prototype-p3a/tests/test-dom-interactions.mjs`
11. `docs/elabel/ux-simplification/prototype-p3a/tests/test-chrome-viewport.mjs`
12. `docs/elabel/ux-simplification/evidence/p3a-1/test-logic.log`
13. `docs/elabel/ux-simplification/evidence/p3a-1/test-dom-interactions.log`
14. `docs/elabel/ux-simplification/evidence/p3a-1/test-chrome-viewport.log`
15. `docs/elabel/ux-simplification/18-P3A-1-HASIL.md`

*(0 perubahan pada aplikasi existing, controller, policy, request, database, konfigurasi, atau aturan Git; 0 pekerjaan P3B; 0 commit/push/deploy.)*

---

**Pekerjaan P3A.1 dihentikan di sini untuk audit independen dan keputusan Codex.**
