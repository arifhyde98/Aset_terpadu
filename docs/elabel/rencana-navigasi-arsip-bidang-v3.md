# Validasi Neon dan rencana navigasi Arsip Bidang

26 Desember 2026 · Acuan V2.2 `f315141` · Usulan untuk Hydrogen di staging

**Prioritas pertama adalah memastikan petugas membuka daftar yang sesuai dengan angka dan status dokumen.** Perbaikan ini bisa diuji terpisah dari usulan lima kelompok menu. Production tetap pada pilot Unit 1. UAT A9 terbuka dan perluasan A10 ditahan. Dokumen ini belum mengubah ketentuan navigasi atau memberi persetujuan rilis.

## 1. Hasil pemeriksaan

Pengujian memakai salinan kode dari Git, SQLite terisolasi, transaksi uji, penyimpanan palsu dan data sintetis. Tidak ada pengukuran jumlah jenis di kantor, durasi kerja petugas, atau pengujian browser pada audit ini. Dampak kecepatan kerja perlu dinilai saat UAT.

| Temuan Neon | Validasi dan keputusan |
|---|---|
| Delapan kelompok dan 26 tautan tetap | Delapan benar ketika fitur dan skema siap. Pada unit pilot dengan enam fitur aktif, jumlah tetap **30 untuk superadmin dan 28 untuk admin atau admin arsip yang ditugaskan**, ditambah satu per jenis aktif. Rinciannya 3 registrasi, 4 katalog, 7 penyimpanan, 5 layanan, 2 keluar, 1 digitalisasi, 4 laporan, 4 atau 2 pengaturan. Dengan 15 jenis, hasil uji 45 dan 43 tautan per navigasi. Dashboard dan tiga arsip khusus di luar hitungan. |
| Duplikasi layanan, keluar dan digitalisasi | Benar untuk tujuan navigasi. Empat tautan memakai `services.index`, dua memakai `exits.index` dan digitalisasi memakai `catalog.index`. Filter mewakili tugas berbeda. Pertahankan preset dan URL. Pengembalian punya halaman dan aksi tersendiri. Pulihkan hanya tampil pada catatan yang belum dipulihkan. |
| Jenis dan Kategori Dinamis | Jumlah tautan bertambah tanpa batas tetap. Dropdown sudah ada. Kategori juga menyediakan kode, deskripsi, versi, jumlah dokumen dan box. Pertahankan halaman baca ini di Katalog dan batasi hitungan sesuai izin. Memindahkannya ke Form Builder saja akan mencampur penelusuran dengan pengelolaan. |
| Penyimpanan tersebar | Ada tujuh tujuan. Lima dapat dihubungkan lewat navigasi lokal. Cetak Label punya pencarian, panduan dan pemilihan hingga 50 box sekaligus. Pertahankan halaman cetak, Pemindahan dan Stock Opname. |
| Templat ganda dan JRA tersembunyi | Tombol Kelola Templat dan pintasan memang ada. Keduanya sesuai kontrak A9. Aturan Retensi dan Tinjauan Retensi saat ini masuk dari Form Builder dan Rekapitulasi. Menu JRA perlu mengikuti sakelar retensi sendiri, termasuk saat laporan mati. |
| Pindah unit dan unggah scan | Form pilih unit ada di dashboard. Daftar Belum Digitalisasi hanya menyediakan Buka atau Buka Detail. Form unggah versi berada di detail dan memerlukan izin edit. Manfaat pemilih unit terbatas saat hanya Unit 1 aktif. |
| Arsip keluar | Form pengeluaran berada di bawah metadata pada detail. Proses keluar melepas box dan map. Katalog memakai teks Digital untuk semua dokumen tanpa box pada desktop dan seluler. Keluar tetap dapat ditemukan di Seluruh Arsip. Pisahkan status, lokasi, dan kondisi berkas. |

