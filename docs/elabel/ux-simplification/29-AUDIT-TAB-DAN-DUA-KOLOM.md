# Audit tab dan dua kolom Manajemen Arsip

28 Desember 2026 · Audit lanjutan atas 34d9748 · Usulan untuk ditinjau

**Prioritas pertama adalah memperlihatkan antrean Layanan sebelum formulir baru.** Setelah itu, ringkas Katalog dan pisahkan tindakan tambah dari daftar master. Pertahankan fungsi, alamat halaman, izin, dan batas unit.

## Bukti visual

Chrome lokal, akun Admin Arsip sintetis, fitur opsional diaktifkan di salinan uji. Sebanyak 26 halaman dirender Laravel dan diukur pada 360×800 serta 1366×768. Lima halaman juga diperiksa pada 1024×768 dan 1920×1080. Navigasi khusus Superadmin ditinjau dari kode. Angka menunjukkan posisi dan ukuran, bukan waktu kerja pengguna. Data contoh Layanan memuat dua permintaan.

| Layar | Lebar daftar sekarang → usulan | Awal panel dari atas sekarang → usulan | Hasil usulan |
|---|---:|---:|---|
| 360×800 | 304 → 304 px | 1.961 → 640 px | Awal kartu terlihat di layar pertama |
| 1024×768 | 469 → 712 px | 640 → 383 px | Kartu lebih lebar |
| 1366×768 | 685 → 1.044 px | 537 → 383 px | Dua permintaan tampil sebagai tabel |
| 1920×1080 | 1.021 → 1.547 px | 483 → 403 px | Tabel tetap tampil |

Perbandingan memakai HTML yang sama setelah animasi masuk selesai. Simulasi di browser meringkas judul, tab serta filter dan menyembunyikan formulir. Tombol baru hanya contoh visual. Dalam percobaan terpisah, menyembunyikan kolom formulir saja menghemat 746 px di ponsel. [CSS panel](../../../resources/css/pages/_arsip-bidang.scss) menggunakan ambang 880 px berdasarkan ruang panel. Pertahankan ambang ini agar tabel sempit tidak dipaksakan.

Gambar lokal tersimpan di `evidence/tab-kolom/` dengan nama lebar layar diikuti `-before.png` dan `-after.png`. Bukti lokal dikecualikan dari Git.

## Keputusan per kelompok

| Kelompok | Temuan dan usulan |
|---|---|
| Layanan dan Pengembalian | Saat ini ada lima tab, enam pintasan, dua pilihan filter dan tombol Halaman Pengembalian. Pertahankan dua tab **Permintaan** dan **Pengembalian**. Gunakan filter cepat Semua, Menunggu, Dipinjam, Terlambat. Sediakan jenis fisik/scan, dikembalikan, ditolak, disetujui dan tanggal di Filter lainnya. Tampilkan filter aktif meski panel ditutup. Pertahankan aksi Terima Kembali pada dokumen terkait. |
| Katalog dan Arsip Keluar | Enam tab memakai enam baris atau 267 px di ponsel. Dahulukan Cari Dokumen dan Tambah Arsip. Sisakan Katalog dan Arsip Keluar. Jadikan Belum Digitalisasi filter cepat. Di Arsip Keluar beri pilihan Masih keluar atau Semua riwayat. Pertahankan Jelajahi per jenis dan Berkas Kegiatan sebagai tautan sekunder. Halaman Jenis Arsip memuat jumlah per jenis, sehingga fungsinya lebih luas dari filter. |
| Berkas Kegiatan | Daftar Dokumen mengarah kembali ke katalog. Pakai tautan Kembali ke Katalog. Pertahankan Berkas Kegiatan dan Templat jika tersedia. |
| Registrasi | Tiga tautan navigasi menghabiskan 132 px di ponsel sebelum petunjuk tiga langkah. Pada Tambah Arsip, pindahkan Impor data dan Unggah lampiran ke menu Proses massal. Pertahankan akses langsung di halaman massal dan hilangkan tautan Impor ganda pada Unggah. Langkah 1–3 tetap terlihat. |
| Penyimpanan | Cek Fisik hanya muncul sebagai tab dari Box dan telah ada di sidebar. Jadikan tindakan kontekstual pada Box. Pertahankan akses Box, Map, Ruangan dan Rak. Sediakan satu Cetak Label umum dan tetap pertahankan cetak per box. Di ponsel, tabel Ruangan dan Rak selebar 800 px dalam area 268 px membutuhkan geser mendatar. Gunakan kartu ringkas. |
| Laporan | Tinjauan Retensi hanya ditambahkan pada Rekapitulasi. Jadikan tautan kontekstual. Pertahankan empat tujuan laporan jika tersedia, dipilih lewat navigasi ringkas di ponsel. Riwayat Aktivitas juga memiliki tabel 800 px dalam area 268 px. |
| Retensi | Pertahankan Tinjauan dan Aturan JRA. Hilangkan tombol header yang mengulang tujuan tab di kedua halaman. |
| Pengaturan | Pisahkan akses Superadmin ke Unit Pengelola dan Izin Dokumen Sensitif agar tidak perlu menebak halaman perantara. Tautan JRA yang hanya muncul pada Kelola Jenis menjadi tautan kontekstual. Pertahankan pintu izin pertama bagi Superadmin. |
| Lihat Ringkas | Empat panel berisi informasi berbeda. Pertahankan dan bedakan nama Riwayat File dari Riwayat Aktivitas. Jangan menampilkan berkas tanpa izin. |

