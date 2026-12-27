# Rencana perbaikan penyimpanan fisik Arsip Bidang

27 Desember 2026 · Arsip rencana awal · Pilot Unit 1

**Status akhir.** Tahap 1 dan 2 selesai dan telah diintegrasikan ke `main` melalui `057a8cc`. Tahap 3 ditunda. [Hasil audit R2](audit/2026-12-27-penyimpanan-fisik.md) dan [lembar UAT Unit 1](audit/uat-penyimpanan-unit-1.md) mencatat hasil teknis dan penerimaan petugas secara terpisah. Uraian berikut mempertahankan kondisi awal dan rencana kerja saat itu.

**Tujuan pertama** adalah agar petugas dapat menempatkan box yang sudah ada ke rak dan melihat lokasi lengkap saat mendaftarkan arsip. Kerjakan tahap 1 dan 2 secara terpisah di lingkungan uji. Keduanya menggunakan skema saat ini. Tahap 3 menyangkut cara kerja baru dan perlu keputusan pemilik sebelum implementasi.

## 1. Kondisi dan batas pekerjaan

Pada pemeriksaan awal Unit 1, enam ruangan aktif, satu rak dengan 16 tingkat dan satu box aktif sudah tercatat. Rak sudah terhubung ke ruangan. Box belum memiliki rak dan tingkat. Lokasi sebenarnya harus dipilih oleh petugas. Jangan menebak tingkat, membuat box pengganti, atau mengubah data lama secara massal.

| Temuan dari kode | Dampak bagi petugas |
|---|---|
| [Halaman Daftar Box](../../resources/views/elabel/dynamic/locations/boxes.blade.php) dan [rute unit](../../routes/elabel.php) menyediakan tambah box dan cetak label. | Belum ada aksi untuk menempatkan box lama ke rak yang dibuat belakangan. |
| [Registrasi](../../app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php) memuat semua box aktif unit. [Formulir](../../resources/views/elabel/dynamic/catalog/create.blade.php) hanya menampilkan nomor box dan menyaring map setelah box dipilih. | Petugas bisa memilih box dari jenis lain dan baru mengetahui kesalahan saat menyimpan. |
| [Layanan registrasi](../../app/Services/Elabel/Dynamic/ArchiveRegistrationService.php) memeriksa unit, jenis, status, kapasitas dan map. [Persyaratan saat ini](../../resources/features/arsip-bidang/requirements.md) mewajibkan box untuk bentuk fisik dan fisik & digital. | Pertahankan validasi server, satu jenis per box dan map opsional pada dua tahap pertama. |

**Batas perubahan.** Hanya halaman dan layanan Arsip Bidang yang disebut pada tahap terkait. Pertahankan V4.3, lima grup menu, URL lama, formulir dinamis, seeder BMD, hak akses dan struktur data. Jangan mengubah BPKB, Sertifikat Tanah, Surat Penyerahan, arsip dinamis lama di luar unit, SIPAT, E-RANDIS, layout global, dependensi atau konfigurasi production. Jangan mencampur perubahan seeder yang sedang ada di direktori kerja. Gunakan cabang terisolasi dan data sintetis. Tinjau daftar berkas berubah sebelum setiap penggabungan.

## 2. Tahap 1 — Tempatkan box lama ke rak

**Hasil yang dapat dicoba.** Di **Lokasi & Box → Daftar Box**, petugas memilih **Atur Lokasi** pada baris box lama atau kartu seluler. Tampilkan nomor box dan jenis sebagai informasi terkunci. Tampilkan lokasi sebelumnya lalu pilih **Ruangan → Rak / Loker → Tingkat**. Ambil jumlah tingkat dari rak. Contoh rak 16 tingkat harus menawarkan 1–16. Jangan memilih tingkat pertama diam-diam untuk penempatan baru. Sediakan pilihan eksplisit **Tanpa rak** untuk melepas penempatan yang keliru, dengan konfirmasi.

- Tampilkan pesan bila ruangan belum memiliki rak aktif. Kosongkan rak dan tingkat lama saat induknya berubah. Batal atau tutup dialog tidak mengirim pembaruan. Gunakan pola modal lokal V4.3 beserta jalur HTML tanpa JavaScript. Pulihkan masukan dan tampilkan kesalahan di dialog yang tepat.
- Sebelum menyimpan, tampilkan lokasi lama dan baru. Jelaskan bahwa semua dokumen dalam box mengikuti posisi box. Jangan menampilkan isi, jumlah aktual, persentase kapasitas atau identitas dokumen tersembunyi. Jika box sudah berlabel, ingatkan untuk mencetak ulang keterangan lokasi. Identitas QR tetap sama.
- Pisahkan **Atur Lokasi Box** dari **Pemindahan Arsip**. Perubahan posisi box tidak boleh membuat perpindahan tiap dokumen, mengganti ID box, jenis, nomor, barcode, kapasitas, map, pinjaman atau data dokumen.

