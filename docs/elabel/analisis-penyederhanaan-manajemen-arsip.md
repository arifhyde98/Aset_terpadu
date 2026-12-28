# Manajemen Arsip Bidang — analisis dan rencana eksekusi UX

**28 Desember 2026 · Rencana awal. Implementasi selesai dan diterima pemilik.** Lihat [audit dan persiapan rilis](ux-simplification/28-AUDIT-GABUNGAN.md) untuk status terakhir.

Modul sudah terpasang di production dan menurut pengelola belum dimanfaatkan secara operasional. Masa ini cocok untuk mengubah cara petugas bekerja sebelum pelatihan. Aplikasi lain di server yang sama harus tetap berjalan. Perlakukan seluruh data dan file yang ada sebagai data yang harus dijaga.

**Keputusan utama** — Jadikan beranda unit sebagai tempat memulai pekerjaan dan detail dokumen sebagai tempat memilih tindakan. Pertahankan lima kelompok navigasi sebagai akses lengkap. Uji perbaikan beranda terlebih dahulu dengan petugas baru sebelum membangun formulir bertahap.

**Ukuran keberhasilan** — Petugas baru dapat mencari, mencatat, melayani permintaan dan mengembalikan arsip tanpa arahan Superadmin. Admin berpengalaman tetap cepat ketika memasukkan banyak dokumen. Tindakan berisiko harus dapat dibedakan sebelum pengguna menekan tombol.

**Ruang lingkup** — Kajian kode lokal mencakup Arsip Bidang. Arsip khusus BPKB, Sertifikat dan Surat Penyerahan hanya disentuh pada penamaan pintu masuk dan pengujian isolasi. Kondisi server, data aktual, fitur aktif per unit dan perilaku pengguna belum diverifikasi. Semua contoh tampilan dan ambang keberhasilan merupakan usulan.

## 1. Siapa mengerjakan apa

Gunakan satu beranda kerja per unit. Mulai dari mencari dokumen atau menambahkan dokumen, lalu tampilkan tindakan berikutnya sesuai keadaan arsip. Pertahankan pintasan dan halaman lengkap untuk pekerjaan rutin dalam jumlah besar. Hindari pilihan mode pemula dan ahli saat masuk karena pengguna baru belum tahu apa yang dibutuhkan.

Pengguna awam di sini adalah petugas baru yang sudah berwenang. Rute operasional membatasi penggunaan pada Superadmin, Admin, dan Admin Arsip dengan unit aktif. Kebutuhan pemohon umum atau OPD harus dikaji terpisah.

| Pengguna | Yang ditonjolkan | Batas kewenangan |
|---|---|---|
| Petugas baru | Pencarian, tambah satu dokumen, petunjuk langkah berikutnya | Mengikuti akun yang dipakai. Tidak perlu membuat peran baru. |
| Admin Arsip | Antrean unit, pengembalian, pengisian berulang, lokasi | Tetap melalui daftar rute yang diizinkan untuk Admin Arsip. |
| Admin | Pekerjaan unit, impor, laporan dan penyimpanan | Bedakan pintu masuk arsip khusus dari Arsip Bidang. |
| Superadmin | Kesiapan unit, penugasan, aktivasi dan pengelolaan izin | Hak kelola tidak otomatis memberi hak baca dokumen sensitif. |

Pertahankan akses Admin dan Admin Arsip ke pengaturan jenis dan penyimpanan yang telah diizinkan. Tampilkan pengaturan saat ada prasyarat yang perlu dilengkapi. Gunakan pemeriksaan server yang berlaku untuk setiap aksi, termasuk saat URL dibuka langsung.

## 2. Peta pekerjaan

