# LAPORAN NEON — TAHAP 1B PAKET A

**Status Akhir:** `READY FOR DIRECTOR ARCHITECTURE REVIEW`  
**Tanggal:** 30 Desember 2026  
**Acuan:** SPK Tahap 1B Paket A (`docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md`, `resources/features/riwayat-aktivitas-1b/requirements.md`)

---

## A. Executive Summary

Audit baca-saja dan perancangan arsitektur Tahap 1B Paket A pada SIPAT Terpadu (HEAD `6729afc`) telah diselesaikan **tanpa mengubah kode aplikasi aktif maupun menyentuh database production**.

Temuan utama menunjukkan bahwa meskipun Tahap 1A (`55196df`) telah menstabilkan pembacaan `/activities` dan memblokir `DELETE /activities/clear`, **masih terdapat 4 celah P0 aktif di production** (penghapusan log eLABEL >180 hari yang masih terbuka untuk `admin`, kebocoran `audit_logs.*` mentah pada AJAX `/sipat/dashboard`, bypass sanitasi di `/master-data/log-aktivitas`, serta `truncate()` tanpa guard pada `ImportElabelDataCommand:309`), **24 kelompok aktivitas bisnis belum tercatat (`MISSING`)**, **9 jalur pencatatan ganda (`DUPLICATE`)**, **ketiadaan snapshot identitas historis pelaku**, serta **84% beban pencarian 100k (`3.769 ms` dari `4.492 ms`) berasal dari evaluasi ulang ~38× `JSON_EXTRACT` pada `audit_logs`**.

Rekomendasi utama adalah mengeksekusi **Paket B secara bertahap (B1 pengamanan P0 tanpa migrasi → B2 skema aditif `activity_event_projections`, `activity_admin_journals`, & 3 indeks berbukti → B3 standardisasi `ActivityRecordingService` → B4 pratinjau retensi tanpa penghapusan & benchmark MySQL 8 privat)**. Paket C (eksekusi hapus selektif) tetap terkunci menunggu kebijakan resmi dan mandat terpisah.

---

## B. Cakupan Pencatatan Aktual

| Modul | Total aktivitas teridentifikasi | Complete | Partial | Missing | Duplicate | Unverified |
|---|---:|---:|---:|---:|---:|---:|
| E-RANDIS | 15 | 0 | 5 | 4 | 6 | 0 |
| SIPAT | 19 | 0 | 15 | 3 | 1 | 0 |
| eLABEL (Legacy & Dynamic Legacy) | 25 | 7 | 16 | 2 | 0 | 0 |
| eLABEL — Arsip Bidang Dinamis (A0–A8, `archive_events`) | 18 | 0 | 17 | 1 | 0 | 0 |
| Pemanfaatan BMD | 14 | 6 | 3 | 5 | 0 | 0 |
| Administrasi Sistem & Master Data | 23 | 1 | 13 | 8 | 1 | 0 |
| Modul Tambahan (Bangunan KIB C & Rekon e-BMD Terpadu) | 6 | 0 | 4 | 1 | 1 | 0 |
| Sumber Historis Legacy (`audit_logs`) | 1 | 0 | 0 | 0 | 0 | 1 |
| **TOTAL** | **121** | **14** | **73** | **24** | **9** | **1** |

*(Ditambah `11` butir `NOT APPLICABLE` yang terdokumentasi terpisah di `02-MATRIKS-KELENGKAPAN-AKTIVITAS.md`.)*

---

## C. Temuan Prioritas