### Batas implementasi tahap 1

1. Tambahkan satu rute `PATCH unit-boxes/{box}/location` bernama `elabel.dynamic.unit-boxes.location` di grup operasional [routes/elabel.php](../../routes/elabel.php). Gunakan pembatas ID angka, CSRF dan pemeriksaan unit aktif. Di [RestrictAdminArsip](../../app/Http/Middleware/RestrictAdminArsip.php) tambahkan nama rute itu saja. Tambah izin khusus penempatan di [ArchiveBoxPolicy](../../app/Policies/Elabel/Dynamic/ArchiveBoxPolicy.php) dengan cakupan peran dan unit yang sudah berwenang mengelola box. Periksa lagi saat menyimpan.
2. Gunakan [ArchiveLocationController](../../app/Http/Controllers/Elabel/Dynamic/ArchiveLocationController.php), validasi permintaan khusus, [ArchiveStorageService](../../app/Services/Elabel/Dynamic/ArchiveStorageService.php) dan tampilan Daftar Box. Ruangan membantu memilih rak. Server selalu memastikan rak berada dalam ruangan terpilih dan unit aktif, keduanya aktif, box aktif dan tingkat sah. Tolak manipulasi field lain. Terapkan pemeriksaan tujuan aktif yang sama saat membuat box baru. Pertahankan pilihan pembuatan tanpa rak serta Simpan & Tambah Lagi.
3. Dalam transaksi, kunci data terkait dengan urutan konsisten, periksa lagi akses, lokasi lama dan batas tingkat. Untuk dua petugas, bandingkan lokasi yang dilihat saat membuka formulir dengan kondisi terkunci. Tolak formulir usang dengan pesan muat ulang. Jangan hanya mengandalkan waktu perubahan beresolusi detik. Selaraskan pemeriksaan penurunan jumlah tingkat atau penonaktifan rak dengan kunci yang sama. Uji benturan dengan pembukaan dan penutupan stock opname sebelum rilis.
4. Usulan pengaman selama stock opname terbuka pada box itu adalah menunda perubahan lokasi box. Periksa status sesi di server bila skemanya tersedia, termasuk jika sakelar UI dimatikan. Jangan mengubah sesi atau rekaman pemeriksaan lama. Jangan memperkenalkan keharusan tabel stock opname pada instalasi yang belum memiliki fitur tersebut.
5. Perbarui hanya `rack_id`, `shelf_no`, salinan teks `lokasi_rak` dan waktu perubahan. Saat melepas rak, kosongkan ketiganya. Pertahankan keterangan lokasi lama jika tidak ada tindakan eksplisit. Catat satu peristiwa audit untuk perubahan nyata dengan unit, aktor, ID box, lokasi sebelum dan sesudah. Jika audit gagal, batalkan transaksi. Pengiriman ulang tidak boleh menghasilkan perubahan ganda.

**Syarat selesai.** Box lama dapat ditempatkan, dipindah dan dilepas secara sadar. Daftar Box, detail lokasi, Lihat Ringkas dan label baru konsisten sesuai informasi yang tersedia di masing-masing tampilan. QR lama tetap mengenali box yang sama. Uji dengan box berisi arsip tanpa membuka rincian yang dibatasi.

## 3. Tahap 2 — Perjelas lokasi saat Tambah Arsip

**Berkas utama** hanya `ArchiveCatalogController::create`, `resources/views/elabel/dynamic/catalog/create.blade.php`, bagian tampilan atau JavaScript lokal bila diperlukan, dan tes. Gunakan kembali layanan registrasi. Hindari rute pencarian baru jika data pilihan yang sudah dimuat mencukupi.

Contoh dengan data uji, tingkat 5 hanya ilustrasi.

```text
Jenis arsip       [ SK Penghapusan                          ]
Bentuk dokumen    [ Fisik                                   ]
Cari lokasi       [ Semua ruangan ] [ Semua rak ] [ Tingkat ]
Box fisik *       [ BOX-UJI-01 · R-03 / LOKER_1 / T5       ]
Lokasi terpilih   R-03 → LOKER_1 → Tingkat 5 → BOX-UJI-01
Map / Folder      [ Tanpa map                               ]
```

