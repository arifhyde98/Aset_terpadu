# Rencana kerja Hydrogen · UX Arsip Bidang

**Revisi V2 (tindak lanjut audit Codex F01–F05) selesai pada cabang terisolasi `dev/hydrogen-ux-arsip-bidang-v2` · 26 Desember 2026 · Lihat [Laporan Revisi V2](audit/2026-12-26-revisi-ux-arsip-bidang-v2.md)**

Mulai dari persiapan dan P1. Kerjakan P1–P6 berurutan dalam satu cabang pengembangan. Setiap paket menghasilkan perubahan kode, tes yang dapat diulang dan bukti tampilan. Akhiri dengan kandidat untuk UAT A9. Serahkan hasil dan sisa kendala kepada pemilik. Integrasi ke main, rilis production dan perluasan pilot berada di luar pekerjaan ini.

## 1. Persiapan

1. Baca [status rilis](audit/2026-12-26-rilis-production-arsip-bidang.md), [spesifikasi](../../resources/features/arsip-bidang/requirements.md), [desain teknis](desain-teknis-arsip-bidang.md) serta [matriks UAT dan pemulihan](eksekusi-arsip-bidang.md). A6.3.1–A8 aktif untuk Unit 1. A9 masih membutuhkan penerimaan petugas. SSO tetap dihapus.
2. Gunakan salinan pengembangan di PC staging. Acuan audit adalah `1d3066f` dengan kode rilis `016c496`. Bandingkan dengan main terbaru, pertahankan pekerjaan yang sudah ada dan periksa ulang temuan bila berkas terkait berubah. Pilih cabang bersih yang memuat kode rilis dan rencana ini. Usulan nama cabang `dev/hydrogen-ux-arsip-bidang`. Jangan berpindah cabang di server production.
3. **Nama database staging dan production bisa sama.** Sebelum menjalankan Laravel atau tes, periksa host atau socket, identitas server, basis data, hak akun, konfigurasi efektif termasuk cache, disk privat, antrean dan direktori build. Gunakan akun yang hanya mengakses database uji dan direktori tersendiri. Jangan menyalin kredensial, data, cache atau berkas privat production. Jika isolasi belum terbukti, lanjutkan peninjauan kode tanpa menjalankan tes yang menulis data.
4. Ikuti persiapan A0 pada panduan eksekusi. Gunakan PHP dan dependensi sesuai lockfile. Siapkan SQLite sintetis dan MySQL 8 terisolasi dengan skema siap. `phpunit.xml` mendefinisikan MySQL secara bawaan. Periksa koneksi yang benar-benar dipakai proses tes untuk tiap mesin. Gunakan cache dan sesi array, email lokal dan antrean sync kecuali simulasi pekerja ekspor di antrean database uji tersendiri. Matikan integrasi eksternal.
5. Rekam commit awal, rute dan hasil tes awal. Reproduksi temuan terkait sebelum setiap paket. Gunakan transaksi uji dan penyimpanan palsu seperti [ArchiveRegistrationTest](../../tests/Feature/ArchiveRegistrationTest.php). Simpan bukti tanpa data kantor.

### Data sintetis bersama

- Unit A dan B, petugas A dan B, petugas lain dalam A, pengguna tanpa penugasan, admin, superadmin dan OPD. Variasikan fitur aktif, nonaktif dan unit di luar pilot.
- Minimal 125 dokumen terlihat di A untuk melewati 100 kandidat unggah dan beberapa halaman katalog. Sediakan register lama yang tidak muncul di 100 pertama, nama mirip dan panjang, tiga bentuk dokumen, arsip keluar, dua versi metadata, berkas hilang dan dokumen sensitif dengan izin berbeda. Tambahkan data B yang mudah dikenali untuk menguji isolasi.
- Box aktif, penuh dan nonaktif, map di dua box, permintaan menunggu, dikembalikan, ditolak, lewat tenggat dan jatuh tempo hari ini WITA. Siapkan satu sesi Stock Opname terbuka serta contoh ekspor menunggu, selesai, gagal dan kedaluwarsa.

## 2. Urutan dan batas pekerjaan

Nomor UX-01–UX-14 mengacu pada temuan audit. P1–P6 adalah urutan implementasi. Centang hanya setelah kriteria paket terpenuhi.

