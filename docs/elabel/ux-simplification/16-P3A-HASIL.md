# P3A — Hasil Koreksi Tes R01 & Prototipe Pembanding Registrasi Arsip

- **Tanggal:** 28 Desember 2026
- **Basis Kode:** `1b0e673` + pekerjaan lokal P1, P1.1, P2A, P2B, dan P2.1
- **Acuan Instruksi:** [15-REVIEW-P2-1-PERINTAH-P3A.md](15-REVIEW-P2-1-PERINTAH-P3A.md)
- **Status:** **SELESAI DI LINGKUNGAN PENGEMBANGAN — BERHENTI MENUNGGU AUDIT & KEPUTUSAN CODEX** *(belum ada izin P3B, tidak ada perubahan aplikasi production, tidak ada commit/push/deployment, dan belum memilih pemenang desain sebelum bukti uji manusia)*

---

## 1. Bagian Terpisah — Koreksi Tes R01 P2.1 & Verifikasi Regresi

Sesuai instruksi dokumen 15 bagian *"Koreksi tes P2.1 sebelum prototipe"*, koreksi hanya dilakukan pada berkas tes [`tests/Feature/ArchiveUxSimplificationP2HomeTest.php`](../../../tests/Feature/ArchiveUxSimplificationP2HomeTest.php) tanpa mengubah kode aplikasi, kueri, maupun data production.

### 1.1 Perubahan pada Tes R01
1. **Data uji alur pengeluaran resmi:** Dokumen `REG-R01-5` kini dibuat sebagai arsip fisik pada box valid (`$ctx['boxA']`) lalu dikeluarkan melalui endpoint resmi `POST /elabel/dynamic/items/{item}/exit` (`elabel.dynamic.items.exit`) oleh aktor berizin (`$ctx['officerSingle']` dengan header `X-Archive-Unit-Id`), sehingga catatan `ArchiveExit` dan status `lifecycle = 'keluar'` terbentuk secara transaksional.
2. **Pembacaan elemen angka utama secara spesifik:** Asersi tidak lagi mencocokkan teks gabungan seluruh kartu. Helper `$readCard` membaca label dari `.fw-semibold` dan angka utama khusus dari `.fs-4` sehingga angka di keterangan (`<small>`) tidak dapat memenuhi asersi secara tidak sengaja.
3. **Pembandingan 1-ke-1 seluruh kartu terhadap daftar tujuan:**
   - `documents` (`5`) === `GET catalog.index` JSON `total` (`5`)
   - `active_loans` (`1`) === `GET services.index?jenis_layanan=pinjam_fisik&status=approved` JSON `total` (`1`)
   - `digital_missing` (`2`) === `GET catalog.index?digital=missing` JSON `total` (`2`)
   - `boxes` (`3 box` → `3`) === `count(GET unit-boxes.index JSON data)` (`3`)
   - `exits` (`1`) === `GET exits.index?state=open` JSON `total` (`1`)

### 1.2 Hasil Pengujian Regresi Terisolasi
Pengujian dijalankan pada basis data SQLite terisolasi (`/tmp/p3a_archive_test.sqlite`, `DB_FOREIGN_KEYS=true`, `PRAGMA foreign_key_check = 0`, seluruh flag `ARSIP_BIDANG_*=false`, lalu file `/tmp` dihapus kembali). Tidak ada migrasi pada database existing.