| ID | Severity | Temuan | Dampak | Rekomendasi |
|---|:---:|---|---|---|
| F-01 | **P0** | `POST /elabel/dashboard/cleanup-logs` (`routes/elabel.php:194`, `ElabelDashboardController.php:167-189`) masih aktif menghapus permanen log >180 hari (terbuka bagi `admin`) | Hilangnya bukti audit eLABEL tanpa arsip/persetujuan | Nonaktifkan ke HTTP `403` + hapus tombol UI di Paket B1 |
| F-02 | **P0** | AJAX `GET /sipat/dashboard` (`SipatService.php:467-492`) mengembalikan `audit_logs.*` mentah termasuk `entity='users'`, tanpa fail-closed bila `opd_id`/`sub_opd_id` null | Kebocoran data mentah & lintas tenant | Hapus kolom payload/IP/UA, kecualikan `users`, sanitasi, fail-closed di B1 |
| F-03 | **P0** | `/master-data/log-aktivitas` (`AuditLogsController.php:11-78`) bypass sanitasi 1A & terbuka bagi `admin` | Kebocoran JSON mentah & *blind search oracle* | Batasi ke `superadmin` + redirect/sanitasi di B1 |
| F-04 | **P0** | `ImportElabelDataCommand.php:309` menjalankan `truncate()` log eLABEL tanpa guard production | Risiko kehilangan seluruh log eLABEL | Tambah guard environment di B1 |
| F-05 | **P1** | 24 kelompok aktivitas `MISSING` (Auth login/logout/failed, `Vehicle::truncate`, `EbmdVehicle`, `KendaraanPinjamPakai`, `BangunanImport`, SKPT, `Pemanfaatan` dokumen/pembayaran/tahapan, `SettingController`, `BackupController::create`, 4 command `sipat:*`, 5 Master Data) | Titik buta pemeriksaan & keamanan | Tutup bertahap via `ActivityRecordingService` & Auth listeners di B3 |
| F-06 | **P1** | 9 jalur `DUPLICATE` + bug `'action'` non-fillable (`Vehicle3WayReconciliationService.php:538-542`) + `pengamanan_aset` (`AsetTanahService.php:343`) | Banjir `N+1` log & data tidak akurat | Terapkan `ActivityBatchContext`/`withoutEvents()` & perbaiki bug di B3 |
| F-07 | **P1** | `UserObserver::deleting()` (`:73-88`) hapus avatar & tulis log sebelum FK `ON DELETE RESTRICT` menolak hapus user; 15+ fallback `Auth::id() ?: 1` | Avatar musnah, log palsu, & atribusi palsu ke Superadmin #1 | Pindah ke `deleted()`/`afterCommit()` & hapus `?: 1` di B1 |
| F-08 | **P1** | Pencarian 100k `4.492,52 ms` (84% = `audit_logs` ~38× `JSON_EXTRACT`) | Melebihi target `1.500 ms` sebesar 3× | Tabel proyeksi `activity_event_projections` + pencarian hibrida di B2/B4 |
| F-09 | **P1** | Ketiadaan snapshot identitas historis, `users` tanpa `is_active`, `users.opd_id ON DELETE CASCADE`, tidak ada timezone koneksi MySQL | Perubahan profil mengubah sejarah; risiko selisih 8 jam `TIMESTAMP` vs `DATETIME` | Snapshot 1B.1 di B2, evaluasi `is_active`, kunci timezone koneksi |
| F-10 | **P1** | `routes/web.php:115` tanpa constraint; `routes/console.php` tanpa worker `default` | Konflik rute `/activities/retention/*`; job `default` akan macet | Tambah `whereIn`/`whereNumber` & jangan pakai antrean `default` tanpa worker |

---

## D. Rekomendasi Arsitektur

1. **Identitas Historis & Pencarian (Alternatif B Terpadu):** Gunakan 1 tabel pendamping aditif `activity_event_projections` (kunci unik `(source_table, source_id)`, tanpa FK `CASCADE`/`SET NULL` ke `users`, menyimpan snapshot pelaku 1B.1 + teks pencarian tersanitasi 1B.4 + `FULLTEXT`). Zero DDL pada 3 tabel lama dan tanpa *backfill* identitas palsu.
2. **Jurnal Administratif:** Tabel terpisah `activity_admin_journals` dengan mekanisme *append-only* tingkat aplikasi (`LogicException`), trigger DB `BEFORE UPDATE`/`BEFORE DELETE`, dan *hash chain* SHA-256 (*tamper-evident*, **bukan immutable mutlak** terhadap `root`/DBA/restore SQL).
3. **Standardisasi Logging (tanpa Spatie Activitylog):** Pisahkan `ActivityLogService` (baca-saja) dari `ActivityRecordingService` (tulis satu pintu), `ActivitySanitizer` bersama, `HasAuditableDiff`, Auth event listeners, `ActivityBatchContext`, `DB::afterCommit()`, dan kanal fallback `audit_fallback`.
4. **Retensi & Pratinjau:** Default pertahankan seluruh data; tanpa endpoint hapus di Paket B; pisahkan tegas Backup vs Retensi; terapkan 7 kode pengecualian terurut + rekonsiliasi 100% per sumber + fondasi *Maker-Checker* dan *legal hold*.