| Status | Paket | Temuan utama | Hasil untuk petugas |
|---|---|---|---|
| [x] | P1 · Validasi dan keputusan | UX-02, UX-03, UX-04, UX-08, UX-11, UX-12 | Dapat membaca permohonan, memperbaiki isian dan membatalkan keputusan (`000a2ba`) |
| [x] | P2 · Tampilan mobile | UX-01 | Aksi utama terlihat tanpa geser horizontal (`62ca8fe`) |
| [x] | P3 · Pencarian dan pemindahan | UX-05, UX-07, UX-10 | Menemukan dokumen lama dan kembali ke hasil yang sama (`f1571cc`) |
| [x] | P4 · Dashboard | UX-06 | Membuka daftar pekerjaan langsung dari angka terkait (`62c361c`) |
| [x] | P5 · Ekspor, unggahan dan pratinjau | UX-09 dan usulan tambahan | Mengetahui status pekerjaan (`518eb00`) dan memeriksa berkas yang diizinkan (`85d6b5e`) |
| [x] | P6 · Bahasa dan aksesibilitas | UX-13, UX-14 | Menyelesaikan alur dengan keyboard dan memahami langkah berikutnya (`d7af008`) |

Gunakan Blade, Bootstrap, Vite, SweetAlert2 dan Tom Select yang sudah tersedia. Batasi CSS dan JavaScript baru pada Arsip Bidang. Pertahankan Classic, Horizontal, tema terang dan gelap, navigasi desktop dan mobile, serta pemisahan BPKB, Sertifikat Tanah dan Surat Penyerahan. Tidak direncanakan migrasi, dependensi baru atau perubahan aturan bisnis. Pertahankan kontrak API dan rute lama.

Semua rute di bawah memakai awalan `elabel.dynamic.` kecuali disebut lain. Bila perlu rute baru, daftarkan di [routes/elabel.php](../../routes/elabel.php) dengan pemeriksaan fitur, skema, unit, policy serta izin spesifik pada [RestrictAdminArsip](../../app/Http/Middleware/RestrictAdminArsip.php). Uji URL langsung. Tetap periksa izin saat mengirim aksi dan mengambil file. Pertahankan CSRF, konteks unit, penanganan transaksi serentak, token peninjauan, versi, pencegahan duplikasi dan jejak audit.

## 3. P1 · Validasi, navigasi dan persetujuan

Lokasi awal di [registrasi](../../resources/views/elabel/dynamic/catalog/create.blade.php), [layanan](../../resources/views/elabel/dynamic/operations/services.blade.php), [pengendali operasi](../../app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php), [navigasi](../../app/Services/Elabel/ArchiveNavigation.php), [layout](../../resources/views/layouts/app.blade.php) dan [pesan global](../../resources/views/layouts/partials/alerts.blade.php).

**P1a · Registrasi dan pesan**

- Terapkan aturan berikut saat halaman dimuat, setelah validasi gagal dan saat bentuk berubah. Tetap gunakan validasi server di `ArchiveRegistrationService`.

| Bentuk | Box | Map | Berkas |
|---|---|---|---|
| Fisik | Wajib | Opsional, sesuai box | Opsional |
| Elektronik | Kosongkan, sembunyikan dan nonaktifkan | Sama dengan box | Wajib |
| Fisik dan digital | Wajib | Opsional, sesuai box | Wajib |

- Saat box berubah, hapus pilihan map yang sudah tidak sesuai. Pulihkan map yang sah saat kembali dari validasi. Jika jenis arsip berubah setelah metadata diisi, minta konfirmasi sebelum membangun ulang kolom. Batal mempertahankan jenis dan seluruh isian semula. Beri peringatan saat meninggalkan formulir yang telah diubah, kecuali saat pengiriman sah.
- Batasi penutupan otomatis lima detik pada pesan sukses Arsip Bidang. Bedakan pesan sementara dari kesalahan dan petunjuk tetap. Hindari duplikasi antara pesan global dan pesan halaman. Tampilkan ringkasan, pesan per kolom, fokus ke kesalahan pertama dan kaitkan melalui `aria-describedby`. Pulihkan isian sah termasuk layanan dan pemindahan. Untuk file, jelaskan bila perlu memilih ulang. Uji halaman modul lain agar perilakunya tetap sama.

**P1b · Keputusan dan orientasi**

