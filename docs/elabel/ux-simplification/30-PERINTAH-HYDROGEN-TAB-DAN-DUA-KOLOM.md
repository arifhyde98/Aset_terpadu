# 30 — Perintah Hydrogen untuk menyederhanakan navigasi dan tata letak Manajemen Arsip

**Disetujui untuk implementasi lokal dalam satu paket.** Hydrogen mengerjakan, menguji, dan memperbaiki temuan sampai siap diserahkan. Codex meninjau satu kali setelah penyerahan gabungan. Tidak perlu membuka kembali P0–P8 atau menunggu persetujuan antarbagian.

Acuan kerja adalah [audit 29](29-AUDIT-TAB-DAN-DUA-KOLOM.md) pada `34d9748` dan [hasil akhir sebelumnya](28-AUDIT-GABUNGAN.md). Angka usulan dalam audit berasal dari simulasi. Ukur ulang pada halaman hasil implementasi.

## Urutan pengerjaan

1. **Layanan dan Pengembalian.** Beri antrean seluruh lebar konten. Sediakan tombol **Ajukan Layanan** yang membuka formulir di halaman yang sama dengan satu tindakan, termasuk tanpa JS. Buka otomatis untuk dokumen terpilih dari detail atau galat pengajuan. Galat keputusan harus kembali ke tindakan terkait. Pertahankan isi draf saat panel ditutup dan dibuka, perlindungan lintas unit, pilihan sah setelah galat, konteks scan dan batas dokumen elektronik.
   - Gunakan dua tab Permintaan dan Pengembalian. Tampilkan Semua, Menunggu, Dipinjam dan Terlambat sebagai filter cepat. Tempatkan jenis fisik/scan, status termasuk dikembalikan, ditolak dan disetujui, serta rentang tanggal dalam Filter lainnya. Tampilkan ringkasan filter aktif saat tertutup.
   - Hilangkan pintasan dan tombol header yang menduplikasi navigasi. Pertahankan Terima Kembali per dokumen, tautan lama, jalur dari beranda dan tombol kembali. Uji persetujuan, penolakan, penyelesaian scan dan pengembalian sesuai izin, termasuk alasan wajib, konfirmasi dan batal.
2. **Katalog, Arsip Keluar dan Berkas Kegiatan.** Dahulukan Cari Dokumen dan Tambah Arsip. Gunakan tab Katalog dan Arsip Keluar. Pindahkan Belum Digitalisasi ke filter cepat. Sediakan Masih keluar dan Semua riwayat di Arsip Keluar. Pertahankan Jelajahi per jenis beserta jumlah per jenis dan tautan sekunder Berkas Kegiatan. Di Berkas Kegiatan gunakan Kembali ke Katalog serta tab Berkas Kegiatan dan Templat bila tersedia.
3. **Registrasi dan proses massal.** Pertahankan langkah 1–3. Pada Tambah Arsip, kelompokkan Impor data dan Unggah lampiran dalam Proses massal. Di halaman massal pertahankan akses langsung beserta konteks batch dan hapus tautan Impor ganda. Pertahankan urutan unduh templat lalu unggah data. Pastikan ekspor dapat dijalankan sendiri tanpa validasi unggah. Pertahankan pasangan isian pendek yang masih muat.
4. **Penyimpanan dan Pemindahan.** Pertahankan Box, Map, Ruangan dan Rak. Tempatkan Cek Fisik sebagai aksi pada Box dan pertahankan sidebar. Sisakan satu Cetak Label umum serta cetak per box. Gunakan kartu di ponsel untuk Ruangan dan Rak. Dahulukan Catat Pemindahan dan hubungkan dua arah dengan Riwayat. Uji dengan riwayat terisi dan teks panjang. Susun vertikal jika dua kolom menyulitkan pembacaan.
5. **Laporan, Retensi dan Pengaturan.** Pertahankan empat tujuan laporan sesuai akses, gunakan navigasi ringkas di ponsel dan kartu untuk Riwayat Aktivitas. Tautkan Tinjauan Retensi dari Rekapitulasi dan JRA dari Kelola Jenis secara kontekstual. Pertahankan tab Tinjauan dan Aturan JRA, hapus tombol header duplikat. Di Kelola Jenis dan Aturan Retensi tampilkan daftar dahulu, buka formulir tambah saat diminta atau saat validasinya gagal. Sediakan akses terpisah bagi Superadmin ke Unit Pengelola dan Izin Dokumen Sensitif, termasuk saat izin pertama belum dibuat.
6. **Detail dan Lihat Ringkas.** Pertahankan dua kolom detail di layar lebar. Di ponsel urutkan informasi, file, lalu aksi ubah, unggah versi dan izin sesuai hak akses. Pertahankan empat panel ringkasan dan bedakan Riwayat File dari Riwayat Aktivitas. Periksa perpindahan dokumen A ke B agar informasi dokumen sebelumnya tidak tertinggal.

