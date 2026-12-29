# Review P1 dan perintah kerja Hydrogen untuk beranda P2

28 Desember 2026 · Codex · Basis P0 `1b0e673` dan perubahan P1 lokal

**Keputusan** — Terima inti navigasi P1. Kerjakan dua koreksi P1.1 di bawah terlebih dahulu, lalu lanjutkan P2 di lingkungan pengembangan jika pemeriksaan P1.1 lulus. Tahan penggabungan dan rilis sampai bukti interaksi lengkap dan hasil ditinjau. Jangan melakukan commit, push, deployment atau pekerjaan P3–P8.

## 1. Bukti dan batas review

- Tujuh berkas aplikasi dalam lingkup P1, lima tes lama dan satu berkas tes baru. Perubahan aplikasi terbatas pada label, tujuan beranda per peran dan markup. Tidak ada perubahan pada kebijakan akses, model, basis data atau rute. Pemeriksaan git diff --check bersih.
- Hydrogen melaporkan SQLite 270/270 dengan 5.037 asersi dan build Vite lulus. Codex menjalankan ulang MySQL 8.0.46 pada salinan terisolasi tanpa TCP, 270/270 lulus, 5.036 asersi dalam 44,809 detik. Selisih terhadap P0 pada kedua mesin sama, empat tes dan 180 asersi tambahan. Keterbatasan instalasi kosong pada [review P0](09-REVIEW-P0-PERINTAH-P1.md) masih berlaku.
- Codex menjalankan dua tes JS. Remote select lulus. Pengujian draf sempat gagal saat pembersihan direktori sementara dalam eksekusi bersamaan dan lulus ketika diulang sendiri. Jalankan terpisah dan catat jika terulang. Tes draf yang ada berfokus pada pergantian unit, bukan klik tautan beranda baru.
- Chrome merender 48 tampilan dari respons HTML Laravel dengan data sintetis. Matriks mencakup P0 dan P1, Admin, Admin Arsip, Superadmin, beranda dan katalog, desktop Classic dan Horizontal 1366×768, ponsel 360×800 dengan dan tanpa JS. Menu horizontal dan menu ponsel dibuka melalui skrip pada beranda dengan JS. Aset lokal digunakan dan avatar eksternal digantikan gambar lokal. Tangkapan layar dapat merekam transisi masuk. Ini pemeriksaan HTML statis, belum mencakup sesi login atau transaksi di server berjalan.
- [Pengukuran Chrome](../../README.md#arsip-pengembangan "evidence/p1/codex-visual.log") mencatat lebar jendela, lebar dokumen, tujuan dan lebar tautan pulang, serta tautan arsip yang meluap. Semua 12 tampilan katalog P1 memiliki tujuan sesuai peran, termasuk tanpa JS. Tidak ada halaman melebar melebihi jendela. Anak elemen dalam kartu masih dapat terpotong.
- Bukti pilihan meliputi [ponsel sebelum](../../README.md#arsip-pengembangan "evidence/p0/p0-admin-mobile-dashboard.png"), [ponsel sesudah](../../README.md#arsip-pengembangan "evidence/p1/p1-admin-mobile-dashboard.png"), [Admin Arsip](../../README.md#arsip-pengembangan "evidence/p1/p1-admin_arsip-mobile-dashboard.png"), [menu horizontal](../../README.md#arsip-pengembangan "evidence/p1/p1-admin-horizontal-dashboard.png") dan [katalog tanpa JS](../../README.md#arsip-pengembangan "evidence/p1/p1-admin-nojs-catalog.index.png").

## 2. P1.1 — Koreksi terpisah sebelum P2

1. Pada [kartu mobile](../../../resources/views/layouts/partials/bottom-nav.blade.php) Admin dan Superadmin, keterangan Arsip Khusus terpotong setelah “BPKB, Sertifikat & S…”. Izinkan subjudul membungkus baris secara lokal, atau gunakan subjudul ringkas “Dokumen aset”. Pertahankan judul, aria-label lengkap dan URL. Jangan ubah CSS global. Uji pada 360 piksel dan periksa elemen teks di dalam kartu.
2. Pada [beranda](../../../resources/views/elabel/dashboard-unit.blade.php), selaraskan tombol “Stock Opname” menjadi “Cek Fisik Arsip” dan kartu “Stock Opname Berjalan” menjadi “Cek Fisik Berjalan”. Pertahankan rute dan filter, serta kondisi fitur. Tambahkan asersi label pada elemen tujuan yang tepat, saat fitur aktif dan mati.

Pisahkan hasil P1.1 dari P2 dalam laporan dan simpan diff pembanding per tahap tanpa menimpa pekerjaan pengguna. Jalankan tes navigasi, peran dan inventaris yang terdampak. Jika gagal, hentikan pekerjaan P2 sampai diperbaiki. Bila Chrome terhalang, lanjutkan P2 lokal setelah tes otomatis hijau dan tandai bukti visual sebagai tertunda untuk Codex.

## 3. P2 — Beranda berbasis pekerjaan

**Hasil yang dituju** — Dalam satu layar awal, petugas mengetahui unit kerja, bisa mencari atau menambah arsip, dan mengetahui permintaan yang membutuhkan tindakan. Gunakan [rencana utama](../analisis-penyederhanaan-manajemen-arsip.md) dan pertahankan bahasa Indonesia yang sederhana.

### P2A — Susunan dan kondisi halaman

- Periksa [controller dashboard](../../../app/Http/Controllers/Elabel/ElabelDashboardController.php). Batasi perubahan pada penyajian beranda unit. Bedakan sistem belum siap, tidak ada unit operasional yang dapat diakses, harus memilih unit, dan unit aktif. Jangan tampilkan lencana “Unit Aktif” tanpa unit. Jangan tampilkan statistik nol saat sistem belum siap.
- Saat satu unit sudah dipilih otomatis cukup tampilkan identitas unit. Pertahankan pemilih untuk banyak unit serta ketika satu unit masih harus dipilih ulang. Jaga POST, CSRF dan alur pemilihan existing. Hindari pengulangan nama dan kode unit di beberapa tempat.
- Urutan beranda aktif dari atas ke bawah adalah identitas dan ganti unit, pencarian dan tombol Tambah Arsip, pintasan Peminjaman dan Catat Pengembalian, Perlu Ditindaklanjuti, lalu Ringkasan dan alat lainnya. Pertahankan pencarian GET q dan seluruh tujuan sebelumnya. Impor, unggah massal, cek fisik, laporan dan arsip keluar tetap dapat dijangkau sesuai fitur dan izin.
- Pisahkan pinjaman terlambat, pengajuan pinjam menunggu, permintaan scan menunggu dan cek fisik berjalan dari total arsip, pinjaman aktif serta kelengkapan digital. Arsip fisik tanpa scan bukan kesalahan. Jangan menjumlahkan kategori tumpang-tindih. Tampilkan pesan antrean kosong hanya jika semua sumber relevan berhasil dimuat dan benar-benar kosong. Pertahankan pintasan ke layanan.
- Gunakan elemen tautan dan formulir biasa yang berfungsi tanpa JS. Utamakan komponen Bootstrap yang tersedia. Jika diperlukan, batasi gaya pada beranda di dalam .arsip-bidang-scope dalam resources/css/pages/_arsip-bidang.scss. Hindari perubahan layout global atau dependensi baru.

### P2B — Hitungan pinjaman menunggu

- Tambahkan pending_physical_loans_count pada [ArchiveSummaryQuery](../../../app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php), termasuk hasil kosong. Gunakan ArchiveLoan dengan jenis_layanan pinjam_fisik, status_persetujuan pending, dan penyaring item yang sama dengan hitungan scan. Cocokkan dengan [servicesIndex](../../../app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php). Jangan menampilkan angka lintas unit atau dokumen di luar cakupan izin.
- Tautkan ke elabel.dynamic.services.index dengan jenis_layanan=pinjam_fisik dan status=pending. Pertahankan filter scan, pinjaman terlambat, dan zona waktu Asia/Makassar. Uji kesetaraan angka dengan jumlah seluruh hasil daftar, termasuk bila hasil lebih dari satu halaman.
- Ukur perubahan jumlah kueri dan waktu muat pada data setara. Hindari kueri per dokumen. Jangan mengubah aturan persetujuan, status pinjaman, proses pengembalian, nilai awal formulir layanan atau hak akses. Tidak ada migrasi, perubahan konfigurasi global, API baru atau sakelar UI baru.

## 4. Syarat penerimaan dan penyerahan

- Buat tes P2 untuk keempat kondisi halaman, tiga peran, unit A/B, izin sensitif aktif dan dicabut, fitur opsional mati, daftar kosong, data campuran, status ditolak dan dikembalikan, serta batas kemarin/hari ini WITA. Pastikan URL dan hitungan cocok. Verifikasi dashboard khusus tetap terpisah.
- Pada lingkungan terisolasi jalankan tes Archive dan Elabel SQLite FK aktif serta MySQL 8, kedua tes JS secara terpisah, build Vite dan git diff --check. Jangan menghapus asersi lama untuk sekadar meluluskan perubahan. Jika suatu alat tidak tersedia, nyatakan NOT TESTED beserta penyebabnya.
- Lengkapi bukti browser dengan server uji, data sintetis dan akun latihan. Periksa klik dan keyboard pada tautan beranda, pergantian unit, kembali dari registrasi berisi draf, pembatalan saat ada peringatan, pencarian, tautan antrean, fitur mati, tampilan tanpa JS dan keterbacaan mobile. Jika draf hilang atau pengguna melihat data unit lain, hentikan dan laporkan. Jangan mengubah transaksi untuk menutup masalah UX.
- Simpan bukti baru di evidence/p1-1/ dan evidence/p2/. Jangan menimpa pembanding P0/P1 atau menyimpan token, kredensial dan data nyata. Buat **12-P2-HASIL.md** berisi hasil P1.1, P2A dan P2B, berkas berubah, bukti tes, perbandingan kueri, temuan terbuka serta cara membatalkan perubahan per tahap. Pemulihan harus mempertahankan pekerjaan pengguna dan tidak menyentuh data.
- Berhenti setelah laporan. Codex akan mengaudit ulang sebelum P3. Uji pemahaman pengguna dengan tugas mencari surat, memulai registrasi dan menemukan permintaan menunggu tetap diperlukan sebelum menetapkan rancangan registrasi.