- Pada daftar layanan, tampilkan ringkasan permohonan sebelum keputusan, termasuk register, nama dokumen, pemohon, keperluan, jenis dan tenggat. Sediakan catatan admin opsional untuk kedua keputusan. Validasi sebagai teks maksimum 1.000 karakter seperti pengembalian. Gunakan aksi approve dan reject yang sudah ada. Tampilkan data sebagai teks yang di-escape.
- Bedakan konfirmasi Setujui dan Tolak, fokus awal aman, tombol batal dan pencegahan klik ganda. Tampilkan hasil keputusan atau instruksi muat ulang bila sudah diproses petugas lain. Jangan hilangkan validasi backend. Saat memilih dokumen elektronik, cegah pilihan Pinjam Fisik. Sembunyikan tenggat saat meminta scan.
- Sesuaikan judul, filter terlihat dan satu menu aktif per komponen navigasi. Layanan tanpa filter membuka Permintaan Dokumen. `jenis_layanan=pinjam_fisik` membuka Peminjaman Fisik. Tambahan `status=approved` membuka Sedang Dipinjam. `status=returned` membuka Riwayat Layanan. Pengembalian mempertahankan rute sendiri.

**Lulus** bila tiga bentuk dokumen dan pergantian jenis berhasil, pesan gagal masih terlihat setelah 10 detik, pembatalan tidak mengirim POST, satu keputusan sah tercatat beserta catatan dan dua sesi tidak menghasilkan keputusan ganda. Uji juga saat izin dicabut. Perluas `ArchiveRegistrationTest`, `ArchiveWebWorkflowTest`, `ArchiveNavigationTest` dan `ArchiveLoanConcurrencyTest`.

## 4. P2 · Kartu mobile

Di [folder tampilan dinamis](../../resources/views/elabel/dynamic), ubah `catalog/index`, `operations/movements`, `operations/services`, `operations/returns`, `operations/exits` dan `forms/index`. Gunakan pola [laporan arsip](../../resources/views/elabel/dynamic/reports/items.blade.php) dan [Stock Opname](../../resources/views/elabel/dynamic/inventories/index.blade.php). Saat audit, tabel 800 px hanya mendapat ruang 282–290 px pada layar 390 px.

- Gunakan kartu pada ruang sempit, termasuk panel desktop yang terlalu sempit untuk aksi. Pertahankan tabel pada ruang cukup. Pertimbangkan lebar panel setelah sidebar dan formulir samping. Hindari mengubah aturan global [tabel](../../resources/css/components/_tables.scss) untuk semua modul.
- Urutkan identitas, status, lokasi atau tenggat, lalu tindakan. Tampilkan Buka atau tindakan utama secara langsung. Pertahankan izin, konfirmasi P1, filter, paginasi, keadaan kosong dan nama panjang. Jangan menduplikasi ID, formulir aktif, modal atau pengiriman. Sediakan target sentuh sekitar 44 px.

**Lulus** bila enam halaman dapat dioperasikan tanpa geser mendatar untuk aksi utama pada 360, 390, 768 dan 1366 px. Uji data kosong, terisi, register panjang, zoom dan perpindahan ukuran. Periksa form builder, modal, navigasi bawah, aksi pengembalian dan pemulihan dengan data terisi. Lampirkan bukti sebelum dan sesudah.

## 5. P3 · Pencarian, konteks dan lokasi

Mulai dari [ArchiveCatalogQuery](../../app/Services/Elabel/Dynamic/ArchiveCatalogQuery.php), [ArchiveOperationsController](../../app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php), [ArchiveBatchController](../../app/Http/Controllers/Elabel/Dynamic/ArchiveBatchController.php), [katalog](../../resources/views/elabel/dynamic/catalog/index.blade.php), [detail](../../resources/views/elabel/dynamic/catalog/show.blade.php) dan [unggah](../../resources/views/elabel/dynamic/uploads/index.blade.php).