## Aturan bersama dan uji regresi

- Sesuaikan [navigasi utama](../../../app/Services/Elabel/ArchiveNavigation.php), [navigasi lokal](../../../app/Services/Elabel/ArchiveLocalNavigation.php) dan [partial](../../../resources/views/elabel/dynamic/partials/local-nav.blade.php) seperlunya. Gunakan GET untuk navigasi dan filter. Jika hanya satu tujuan tersedia, cukup judul. Jika tidak muat satu baris di ponsel, gunakan daftar yang bisa dibuka dengan keyboard tanpa JS. Hindari pengulangan nama unit bila bilah unit sudah terlihat.
- Perbarui [tes navigasi](../../../tests/Feature/ArchiveUxV3P2LocalNavigationTest.php) dan tambahkan regresi terkait. Saat halaman diwakili tab, tepat satu tab halaman aktif. Uji penanda filter secara terpisah. Jangan melonggarkan asersi izin atau sekadar menghitung teks dalam HTML.
- Uji rentang `date_from` dan `date_to` melalui pintasan dan formulir GET. Dari scan ke Menunggu, pertahankan scan dan tanggal. Saat memilih Dipinjam, gunakan `jenis_layanan=pinjam_fisik` dan `status=approved` serta lepaskan kondisi terlambat. Semua melepas batasan status cepat dan mempertahankan filter lain yang relevan. Reset membersihkan filter secara eksplisit. Uji Katalog dengan kata kunci, tahun, bentuk dan `type_id` saat mengaktifkan dan menonaktifkan `digital=missing`. Kembali ke halaman pertama saat hasil berubah.
- Pertahankan ambang **880 px lebar panel** untuk tabel Layanan. Uji kartu dan tabel dengan JS aktif dan mati. Verifikasi kontrol terlihat, dapat difokuskan, mengarah ke dokumen yang tepat, konfirmasi mengirim satu POST dan Batal tidak mengirim POST.
- Uji Admin Arsip, Admin dan Superadmin di dua unit sintetis, termasuk izin minimum, dicabut atau kedaluwarsa, fitur mati dan skema belum siap. Jangan bocorkan metadata, file atau URL terlarang ke HTML tersembunyi. Akses menu pengelolaan izin tidak memberi hak atas dokumen.

## Bukti penerimaan

Gunakan data sintetis sebanding dengan audit, termasuk dua permintaan. Ukur keadaan awal setelah animasi selesai tanpa menggulir. Catat lebar panel, posisi awal daftar, batas atas bilah bawah jika ada dan jumlah baris terlihat. Sertakan gambar sebelum dan sesudah untuk Layanan dan Katalog.

| Layar | Hasil yang harus diperiksa |
|---|---|
| 360×800 | Kolom pencarian Katalog dan awal kartu Layanan masing-masing terlihat di atas bilah bawah. Ruangan, Rak dan Riwayat Aktivitas terbaca tanpa geser mendatar. |
| 1024×768 | Layanan memilih kartu atau tabel sesuai ruang panel. Formulir dan aksi dapat dijangkau. |
| 1366×768 | Dua baris contoh Layanan terlihat sebagai tabel tanpa geser mendatar. |
| 1920×1080 | Tabel Layanan tetap tampil dan aksi per baris berfungsi. |

Periksa halaman terdampak dengan data biasa, kosong, panjang dan validasi gagal. Jalankan regresi Archive|Elabel dengan SQLite FK aktif, tes JS terkait, lint, build Vite terisolasi dan `git diff --check`. Jalankan MySQL privat dan Chrome bila tersedia. Bedakan hasil render, interaksi dan transaksi. Tandai pemeriksaan yang belum dijalankan beserta alasannya.

## Batas kerja dan penyerahan

Catat baseline Git termasuk berkas baru. Pertahankan pekerjaan yang ada, termasuk audit 29. Batasi perubahan pada pembentuk navigasi, Blade, JS dan SCSS lokal, tes serta laporan. Pertahankan rute, kontrak parameter, validasi server, transaksi, izin, isolasi unit, sakelar fitur dan pemeriksaan skema. Jangan mengubah database produksi, migrasi, konfigurasi, layout global atau `public/build` aktif. Tanpa commit, push atau deploy.

Perbaiki temuan dalam lingkup dan uji ulang. Jika ada hambatan di luar lingkup, catat dampak dan lanjutkan bagian independen. Serahkan satu **31-HASIL-TAB-DAN-DUA-KOLOM.md** di direktori ini berisi baseline, berkas berubah, hasil per kelompok, ukuran aktual, perintah dan hasil uji, risiko tersisa serta cara pemulihan. Simpan bukti lokal tanpa data riil atau token di `evidence/tab-kolom-implementasi/` dan pertahankan bukti simulasi. Berhenti setelah penyerahan untuk audit akhir Codex. Persetujuan rilis masih terpisah.
