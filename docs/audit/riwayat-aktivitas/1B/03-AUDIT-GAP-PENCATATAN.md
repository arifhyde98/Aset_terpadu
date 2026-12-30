# 03 — AUDIT GAP PENCATATAN & RISIKO INTEGRITAS

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Sumber:** Sintesis analitis dari `02-MATRIKS-KELENGKAPAN-AKTIVITAS.md` dan temuan lintas sub-agen yang telah diverifikasi langsung pada kode sumber.

---

## 1. P0 — Celah Integritas & Kebocoran Log Aktif di Production

| ID | Temuan | Bukti Kode (`file:line`) | Dampak | Mitigasi Paket B1 (Zero Migration) |
|---|---|---|---|---|
| **GAP-P0-01** | **Endpoint penghapusan log eLABEL masih aktif (`180` hari sepihak)** | `routes/elabel.php:194`, `app/Http/Controllers/Elabel/ElabelDashboardController.php:26,167-189`, `resources/views/elabel/dashboard.blade.php:170-176` | Role `admin` (bukan hanya `superadmin`) dapat menghapus permanen `elabel_activity_logs` > 180 hari tanpa arsip dingin, tanpa pratinjau, tanpa persetujuan, bertentangan dengan penonaktifan `DELETE /activities/clear`. | Nonaktifkan menjadi HTTP `403` (selaras dengan `ActivityController::clear`), hilangkan tombol UI, catat percobaan ke jurnal administratif pada B2. |
| **GAP-P0-02** | **Kebocoran `audit_logs.*` mentah pada AJAX `/sipat/dashboard`** | `routes/web.php:56`, `app/Http/Controllers/Sipat/SipatDashboardController.php:30-32`, `app/Services/Sipat/SipatService.php:467-492` | `SipatService` memilih `audit_logs.*` (termasuk `old_data`, `new_data`, `ip_address`, `user_agent`) untuk `entity='users'`. Pengguna `opd`/`kpb` tanpa `opd_id`/`sub_opd_id` dan `admin` menerima **data global tanpa sanitasi**, di-cache 10 menit. | Hapus `old_data`/`new_data`/`ip_address`/`user_agent` dari select, kecualikan `entity='users'`, terapkan sanitasi `ActivityLogService`, dan perbaiki fail-closed tenant scoping. |
| **GAP-P0-03** | **Viewer legacy `/master-data/log-aktivitas` mem-bypass sanitasi 1A** | `routes/sipat.php:113-114`, `app/Http/Controllers/Admin/AuditLogsController.php:11-78`, `resources/views/master/logs/index.blade.php:84-85` | Terbuka untuk `admin`, tidak ada tautan sidebar namun rute aktif; mengembalikan `json_decode(old_data/new_data)` & `ip_address` mentah tanpa `Cache-Control: private, no-store`; pencarian `LIKE` mentah pada JSON memungkinkan *blind search oracle*; Blade mengarang `'Sistem / Admin'`. | Batasi ke `superadmin` dan arahkan ke `activities.index?module=sipat`, atau sanitasi penuh via `ActivityLogService`. |
| **GAP-P0-04** | **Truncate log eLABEL di perintah CLI tanpa guard production** | `app/Console/Commands/ImportElabelDataCommand.php:309` | Eksekusi tidak sengaja menjalankan `DB::table('elabel_activity_logs')->truncate()` tanpa memeriksa `APP_ENV` atau konfirmasi eksplisit. | Tambahkan guard larangan eksekusi pada `production` / butuh `--force-local-only`. |

---

## 2. P1 — 24 Kelompok Aktivitas Bisnis Tidak Tercatat (`MISSING`)

Pengelompokan berdasarkan dampak pengawasan aset daerah:

### Prioritas Tinggi (Kritis Pemeriksaan / Aset / Keamanan)
1. **Autentikasi (`Login`, `Failed`, `Logout`, `Lockout`)** — `LoginController.php:10-66`, 0 listener Auth (`app/Listeners/` tidak ada). Tidak ada jejak akses masuk maupun serangan *brute-force*.
2. **Truncate Kendaraan (`Vehicle::truncate()` & `EbmdVehicle::truncate()`)** — `VehicleController.php:275-292` (beserta `deleteDirectory('vehicles')`).
3. **Seluruh CRUD Kendaraan e-BMD (`EbmdVehicle`)** — `VehicleService.php:1031,1047,1082` (tidak ada Observer).
4. **Impor Massal Bangunan KIB C (AI Smart Import)** — `BangunanImportService.php:136-148` (`withoutEvents`, 0 log).
5. **Pinjam Pakai Kendaraan (`store`, `update`, `kembalikan`, `destroy`)** — `KendaraanPinjamPakaiController.php:125-280`.
6. **Surat SKPT (`storeSkpt`, `deleteSkpt`)** — `SuratController.php:85-89,279-294`.
7. **Dokumen Pendukung Pemanfaatan BMD (`storeDokumen`, `destroyDokumen`)** — `PemanfaatanController.php:368-420`.
8. **4 Artisan Command `sipat:*`** — `PopulateAsetTanahDesaCommand`, `PopulateAsetTanahKecamatanCommand`, `SyncLuasSertifikatCommand`, `SyncOpdSertifikatCommand` (raw `DB::update()`).

