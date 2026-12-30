# 10 — REKOMENDASI IMPLEMENTASI & ROADMAP

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Status:** Usulan roadmap untuk persetujuan Direktur Proyek (**implementasi Paket B belum diizinkan**).

---

## 1. Roadmap Bertahap (Paket B → C → D)

| Fase | Nama | Cakupan Teknis Utama | Migrasi? | Syarat Masuk | Bukti Kelulusan |
|---|---|---|:---:|---|---|
| **B1** | **Pengamanan & Tutup Celah P0** | • Nonaktifkan `POST /elabel/dashboard/cleanup-logs` (`403` + hapus tombol UI)<br>• Tutup/redirect/sanitasi `AuditLogsController` (`/master-data/log-aktivitas`)<br>• Sanitasi & perbaiki fail-closed `SipatService::recentLogs` (AJAX `/sipat/dashboard`) + `HomeController` + `ElabelDashboardController::index`<br>• Perbaiki `UserObserver::deleting()` → `deleted()`/`afterCommit()`<br>• Tambah production guard di `ImportElabelDataCommand:309`<br>• Hapus fallback `Auth::id() ?: 1`<br>• Tambah constraint `routes/web.php:115` (`whereIn`/`whereNumber`)<br>• Perbaiki `CheckRole` untuk `expectsJson()` → `403` JSON | **TIDAK** | Persetujuan Direktur | Tes RBAC & sanitasi HTTP lulus di SQLite & MySQL privat; tidak ada jalur hapus log aktif |
| **B2** | **Skema Aditif & Indeks Berbukti** | • Indeks `activities(created_at, id)`, `activities(module_key, module_id, created_at, id)`, `audit_logs(created_at, id)` *(skip `elabel_activity_logs`)*<br>• Tabel `activity_event_projections` (identitas historis 1B.1 + teks pencarian tersanitasi 1B.4 + `FULLTEXT`)<br>• Tabel `activity_admin_journals` (append-only + trigger + hash chain)<br>• Tabel fondasi retensi: `activity_retention_policies`, `activity_retention_holds`, `activity_retention_requests`, `activity_retention_candidates`<br>• Kanal log `audit_fallback` (`config/logging.php`) | **YA** *(aditif)* | Tinjauan DDL & audit ukuran/collation DB production baca-saja | Uji migrasi idempoten, trigger append-only, uji kode lama terhadap skema baru (`B07`, `B08`) |
| **B3** | **Standardisasi Logging & Tutup Gap P0/P1** | • Bangun `ActivitySanitizer`, `ActivityRecordingService`, `ActivityBatchContext`, `HasAuditableDiff`<br>• Pasang Auth Event Listeners (`Login`, `Logout`, `Failed`, `Lockout`, `PasswordReset`)<br>• Tutup gap `MISSING` prioritas tinggi (`Vehicle::truncate`, `EbmdVehicle`, `KendaraanPinjamPakai`, `BangunanImport`, SKPT, `Pemanfaatan` dokumen/tahapan/pembayaran, `SettingController`, `BackupController::create`, 4 command `sipat:*`, `ElabelSertifikatObserver`, dll.)<br>• Hapus 9 jalur `DUPLICATE` & perbaiki bug `Vehicle3WayReconciliationService` (`'action'`) + `AsetTanahService:343` (`pengamanan_fisik`)<br>• Tambah tab `Bangunan KIB C` & `Sistem & Master` + mapping action (`purge`, `return`, dll.)<br>• Evaluasi integrasi read-only `archive_events` & perbaiki `buildActivitiesModuleKeySql()` agar sargable | **TIDAK** | B2 lulus | Tes regresi per modul (`B06`), tidak ada duplikasi, snapshot identitas tetap utuh saat profil diubah |
| **B4** | **Pratinjau Retensi & Benchmark MySQL 8** | • UI & endpoint `GET /activities/retention`, `POST /activities/retention/preview`, `GET /activities/retention/requests/{id}` (tanpa endpoint hapus)<br>• Implementasi 7 kode pengecualian & rekonsiliasi `Diperiksa = Kandidat + Dilindungi + Tidak Memenuhi Syarat`<br>• Integrasi pencarian hibrida (`FULLTEXT` + fallback `LIKE`) pada `activity_event_projections`<br>• Benchmark ulang MySQL 8 privat terisolasi (`IsolatedDatabaseGuard`) | **TIDAK** | B2 & B3 lulus | `B01–B09` lulus; target pencarian `< 300 ms` @ 10k & `< 1.500 ms` @ 100k terverifikasi |
| **C** | **Uji Penghapusan Selektif (Data Sintetis)** | *(Terkunci — butuh mandat terpisah)* Cold-archive NDJSON/CSV + SHA-256, Maker-Checker, validasi ulang `content_hash`, transaksi atomik terbatas, uji pemulihan selektif | Opsional | Kebijakan resmi & mandat khusus | `C01–C06` lulus 100% pada data sintetis |
| **D** | **Keputusan Operasional Pemilik Sistem** | Penetapan mode akhir: tetap **Pratinjau Tanpa Hapus** atau aktifkan retensi selektif terbatas dengan bukti pemulihan lengkap | Tidak | Audit independen C | Keputusan tertulis Pemilik Sistem |