| Kebutuhan | Fitur yang tersedia | Cara menyajikannya |
|---|---|---|
| Menemukan satu dokumen | Katalog, filter, lokasi, versi berkas, pratinjau dan unduh | Cari nomor atau perihal. Tampilkan lokasi dan ketersediaan sesuai izin. |
| Mencatat dokumen | Registrasi, impor, unggah massal | Utamakan satu dokumen. Pisahkan impor data dari unggah file untuk data yang sudah ada. |
| Mengelompokkan dokumen satu kegiatan | Berkas Kegiatan dan templat | Tawarkan setelah menyimpan atau dari halaman kegiatan. Jelaskan bahwa map menunjukkan lokasi fisik. |
| Menata penyimpanan | Ruang, rak, tingkat, box, map, label, pemindahan, stock opname | Cari box langsung saat registrasi. Buka struktur lokasi jika dibutuhkan. Gunakan label “Cek fisik arsip (stock opname)”. |
| Melayani pemohon | Pinjam fisik, permintaan scan, persetujuan, penolakan, pengembalian | Mulai dari dokumen untuk pengajuan dan dari antrean untuk pemrosesan. |
| Mengawasi dan mengatur | Laporan, riwayat, tinjauan retensi, jenis, penyimpanan, unit dan izin | Kelompokkan menurut frekuensi kerja. Tetap munculkan tinjauan yang perlu ditindaklanjuti sesuai kewenangan. |

## 3. Temuan kode dan risiko bagi pengguna

1. **Tempat memulai.** Pada sidebar, Admin dapat melihat “Dashboard Arsip” dan “Dashboard Arsip Bidang” saat fitur aktif. Dashboard pertama membuka arsip khusus bagi Admin, tetapi membuka unit bagi Admin Arsip. Gunakan “Arsip Khusus — BPKB, Sertifikat, Surat Penyerahan” dan “Arsip Bidang — [nama unit]”. Sediakan tautan kembali ke beranda pada kepala halaman unit. Gunakan tujuan yang konsisten di sidebar, menu horizontal, dan ponsel.
2. **Prioritas pekerjaan.** Beranda sudah memiliki pencarian dan tautan berfilter. Pisahkan total koleksi dan pinjaman berjalan dari tugas. Tambahkan jumlah pengajuan pinjam fisik yang menunggu dengan cakupan izin yang sama seperti daftar. Hitungan scan menunggu sudah tersedia. “Belum Digitalisasi” mencakup arsip fisik yang boleh disimpan tanpa file. Tampilkan sebagai informasi kelengkapan kecuali ada kewajiban digitalisasi unit.
3. **Salah memilih layanan.** Di formulir layanan, kedua cabang nilai awal memilih pinjam fisik. Pertahankan input setelah validasi gagal, kemudian ikuti konteks permintaan scan, dan batasi dokumen elektronik ke layanan yang sesuai. Uji dengan dan tanpa JavaScript.
4. **Salah mengeluarkan arsip.** Detail menampilkan “Ajukan Layanan”, “Pindahkan”, dan “Keluarkan Arsip” berdekatan. Penjelasan akibat sudah ada di bagian bawah. Letakkan “Keluarkan dari katalog aktif” hanya di tindakan lanjutan. Saat konfirmasi, tampilkan nomor register, akibat pelepasan slot box, dan keterangan riwayat serta file tetap tersimpan. Jika sedang dipinjam, arahkan ke pengembalian sesuai izin.
5. **Ketergantungan pada Superadmin.** Bedakan unit belum ditugaskan, unit belum dipilih, dan sistem belum siap. Saat ini skema belum siap juga dikirim sebagai daftar unit kosong. Beri pesan yang tepat agar petugas tidak meminta penugasan ulang. Untuk jenis atau box yang belum ada, tawarkan pengaturan sesuai wewenang dengan jalan kembali ke isian semula.

## 4. Rancangan pengalaman pengguna

### Navigasi untuk petugas rutin

Navigasi saat ini dibangun terpusat. Saat semua fitur siap, pengujian mengharapkan lima kelompok dengan 14 tautan untuk Superadmin dan 13 untuk Admin atau Admin Arsip. Pertahankan struktur dan batas ini pada iterasi pertama. Tempatkan pintasan di beranda agar menu utama tidak bertambah panjang.