### Prioritas Menengah
9. **Pemanfaatan BMD:** Master Mitra CRUD (`PemanfaatanMitraController.php:46-77`), Tahapan Proses (`PemanfaatanController.php:301-363`), Catat Pembayaran (`PemanfaatanPembayaranController.php:100-128`), Hapus Draf Pembayaran (`:217-237`).
10. **Administrasi Sistem:** Permintaan Reset Password (`ForgotPasswordController.php:10-32`), Pengaturan Sistem CMS (`SettingController.php:43-78`), Pembuatan Backup Manual & Terjadwal (`BackupController.php:96-127`, `RunBackupBg.php`, `routes/console.php:13,16`), Pengaturan Laporan E-RANDIS (`ReportSettingController.php:64-209`).
11. **Master Data:** Jenis Kendaraan 5 aksi (`VehicleTypeController.php:63-182`), Status & Kategori Proses BPN 5/6 aksi (`StatusProsesController.php:73-171,204-303`), Nama Aset Tanah 4 aksi + mass-update (`MasterNamaAsetController.php:68-144`), Kop Surat & Master Wilayah/Pejabat/Pemohon/Judul 20 aksi (`KopSettingsController.php:80-112`, `MasterDataWilayahController.php:43-383`).
12. **eLABEL & Arsip Bidang:** OCR `triggerScan` & `ElabelBpkbScanWorker` (`:240-269`, `:31-106`), Unduh Scan BPKB ber-watermark (`ElabelLoanController.php:428-467`), Unduh Bukti Keputusan Retensi (`ArchiveRetentionController.php:297-313`), Silent Sync eLABEL → SIPAT `luas` (`ElabelSertifikatObserver.php:35-44`).

---

## 3. P1 — 9 Jalur Pencatatan Ganda (`DUPLICATE` / `N+1` Flood)

| # | Aksi | Pemicu 1 (Observer) | Pemicu 2 (Manual / Lain) | Dampak |
|---|---|---|---|---|
| 1 | `VehicleController::syncToReal` | `VehicleObserver::created` (`VehicleService.php:1120`) | `Activity::log` (`VehicleController.php:643`) | 2 log per sync |
| 2 | `VehicleController::sanitizeIdentifiers` | `N`× `VehicleObserver::updated` (`VehicleService.php:964`) | `Activity::log` (`VehicleController.php:306`) | `N+1` log pada `real` |
| 3 | `VehicleController::sanitizeSwappedIdentifiers` | `N`× `VehicleObserver::updated` (`VehicleService.php:999`) | `Activity::log` (`VehicleController.php:324`) | `N+1` log pada `real` |
| 4 | `VehicleController::resolveDuplicateVehicle` | `VehicleObserver::updated/deleted` (`VehicleService.php:554-567`) | `Activity::log` (`VehicleController.php:581`) | 2–3 log per merge (`real`) |
| 5 | `VehicleController::resolveDuplicateOpd` | `OpdObserver::deleted` (`VehicleService.php:622`) | `Activity::log` (`VehicleController.php:615`) | 2 log per merge OPD |
| 6 | `Vehicle3WayReconciliationService::initializeNibar` | `VehicleObserver::updated` (`:510`) | `Activity::create` (`:538-542`, kolom `'action'` dibuang!) | 2 log + data tidak valid |
| 7 | `AsetTanahController::resolveDuplicateOpdSipat` | `OpdObserver::deleted` (`AsetTanahService.php:877`, modul `erandis`) | `Activity::logSipat` (`AsetTanahController.php:799`, modul `sipat`) | 2 log terpecah 2 modul |
| 8 | `OpdController::merge` & `convertToSubOpd` | `M`× `OpdObserver::deleted` (`VehicleService.php:709,896`) | `Activity::log` (`:713,902`, ringkasan masuk `old_data`) | `M+1` log + salah kolom |
| 9 | `EbmdReconciliationController::adjustOpd/execute` | `VehicleObserver` / `BangunanObserver` (`:699,902,958`) | `IntegrationAuditLog::insert` (`:725,984`) + `Activity::log` (`:734,1000`, hardcoded `erandis`) | `N`+`N`+1 log & salah modul |

*Bandingkan dengan praktik baik:* `OpdController::truncate()` (`app/Http/Controllers/Erandis/OpdController.php:248-272`) sudah memakai `withoutEvents()` + 1 log batch.