- Gunakan pencarian server berpaginasi untuk layanan, pemindahan dan pemetaan unggah. Manfaatkan pencarian katalog bila sesuai. Terapkan pembatasan tiap operasi **sebelum** paginasi. Hindari memuat seluruh dokumen ke HTML atau sekadar menaikkan batas 100. Dukung register, nomor, nama, filter tahun dan box. Tampilkan hanya informasi yang diperlukan. Kecualikan arsip keluar untuk ketiga operasi dan elektronik untuk pemindahan.
- Gunakan [Tom Select yang tersedia](../../resources/js/app.js) tanpa inisialisasi ganda. Tunda pencarian sekitar 300 ms, abaikan respons lama saat mengetik atau mengganti unit. Sediakan status mencari, kosong, gagal dan coba lagi. Pertahankan input unggah `register_nos[]` sesuai urutan file, pencocokan nama otomatis serta pemeriksaan konflik server.
- Pada pemindahan tampilkan box dan map asal, kapasitas tujuan yang boleh dilihat, alasan dan ringkasan asal → tujuan. Validasi ulang saat simpan. Tampilkan pesan bila slot terakhir sudah terpakai.
- Teruskan filter yang diizinkan dan halaman dari daftar ke detail lalu kembali, termasuk `digital=missing`. Gunakan URL internal yang dibangun dari parameter terverifikasi, serta penanda baris untuk posisi kembali. Hindari URL kembali bebas dan penyimpanan metadata di browser. Reset menghapus filter. Perubahan unit membersihkan konteks lama.
- Tambahkan pintasan Ajukan Layanan dan Pindahkan di detail bila memenuhi syarat. Isi dokumen terpilih setelah pemeriksaan server. Membuka pintasan tidak menjalankan mutasi.

**Lulus** bila register di luar 100 pertama dapat dipilih, pengguna kembali ke baris di halaman kedua setelah membuka detail, dan pencarian cepat tidak memunculkan hasil unit lama. Uji unggah beberapa file dengan pasangan otomatis, manual dan konflik, akses sensitif dicabut, serta perebutan slot. Perluas `ArchiveBatchTest`, `ArchiveMovementTest`, `ArchiveGrantTest` dan `ArchiveUnitAccessTest`.

## 6. P4 · Dashboard operasional

Perbarui [dashboard unit](../../resources/views/elabel/dashboard-unit.blade.php) dan [ArchiveSummaryQuery](../../app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php). Pertahankan unit aktif di bagian atas. Susun pencarian katalog, aksi cepat sesuai izin, daftar pekerjaan yang perlu ditindaklanjuti, lalu ringkasan dan laporan. Gunakan rute yang sudah tersedia.

| Pekerjaan | Tujuan setelah diklik |
|---|---|
| Seluruh dokumen | `catalog.index` dengan pencarian `q` bila diisi |
| Belum digitalisasi | `catalog.index` dengan `digital=missing` |
| Permintaan scan menunggu | `services.index` dengan `jenis_layanan=scan_digital` dan `status=pending` |
| Pinjaman fisik aktif | `services.index` dengan `jenis_layanan=pinjam_fisik` dan `status=approved` |
| Pinjaman terlambat | Tambahkan filter `overdue=1` ke daftar pinjaman fisik aktif. Hanya yang belum kembali dan tenggat sebelum hari ini WITA |
| Stock Opname berjalan | `inventories.index` dengan `state=open` bila fitur dan skema siap |

- Angka belum digitalisasi saat ini dihitung dari total dikurangi jumlah path berkas terisi. Katalog memeriksa bentuk fisik atau keduanya serta versi utama dan path. Gunakan predikat bersama dari `ArchiveCatalogQuery` untuk kartu dan daftar. Uji contoh path terisi tanpa versi utama. Jangan mengubah arti indikator lain tanpa menguji kontraknya.
- Gunakan satu definisi keterlambatan untuk kartu dan daftar. Tampilkan filter yang sedang berlaku dan cara menghapusnya. Pastikan menu aktif pada P1 tetap konsisten. Hindari tautan yang mengarah ke halaman tanpa izin atau ke jumlah yang berbeda cakupan.
- Aksi cepat yang diprioritaskan adalah Tambah Arsip, Impor, Unggah Massal, Peminjaman, Pengembalian dan Stock Opname. Sembunyikan aksi yang tidak tersedia. Jangan tampilkan jumlah atau nama dari unit lain ketika unit aktif belum dipilih.

**Lulus** bila setiap angka sesuai total hasil tujuan pada data yang sama, termasuk nol, pergantian unit, pengguna tanpa izin, izin dicabut, sakelar mati dan pergantian hari WITA. Perluas `ArchiveReportTest`, `ArchivePilotUnitGateTest`, `ArchiveOperationalTimeTest` dan `ArchiveRoleBoundaryTest`.

## 7. P5 · Umpan balik proses dan berkas

**P5a · Ekspor dan unggah**

