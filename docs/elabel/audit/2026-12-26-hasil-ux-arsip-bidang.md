# Laporan Hasil Eksekusi UX Arsip Bidang (P1–P6) · 26 Desember 2026

**Cabang kandidat:** `dev/hydrogen-ux-arsip-bidang`
**Commit acuan awal (`main`):** `1d3066f` (kode rilis production `016c496`)
**Commit dasar rencana:** `b2f3059`
**Commit implementasi terakhir (sebelum laporan):** `d7af008`
**Lingkungan uji:** Staging lokal terisolasi — PHP 8.3.33, SQLite terisolasi (`/tmp/sipat_ux_testing.sqlite`, `DB_FOREIGN_KEYS=false`, tanpa menyentuh database production), `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync` (dan `database` khusus simulasi worker `arsip-exports` pada P5a), `MAIL_MAILER=array`, penyimpanan privat palsu (`Storage::fake('local')`), Vite 6.4.2.
**Perubahan skema/migrasi:** 0 migrasi baru.
**Status SSO:** Tetap dihapus (`SsoAuthenticate` tidak ada di `bootstrap/` maupun `routes/`).

---

## Ringkasan Matriks Paket P1–P6

| Paket dan temuan | Commit dan berkas utama | Langkah, harapan dan hasil aktual | Tes, asersi dan bukti | Status dan sisa risiko |
|---|---|---|---|---|
| **P1 · Validasi, navigasi & persetujuan** (UX-02, UX-03, UX-04, UX-08, UX-11, UX-12) | `000a2ba` · `catalog/create.blade.php`, `operations/services.blade.php`, `operations/movements.blade.php`, `ArchiveOperationsController.php`, `ArchiveNavigation.php`, `layouts/app.blade.php`, `layouts/partials/alerts.blade.php`, + pembersihan flash alert duplikat di 15 view `elabel/dynamic/*` | Aturan 3 bentuk dokumen (`fisik`/`elektronik`/`keduanya`), sinkronisasi box→map, konfirmasi ganti jenis saat metadata terisi, `beforeunload`, pembatasan auto-dismiss 5 detik hanya untuk `session('success')` Arsip Bidang, modal keputusan tunggal `#modalLoanDecision` dengan validasi `catatan_admin` maks 1.000 karakter, penanganan 409 web ramah, serta tepat 1 menu aktif per filter layanan termasuk `Riwayat Layanan`. | `ArchiveRegistrationTest`, `ArchiveWebWorkflowTest`, `ArchiveNavigationTest`, `ArchiveLoanConcurrencyTest`: **17/17 lulus (234 asersi)**; regresi penuh pasca-P1: **216/216 lulus (3.632 asersi)**; `npm run build` lulus. | **Lulus (uji server & build)** · Uji interaktif browser nyata pada Classic/Horizontal & tema terang/gelap menunggu sesi UAT browser petugas. |
| **P2 · Kartu mobile** (UX-01) | `62ca8fe` · `resources/css/pages/_arsip-bidang.scss`, `resources/css/app.scss`, `catalog/index.blade.php`, `operations/movements.blade.php`, `operations/services.blade.php`, `operations/returns.blade.php`, `operations/exits.blade.php`, `forms/index.blade.php` | Kartu responsif scoped `.arsip-bidang-scope` dengan target sentuh 44px (`.arsip-touch-btn`), pemecahan kata panjang (`.arsip-break-anywhere`), tanpa mengubah `_tables.scss` global, dan **nol duplikasi ID/form/modal** (`#publishVersion-*`, `#previewType-*`, `#modalLoanDecision`). | `ArchiveWebWorkflowTest`: **7/7 lulus (129 asersi)**; `npm run build` lulus (1.68s); `git diff --check` bersih. | **Lulus (uji server & build)** · Uji visual lintas viewport 360/390/768/1366px di browser nyata menunggu sesi UAT browser. |
| **P3 · Pencarian, konteks & lokasi** (UX-05, UX-07, UX-10) | `f1571cc` · `ArchiveCatalogQuery.php`, `ArchiveCatalogController.php`, `ArchiveOperationsController.php`, `routes/elabel.php`, `RestrictAdminArsip.php`, `resources/js/arsip-remote-select.js`, `resources/js/app.js`, `catalog/index.blade.php`, `catalog/show.blade.php`, `operations/services.blade.php`, `operations/movements.blade.php`, `uploads/index.blade.php` | Endpoint `GET elabel/dynamic/catalog/search` berpaginasi (filter izin/unit/siklus/bentuk **sebelum** paginasi), Tom Select remote 300ms debounce + `AbortController` + guard `unit_id`, panel Asal→Tujuan & kapasitas terlihat pada pemindahan, tautan balik whitelist `#catalog-item-{id}` dari detail ke katalog, serta pintasan `Ajukan Layanan` & `Pindahkan` berizin tanpa mutasi. | `ArchiveBatchTest`, `ArchiveMovementTest`, `ArchiveGrantTest`, `ArchiveUnitAccessTest`: **25/25 lulus (257 asersi)** (termasuk uji 105 dokumen untuk menemukan register di luar 100 pertama); `npm run build` lulus (1.71s). | **Lulus (uji server & build)** · Uji latensi ketik cepat di browser nyata menunggu sesi UAT browser. |
| **P4 · Dashboard operasional** (UX-06) | `62c361c` · `ArchiveSummaryQuery.php`, `ArchiveOperationsController.php`, `operations/services.blade.php`, `dashboard-unit.blade.php` | Predikat bersama `applyMissingDigitalScope` antara Dashboard dan Katalog (`digital=missing`), filter `overdue=1` WITA konsisten antara kartu dan daftar `services.index`, kartu pekerjaan dapat diklik langsung ke daftar tujuan, pencarian cepat katalog, dan aksi cepat patuh sakelar fitur. | `ArchiveReportTest`, `ArchivePilotUnitGateTest`, `ArchiveOperationalTimeTest`, `ArchiveRoleBoundaryTest`: **15/15 lulus (249 asersi)** (termasuk kasus `file_scan_pdf` terisi tanpa `primaryVersions` dan batas pergantian hari WITA). | **Lulus (uji server)** · Siap untuk verifikasi visual UAT. |
| **P5a · Ekspor & unggah** (UX-09) | `518eb00` · `imports/show.blade.php`, `uploads/index.blade.php` | Polling `GET batches.show` (`Accept: application/json`) khusus ekspor setiap 5 detik tanpa tumpang tindih, jeda saat tab tersembunyi, berhenti otomatis setelah 2 menit dengan tombol manual `Periksa kembali`, reload 1x saat status akhir, pembedaan selesai/gagal/parsial/kedaluwarsa; unggah massal memisahkan fase kirim (`lengthComputable`) vs proses server, deteksi konflik register klien, dan mempertahankan `idempotency_key`. | `ArchiveBatchTest`: **16/16 lulus (170 asersi)** termasuk simulasi worker database antrean `arsip-exports` hingga `completed` dan skenario `expired`. | **Lulus (uji server & antrean)** · Uji interaktif pemutusan jaringan browser menunggu sesi UAT. |
| **P5b · Pratinjau privat** (commit terpisah) | `85d6b5e` · `routes/elabel.php`, `RestrictAdminArsip.php`, `ArchiveItemPolicy.php`, `ArchiveCatalogController.php`, `catalog/show.blade.php` | Rute privat `GET elabel/dynamic/items/{item}/versions/{version}/preview` mewajibkan ketiga izin (`viewMetadata`, `readFile`, `download`), header `inline` + `private, no-store, no-cache`, MIME terbatas PDF/JPG/PNG, pencatatan audit `file_version_previewed`, dan pembersihan modal `#modalArchivePreview` saat ditutup. | `ArchiveBatchTest`, `ArchiveFileVersionTest`, `ArchiveSensitiveOperationsTest`, `ArchivePostCommitFileSafetyTest`: **23/23 lulus (297 asersi)** (uji izin lengkap, izin parsial ditolak 403, lintas dokumen 404, lintas unit 403, pencabutan izin 403, file hilang 404). | **Lulus (uji server)** · Pratinjau untuk pengguna `read_file` saja sengaja ditunda sesuai batas konservatif kebijakan pemilik. |
| **P6 · Bahasa, aksesibilitas & panduan** (UX-13, UX-14) | `d7af008` · `resources/css/pages/_arsip-bidang.scss`, `catalog/index.blade.php`, `catalog/show.blade.php`, `reports/items.blade.php`, `reports/storage.blade.php`, `reports/loans.blade.php`, `retentions/rules.blade.php`, `retentions/reviews.blade.php` | Konsistensi istilah (`Nomor Register`, `Pinjam Fisik`, `Permintaan Scan Digital`, `Menunggu Persetujuan`, `Disetujui`, `Ditolak`, `Dikembalikan`), seluruh label terhubung ke kontrol via `for`/`id` unik (termasuk metadata dinamis, filter laporan, dan modal retensi), serta gaya `:focus-visible` kontras tinggi di `.arsip-bidang-scope`. | `ArchiveWebWorkflowTest`: **8/8 lulus (149 asersi)**; `npm run build` lulus (1.80s). | **Lulus (uji server & build)** · Uji pembaca layar (*screen reader*) belum dilakukan di lingkungan CLI/sandbox. |