| Pengujian | Status | Hasil Aktual | Catatan |
|---|---|---|---|
| **R01 & Alur Pengeluaran Normal** (`ArchiveUxSimplificationP2HomeTest` + `ArchiveUxV3P1ConsistencyTest`) | **PASS** | **`8 / 8` tes lulus, `196` asersi (`3.611s`)** | Alur resmi `items.exit` selaras 100% dengan kartu `Arsip Keluar` dan daftar `exits.index?state=open` (`1 === 1`). |
| **Regresi Penuh `Archive\|Elabel` (SQLite terisolasi, env bersih)** | **PASS** | **`276 / 276` tes lulus, `5.175` asersi (`50.413s`, `123.50 MB`)** | Naik `+23` asersi dibanding P2.1 (`5.152`) karena verifikasi ketat 5 kartu R01. |
| **Regresi Penuh `Archive\|Elabel` (MySQL 8 terisolasi)** | **NOT TESTED** | — | Terhalang sandbox (`127.0.0.1:3306` tidak dapat diakses dari sandbox). |
| **JS `tests/js/arsip-remote-select.test.mjs`** | **PASS** | **`1 / 1` lulus (`12.34s`)** | Semua skenario `service`, `movement`, `upload` lulus. |
| **JS `tests/js/arsip-unit-draft-guard.test.mjs`** | **NOT TESTED** | — | Membutuhkan biner Chrome/Chromium di luar sandbox. |
| **PHP Lint (`php -l`) & `git diff --check`** | **PASS** | `0` galat sintaks, `0` peringatan whitespace | Bersih. |

---

## 2. Audit Kode Registrasi Eksisting & Pemetaan Input

Sumber kode yang diaudit:
- Rencana utama: [analisis-penyederhanaan-manajemen-arsip.md](../analisis-penyederhanaan-manajemen-arsip.md)
- Formulir aktif: [`resources/views/elabel/dynamic/catalog/create.blade.php`](../../../resources/views/elabel/dynamic/catalog/create.blade.php)
- Validasi request: [`app/Http/Requests/Elabel/Dynamic/RegisterArchiveItemRequest.php`](../../../app/Http/Requests/Elabel/Dynamic/RegisterArchiveItemRequest.php)
- Controller: [`app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php`](../../../app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php) (`create`, `store`)
- Layanan transaksi: [`app/Services/Elabel/Dynamic/ArchiveRegistrationService.php`](../../../app/Services/Elabel/Dynamic/ArchiveRegistrationService.php)
- Kebijakan izin: [`app/Policies/Elabel/Dynamic/ArchiveItemPolicy.php`](../../../app/Policies/Elabel/Dynamic/ArchiveItemPolicy.php)
- Tes terkait: `ArchiveRegistrationTest.php`, `ArchiveRegistrationLocationTest.php`, `ArchiveSensitiveOperationsTest.php`

### 2.1 Tabel Pemetaan Input Aktif vs Variasi A & Variasi B