---

## 4. P1 — Inkonsistensi Skema, Klasifikasi, & Bug Terkait

1. **Bug `UserObserver::deleting()` vs `elabel_activity_logs ON DELETE RESTRICT` (`app/Observers/UserObserver.php:73-88`, `UserController.php:143`):** Avatar dihapus dari disk `public` dan log `"Menghapus akun pengguna"` ditulis *sebelum* SQL menjalankan `DELETE FROM users`. Bila FK `ON DELETE RESTRICT` menolak penghapusan, avatar sudah musnah dan log palsu tetap tersimpan.
2. **Pemalsuan Atribusi `Auth::id() ?: 1` (15+ titik):** Ditemukan di `ElabelBpkbController.php:946`, `ElabelBoxController.php:359`, `ElabelSertifikatController.php:693`, `ElabelSertifikatBoxController.php:383`, `ElabelSuratPenyerahanController.php:410`, `ElabelSuratPenyerahanBoxController.php:63,103`, `ElabelLoanController.php:536`, `ElabelBpkbOcrStagingController.php:213`, `ElabelSmartBpkbExtractorController.php:302`, `DynamicArchiveService.php:284`, dan `Vehicle3WayReconciliationService` (`:84,111`). Bila terpanggil tanpa sesi, pelaku dipalsukan menjadi User ID `#1`.
3. **Salah Klasifikasi Modul akibat Default `Activity::log()` (`app/Models/Activity.php:25`):** `UserObserver`, `OpdObserver`, `SubOpdController`, `AiSettingController`, `BackupController`, `RunSyncDbBg`, dan `EbmdReconciliationController` seluruhnya jatuh ke tab `E-RANDIS`.
4. **Bangunan KIB C Terlempar ke `Lainnya` (`app/Services/ActivityLogService.php:37-44,321-355`):** `module_key='bangunan'` (`module_id=4`) belum memiliki tab khusus.
5. **Blind Spot `archive_events` & `integration_audit_logs`:** `ActivityLogService::ALLOWED_SOURCES` hanya membaca 3 tabel (`activities`, `audit_logs`, `elabel_activity_logs`), sehingga 17 kelompok aktivitas Arsip Bidang A0–A8 tidak terlihat di `/activities`.
6. **Ketidakcocokan `action`:** `BpkbArchiveService.php:196` (`'purge'`) dan `ElabelLoanController.php:314` (`'return'`) tidak dipetakan di `ActivityLogService::resolveExplicitAction()` (`:349-364`).
7. **Bug Kolom `'action'` di `Vehicle3WayReconciliationService.php:538-542`:** `Activity::$fillable` tidak memuat `'action'` dan kolom tersebut tidak ada di skema `activities`, sehingga nilainya dibuang diam-diam.
8. **Bug Nama Tabel di `AsetTanahService.php:343`:** Saat menghapus aset tanah, kode memeriksa tabel `pengamanan_aset`, padahal tabel aktualnya adalah `pengamanan_fisik` (`:468`).
9. **Feed Dashboard Tidak Tersanitasi (`HomeController.php:66,96-112`, `ElabelDashboardController.php:127-130`):** Tidak melalui `ActivityLogService::sanitizeInlineText()`, `admin` melihat aktivitas sistem global di `/home`, dan view mengarang `'Sistem'` untuk pelaku `null`.
10. **Penyimpanan Kredensial Pendukung:** `ai_openai_api_key` dan `ai_gemini_api_key` tersimpan plaintext di tabel `settings` (`AiSettingController.php:161,175`), dan `BackupController::syncDbStream()`/`restoreSql()` (`:211,249,396-403`) menggunakan argumen `-p<pass>` di CLI (berisiko terlihat pada `ps aux`) serta fallback hardcoded `'admin123'`. *(Tercatat sebagai temuan keamanan terkait backup/audit untuk tindak lanjut terpisah.)*
11. **Kontrol Akses `BangunanController::truncate` (`app/Http/Controllers/Bangunan/BangunanController.php:39,199-236`):** `destroy` dibatasi `superadmin,admin`, tetapi `truncate` terbuka bagi role `OPD`/`KPB` (dapat mengosongkan seluruh gedung instansinya sekaligus).
12. **Panjang `activities.description` (`VARCHAR(255)`):** Pada `strict=true` MySQL, deskripsi panjang berisiko menimbulkan error SQL bila tidak dipotong aman di layanan pencatat.
13. **PII pada Payload & Batas Sanitasi Teks:** `sanitizeInlineText()` hanya menyamarkan nilai berlabel (`key=val` / `Bearer` / `Basic`), bukan secret mentah tanpa label (`sk-...`, `AIza...`); kunci PII seperti `nik`, `npwp`, `npwp_nik` belum masuk daftar redaksi untuk skenario ekspor masa depan.