---

## Perubahan Rute Terkendali

Total rute `elabel/dynamic` bertambah dari **131** menjadi **133** (2 rute baru yang disengaja, keduanya terdaftar di `routes/elabel.php` di bawah middleware `auth`, `archive.feature`, `archive.schema:operational`, `role:superadmin,admin,admin_arsip`, `archive.unit:required` serta whitelist `RestrictAdminArsip::ALLOWED_ARCHIVE_ROUTES`):

1. `GET elabel/dynamic/catalog/search` (`elabel.dynamic.catalog.search`) — Pencarian server berpaginasi P3.
2. `GET elabel/dynamic/items/{item}/versions/{version}/preview` (`elabel.dynamic.items.versions.preview`) — Pratinjau berkas privat tiga izin P5b.

Tidak ada perubahan rute pada katalog khusus (BPKB, Sertifikat Tanah, Surat Penyerahan) maupun modul SIPAT, E-RANDIS, dan Bangunan.

---

## Hasil Regresi Akhir & Build

| Pemeriksaan | Hasil |
|---|---|
| `vendor/bin/phpunit --filter 'Archive\|Elabel'` (SQLite terisolasi tanpa cache) | **222 tes lulus, 3.742 asersi, 0 gagal, 0 error** |
| `npm run build` (Vite 6.4.2) | **Lulus** (1.80s, bundle `app-DgQ9j-zO.css` & `app-CwqGAowC.js`) |
| `php -l` seluruh file PHP diubah | **Lulus** (0 syntax error) |
| `git diff --check` | **Bersih** (0 whitespace/conflict issue) |
| Migrasi database baru | **0** (tidak ada perubahan skema database) |
| Status SSO | **Tetap terhapus** |

