# Keputusan review P0 dan surat kerja Hydrogen untuk P1

28 Desember 2026 · Basis kode `1b0e673` · Peninjau Codex

**P0 diterima sebagian. Hydrogen boleh mengerjakan P1 di lingkungan pengembangan.** Penggabungan, rilis dan P2 menunggu tinjauan hasil P1. Jangan mengubah production, melakukan commit, push atau deployment. Pertahankan pekerjaan pengguna yang sudah ada.

## Hasil tinjauan

Delapan dokumen P0 tersedia. Versi Git sesuai laporan, tanpa perubahan terlacak saat pemeriksaan. Hasil SQLite 266 tes dengan 4.857 asersi, tes remote select dan build Vite berasal dari laporan Hydrogen. Pengujian Laravel dan pemeriksaan kode belum membuktikan tampilan maupun interaksi di browser.

Codex menjalankan ulang `node --test tests/js/arsip-unit-draft-guard.test.mjs` dengan Chrome di luar sandbox. Satu tes lulus. Ini menguji perlindungan draf pada skenario skrip tersebut. Perbandingan visual aplikasi desktop, mobile dan tanpa JavaScript tetap diperlukan.

### Verifikasi MySQL oleh Codex

Pada salinan Git `1b0e673` tanpa .env lokal, MySQL 8.0.46 sementara dengan soket privat dan TCP mati, `vendor/bin/phpunit --filter='Archive|Elabel'` lulus **266/266 tes, 4.856 asersi, 44,190 detik**. Gunakan hasil ini sebagai pembanding regresi P1 pada skema setara. Bandingkan per mesin basis data.

**Instalasi kosong gagal pada percobaan pertama.** Migrasi `2026_09_14_000001_create_aset_bangunan_table` terkena galat 3780 karena tipe kolom relasi opd_id dan opd.id tidak kompatibel. Tabel sudah terbentuk tanpa relasi tersebut. Seperti pada [audit terdahulu](../audit/2026-12-23-audit-final-a5.1-v2.md), pengulangan migrasi melewati tabel yang telah terbentuk. Tes di atas berlaku untuk skema hasil pengulangan. Catat masalah migrasi sebagai pekerjaan terpisah di luar P1. Jangan menerapkan pengulangan ini pada production.

## Lima keputusan teknis

1. **UX-P0-010** — Jadwalkan perbaikan tersendiri pada awal P4. Di [show.blade.php](../../../resources/views/elabel/dynamic/catalog/show.blade.php) baris 158–192, modal operasi disertakan untuk setiap versi yang formatnya dapat dipratinjau. Salinan halaman sudah ada pada baris 281. Pertahankan salinan tingkat halaman saja. Uji nol, satu dan beberapa versi serta izin berbeda. Percepat sebagai perbaikan terpisah bila menghambat uji atau menyebabkan salah transaksi.
2. **UX-P0-011** — Koreksi register risiko. Di [index.blade.php](../../../resources/views/elabel/dynamic/catalog/index.blade.php) baris 137 dan 339 terdapat dua salinan modal ringkasan, termasuk ID konten dan judul. Pada P4 hapus salinan dalam filter, pertahankan yang di luar. Memindahkan salinan pertama saja akan menyisakan ID ganda. Periksa satu ID per elemen, empat tab, buka ulang dokumen berbeda, filter dan unggah cepat. Jangan ubah kedua modal di P1.
3. **Label** — Gunakan tabel berikut secara konsisten. Pertahankan tujuan rute berdasarkan peran.
4. **Sakelar UI** — Tidak perlu sakelar UI baru pada P1. Pisahkan perubahan agar dapat dikembalikan sebagai satu paket. Sakelar fitur modul dan unit pilot tetap seperti semula.
5. **Lingkungan tes** — Gunakan salinan bersih tanpa .env lokal atau cache konfigurasi aplikasi. Jika perlu, atur eksplisit variabel boolean ARSIP_BIDANG_*_ENABLED dan ARSIP_BIDANG_ENABLED ke false untuk kondisi awal, kosongkan daftar pilot dan biarkan tes menyalakan fitur yang diuji. Jangan memberi nilai false pada semua variabel berawalan ARSIP_BIDANG_, termasuk batas unggahan. Jangan ubah phpunit.xml di P1.

## Perintah pelaksanaan P1

**Tujuan** — Petugas dapat membedakan arsip khusus dan arsip unit, menemukan pintu masuk kerja, serta kembali ke beranda unit dengan satu tindakan.

### 1. Rekam pembanding sebelum menyunting

- Periksa status Git. Lindungi perubahan lokal dan simpan salinan awal berkas yang akan disentuh. Gunakan revisi awal untuk tangkapan layar pembanding bila pekerjaan telah berjalan.
- Siapkan data sintetis di lingkungan terisolasi. Verifikasi koneksi efektif, penyimpanan file, sesi, antrean dan cache. Jangan memakai server database existing. Catat keterbatasan pengujian dengan jujur.
- Catat hasil sebelum dan sesudah untuk sidebar, topbar dan ponsel pada ukuran 1366×768 dan 360×800. Sertakan ketiga peran dengan fitur aktif serta kasus fitur mati. Ambil bukti dashboard dan satu halaman unit. Gunakan Chrome tanpa JavaScript untuk memeriksa tautan kembali dan jalur navigasi yang tersedia sebelumnya.