**Dasar kode.** [Pembangun menu](../../app/Services/Elabel/ArchiveNavigation.php#L56), [jenis aktif](../../app/Services/Elabel/Dynamic/ArchiveTypeQuery.php#L88), [kategori](../../resources/views/elabel/dynamic/categories/index.blade.php), [lokasi dan cetak](../../resources/views/elabel/dynamic/locations/labels.blade.php), [operasi](../../app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php#L128), [detail](../../resources/views/elabel/dynamic/catalog/show.blade.php#L109), [rute](../../routes/elabel.php) dan [pilihan unit](../../app/Http/Controllers/Elabel/Dynamic/ArchiveUnitController.php).

### Bukti yang mengubah prioritas

Daftarkan satu arsip fisik internal tanpa scan di box, keluarkan dengan alasan, lalu pulihkan ke box valid. Gunakan 15 jenis aktif termasuk Surat Tugas, unit pilot dengan seluruh fitur, superadmin, admin dan admin arsip berpenugasan. Angka berikut berasal dari kueri aplikasi dan respons HTTP pengujian.

| Kondisi | Seluruh Arsip | Belum Digitalisasi | Angka belum digital | Angka keluar | Semua riwayat keluar | Keluar terbuka |
|---|---:|---:|---:|---:|---:|---:|
| Sesudah keluar | 1 | 1 | 1 | 1 | 1 | 1 |
| Sesudah pulih | 1 | 1 | 1 | 0 | 1 | 0 |

1. **Daftar pekerjaan masih memuat dokumen keluar.** Saat keluar, baris desktop dan kartu seluler keduanya menampilkan Digital. Pencarian operasi layanan, pemindahan dan unggah masing-masing mengembalikan nol kandidat. [Kueri katalog](../../app/Services/Elabel/Dynamic/ArchiveCatalogQuery.php#L45) dan [tampilan](../../resources/views/elabel/dynamic/catalog/index.blade.php#L125) menjelaskan selisih ini.
2. **Kartu keluar dan halaman tujuan berbeda cakupan.** Setelah pemulihan, [angka dashboard](../../app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php#L94) menjadi nol. [Tautan](../../resources/views/elabel/dashboard-unit.blade.php#L220) membuka riwayat berisi satu baris. Parameter `state=open` sudah memberi nol.
3. **Dua menu aktif bersamaan.** Pada `catalog.index?digital=missing&type_id=<id>`, ketiga peran mendapat Katalog Surat Tugas dan Belum Digitalisasi sebagai tautan aktif. Penyebabnya pemeriksaan jenis berjalan terpisah dari pemeriksaan digitalisasi.

**Hasil uji.** 53 tes terarah lulus dengan 950 asersi. Satu uji diagnostik tambahan lulus dengan 40 asersi yang mengonfirmasi perilaku lama. Untuk tes regresi, gunakan hasil target pada P1 di bawah. Audit ini tidak mengulang seluruh rangkaian MySQL, Chrome atau UAT.

## 2. Usulan struktur untuk diuji

[Kesepakatan sebelumnya](rancangan-arsip-bidang.md#struktur-menu-yang-disepakati) menetapkan delapan kelompok. [Spesifikasi](../../resources/features/arsip-bidang/requirements.md#L139) meminta tiga pintasan langsung pada sidebar, topbar dan seluler. Uji struktur lima kelompok di staging, tunjukkan perbandingan kepada pemilik dan petugas, lalu catat persetujuan perubahan struktur sebelum integrasi. Selama itu P1 dapat berdiri sendiri.

| Kelompok | Tautan utama | Tujuan di halaman |
|---|---|---|
| Katalog & Registrasi | Katalog Arsip · Registrasi & Impor · Berkas Kegiatan · Templat Berkas Kegiatan | Katalog memuat Semua, Belum Digitalisasi, Kategori dan Arsip Keluar. Filter jenis tetap ada. Registrasi menghubungkan Tambah, Impor dan Unggah Massal. Berkas tetap punya Kelola Templat. |
| Penyimpanan Fisik | Lokasi & Box · Pemindahan Arsip · Stock Opname | Lokasi membuka daftar box. Tampilkan Ruangan, Rak, Box, Map dan Cetak Label di seluruh halaman lokasi. |
| Layanan Arsip | Layanan & Peminjaman | Semua permintaan, Peminjaman Fisik, Sedang Dipinjam, Pengembalian dan Dikembalikan. Pertahankan filter status, jenis, tanggal dan lewat tenggat. |
| Laporan & Retensi | Laporan Arsip · Retensi (JRA) · Riwayat Aktivitas | Rekap, Penyimpanan, Peminjaman. JRA membuka Tinjauan dan menyediakan Aturan. |
| Pengaturan Arsip | Jenis & Form Builder · Konfigurasi Penyimpanan · Unit & Izin Sensitif | Dua tujuan tata kelola tetap terpisah dan khusus superadmin. |

Total maksimum **14 untuk superadmin dan 13 untuk admin atau admin arsip yang ditugaskan**. Jumlah tetap sama saat jenis bertambah. Sembunyikan tujuan yang tidak tersedia dan kelompok kosong. Dashboard tetap pada posisi sekarang. Untuk 15 jenis, pengurangan masing-masing 31 dan 30 tautan. Pengaruhnya terhadap waktu kerja perlu diukur saat UAT.

## 3. Urutan kerja Hydrogen

### P0 · Siapkan pembanding

- [ ] Gunakan cabang kerja baru dari main terverifikasi di PC staging, misalnya `dev/hydrogen-navigasi-arsip-v3`. Periksa perubahan sejak `f315141`. Baca [rencana UX sebelumnya](rencana-ux-arsip-bidang-hydrogen.md), [eksekusi dan UAT](eksekusi-arsip-bidang.md), [persyaratan](../../resources/features/arsip-bidang/requirements.md) dan panduan repositori.
- [ ] Verifikasi identitas server, koneksi efektif termasuk cache, akun tes, database, disk privat, sesi, antrean dan direktori build. Nama DB dapat sama. Pakai SQLite dan MySQL 8 terisolasi dengan data sintetis. Jangan memakai konfigurasi, data, kredensial atau penyimpanan kantor.
- [ ] Rekam daftar rute, hak akses, hasil tes awal dan tampilan tiga navigasi. Buat tes yang gagal untuk tiga reproduksi di atas. Bandingkan pula 0, 1 dan 15 jenis, dua unit sintetis dan pengguna tanpa penugasan. Pisahkan commit dan bukti per paket.

### P1 · Benahi status, daftar pekerjaan dan tautan dashboard

- [ ] Pertahankan arti **Seluruh Arsip** beserta hitungan total, JSON, riwayat dan ekspor lengkap. Untuk kedua tampilan katalog, tampilkan status keluar dan lokasi “Keluar dari penyimpanan” saat keluar. Tampilkan nomor box jika ada, “Elektronik” untuk medium elektronik dan “Lokasi belum tercatat” untuk fisik tanpa box. Pisahkan indikator scan. Gunakan satu pemetaan untuk desktop dan seluler.
- [ ] Usulan aturan operasional untuk diuji bersama petugas adalah mengecualikan `keluar` dari antrean Belum Digitalisasi. Terapkan di `applyMissingDigitalScope()` yang dipakai katalog, CSV terfilter dan dashboard. Jangan mengubah `visibleTo()` atau menghapus arsip keluar dari semua daftar. Model juga mengenal `inaktif`, jadi `!= keluar` tidak identik dengan `aktif`. Pertahankan perilaku inaktif dan bedakan file hilang dari belum dipindai.
- [ ] Arahkan kartu Dokumen Keluar ke `exits.index?state=open`. Sediakan tautan lokal “Masih keluar” dan “Semua riwayat” pada kedua keadaan. Pada detail, sediakan pintasan ke formulir pengeluaran yang ada, sesuai izin dan status. Alasan, validasi pinjaman aktif, konfirmasi, jejak audit, slot box dan pemeriksaan pemulihan tetap berlaku.
- [ ] Dahulukan `digital=missing` atas jenis ketika menentukan menu aktif. Di struktur lama hanya Belum Digitalisasi aktif. Setelah P3 hanya induk Katalog dan satu tautan lokal yang sesuai aktif. Pertahankan filter, halaman dan posisi kembali dari detail. Uji fokus pada kartu seluler, karena jangkar saat ini merujuk baris desktop.
- [ ] **Lulus** jika skenario keluar menghasilkan urutan angka **1, 0, 0, 1, 1, 1** sesuai kolom tabel di atas, lalu **1, 1, 1, 0, 1, 0** setelah pulih. Klik kartu harus sama dengan hitungan, termasuk setelah siklus keluar kedua. Verifikasi CSV, JSON, dokumen elektronik, fisik tanpa box, berkas rusak, dokumen sensitif tanpa izin dan unit lain.

### P2 · Bangun navigasi lokal sebelum mengurangi menu

- [ ] Pakai tautan GET biasa bergaya tab dengan nama rute lama, area navigasi berlabel dan `aria-current="page"`. Navigasi tetap berfungsi tanpa JavaScript. Pasang pada seluruh halaman saudara termasuk keadaan kosong dan hasil validasi. Hindari komponen tab JavaScript yang memuat semua formulir dan kueri sekaligus.
- [ ] Gunakan pemetaan di bawah. Awalan rute adalah `elabel.dynamic.`. Pertahankan filter relevan, reset paginasi jika daftar berubah dan hindari membawa ID objek ke halaman lain. Pastikan tombol Kembali browser dan tautan langsung berfungsi.
- [ ] Pastikan setiap aksi lama punya jalur pengganti, termasuk cetak banyak label, detail batch, pengembalian, pemulihan, versi dan panduan. Jaga tombol Kelola Templat dan pintasan lama sampai penggantinya diuji.

| Kelompok tujuan | Nama rute dan aturan |
|---|---|
| Katalog | `catalog.index`, `catalog.index?digital=missing`, `categories.index`, `exits.index?state=open` dan `exits.index`. Pertahankan `type_id`, detail dan edit. |
| Registrasi | `register.create`, `imports.index`, `uploads.index`. Cek batch dan skema. Sorot asal yang benar pada detail batch impor atau unggah. |
| Berkas dan templat | `dossiers.index` dan `dossier-templates.index` mengikuti sakelar serta kesiapan masing-masing. |
| Penyimpanan | `rooms.index`, `racks.index`, `unit-boxes.index`, `folders.index`, `labels.index`. Pisahkan `movements.index` dan `inventories.index`. |
| Layanan | `services.index` tanpa filter berarti semua permintaan. Preset fisik memakai `jenis_layanan=pinjam_fisik`, sedang dipinjam menambah `status=approved`. Pertahankan `returns.index` untuk transaksi dan `status=returned` untuk yang dikembalikan. Jangan menyebut returned sebagai seluruh riwayat scan. Uji `overdue=1`, scan pending, penolakan, persetujuan scan dan rentang tanggal. |
| Laporan dan JRA | `reports.items`, `reports.storage`, `reports.loans`, `reports.activity`, `retention-reviews.index`, `retention-rules.index`. Periksa izin lihat dan kebijakan tindakan secara terpisah. Aktivitas tetap tersedia saat laporan lanjutan mati. |
| Pengaturan | `forms.index`, `storage-settings.index`, lalu `units.index` dan `sensitive-grants.index` khusus superadmin. Jangan memberi akses tambahan lewat tab. |

### P3 · Uji lima kelompok pada tiga navigasi

- [ ] Ubah penyusunan kelompok di `ArchiveNavigation` secara terpusat. Inventarisasi pengguna `ArchiveTypeQuery` sebelum melepas pemuatan daftar jenis dari menu. Pertahankan pemakaian lain, cache dan pembatasan unit. Hindari kueri jenis untuk tiap tampilan menu. Jaga pemisahan ketiga arsip khusus.
- [ ] Cocokkan sidebar Classic, topbar Horizontal dan navigasi bawah dengan tabel target. Hitung per tampilan. Gunakan tepat satu induk aktif untuk tiap halaman yang dipetakan dan satu tautan lokal aktif per area. Uji JRA ketika laporan mati serta sebaliknya, fitur mati, skema belum siap, unit kosong, di luar pilot, dan hak dicabut.
- [ ] Perbarui asersi lama yang mewajibkan tautan per jenis dan empat tautan layanan pada menu utama dengan bukti akses melalui filter dan navigasi lokal. Jangan menghapus perlindungan lintas unit, URL lama atau tes akses langsung. Setelah persetujuan, sinkronkan rancangan, spesifikasi, matriks UAT dan panduan petugas dalam perubahan yang sama.

### P4 · Pintasan bagi operator

- [ ] Mulai dari tautan “Unggah scan” ke formulir detail dengan fokus otomatis di input file. Untuk kebutuhan unggah tanpa pindah halaman, uji satu modal bersama sebagai paket terpisah. Tampilkan hanya pada kandidat sah yang bisa diedit. Gunakan `items.versions.store`, CSRF, `_archive_unit_id`, primary/main, validasi berkas, penyimpanan privat dan audit yang ada.
- [ ] Unggah cepat perlu memeriksa ulang izin, status keluar dan keberadaan versi di server saat menyimpan. Uji konflik bila petugas lain mengunggah atau mengeluarkan dokumen lebih dulu. Hindari membuat versi ganda, pertahankan jalur unggah versi yang disengaja di detail. Tampilkan kegagalan secara jelas, kembalikan fokus dan jaga filter setelah berhasil. Jika halaman terakhir kosong, kembali ke halaman valid.
- [ ] Untuk petugas dengan lebih dari satu unit sah, uji pemilih di header khusus Arsip Bidang memakai POST `active-unit` yang sudah ada. Tampilkan nama saja bila satu unit aktif. Pertahankan pemilihan awal di dashboard. Setelah berganti, arahkan ke dashboard unit yang sah tanpa ID objek, filter sensitif atau draf sebelumnya. Uji pembatalan jika formulir berubah, pencabutan akses dan tab lama. Pilot production tetap Unit 1.
- [ ] Tunda header visual, kartu KPI baru dan tab detail gaya SIPAT hingga petugas menilai perubahan alur. Gunakan temuan UAT untuk menentukan kebutuhannya.

## 4. Bukti penerimaan dan batas rilis

1. Jalankan pengujian terarah setiap paket. Sertakan `ArchiveNavigationTest`, `ArchiveBaselineNavigationTest`, `ArchiveMenuSeparationTest`, `ArchiveExitTest`, `ArchiveWebWorkflowTest`, `ArchiveRegistrationTest`, `ArchiveUnitAccessTest`, `ArchiveUxRevisionV2Test`, `ArchivePilotUnitGateTest`, `ArchiveRetentionTest`, `ArchiveLegacyIsolationTest` dan `ArchiveRoleBoundaryTest`. Tambahkan kasus P1–P4 serta uji berkas, grant, ekspor dan privasi yang relevan.
2. Pada kandidat akhir jalankan regresi `Archive|Elabel` di SQLite dan MySQL 8 terisolasi, pengujian JS `node tests/js/arsip-remote-select.test.mjs`, build Vite dan `git diff --check`. Verifikasi pencarian berulang serta Enter cepat V2.2 di Chrome pada layanan, pemindahan dan pemetaan unggah.
3. Rekam desktop 1366 px dan seluler 360 px, terang dan gelap, keyboard, pembaca layar, zoom 200%, nama panjang serta urutan fokus. Target dari halaman induk ke tugas terkait maksimal satu tindakan navigasi lokal. Pastikan tidak ada kontrol terpotong atau gulir horizontal seluruh halaman.
4. UAT Unit 1 membandingkan alur sebelum dan sesudah untuk mencari berdasarkan jenis, menemukan antrean, memindai, keluar dan pulih, menerima pengembalian, mencetak label dan membuka JRA. Catat langkah, salah pilih, waktu, hambatan dan persetujuan petugas. Lanjutkan matriks A9 termasuk kamera, printer dan ekspor nyata. Gunakan data uji yang diizinkan.
5. Serahkan SHA awal dan akhir tiap paket, daftar perubahan, bukti tes per mesin, tangkapan layar tanpa identitas kantor, daftar risiko dan cara kembali ke kode dan build sebelumnya. Bila navigasi baru gagal, pertahankan P1 yang sudah lolos secara mandiri dan kembalikan struktur sebelumnya di staging.

**Batas pengerjaan.** Hanya Arsip Bidang. Tidak ada migrasi, perubahan SSO, modifikasi BPKB, Sertifikat Tanah atau Surat Penyerahan, perluasan pilot, push ke main maupun deployment dalam rencana ini. Pemilik menilai kandidat dan hasil UAT sebelum rilis lanjutan.
