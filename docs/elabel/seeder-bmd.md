# Data awal BMD untuk Arsip Bidang

Paket ini menyediakan **25 jenis dokumen** dengan kolom tambahan opsional dan **22 templat Berkas Kegiatan**. Pemasangan hanya untuk Unit 1 dengan kode `BPKAD-BIDANG-ASET`. Seeder umum tidak memanggilnya.

## Isi paket

| Kegiatan | Jenis dokumen | Templat |
|---|---|---|
| Perencanaan | RKBMD, dengan lima pilihan tujuan | Perencanaan kebutuhan |
| Pengadaan dan penerimaan | Bukti kontrak, BAST, PHO, gambar terlaksana, LRA | APBD nonkonstruksi, APBD konstruksi, hibah masuk |
| Penggunaan dan pengamanan | SK penetapan status penggunaan (PSP), pengalihan status, PBG | PSP tanah, bangunan APBD, tanah dan bangunan APBD, bangunan dari perolehan lain, barang selain tanah dan bangunan, serta pengalihan status |
| Pemanfaatan, pemeliharaan dan penilaian | Perjanjian pemanfaatan, kartu pemeliharaan, laporan penilaian | Pemanfaatan, pemeliharaan dan penilaian |
| Pemindahtanganan, pemusnahan dan penghapusan | Dokumen pemindahtanganan, risalah lelang, berita acara pemusnahan, usulan dan SK penghapusan | Hibah keluar, lelang, pemusnahan dan penghapusan |
| Penatausahaan dan pengawasan | KIBAR, KIR, koreksi, hasil inventarisasi, berita acara rekonsiliasi, laporan barang dan laporan pengawasan | Koreksi, inventarisasi, rekonsiliasi, pelaporan dan pengawasan |
| Bukti lain | Dokumen pendukung kegiatan BMD | Gunakan pada kegiatan yang sesuai |

Kolom nomor, nama dan tahun dokumen tetap memakai formulir inti. NIBAR bersifat opsional dan dapat dikosongkan untuk dokumen kolektif. Templat memuat daftar periksa. Petugas tetap memasangkan bukti aktual dari unit yang sama. Berkas kegiatan lama mempertahankan daftar persyaratan saat dibuat.

Dasar pemetaan meliputi [Permendagri 19/2016](https://peraturan.bpk.go.id/Details/137669/permendagri-no-19-tahun-2016) sebagaimana diubah dengan [Permendagri 7/2024](https://peraturan.bpk.go.id/Details/300030/permendagri-no-7-tahun-2024), khususnya Pasal 26 dan 49–50, serta [Permendagri 47/2021](https://peraturan.bpk.go.id/Details/196220/permendagri-no-47-tahun-2021), khususnya Pasal 6–11 dan 79–80. Status wajib dalam templat adalah usulan daftar periksa operasional. Cocokkan dengan SOP daerah dan kewenangan unit sebelum dipakai. Misalnya, pada pengadaan gunakan salah satu bentuk kontrak yang sesuai. PHO dan gambar terlaksana hanya muncul pada varian konstruksi.

## Meninjau dan memasang

Gunakan ID akun petugas yang berwenang atas kedua jenis pengaturan di Unit 1. Akun tersebut akan tercatat di audit. Modul, pilot, Berkas Kegiatan dan Templat Berkas Kegiatan harus aktif. Jalankan dari direktori proyek. Gunakan variabel proses sementara tanpa menyimpan pengaturan di `.env`.

**1. Pratinjau** di Bash. Dalam lingkungan production, Laravel dapat meminta konfirmasi menjalankan perintah meskipun masih dalam mode pratinjau.

```bash
read -r -p 'ID petugas Unit 1: ' PETUGAS
ARSIP_BMD_ACTOR_ID="$PETUGAS" ARSIP_BMD_APPLY=0 php artisan db:seed --class=ArchiveBmdSeeder
```

Periksa baris Tambah dan Lewati. Nama dibandingkan tanpa membedakan kapital dan spasi berlebih. Seeder melewati kode atau nama yang sudah ada di unit, termasuk data nonaktif. Kode jenis lokal seperti `BAST` juga mencegah pembuatan `BMD-BAST`. Kode jenis yang terpakai di unit lain dilewati tanpa mengambil nama atau konfigurasi unit lain. Nama berbeda dengan arti serupa perlu ditinjau manual.

**2. Pemasangan** menambahkan semua baris yang masih memenuhi syarat saat diperiksa ulang. Jalankan di sesi yang sama setelah meninjau pratinjau dan mengikuti prosedur cadangan setempat.

```bash
ARSIP_BMD_ACTOR_ID="$PETUGAS" ARSIP_BMD_APPLY=1 php artisan db:seed --class=ArchiveBmdSeeder
```

**3. Verifikasi** dengan mengulangi pratinjau. Jika katalog dan data tetap sama, hasilnya `Tambah 0, lewati 47`. Periksa formulir RKBMD, templat konstruksi dan audit petugas. Simpan hasil pemasangan untuk membedakan data baru dari data sebelumnya.

## Batas perubahan

- Satu transaksi mengunci unit saat pemasangan. Kegagalan membatalkan pembuatan jenis, versi pertama, templat, persyaratan serta audit. Kode templat tetap memakai awalan `TMP-BMD-` agar penggantian nama tidak membuat duplikat. Pembuatan manual di web tetap menggunakan kode otomatis.
- Seeder tidak mengubah konfigurasi lama, menambah versi pada jenis yang sudah ada, atau mengaktifkan kembali entri nonaktif. Bila hasil yang sudah terpasang perlu ditarik, nonaktifkan hanya entri baru berdasarkan hasil pemasangan lewat pengelolaan yang tersedia.
- Tidak ada migrasi, registrasi arsip, pembuatan lokasi atau boks, perubahan izin maupun aturan retensi. BPKB, Sertifikat Tanah dan Surat Penyerahan tetap terpisah. Seeder lama `DynamicArchiveSeeder` tidak digunakan.
- [Katalog kolom dan persyaratan](../../database/seeders/ArchiveBmdCatalog.php) · [Seeder](../../database/seeders/ArchiveBmdSeeder.php) · [Tes](../../tests/Feature/ArchiveBmdSeederTest.php)

## Verifikasi terisolasi, 27 Desember 2026

- Sembilan tes seeder lulus. Regresi `Archive|Elabel` lulus pada SQLite dengan 255 tes dan 4.612 asersi, serta pada MySQL 8 dengan 255 tes dan 4.611 asersi.
- Uji Artisan pada salinan SQLite kosong menggunakan Admin Arsip yang ditugaskan. Pratinjau dan pengulangan tidak mengubah isi tabel. Pemasangan menambah 25 jenis, 25 versi, 22 templat, 90 persyaratan dan 47 catatan audit.
- Pada pembuatan database MySQL uji dari nol, migrasi lama `2026_09_14_000001_create_aset_bangunan_table` mengalami kesalahan 3780 pada relasi ke `opd.id`. Migrasi dapat dilanjutkan karena tabel sudah terbentuk. Uji regresi tidak memverifikasi instalasi baru sekali jalan. Tidak ada perubahan migrasi proyek.

## Verifikasi setelah integrasi penyimpanan fisik R2

Pada 27 Desember 2026, salinan terisolasi dari `057a8cc` dengan perubahan seeder BMD lulus 266 tes `Archive|Elabel` dengan 4.857 asersi pada SQLite dengan foreign key aktif. Jumlah ini mencakup 9 tes seeder dengan 130 asersi. Verifikasi ini tidak menjalankan ulang seeder di production.
