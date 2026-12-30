# 31 · Audit Direktur B3

**Revisi R1 diperlukan sebelum integrasi.** Pertahankan production pada 09e6b8c, dengan B2 tetap nonaktif. Berlaku batas isolasi [mandat 28](28-MANDAT-NEON-B3.md).

## Bukti independen

- Acuan 09e6b8c8c855b179b0ccb92b639d4f8b8edd1196. SHA-256 [patch B3](b3-isolated.patch) a91381a4daab58952ae7d990ad7e27f60c226370677d1c67c4a37fe734312a56 cocok. Patch lolos pemeriksaan dan diterapkan di salinan baru dari arsip Git.
- SQLite dalam memori, 93 tes, 2.728 asersi, 91 lulus, 2 dilewati. Saya menyertakan ActivitySearchCollationTest dan tes hak pengguna MySQL terbatas. Keduanya khusus MySQL. Angka MySQL dalam laporan 30 belum saya ulang. Menjalankan ActivityLogTest dengan kolasi berbeda belum membuktikan bahwa ActivitySearchCollationTest juga dijalankan.
- Terapkan [regresi Direktur](b3-director-regression.patch) setelah patch B3. SHA-256 1af1e4474b67b67fef9cc67982ecf80cc3b569c458184eaeac349f47b90d25bb. Di salinan terisolasi dengan konfigurasi uji dan guard aktif, jalankan perintah berikut.

```sh
vendor/bin/phpunit --do-not-cache-result --filter test_director tests/Feature/Phase1bB3/ActivityRecordingCoreTest.php
```

Hasil sebelum koreksi pada SQLite adalah 4 tes, 9 asersi, 4 gagal. Semua memakai data sintetis. Uji berkas memakai Storage::fake.

## Empat kegagalan yang terbukti

1. **Perubahan peran tetap tersimpan saat jurnal gagal.** UserController::update baris 125 menyimpan perubahan tanpa transaksi yang mengikat observer. Ketika append gagal, pengguna uji tetap berubah dari OPD ke Admin. Bungkus mutasi dan bukti wajib dalam satu transaksi di jalur bisnis. Uji pula perubahan OPD dan KPB. Jangan mengandalkan transaksi yang hanya ada dalam tes.
2. **Berkas cadangan hilang saat jurnal gagal.** BackupController::destroy baris 172–186 menghapus berkas lebih dulu. Rollback SQL tidak memulihkan berkas. Pastikan bukti permintaan tersimpan sebelum tindakan eksternal, periksa hasil aktual, catat sukses atau gagal secara terpisah serta sediakan pemulihan bila proses terputus. Uji pula kegagalan disk. Tinjau sync dan restore yang menulis jurnal setelah efek eksternal. Gunakan simulasi saja.
3. **Jurnal wajib dapat dilewati.** ActivityRecordingService::record baris 131–135 mengabaikan kewajiban jika tabel jurnal hilang walau B2 aktif. Tolak aksi wajib saat prasyarat hilang dan buktikan transaksi batal. Pertahankan kompatibilitas B1 saat B2 sengaja dinonaktifkan.
4. **Satu peristiwa memiliki dua UUID.** ActivityRecordingService membuat UUID, tetapi ActivityProjectionService::projectRecord membuat UUID lain. Teruskan UUID yang sama ke jurnal dan proyeksi. Pertahankan identitas saat pengulangan atau pembangunan ulang. Uji bahwa percobaan ulang satu operasi tidak menambah log, sedangkan dua peristiwa sah dengan korelasi sama tetap terpisah.

## Koreksi rekonsiliasi berdasarkan peninjauan kode

EbmdReconciliationController menerima tanah, bangunan, vehicle dan ebmd_vehicle. Kedua pemanggilan recordBatch di baris 734 dan 1012 menetapkan erandis setelah commit di baris 728 dan 1000. Sesuaikan modul dengan kategori. Simpan ringkasan atau antrean persisten bersama mutasi agar kegagalan pencatatan tidak membuat operasi yang sudah selesai dilaporkan batal. Uji kedua jalur dengan data sintetis, termasuk satu ringkasan per operasi dan kegagalan sebelum commit. Pastikan ID korelasi tetap dapat dibaca setelah request berakhir. Pada matriks, bedakan mergeOpds dan mergeMultipleOpds. Pemanggilan recordBatch yang ditinjau berada di mergeMultipleOpds.

## Penutupan R1

Neon menerapkan perbaikan di salinan baru sesuai mandat 28. Pertahankan seluruh asersi. Jalankan regresi SQLite dan MySQL privat termasuk ActivitySearchCollationTest secara eksplisit. Gunakan database terpisah untuk kelompok fixture yang tidak kompatibel. Laporkan hasil per kelompok dan setiap skip. Verifikasi kembali jalur akun, backup, rekonsiliasi dan pemulihan melalui pemanggil sebenarnya. Jangan melakukan operasi backup, restore atau sinkronisasi nyata.

Serahkan 32-TANGGAPAN-B3-R1.md, matriks revisi dan b3-revised-r1.patch lengkap terhadap 09e6b8c beserta SHA-256 dan hasil git apply --check. Pertahankan dokumen 29–31 dan patch awal. Tanpa integrasi, migrasi production, commit, push, deploy atau B4.