- Ruangan, rak dan tingkat merupakan filter opsional. Petugas yang tahu nomor box tetap bisa langsung memilihnya. Sediakan **Semua lokasi** dan **Belum ditempatkan**. Box lama tanpa rak tetap dapat digunakan bila valid. Bedakan keterangan lama dari hubungan rak yang sudah terverifikasi.
- Tampilkan hanya box aktif dari unit aktif dan jenis terpilih. Muat relasi rak, ruangan dan map aktif secara serentak untuk menghindari kueri per baris. Kirim ke browser hanya data yang diperlukan. Ikuti [privasi daftar box](../../app/Services/Elabel/Dynamic/ArchiveBoxQuery.php). Jangan menyimpulkan kapasitas tersisa dari jumlah dokumen yang terlihat.
- Saat jenis benar-benar berubah, buang pilihan box dan map yang tidak cocok, perbarui lokasi dan pertahankan isian umum. Jika petugas membatalkan perubahan jenis, pulihkan seluruh pilihan dan metadata semula. Saat box berubah, kosongkan map lama. Tampilkan hanya map aktif milik box tersebut.
- Jika tidak ada box cocok, jelaskan penyebabnya. Bedakan filter yang terlalu sempit dari jenis yang belum mempunyai box. Tawarkan **Reset Filter** atau **Buka Lokasi & Box** di tab baru sesuai izin. Sediakan cara memuat ulang pilihan tanpa membuang draf atau unggahan saat JavaScript aktif. Jangan membuat box otomatis. Tunda modal tambah box/map di dalam registrasi agar tidak menambah alur tulis pada tahap ini.
- Untuk **Elektronik**, sembunyikan dan nonaktifkan semua input lokasi serta hapus pilihan fisik dari data kiriman. **Fisik** tetap wajib box dengan berkas opsional. **Fisik & Digital** tetap wajib box dan berkas. Pertahankan peringatan draf, validasi file, dan pemulihan `old()` hanya jika unit, jenis, box dan map masih cocok.
- Tanpa JavaScript, sediakan pilihan berlabel jenis dan lokasi yang tetap dapat digunakan, dengan validasi akhir di server. Jangan membuang input setelah kegagalan validasi. Jika peramban mengharuskan pemilihan berkas ulang, pertahankan peringatannya.

**Syarat selesai.** Petugas dapat mencari lewat lokasi atau langsung memilih nomor box yang sesuai. Jenis tanpa box tidak menawarkan box jenis lain. Perubahan pilihan yang dibatalkan, kegagalan jaringan dan pergantian unit tidak menyebabkan data tertukar atau draf hilang diam-diam.

## 4. Tahap 3 — Penyimpanan langsung di rak atau loker

**Keputusan terpisah setelah uji petugas.** Konfirmasikan apakah ada dokumen fisik yang benar-benar disimpan langsung di tingkat loker, apakah map lepas diperlukan, bagaimana kapasitas dihitung dan bagaimana petugas memeriksa isinya. Jika semua dokumen disimpan dalam box, tahap 1–2 cukup. Jangan memakai box fiktif atau sekadar menghapus aturan wajib box.

Jika dibutuhkan, rancang mode **Dalam box** dan **Langsung di rak**. Untuk mode langsung, simpan referensi rak dan tingkat yang tervalidasi. Satu dokumen fisik aktif hanya boleh memiliki satu tujuan. Turunkan ruangan dari rak. Map saat ini terikat ke box sehingga mode langsung tidak menerima map box. Dokumen elektronik dan arsip keluar tidak memiliki lokasi fisik aktif. Pertahankan riwayat lokasi asal saat keluar.

