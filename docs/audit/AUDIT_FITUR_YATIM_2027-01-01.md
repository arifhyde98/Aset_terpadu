# Audit kandidat pembersihan SIPAT Terpadu

1 Januari 2027 · commit `e32ad82d` · 487 rute pada konfigurasi lokal

## Hasil P0 dan P1

- **P0 selesai.** Registrasi publik dan verifikasi email tetap nonaktif di [konfigurasi autentikasi](../../routes/web.php#L51). Dua controller dan dua tampilan terkait telah dihapus. Pulihkan dari commit di atas jika fitur ini diaktifkan kembali.
- **P1 selesai.** Halaman kosong Pernyataan Batas, metode controller dan rutenya telah dihapus. URL lama mengembalikan 404. Kelas OllamaService tidak memiliki pemanggil di repositori dan sudah dihapus. [Jalur AI aktif](../../app/Services/UnifiedAiService.php#L17) tetap memakai OpenAiService dan GeminiAiService. Pemanggil eksternal belum diverifikasi.
- **Verifikasi lokal.** Dari 487 rute, hanya sipat.surat.pernyataanBatas yang hilang. Kompilasi Blade dan 13 uji unit lulus. Satu uji sementara dengan SQLite dalam memori memeriksa halaman login dan reset kata sandi, pengalihan tamu pada konfirmasi kata sandi dan SKPT, respons 404 untuk tiga URL nonaktif, serta inisialisasi dua controller AI. Uji ini tidak mengirim permintaan ke penyedia AI. Pengujian fitur lengkap dan pemeriksaan log produksi belum dilakukan.

## Sisa kandidat

1. **Kompatibilitas ekspor.** [exportCsv](../../app/Http/Controllers/Sipat/LaporanController.php#L94) langsung meneruskan ke exportXlsx. Periksa log akses untuk URL lama dan konsumen eksternal sebelum menghapus alias. Pertahankan ekspor XLSX.

## P4 · Pembersihan tampilan

- Hapus aturan SCSS untuk kelas lama sidebar, kartu, ikon laporan dan status pemuatan ekspor beserta animasi pulse yang tidak lagi dirujuk. Kelas yang dibuat pustaka saat berjalan, termasuk Leaflet, tetap dipertahankan.
- Hapus listener kendaraan untuk data-export-button yang tidak memiliki elemen sasaran dan contoh konfigurasi Echo yang dikomentari. Rute ekspor kendaraan tetap ada. Pertahankan window.axios sebagai API global karena pemanggil di luar repositori belum dapat diverifikasi.
- Gabungkan dua template identik untuk PDF dan cadangan Word ke `sipat.surat.skpt_document`. Jalur utama PhpWord dan template cetak HTML terpisah tetap dipakai.
- Build Vite terisolasi menghasilkan CSS 421.827 byte dari 424.159 byte. Setelah mengabaikan aturan yang dihapus, perbandingan PostCSS menunjukkan isi lainnya identik. Berkas JS hasil Vite tetap sama karena listener berada di Blade.
- Kompilasi Blade, 13 uji unit dan dua uji navigasi lulus. Hasil HTML SKPT untuk data kosong, desa, dan kelurahan identik dengan kedua template asli. Belum ada uji visual di browser atau pencetakan dokumen.

## P3 · Dependensi frontend dan aset publik

- Tujuh deklarasi dihapus dari package.json. Tailwind CSS dan plugin Vite tidak dipakai. Bootstrap dan Popper tetap dideklarasikan sekali. Tom Select membawa kedua paket @orchidjs. Vite menggunakan sass-embedded untuk SCSS, sedangkan sass masih tercatat sebagai peer di lockfile.
- Lockfile berkurang 25 entri tanpa mengubah versi paket yang dipertahankan. Instalasi bersih offline pada salinan sementara dan build di proyek menghasilkan 45 berkas yang identik dengan hasil awal. Ukuran CSS dan JS yang diunduh pengguna tetap sama.
- Tiga label eLABEL dan logo bawaan laporan SIPAT memakai images/logo.png. Pengaturan logo khusus tetap didahulukan. Dua salinan identik diganti dengan tautan simbolis relatif dari assets/logo.png ke ../images/logo.png dan dari favicon.png ke favicon.ico. Berkas favicon.ico berisi gambar PNG. Saat deploy, pertahankan tautan atau salin isi target bila lingkungan tidak mendukung symlink.
- Kompilasi Blade, 13 uji unit, pemeriksaan isi kedua tautan, pemilihan logo laporan bawaan, dan render tiga label dengan data contoh kosong lulus. Belum diuji melalui server produksi atau printer fisik.

## P2A · Pembersihan rute OPD

Lima rute tulis lama telah dihapus bersama metode store, update dan destroy pada MasterSipatOpdController. Jumlah rute turun dari 486 menjadi 481. Perbandingan daftar rute mengabaikan lokasi baris kode dan memastikan seluruh nama, metode, URI, domain, aksi serta middleware sisanya sama.

Uji regresi MasterNavigationTest dengan SQLite dalam memori memastikan ketiga URL GET lama tetap mengarah ke opds.index untuk superadmin. POST ke /master-data/opd-sipat menghasilkan 405 karena URL masih menerima GET. Lima kombinasi metode dan URL tulis lainnya menghasilkan 404. Klien eksternal yang belum teridentifikasi tidak lagi menerima redirect. Penggunaan produksi belum diverifikasi.

## P2 · Penelusuran 37 rute setelah P0 dan P1

Pada commit `3ecc949`, 486 rute terdaftar. Dari 38 nama yang sebelumnya tidak ditemukan sebagai teks literal dalam app, resources dan tests, Pernyataan Batas sudah dihapus. Semua 37 sisanya cocok dengan nama yang diharapkan saat router Laravel menerima 60 kombinasi metode HTTP dan contoh URL. Uji `MasterNavigationTest::test_app_controller_routes_have_public_actions` lulus dengan SQLite dalam memori. Pencocokan ini tidak menjalankan aksi bisnis.

### Rekomendasi

- **5 rute tulis OPD dihapus pada P2A.** Tabel berikut merekam perilaku sebelum penghapusan.
- **4 alias GET.** Pertahankan sementara untuk tautan lama. URL CSV perlu keputusan kompatibilitas khusus karena memberikan XLSX.
- **14 rute UI dan 3 rute Laravel.** Pertahankan. URL dibentuk saat aplikasi berjalan atau oleh framework.
- **8 rute API, dokumentasi, monitoring dan operasional.** Pertahankan hingga konsumen dan kebutuhan operasional diketahui. Untuk sinkronisasi, periksa alur latar dan SSE secara terpisah.
- **3 fitur untuk ditinjau.** Unduh template Surat Penyerahan, edit mitra, dan cetak HTML SKPT memiliki implementasi. Tentukan apakah perlu menambahkan akses dari antarmuka atau memensiunkan fiturnya.

### Bukti dan batas pemeriksaan

Sampel agregat berasal dari 15 berkas access.log Nginx lokal bertanggal 18 Desember 2026 sampai 1 Januari 2027. Pemeriksaan mencocokkan metode dan pola URL tanpa parameter kueri, termasuk kemungkinan POST dengan penggantian metode pada formulir. Log tidak memastikan identitas aplikasi atau konsumen produksi. Hanya tiga pola di bawah yang memiliki respons 2xx pada sampel. Ketiadaan catatan tidak membuktikan rute tidak digunakan. Tidak ada endpoint sinkronisasi atau perubahan data yang dijalankan.

Rujukan tampilan relatif terhadap `resources/views` dengan akhiran `.blade.php`. Nomor setelah nama berkas menunjukkan baris. Rujukan framework relatif terhadap `vendor/laravel/framework/src/Illuminate`.

| Metode | URI | Nama | Kategori | Bukti |
|---|---|---|---|---|
| POST | ai/generate-summary | ai.generate-summary | Dokumentasi | AI_HANDOVER.md:773 mencantumkan API ringkasan. Widget tidak ditemukan memanggilnya. |
| GET/HEAD | api/health-check | api.health-check | Monitoring | HealthCheckController:14 dan ArchiveRoleBoundaryTest:117. Satu GET 2xx lokal. |
| GET/HEAD | api/public/stats | landing.api.stats | API | LandingPageController:134 dan ArchiveRoleBoundaryTest:116. Periksa konsumen statistik publik. |
| GET/HEAD | elabel/bpkb-staging/summary | elabel.bpkb.staging.summary | Dokumentasi | resources/features/bpkb-ocr-staging/requirements.md:30 menetapkan ringkasan OCR. |
| POST | elabel/bpkb-staging/{id}/apply | elabel.bpkb.staging.apply | UI | elabel/bpkb/index:1402 menerapkan hasil OCR. |
| POST | elabel/bpkb-staging/{id}/reject | elabel.bpkb.staging.reject | UI | elabel/bpkb/index:1466 dan 1711 menolak hasil OCR. |
| GET/HEAD | elabel/bpkb-staging/{id}/review | elabel.bpkb.staging.review | UI | elabel/bpkb/index:1273 membuka tinjauan. |
| POST | elabel/bpkb/{id}/trigger-scan | elabel.bpkb.trigger-scan | UI | elabel/bpkb/index:1537 memulai pemindaian. |
| GET/HEAD | elabel/surat-penyerahan/template | elabel.surat-penyerahan.template | Tinjau | ElabelSuratPenyerahanController:301 menghasilkan XLSX. Tidak ditemukan tombol unduh pada halaman surat. |
| PUT/PATCH | master-data/nama-aset/{nama_aset} | master.nama-aset.update | UI | master/nama_aset/index:406 menetapkan alamat formulir edit. |
| GET/HEAD | master-data/opd-mapping | master.opd-mapping.index | Alias | routes/erandis.php:30 mengarahkan ke opds.index dengan pesan. |
| POST | master-data/opd-mapping/refresh | master.opd-mapping.refresh | Dihapus P2A | routes/erandis.php:31 hanya mengarahkan ke opds.index. |
| DELETE | master-data/opd-mapping/{id} | master.opd-mapping.destroy | Dihapus P2A | routes/erandis.php:32 hanya mengarahkan ke opds.index. |
| POST | master-data/opd-sipat | opd-sipat.store | Dihapus P2A | MasterSipatOpdController::store hanya mengalihkan. |
| GET/HEAD | master-data/opd-sipat-list | master.opd-sipat.index | Alias | MasterSipatOpdController::index mengalihkan dengan pesan. |
| PUT/PATCH | master-data/opd-sipat/{opd_sipat} | opd-sipat.update | Dihapus P2A | MasterSipatOpdController::update hanya mengalihkan. |
| DELETE | master-data/opd-sipat/{opd_sipat} | opd-sipat.destroy | Dihapus P2A | MasterSipatOpdController::destroy hanya mengalihkan. |
| PUT | master-data/status-proses/kategori/{id} | status-proses.kategori.update | UI | master/status_proses/index:651 menyusun URL edit kategori. |
| PUT/PATCH | master-data/status-proses/{status_prose} | status-proses.update | UI | master/status_proses/index:619 menyusun URL edit status. |
| GET/HEAD | password/reset/{token} | password.reset | Laravel | Auth/Notifications/ResetPassword.php:96 membuat tautan email. |
| PUT | pemanfaatan/mitra/{mitra} | pemanfaatan.mitra.update | Tinjau | PemanfaatanMitraController:58 mendukung edit. Halaman pemanfaatan/mitra/index:72,94 menyediakan hapus dan tambah. Periksa kebutuhan tombol edit. |
| GET/HEAD | settings/backups/status | settings.backups.status | UI | settings/backups/index:407 memeriksa progres. Ada 218 GET 2xx lokal. |
| POST | settings/backups/sync-db | settings.backups.sync-db | Operasional | BackupController:415 menjalankan perintah latar. AuthAndBulkReconciliationRecordingTest:351 menguji pembatalan saat jurnal gagal. |
| GET/HEAD | settings/backups/sync-db-status | settings.backups.sync-db-status | Operasional | BackupController:254 membaca sync_db_progress yang ditulis RunSyncDbBg:53. |
| GET/HEAD | settings/backups/sync-db-stream | settings.backups.sync-db-stream | Operasional | BackupController:266 menjalankan sinkronisasi melalui SSE. Jangan panggil untuk sekadar memeriksa status. |
| GET/HEAD | sipat/laporan/export/csv | sipat.laporan.exportCsv | Alias | Sipat/LaporanController:94 meneruskan permintaan ke exportXlsx. Hasil berupa XLSX. |
| POST | sipat/surat/skpt | sipat.surat.storeSkpt | UI | sipat/surat/skpt:36 mengirim formulir pembuatan. |
| DELETE | sipat/surat/skpt/{skpt} | sipat.surat.deleteSkpt | UI | sipat/surat/skpt:307 mengirim formulir penghapusan. |
| GET/HEAD | sipat/surat/skpt/{skpt}/pdf | sipat.surat.pdfSkpt | UI | sipat/surat/skpt:305 dan 331 menautkan PDF. |
| GET/HEAD | sipat/surat/skpt/{skpt}/print | sipat.surat.printSkpt | Tinjau | Sipat/SuratController:95 merender skpt_print. Halaman SKPT menautkan PDF dan Word. Periksa kebutuhan cetak HTML. |
| GET/HEAD | sipat/surat/skpt/{skpt}/word | sipat.surat.exportWordSkpt | UI | sipat/surat/skpt:306 dan 334 menautkan Word. |
| GET/HEAD | storage/{path} | storage.local | Laravel | Filesystem/FilesystemServiceProvider.php:104 mendaftarkan URL disk lokal. |
| PUT | storage/{path} | storage.local.upload | Laravel | Filesystem/FilesystemServiceProvider.php:112 mendaftarkan unggahan disk lokal. |
| GET/HEAD | sub-opds/by-opd/{opdId} | sub-opds.by-opd | UI | vehicles/index:848 dan users/index:435 mengambil sub-OPD. Ada 3 GET 2xx lokal. |
| PUT/PATCH | sub-opds/{sub_opd} | sub-opds.update | UI | sub_opds/index:328 mengatur alamat formulir edit. |
| GET/HEAD | vehicles/export | vehicles.export | Dokumentasi | AI_HANDOVER.md:777 dan VehicleController:357 mendukung ekspor XLSX. Listener data-export-button tanpa elemen sasaran dihapus pada P4. |
| GET/HEAD | vehicles/rekon-ebmd | vehicles.rekon-ebmd.index | Alias | routes/web.php:69,78 berbagi aksi index. Sidebar:399 memakai rekon-ebmd.index. |