| Kelompok saat ini | Label usulan | Contoh perubahan di dalamnya |
|---|---|---|
| Katalog & Registrasi | Cari & Tambah Arsip | “Registrasi & Impor” menjadi “Tambah Arsip”. Tampilkan impor dan unggah massal pada navigasi lokal jika aktif. |
| Penyimpanan Fisik | Penyimpanan Fisik | “Stock Opname” menjadi “Cek Fisik Arsip”. |
| Layanan Arsip | Layanan Arsip | Bedakan pinjam, minta scan, dan pengembalian lewat tautan lokal. |
| Laporan & Retensi | Laporan & Retensi | Jelaskan JRA sebagai Jadwal Retensi Arsip. |
| Pengaturan Arsip | Pengaturan Arsip | Gunakan “Pengaturan Penyimpanan”. Pertahankan pengelolaan unit sesuai peran. |

### Beranda unit

Contoh berikut memakai angka ilustratif. Di ponsel, tampilkan pencarian dan tombol utama sebelum daftar tugas.

    Arsip Bidang · Unit Keuangan                 Ganti unit
    [ Cari nomor register, nomor surat, atau perihal ]  Cari
    [ + Tambah arsip ]     [ Catat pengembalian ]

    Perlu ditindaklanjuti
    2 pinjaman terlambat                         Lihat pinjaman
    3 pengajuan pinjam menunggu                  Tinjau
    1 permintaan scan menunggu                   Tinjau

    Semua layanan · Penyimpanan · Berkas kegiatan
    Laporan dan retensi · Pengaturan unit

Jika antrean kosong, tampilkan “Semua permintaan sudah ditangani” hanya bila seluruh sumber permintaan berhasil dimuat dan memang kosong. Pertahankan akses ke semua layanan. Jika pengguna tidak punya unit, ganti area kerja dengan petunjuk penugasan. Jika belum memilih unit, tampilkan pemilih di tempat yang sama.

### Kondisi awal dan pemulihan

| Kondisi | Pesan atau tindakan |
|---|---|
| Sistem belum siap | “Layanan arsip belum siap. Hubungi pengelola aplikasi.” Jangan tampilkan angka nol sebagai data nyata. |
| Tidak ada unit operasional yang bisa diakses | “Belum ada unit yang dapat Anda gunakan. Minta Superadmin memeriksa penugasan dan aktivasi unit.” |
| Satu unit tersedia | Ikuti pemilihan otomatis yang berlaku dan tampilkan nama unit. |
| Beberapa unit tanpa pilihan aktif | Minta pengguna memilih satu unit sebelum mengisi formulir. |
| Jenis atau box belum tersedia | Tawarkan jalan ke pengaturan bila diizinkan. Bedakan hasil filter kosong dari ketiadaan box. |
| Pencarian kosong | Tawarkan hapus filter. Jangan membocorkan keberadaan arsip yang tidak boleh dilihat. |

### Alur tanpa bantuan

**Mencatat surat fisik.** Pilih jenis dan bentuk → isi nomor, perihal, dan isian khusus wajib → cari box, periksa akses, lalu simpan. Tawarkan filter ruangan, rak, tingkat dan map bila dibutuhkan. File opsional untuk fisik, wajib untuk elektronik dan gabungan. Sembunyikan lokasi fisik untuk elektronik. Pertahankan isian saat kembali ke tahap sebelumnya. Jika file harus dipilih ulang, beri tahu sebelum meninggalkan halaman. Terapkan sebagai bagian bertahap dalam formulir yang sama agar pengguna berpengalaman tetap bisa bekerja cepat.

**Menyimpan dokumen sensitif.** Sebelum simpan, jelaskan kemungkinan petugas tidak dapat membuka detail setelah registrasi. Setelah berhasil, tampilkan nomor register dan petunjuk meminta izin yang tepat. Jangan menawarkan pendaftaran ulang. Izin melihat, membaca file, mengunduh, mengubah, dan meminjam diperiksa sendiri-sendiri, termasuk bagi Superadmin. Bedakan hak mengatur izin dari hak membaca. Untuk rahasia dan sangat rahasia, pengelolaan izin khusus Superadmin. Untuk terbatas, ikuti kebijakan unit dan ketersediaan jalur pengelolaan izin.