### 2. Terapkan label dan tautan

| Lokasi | Label yang disetujui | Tujuan |
|---|---|---|
| Admin dan Superadmin, dashboard arsip khusus | Arsip Khusus | elabel.dashboard |
| Admin dan Superadmin, jika Arsip Bidang aktif | Beranda Arsip Bidang | elabel.dynamic.dashboard |
| Admin Arsip, entri dashboard yang sudah ada | Beranda Arsip Bidang | elabel.dashboard |
| Kepala halaman unit, selain halaman beranda | Beranda Arsip Bidang | Sesuai tujuan beranda per peran di atas |

Pada kartu mobile sempit boleh pecah label menjadi “Arsip Bidang” dan subjudul “Beranda Unit”. Ganti subjudul “Dokumen & Box” untuk Admin Arsip. Untuk arsip khusus, sebut BPKB, Sertifikat dan Surat Penyerahan di deskripsi atau teks bantuan bila ruang memungkinkan. Pertahankan tombol ringkas “Arsip” di bilah bawah jika diperlukan dan pastikan nama aksesibelnya menjelaskan tujuan.

| Teks menu lama | Teks menu baru |
|---|---|
| Katalog & Registrasi | Cari & Tambah Arsip |
| Registrasi & Impor | Tambah Arsip |
| Stock Opname | Cek Fisik Arsip |
| Konfigurasi Penyimpanan | Pengaturan Penyimpanan |

Pertahankan empat nama kelompok lain. Jangan hilangkan akses ke Impor dan Unggah Massal. Tautan beranda harus berada di luar formulir ganti unit, tetap berfungsi tanpa JavaScript, dan tidak mengirim formulir. Uji perilaku meninggalkan isian dan pergantian unit. Jika tautan baru menyebabkan hilangnya draf, laporkan dan tahan perubahan terkait untuk ditinjau.

### 3. Batasi perubahan

- Utamakan `app/Services/Elabel/ArchiveNavigation.php`, label relevan di `ArchiveLocalNavigation.php`, blok arsip di `resources/views/layouts/partials/{sidebar,horizontal-topbar,bottom-nav}.blade.php`, dan `resources/views/elabel/dynamic/partials/unit-header-bar.blade.php`. Judul beranda unit di `resources/views/elabel/dashboard-unit.blade.php` boleh diselaraskan tanpa mengubah susunan kartu.
- Ubah atau tambah tes navigasi yang relevan. Pertahankan lima kelompok, urutan, target URL, penanda aktif, kondisi fitur dan jumlah 14/13/13 ketika semua fitur siap. Jangan menambah beranda sebagai tautan baru dalam lima kelompok.
- Jangan mengganti istilah secara massal. Jangan mengubah route, otorisasi, aturan transaksi, controller, query, validasi, skema, data, konfigurasi global, aset global, JavaScript atau modul lain. Antrean beranda masuk P2, peringatan sensitif P3, modal P4 dan nilai awal layanan P5.

### 4. Uji penerimaan

- Periksa khusus `ArchiveMenuSeparationTest`, `ArchiveRoleBoundaryTest` dan `ArchiveUxV3P3FiveGroupNavigationTest`. Sesuaikan asersi lama yang secara eksplisit menyebut label lama. Periksa pasangan teks dan href pada elemen yang sama. Jangan sekadar mencari teks di seluruh halaman atau menghapus asersi.
- Uji satu, beberapa dan tanpa unit. Pastikan Admin Arsip tidak mendapat tautan arsip khusus. Periksa pengalihan login, akses langsung, penanda halaman aktif, navigasi keyboard, teks terpotong, dan pemilih unit. OPD, KPB dan tamu tidak mendapat akses baru.
- Jalankan ulang rangkaian Archive dan Elabel pada SQLite dengan FK aktif serta MySQL 8 terisolasi. Jalankan kedua tes JavaScript arsip dan build di salinan terisolasi. Periksa menu SIPAT, eRANDIS, Pemanfaatan dan arsip khusus. Jalankan git diff --check dan periksa berkas baru secara terpisah.
- Bila ada regresi, perbaiki dalam lingkup P1 dan ulangi tes. Jika pemulihan diperlukan, kembalikan hanya perubahan P1 dari salinan awal. Jangan melakukan reset menyeluruh.

### 5. Serahkan hasil dan berhenti

Buat `docs/elabel/ux-simplification/10-P1-HASIL.md` dan bukti visual terpisah dalam `evidence/p0/` serta `evidence/p1/`. Catat daftar berkas berubah, perbandingan label dan rute per peran, hasil sebelum/sesudah, jumlah tes dan asersi, hal yang belum diuji, regresi, cara pemulihan dan rekomendasi. Gunakan PASS, FAIL atau NOT TESTED sesuai bukti. Jangan menyatakan siap digabung bila pembanding MySQL atau browser belum lengkap. Serahkan untuk review Codex dan berhenti di P1.