- Di [detail batch](../../resources/views/elabel/dynamic/imports/show.blade.php), gunakan GET `batches.show` dengan `Accept: application/json` dan baca `data.state` khusus ekspor. Saat `queued` atau `processing`, tampilkan status, waktu pembaruan terakhir dan Periksa kembali. Cek setiap 5 detik tanpa permintaan tumpang tindih. Jeda saat tab tersembunyi. Setelah 2 menit hentikan pemeriksaan otomatis dan pertahankan tombol manual. Batas ini mengakhiri pemantauan di layar saja.
- Saat status akhir, ambil ulang tampilan terotorisasi satu kali. Bedakan selesai, gagal, selesai sebagian dan kedaluwarsa. Pertahankan pemeriksaan pemilik, masa berlaku dan izin saat unduh. Hentikan polling pada kehilangan akses, pergantian unit, halaman ditutup atau respons login. Beri cara mencoba lagi saat jaringan terputus. Jangan pernah mengirim ulang POST ekspor otomatis.
- Pada unggah massal, tampilkan jumlah, pasangan belum terkonfirmasi dan konflik register. Pisahkan pengiriman file dari pemrosesan server. Persentase hanya saat total byte diketahui. Pertahankan kunci idempotensi, penanganan hasil parsial, fallback form biasa dan tombol yang kembali aktif setelah gagal.

**P5b · Pratinjau privat dalam commit terpisah**

- Tambahkan Pratinjau pada versi PDF, JPG dan PNG yang sah di detail katalog. Gunakan [policy dokumen](../../app/Policies/Elabel/Dynamic/ArchiveItemPolicy.php), [pengendali katalog](../../app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php) dan pemeriksaan relasi item–versi di [layanan berkas](../../app/Services/Elabel/Dynamic/ArchiveFileService.php).
- Batas konservatif tahap ini berlaku karena browser dapat menyimpan byte berkas asli. Tampilkan pratinjau asli hanya jika pengguna memiliki `viewMetadata`, `readFile` dan `download` untuk dokumen tersebut. Jangan mengubah izin unduh yang berjalan. Tunda pratinjau bagi pengguna dengan izin baca saja sampai tersedia cara penyajian yang sesuai kebijakan pemilik.
- Gunakan respons privat terotorisasi tanpa cache, MIME yang diizinkan, tanpa URL publik atau layanan penampil eksternal. Catat akses. Bersihkan konten ketika modal ditutup. Bila penampil tidak tersedia, tawarkan unduh hanya bila diizinkan.

**Lulus** bila pekerjaan selesai dapat diketahui tanpa membuat ekspor kedua, antrean lambat tidak dianggap gagal, unggah tidak terduplikasi dan pratinjau menolak versi lintas dokumen, unit lain, izin tidak lengkap, izin dicabut dan file hilang. Jalankan `ArchiveBatchTest`, `ArchiveFileVersionTest`, `ArchiveSensitiveOperationsTest` dan `ArchivePostCommitFileSafetyTest`. Simulasikan satu ekspor lewat pekerja database khusus uji dengan antrean `arsip-exports`.

## 8. P6 · Bahasa, aksesibilitas dan panduan

- Gunakan padanan konsisten pada label, tombol, pesan dan bantuan. Contoh istilah yang ditampilkan adalah Nomor Register, Pinjam Fisik, Permintaan Scan Digital, Menunggu Persetujuan, Disetujui, Ditolak, Dikembalikan dan Tidak Valid. Pertahankan nilai internal, nama kolom, enum, rute dan kontrak ekspor.
- Hubungkan label dengan kontrol menggunakan ID unik, termasuk metadata dinamis, filter laporan, pemetaan file dan retensi. Beri nama aksesibel pada tombol ikon. Pastikan fokus terlihat, kesalahan terbaca, status proses diumumkan dengan `aria-live`, Escape membatalkan dialog dan fokus kembali ke pemicu. Hindari pembaruan suara berulang bila status tetap.
- Tulis bantuan singkat untuk kondisi kosong, konflik dan langkah berikutnya. Periksa panduan petugas dan superadmin yang terdampak. Pertahankan pembatasan panduan privat. Gunakan pola bantuan yang ada di A6–A8.

**Lulus** bila alur daftar → cari → buka → ajukan → tinjau dapat dilakukan dengan keyboard, pesan tetap dapat dibaca di kedua tema dan status dipahami tanpa bergantung pada warna. Uji pembaca layar bila tersedia dan catat batas pengujian.

## 9. Verifikasi dan serah terima

