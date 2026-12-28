# 32 — Audit duplikasi navigasi Manajemen Arsip

28 Desember 2026 · Acuan Git `8281bab`

**Baris tab Pengaturan dihapus dari empat halaman.** Admin dan Admin Arsip tetap memiliki dua tujuan. Superadmin memiliki empat tujuan, termasuk Unit Pengelola Arsip dan Izin Dokumen Sensitif. Sidebar, menu horizontal dan menu ponsel menggunakan [ArchiveNavigation](../../../app/Services/Elabel/ArchiveNavigation.php). Tanpa JavaScript, daftar lipat **Pengaturan arsip lainnya** mengambil tautan dari sumber yang sama dan melewati halaman aktif. Tautan Aturan JRA di Kelola Jenis serta Kembali ke Katalog di Izin Dokumen Sensitif tetap tersedia.

## Hasil pemeriksaan

Perbandingan memakai URL tujuan tab dan submenu, kemudian memeriksa konteks tombol, filter, modal dan variasi kartu atau tabel. Angka menunjukkan jumlah tujuan tab yang juga ada di submenu saat fitur opsional tersedia. Menu desktop dan ponsel dihitung sekali karena digunakan pada tata letak berbeda.

| Bagian | Tujuan yang sama | Keputusan |
|---|---:|---|
| Pengaturan | 2/2 atau 4/4 sebelumnya | Hapus tab. Masing-masing tujuan sudah memiliki submenu sendiri. |
| Katalog | 1/2 | Pertahankan. Arsip Keluar hanya tersedia di navigasi lokal pasangan ini. Tambah Arsip dan Jelajahi per jenis membantu melanjutkan pekerjaan dari hasil pencarian. |
| Layanan | 1/2 | Pertahankan. Pengembalian perlu akses langsung. Terima Kembali berada pada baris dokumen, meski saat ini membuka daftar pengembalian umum. |
| Penyimpanan | 1/5 | Pertahankan. Map, Ruangan, Rak dan Cetak Label tidak memiliki submenu sendiri. Cetak per box membawa identitas box. |
| Laporan | 2/4 | Pertahankan. Laporan Penyimpanan dan Peminjaman diakses dari tab. Riwayat Aktivitas tetap bisa dibuka ketika laporan opsional mati. |
| Retensi | 1/2 | Pertahankan. Aturan JRA melengkapi Tinjauan. |
| Impor dan Unggah | 1/3 | Pertahankan akses silang antarproses massal. Pada Tambah Arsip sudah tersedia menu Proses massal. |
| Berkas Kegiatan dan Templat | 2/2 | Pertahankan sementara untuk perpindahan antara daftar dan templat. Saat fitur templat mati, tab tunggal sudah disembunyikan. |

## Duplikasi lain yang layak ditindaklanjuti

1. Di [detail Berkas Kegiatan](../../../resources/views/elabel/dynamic/dossiers/show.blade.php), tombol Kembali dan tab Berkas Kegiatan sama-sama membuka daftar. Pertahankan satu tombol Kembali ke Berkas Kegiatan dan jadikan Daftar Dokumen tautan ke Katalog.
2. Di [Cek Fisik](../../../resources/views/elabel/dynamic/inventories/index.blade.php), tab Stock Opname membuka halaman yang sedang dilihat. Tab Daftar Box mengulang Lokasi & Box. Satu tautan Kembali ke Daftar Box cukup untuk jalur balik.
3. Di Katalog dan Layanan, Semua dan Reset dapat menghasilkan alamat identik ketika tidak ada filter. Saat ada kriteria tambahan, Semua mempertahankan kriteria yang relevan dan Reset membersihkannya. Pertimbangkan menampilkan Reset hanya saat filter aktif.

Ketiga temuan ini merupakan rekomendasi. Perubahan tampilan pada paket ini dibatasi pada Pengaturan. Panel Lihat Ringkas memuat isi berbeda. Tautan di modal, alternatif tanpa JS serta aksi yang bergantian antara kartu dan tabel tetap dipertahankan.

## Verifikasi

- Pemeriksaan DOM pada 26 halaman Laravel dengan Admin Arsip sintetis dan fitur opsional aktif menghasilkan 26 respons HTTP 200. Detail Berkas Kegiatan dan tab khusus Cek Fisik juga diperiksa dari Blade.
- Tes navigasi mencakup Admin Arsip, Admin dan Superadmin, tujuan aktif di sidebar dan menu ponsel, ketiadaan tab Pengaturan, tautan cadangan serta pembatasan akses.
- Regresi `Archive|Elabel` di salinan SQLite terisolasi dengan foreign key aktif lulus 292 tes dan 5.721 asersi. Tidak ada perubahan database, rute, kebijakan akses, JS atau CSS.
- Chrome pada 360×800 dan 1366×768, dengan dan tanpa JS, memeriksa Kelola Jenis dan Pengaturan Penyimpanan sebagai Admin Arsip sintetis. Delapan kombinasi menunjukkan nol tab lokal, tidak ada pelebaran halaman dan tautan tujuan lain tersedia. Pengujian dilakukan pada HTML hasil render terisolasi, tanpa sesi pengguna produksi.