**Meminjam dan mengembalikan.** Cari surat → lihat lokasi dan status → pilih “Ajukan pinjam fisik” → isi data peminjaman → lihat “Menunggu persetujuan”. Petugas yang berwenang meninjau dari antrean. Saat dikembalikan, cari pinjaman aktif, cocokkan nomor register, konfirmasi penerimaan dan tampilkan lokasi penyimpanan. Bedakan status katalog aktif dari ketersediaan fisik agar “aktif” tidak disalahartikan sebagai “tersedia”.

### Keputusan pada halaman detail

| Maksud petugas | Tindakan | Hasil yang harus dipahami |
|---|---|---|
| Meminjam sementara | Ajukan pinjam fisik | Menunggu persetujuan. Arsip tetap tercatat di katalog. |
| Meminta salinan | Minta scan | Masuk ke antrean scan, tanpa tanggal pengembalian fisik. |
| Mengganti tempat simpan | Pindahkan | Lokasi fisik berubah dan pergerakan tercatat. |
| Menyerahkan arsip keluar | Tindakan lain → Keluarkan dari katalog aktif | Slot dilepas, riwayat dan file dipertahankan. Minta alasan dan konfirmasi. |

Tampilkan pilihan sesuai izin, bentuk, status dan pinjaman aktif. Hindari penanda “Tersedia” bila sistem baru mengetahui status katalog. Pertahankan filter dan halaman katalog saat kembali dari detail.

## 5. Rencana eksekusi

Setiap fase menghasilkan perubahan yang dapat diperiksa dan dibatalkan sendiri. Tim pengembang mengerjakan perubahan dan tes otomatis, penguji memeriksa perilaku lintas peran, pengelola arsip menilai istilah dan hasil tugas, pengelola rilis memeriksa pemulihan. Pembagian tanggung jawab ini merupakan usulan.

| Fase | Pekerjaan dan keluaran | Risiko utama dan syarat selesai |
|---|---|---|
| P0 · Catat kondisi awal | Identifikasi versi kode dan aset yang terpasang, fitur per unit, rute, data uji dan hasil tes awal. Siapkan lingkungan terisolasi, dua unit, akun tiap peran, serta contoh dokumen sintetis. | Risiko salah lingkungan. Pastikan basis data, sesi, antrean dan penyimpanan uji terpisah. Simpan tangkapan layar dan hasil awal sebelum mengubah kode. |
| P1 · Bahasa dan navigasi | Ubah label pada navigasi utama dan lokal, bedakan kedua dashboard, tambah tautan kembali ke beranda unit. | Risiko salah tujuan. Periksa tiga jenis navigasi, URL lama, penanda aktif, jumlah tautan, fitur mati dan izin tiap akun. |
| P2 · Beranda | Susun ulang pencarian, aksi, antrean dan statistik. Pisahkan perubahan tampilan dari penambahan hitungan pinjam menunggu dan indikator kesiapan sistem. | Risiko hitungan bocor atau keliru. Cocokkan angka dengan daftar terfilter, termasuk unit kosong dan izin terbatas. Bila hitungan belum dapat dipercaya, gunakan tautan tanpa angka. |
| P3 · Registrasi terpandu | Bagi satu formulir menjadi identitas, penyimpanan, dan tinjauan. Pertahankan satu pengiriman akhir dan cara cepat untuk input berulang. | Risiko kehilangan input atau simpan ganda. Uji tiga bentuk, isian dinamis, pindah tahap, ganti jenis, pilihan map hilang, validasi gagal, klik ganda, dan pergantian unit. |
| P4 · Katalog dan detail | Dahulukan lokasi, status pinjaman dan tindakan relevan. Pisahkan pengeluaran dari peminjaman. Gunakan bahasa sederhana untuk informasi dokumen dan versi file. | Risiko salah pengeluaran. Uji izin per tindakan, pembatalan, pinjaman aktif, arsip keluar, dan kembali ke hasil pencarian. |
| P5 · Layanan dan penyimpanan | Perbaiki nilai awal jenis layanan dalam perubahan terpisah. Perjelas pengembalian, pencarian box, map, pemindahan dan cek fisik. | Risiko salah transaksi. Uji pengajuan, penolakan, persetujuan, pengembalian, permintaan bersamaan, serta konsistensi lokasi dan riwayat. |
| P6 · Bantuan | Tambah contoh isian, penjelasan izin, petunjuk prasyarat dan langkah setelah simpan. Sediakan jalur bantuan tanpa JavaScript. | Risiko instruksi mengarah ke aksi terlarang. Periksa dengan akun berizin minimum dan saat fitur opsional mati. |
| P7 · Verifikasi rilis | Jalankan matriks regresi, bangun aset, bandingkan dengan P0 dan latihan kembali ke versi sebelumnya di lingkungan uji. | Tahan rilis bila terdapat regresi baru, masalah integritas, celah akses, atau pemulihan gagal. |
| P8 · Uji penerimaan | Uji tugas nyata dengan data sintetis, perbaiki hambatan, ulangi tes terkait, perbarui panduan Admin Arsip dan Superadmin serta catatan rilis. | Rilis terbatas setelah hasil tugas memenuhi kriteria dan regresi telah diperiksa ulang. |

