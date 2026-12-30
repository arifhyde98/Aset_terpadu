# 37 · Audit penutupan B3 R2

**Tunda integrasi.** Koreksi identitas login gagal diterima. Dua butir [mandat 34](34-AUDIT-DIREKTUR-B3-R1.md) masih terbuka di jalur pemanggil. Batas isolasi mandat 28 tetap berlaku.

## Verifikasi

[Patch R2](b3-revised-r2.patch) sesuai SHA-256 laporan 35 dan lolos pemeriksaan penerapan pada 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196. Sintaks 24 berkas PHP dan kompilasi rute lulus. Uji independen SQLite menghasilkan 106 tes, 2.781 asersi, 104 lulus, 2 khusus MySQL dilewati. Hasil MySQL 105 lulus dan 1 dilewati mengacu pada laporan Neon. Saya tidak mengulang MySQL. Seluruh reproduksi di bawah memakai salinan terisolasi dan data sintetis.

## A. Pengulangan penyesuaian OPD

Terapkan [patch tes](b3-r2-director-regression.patch) setelah R2. Gunakan SQLite dalam memori sesuai mandat 28.

```sh
vendor/bin/phpunit --do-not-cache-result --filter test_director_r2 tests/Feature/Phase1bB3
```

Dua permintaan identik melalui adjustOpd dengan token impor, tujuan dan Idempotency-Key yang sama menghasilkan dua respons 200 dan dua ringkasan bangunan. Fixture tanpa aset cocok membuktikan duplikasi log saja. Kedua tes Direktur R1 masih lulus.

EbmdReconciliationController baris 623 dan 783 membuat ID korelasi acak setiap pemanggilan. ActivityRecordingService baris 292–293 menurunkan kunci batch dari ID itu. Tes layanan yang memasok ID sama tidak mencakup kondisi ini.

R3 perlu mempertahankan kunci operasi dari pemanggil sampai penyimpanan, membatasi cakupan per pelaku, unit dan aksi, serta membedakan operasi baru yang sah. Jangan menyimpan token impor mentah. Uji adjustOpd dan execute terhadap pengiriman ulang dan kegagalan sebelum commit. Verifikasi jumlah mutasi dan ringkasan dengan B2 nonaktif tanpa tabel kandidat, lalu dengan tabel kandidat. Jelaskan jaminan saat permintaan bersamaan.

## B. Sinkronisasi gagal dilaporkan sukses

Dalam salinan terisolasi saja, gunakan APP_ENV=testing, DB_CONNECTION=sqlite, DB_DATABASE=:memory:, DB_URL kosong, kunci sementara dan cache serta sesi array. Salin [simulator SSE](b3-r2-simulate-sse.php.txt) ke akar salinan uji. Jangan menjalankan perintah sinkronisasi nyata.

```sh
php -d disable_functions=exec,shell_exec,proc_open,system,passthru b3-r2-simulate-sse.php.txt
```

Simulator mengganti daftar tabel dengan satu tabel fiktif dan mengembalikan kode 1 saat penyalinan. Hasil R2 adalah exit 1. Setelah peringatan, UI menampilkan sukses 100% dan jurnal berisi database.sync_requested serta database.sync_completed. BackupController::syncDbStream baris 355–375 melanjutkan jalur sukses walau penyalinan gagal.

R3 harus menghentikan jalur sukses saat ada kegagalan, mencatat database.sync_failed dan mengirim status akhir gagal dengan ID korelasi yang sama. Pastikan sumber kosong, kegagalan ekspor atau impor dan hasil yang belum terverifikasi tidak dilaporkan berhasil. Uji jalur sukses serta gagal melalui SSE dan proses latar belakang memakai simulasi. Bila eksekutor diubah, sesuaikan titik simulasi agar kegagalan benar-benar terjadi tanpa memanggil program eksternal. Pertahankan verifikasi status UI dan jurnal.

## Serah terima

Batasi R3 pada A dan B. Mulai dengan dua reproduksi, lalu regresi lengkap sekali per mesin. Sertakan 38-TANGGAPAN-B3-R3.md dan b3-revised-r3.patch lengkap terhadap 09e6b8c beserta checksum dan bukti penerapan. Pertahankan artefak sebelumnya. Tanpa integrasi, commit, push, migrasi production, sync atau restore nyata dan B4.