Jalankan perintah dari akar salinan staging setelah pemeriksaan isolasi di bagian 1. Contoh awal untuk P1, lalu sesuaikan filter dengan nama tes di akhir paket terkait.

```bash
git status --short --branch
git rev-parse HEAD
php artisan route:list --path=elabel/dynamic -v --env=testing
vendor/bin/phpunit --filter 'ArchiveRegistrationTest|ArchiveWebWorkflowTest|ArchiveNavigationTest|ArchiveLoanConcurrencyTest'
```

Setelah setiap paket, periksa sintaks PHP yang berubah, jalankan pengujian berikut dan ulangi skenario browser terdampak. Gunakan `npm ci` di salinan staging bila dependensi lockfile belum terpasang.

```bash
vendor/bin/phpunit --filter 'Archive|Elabel'
npm run build
git diff --check
git status --short
```

- Uji perilaku interaktif di browser dengan data sintetis. Simpan skrip uji atau langkah reproduksi yang bisa dijalankan ulang. Tes string HTML saja tidak membuktikan posisi tombol, durasi pesan, fokus atau alur asinkron.
- Untuk kandidat akhir, jalankan regresi Archive dan Elabel di SQLite tanpa cache serta MySQL terisolasi dengan cache konfigurasi, rute dan tampilan yang dibuat khusus lingkungan testing. Jalankan juga `vendor/bin/phpunit` untuk seluruh suite pada lingkungan uji yang kompatibel. Pisahkan kegagalan awal, regresi baru dan tes yang dilewati. Jangan menurunkan validasi untuk mengejar jumlah tes rilis lama.
- Ulangi 21 halaman audit pada Classic dan Horizontal di 390 serta 1366 px. Cakupan awal meliputi dashboard, katalog dan detail, registrasi, layanan, pemindahan, pengembalian, arsip keluar, label, Form Builder, impor, unggah, berkas kegiatan, templat, daftar dan detail Stock Opname, tiga laporan, tinjauan dan aturan retensi. Tambahkan detail batch, dialog keputusan dan pratinjau. Uji tema terang dan gelap pada komponen yang berubah. Periksa konsol, jaringan dan respons lambat.
- Uji kembali navigasi tiga katalog khusus, fitur nonaktif, penugasan dicabut dan akses langsung pengguna di luar unit. Bandingkan rute dengan kondisi awal. Perubahan yang disengaja harus tercatat. Bila satu paket gagal, perbaiki dan ulangi tes terkait sebelum melanjutkan paket yang bergantung padanya.
- Pertahankan commit terpisah per paket. Jika perlu menarik perubahan sebelum integrasi, keluarkan commit terdampak dan dependensinya di cabang kandidat lalu ulangi regresi. Jangan menghapus tabel atau riwayat.

### Format laporan Hydrogen

Buat `docs/elabel/audit/YYYY-MM-DD-hasil-ux-arsip-bidang.md` menggunakan tanggal pengujian sebenarnya. Isi setiap baris dengan hasil faktual. Gunakan status Lulus, Gagal, Terhalang atau Belum diuji.

| Paket dan temuan | Commit dan berkas | Langkah, harapan dan hasil aktual | Tes, asersi dan bukti visual | Status dan sisa risiko |
|---|---|---|---|---|
| P1a · UX-03, UX-04 | … | … | … | Belum diuji |

Catat cabang, commit awal dan akhir, lingkungan tanpa rahasia, perubahan rute, hasil build, regresi, UAT yang belum dilakukan dan langkah pemulihan. Perbarui checklist rencana dan panduan eksekusi sesuai hasil. Hindari menyertakan berkas privat, token, data pribadi atau kredensial dalam bukti.

**UAT A9 tetap terbuka** sampai petugas mencoba alur nyata dan hasilnya dicatat. Siapkan demonstrasi registrasi, pencarian, peminjaman, pengembalian, pemindahan, Stock Opname, unggah dan ekspor. Ikuti juga daftar tindak lanjut [rilis production](audit/2026-12-26-rilis-production-arsip-bidang.md) untuk kamera, printer, beban, waktu dan pemulihan.

### Usulan lanjutan di luar P1–P6

Pindai QR dari pencarian umum, timeline per dokumen, daftar terakhir dibuka, draf tersimpan dan notifikasi di luar dashboard memerlukan rancangan terpisah. Hindari menyimpan riwayat atau draf dokumen sensitif di browser. Pertahankan fungsi QR Stock Opname yang sudah berjalan.