**Titik evaluasi setelah P2** — Minta petugas menemukan surat, memulai registrasi, dan menemukan permintaan menunggu tanpa menyebut nama menu. Jika petugas masih salah memilih dashboard, perbaiki pintu masuk dahulu. Bandingkan prototipe tiga tahap dengan formulir satu halaman sebelum menetapkan bentuk akhir P3.

### Batas perubahan teknis

- P1 dan tata letak P2 berfokus pada label, Blade dan gaya dalam lingkup arsip. Gunakan pembangun navigasi bersama. Batasi perubahan layout bersama pada blok arsip. Hindari perubahan CSS global.
- Bagian data P2 boleh menambah hasil baca pada controller dan ringkasan unit. Gunakan pembatas unit dan izin yang sama dengan daftar tujuan. Pertahankan zona waktu operasional untuk keterlambatan. Bandingkan waktu muat dan jumlah kueri dengan P0 pada data setara.
- P3 menggunakan nama input, endpoint, validasi dan penyimpanan yang sama. Tanpa JavaScript, tampilkan semua bagian yang diperlukan. Setelah validasi gagal buka bagian pertama yang salah. Jangan menyimpan file atau metadata sensitif dalam penyimpanan lokal browser.
- P5 mempertahankan input yang valid setelah kesalahan, lalu mengikuti jenis layanan dari konteks halaman. Untuk elektronik, cegah pilihan pinjam fisik. Uji juga formulir modal dan halaman penuh.
- Tidak direncanakan migrasi, pembersihan data, perubahan kebijakan akses, perubahan status bisnis, format file, URL atau kontrak API. Jika ditemukan masalah pada area itu, catat dan tangani secara terpisah sebelum merilis alur terdampak.

## 6. Pengujian dan kriteria penerimaan

### Matriks regresi