---

## E. Rekomendasi Perubahan Database

| Tabel | Perubahan yang Diusulkan | Risiko | Alasan | Rollback |
|---|---|---|---|---|
| `activities` | Tambah indeks `(created_at, id)` dan `(module_key, module_id, created_at, id)` | Rendah–Sedang (DDL `INPLACE, LOCK=NONE`) | Hilangkan `filesort` Top-20 (`14,79 ms`) & `type=ALL` count (`68,16 ms`) | `DROP INDEX` |
| `audit_logs` | Tambah indeks `(created_at, id)` | Rendah (tabel legacy read-only) | Hilangkan `filesort` Top-20 (`13,95 ms`) & dukung cutoff retensi | `DROP INDEX` |
| `elabel_activity_logs` | **Tidak ada perubahan** (indeks skip) | Nihil | Sudah `0,40 ms` (`created_at` InnoDB sudah menyertakan PK `id`) | — |
| `activity_event_projections` | **Tabel baru aditif** (snapshot pelaku + proyeksi pencarian tersanitasi + `FULLTEXT`) | Sangat Rendah | Menjawab 1B.1 & 1B.4 (`4.492 ms → < 150 ms`) tanpa DDL tabel lama | Aman diabaikan/drop jika belum dipakai |
| `activity_admin_journals` | **Tabel baru aditif** + trigger `BEFORE UPDATE`/`DELETE` | Sangat Rendah | Jurnal tata kelola terpisah & *tamper-evident* (1B.2) | Arsipkan dulu sebelum tindakan apa pun |
| `activity_retention_*` (4 tabel) | **Tabel baru aditif**: `policies`, `holds`, `requests`, `candidates` | Sangat Rendah | Fondasi kebijakan, penahanan, *Maker-Checker*, & manifest beku (1B.3) | Aman diabaikan/drop sebelum Paket C |

---

## F. Rekomendasi Performa

- Pertahankan Two-Phase Top-K (`49,72 ms` @ 10k, `124,07 ms` @ 100k) dan buat predikat `buildActivitiesModuleKeySql()` *sargable*.
- **Tolak Generated Column** pada `audit_logs` (`ERROR 3106` MySQL 8 melarang `FULLTEXT`, tidak dapat meniru sanitizer PHP, beda perilaku MariaDB).
- Terapkan **pencarian hibrida** pada `activity_event_projections`: `FULLTEXT` untuk kata ≥ 3 huruf bebas tanda baca kode, fallback `LIKE` kompak tersanitasi untuk NIBAR, nomor polisi (`DN 1234 AB`), nomor SK, dan kata pendek.
- Estimasi total ukuran indeks baru ~`5,8 MB` / 100k dan tabel proyeksi ~`40–60 MB` / 100k. Target `< 300 ms` @ 10k dan `< 1.500 ms` @ 100k wajib dibuktikan di benchmark MySQL 8 privat Paket B4.

---

## G. Dampak Production

- **Paket A:** Nol dampak (hanya menambahkan berkas `.md` di `docs/audit/riwayat-aktivitas/1B/`).
- **Paket B1:** Nol migrasi, langsung menutup 4 celah P0 dan bug `UserObserver::deleting()`.
- **Paket B2:** Seluruh DDL bersifat aditif & kompatibel mundur terhadap kode lama; diuji lebih dulu di MySQL 8 privat dan dieksekusi pasca-backup terverifikasi.
- **Paket B3–B4:** Tidak mengganggu transaksi bisnis berkat `DB::afterCommit()` dan kanal `audit_fallback`; tetap tanpa endpoint penghapusan fisik.

