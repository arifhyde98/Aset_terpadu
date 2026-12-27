# Laporan Implementasi UX Modal Arsip Bidang V4 – V4.3

**Tanggal:** 27 Desember 2026  
**Basis:** `main` (`55a655a`)  
**Cakupan:** Khusus modul Arsip Bidang (`app/Http/Controllers/Elabel/Dynamic/`, `app/Http/Requests/Elabel/Dynamic/`, `app/Services/Elabel/Dynamic/`, `resources/views/elabel/dynamic/`, `tests/Feature/`)  
**V4.3 telah terintegrasi di `origin/main` dan lulus audit teknis. UAT A9 selesai untuk Unit 1 (Bidang Aset).**

## Penutupan UAT A9

Pada 27 Desember 2026, pemilik proyek menyatakan UAT A9 selesai untuk pilot Unit 1. Implementasi V4.3 tercatat pada commit `7ed25d0` dan dokumentasi awal pada `4e1c44a`. Perluasan ke unit lain memerlukan persetujuan tersendiri.

Dasar penutupan UAT adalah keputusan pemilik. Hasil audit teknis di bawah dicatat terpisah. Status tiap skenario lapangan pada [catatan rilis 26 Desember](2026-12-26-rilis-production-arsip-bidang.md#tindak-lanjut-a9) tetap mengikuti bukti yang tersedia saat itu.

---

## 1. Ringkasan Pengembangan V4 (P1 & P2)

### P1
1. **Lihat Ringkas (`catalog/index.blade.php`)**
   - Klik nama dokumen atau tombol **Ringkas** / **Lihat Ringkas** pada tabel desktop dan kartu ponsel membuka satu modal bersama `#modalCatalogQuickView` (`modal-fullscreen-md-down` di ponsel) menggunakan rute `elabel.dynamic.catalog.show` dengan `format=quick_view`.
   - 4 tab bergaya SIPAT: **Informasi** (register + salin, judul, jenis, tahun, bentuk, tingkat akses, status, kondisi scan, metadata skema), **Lokasi Fisik**, **Dokumen** (mengikuti izin `readFile` & `download` tanpa menumpuk modal pratinjau), dan **Riwayat** (timeline vertikal pemindahan, layanan, pengeluaran).
   - Dilengkapi `AbortController` + urutan permintaan (`quickViewSeq`), pembersihan konten saat loading/gagal (401/403/404/jaringan), audit `sensitive_metadata_viewed`, serta mempertahankan URL, filter, halaman, posisi gulir, fokus, dan **Unggah Scan Cepat**.
2. **Tambah Ruangan, Rak, Box, dan Map (`locations/{rooms,racks,boxes,folders}.blade.php`)**
   - Form tambah dipindahkan ke modal dari tombol di atas daftar (daftar menjadi lebar penuh); modal Box menggunakan `modal-lg`.
   - Menambahkan **Simpan & Tambah Lagi** (`save_and_add=1`) yang membuka kembali modal setelah sukses sambil mempertahankan induk relevan (Ruangan, Jenis/Rak/Kapasitas/Tahun, Box), mengosongkan identitas sebelumnya, dan memfokuskan input utama.
3. **Pulihkan Arsip (`operations/exits.blade.php`)**
   - Mengganti pilihan box berulang tiap baris menjadi satu modal bersama `#modalRestoreExit` yang menampilkan identitas, alasan keluar, lokasi asal, box aktif sesuai jenis arsip, dan map opsional (`folder_id`).
   - Tidak memilih otomatis box lain jika box asal sudah tidak tersedia; untuk arsip elektronik, input lokasi fisik disembunyikan dan dinonaktifkan.

### P2
4. **Ajukan Layanan & Pindahkan dari Detail Dokumen (`catalog/show.blade.php`)**
   - Tombol **Ajukan Layanan** dan **Pindahkan** membuka modal dengan dokumen sudah terpilih (`archive_item_id`) sambil mempertahankan tautan dan halaman penuh `operations/services` dan `operations/movements`.
5. **Kelola Izin Dokumen Sensitif (`catalog/sensitive-grants.blade.php`)**
   - Mengganti formulir berulang per baris dengan satu modal bersama `#modalManageSensitiveGrant` yang menampilkan identitas non-sensitif, hak saat ini, ringkasan perubahan live (`+ Ditambahkan` / `− Dicabut`), dan konfirmasi eksplisit sebelum pencabutan.
6. **Keluarkan Arsip (`catalog/show.blade.php`)**
   - Membuka modal konfirmasi `#modalShowExitItem` yang menampilkan identitas, lokasi saat ini, dampak pelepasan slot box fisik, alasan wajib, serta larangan keluar ketika dokumen sedang dipinjam secara fisik.

---

## 2. Riwayat Revisi Audit Independen (V4.1 – V4.3)

### V4.1 (F01–F04)
- **F01 (Masa berlaku izin):** `ArchiveGrantService::syncUserGrants()` mempertahankan `expires_at` asli setiap hak aktif ketika `expires_at` tidak dikirim eksplisit; menolak pemberian ulang hak kedaluwarsa/tercabut dari formulir lama melalui `known_active_abilities[]`; tombol Simpan dinonaktifkan saat belum ada perubahan efektif dan submit via `Enter` diblokir.
- **F02 (Layout modal scrollable):** Menerapkan `display: flex; flex-direction: column; min-height: 0` secara lokal pada 6 form pembungkus `.modal-body` + `.modal-footer` di dalam `.modal-dialog-scrollable` agar tombol footer selalu terjangkau di 360×640, 360×800, dan 1366×768.
- **F03 (Reset draf nyata):** Menyetujui buang perubahan benar-benar me-reset isian ke `cleanDefaults` (mempertahankan induk *Simpan & Tambah Lagi*, menghapus draf validasi `.is-invalid`, menyinkronkan ulang map/ringkasan/tanggal) baru memancarkan `arsip:form-clean`; perlindungan draf turut mencakup pergantian petugas di Kelola Izin dan perubahan tujuan di Pulihkan.
- **F04 (Regresi atribut & jalur cadangan):** Memisahkan `data-qv-register-no` pada 4 pemicu Ringkas dari `data-register-no` Unggah Scan; mempertahankan `name="revoke_all" value="1" disabled` pada HTML awal; menyediakan jalur formulir HTML lokal untuk Lokasi, Pulihkan, dan Kelola Izin saat skrip modal gagal.

### V4.2 (Konflik dua tab, halaman Detail, cadangan responsif)
- **Konflik dua tab & daftar awal kosong:** Mengunci baris induk `ArchiveItem::lockForUpdate()` di awal transaksi (termasuk saat 0 baris izin); memeriksa konflik optimistik melalui `known_active_present=1` + `known_active_abilities[]` dan `grant_snapshot_token` bertanda tangan HMAC-SHA256; menolak konflik (termasuk Cabut Semua dari tab lama) dengan HTTP 409 / flash `error` tanpa mengubah hak atau menulis audit sukses.
- **Proteksi halaman Detail (`catalog/show.blade.php`):** Menambahkan `grant_snapshot_token`, auto-centang hak aktif, tampilan masa berlaku & ringkasan perubahan, nonaktifkan Simpan tanpa perubahan, serta proteksi role saat redirect.
- **Cadangan responsif:** Memindahkan formulir cadangan Kelola Izin keluar dari `.d-none.d-lg-block` agar tampil pada 360px ponsel dan 1366px desktop saat JS nonaktif.

### V4.3 (Tinjauan pencabutan tanpa JavaScript & pembersihan duplikasi)
- **Tahap tinjau server-side tanpa JS:** Penambahan `partials/grant-review-card.blade.php` dan parameter `revocation_confirmed`. Ketika formulir HTML tanpa JS di `sensitive-grants` maupun `catalog/show` akan mencabut hak aktif apa pun (termasuk memilih hanya satu hak baru atau menekan Cabut Semua), server menahan perubahan dan audit lalu menampilkan kartu tinjau berisi penerima, nomor register, hak saat ini, `+ Ditambahkan`, `− Dicabut`, serta aksi **Konfirmasi & Terapkan Perubahan**, **Tambahkan Saja Tanpa Mencabut Hak Lama**, dan **Batal**.
- **Pembersihan duplikasi:** Menghapus salinan kedua `.js-grant-fallback-form` yang sempat tersisip di dalam `#modalManageSensitiveGrant`.

---

## 3. Hasil Audit Akhir Independen Codex (V4.3)

| Pengujian | Hasil |
|---|---|
| PHPUnit SQLite (FK aktif, bebas cache production) | **246 / 246 tes lulus** (4.482 asersi) |
| PHPUnit MySQL 8 (terisolasi, jaringan mati) | **246 / 246 tes lulus** (4.481 asersi) |
| Chrome — klik penunjuk tombol modal (360×640, 360×800, 1366×768) | **18 / 18 lulus** |
| Chrome — tinjauan pencabutan tanpa JavaScript (360px & 1366px) | **6 / 6 lulus** |
| Pengujian tambahan alur konfirmasi (Batal, Tambahkan Saja, Konfirmasi, Cabut Semua) | **106 asersi lulus** |
| Tes JS (`arsip-remote-select.test.mjs` & `arsip-unit-draft-guard.test.mjs`) | **Lulus** |
| `git diff --check` & isolasi modul | **Bersih** (0 perubahan di luar Arsip Bidang, 0 migrasi baru) |

---

## 4. Berkas yang Terlibat (18 Berkas Arsip Bidang)

**Controller, Request & Service:**
- `app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveLocationController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php`
- `app/Http/Requests/Elabel/Dynamic/SyncArchiveItemGrantsRequest.php`
- `app/Services/Elabel/Dynamic/ArchiveGrantService.php`

**Tampilan Blade & Partial Lokal:**
- `resources/views/elabel/dynamic/catalog/index.blade.php`
- `resources/views/elabel/dynamic/catalog/show.blade.php`
- `resources/views/elabel/dynamic/catalog/sensitive-grants.blade.php`
- `resources/views/elabel/dynamic/catalog/partials/quick-view-modal-body.blade.php` *(baru)*
- `resources/views/elabel/dynamic/catalog/partials/show-operation-modals.blade.php` *(baru)*
- `resources/views/elabel/dynamic/catalog/partials/grant-review-card.blade.php` *(baru)*
- `resources/views/elabel/dynamic/locations/rooms.blade.php`
- `resources/views/elabel/dynamic/locations/racks.blade.php`
- `resources/views/elabel/dynamic/locations/boxes.blade.php`
- `resources/views/elabel/dynamic/locations/folders.blade.php`
- `resources/views/elabel/dynamic/locations/partials/create-modal-script.blade.php` *(baru)*
- `resources/views/elabel/dynamic/operations/exits.blade.php`

**Pengujian:**
- `tests/Feature/ArchiveUxV41ModalRevisionTest.php` *(baru)*