---

## Batas Pengujian, Sisa Risiko & UAT A9

1. **UAT A9 tetap terbuka** sampai petugas Unit 1 mencoba alur nyata (registrasi, pencarian, peminjaman, pengembalian, pemindahan, Stock Opname, unggah massal, ekspor, dan pratinjau) di browser desktop (1366px) & mobile (360/390/768px) pada tema Classic/Horizontal dan terang/gelap.
2. **MySQL 8 terisolasi dengan cache (`config:cache`, `route:cache`, `view:cache`)** perlu dijalankan pada server staging MySQL tersendiri oleh pengelola sebelum persetujuan merge ke `main` (di lingkungan sandbox ini pengujian otomatis dijalankan pada SQLite terisolasi penuh agar tidak menyentuh `db_sipat_terpadu`).
3. **Pengujian perangkat fisik** (kamera pindai QR, printer label fisik, pembaca layar) belum dilakukan di lingkungan sandbox.
4. **Langkah pemulihan/rollback sebelum integrasi:** Setiap paket berada pada commit terpisah di `dev/hydrogen-ux-arsip-bidang` tanpa perubahan skema DB, sehingga paket tertentu (mis. `85d6b5e` untuk P5b) dapat ditarik kembali secara bersih dengan `git revert` bila diperlukan sebelum merge ke `main`.
