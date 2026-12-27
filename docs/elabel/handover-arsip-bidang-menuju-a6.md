# Handover Pengembangan Manajemen Arsip Terpadu: Penutupan A0–A5 Menuju Paket A6

**[Rilis production 26 Desember 2026](audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

**Riwayat 24 Desember** — [Eksekusi A6.3 V3 dan transisi A7](audit/2026-12-24-eksekusi-a6.3-v3-menuju-a7.md) pada 24 Desember 2026.

**Tanggal catatan awal:** 23 Desember 2026
**Acuan Commit Sebelum A6.2 V2:** `1215edc` (branch `main`; A6.2 V2 lulus audit independen Codex, terintegrasi, dimigrasikan Batch `30`, dan aktif terbatas pada pilot Unit ID `1`)
**Kondisi pada 24 Desember 2026** — A0–A6.3 terpasang, 58 migrasi selesai, 0 tertunda, 78 tabel, batch terakhir 31. Pilot hanya Unit 1 (Bidang Aset). Berkas Kegiatan, Templat dan Stock Opname aktif. BACKLOG-01/02 telah terintegrasi. Commit `2550591` terverifikasi di main GitHub. Evaluasi AGY dilanjutkan pengembangan A7. UAT petugas dan kamera fisik belum dikonfirmasi.

---

## 1. Riwayat Implementasi A0–A5 & Hardening A5.1

1. **A0 — Inventarisasi & Pembuktian Backup (22 Des 2026):**
   - Perintah baca-saja `php artisan archive:inventory` (`DynamicArchiveInventory`), perluasan cakupan `config/backup.php` untuk `storage/app/private/dynamic` (aman `config:cache`), dan suite uji baseline/perlindungan katalog khusus.
2. **A1 — Sakelar Fitur & Restrukturisasi Navigasi (22 Des 2026):**
   - `config/archives.php` (`ARSIP_BIDANG_ENABLED=false` bawaan), `ArchiveFeatureFlag`, middleware `archive.feature`, ekstraksi `ArchiveTypeQuery`, dan pemisahan 8 kelompok menu di `ArchiveNavigation` (sidebar, horizontal topbar, mobile bottom-nav).
3. **A2 — Unit Pengelola, Peran `admin_arsip`, Audit & Isolasi Modul (22 Des 2026):**
   - Migrasi `2026_12_22_000001` (`archive_units`, `archive_unit_users`, `archive_events`), peran `UserRole::ADMIN_ARSIP`, middleware `RestrictAdminArsip` & `ResolveArchiveUnit`, `ArchiveUnitContext`, `ArchiveUnitService`, `ArchiveUnitPolicy`, Menu 29, proteksi hapus OPD, dan Dashboard terbatas unit.
4. **A3 — Versi Jenis Arsip, Form Builder, Lokasi Fisik & Pengaturan Penyimpanan (22 Des 2026):**
   - Migrasi `2026_12_22_000002` (`archive_type_versions`, `archive_rooms`, `archive_racks`, `archive_folders`, `archive_storage_settings`, serta kolom transisi pada `archive_types`, `archive_boxes`, `archive_items`), `ArchiveTypeVersionService`, `ArchiveStorageService`, `ArchiveTypePolicy`, dan Menu 08–13 serta 30–32.
5. **A4 — Registrasi 3 Bentuk, Berkas Privat Berversi & Hak Per Objek (22 Des 2026):**
   - Migrasi `2026_12_22_000003` (perluasan `archive_items` & `archive_attachments`, tabel `archive_item_grants`), `ArchiveFileService`, `ArchiveRegistrationService`, `ArchiveGrantService`, `ArchiveCatalogQuery`, `ArchiveItemPolicy`, serta Menu 01, 04, dan 24.
6. **A5 — Pemindahan, Peminjaman, Pengembalian, Arsip Keluar, Pemulihan & Riwayat (22 Des 2026):**
   - Migrasi `2026_12_22_000004` (`archive_movements`, `archive_exits`, perluasan `archive_loans`), `ArchiveMovementService`, `ArchiveLoanService`, `ArchiveExitService`, larangan hapus riwayat pinjaman, serta Menu 14–21 dan 28.
7. **Hardening A5.1 (A5.1-A s/d A5.1-D — 23 Des 2026, Lulus Audit Final V2):**
   - **A5.1-A:** `ArchiveSchemaReadiness` (request-scoped, 1 cek per tabel), prioritas middleware sebelum `SubstituteBindings`, `UtcDatetimeCast` (konsistensi UTC penyimpanan & WITA tampilan), aktivasi eksplisit `ArchiveUnitService::activateUnit()` ber-`lockForUpdate()`, kewajiban konteks `_archive_unit_id`/`X-Archive-Unit-Id`, dan perlindungan `OpdController::destroy()`/`truncate()`.
   - **A5.1-B:** `ArchiveLegacyGuard` (isolasi penuh jalur dinamis lama saat fitur ON/OFF), `DB::afterCommit()` + `safeDeleteUnreferencedFile()`, otorisasi dokumen sensitif per ability pada seluruh aksi/daftar/ringkasan, serta pemisahan hitungan pinjam fisik vs permintaan scan.
   - **A5.1-C:** Penyelarasan navigasi `admin_arsip` desktop/mobile tanpa membuka katalog khusus dan penyelesaian seluruh formulir UI web A3–A5 (termasuk pencabutan seluruh izin eksplisit dengan konfirmasi dan opsi bernilai `"0"`).
   - **A5.1-D:** Pemisahan `compatibility_mirrored_references` di inventarisasi, keterulangan tes backup dari kondisi bersih, uji `backup:run` + restore SQL aktual, dan regresi menyeluruh.

---

## 2. Hasil Audit Independen & Pengujian Terisolasi

Seluruh laporan audit independen Codex tersimpan kronologis di repositori:
- Audit awal A0–A5: [audit-arsip-bidang-a0-a5.md](audit-arsip-bidang-a0-a5.md)
- Audit A5.1-A: [2026-12-22-audit-a5.1-a.md](audit/2026-12-22-audit-a5.1-a.md)
- Audit awal A5.1 B–D: [2026-12-23-audit-final-a5.1-bcd.md](audit/2026-12-23-audit-final-a5.1-bcd.md)
- Audit ulang A5.1 B–D: [2026-12-23-audit-ulang-a5.1-bcd.md](audit/2026-12-23-audit-ulang-a5.1-bcd.md)
- Audit Final A5.1 V2 (**LULUS**): [2026-12-23-audit-final-a5.1-v2.md](audit/2026-12-23-audit-final-a5.1-v2.md) — MySQL 8.0.46 arsip & eLABEL **117/117** (1.478 asersi), cache aktif **24/24** (351 asersi), SQLite terfokus **85/85** (1.266 asersi), Chrome headless desktop `1366px` & mobile `390px` lulus, tidak ada regresi tambahan dibanding baseline sebelum A0.
- Audit Pasca-UAT Form Builder (**LULUS**): [2026-12-23-audit-pasca-uat-form-builder.md](audit/2026-12-23-audit-pasca-uat-form-builder.md) — SQLite terfokus **24/24** (335 asersi), cache aktif **24/24**, suite arsip + eLABEL **92/92** (1.342 asersi), Chrome headless `390px` & `1366px` lulus.
- Audit Final A6.1 V4 (**LULUS** & audit pasca-integrasi **LULUS**): [2026-12-23-audit-final-a6.1-v4.md](audit/2026-12-23-audit-final-a6.1-v4.md) — MySQL 8.0.46 arsip & eLABEL **138/138** (2.158 asersi), cache aktif **14/14** (604 asersi), SQLite tanpa/dengan cache **14/14** (604 asersi), uji 2 koneksi MySQL `[200, 409]`, Chrome headless `390px` & `1366px` lulus, paritas integrasi **33/33** berkas terverifikasi.
- Audit Final A6.1.1 V2 (**LULUS**, audit pascaintegrasi **12/12** identik, & UAT teknis terisolasi **LULUS**): [2026-12-23-audit-final-a6.1.1-v2.md](audit/2026-12-23-audit-final-a6.1.1-v2.md) — MySQL 8.0 arsip & eLABEL **143/143** (2.415 asersi), `ArchiveDossierTest` MySQL cache aktif & SQLite tanpa/dengan cache **19/19** (861 asersi), Chrome Codex **32** kombinasi, UAT teknis terisolasi **10/10** PASS + **7/7** simulasi JS race *(penerimaan operasional petugas di production belum dikonfirmasi)*.
- Audit Final A6.2 V2 (**LULUS**, terintegrasi **30/30** identik, dimigrasikan Batch **30**, & aktif terbatas pilot Unit ID `1`): [2026-12-23-audit-final-a6.2-v2.md](audit/2026-12-23-audit-final-a6.2-v2.md) — SQLite tanpa/dengan cache & MySQL tanpa/dengan cache **27/27** (1.036 asersi), regresi penuh MySQL `Archive|Elabel` **151/151** (2.590 asersi), Chrome Codex **12** kombinasi *(penerimaan operasional petugas di production belum dikonfirmasi)*.

---

## 3. Status Migrasi Production, Backup & Pilot Terbatas

- **Backup Resmi Pra-Migrasi:**
  - Lokasi: `storage/app/backups/SIPAT Terpadu/2026-12-23-09-55-34.zip` (`2.993.144.465` byte / `2,79 GB`, izin `600`, selesai `2026-12-23 10:01:01 +0800`).
  - SHA-256: `d58146c057ba87470c26b8406904bb7060de4e06f6c1dfe450ff79f0318d2256`.
  - Verifikasi restore terisolasi (MySQL 8.0.46 socket-only): integritas ZIP `OK`, dump SQL (`6,1 MB`) pulih utuh (`61` tabel), checksum berkas cocok 100% terhadap baseline (`1.727/1.728` BPKB sesuai baseline 1 `LEGACY_FOUND`, `399/420` Sertifikat sesuai baseline 21 tanpa PDF, `2/2` Surat Penyerahan).
- **Migrasi Database Production (`db_sipat_terpadu`):**
  - Keempat migrasi A2–A5 (`2026_12_22_000001`–`000004`, Batch `25–28`) dieksekusi berurutan dalam `2 menit 54 detik` tanpa error.
  - Total migrasi `Ran`: **`55`**. Total tabel: **`72`** (`61` lama + `11` tabel baru arsip), **`43` FK**, **`56` indeks** non-primary pada 16 tabel arsip.
  - Integritas data lama: **`10/10` tabel baseline** (`opds`, `users`, `elabel_bpkb`, `elabel_sertifikat_tanah`, `elabel_surat_penyerahan`, `archive_items`, `archive_attachments`, `archive_loans`, serta kolom asli `archive_types` & `archive_boxes`) **100% identik SHA-256** pra vs pasca migrasi.
- **Status Pilot Terbatas Production:**
  - `.env` production: `ARSIP_BIDANG_ENABLED=true`, `ARSIP_BIDANG_PILOT_UNITS=1`.
  - Unit aktif: **ID `1`** (`BPKAD-BIDANG-ASET` — `BIDANG ASET`, `opd_id=2327`, `active=1`, `activated_at=2026-12-23 02:33:59` UTC / `10:33:59 WITA`).
  - Unit di luar ID `1` tetap tertutup secara default hingga didaftarkan eksplisit.
- **Perbaikan Form Builder Pasca-UAT (termasuk di commit `a63d705`):**
  - Validasi `bail` + `string` + `Rule::unique('archive_types', 'kode')` global, normalisasi huruf besar khusus input string (mencegah 500 pada input array), penanganan `UniqueConstraintViolationException` khusus `archive_types.kode` (tanpa menutupi constraint lain), pemulihan penuh baris metadata gagal validasi (termasuk opsi `"0"`, urutan, status wajib, `data-next-index`, error per baris), pemisahan old input form buat vs publikasi versi (`_form_context`), tombol modal **Panduan Pengisian**, kotak info permanen non-`.alert`, dan judul tabel daftar jenis arsip.

---

## 4. Fitur Tersedia & UAT yang Masih Perlu Dilanjutkan

- **Fitur Tersedia (A0–A5):**
  - Persiapan & aktivasi eksplisit unit pengelola, penugasan anggota (`admin_arsip`), Form Builder berversi, Manajemen Ruangan/Rak/Box/Map/Label, Konfigurasi Penyimpanan, Registrasi 3 bentuk dokumen + metadata dinamis, Katalog & pratinjau/unduh/edit/versi PDF privat, Izin Dokumen Sensitif (termasuk pencabutan seluruh izin), Pemindahan Arsip, Permintaan Scan & Peminjaman Fisik, Pengembalian, Dokumen Keluar & Pemulihan, Filter Belum Digitalisasi, dan Riwayat Aktivitas.
- **UAT yang Masih Perlu Dilanjutkan (Belum Selesai Seluruhnya):**
  - [ ] Pembuatan struktur lokasi fisik (Ruangan → Rak → Box → Map) dan registrasi 3 bentuk dokumen (Fisik, Elektronik, Keduanya) pada unit pilot Bidang Aset.
  - [ ] Verifikasi detail dokumen: pratinjau/unduh PDF, edit metadata, unggah versi PDF v2, serta alur izin dokumen sensitif (pemberian dan pencabutan).
  - [ ] Uji operasional layanan: pemindahan antar-box, permintaan/persetujuan/pengembalian pinjaman, dokumen keluar & pemulihan, serta penelusuran Riwayat Aktivitas.
  - [ ] Pembuatan akun role `admin_arsip` untuk Bidang Aset, penugasan ke Unit ID `1`, dan verifikasi login + navigasi ringkas khusus petugas (desktop & mobile) tanpa akses ke katalog khusus.

---

## 5. Kendala Bawaan, Catatan Keamanan SSO & Batasan Production

- **Kendala Bawaan SQLite & Instalasi Database Kosong (sudah ada sebelum A0):**
  - Migrasi lama `2026_09_15_110000_unify_master_opd_tables` dan `2026_09_30_000001_create_master_nama_aset_table` memakai sintaks MySQL (`SET FOREIGN_KEY_CHECKS=0`, `SET SESSION sql_mode`) sehingga gagal saat migrasi SQLite dari nol.
  - Migrasi lama `2026_09_14_000001_create_aset_bangunan_table` mengalami galat FK `3780` (`opd_id`) pada instalasi MySQL kosong dari nol. Pengujian penuh SQLite memiliki 36 tes bermasalah identik dengan baseline sebelum A0 (bukan regresi Arsip Bidang).
- **Riwayat SSO (dihapus pada 26 Desember 2026):**
  - Audit independen V2 mencatat bahwa pada basis kode pra-V2, `app/Http/Middleware/SsoAuthenticate.php` baris 70 memuat kunci verifikasi langsung di kode (nilai tidak disalin ke dokumen). Pemindahan ke manajemen rahasia, rotasi token bersama penerbit SSO, dan pengujian SSO riil perlu dikoordinasikan terpisah dengan pemilik sistem SSO; tahap A0–A5 tidak mengubah implementasi SSO dan saat ini menggunakan login B-SIPAT biasa.
- **Batasan Perlindungan Modul Khusus & Production:**
  - Katalog khusus **BPKB, Sertifikat Tanah, dan Surat Penyerahan** serta modul **SIPAT, eRANDIS, dan Bangunan** wajib tetap utuh dan terpisah dari alur tulis Arsip Bidang.
  - Seluruh pengembangan dan pengujian A6 wajib dikerjakan pada salinan kerja, database, dan storage terisolasi; dilarang menyentuh source code, `.env`, database, storage, cache, backup, atau status pilot production tanpa izin eksplisit.

---

## 6. Rencana Tahap Berikutnya: Paket A6 (Dipecah Bertahap: A6.1, A6.2, A6.3)

Mengacu pada keputusan arsitektur terbaru Pemilik Sistem (23 Desember 2026):
- **Arsitektur Independen Arsip Bidang:** Modul Arsip Bidang merupakan modul independen dan universal untuk seluruh bidang. **Tidak ada** integrasi, referensi lintas katalog, kolom `special_source`/`special_id`, pencarian, maupun ketergantungan baru terhadap BPKB, Sertifikat Tanah, atau Surat Penyerahan. Seluruh dokumen Berkas Kegiatan bersumber eksklusif dari `archive_items`.
- **Paket A6.1 — Berkas Kegiatan Manual *(V4 Lulus Audit, Dimigrasikan & Aktif di Pilot Unit ID 1 — Commit `3b5280b`)*:**
  - Tab **Berkas Kegiatan** pada Menu 04 (`elabel.dynamic.catalog.index`) di balik sakelar independen `ARSIP_BIDANG_DOSSIER_ENABLED=true` (untuk pilot Unit ID `1`) dan kesiapan skema `archive.schema:dossier` (`archive_dossiers`, `archive_dossier_entries`, Batch `29`, `74` tabel, `56` migrasi `Ran`).
  - Pengelolaan persyaratan wajib/opsional, penautan/pelepasan dokumen `archive_items` tanpa menghapus sumber, pencegahan duplikasi, kewajiban `lock_version` ketat, progres kelengkapan terlindungi izin metadata, riwayat aktivitas tersaring (Menu 28 & detail), dan penutupan berkas terkunci. UAT teknis AGY & Codex lulus `14/14`.
  - Laporan audit final tersimpan di [2026-12-23-audit-final-a6.1-v4.md](audit/2026-12-23-audit-final-a6.1-v4.md).
- **Paket A6.1.1 — Penyempurnaan Pasca-UAT Berkas Kegiatan *(V2 Lulus Audit Independen, Pascaintegrasi 12/12, & UAT Teknis Terisolasi; Source Code Terintegrasi; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:**
  - Tanpa perubahan skema/migrasi; menerapkan **Standar Panduan Penggunaan Fitur Baru Manajemen Arsip Bidang** (panduan penggunaan, penjelasan proses, petunjuk langkah berikutnya kontekstual non-`.alert`, contoh pengisian pemerintahan, keadaan kosong informatif, aksesibilitas kontras Light/Dark Mode, serta kartu responsif mobile/tablet), UI Edit & Hapus Persyaratan Kosong (`remove_slot=1`), pesan netral `403` pada slot sensitif tersembunyi, pencegahan race pencarian (`searchSeq` + `AbortController`), konfirmasi penutupan 3 kondisi, badge status fisik berizin, riwayat Bahasa Indonesia informatif, serta perluasan `ArchiveDossierTest` menjadi `19` tes (`861` asersi).
  - **Backlog Minor UX (tanpa mengubah roadmap):** `UX-P3-01` (kontras tombol `Edit` di tema gelap), `UX-P3-02` (gulir horizontal internal tabel daftar & riwayat pada `768px`), dan `UX-P3-03` (petunjuk singkat klik `Cari` setelah kembali dari tab `Tambah Arsip`).
  - Laporan audit final tersimpan di [2026-12-23-audit-final-a6.1.1-v2.md](audit/2026-12-23-audit-final-a6.1.1-v2.md).
- **Riwayat perencanaan menuju A7:**
  - **A6.1.1:** Penyempurnaan pasca-UAT *(V2 lulus audit independen, pascaintegrasi, & audit dokumentasi final Codex; terintegrasi; konfirmasi UAT operasional petugas di production belum dikonfirmasi)*.
  - **A6.2 — Templat Berkas Kegiatan *(V2 Lulus Audit Independen Codex, Terintegrasi 30/30, Dimigrasikan Batch `30`, & Aktif Terbatas Pilot Unit ID `1`; Penerimaan Operasional Petugas Belum Dikonfirmasi)*:** Pengelolaan templat persyaratan per unit (`archive_dossier_templates`, `archive_dossier_template_items`, `76` tabel / `57` `Ran`, `ARSIP_BIDANG_DOSSIER_TEMPLATE_ENABLED=true` terbatas pilot Unit ID `1`), pilihan Buat Manual (ketat di server) vs Gunakan Templat + pratinjau persyaratan ber-`template_lock_version`, snapshot transaksional, `lock_version`, pemulihan penuh modal edit + batas 50 baris UI, isolasi unit, audit trail, dan panduan standar A6.1.1 ([laporan audit V2](audit/2026-12-23-audit-final-a6.2-v2.md)).
  - **BACKLOG-01 & BACKLOG-02 *(V2 Selesai, Lulus Audit Independen & Pascaintegrasi Codex, Terintegrasi `19/19` — Pengujian Printer Fisik Belum Dilakukan)*:** Cetak QR Label Box mandiri Arsip Bidang lokal ISO/IEC 18004 (`ArchiveQrCodeService` batas `<= 128 byte` UTF-8 & tanpa karakter kontrol, `ArchiveBoxPolicy`, `ArchiveBoxQuery` anti-ambigu global `409 Conflict` & graceful per baris legacy, cetak individual & batch A4 hemat tinta aman kode panjang 7–100 karakter terverifikasi Chrome PDF + `jsQR` `63/63` & `10/10`, tanpa melemahkan `ArchiveLegacyGuard`, tanpa migrasi baru & tanpa perubahan `.env`) serta privasi informasi box (`visible_items_count` terotorisasi `1→2→1`, tanpa jumlah/daftar dokumen di label fisik, pesan kapasitas penuh netral dengan validasi kapasitas fisik aktual tetap utuh, nol event audit saat cetak gagal; `ArchiveBoxLabelAndPrivacyTest` `8` tes / `166` asersi; regresi MySQL `159` tes / `2.756` asersi; [laporan audit V2](audit/2026-12-24-audit-final-backlog-01-02-v2.md)). Pengujian cetak pada printer fisik belum dilakukan.
  - **A6.3 — Stock Opname *(V3 aktif di pilot Unit 1, batch 31, rilis awal 24 Desember 2026)*:** Tab Stock Opname pada Menu 11 Manajemen Box (`elabel.dynamic.inventories.*`, sakelar independen `ARSIP_BIDANG_INVENTORY_ENABLED=true` (pilot Unit 1) & `archive.schema:inventory`, migrasi idempoten `archive_inventories` & `archive_inventory_lines`, `unique('active_box_id')` anti-sesi ganda, `lock_version`, pindai QR lokal + fallback manual/daftar box, snapshot fisik/hybrid tanpa digital/keluar, 6 status hasil + deteksi *live drift* + temuan salah lokasi tanpa ubah dokumen induk, proteksi `view_metadata`/grant/cakupan penuh tutup sesi/Menu 28, panduan standar A6.1.1, serta `ArchiveInventoryTest`).
  - **A7–A9:** Sesuai roadmap existing.
- **Pembagian Peran Kerja:**
  - **AGY:** Pelaksana implementasi, pengujian terisolasi, penyusunan patch, dan pembaruan dokumentasi.
  - **Codex:** Penyusun rancangan, pemeriksa kode, auditor independen, dan verifikator regresi/keamanan.
  - **Pemilik Sistem:** Pengambil keputusan persetujuan integrasi, migrasi production, dan perluasan pilot.

---

## 7. Referensi Dokumen Teknis Terkait

- [ATURAN_PENAMBAHAN_FITUR.md](../../ATURAN_PENAMBAHAN_FITUR.md)
- [AI_HANDOVER.md](../../AI_HANDOVER.md)
- [PROJECT_MASTER.md](../../PROJECT_MASTER.md)
- [rancangan-arsip-bidang.md](rancangan-arsip-bidang.md)
- [desain-teknis-arsip-bidang.md](desain-teknis-arsip-bidang.md)
- [eksekusi-arsip-bidang.md](eksekusi-arsip-bidang.md)
- [hardening-arsip-bidang-a5.1.md](hardening-arsip-bidang-a5.1.md)
- [audit-arsip-bidang-a0-a5.md](audit-arsip-bidang-a0-a5.md)
- [requirements.md](../../resources/features/arsip-bidang/requirements.md)
- Direktori laporan audit lanjutan: `docs/elabel/audit/`