| Skenario | Bukti yang harus dicatat |
|---|---|
| Admin Arsip, Admin, Superadmin, OPD dan tamu | Menu dan akses URL langsung cocok dengan hak awal. Peran tanpa akses tetap ditolak atau diarahkan sesuai aturan. |
| Unit A dan B, akun satu unit dan multiunit | Pencarian, angka, ekspor dan tindakan hanya memuat data yang diizinkan. Formulir dari tab unit lama tidak menulis ke unit baru. |
| Dokumen internal, terbatas, rahasia, sangat rahasia | Uji tanpa izin, izin parsial, kedaluwarsa dan dicabut. Periksa metadata, pratinjau, unduh, ubah, pinjam dan tinjauan pencabutan izin. |
| Pendaftaran dan unggahan | Nomor register tunggal, berkas dan versi benar, lokasi benar, pesan setelah simpan jelas. Kegagalan tidak meninggalkan transaksi parsial. |
| Layanan dan lokasi | Satu pinjaman aktif sesuai aturan, pengembalian tercatat, status dan slot box konsisten, pengeluaran saat dipinjam ditolak. |
| Fitur opsional aktif dan mati | Akses berkas kegiatan, templat, impor, unggah massal, cek fisik, laporan dan retensi tetap mengikuti konfigurasi unit. Uji cetak label dan ekspor. |
| Antarmuka | Sidebar, topbar, navigasi ponsel, lebar 360 dan 1366 piksel, keyboard, JavaScript aktif dan nonaktif. Tombol dapat dijangkau dan pesan kesalahan terlihat. |
| Modul lain | Periksa login, menu, dashboard dan satu alur baca pada arsip khusus, SIPAT, eRANDIS dan Pemanfaatan. Catat kesalahan browser dan server. |

Gunakan [tes fitur proyek](../../tests/Feature/) sebagai dasar. Mulai dengan kelompok Archive dan Elabel lalu jalankan rangkaian proyek sebelum rilis. Contoh perintah berikut hanya untuk lingkungan uji terisolasi setelah memastikan konfigurasi efektif dan cache tidak menunjuk ke production. Jalankan pengujian basis data pada SQLite dan MySQL uji secara terpisah.

```bash
php artisan test --filter='Archive|Elabel'
node --test tests/js/arsip-remote-select.test.mjs tests/js/arsip-unit-draft-guard.test.mjs
npm run build
php artisan test
```

Simpan versi kode, mesin basis data, hasil lulus, gagal, dilewati, dan penyebab perbedaan terhadap P0. Bila label berubah, sesuaikan ekspektasi teks dengan tetap memeriksa tujuan, izin dan cakupan data. Angka dalam [audit V4.3](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md) hanya menjadi referensi historis.

### Uji pengguna tanpa arahan

Bandingkan tampilan saat ini dan prototipe dengan lima petugas baru serta dua admin berpengalaman. Gunakan data latihan setara dan tukar urutan tampilan. Minta mereka mencari lokasi surat, mendaftarkan surat fisik, meminta scan, memproses pengajuan pinjam, mencatat pengembalian, dan menjelaskan hasil penyimpanan dokumen sensitif. Jangan menyebut nama menu dalam instruksi. Catat waktu, salah pilih, bantuan, dan keberhasilan per tugas di ponsel serta desktop. Usulan ambang awal per tugas adalah empat dari lima pemula selesai mandiri, tanpa salah pengeluaran atau pembukaan akses. Periksa juga apakah admin berpengalaman tetap cepat saat input berulang.

Target awal tambahan adalah median pencarian lokasi maksimal 30 detik dan pendaftaran surat sederhana maksimal dua menit saat jenis serta box tersedia. Ukur dari beranda unit hingga lokasi disebut dengan benar atau nomor register diterima. Untuk admin berpengalaman, bandingkan waktu dan kesalahan memasukkan lima surat berurutan dengan kondisi awal. Jika melambat, evaluasi jalur input cepat sebelum peluncuran luas.

## 7. Rilis terbatas dan pemulihan

