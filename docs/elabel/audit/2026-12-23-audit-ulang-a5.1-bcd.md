# Audit ulang A5.1 B–D • 23 Desember 2026

Basis bd7e8c6, salinan privat. Patch AGY berhasil diterapkan di salinan bersih dengan pemeriksaan spasi. Isi 42 berkas identik dengan salinan AGY. Tujuh berkas baru, 35 diubah, nol penghapusan. SHA-256 final.patch 8f34915ec24136578f30d470f3bf248cd32e38da920df940b7b27552b33f711e.

## Sisa perbaikan

**P1 • Mencabut seluruh hak dari web.** Kedua formulir di resources/views/elabel/dynamic/catalog/show.blade.php dan sensitive-grants.blade.php memakai checkbox abilities[]. Tanpa centang, Chrome mengirim _method, _archive_unit_id, user_id dan token CSRF tetapi tidak mengirim abilities. Token sengaja dikeluarkan dari log. SyncArchiveItemGrantsRequest mewajibkan present dan array. Setelah satu hak view_metadata diberikan, permintaan tanpa centang ditolak dengan pesan validasi dan detail tetap 200. Sebagai pembanding pengiriman array kosong eksplisit melalui JSON berhasil, detail kemudian 403. Otorisasi backend tetap bekerja. Uji RevokeTest.php mencetak hasil jalur web dan memeriksa hasil pencabutan JSON. Lihat grants.log dan revoke.log.

**P2 • Nilai opsi 0 hilang.** Chrome mempratinjau 0 dan 1. POST dengan data hasil form menghasilkan hanya 1 pada versi awal. ArchiveFormBuilderController.php baris 100 memakai array_filter tanpa callback, yang menghapus string "0". Gunakan filter string kosong eksplisit seperti di ArchiveTypeVersionService.php. Lihat ZeroTest.php dan zero.log.

## Bukti pengujian

- SQLite 83/83 dengan 1.233 assertion. Cache konfigurasi dan rute aktif 22/22 dengan 318 assertion. Lihat lite.log dan lite-cache.log.
- Simulasi asli kegagalan kueri setelah commit lulus. PDF lama dan baru ada, database merujuk PDF baru. Tes permanen juga mencakup rollback. Lihat commit.log.
- Registrasi rahasia petugas sekarang dialihkan ke katalog dengan tujuan 200. Tes izin pertama, penolakan akses tanpa izin dan pembatasan isi JSON lulus. Lihat browser.log dan ArchiveSensitiveOperationsTest.
- Chrome headless 390 dan 1366 piksel memakai HTML hasil Laravel dan aset Vite lokal. Klik tambah/hapus, pratinjau dan submit JS diuji. FormData kedua ukuran identik, diteruskan ke tes HTTP Laravel dengan unit sintetis. Dua kolom tersimpan, baris kosong diabaikan, tiga opsi tetap identik sesudah publikasi ulang. Tombol Terapkan berada di dalam layar. Lihat ui.log, capture.log, grants.log, dashboard390.png dan forms1366.png.
- Profil browser tidak terhubung ke layanan eksternal. Sebagian gambar eksternal tidak dimuat. Pengujian ini tidak mencakup sesi login SSO riil atau submit browser ke server live.
- Build Vite lulus. Pemeriksaan php -l lulus pada 39 berkas PHP termasuk Blade. Lihat build.log dan lint.log.
- Migrasi kosong MySQL kembali mengalami masalah FK lama aset_bangunan.opd_id (3780). Pengulangan melewati tabel yang sudah terbentuk. Ini membatasi kesimpulan tentang instalasi dari nol. Lihat migrate.log dan retry.log.
- Uji dua koneksi dan restore MySQL aktual tujuh berkas adalah bukti putaran sebelumnya di /tmp/bcdcheck.2mbuEf0c/checks.log. Keduanya tidak diulang untuk patch ini.
- MySQL 8.0.46 seluruh Archive dan eLABEL 115/115, 1.445 assertion. Dengan cache aktif 22/22, 318 assertion. GET sesudah registrasi internal dan rahasia sama-sama 200. Kueri daftar anggota lulus dengan pemisahan unit dan anggota dicabut. Lihat my.log, my-cache.log dan Detail.log.
- Pengujian tambahan MySQL di luar 115 tes juga membuktikan kasus P1 dan P2 di atas. Lihat myCapture.log, myRevoke.log dan myZero.log. Hasil OK di myRevoke.log mencakup uji pembanding JSON. Baris detail after empty checkboxes 200 membuktikan izin masih aktif pada percobaan web.
- Lima role diuji pada tujuh halaman saat fitur aktif dan nonaktif. Admin Arsip tetap ditolak 403 di SIPAT, eRANDIS, Bangunan dan ketiga katalog khusus. Lihat Role.log.
- Semua tes proyek di SQLite sementara 193 tes, 35 error dan satu gagal. Nama 36 tes bermasalah identik dengan putaran sebelumnya. Tidak ada nama kegagalan tambahan. Lihat fullfast.log dan regression.diff.
- Server MySQL uji telah dimatikan. Data dan akun uji sintetis. Tidak ada penerapan patch ke production.

## Keputusan

Empat perbaikan utama terverifikasi pada skenario asal. Tahan pilot dan A6 sampai alur pencabutan hak dan opsi nol diperbaiki, diuji ulang, dan pemeriksaan SSO riil dilakukan di lingkungan yang diizinkan. Instruksi perbaikan di PROMPT-AGY.md.