Jika hanya ada satu tujuan yang diizinkan, gunakan judul halaman tanpa baris tab tunggal. Gunakan tautan GET yang tetap berfungsi tanpa JavaScript. Pada ponsel, pakai daftar navigasi yang dapat dibuka jika tujuan tidak muat satu baris. Hindari mengulang nama unit ketika bilah unit sudah terlihat.

## Kapan dua kolom berguna

- **Layanan** — tampilkan daftar selebar konten. Ajukan Layanan membuka formulir di halaman yang sama. Buka otomatis saat datang dari detail dengan item terpilih atau ketika validasi gagal. Jangan hilangkan draf atau konteks scan.
- **Kelola Jenis dan Aturan Retensi** — daftar lebih dahulu. Formulir tambah dibuka saat diperlukan. Di ponsel, daftar jenis saat ini baru mulai sekitar 1.911 px dari atas dan daftar aturan sekitar 1.381 px.
- **Pemindahan** — pertahankan Catat Pemindahan sebagai tugas utama. Sediakan tautan langsung Riwayat dan sebaliknya. Dua kolom dapat dipertahankan saat panel riwayat cukup lebar. Pada 1366 px panelnya 685 px. Sampel riwayat kosong, sehingga kepadatan baris perlu diuji dengan data.
- **Detail dokumen** — informasi dan berkas saling melengkapi. Pertahankan dua kolom di layar lebar. Di ponsel dahulukan informasi dan file, lalu tindakan ubah, unggah versi, serta izin sesuai hak akses.
- **Impor dan unggah massal** — pertahankan urutan unduh templat lalu unggah data. Pada halaman unggah, periksa pemisahan ekspor dari unggah karena pengguna dapat menjalankannya secara mandiri. Dua kolom isian pendek seperti nomor dan tahun tetap berguna.

## Catatan teknis dan kriteria penerimaan

- [Navigasi lokal](../../../app/Services/Elabel/ArchiveLocalNavigation.php) mempertahankan tanggal pada tab layanan, sementara [pintasan dan formulir GET](../../../resources/views/elabel/dynamic/operations/services.blade.php) tidak selalu meneruskannya. Pertahankan parameter yang masih berlaku saat mengganti filter. Hapus melalui Reset secara eksplisit. Di Katalog, peralihan digital saat ini hanya meneruskan type_id. Pertahankan kata kunci, tahun dan bentuk bila relevan.
- [Pengembalian](../../../resources/views/elabel/dynamic/operations/returns.blade.php) mengulang dua tujuan tab pada header. Hindari menghapus aksi spesifik per dokumen hanya karena URL sama. Pertahankan jalur dari beranda, tautan lama dan tombol kembali.
- [Navigasi utama](../../../app/Services/Elabel/ArchiveNavigation.php) dan [tab lokal](../../../resources/views/elabel/dynamic/partials/local-nav.blade.php) harus tetap mengikuti peran, unit, fitur aktif dan kesiapan skema. Perbarui [tes navigasi](../../../tests/Feature/ArchiveUxV3P2LocalNavigationTest.php) agar memeriksa satu halaman aktif dan filter aktif secara terpisah.
- Uji tampilan biasa, kosong, data panjang, validasi gagal, izin terbatas, tanpa JS dan navigasi keyboard. Target pada 360×800 dalam keadaan awal adalah kolom pencarian Katalog dan awal kartu Layanan terlihat di atas bilah bawah. Pada 1366×768 pastikan dua baris contoh Layanan terlihat tanpa geser mendatar. Verifikasi juga formulir bisa dicapai dengan satu tindakan dan pengembalian tidak terhambat.