| Nama Input (`name`) | Label | Aturan Wajib (Kode) | Kondisi Ditampilkan | Lokasi Variasi A (Satu Halaman) | Lokasi Variasi B (3 Langkah) |
|---|---|---|---|---|---|
| `_archive_unit_id` | Unit Aktif *(hidden)* | Wajib sesuai konteks unit | Tersembunyi di form; unit ditampilkan di header | Header & pengalih Unit Simulasi | Header & pengalih Unit Simulasi |
| `archive_type_id` | Jenis Arsip | **Wajib** (aktif & milik unit) | Selalu tampil | Bagian 1 · Identitas & Info Khusus | Langkah 1 · Identitas & Info Khusus |
| `medium` | Bentuk Dokumen | **Wajib** (`fisik`, `elektronik`, `keduanya`) | Selalu tampil | Bagian 1 · Kartu pilihan radio | Langkah 1 · Kartu pilihan radio |
| `nomor_dokumen` | Nomor Dokumen | **Wajib** (`string`, maks `150`) | Selalu tampil | Bagian 1 · Identitas & Info Khusus | Langkah 1 · Identitas & Info Khusus |
| `tahun_dokumen` | Tahun Dokumen | Opsional (`integer`, `1900–2100`, default tahun berjalan) | Selalu tampil | Bagian 1 · Identitas & Info Khusus | Langkah 1 · Identitas & Info Khusus |
| `nama_dokumen` | Nama / Perihal Dokumen | **Wajib** (`string`, maks `255`) | Selalu tampil | Bagian 1 · Identitas & Info Khusus | Langkah 1 · Identitas & Info Khusus |
| `metadata[...]` | Informasi Khusus Jenis Arsip | Sesuai versi skema jenis aktif (kunci asing ditolak server) | Dinamis mengikuti `archive_type_id` | Bagian 1 · Sub-bagian Informasi Khusus | Langkah 1 · Sub-bagian Informasi Khusus |
| Filter Ruangan / Rak / Tingkat *(helper UI)* | Saring Lokasi (opsional) | Opsional (tidak dikirim ke server) | Hanya saat `medium !== 'elektronik'` & JS aktif | Bagian 2 · `<details>` dapat dibuka saat perlu | Langkah 2 · `<details>` dapat dibuka saat perlu |
| `archive_box_id` | Box Fisik | **Wajib** untuk `fisik` & `keduanya`; diabaikan untuk `elektronik`; harus aktif, cocok jenis & unit, kapasitas tersedia | Tampil untuk `fisik` & `keduanya` (tetap tampil tanpa JS) | Bagian 2 · Penyimpanan Fisik | Langkah 2 · Lokasi, File & Akses |
| `folder_id` | Map / Folder | Opsional; harus aktif & milik box terpilih | Tampil untuk `fisik` & `keduanya` (tetap tampil tanpa JS) | Bagian 2 · Penyimpanan Fisik | Langkah 2 · Lokasi, File & Akses |
| `file` | Berkas Digital Utama | **Wajib** untuk `elektronik` & `keduanya`; opsional untuk `fisik` (PDF/JPG/PNG) | Selalu tampil (penanda wajib berubah sesuai bentuk) | Bagian 3 · Berkas Digital & Akses | Langkah 2 · Lokasi, File & Akses |
| `access_level` | Tingkat Akses | Opsional (default `internal`; `terbatas`, `rahasia`, `sangat_rahasia`) | Selalu tampil; peringatan sensitif muncul jika bukan `internal` | Bagian 3 · Berkas Digital & Akses | Langkah 2 · Lokasi, File & Akses |
| Ringkasan Sebelum Simpan | Periksa Ringkasan | Tidak ada input tambahan; mengecualikan nilai tersembunyi | Selalu tampil (A) / Langkah 3 (B) | Panel kanan sticky (desktop) / bawah (mobile) | Langkah 3 · Periksa & Simpan (dengan tombol Ubah) |
| `opd_id` *(tidak di UI aktif)* | OPD | Opsional di `RegisterArchiveItemRequest` & `ArchiveRegistrationService` | **Tidak dirender** di `create.blade.php` | Tidak ditampilkan (mengikuti formulir aktif) | Tidak ditampilkan (mengikuti formulir aktif) |
| `keterangan` *(tidak di UI aktif)* | Keterangan | Opsional (`max:2000`) di `RegisterArchiveItemRequest` | **Tidak dirender** di `create.blade.php` | Tidak ditampilkan (mengikuti formulir aktif) | Tidak ditampilkan (mengikuti formulir aktif) |

