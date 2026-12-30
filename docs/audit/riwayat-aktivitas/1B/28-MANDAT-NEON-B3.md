# 28 · Mandat Neon B3 — Standardisasi pencatatan aktivitas

Mulai implementasi di salinan terisolasi. Baca keputusan 27 dan 12, rancangan 08, matriks 02, spesifikasi 1B, serta aturan isolasi dokumen 18. Keputusan 12 berlaku jika rancangan 08 berbeda. Gunakan perangkat yang tersedia tanpa memasang skill tambahan.

## Acuan kerja

- Gunakan commit integrasi B2 R2 di main sebagai acuan. Verifikasi bahwa commit tersebut mencakup perbaikan pencarian B1 `23eebd3` dan layanan B2. Catat SHA yang digunakan, lalu buat salinan baru dengan git archive di luar document root.
- Patch lengkap R2 sudah terintegrasi. Jangan menerapkannya kembali. Calon migrasi hanya boleh dipasang di database uji terisolasi. Biarkan fitur B2 nonaktif di production.
- Gunakan data sintetis, kunci sementara, vendor lokal salinan, SQLite dalam memori dan MySQL privat tanpa jaringan. Jalankan IsolatedDatabaseGuard sebelum persiapan skema dan operasi tulis. Jangan menyalin .env, data atau log asli. Jangan mengubah kode aktif, DB, cache, konfigurasi, indeks Git atau remote production. Tanpa commit, push, deploy atau aktivasi retensi.

## Urutan implementasi

1. Cocokkan matriks 02 dengan pemanggil aktual. Tetapkan satu penanggung jawab pencatatan per aksi. Tandai aksi wajib audit, aksi rutin dan pekerjaan turunan. Jadikan penghapusan akun dan perubahan kendaraan sebagai dua jalur pertama untuk membuktikan mekanisme sebelum memperluas cakupan.
2. Pisahkan layanan tulis ActivityRecordingService dari layanan baca ActivityLogService. Satukan sanitasi, validasi modul eksplisit, aksi, subjek, identitas pelaku saat kejadian, OPD dan KPB asal. Bedakan ID peristiwa dari ID korelasi. Pertahankan tiga sumber lama dan kompatibilitas saat proyeksi B2 nonaktif. Jangan mengisi identitas historis dari profil saat ini.
3. Simpan bukti wajib atau antrean persisten dalam transaksi bisnis yang sama. Batalkan tindakan administratif bila jurnal wajib gagal. Gunakan afterCommit untuk pekerjaan turunan. Pastikan pengulangan aman dari duplikasi. Uji kegagalan proyeksi, pemulihan dan jalur baca B1. Catatan kegagalan harus tersanitasi.
4. Terapkan pola teruji pada jalur prioritas matriks 02 termasuk observer, autentikasi, operasi massal dan rekonsiliasi lintas modul. Untuk operasi massal catat satu ringkasan per operasi yang berhasil tanpa mematikan event bisnis lain. Pertahankan perilaku B1 saat penghapusan ditolak, transaksi dibatalkan atau avatar gagal dihapus.
5. Dokumentasikan cakupan Bangunan, Sistem dan archive_events. Tunda tab baru, perluasan akses arsip dan perubahan aturan retensi. Jangan menghapus log sumber atau mengaktifkan penulisan ganda di production.

## Bukti dan serah terima

- Uji sukses, rollback, percobaan ulang, benturan ID, kegagalan tulis, duplikasi, lintas OPD/KPB, ketiadaan data sensitif dan kompatibilitas fitur nonaktif. Jalankan regresi 1A, B1, B2 dan B3 termasuk tes kolasi pada MySQL. Pisahkan basis data uji bila fixture berbeda. Laporkan tes lulus, gagal dan dilewati per mesin.
- Di direktori audit 1B serahkan `29-B3-MATRIKS-PENCATATAN.md`, `30-B3-IMPLEMENTASI-DAN-UJI.md` dan `b3-isolated.patch` berisi perubahan B3 saja terhadap commit integrasi B2 R2. Sertakan SHA-256, cara reproduksi, hasil pemeriksaan penerapan pada salinan baru, risiko dan cara menonaktifkan perubahan.
- Tandai jalur yang belum selesai. Akhiri dengan READY FOR DIRECTOR B3 REVIEW atau PARTIALLY COMPLETED sesuai bukti. Berhenti sebelum integrasi production.
