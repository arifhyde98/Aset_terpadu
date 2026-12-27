# Panduan eksekusi Manajemen Arsip Terpadu

**[Rilis production 26 Desember 2026](audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

**UX Modal Arsip Bidang V4–V4.3 (`main`)** · [Laporan Implementasi UX V4–V4.3](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md). Lulus audit independen Codex V4.3 (`246/246` tes SQLite & MySQL 8, `18/18` klik modal Chrome, `6/6` tinjauan tanpa JS, 2 tes JS lulus, 0 migrasi baru). Lihat Ringkas, modal Tambah Lokasi, Pulihkan Arsip, aksi Detail (Layanan/Pindahkan/Keluarkan), serta Kelola Izin berproteksi `expires_at`, konflik dua tab, dan konfirmasi pencabutan server-side tanpa JS. Implementasi `7ed25d0` sudah masuk ke `origin/main`.

**Riwayat UX Arsip Bidang V3.2 (`dev/hydrogen-ux-arsip-bidang-v3`)** · [Rencana Navigasi V3](rencana-navigasi-arsip-bidang-v3.md) · [Laporan Implementasi V3 & Revisi V3.1/V3.2](audit/2026-12-26-implementasi-ux-arsip-bidang-v3.md). Selesai di worktree terisolasi `/tmp/sipat_ux_v3` (P0–P4 + revisi F01–F05 + revisi V3.2 F01-R1 & F05-R1, `241/241` tes SQLite `Archive|Elabel` / `4.405` asersi lulus, tes browser Chrome F01-R1 lulus, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

**Penyempurnaan UX P1–P6 & Finalisasi V2.2 (`dev/hydrogen-ux-arsip-bidang-v2`)** · [Rencana UX P1–P6](rencana-ux-arsip-bidang-hydrogen.md) · [Laporan V1](audit/2026-12-26-hasil-ux-arsip-bidang.md) · [Laporan Revisi V2/V2.1/V2.2](audit/2026-12-26-revisi-ux-arsip-bidang-v2.md). Selesai di worktree terisolasi `/tmp/sipat_ux_v2` (226/226 tes `Archive|Elabel` lulus dengan SQLite FK aktif, 0 migrasi baru). Versi ini sudah terintegrasi di `main`.

Satu paket dapat terdiri dari beberapa perubahan kecil. Aktivasi untuk data kantor memerlukan pengujian dan persetujuan pemilik.

- [Batas perubahan dan matriks regresi](rancangan-arsip-bidang.md)
- [Spesifikasi, alur dan 32 tujuan menu](../../resources/features/arsip-bidang/requirements.md)
- [Peta kode, ERD, migration dan transaksi](desain-teknis-arsip-bidang.md)
- [Laporan Audit Independen A0–A5](audit-arsip-bidang-a0-a5.md)
- [Rancangan Eksekusi Tahap A5.1 — Hardening A0–A5](hardening-arsip-bidang-a5.1.md) *(lulus audit independen Codex V2)*
- [Handover Penutupan A0–A5 Menuju A6](handover-arsip-bidang-menuju-a6.md) dan arsip laporan audit lanjutan di `docs/elabel/audit/`

## A0 · Inventaris dan pembuktian pemulihan

Pengembang dan pengelola server menyiapkan pembanding sebelum perubahan, tes regresi yang dapat diulang dan bukti pemulihan. Tidak ada perubahan pada data kantor.

- [x] Catat commit, perubahan lokal, versi PHP, database, panjang kolom role, disk, antrean, jadwal backup dan rute. Simpan bukti tanpa kredensial dan identitas dokumen di lokasi internal yang aksesnya dibatasi (`storage/app/private/reports/archive-a0-baseline-2026-12-22.json`).
- [ ] Siapkan salinan kerja tersendiri, database kosong untuk tes, salinan tersanitasi untuk simulasi peningkatan versi, penyimpanan terisolasi, cache array, antrean sync dan email lokal. Lepas integrasi eksternal. Pastikan konfigurasi efektif benar termasuk cache konfigurasi. Periksa phpunit.xml yang saat ini menunjuk MySQL e_randis_php_testing. Pastikan akun pengujian hanya dapat mengubah database uji. *(Sebagian selesai di SQLite terisolasi; database MySQL `e_randis_php_testing` belum tersedia/belum diberi hak akses untuk user DB saat ini, butuh grant DBA).*
- [x] Buat perintah baca-saja `php artisan archive:inventory` dengan keluaran jumlah per tabel, referensi hilang, referensi bersama, berkas tanpa referensi dan konflik lokal/publik. Batasi pemindaian ke lokasi arsip. Tambahkan tes data kosong, file contoh dan path ambigu. Jangan hapus satu berkas publik yang sudah ditemukan di workspace.
- [x] Tambahkan tes awal navigasi dan perlindungan sertifikat serta surat penyerahan. Jalankan tes BPKB yang sudah ada dan catat kegagalan awal. Bandingkan daftar rute berdasarkan nama, metode, URI dan middleware, termasuk 27 rute dinamis pada acuan awal.
- [x] Perbaiki cakupan di config/backup.php untuk direktori privat dinamis. Pastikan direktori ada pada penyiapan instalasi sebelum backup, termasuk saat konfigurasi di-cache. Uji instalasi tanpa arsip dan setelah unggahan pertama. Periksa isi arsip hasil backup penuh dan uji pemulihan terisolasi. Jangan menjalankan pembersihan backup produksi.
- [ ] Kriteria selesai mencakup hasil pemulihan database dan file utama, lampiran, serta tiga katalog khusus yang cocok. Semua perbedaan kondisi awal dicatat dan diputuskan sebelum perubahan berikutnya. *(Pemulihan terisolasi berbasis arsip uji telah dibuktikan oleh `ArchiveBackupAndRestoreProofTest`; uji pemulihan backup produksi MySQL di server/staging terpisah menunggu akses DB uji MySQL dari pengelola server).*

### Perintah awal

Dari akar proyek, periksa lingkungan tanpa menulis data aplikasi. Daftar rute berikut ditampilkan ke terminal.

```bash
git status --short
git rev-parse HEAD
php -v
composer --version
php artisan route:list --path=elabel -v
php artisan route:list --path=elabel/dynamic --json
```

Setelah lingkungan **khusus pengujian** siap, pasang dependensi pengembangan dari lockfile bila diperlukan. Jalankan perintah berikut di salinan uji tersebut. Jika PHPUnit belum terpasang atau migrasi awal proyek tidak lengkap, catat masalahnya, pulihkan skema uji yang disetujui, dan ulangi. Jangan beralih ke koneksi aplikasi aktif.

```bash
composer install --no-interaction --prefer-dist
composer check-platform-reqs
php artisan migrate:status --env=testing
php artisan migrate --pretend --env=testing
vendor/bin/phpunit --filter 'Elabel|Archive'
```

Periksa SQL dan koneksi efektif sebelum menjalankan migration yang ditinjau di database uji. Setelah perubahan setiap paket, jalankan ulang tes terarah dan seluruh suite. Perintah inventaris baru hanya tersedia setelah dikerjakan di A0.

```bash
php artisan migrate --env=testing
php artisan route:list --path=elabel -v
vendor/bin/phpunit --filter 'Elabel|Archive'
vendor/bin/phpunit
npm run build
git diff --check
```

## Urutan paket implementasi

Keterangan pemilik menyatakan fungsi kerja, bukan kebutuhan tim terpisah. Pengembang mengerjakan setiap paket, petugas Bidang Aset memeriksa alur dan pengelola server memeriksa pemulihan. Buat kelas tes di tests/Feature. Nama tes di bawah adalah target baru. Pastikan tes benar-benar ditemukan dan dijalankan.

| Paket dan prasyarat | Perubahan dan hasil minimum | Bukti lulus |
|---|---|---|
| A1 setelah A0 *(Selesai — 22 Des 2026)* | Tambah config/archives.php dengan ARSIP_BIDANG_ENABLED=false. Pisahkan menu per kelompok, fallback kategori dan pembatasan rute baru. Gunakan pembacaan config di kode. | `ArchiveNavigationTest` (5 tes) dan `ArchiveFeatureFlagTest` (5 tes) lulus di SQLite terisolasi (tiga navigasi, 0 & 2 jenis, menu aktif, kegagalan kategori + log, rute langsung saat fitur mati/aktif). |
| A2 setelah A1 *(Selesai — 22 Des 2026)* | Buat unit, penugasan, audit dan konteks izin. Tambah role, layar akun, menu 29, dashboard terbatas dan pembatas lintas modul. Jangan aktifkan akun nyata. | `ArchiveUnitAccessTest` (6 tes) dan `ArchiveRoleBoundaryTest` (5 tes) lulus di SQLite terisolasi (dua unit, akun tanpa unit, OPD, KPB, admin, superadmin, sesi setelah penugasan dicabut, SSO, cache hangat, proteksi hapus OPD, sanitasi audit). |
| A3 setelah A2 *(Selesai — 22 Des 2026)* | Versi jenis, Form Builder, struktur ruangan sampai map, konfigurasi, label. Lindungi FK dan integritas unit. Menu 08–13 dan 30–32. | `ArchiveSchemaUpgradeTest` (2 tes), `ArchiveTypeVersionTest` (3 tes), dan `ArchiveLocationTest` (2 tes) lulus di SQLite terisolasi (idempoten, v1 immutable saat v2 terbit, jenis/ruangan/rak terpakai tak dapat dihapus, isolasi lintas unit, batas unggahan sistem, 404 saat fitur mati). |
| A4 setelah A3 *(Selesai — 22 Des 2026)* | Registrasi, pencarian, hak per objek, file privat berversi, unduhan, filter belum digital. Menu 01, 04 dan 24. | `ArchiveRegistrationTest` (2 tes), `ArchiveFileVersionTest` (2 tes), dan `ArchiveGrantTest` (2 tes) lulus di SQLite terisolasi (3 bentuk dokumen, tolak invalid tanpa sisa file, v1 tetap editable setelah v2 + `lock_version` 409, unggahan gagal/rollback bersihkan hanya file baru, referensi lampiran silang 404, dokumen sensitif wajib grant termasuk Superadmin + tersembunyi di katalog & ekspor). |
| A5 setelah A4 *(Selesai di workspace — 22 Des 2026; uji 2 koneksi MySQL menunggu DB `e_randis_php_testing`)* | Perpindahan, peminjaman, pengembalian, keluar, pulih, audit dan riwayat. Menu 14–21 dan 28. | `ArchiveLoanConcurrencyTest`, `ArchiveMovementTest`, dan `ArchiveExitTest` lulus di SQLite terisolasi (persetujuan/pengembalian ganda 409, slot terakhir box, riwayat pinjaman anti-DELETE, pindah lintas unit/box penuh ditolak, keluar lepas slot & blokir pinjam, pemulihan cek box penuh & tolak pemulihan berulang 409, isolasi riwayat aktivitas per unit). |
| **A5.1 setelah audit A0–A5** *(Lulus Audit Final Codex V2, terintegrasi & migrasi production selesai — 23 Des 2026, commit `a63d705`)* | Hardening bertahap dalam 4 sub-paket: `A5.1-A` (kompatibilitas skema pra-A2/parsial, aktivasi eksplisit UTC/WITA, gerbang pilot & konteks wajib transaksi, optimasi skema request-scoped), `A5.1-B` (isolasi jalur dinamis lama, penghapusan file `DB::afterCommit` & cek referensi, otorisasi dokumen sensitif per ability & ringkasan terpisah), `A5.1-C` (navigasi `admin_arsip` desktop/seluler & penyelesaian seluruh UI web A3–A5), `A5.1-D` (pemisahan mirror kompatibilitas inventarisasi, keterulangan tes backup bersih, uji `backup:run` + restore SQL aktual & regresi), plus perbaikan Form Builder pasca-UAT. Lihat [rancangan A5.1](hardening-arsip-bidang-a5.1.md) dan [handover menuju A6](handover-arsip-bidang-menuju-a6.md). | Lulus audit Codex V2 (MySQL 117/117, cache 24/24, SQLite 85/85, Chrome desktop/mobile) dan audit pasca-UAT Form Builder (SQLite 92/92). Backup pra-migrasi terverifikasi restore, migrasi production 55/55 `Ran` (72 tabel, 10/10 baseline identik SHA-256), pilot terbatas aktif pada Unit ID `1` (UAT operasional masih dilanjutkan). |
| **A6.1 setelah A5.1** *(V4 Lulus Audit, Dimigrasikan & Aktif di Pilot Unit ID 1 — 23 Des 2026, commit `3b5280b`)* | Tab Berkas Kegiatan Manual pada Menu 04 (`elabel.dynamic.catalog.index`) di balik sakelar `ARSIP_BIDANG_DOSSIER_ENABLED` dan kesiapan skema `archive.schema:dossier`. Bersumber eksklusif dari `archive_items` milik unit aktif (independen penuh tanpa referensi lintas katalog khusus BPKB/Sertifikat/Surat Penyerahan). Lihat [audit final A6.1 V4](audit/2026-12-23-audit-final-a6.1-v4.md). | `ArchiveDossierTest` (14 tes / 604 asersi), migrasi production `74` tabel / `56` `Ran`, aktivasi pilot Unit ID `1`, dan UAT teknis AGY & Codex `14/14` lulus. |
| **A6.1.1 setelah UAT A6.1** *(V2 Lulus Audit Independen, Audit Pascaintegrasi 12/12, & UAT Teknis Terisolasi — 23 Des 2026; Source Code Terintegrasi; Penerimaan Operasional Petugas Belum Dikonfirmasi)* | Penyempurnaan pasca-UAT Berkas Kegiatan tanpa perubahan skema/migrasi: standar panduan penggunaan & modal `#modalDossierGuide`, 5 panduan langkah berikutnya non-`.alert`, UI Edit & Hapus Persyaratan Kosong (`remove_slot=1`), pesan netral `403`, pencegahan race pencarian (`searchSeq` + `AbortController`), konfirmasi penutupan 3 kondisi, badge status fisik berizin, riwayat Bahasa Indonesia informatif, serta kartu responsif mobile/tablet. Backlog minor UX (tanpa ubah roadmap): `UX-P3-01`, `UX-P3-02`, `UX-P3-03`. Lihat [audit final A6.1.1 V2](audit/2026-12-23-audit-final-a6.1.1-v2.md). | `ArchiveDossierTest` (`19` tes / `861` asersi pada SQLite & MySQL 8.0 tanpa/dengan cache), regresi penuh MySQL `Archive|Elabel` (`143` tes / `2.415` asersi), `32` kombinasi Chrome Codex, UAT teknis terisolasi (`10/10` PASS + `7/7` JS race), `npm run build`, dan `git diff --check`. *(Penerimaan operasional petugas di production belum dikonfirmasi.)* |
| **A6.2 setelah A6.1.1** *(V2 Lulus Audit Independen Codex, Terintegrasi, Dimigrasikan Batch `30`, & Aktif Terbatas Pilot Unit ID `1` — 23 Des 2026; Penerimaan Operasional Petugas Belum Dikonfirmasi)* | Templat Berkas Kegiatan per unit (`archive_dossier_templates`, `archive_dossier_template_items`, `76` tabel / `57` `Ran`) di balik sakelar independen `ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=true` (pilot Unit ID `1`) dan `archive.schema:dossier_template`. Pilihan Buat Manual (ditegakkan ketat di server) vs Gunakan Templat dengan pratinjau persyaratan & `template_lock_version`, snapshot transaksional ke `archive_dossier_entries` tanpa menyalin dokumen/lampiran/grant, `lock_version`, pemulihan penuh modal edit + batas 50 baris UI, isolasi unit, audit trail, dan panduan standar A6.1.1. Lihat [audit final A6.2 V2](audit/2026-12-23-audit-final-a6.2-v2.md). | `ArchiveDossierTemplateTest` + `ArchiveDossierTest` (`27` tes / `1.036` asersi) pada SQLite & MySQL 8.0 terisolasi (tanpa/dengan cache), regresi penuh MySQL `Archive|Elabel` (`151` tes / `2.590` asersi), `12` kombinasi Chrome Codex, paritas integrasi `30/30`, migrasi production Batch `30`, dan aktivasi pilot Unit ID `1`. *(Penerimaan operasional petugas belum dikonfirmasi.)* |
| **BACKLOG-01 & BACKLOG-02 setelah A6.2** *(V2 Selesai, Lulus Audit Independen & Pascaintegrasi Codex, Terintegrasi — 24 Des 2026; Pengujian Printer Fisik Belum Dilakukan)* | Cetak QR Label Box mandiri lokal ISO/IEC 18004 (individual & batch A4 hemat tinta aman untuk kode panjang hingga 100 karakter, `ArchiveQrCodeService` batas `<= 128 byte` UTF-8 & tanpa karakter kontrol, `ArchiveBoxPolicy`, `ArchiveBoxQuery` anti-ambigu global `409 Conflict` + penanganan graceful per baris legacy + proteksi transaksi simpan box, tanpa melemahkan `ArchiveLegacyGuard`, tanpa migrasi baru & tanpa perubahan `.env`) serta privasi informasi box (`visible_items_count` sesuai `viewMetadata` & grant, tanpa hitungan/daftar dokumen di label cetak, pesan kapasitas penuh netral dengan validasi kapasitas fisik aktual, nol audit event pada cetak gagal). Lihat [audit final BACKLOG-01/02 V2](audit/2026-12-24-audit-final-backlog-01-02-v2.md). | `ArchiveBoxLabelAndPrivacyTest` (`8` tes / `166` asersi) pada SQLite & MySQL 8.0 tanpa/dengan cache, Chrome PDF A4 + `jsQR` Codex (`63/63` & `10/10`), `45` asersi privasi Codex, regresi penuh MySQL `Archive|Elabel` (`159` tes / `2.756` asersi), paritas integrasi `19/19`, `php -l`, dan `git diff --check`. *(Pengujian printer fisik belum dilakukan.)* |
| **A6.3 setelah BACKLOG-01/02** *([V3 aktif di pilot Unit 1, batch 31](audit/2026-12-24-eksekusi-a6.3-v3-menuju-a7.md), rilis awal 24 Desember 2026)* | Stock Opname sebagai tab pada Menu 11 Manajemen Box (`elabel.dynamic.inventories.*`, sakelar independen `ARSIP_BIDANG_INVENTORY_ENABLED=true` (pilot Unit 1) & `archive.schema:inventory`, migrasi idempoten `archive_inventories` + `archive_inventory_lines`, `unique('active_box_id')` anti-sesi ganda serentak, `lock_version`, pindai QR lokal + fallback manual/daftar box, snapshot fisik/hybrid, 6 status hasil, deteksi *live drift*, penutupan berizin cakupan penuh, tanpa mengubah dokumen induk, panduan penggunaan standar A6.1.1). | `ArchiveInventoryTest` (`14` tes, SQLite 224 asersi dan MySQL 223 asersi) pada SQLite & MySQL 8.0 tanpa/dengan cache, uji dua koneksi MySQL serentak (mulai 201/409 dan tutup 200/409), regresi penuh MySQL Archive dan Elabel, `npm run build`, `php -l`, dan `git diff --check`. |
| A7 · Aktif di Unit 1 | Impor, unggah massal, ekspor, laporan, indikator dashboard dan antrean. Menu 02, 03 dan 25–27. | ArchiveBatchTest dan ArchiveReportTest. Uji ulang pekerjaan tanpa duplikasi, pembatalan izin di tengah proses, kesesuaian total dan cetak, pengujian beban. |
| A8 · Aktif di Unit 1 | Aturan retensi di Master Jenis Arsip dan tinjauan di Rekapitulasi Arsip. Tampilkan aktif, inaktif, ditahan, usulan dan keputusan. | ArchiveRetentionTest. Aturan kosong atau penahanan memblokir keputusan lanjutan. Tidak ada penghapusan otomatis. Gunakan data simulasi sampai kebijakan disahkan. |
| A9 · Selesai untuk Unit 1 | Uji teknis lulus. Pemilik menutup UAT pada 27 Desember 2026. | [Keputusan penutupan A9](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9). Perluasan ke unit lain memerlukan persetujuan tersendiri. |

Fitur lama 05–07 dan 22–23 diuji sejak A0 pada setiap paket. A0–A5 merupakan batas minimum uji coba satu unit dengan layanan dasar. A6–A8 boleh tetap nonaktif sampai siap. A9 merupakan syarat perluasan. Tampilkan hanya tautan yang dapat digunakan. Jangan menunda akses lama sampai semua paket selesai.

### Aturan aktivasi per unit

Gunakan `config/archives.php` untuk membaca sakelar dan daftar ID unit pilot. Daftar kosong menutup akses baru. Status fitur melekat pada unit pengelola, bukan pada OPD pemilik dokumen. Semua operasi dinamis lama dan baru melewati satu pemeriksaan cakupan. Tandai unit yang telah beralih dengan `activated_at`. Menonaktifkan sakelar tidak menghapus penanda tersebut. Tampilkan data baru hanya lewat pembaca yang memahami versi dan izin. Tolak akses objek yang sudah dialihkan dari jalur lama yang belum kompatibel.

Uji A0–A5 dengan U01–U07 dan U10 untuk fungsi yang sudah tersedia. Setelah A4 ulangi pemulihan dengan dua versi file. A6 menambah pemberkasan dan inventaris U08. A7 menambah U09 serta uji beban. A8 menyelesaikan U08. A9 mengulang seluruh skenario dengan dua unit.

## Skenario penerimaan yang dapat diulang

Siapkan unit contoh A dan B dalam satu OPD, satu admin per unit, satu admin tanpa penugasan, satu Admin Aset dengan penugasan A, satu Superadmin, OPD, dan KPB. Gunakan nomor serta berkas sintetis. Jalankan di browser desktop dan mobile serta tes server langsung.

| ID | Langkah | Hasil yang dicatat |
|---|---|---|
| U01 | Matikan sakelar, masuk sebagai Admin Aset, buka setiap pintasan lama dan catat jumlah serta file contoh. Ulangi dengan sakelar aktif. | Tautan lama tersedia dan data khusus sama. Kegagalan memuat kategori tidak mematikan halaman lain. |
| U02 | Buat Surat Tugas v1 di A, isi nomor ST-001, terbitkan v2 dengan tambahan field wajib. Buka dan edit ST-001, lalu daftar ST-002. | ST-001 tetap memakai v1. ST-002 memerlukan field baru. Nonaktifkan jenis dan periksa riwayatnya. |
| U03 | Daftarkan tiga bentuk dokumen. Coba elektronik tanpa file, fisik tanpa box, dan fisik dengan box B. | Tiga contoh sah berhasil. Tiga contoh salah ditolak tanpa sisa dokumen atau unggahan. |
| U04 | Masuk B, coba pencarian, daftar, detail, tautan file, QR, laporan, versi, ekspor dan riwayat A. Cabut penugasan A saat sesi masih terbuka. | Tidak ada metadata, file atau hitungan lintas unit. Tolak akses berikutnya dan catat peristiwa. |
| U05 | Dua petugas mencoba slot terakhir dan meminjam dokumen yang sama. Kembalikan, keluarkan, isi penuh box asal lalu pulihkan. | Tepat satu slot dan satu pinjaman. Riwayat tetap utuh. Pemulihan memerlukan lokasi valid. |
| U06 | Ganti file lalu simulasikan disk gagal dan transaksi gagal. Pulihkan backup terpisah setelah versi yang sah tersimpan. | File asli tetap terbaca, versi baru sah dapat dibuka, tidak ada referensi rusak atau kehilangan file khusus. |
| U07 | Jalankan hanya operasi dinamis, bandingkan ulang katalog BPKB, sertifikat dan surat penyerahan. Uji alur ketiganya secara terpisah. | Nol selisih akibat operasi dinamis. Semua alur lama tetap lulus. |
| U08 | Buat berkas kegiatan di Arsip Bidang, tambahkan persyaratan wajib & opsional, tautkan dokumen internal dan dokumen sensitif ber-grant `view_metadata`, lalu buka sebagai petugas tanpa grant dan setelah grant dicabut. Lakukan inventaris (A6.3) dan tinjau retensi (A8) tanpa dasar aturan. | Dokumen sensitif tanpa grant tidak bocor pada nama, hitungan, persentase, filter kelengkapan, maupun riwayat (Menu 28 & detail); penutupan ditolak bagi pengguna tanpa cakupan penuh; tidak ada integrasi lintas katalog khusus. Selisih inventaris tercatat. Tidak ada pemusnahan atau perpindahan otomatis. |
| U09 | Ulangi batch yang sama, periksa penanganan baris salah dan cocokkan hasil laporan. | Tidak ada duplikasi. Total tiap status dan unit bisa direkonsiliasi. |
| U10 | Matikan fitur ketika ada pinjaman aktif dan pekerjaan antrean. Buka akses lama dan aktifkan kembali. | Tidak ada penulisan latar belakang, hilangnya versi, akses role baru ke modul lain atau transaksi ganda. |

**Target uji awal yang diusulkan.** Gunakan 10.000 metadata sintetis untuk pilot dan 100.000 sebelum perluasan, 20 pengguna serentak selama 15 menit. Ukur p95 daftar dan pencarian terindeks dengan 25 baris per halaman, target masing-masing maksimal 2 detik di lingkungan setara tujuan. Catat ukuran file, laju unggah, ruang backup dan waktu pemulihan terpisah. Periksa rencana query dan pertumbuhan jumlah query saat ukuran halaman berubah. Target ini harus dikalibrasi terhadap server dan beban nyata. Hentikan perluasan bila ada data salah, akses lintas unit atau kehilangan file.

## Rilis, penghentian dan bukti

1. Sebelum rilis, simpan versi aplikasi, konfigurasi aman, daftar perubahan skema, snapshot database dan berkas yang konsisten, hasil restore serta hasil tes. Tinjau SQL, ruang disk, izin direktori, antrean dan waktu penguncian. Jangan menjalankan migration mundur yang membuang data.
2. Rilis skema tambahan dan kode kompatibel dengan fitur mati. Perbarui cache konfigurasi dan muat ulang worker sesuai prosedur server. Uji rute lama. Aktifkan hanya untuk unit pilot dengan daftar unit yang diizinkan server. Pengguna di luar pilot tidak boleh mengakses data baru lewat endpoint lama.
3. Jika ada kebocoran, data tak cocok, layanan lama gagal atau backup gagal, bekukan tulisan dan worker Arsip Bidang. Nonaktifkan sakelar, cabut sesi Admin Arsip dan pertahankan pembatasan rute. Untuk objek yang sudah memakai skema baru, blokir jalur tulis lama hingga aman. BPKB, sertifikat dan surat penyerahan tetap beroperasi.
4. Gunakan versi kompatibel terakhir. Jangan turunkan kode ke versi yang belum mengenali role baru. Pulihkan salinan terisolasi, rekonsiliasi transaksi setelah backup, lakukan pemulihan selektif bila perlu, ulangi U01–U10 yang relevan. Catat hasil sebelum mengaktifkan kembali.
5. Perbarui status paket dan rujukan arsitektur di AI_HANDOVER.md dan PROJECT_MASTER.md saat implementasi benar-benar selesai. Gunakan checklist berikut untuk setiap paket.

### Salinan catatan pelaksanaan per paket

- [ ] ID paket, commit pembanding, commit hasil, penanggung jawab dan lingkungan dicatat.
- [ ] Daftar perubahan skema dan rute ditinjau. Tidak ada perubahan tak terencana pada modul lama.
- [ ] Tes terkait, suite penuh dan build dicatat beserta jumlah lulus, gagal dan dilewati.
- [ ] Bukti uji browser, akses per role, audit dan keutuhan data dilampirkan tanpa data sensitif.
- [ ] Pemulihan dan penghentian diuji sesuai dampak paket. Catat batas pemulihan yang disetujui pengelola.
- [ ] Keputusan lanjut atau tahan, alasan, tanggal dan pemeriksa dicatat.
