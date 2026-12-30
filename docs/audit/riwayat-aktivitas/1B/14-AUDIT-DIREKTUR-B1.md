# Audit independen B1 · Keputusan integrasi

**Terima B1.1, B1.2 dan B1.4. Tahan integrasi patch lengkap sampai dua koreksi terarah B1.3 dan B1.5 lulus.** Tidak ada persetujuan deployment, perubahan database atau B2.

## Acuan dan metode

- Baseline Git 6729afcd8b926aea0ea524b12f0b7840583497fa. SHA-256 b1-isolated.patch 2d466845d34e1368c3a46d3bbfe79bd6e3f3ae3201e91915699c2883206751d1 cocok dengan [laporan Neon](13-HANDOVER-B1.md).
- git apply --check lulus. Saya menerapkan patch ke salinan git archive terpisah tanpa .env produksi, dengan salinan dependensi dan aset, kunci sementara, SQLite dalam memori, cache dan sesi array serta antrean sync.
- Rangkaian asli Tahap 1A dan B1 lulus 53 tes, 1.013 asersi. Saya tidak mengulang tes MySQL Neon. Tiga pemeriksaan tambahan di bawah menghasilkan satu lulus dan dua gagal. Bukti ini menggunakan data sintetis.
- [Patch tes tambahan](b1-director-regression.patch) berlaku setelah b1-isolated.patch. Terapkan hanya di salinan terisolasi. Patch memperluas satu tes cache dan menambah dua tes penghapusan pengguna.

## Hasil tambahan dan mandat Neon

### B1.5 · Konteks pelaku saat penghapusan

Pada patch Neon, app/Observers/UserObserver.php baris 77–108 menyimpan snapshot dalam properti instance. Registrasi observer melalui kelas di AppServiceProvider.php baris 34 tidak menjamin instance yang sama untuk deleting dan deleted. Dispatcher.php Laravel baris 536 meminta instance ke container saat event dipanggil. Jika konteks awal tidak ditemukan, fallback mengambil auth saat ini.

Uji sintetis mengganti konteks autentikasi melalui listener setelah snapshot awal. Log merekam ID 2, padahal pemohon awal ID 1. Penghapusan biasa melalui controller lulus, avatar terhapus dan tepat satu log tercatat. Tidak ada bukti pergantian pelaku dalam penggunaan nyata.

**Koreksi:** Simpan snapshot terikat pada objek model selama operasi, misalnya melalui WeakMap di layanan scoped yang dibagi antarobserver. Jangan menggunakan atribut model yang ikut disimpan atau serialisasi, atau daftar statis berdasarkan nomor objek. Pertahankan satu log transaksional dan hapus avatar hanya sesudah commit. Uji juga pembatalan dan percobaan ulang agar konteks lama tidak terpakai.

### B1.3 · Ringkasan OPD induk setelah pembaruan subunit

Pada patch Neon, app/Services/Sipat/SipatService.php baris 201–235 menghapus cache KPB ketika hanya ID subunit diberikan. Cache OPD induk tetap dipakai. Uji menghangatkan cache OPD dan KPB, menambah satu aset, lalu memanggil invalidateDashboardCache(null, idKpb). KPB berubah dari 1 ke 2 aset. OPD masih 2, seharusnya 3.

Mayoritas pemanggil yang diperiksa menggunakan invalidasi tanpa argumen. Masalah ini terbukti pada jalur spesifik subunit, bukan bukti kebocoran antar-OPD pada produksi.

**Koreksi:** Ketika hanya subunit tersedia, tentukan OPD induk dari relasi yang sah dan invalidasi agregatnya. Bila tidak dapat ditentukan, gunakan mekanisme versi dashboard yang sudah ada. Pertahankan cache di luar SIPAT. Uji pula subunit tidak dikenal dan cache hangat.

## Serah terima

Neon agar mempertahankan patch awal, memasukkan regresi tambahan ke tes permanen dan menyerahkan satu patch lengkap revisi terhadap SHA acuan, beserta 15-TANGGAPAN-B1-R1.md. Jalankan tes 1A dan B1 pada SQLite dan MySQL privat yang lulus guard. Pastikan pemeriksaan FK, rollback, storage, hak akses dan perlindungan semua tabel tetap lulus. Tidak perlu mengulang kajian arsitektur. Jangan menerapkan patch ke document root sebelum persetujuan.
