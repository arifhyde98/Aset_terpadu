# Siklus BPKB

Petugas eLABEL dapat mengarsipkan BPKB setelah pengembalian dan memulihkannya tanpa kehilangan ID, PDF atau transaksi. Proses ini menggunakan tabel yang ada.

| Tindakan | Sebelum | Sesudah | Riwayat |
|---|---|---|---|
| Pinjam fisik | Tersedia | Dipinjam | Transaksi dan riwayat pinjam baru |
| Kembali | Dipinjam | Tersedia | Tanggal, petugas, berita acara dan riwayat kembali |
| Keluar | Tersedia | Dihapus | Snapshot baru di elabel_bpkb_deletes |
| Pulihkan | Dihapus | Tersedia | Penanda pemulihan pada snapshot |

Pinjam, kembali, keluar dan pulihkan induk yang masih ada mempertahankan lokasi PDF. Simpan perubahan status setelah mengunci induk dan memeriksa ulang permintaan. Pengembalian ganda ditolak. Riwayat fisik tetap disimpan. Persetujuan permintaan scan dan peminjaman fisik menggunakan jalur masing-masing.

## Katalog dan box

Gunakan scope active() untuk tampilan aktif, pencarian, OCR, rekonsiliasi dan statistik. Pemeriksaan nomor polisi dan tahun juga mencakup arsip. Verifikasi SHOW CREATE TABLE elabel_bpkb untuk memastikan plate_number_key menggunakan UPPER(TRIM(plate_number)) dan terdapat unique index bersama year. Migrasi awal proyek hanya membuat kolom nullable. Validasi aplikasi saja tidak menjamin keunikan saat dua input bersamaan pada database yang tidak menghitung kolom ini.

Hitung pinjaman fisik sebagai tempat yang dipesan. Penggabungan menerima maksimal 25 BPKB aktif di sumber dan 55 gabungan. Induk arsip berpindah bersama box, sedangkan snapshot tetap menyimpan lokasi ketika keluar. Hapus box hanya jika bebas referensi.

## Pemulihan dan penghapusan

Admin dan superadmin memulihkan dari BPKB Keluar. Periksa kesesuaian identitas, box asal dan kapasitas. Bila induk lama telah hilang, sistem membuat induk dari snapshot dan mencatat ID asal dan tujuan pada log. Bila box tidak tersedia atau penuh, periksa penempatan sebelum mencoba lagi. Lihat [pemulihan berkas](bpkb-file-recovery.md) jika PDF bermasalah.

Hanya superadmin boleh menghapus permanen arsip yang belum dipulihkan. Operasi ditolak bila masih ada riwayat pinjaman, siklus keluar terkait, referensi OCR, konflik identitas atau berkas bersama. Setelah commit, aplikasi memeriksa referensi lagi sebelum membersihkan file privat di direktori yang dikelola. Periksa log pembersihan dan audit ulang bila penyimpanan gagal. Berkas legacy dan public tidak dihapus otomatis.

## ID yang digunakan kembali

Satu arsip Penjualan yang masih terbuka dapat berbagi ID dengan kendaraan lain bila penjualan mendahului pembuatan data katalog dan kelima identitas berbeda. Sistem membandingkan tahun, nopol, nomor buku, rangka dan mesin. Nomor dinormalisasi menjadi huruf kapital dan angka. Untuk pengecualian ini setiap nomor harus memuat angka dan sedikitnya lima karakter. Data meragukan memerlukan verifikasi manual.

Petugas dapat mengarsipkan kendaraan sekarang dan memulihkannya dengan ID yang sama. Jika penjualan lama memang perlu dibatalkan, pemulihannya membuat ID baru setelah pemeriksaan duplikat katalog, arsip terbuka, box dan berkas. Referensi eksternal `tg:` tetap berupa referensi. ID asal tetap tercatat di arsip. Gunakan ID arsip dan log pemulihan untuk menelusuri kendaraan. Pengecualian ini tidak berlaku untuk hapus permanen.

## Verifikasi dan rollback

1. Cadangkan database dan storage sebelum menulis data nyata. Pastikan tidak ada worker versi lama yang masih memproses transaksi saat beralih versi.
2. Di MySQL uji terisolasi, jalankan `php artisan test --filter=Elabel` dan `php artisan test --filter=PriorityOneRbacTest`. Gunakan skema yang sesuai staging, storage palsu, dan data sintetis. Periksa status HTTP, riwayat dan checksum.
3. Uji konkurensi di MySQL dengan dua sesi berbeda yang mengajukan pinjaman untuk induk sama. Tahan kunci induk di sesi ketiga, lalu lepaskan saat kedua permintaan menunggu. Pastikan tepat satu berhasil dan satu transaksi berstatus Dipinjam.
4. Bandingkan jumlah per status dan riwayat sebelum dan sesudah. Pastikan pratinjau OPD/KPB hanya menampilkan dokumen tunggal yang cocok dengan pemilik.
5. Bila perlu rollback, hentikan penulisan terkait. Periksa setiap siklus keluar baru sebelum mengembalikan versi aplikasi. Pemulihan versi lama dapat membuat ID baru dan berbenturan dengan indeks unik. Gunakan cadangan konsisten atau rekonsiliasi yang diverifikasi, lalu pulihkan kode dan jalankan audit ulang. Rollback Git tidak memulihkan data.
