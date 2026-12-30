# 34 · Audit Direktur B3 R1

**Tunda integrasi production. Revisi R2 terarah pada tiga jalur.** Mandat isolasi 28 tetap berlaku. Jangan mengubah production, menjalankan operasi database nyata, commit, push, deploy atau memulai B4.

## Hasil verifikasi

Patch [R1](b3-revised-r1.patch) cocok dengan SHA-256 laporan 32, lolos pemeriksaan penerapan dan diterapkan ke salinan bersih 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196. Seluruh 22 berkas PHP lolos pemeriksaan sintaks. Kompilasi rute berhasil dan lima listener autentikasi terdaftar.

Uji independen SQLite dalam memori menghasilkan 101 tes, 2.760 asersi, 99 lulus dan dua khusus MySQL dilewati. Empat regresi dokumen 31 lulus. Pemetaan kategori telah diperbaiki dan kedua pemanggilan recordBatch rekonsiliasi berada sebelum commit. Tes pemetaan memanggil helper saja. Hasil MySQL 100 lulus dan satu dilewati mengacu pada [laporan Neon](32-TANGGAPAN-B3-R1.md). Saya tidak menjalankan ulang MySQL.

## Dua reproduksi pada kondisi B2 nonaktif

Terapkan [patch tes Direktur](b3-r1-director-regression.patch) setelah R1 di salinan terisolasi. Gunakan konfigurasi dan guard mandat 28.

```sh
vendor/bin/phpunit --do-not-cache-result --filter test_director_r1 tests/Feature/Phase1bB3/AuthAndBulkReconciliationRecordingTest.php
```

Hasil awal 2 tes, 2 asersi, 2 gagal.

1. **Login gagal.** AuthActivityListener::handleFailed mengisi actor_id dan nama dari akun yang dituju. Pada event Failed sintetis, activities.user_id menjadi 1. Identitas pengirim belum terbukti. Gunakan pelaku tidak dikenal, simpan referensi target secara terpisah bila perlu, tanpa kredensial. Periksa hasil di sumber dan proyeksi B2 serta pertahankan identitas yang benar saat login berhasil.
2. **Pengiriman ulang ringkasan.** Dua pemanggilan recordBatch untuk ringkasan rekonsiliasi yang sama menghasilkan dua entri. Ini membuktikan duplikasi di layanan, bukan bahwa dua permintaan HTTP pasti mengeksekusi mutasi dua kali. Tentukan kunci stabil untuk satu operasi logis, pertahankan saat retry, dan cegah duplikasi termasuk lintas request. Jangan menjadikan correlation_id saja unik. Dua peristiwa sah dengan korelasi sama tetap harus tercatat. Jika perlu skema tambahan, pisahkan calon migrasi dan jelaskan perilaku tanpa skema itu. Uji adjustOpd dan execute melalui pemanggil sebenarnya termasuk rollback serta jumlah ringkasan.

## Temuan pembacaan kode

3. **Bukti operasi administratif.** Matriks 33 menyebut syncStaging dan restore. Rute sebenarnya mengarah ke syncDb, syncDbStream dan restoreSql. syncDb memicu RunSyncDbBg yang masih memakai Activity::log setelah proses selesai. syncDbStream dan restoreSql juga baru memanggil pencatat wajib setelah efek eksternal. Catat permintaan disertai identitas pemohon dan korelasi sebelum eksekusi. Hentikan jika pencatatan wajib gagal. Pisahkan hasil sukses, gagal atau belum diketahui, termasuk saat pencatatan hasil terputus. Pertahankan kompatibilitas B1 dengan B2 nonaktif. Gunakan simulasi proses dan penyimpanan, tanpa menjalankan sinkronisasi atau restore nyata. Perbarui matriks sesuai jalur yang benar-benar diuji.

## Serah terima R2

Gunakan acuan 09e6b8c dan patch lengkap R1. Pertahankan semua asersi. Jalankan tes terarah dahulu, lalu regresi lengkap sekali per mesin terisolasi termasuk tes kolasi dan hak terbatas MySQL. Serahkan 35-TANGGAPAN-B3-R2.md, matriks revisi dan b3-revised-r2.patch lengkap terhadap acuan beserta SHA-256 dan git apply --check. Jangan menimpa artefak awal.