1. **Sebelum rilis** — Catat versi aplikasi, aset hasil build beserta manifest, konfigurasi dan daftar unit yang sedang aktif. Pastikan cadangan data serta file dapat dipulihkan di lingkungan terpisah. Simpan paket versi sebelumnya. Jangan menjalankan tes yang menulis data pada production.
2. **Pilih cakupan** — Mulai dengan satu unit latihan di lingkungan uji. Sakelar fitur Arsip Bidang yang ada mengatur ketersediaan modul. Untuk membedakan tampilan lama dan baru pada unit production diperlukan pengaturan UI tersendiri. Tanpa pengaturan itu, lakukan pilot di lingkungan uji dan rilis paket yang sama ke seluruh unit aktif setelah diterima. Jangan mengubah daftar unit operasional untuk menyimulasikan pergantian UI.
3. **Sesudah pemasangan** — Periksa pencarian, pemilihan unit, menu berdasarkan peran, tautan antrean dan modul lain secara baca saja. Pantau kesalahan server, pemuatan aset, penolakan akses yang tidak diharapkan dan laporan pengguna selama sesi uji pertama. Catat waktu dan versi tanpa menyalin informasi sensitif.
4. **Hentikan perluasan** bila muncul akses lintas unit, izin keliru, file hilang, registrasi ganda, salah status, kegagalan tugas inti atau gangguan modul lain. Untuk perubahan kosmetik terisolasi, batalkan paket fase terkait dan uji ulang.
5. **Pulihkan** dengan mematikan tampilan baru bila sakelar khusus tersedia atau memasang kembali paket aplikasi dan aset sebelumnya yang cocok. Segarkan cache aplikasi sesuai prosedur rilis. Ulangi pemeriksaan baca dan bandingkan dengan P0. Pemulihan kode tidak membatalkan transaksi yang sudah terjadi. Jika data terdampak, hentikan penulisan terkait, amankan bukti dan rekonsiliasi transaksi bersama pengelola data. Hindari menimpa basis data bersama dengan cadangan lama.

### Daftar periksa keputusan rilis

- [ ] Versi awal, cakupan unit, hasil pembanding dan paket pemulihan tersedia.
- [ ] Seluruh tugas inti selesai dan tidak ada regresi baru yang belum diselesaikan.
- [ ] Tidak ditemukan akses tanpa izin, kehilangan data, salah pengeluaran atau gangguan modul lain.
- [ ] Uji pengguna memenuhi target yang disepakati dan panduan sesuai tampilan akhir.
- [ ] Latihan pemulihan berhasil. Pengelola arsip dan pengelola rilis mencatat hasil serta keputusan.

**Langkah pertama** — Jalankan P0 dan isi catatan berikut untuk setiap fase. Seluruh kotak di atas masih terbuka.

| Fase dan versi | Lingkungan | Bukti tes dan hasil tugas | Temuan tersisa | Keputusan dan penanggung jawab |
|---|---|---|---|---|
| P0 | Belum diverifikasi | Belum dijalankan | Belum dinilai | Menunggu pengukuran awal |

## 8. Rujukan kode

- [Navigasi utama](../../app/Services/Elabel/ArchiveNavigation.php), [sidebar](../../resources/views/layouts/partials/sidebar.blade.php), [rute](../../routes/elabel.php)
- [Pemilihan dashboard](../../app/Http/Controllers/Elabel/ElabelDashboardController.php), [beranda unit](../../resources/views/elabel/dashboard-unit.blade.php), [hitungan pekerjaan](../../app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php)
- [Registrasi](../../resources/views/elabel/dynamic/catalog/create.blade.php), [detail](../../resources/views/elabel/dynamic/catalog/show.blade.php), [layanan](../../resources/views/elabel/dynamic/operations/services.blade.php)
- [Hasil registrasi](../../app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php), [izin dokumen](../../app/Policies/Elabel/Dynamic/ArchiveItemPolicy.php)
- [Navigasi lokal](../../app/Services/Elabel/ArchiveLocalNavigation.php), [kepala halaman unit](../../resources/views/elabel/dynamic/partials/unit-header-bar.blade.php), [uji struktur navigasi](../../tests/Feature/ArchiveUxV3P3FiveGroupNavigationTest.php)
- [Pembatasan Admin Arsip](../../app/Http/Middleware/RestrictAdminArsip.php), [konteks unit](../../app/Services/Elabel/Dynamic/ArchiveUnitContext.php), [konfigurasi fitur](../../config/archives.php)
