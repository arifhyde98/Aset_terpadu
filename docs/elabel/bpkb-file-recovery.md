# Pemulihan berkas eLABEL

Operator memeriksa katalog, arsip termasuk yang telah dipulihkan, serta berita acara dengan akun sistem yang menjalankan aplikasi. Pastikan server web menolak akses langsung ke /storage/elabel/ termasuk melalui symlink. Uji URL langsung dan pratinjau terotorisasi secara terpisah. Disk local harus privat dan mendukung hard link untuk publikasi salinan tanpa menimpa berkas.

1. Catat revisi aplikasi dan jumlah dokumen per status. Sebelum perubahan data, cadangkan database serta kedua disk, lalu uji pemulihan cadangan di staging.
2. Jalankan `php artisan elabel:audit-bpkb-files --csv`. Tanpa flag CSV tidak ada laporan yang ditulis. Laporan privat di reports/elabel mencatat satu baris per kolom berkas. SHARED_REFERENCE dapat tumpang tindih dengan kategori lain. Pemeriksaan PDF mencakup penanda awal dan akhir, bukan validasi isi setiap halaman.
3. Periksa LEGACY_FOUND dan identitas pemiliknya. Pratinjau menggunakan path tercatat pada local dan public, lalu mencari nama yang sama di folder BPKB lama jika path tidak ditemukan. Konflik checksum tidak dipilih otomatis. Periksa manual CONFLICT, CORRUPT, EXTERNAL, PERMISSION_DENIED dan MISSING. NO_FILE berarti referensi kosong.
4. Simulasikan `php artisan elabel:repair-bpkb-files --id=8149 --dry-run`. ID mengacu ke induk dan semua referensi bpkb_id yang cocok. Tanpa ID cakupannya seluruh katalog dan riwayat. Tinjau keterkaitan arsip lama yang pernah mendapat ID induk baru.
5. Setelah verifikasi, jalankan dengan --execute menggantikan --dry-run. Perintah ini terpisah dari deployment. Salinan PDF masuk ke elabel/bpkb dan berita acara ke elabel/loans/ba_pinjam atau ba_kembali. Sumber dipertahankan. Jalankan ulang audit dan uji pratinjau. File yang sama pada dua disk masih perlu pengamanan di server web.
6. Untuk migrasi transaksi lama gunakan `php artisan elabel:migrate-borrowed-bpkb --dry-run` terlebih dahulu. Tanpa --dry-run perintah ini mengubah data. Untuk transaksi yang sudah dimigrasikan gunakan audit dan repair.

## Rollback

Hentikan penulisan yang terkait. Cocokkan jurnal JSONL privat dengan nilai aktual dan checksum. Jurnal ditulis sebelum commit sehingga baris gagal dapat tercatat. Pulihkan referensi lama hanya bila tujuan masih cocok dan tidak ada perubahan lanjutan. Periksa salinan tanpa referensi setelah transaksi gagal. Jangan menghapus sumber atau salinan yang masih dirujuk. Gunakan cadangan yang konsisten untuk memulihkan transaksi bila diperlukan, lalu kembalikan revisi aplikasi dan ulangi audit.
