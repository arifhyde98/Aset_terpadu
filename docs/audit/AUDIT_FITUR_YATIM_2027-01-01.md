# Audit kandidat pembersihan SIPAT Terpadu

1 Januari 2027 · commit `e32ad82d` · 487 rute pada konfigurasi lokal

## Hasil P0 dan P1

- **P0 selesai.** Registrasi publik dan verifikasi email tetap nonaktif di [konfigurasi autentikasi](../../routes/web.php#L51). Dua controller dan dua tampilan terkait telah dihapus. Pulihkan dari commit di atas jika fitur ini diaktifkan kembali.
- **P1 selesai.** Halaman kosong Pernyataan Batas, metode controller dan rutenya telah dihapus. URL lama mengembalikan 404. Kelas OllamaService tidak memiliki pemanggil di repositori dan sudah dihapus. [Jalur AI aktif](../../app/Services/UnifiedAiService.php#L17) tetap memakai OpenAiService dan GeminiAiService. Pemanggil eksternal belum diverifikasi.
- **Verifikasi lokal.** Dari 487 rute, hanya sipat.surat.pernyataanBatas yang hilang. Kompilasi Blade dan 13 uji unit lulus. Satu uji sementara dengan SQLite dalam memori memeriksa halaman login dan reset kata sandi, pengalihan tamu pada konfirmasi kata sandi dan SKPT, respons 404 untuk tiga URL nonaktif, serta inisialisasi dua controller AI. Uji ini tidak mengirim permintaan ke penyedia AI. Pengujian fitur lengkap dan pemeriksaan log produksi belum dilakukan.

## Sisa kandidat

1. **Kompatibilitas ekspor.** [exportCsv](../../app/Http/Controllers/Sipat/LaporanController.php#L94) langsung meneruskan ke exportXlsx. Periksa log akses untuk URL lama dan konsumen eksternal sebelum menghapus alias. Pertahankan ekspor XLSX.
2. **Dependensi frontend.** Tidak ditemukan impor @tailwindcss/vite di konfigurasi Vite maupun sumber frontend. Build berhasil setelah deklarasinya dikeluarkan dari package.json salinan, tetapi node_modules lama masih tersedia. Verifikasi dengan lockfile yang diperbarui dan instalasi bersih sebelum menggabungkan perubahan.
3. **Logo duplikat.** public/assets/logo.png dan public/images/logo.png memiliki SHA-256 identik. Keduanya dipakai, termasuk oleh label arsip dan laporan. Jika ingin disatukan, pindahkan referensi, periksa konfigurasi kop surat dan uji cetak terlebih dahulu.

## Penyaringan nama rute sebelum P0 dan P1

Ada 38 entri rute bernama yang nama lengkapnya tidak ditemukan sebagai teks literal dalam berkas PHP dan JS di app, resources, dan tests. Daftar ini untuk penelusuran lanjutan. URL langsung, nama dinamis, notifikasi Laravel, dan integrasi eksternal dapat memanggilnya. Contoh terkonfirmasi meliputi [SKPT](../../resources/views/sipat/surat/skpt.blade.php#L304) dan [pemindaian BPKB](../../resources/views/elabel/bpkb/index.blade.php#L1537). Pertahankan juga ActivityRetentionFoundationService yang diuji di ActivityRetentionFoundationTest, halaman errors, dan komponen Blade yang dipanggil melalui tag x-.

| Metode | URI | Nama |
|---|---|---|
| POST | ai/generate-summary | ai.generate-summary |
| GET/HEAD | api/health-check | api.health-check |
| GET/HEAD | api/public/stats | landing.api.stats |
| GET/HEAD | elabel/bpkb-staging/summary | elabel.bpkb.staging.summary |
| POST | elabel/bpkb-staging/{id}/apply | elabel.bpkb.staging.apply |
| POST | elabel/bpkb-staging/{id}/reject | elabel.bpkb.staging.reject |
| GET/HEAD | elabel/bpkb-staging/{id}/review | elabel.bpkb.staging.review |
| POST | elabel/bpkb/{id}/trigger-scan | elabel.bpkb.trigger-scan |
| GET/HEAD | elabel/surat-penyerahan/template | elabel.surat-penyerahan.template |
| PUT/PATCH | master-data/nama-aset/{nama_aset} | master.nama-aset.update |
| GET/HEAD | master-data/opd-mapping | master.opd-mapping.index |
| POST | master-data/opd-mapping/refresh | master.opd-mapping.refresh |
| DELETE | master-data/opd-mapping/{id} | master.opd-mapping.destroy |
| POST | master-data/opd-sipat | opd-sipat.store |
| GET/HEAD | master-data/opd-sipat-list | master.opd-sipat.index |
| PUT/PATCH | master-data/opd-sipat/{opd_sipat} | opd-sipat.update |
| DELETE | master-data/opd-sipat/{opd_sipat} | opd-sipat.destroy |
| PUT | master-data/status-proses/kategori/{id} | status-proses.kategori.update |
| PUT/PATCH | master-data/status-proses/{status_prose} | status-proses.update |
| GET/HEAD | password/reset/{token} | password.reset |
| PUT | pemanfaatan/mitra/{mitra} | pemanfaatan.mitra.update |
| GET/HEAD | settings/backups/status | settings.backups.status |
| POST | settings/backups/sync-db | settings.backups.sync-db |
| GET/HEAD | settings/backups/sync-db-status | settings.backups.sync-db-status |
| GET/HEAD | settings/backups/sync-db-stream | settings.backups.sync-db-stream |
| GET/HEAD | sipat/laporan/export/csv | sipat.laporan.exportCsv |
| GET/HEAD | sipat/surat/pernyataan-batas | sipat.surat.pernyataanBatas |
| POST | sipat/surat/skpt | sipat.surat.storeSkpt |
| DELETE | sipat/surat/skpt/{skpt} | sipat.surat.deleteSkpt |
| GET/HEAD | sipat/surat/skpt/{skpt}/pdf | sipat.surat.pdfSkpt |
| GET/HEAD | sipat/surat/skpt/{skpt}/print | sipat.surat.printSkpt |
| GET/HEAD | sipat/surat/skpt/{skpt}/word | sipat.surat.exportWordSkpt |
| GET/HEAD | storage/{path} | storage.local |
| PUT | storage/{path} | storage.local.upload |
| GET/HEAD | sub-opds/by-opd/{opdId} | sub-opds.by-opd |
| PUT/PATCH | sub-opds/{sub_opd} | sub-opds.update |
| GET/HEAD | vehicles/export | vehicles.export |
| GET/HEAD | vehicles/rekon-ebmd | vehicles.rekon-ebmd.index |