| Ketergantungan yang harus diselesaikan sebelum aktivasi | Bukti yang diminta |
|---|---|
| [Pemindahan](../../app/Services/Elabel/Dynamic/ArchiveMovementService.php) serta [skema riwayat](../../database/migrations/2026_12_22_000004_add_archive_movements_exits_and_loan_fields.php) mewajibkan box asal dan tujuan | Desain riwayat yang mendukung box ↔ rak dan rak ↔ rak, dengan lokasi sebelum dan sesudah serta data lama tetap terbaca. |
| [Keluar dan pulihkan](../../app/Services/Elabel/Dynamic/ArchiveExitService.php), pinjaman dan pengelolaan rak | Pulihkan ke tujuan valid, pertahankan tempat saat dipinjam, dan tolak penonaktifan atau pengurangan tingkat yang masih dipakai. |
| [Stock opname](../../app/Services/Elabel/Dynamic/ArchiveInventoryService.php) memakai sesi per box dan QR box | Tentukan cara pemeriksaan per rak/tingkat agar arsip langsung tidak hilang dari cakupan. Cegah pemeriksaan ganda dan pertahankan QR lama. |
| Impor, katalog, laporan, ekspor dan penelusuran lokasi | Pertahankan format impor lama. Pisahkan hitungan box dari dokumen langsung. Pastikan lokasi tanpa box tidak disalahartikan sebagai elektronik atau keluar. |

Siapkan rancangan migrasi tambahan yang kompatibel, uji peningkatan skema dan pemulihan, serta sakelar khusus Unit 1 sebelum membuka penulisan. Saat menarik fitur, hentikan penempatan baru sambil mempertahankan kemampuan membaca dan mengelola data yang sudah terlanjur tersimpan. Jangan menurunkan skema atau memulihkan seluruh database di atas transaksi petugas.

## 5. Gerbang pengujian dan pemulihan

Gunakan basis kode yang sama sebelum dan sesudah perubahan. Siapkan dua unit, dua jenis arsip, box tanpa rak, box penuh, box berisi dokumen terbatas, map aktif dan nonaktif, satu rak 16 tingkat dan satu rak lebih pendek. Semua pengujian tulis dilakukan pada salinan terisolasi.

| Uji | Kriteria lulus |
|---|---|
| Penempatan box | Tingkat 1 dan 16 valid. Tolak 0, 17, rak nonaktif, ruangan nonaktif, rak lintas unit serta ID yang diganti manual. Batal tidak menulis. |
| Transaksi bersamaan di MySQL | Dua tab mengubah box yang sama, pengurangan tingkat saat penempatan, stock opname bersamaan dan dua registrasi berebut slot terakhir. Tidak ada pembaruan hilang, kapasitas terlampaui, lokasi tidak sah atau galat 500. |
| Keamanan | Uji Admin Arsip berpenugasan, akses dicabut, unit diganti, pengguna tanpa hak, admin dan superadmin. Pemeriksaan HTML, JSON dan audit tidak memperlihatkan data unit lain atau hitungan tersembunyi. |
| Registrasi | Uji ketiga bentuk, jenis tanpa box, box tanpa rak, map salah box, ganti jenis lalu batal, kegagalan unggah, validasi ulang, jaringan lambat dan tombol simpan berulang. |
| Regresi operasional | Pindah dokumen, pinjam/kembali, keluar/pulihkan, stock opname, pemindaian QR, label, impor dan laporan tetap berfungsi. ID dan jumlah dokumen serta map tetap saat hanya posisi box berubah. |
| Antarmuka | Uji desktop dan ponsel, keyboard, tanpa JavaScript, tombol kembali dan perlindungan draf. Periksa jumlah kueri dengan 1 dan 25 box agar tidak tumbuh per baris. |

1. Untuk setiap tahap jalankan tes terarah dan seluruh PHPUnit dengan filter `Archive|Elabel` pada SQLite serta MySQL 8 terisolasi. Jalankan tes JavaScript terkait, build bila aset berubah, pemeriksaan PHP dan `git diff --check`. Bandingkan dengan hasil awal dan periksa batas berkas. Jangan menjalankan migrasi atau tes tulis pada production.
2. Hentikan rilis jika ada regresi, akses lintas unit, dokumen hilang dari alur, data sensitif terungkap, lokasi usang tertimpa atau pemulihan gagal. Serahkan bukti uji, daftar perubahan dan batas yang belum diuji. UAT khusus penyimpanan dilakukan petugas Unit 1 sebelum aktivasi. Rencana ini tidak memberi instruksi push atau deployment.
3. Pisahkan commit tahap 1 dan 2. Jika registrasi bermasalah, kembalikan perubahan tahap 2 saja. Jika letak satu box salah, gunakan **Atur Lokasi** setelah mencocokkan posisi fisik dan audit terakhir. Pengembalian kode tidak membatalkan perubahan data. Simpan catatan lokasi sebelum dan sesudah. Jangan menimpa penempatan lebih baru, menghapus riwayat atau menjalankan ulang seeder.