### 2.2 Perbedaan Kode Eksisting vs Rancangan yang Ditemukan
1. **Input `opd_id` dan `keterangan` tidak ada di formulir aktif:** `RegisterArchiveItemRequest` menerima `opd_id` dan `keterangan`, bahkan `ArchiveCatalogController::create()` masih menjalankan kueri `Opd::orderBy('nama')->get(['id', 'nama'])` dan mengirim `$opds` ke view, tetapi `create.blade.php` tidak merender keduanya. Dicatat untuk evaluasi efisiensi kueri atau kepastian kebutuhan kolom pada fase P3B.
2. **Ketidakselarasan pesan & arah pengalihan dokumen `terbatas` pada `ArchiveCatalogController::store()`:** `ArchiveItemPolicy::manageGrants()` membedakan `rahasia`/`sangat_rahasia` (pengelolaan izin khusus `SUPERADMIN`) dari `terbatas` (dapat dikelola `SUPERADMIN`, `ADMIN`, dan `ADMIN_ARSIP` dalam unit). Namun pesan respons JSON `store()` saat `! $canViewDetail` masih menyebut *"oleh Superadmin"* untuk semua tingkat sensitif, dan redirect web hanya mengarahkan `SUPERADMIN` ke `sensitive-grants.index`. Pada prototipe P3A, pesan sebelum dan sesudah simpan telah membedakan `terbatas` vs `rahasia`/`sangat_rahasia` sesuai kebijakan `ArchiveItemPolicy` dan rencana utama.
3. **Penyajian filter lokasi & bentuk dokumen pada `create.blade.php`:** Saat ini filter lokasi langsung terbuka penuh di atas `Box Fisik` dan `medium` memakai dropdown panjang tanpa ringkasan sebelum simpan. Prototipe P3A menyederhanakan tampilan dengan kartu pilihan bentuk dokumen, filter lokasi lipat (`<details>`), serta ringkasan sebelum simpan tanpa mengubah nama input maupun aturan validasi.

---

## 3. Prototipe P3A & Cara Menjalankan Offline