---

## H. Roadmap Implementasi

1. **Paket B1** — Pengamanan & penutupan celah P0 (0 migrasi).
2. **Paket B2** — Skema aditif, 3 indeks berbukti, trigger jurnal, & `audit_fallback`.
3. **Paket B3** — Standardisasi `ActivityRecordingService`, Auth listeners, tutup 24 gap `MISSING` (3 gelombang), & hapus 9 jalur `DUPLICATE`.
4. **Paket B4** — UI/API pratinjau retensi tanpa penghapusan (`B01–B09`) & benchmark MySQL 8 privat.
5. **Paket C** *(terkunci)* — Uji penghapusan selektif sintetis (`C01–C06`) & uji pemulihan backup terisolasi.
6. **Paket D** *(Pemilik Sistem)* — Keputusan operasional akhir (mode pratinjau atau retensi aktif).

---

## I. Keputusan yang Dibutuhkan dari Direktur

1. Persetujuan segera eksekusi **Paket B1** untuk menutup `cleanup-logs` eLABEL, kebocoran AJAX `/sipat/dashboard`, dan `/master-data/log-aktivitas`.
2. Persetujuan penggabungan tabel pendamping menjadi **1 tabel `activity_event_projections`** (1B.1 + 1B.4).
3. Persetujuan tab baru **`Bangunan KIB C`** & **`Sistem & Master`**, serta keputusan tampilan read-only **`archive_events`** di `/activities`.
4. Keputusan nasib **`/master-data/log-aktivitas`** (redirect khusus `superadmin` vs sanitasi terpisah).
5. Izin pemeriksaan metadata DB production secara *read-only* (jumlah baris, ukuran, kolasi, `@@time_zone`, `@@sql_mode`) sebelum Paket B2.
6. Keputusan Pemilik Sistem terkait masa retensi resmi, *Maker-Checker*, lokasi arsip dingin, `users.is_active`, dan tindak lanjut keamanan `settings` AI key / `BackupController`.

---

## J. Pernyataan Akhir

- Kode production diubah: **TIDAK**
- Database production disentuh: **TIDAK**
- Migrasi dilakukan: **TIDAK**
- Commit dilakukan: **TIDAK**
- Push dilakukan: **TIDAK**
- Dokumentasi selesai: **YA**

---

## Daftar 11 Dokumen Bukti (`docs/audit/riwayat-aktivitas/1B/`)

1. `01-BASELINE-DAN-DEPENDENSI.md`
2. `02-MATRIKS-KELENGKAPAN-AKTIVITAS.md`
3. `03-AUDIT-GAP-PENCATATAN.md`
4. `04-ARSITEKTUR-IDENTITAS-HISTORIS.md`
5. `05-RANCANGAN-JURNAL-ADMINISTRATIF.md`
6. `06-RANCANGAN-RETENSI-DAN-PREVIEW.md`
7. `07-ANALISIS-PERFORMA-DATABASE.md`
8. `08-RANCANGAN-STANDARDISASI-LOGGING.md`
9. `09-ANALISIS-DAMPAK-PRODUCTION.md`
10. `10-REKOMENDASI-IMPLEMENTASI.md`
11. `11-HANDOVER-TO-DIRECTOR.md`

## Checklist Quality Gate (Section 10 SPK)

- [x] Seluruh jalur pencatatan utama telah diinventarisasi.
- [x] Matriks kelengkapan aktivitas tersedia (`121` aktivitas aktif + `11` N/A).
- [x] Setiap temuan memiliki bukti file dan nomor baris.
- [x] Alternatif arsitektur telah dibandingkan (3 alternatif 1B.1, 3 opsi 1B.4, `FULLTEXT`).
- [x] Risiko production telah dianalisis.
- [x] Rancangan perubahan database tersedia lengkap dengan alasan dan rollback.
- [x] Prioritas implementasi telah ditentukan (`B1 → B2 → B3 → B4 → C → D`).
- [x] Tidak ada perubahan kode aktif maupun database production.

**Status akhir:** `READY FOR DIRECTOR ARCHITECTURE REVIEW`