---

## 2. Prioritas Penutupan Gap (Urutan Eksekusi B3)

1. **Gelombang 1 (Kritis):** Auth (`Login`/`Logout`/`Failed`/`Lockout`/`PasswordReset`), `VehicleController::truncate`, CRUD `EbmdVehicle`, `KendaraanPinjamPakai`, `BangunanImportService`, `SuratController` SKPT, `PemanfaatanController` dokumen, `BackupController::create`, `SettingController`.
2. **Gelombang 2 (Tinggi):** 4 Artisan command `sipat:*`, `Pemanfaatan` Mitra/Tahapan/Pembayaran (`store`/`destroy`/`verify` `old_data`), `ElabelBpkbOcrStagingController::reject` cabang non-hapus PDF, `triggerScan`, `ElabelLoanController::download`, `ArchiveRetentionController::downloadEvidence`, `ElabelSertifikatObserver`, `BangunanController::truncate` RBAC check.
3. **Gelombang 3 (Menengah):** Master Data (`VehicleType`, `StatusProses` 5/6, `MasterNamaAset`, `KopSettings`, `MasterDataWilayah` 19 aksi, `ReportSetting`), perbaikan 9 jalur `DUPLICATE`, penyempurnaan `old_data`/`new_data` parsial eLABEL legacy & `archive_events` (`metadata`, `grants`, `batch_export_requested`).

---

## 3. Keputusan yang Dibutuhkan dari Direktur Proyek & Pemilik Sistem

1. **Persetujuan Segera Paket B1:** Izinkan penonaktifan `POST /elabel/dashboard/cleanup-logs` (`403`), penutupan/sanitasi `/master-data/log-aktivitas`, dan penutupan kebocoran `audit_logs.*` pada AJAX `/sipat/dashboard`.
2. **Keputusan Arsitektur Tabel Pendamping (1B.1 + 1B.4):** Setujui penggabungan ke **1 tabel `activity_event_projections`** (rekomendasi) atau pisah menjadi 2 tabel (`activity_actor_snapshots` + `activity_search_index`).
3. **Cakupan Modul UI `/activities`:** Setujui penambahan tab **`Bangunan KIB C`** dan **`Sistem & Master`**, serta apakah **`archive_events`** (Arsip Bidang) ditampilkan read-only di `/activities` khusus Superadmin atau tetap terpisah dengan tautan silang.
4. **Nasib `/master-data/log-aktivitas`:** Pilih antara (a) redirect ke `/activities?module=sipat` khusus `superadmin` (rekomendasi) atau (b) pertahankan halaman terpisah dengan sanitasi penuh `ActivityLogService`.
5. **Pemeriksaan Metadata DB Production (Read-Only):** Izinkan pemeriksaan satu kali tanpa modifikasi untuk mengetahui jumlah baris, ukuran tabel (MB), kolasi tabel, `@@time_zone`, dan `@@sql_mode` sebelum menyusun jadwal DDL Paket B2.
6. **Keputusan Kebijakan Retensi (Pemilik Sistem, untuk Paket C/D):** Masa simpan resmi per modul/jenis aktivitas beserta dasar hukum, penunjukan peran Pemohon vs Penyetuju (*Maker-Checker*), lokasi penyimpanan arsip dingin *offsite*, dan kebijakan penonaktifan akun (`users.is_active`).
7. **Temuan Keamanan Pendukung di Luar Modul Log:** Tindak lanjut terpisah untuk `ai_openai_api_key`/`ai_gemini_api_key` plaintext di `settings` dan penggunaan `-p<pass>` + fallback `'admin123'` di `BackupController`.