Seluruh berkas prototipe berada di [`docs/elabel/ux-simplification/prototype-p3a/`](../../README.md#arsip-pengembangan "prototype-p3a/") dan **100% dapat dibuka secara offline** tanpa server, tanpa jaringan, tanpa berkas asli, tanpa penyimpanan browser permanen, dan tanpa permintaan `POST`.

- **Halaman Indeks / Peluncur:** [prototype-p3a/index.html](../../README.md#arsip-pengembangan "prototype-p3a/index.html")
- **Variasi A — Satu Halaman:** [prototype-p3a/variasi-a-satu-halaman.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-a-satu-halaman.html")
- **Variasi B — Wizard Tiga Langkah:** [prototype-p3a/variasi-b-tiga-langkah.html](../../README.md#arsip-pengembangan "prototype-p3a/variasi-b-tiga-langkah.html")
- **Pembanding Statis Tanpa JavaScript:** [prototype-p3a/tanpa-js-statis.html](../../README.md#arsip-pengembangan "prototype-p3a/tanpa-js-statis.html")
- **Aset Lokal Bersama:**
  - [prototype-p3a/assets/sipat-p3a.css](../../README.md#arsip-pengembangan "prototype-p3a/assets/sipat-p3a.css")
  - [prototype-p3a/assets/p3a-data.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-data.js")
  - [prototype-p3a/assets/p3a-engine.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-engine.js")
  - [prototype-p3a/assets/p3a-ui.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-ui.js")

### Cara Menjalankan
1. Buka langsung berkas `docs/elabel/ux-simplification/prototype-p3a/index.html` di browser modern (Chrome, Firefox, atau Edge) menggunakan protokol `file://` (klik dua kali berkas atau seret ke jendela browser).
2. Untuk pengujian berpasangan A/B vs B/A, fasilitator dapat membuka langsung tautan Variasi A atau Variasi B dari halaman indeks.
3. Gunakan tombol **Reset Simulasi** di sudut kanan atas untuk membersihkan seluruh isian antar-peserta atau antar-tugas.

---

## 4. Perbandingan Desain (Tanpa Memilih Pemenang Sebelum Data Manusia)

| Aspek | Variasi A · Satu Halaman | Variasi B · Wizard Tiga Langkah | Pembanding Tanpa JS |
|---|---|---|---|
| **Susunan alur** | 3 bagian vertikal + ringkasan langsung di panel kanan (desktop) / bawah (mobile). | 3 langkah berurutan (1. Identitas & Info Khusus → 2. Lokasi, File & Akses → 3. Periksa & Simpan). | Seluruh bagian tampil terbuka vertikal tanpa skrip. |
| **Potensi keunggulan untuk pemula** | Gambaran keseluruhan kolom langsung terlihat; tidak perlu bolak-balik langkah. | Beban visual per layar lebih sedikit; ada tahap khusus *Periksa & Simpan* sebelum konfirmasi akhir. | Dapat digunakan meski JS diblokir/gagal muat. |
| **Potensi keunggulan untuk admin cepat** | Minim klik transisi antar-langkah; langsung menekan `Enter` / Simpan untuk input berulang. | Tombol `Enter` di Langkah 1 & 2 otomatis berpindah langkah; tombol *Input Arsip Berikutnya* mempertahankan jenis arsip terakhir. | Formulir standar satu kali kirim ke server. |
| **Potensi hambatan** | Halaman lebih panjang di layar `360×800`, membutuhkan gulir lebih banyak. | Menambah klik *Lanjut* untuk input berulang; perlu diuji apakah memperlambat admin saat menginput 5 surat berturut-turut. | Filter lokasi berjenjang & penyembunyian otomatis kotak fisik tidak berjalan tanpa JS (ditangani validasi server di aplikasi asli). |

> **Keputusan:** Pemenang desain **belum ditetapkan**. Penentuan bentuk akhir untuk P3B menunggu hasil uji coba pada 5 petugas baru dan 2 admin berpengalaman menggunakan lembar observasi pada Bagian 7.

---

## 5. Hasil Pengujian Prototipe (Dipisahkan: Hasil Mesin vs Pengamatan Manusia)

### 5.1 Pengujian Otomatis Mesin (Node.js Static Audit & Engine Verification)
Diverifikasi melalui skrip Node.js terisolasi terhadap seluruh berkas di `prototype-p3a/`:

| Skenario Uji | Status | Bukti / Hasil |
|---|---|---|
| **Kepatuhan Offline & Keamanan** (0 URL `http/https`, 0 `fetch`/`XHR`, 0 penyimpanan browser permanen, 0 form `POST`, penanda simulasi & skip-link di 4 HTML, 0 `<script>` di `tanpa-js-statis.html`) | **PASS** | Seluruh pemeriksaan statis pada 8 berkas lulus tanpa pelanggaran. |
| **Bentuk Fisik** (box wajib, file opsional) | **PASS** | Ditolak saat box kosong (`fieldId: archiveBoxSelect`, `step: 2`); lulus saat box dipilih tanpa file. |
| **Bentuk Elektronik** (file wajib, tanpa box; nilai box tersembunyi tidak masuk ringkasan) | **PASS** | Ditolak saat file kosong (`fieldId: archivePrimaryFile`); saat valid, `buildSummary().physical === null` meski ada sisa `boxId`/`folderId`. |
| **Bentuk Fisik & Digital / Gabungan** (keduanya wajib) | **PASS** | Menolak jika box atau file kosong; lulus bila keduanya terisi. |
| **Prasyarat Belum Tersedia vs Filter Kosong** | **PASS** | Jenis `bau` menghasilkan `emptyReason: 'no_box_for_type'`; jenis `stg` dengan filter `r-02` menghasilkan `emptyReason: 'filter_no_match'`. |
| **Box Tidak Cocok & Map Tidak Lagi Tersedia** | **PASS** | Box `box-skp-1` untuk jenis `stg` ditolak; `lostFolderPending` tanpa centang konfirmasi memblokir simpan dan lulus setelah dicentang. |
| **Dokumen Sensitif (`terbatas`, `rahasia`, `sangat_rahasia`)** | **PASS** | Menghasilkan nomor register latihan `REG-LAT-...`, `canOpenDetail: false` (termasuk untuk peran Superadmin tanpa grant eksplisit), petunjuk sesuai peran, tidak mendorong registrasi ulang. |
| **Pergantian Unit Simulasi** | **PASS** | `createInitialState('unit-2')` mengosongkan seluruh draf (nomor, box, metadata) dan memuat jenis unit 2 (`SPJ`) tanpa membawa isian unit 1. |

### 5.2 Pengujian Visual & Interaktif Browser Chrome (`360×800` dan `1366×768`)

| Target Pengujian | Status | Keterangan / Kendala |
|---|---|---|
| **Chrome Desktop `1366×768`** (Variasi A, Variasi B, Tanpa JS, interaksi dialog ganti jenis, simpan ganda, Enter, batal tinggalkan draf) | **NOT TESTED** | Koneksi Chrome DevTools gagal (`ENOENT: /home/arif/.config/google-chrome/DevToolsActivePort`) dan biner Chrome tidak dapat dijalankan di dalam sandbox. Perlu diverifikasi pada audit independen Codex atau komputer penguji dengan Chrome aktif. |
| **Chrome Mobile `360×800`** (Variasi A, Variasi B, Tanpa JS, overflow horizontal, tinggi tombol `≥ 44px`) | **NOT TESTED** | Kendala yang sama seperti di atas. Secara CSS, seluruh tombol utama & input disetel `min-height: 44px`, grid responsif `1fr` di `< 768px`, dan `overflow-x: hidden` pada `body`. |

### 5.3 Pengamatan Manusia (5 Petugas Baru + 2 Admin Berpengalaman)

| Target Pengujian | Status | Keterangan |
|---|---|---|
| **Sesi Uji Pengguna A/B & B/A** | **NOT TESTED (Belum Dilakukan)** | Tidak mengarang hasil dan tidak menghubungi peserta. Lembar observasi kosong siap pakai tersedia di Bagian 7. |

---

## 6. Daftar Berkas & Risiko Tersisa

### 6.1 Daftar Berkas Terkait Tugas Ini
1. **Koreksi Tes R01 P2.1 (terpisah dari P3A):**
   - `tests/Feature/ArchiveUxSimplificationP2HomeTest.php` *(diperbarui)*
2. **Prototipe P3A (baru):**
   - `docs/elabel/ux-simplification/prototype-p3a/index.html`
   - `docs/elabel/ux-simplification/prototype-p3a/variasi-a-satu-halaman.html`
   - `docs/elabel/ux-simplification/prototype-p3a/variasi-b-tiga-langkah.html`
   - `docs/elabel/ux-simplification/prototype-p3a/tanpa-js-statis.html`
   - `docs/elabel/ux-simplification/prototype-p3a/assets/sipat-p3a.css`
   - `docs/elabel/ux-simplification/prototype-p3a/assets/p3a-data.js`
   - `docs/elabel/ux-simplification/prototype-p3a/assets/p3a-engine.js`
   - `docs/elabel/ux-simplification/prototype-p3a/assets/p3a-ui.js`
3. **Laporan P3A (baru):**
   - `docs/elabel/ux-simplification/16-P3A-HASIL.md`

*(0 perubahan pada formulir aplikasi existing, kode production, database, proses bisnis, policy, middleware, konfigurasi, maupun build aset; 0 commit/push/deploy.)*

### 6.2 Daftar Risiko Tersisa Sebelum Keputusan P3B
1. **Belum ada verifikasi screenshot Chrome nyata (`360×800` & `1366×768`):** Diperlukan audit visual browser oleh Codex sebelum uji manusia dimulai untuk memastikan tidak ada pemotongan teks pada stepper 3 langkah di lebar `360px` maupun masalah fokus `<dialog>`.
2. **Belum ada data uji manusia:** Risiko memilih variasi hanya berdasarkan asumsi teknis. Sesi 5 pemula + 2 admin tetap diperlukan sebelum P3B.
3. **Perbedaan perilaku `Enter` & kecepatan input berulang pada Variasi B:** Meski tombol `Enter` di Langkah 1 & 2 sudah diarahkan untuk berpindah langkah, admin berpengalaman tetap memerlukan minimal 2 transisi tambahan dibanding satu halaman; perlu diukur pada tugas 5 surat berturut-turut.
4. **Kejelasan status `opd_id`, `keterangan`, dan pesan `terbatas` di aplikasi asli:** Jika P3B disetujui, ketidakselarasan pada `ArchiveCatalogController::create()` / `store()` (Bagian 2.2) perlu diputuskan secara eksplisit agar tidak menimbulkan regresi atau kebingungan hak izin.
5. **Kompatibilitas browser lama terhadap `<dialog>` dan `:has()`:** Prototipe menggunakan fallback `window.confirm` jika `dialog.showModal` tidak tersedia, namun styling border aktif kartu radio memakai `:has(input:checked)` (didukung Chrome 105+, Firefox 121+, Safari 15.4+). Untuk P3B di aplikasi asli, pertimbangkan kelas bantu JS/CSS agar tetap jelas pada browser lama.

---

## 7. Lembar Observasi Pengguna (Kosong — Siap Pakai)

**Status Pelaksanaan:** `BELUM DILAKUKAN` *(jangan mengisi angka simulasi)*

### 7.1 Target Awal & Desain Pengujian
- **Peserta:** `5` petugas baru (pemula Arsip Bidang yang berwenang) dan `2` admin berpengalaman.
- **Penyeimbangan Urutan (Counterbalancing):**
  - Pemula 1, 3, 5 & Admin 1: **Variasi A → Variasi B** (Set Data 1 untuk A, Set Data 2 untuk B)
  - Pemula 2, 4 & Admin 2: **Variasi B → Variasi A** (Set Data 1 untuk B, Set Data 2 untuk A)
- **Target Awal Acuan:**
  - Minimal **4 dari 5 pemula** menyelesaikan setiap tugas secara mandiri.
  - Median waktu registrasi surat sederhana **maksimal 2 menit (120 detik)** saat jenis & box tersedia.
  - **0 kesalahan** pemberian akses dokumen sensitif dan **0 kesalahan** salah unit.
  - Untuk admin berpengalaman: bandingkan total waktu & kesalahan input **5 surat berturut-turut** terhadap formulir aktif saat ini (`create.blade.php`).

### 7.2 Dua Set Data Latihan Setara (Mengurangi Pengaruh Hafalan)

| Tugas | Set Data 1 (Sintetis) | Set Data 2 (Sintetis) |
|---|---|---|
| **T1 · Fisik (tanpa scan)** | Jenis: `STG`, Bentuk: `Fisik`, No: `094/101/LAT/2026`, Perihal: `Surat Tugas Peninjauan Lapangan A`, Tujuan: `Kabupaten A`, Tanggal: `2026-12-10`, Box: `BOX-STG-01`, Map: `MAP-01`, Akses: `INTERNAL`. | Jenis: `STG`, Bentuk: `Fisik`, No: `094/202/LAT/2026`, Perihal: `Surat Tugas Peninjauan Lapangan B`, Tujuan: `Kabupaten B`, Tanggal: `2026-12-14`, Box: `BOX-STG-02`, Map: `MAP-03`, Akses: `INTERNAL`. |
| **T2 · Elektronik** | Jenis: `SKP`, Bentuk: `Elektronik`, No: `SK/301/LAT/2026`, Perihal: `SK Penghapusan Peralatan Kantor`, No SK: `SK-301/2026`, File: `Lampiran Latihan`, Akses: `INTERNAL`. | Jenis: `SKP`, Bentuk: `Elektronik`, No: `SK/402/LAT/2026`, Perihal: `SK Penghapusan Kendaraan Dinas`, No SK: `SK-402/2026`, File: `Lampiran Latihan`, Akses: `INTERNAL`. |
| **T3 · Gabungan (Fisik & Digital)** | Jenis: `STG`, Bentuk: `Fisik & Digital`, No: `094/501/LAT/2026`, Perihal: `Surat Tugas Audit Gabungan A`, Tujuan: `Inspektorat`, Tanggal: `2026-12-18`, Box: `BOX-STG-01`, File: `Lampiran Latihan`, Akses: `INTERNAL`. | Jenis: `SKP`, Bentuk: `Fisik & Digital`, No: `SK/602/LAT/2026`, Perihal: `SK Penghapusan Gabungan B`, No SK: `SK-602/2026`, Box: `BOX-SKP-01`, Map: `MAP-A`, File: `Lampiran Latihan`, Akses: `INTERNAL`. |
| **T4 · Pemahaman Akses Sensitif** | Daftarkan 1 dokumen berstatus `RAHASIA` (peran `Admin Arsip`). Setelah berhasil, tanyakan: *(a) Apakah Anda bisa langsung membuka detailnya? (b) Siapa yang berwenang memberi izin? (c) Apakah perlu mendaftar ulang?* | Daftarkan 1 dokumen berstatus `TERBATAS` (peran `Admin Arsip`). Setelah berhasil, tanyakan: *(a) Apakah detail otomatis terbuka? (b) Apa langkah yang benar setelah menerima nomor register? (c) Apakah perlu mendaftar ulang?* |
| **T5 · Khusus Admin (5 Surat Berturut-turut)** | Input 5 `STG` fisik berturut-turut (`094/701` s.d. `094/705`) menggunakan tombol *Input Arsip Berikutnya* pada `UNIT-LAT-01`. Catat total waktu & jumlah salah klik. | Input 5 `STG` fisik berturut-turut (`094/801` s.d. `094/805`) menggunakan tombol *Input Arsip Berikutnya* pada `UNIT-LAT-01`. Bandingkan dengan baseline formulir aktif saat ini. |

### 7.3 Tabel Pencatatan Peserta — Petugas Baru (5 Orang)

| Kode Peserta | Urutan & Perangkat (`360×800` / `1366×768`) | Variasi | T1 Fisik (Mandiri Y/T · Detik · Salah · Bantuan) | T2 Elektronik (Mandiri Y/T · Detik · Salah · Bantuan) | T3 Gabungan (Mandiri Y/T · Detik · Salah · Bantuan) | T4 Paham Sensitif (Benar Y/T · Salah Akses/Unit) | Catatan Hambatan |
|---|---|---|---|---|---|---|---|
| `PB-01` | A → B · `____` | A | | | | | |
| `PB-01` | A → B · `____` | B | | | | | |
| `PB-02` | B → A · `____` | B | | | | | |
| `PB-02` | B → A · `____` | A | | | | | |
| `PB-03` | A → B · `____` | A | | | | | |
| `PB-03` | A → B · `____` | B | | | | | |
| `PB-04` | B → A · `____` | B | | | | | |
| `PB-04` | B → A · `____` | A | | | | | |
| `PB-05` | A → B · `____` | A | | | | | |
| `PB-05` | A → B · `____` | B | | | | | |

### 7.4 Tabel Pencatatan Peserta — Admin Berpengalaman (2 Orang · Input 5 Surat Berturut-turut)

| Kode Peserta | Urutan & Perangkat | Tampilan | Total Waktu 5 Surat (detik) | Rata-rata / Surat (detik) | Jumlah Kesalahan | Salah Akses / Salah Unit | Catatan Kecepatan & Kenyamanan |
|---|---|---|---|---|---|---|---|
| `ADM-01` | Baseline → A → B · `____` | Formulir Aktif Saat Ini | | | | | |
| `ADM-01` | Baseline → A → B · `____` | Variasi A (Satu Halaman) | | | | | |
| `ADM-01` | Baseline → A → B · `____` | Variasi B (3 Langkah) | | | | | |
| `ADM-02` | Baseline → B → A · `____` | Formulir Aktif Saat Ini | | | | | |
| `ADM-02` | Baseline → B → A · `____` | Variasi B (3 Langkah) | | | | | |
| `ADM-02` | Baseline → B → A · `____` | Variasi A (Satu Halaman) | | | | | |

---

**Pekerjaan P3A dihentikan di sini untuk audit independen dan keputusan Codex. Tidak melanjutkan ke P3B atau fase berikutnya tanpa instruksi Codex.**
