# 02 — MATRIKS KELENGKAPAN AKTIVITAS (WBS 1B.0)

**Tahap:** 1B Paket A — Audit Kelengkapan Pencatatan Aktivitas  
**Tanggal:** 30 Desember 2026  
**Jenis Bukti:** Pemeriksaan statis kode sumber aktual (kecuali 1 baris `UNVERIFIED` terkait data historis `audit_logs` production yang tidak diakses).

---

## 1. Rubrik Penilaian Status

| Status | Definisi Operasional |
|---|---|
| `COMPLETE` | Tercatat di sumber yang terbaca `/activities` (`activities` / `elabel_activity_logs`), memuat pelaku (`user_id`), payload `before`/`after` sesuai jenis aksi, ID objek dapat dilacak, dan tidak ganda. *(Snapshot identitas historis lintas perubahan profil merupakan peningkatan 1B.1 global yang dibahas di `04-ARSITEKTUR-IDENTITAS-HISTORIS.md`.)* |
| `PARTIAL` | Tercatat, namun kehilangan elemen penting (`old_data`/`new_data`, ID objek, salah klasifikasi modul, hanya menulis ke `archive_events` yang belum terbaca `/activities`, atau memiliki celah kontrol/integritas). |
| `MISSING` | Mutasi data bisnis terjadi tanpa penulisan log aktivitas sama sekali. |
| `DUPLICATE` | Satu aksi bisnis memicu >= 2 baris log (misalnya Observer + `Activity::log` manual atau loop `N+1`). |
| `NOT APPLICABLE` | Fitur tidak tersedia pada kode aktual atau endpoint murni baca-saja (*read-only*). |
| `UNVERIFIED` | Tidak dapat dibuktikan hanya dari inspeksi statis kode (membutuhkan pemeriksaan runtime DB production). |

---

## 2. Rekapitulasi Cakupan per Modul

| Modul | Total Aktivitas Teridentifikasi | Complete | Partial | Missing | Duplicate | Unverified | N/A *(di luar total aktif)* |
|---|---:|---:|---:|---:|---:|---:|---:|
| E-RANDIS | 15 | 0 | 5 | 4 | 6 | 0 | 2 |
| SIPAT | 19 | 0 | 15 | 3 | 1 | 0 | 2 |
| eLABEL (Legacy & Dynamic Legacy) | 25 | 7 | 16 | 2 | 0 | 0 | 1 |
| eLABEL — Arsip Bidang Dinamis (A0–A8, `archive_events`) | 18 | 0 | 17 | 1 | 0 | 0 | 0 |
| Pemanfaatan BMD | 14 | 6 | 3 | 5 | 0 | 0 | 0 |
| Administrasi Sistem & Master Data | 23 | 1 | 13 | 8 | 1 | 0 | 4 |
| Modul Tambahan (Bangunan KIB C & Rekon e-BMD Terpadu) | 6 | 0 | 4 | 1 | 1 | 0 | 2 |
| Sumber Historis Legacy (`audit_logs`) | 1 | 0 | 0 | 0 | 0 | 1 | 0 |
| **TOTAL** | **121** | **14** | **73** | **24** | **9** | **1** | **11** |

*Cek rekonsiliasi:* `14 + 73 + 24 + 9 + 1 = 121` aktivitas aktif (`11` item `NOT APPLICABLE` tetap didokumentasikan pada matriks agar seluruh butir WBS terjawab).

---

## 3. Matriks Kelengkapan Aktivitas

### 3.1 E-RANDIS (`15` aktif + `2` N/A)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| E-RANDIS | Tambah kendaraan Real | `routes/erandis.php:26`, `VehicleController.php:129-139`, `VehicleObserver.php:41-51` | Ya (`Activity::log`) | `user_id` | Tidak (`null`) | Ya (full array) | `new_data.id` | `PARTIAL` | Sedang: `type='success'`, tanpa `subject_id` | Standarisasi `action='create'` & proyeksi `subject_id` |
| E-RANDIS | Ubah kendaraan Real (NIBAR, Mutasi OPD, Status/Kondisi) | `VehicleController.php:244-256`, `VehicleObserver.php:59-83` | Ya (`Activity::log`) | `user_id` | Ya (changed cols) | Ya (changed cols) | Teks nopol saja (`id` hilang di diff) | `PARTIAL` | Sedang: sulit dilacak bila nopol diubah | Sertakan `id` / `subject_id` pada `old_data`/`new_data` |
| E-RANDIS | Hapus kendaraan Real (hard delete) | `VehicleController.php:265-271`, `VehicleObserver.php:91-101` | Ya (`Activity::log`) | `user_id` | Ya (full array) | Tidak (`null`) | `old_data.id` | `PARTIAL` | Sedang: tanpa `subject_id` & snapshot pelaku | Tambahkan `subject_id` & `action='delete'` |
| E-RANDIS | Soft-delete & pulihkan kendaraan | `app/Models/Vehicle.php:37-40`, `app/Models/EbmdVehicle.php:39-42` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Tidak berlaku (tanpa `SoftDeletes`) | Dokumentasikan bahwa hapus bersifat permanen |
| E-RANDIS | Pemeliharaan kendaraan | `routes/web.php:137-140` (`/maintenance` placeholder) | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Fitur belum ada | Pasang logging sejak awal jika modul dibangun |
| E-RANDIS | CRUD kendaraan e-BMD (`store`, `update`, `destroy`) | `VehicleService.php:1031,1047,1082` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Tinggi**: mutasi e-BMD 100% buta audit | Pasang `EbmdVehicleObserver` / `ActivityRecordingService` |
| E-RANDIS | Truncate kendaraan Real & e-BMD | `routes/erandis.php:15`, `VehicleController.php:275-292` | Tidak (`truncate()` bypass observer) | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Kritis**: hapus massal + folder foto tanpa log | Catat pelaku, `target_table`, dan count sebelum truncate |
| E-RANDIS | Impor massal kendaraan (AI/Legacy) | `VehicleController.php:353-405`, `VehicleImportService.php:71,99` | Parsial (1 log ringkasan) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Sedang: tanpa count, skipped, target table, nama file | Simpan metadata batch import terstruktur |
| E-RANDIS | Sinkronisasi e-BMD ke Real (`sync-to-real`) | `VehicleController.php:639-650`, `VehicleService.php:1120` | Ganda (Observer + controller) | `user_id` | Tidak | Hanya di log Observer | Hanya di log Observer | `DUPLICATE` | Sedang: 2 baris log/aksi; `is_synced` tidak teraudit | Gunakan `withoutEvents` atau hapus log manual ganda |
| E-RANDIS | Sanitasi karakter No. Mesin/Rangka | `VehicleController.php:300-310`, `VehicleService.php:964` | Ganda (`N+1` pada `real`) | `user_id` | Per-row `real` | Per-row `real` | Teks jumlah saja | `DUPLICATE` | Sedang: membanjiri `activities` `N+1` baris | Bungkus `withoutEvents` + 1 log batch ber-ID terdampak |
| E-RANDIS | Perbaikan posisi No. Mesin & Rangka tertukar | `VehicleController.php:318-328`, `VehicleService.php:999` | Ganda (`N+1` pada `real`) | `user_id` | Per-row `real` | Per-row `real` | Teks jumlah saja | `DUPLICATE` | Sedang: membanjiri `activities` `N+1` baris | Bungkus `withoutEvents` + 1 log batch ber-ID terdampak |
| E-RANDIS | Resolusi duplikat kendaraan (merge/delete) | `VehicleController.php:532-589`, `VehicleService.php:554-567` | Ganda (`real`) / parsial (`ebmd`) | `user_id` | Via Observer `real` | Via Observer `real` | Teks ID saja | `DUPLICATE` | Tinggi: 2–3 log (`real`), tanpa snapshot (`ebmd`) | Gunakan `withoutEvents` + 1 log diff gabungan |
| E-RANDIS | Resolusi duplikat OPD dari E-RANDIS | `VehicleController.php:597-631`, `VehicleService.php:622` | Ganda (Observer + controller) | `user_id` | Via `OpdObserver` | Tidak | Teks ID saja | `DUPLICATE` | Sedang: 2 log, mass-update lintas modul tidak tercatat | Gunakan `Opd::withoutEvents` + ringkasan aset dipindah |
| E-RANDIS | Inisialisasi NIBAR 3-arah (single & batch) | `VehicleReconciliationSettingController.php:66-123`, `Vehicle3WayReconciliationService.php:510,538-542` | Ganda + **bug kolom `'action'`** | `auth()->id() ?? 1` | Hanya Observer `real` | Hanya Observer `real` | Teks saja | `DUPLICATE` | **Tinggi**: kolom `'action'` dibuang Eloquent, fallback ID `1` | Hapus fallback `?: 1`, pakai `ActivityRecordingService` |
| E-RANDIS | Pinjam Pakai: tambah, ubah, kembalikan, hapus | `routes/web.php:116-119`, `KendaraanPinjamPakaiController.php:125-280` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Tinggi**: seluruh siklus pinjam pakai tidak teraudit | Pasang Observer / logging pada controller |
| E-RANDIS | Pinjam Pakai: impor massal | `KendaraanPinjamPakaiController.php:285-309` | Parsial (teks jumlah) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Rendah: tanpa skipped, nama file, ID record | Simpan ringkasan batch import terstruktur |
| E-RANDIS | Pengaturan laporan E-RANDIS (Kop/TTD/Export) | `routes/web.php:132-134`, `ReportSettingController.php:64-209` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: perubahan penandatangan resmi tanpa jejak | Catat before/after di modul `system` |

### 3.2 SIPAT (`19` aktif + `2` N/A)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| SIPAT | Tambah aset tanah + status BPN awal | `AsetTanahService.php:205-231` | Ya (`logSipat`) | `user_id` | Tidak (`null`) | Ya (`nibar` + aset, tanpa proses awal) | `new_data.id_aset` | `PARTIAL` | Sedang: proses awal & `subject_id` belum lengkap | Sertakan `proses_awal` & `subject_id` |
| SIPAT | Ubah aset tanah (NIBAR, Mutasi OPD, Luas, Koordinat) | `AsetTanahService.php:279-295` | Ya (`logSipat`) | `user_id` | Ya | Ya | `old/new.id_aset` | `PARTIAL` | Sedang: sync `AsetTanahObserver` ke eLABEL silent | Catat korelasi sync lintas modul |
| SIPAT | Hapus aset tanah permanen | `AsetTanahService.php:321-357` | Ya (`logSipat`) | `user_id` | Ya (tanpa detail anak) | Tidak (`null`) | `old_data.id_aset` | `PARTIAL` | **Tinggi**: bug `:343` cek `pengamanan_aset` (aslinya `pengamanan_fisik`) | Perbaiki nama tabel & catat ringkasan anak |
| SIPAT | Soft-delete & pulihkan aset tanah | `app/Models/AsetTanah.php:9-14` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Tanpa `SoftDeletes` | Dokumentasikan hapus bersifat permanen |
| SIPAT | Tambah riwayat proses BPN | `AsetTanahService.php:366-387` | Ya (`logSipat`) | `user_id` | Tidak | Ya | `id_proses`, `id_aset` | `PARTIAL` | Rendah: tanpa kolom `subject_id` | Standarisasi `action='create'` |
| SIPAT | Ubah riwayat proses BPN | `AsetTanahService.php:396-423` | Ya (`logSipat`) | `user_id` | Ya | Ya | `id_proses`, `id_aset` | `PARTIAL` | Rendah: `type='info'` bukan `'update'` | Standarisasi `action='update'` |
| SIPAT | Hapus riwayat proses BPN | `AsetTanahService.php:431-445` | Ya (`logSipat`) | `user_id` | Ya | Tidak | `id_proses`, `id_aset` | `PARTIAL` | Rendah: `type='warning'` bukan `'delete'` | Standarisasi `action='delete'` |
| SIPAT | Update status BPN massal (`bulkStoreProses`) | `AsetTanahController.php:484-587`, `SipatService.php:33-83` | Parsial (teks saja) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Tinggi: aset terdampak tak dapat dilacak | Simpan daftar `aset_ids` & `id_status` di `new_data` |
| SIPAT | Pengamanan fisik lapangan | `AsetTanahService.php:454-482` | Ya (`logSipat`) | `user_id` | Saat update saja | Ya | Hanya saat update | `PARTIAL` | Rendah: `id_aset` hilang saat insert baru | Selalu sertakan `id_aset` |
| SIPAT | Unggah dokumen lampiran (hapus dokumen tidak ada) | `AsetTanahService.php:492-514` | Ya (`logSipat`) | `user_id` | Tidak | Ya | `new_data.id_aset` | `PARTIAL` | Rendah: tanpa `subject_id` | Standarisasi `subject_id` |
| SIPAT | Resolusi duplikat aset tanah | `AsetTanahController.php:724-775`, `AsetTanahService.php:764-817` | Parsial (teks saja) | `user_id` | Tidak | Tidak | Teks ID saja | `PARTIAL` | **Tinggi**: aset duplikat dihapus tanpa snapshot `old_data` | Rekam `old_data` aset terhapus & daftar relokasi |
| SIPAT | Resolusi duplikat OPD SIPAT | `AsetTanahController.php:783-811`, `AsetTanahService.php:877` | Ganda lintas modul (`erandis` + `sipat`) | `user_id` | Via `OpdObserver` | Tidak | Teks ID saja | `DUPLICATE` | Sedang: terpecah di 2 tab modul | Gunakan `Opd::withoutEvents` + 1 log terpadu |
| SIPAT | Tanah tak tercatat: pendaftaran cepat | `TanahTakTercatatController.php:108-209` | Ya (`logSipat`) | `user_id` | Tidak | Ya | `new_data.id_aset` | `PARTIAL` | Rendah: tanpa `subject_id` | Standarisasi `action='create'` |
| SIPAT | Tanah tak tercatat: promosi/ubah NIBAR | `TanahTakTercatatController.php:214-248` | Ya (`logSipat`) | `user_id` | Ya (tanpa `keterangan`) | Ya (tanpa `keterangan`) | `kode_aset` (tanpa `id_aset`) | `PARTIAL` | Sedang: `id_aset` & `keterangan` absen di diff | Tambahkan `id_aset` & `keterangan` |
| SIPAT | Target pensertifikatan CRUD | `TargetSertifikatController.php:229-330` | Parsial (teks saja) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Sedang: tanpa `old_data`/`new_data` | Simpan `target_id`, tahun, `aset_ids` |
| SIPAT | Peta GIS impor poligon SHP/GeoJSON | `PetaController.php:176-225` | Parsial (teks jumlah) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Sedang: GeoJSON lama ditimpa tanpa daftar NIBAR | Simpan daftar NIBAR terdampak |
| SIPAT | Surat SKPT: buat (`storeSkpt`) & hapus (`deleteSkpt`) | `SuratController.php:85-89,279-294` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Tinggi**: dokumen resmi SKPT tanpa audit | Catat create/delete beserta nomor SKPT & `id_aset` |
| SIPAT | Impor massal SIPAT (data baru & update status) | `SipatImportController.php:45-126`, `SipatUpdateImport.php:141` | Parsial (teks jumlah) | `user_id` | Tidak | Tidak | Tidak | `PARTIAL` | Sedang: `updateOrInsert` `pengamanan_fisik` silent | Simpan ringkasan file, skipped, notFound |
| SIPAT | 4 Artisan command `sipat:*` | `PopulateAsetTanahDesaCommand.php:181-189`, `PopulateAsetTanahKecamatanCommand.php:167-185`, `SyncLuasSertifikatCommand.php:71-76`, `SyncOpdSertifikatCommand.php:76-86` | Tidak (raw `DB::update`) | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Tinggi**: mutasi massal `aset_tanah`/eLABEL tanpa jejak | Catat via `ActivityRecordingService` (`actor_type='cli_command'`) |
| SIPAT | Silent sync eLABEL → SIPAT `luas` | `ElabelSertifikatObserver.php:35-44` | Tidak (`withoutEvents`) | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: perubahan `luas` tidak tercatat di SIPAT | Catat event korelasi ke `sipat` |
| SIPAT | Rekonsiliasi SIPAT vs eLABEL | `RekonsiliasiController.php:20-72` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Halaman baca-saja | — |

### 3.3 eLABEL — Legacy & Dynamic Legacy (`25` aktif + `1` N/A)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| eLABEL | Cleanup log aktivitas >180 hari | `routes/elabel.php:194`, `ElabelDashboardController.php:167-189` | Parsial | `Auth::user()->id` | Tidak | Tidak | Tidak | `PARTIAL` | **Kritis (P0)**: hapus permanen aktif, terbuka untuk `admin` | **Nonaktifkan** pada Paket B1 |
| eLABEL | Resolusi duplikasi BPKB (merge/delete) | `ElabelDashboardController.php:268-315` | Parsial | `Auth::id()` | Tidak | Tidak | Teks saja | `PARTIAL` | Tinggi: tanpa snapshot data duplikat | Simpan before/after & `reference_id` |
| eLABEL | Resolusi duplikasi Sertifikat (merge/delete) | `ElabelDashboardController.php:324-364` | Parsial | `Auth::id()` | Tidak | Tidak | Teks saja | `PARTIAL` | Tinggi: tanpa snapshot data duplikat | Simpan before/after & `reference_id` |
| eLABEL | BPKB: tambah (`store`) | `ElabelBpkbController.php:277-325,946` | Ya | `Auth::id() ?: 1` | N/A | Ya | `bpkb`, `$id` | `COMPLETE` | Rendah: risiko fallback `?: 1` | Hapus fallback `?: 1` |
| eLABEL | BPKB: impor Excel/CSV | `ElabelBpkbController.php:251-275,324` | Ya (per baris) | `Auth::id() ?: 1` | N/A | Ya | `bpkb`, `$id` | `COMPLETE` | Rendah: tambah ringkasan batch opsional | Hapus fallback `?: 1` |
| eLABEL | BPKB: ubah (`update`) | `ElabelBpkbController.php:365-445` | Ya | `Auth::id() ?: 1` | Ya | Ya | `bpkb`, `$id` | `COMPLETE` | Rendah: risiko fallback `?: 1` | Hapus fallback `?: 1` |
| eLABEL | BPKB: hapus PDF (`deletePdf`) | `ElabelBpkbController.php:474-519` | Ya | `Auth::id() ?: 1` | Ya | Ya | `bpkb`, `$id` | `COMPLETE` | Rendah: risiko fallback `?: 1` | Hapus fallback `?: 1` |
| eLABEL | BPKB: keluar / soft-archive (`delete`) | `ElabelBpkbController.php:521-579`, `BpkbArchiveService.php:23-44,220` | Parsial | `auth()->id()` | Ya | Tidak (`null`) | `bpkb`, `$id` | `PARTIAL` | Rendah: transisi status implisit | Isi `new_data` status baru |
| eLABEL | BPKB keluar: pulihkan (`restore`) | `ElabelBpkbDeletedController.php:81-86`, `BpkbArchiveService.php:149-182,220` | Parsial | `auth()->id()` | Salah kolom | Tidak (`null`) | `bpkb`, `$id` | `PARTIAL` | Sedang: state pasca-restore masuk `old_data` | Pisahkan `old_data` & `new_data` |
| eLABEL | BPKB keluar: hapus permanen (`purge`) | `ElabelBpkbDeletedController.php:88-91`, `BpkbArchiveService.php:184-226` | Ya | `auth()->id()` | Ya | N/A | `bpkb`, `$parentId` | `COMPLETE` | Rendah: `action='purge'` belum terpetakan di UI | Petakan `'purge'` di `ActivityLogService` |
| eLABEL | BPKB OCR: terapkan (`apply`) | `ElabelBpkbOcrStagingController.php:89-170` | Ya | `Auth::id()` | Ya | Ya | `BPKB`, `$id` | `COMPLETE` | Rendah: `reference_type` tidak seragam | Seragamkan `'bpkb'` + IP/UA |
| eLABEL | BPKB OCR: tolak (`reject`) | `ElabelBpkbOcrStagingController.php:176-235` | Parsial (`delete_pdf=true` saja) | `Auth::id() ?: 1` | Hanya jika hapus PDF | Hanya jika hapus PDF | `bpkb`, `$id` | `PARTIAL` | Sedang: penolakan tanpa hapus PDF silent | Log kedua cabang `reject` |
| eLABEL | BPKB OCR: `triggerScan` & `ElabelBpkbScanWorker` | `ElabelBpkbOcrStagingController.php:240-269`, `ElabelBpkbScanWorker.php:31-106` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: mutasi staging & panggilan AI tak teraudit | Catat trigger & hasil ringkas |
| eLABEL | Smart Extractor: dry-run `scan` | `ElabelSmartBpkbExtractorController.php:62-251` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Read-only dry-run | — |
| eLABEL | Smart Extractor: tautkan PDF (`execute`) | `ElabelSmartBpkbExtractorController.php:256-331` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `bpkb`, `$id` | `PARTIAL` | Rendah: tanpa diff `pdf_path` | Simpan old/new `pdf_path` |
| eLABEL | Box BPKB: `store`, `merge`, `destroy` | `ElabelBoxController.php:74-244,359` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `boxes`, `$id` | `PARTIAL` | Sedang: `merge` dilabel `delete` tanpa daftar isi | Gunakan `action='merge'` & payload |
| eLABEL | Sertifikat tanah: `store`, `update`, `destroy` | `ElabelSertifikatController.php:152-379,693` | Ya | `Auth::id() ?: 1` | Ya | Ya | `sertifikat_tanah`, `$id` | `COMPLETE` | Rendah: risiko fallback `?: 1` | Hapus fallback `?: 1` |
| eLABEL | Sertifikat tanah: impor Excel | `ElabelSertifikatController.php:447-557` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | Tidak | `PARTIAL` | Rendah: hanya ringkasan jumlah | Simpan nama file & skipped |
| eLABEL | Box Sertifikat: `store`, `merge`, `split`, `destroy` | `ElabelSertifikatBoxController.php:48-243,383` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `sertifikat_boxes`, `$id` | `PARTIAL` | Sedang: label aksi `delete`/`create` bukan `merge`/`split` | Standarisasi action & payload |
| eLABEL | Surat Penyerahan: `store`, `update`, `destroy` | `ElabelSuratPenyerahanController.php:97-263,410` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `surat_penyerahan`, `$id` | `PARTIAL` | Sedang: tanpa `old_data`/`new_data` | Rekam snapshot dokumen |
| eLABEL | Box Surat Penyerahan: `store`, `destroy` | `ElabelSuratPenyerahanBoxController.php:47-111` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `store` saja | `PARTIAL` | Rendah: `destroy` tanpa `reference_id`/IP/UA | Lengkapi metadata |
| eLABEL | Peminjaman/Scan BPKB CRUD (`storeManual`, `approve`, `reject`, `markReturned`, `destroy`) | `ElabelLoanController.php:93-426,536` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `elabel_loans`, `$id` | `PARTIAL` | Sedang: `action='return'` belum terpetakan di UI | Petakan `'return'` + payload status |
| eLABEL | Peminjaman/Scan BPKB: unduh scan ber-watermark | `ElabelLoanController.php:428-467` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: distribusi scan resmi tak teraudit | Catat `download` scan |
| eLABEL | CLI `MigrateLegacyBorrowedBpkbCommand` | `MigrateLegacyBorrowedBpkbCommand.php:174-182` | Parsial | `deleted_by ?: 1` | Tidak | Tidak | `elabel_loans`, `$id` | `PARTIAL` | Rendah: tanpa payload | Hapus fallback `?: 1` |
| eLABEL Dynamic Legacy | Master Jenis Arsip (`store`/`update`/`destroy`) | `ArchiveTypeController.php:64-163`, `DynamicArchiveService.php:283` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | `archive_type`, `$id` | `PARTIAL` | Sedang: perubahan `schema_fields` tanpa diff | Simpan old/new `schema_fields` |
| eLABEL Dynamic Legacy | Box, Item & Peminjaman Dinamis Legacy | `ArchiveBoxController.php:75-158`, `ArchiveItemController.php:129-298`, `ArchiveLoanController.php:73-168` | Parsial | `Auth::id() ?: 1` | Tidak | Tidak | Ya | `PARTIAL` | Sedang: tanpa `old_data`/`new_data` | Rekam diff metadata/status |

### 3.4 eLABEL — Arsip Bidang Dinamis A0–A8 (`18` aktif; sumber `archive_events`)

Seluruh 17 baris `PARTIAL` di bawah menulis ke **`archive_events`** (`app/Services/Elabel/Dynamic/ArchiveEventLogger.php:41-69`), **belum terintegrasi ke `ActivityLogService` (`/activities`)**.

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| Arsip Bidang | Unit Pengelola & pilih unit aktif (`store`, `update`, `activate`, `syncMembers`, `selectActiveUnit`) | `ArchiveUnitController.php:61-160`, `ArchiveUnitService.php:40-250`, `ArchiveUnitContext.php:174,199` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Evaluasi integrasi read-only `archive_events` |
| Arsip Bidang | Form Builder & versi tipe (`storeType`, `publishVersion`, `deactivate`, `deleteUnused`) | `ArchiveFormBuilderController.php:78,182`, `ArchiveTypeVersionService.php:168-283` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Lokasi fisik (Ruangan, Rak, Box, Map) & cetak label | `ArchiveLocationController.php:68-593`, `ArchiveStorageService.php:46-563` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Konfigurasi penyimpanan unit | `ArchiveStorageSettingController.php:55-65`, `ArchiveStorageService.php:622` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Versi berkas digital (upload, download, preview, CSV) | `ArchiveCatalogController.php:219,423,749,785`, `ArchiveFileService.php:230` | Ya (`archive_events`) | `actor_id` | N/A | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Perpindahan fisik (`movements`) | `ArchiveOperationsController.php:96`, `ArchiveMovementService.php:133` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Layanan peminjaman & pengembalian | `ArchiveOperationsController.php:195-305`, `ArchiveLoanService.php:74-235` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Arsip keluar & pemulihan | `ArchiveOperationsController.php:368,388`, `ArchiveExitService.php:87,178` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Berkas Kegiatan / Dossier (A6.1) | `ArchiveDossierController.php:131-404`, `ArchiveDossierService.php:190-577` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Templat Dossier (A6.2) | `ArchiveDossierTemplateController.php:126-162`, `ArchiveDossierTemplateService.php:137-249` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Stock Opname (A6.3) | `ArchiveInventoryController.php:113-387`, `ArchiveInventoryService.php:241-782` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Batch impor & unggah massal (A7.1–A7.2) | `ArchiveBatchController.php:98-391`, `ArchiveBatchImportService.php:530-728`, `ArchiveBulkUploadService.php:256` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Ekspor laporan terpadu (A7.3) | `ArchiveReportController.php:68-142`, `ArchiveReportExportService.php:265` | Ya (`archive_events`) | `actor_id` | N/A | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Retensi & tinjauan JRA (A8) | `ArchiveRetentionController.php:66-259`, `ArchiveRetentionService.php:78-421` | Ya (`archive_events`) | `actor_id` | Ya | Ya | Ya | `PARTIAL` | Terpisah dari `/activities` | Integrasi read-only |
| Arsip Bidang | Registrasi & update metadata item | `ArchiveRegistrationService.php:192,247-276` | Parsial (`archive_events`) | `actor_id` | Header saja | Header saja | Ya | `PARTIAL` | Sedang: diff isi JSON `metadata` hilang | Tambahkan diff `metadata` tersanitasi |
| Arsip Bidang | Hak akses arsip sensitif (`grants.sync`) | `ArchiveGrantService.php:225` | Parsial (`archive_events`) | `actor_id` | Tidak (`null`) | Ya | Ya | `PARTIAL` | Sedang: `old_data` izin & `expires_at` lama hilang | Isi `old_data` sebelum sync |
| Arsip Bidang | Batch ekspor antrean (`requestCatalogExport`) | `ArchiveExportService.php:48-134,153-353` | Parsial (`archive_events`) | `actor_id` | Ya (selesai) | Ya | Ya | `PARTIAL` | Rendah: event `requested` saat antre belum tercatat | Tambah log saat antrean dibuat |
| Arsip Bidang | Unduh bukti keputusan retensi (`downloadEvidence`) | `ArchiveRetentionController.php:297-313` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: akses bukti penyusutan tidak dilog | Log ke `archive_events` seperti `downloadVersion` |

### 3.5 Pemanfaatan BMD (`14` aktif)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| Pemanfaatan BMD | Registrasi kontrak (`store`) | `PemanfaatanService.php:368-420`, `PemanfaatanBmdObserver.php:14-26` | Ya (`module_id=2, module_key='pemanfaatan'`) | `user_id` | N/A | Ya | `new_data.id` | `COMPLETE` | Rendah: objek aset terikat belum diringkas | Opsional tambahkan daftar `objek_ids` |
| Pemanfaatan BMD | Pembaruan kontrak / status / aktivasi manual penerus | `PemanfaatanService.php:425-626`, `PemanfaatanBmdObserver.php:28-48` | Parsial | `user_id` | Dirty cols | Dirty cols | Teks kode saja | `PARTIAL` | Sedang: ubah `pemanfaatan_objek` saja tidak memicu Observer | Catat diff relasi objek & `id` kontrak |
| Pemanfaatan BMD | Perpanjangan kontrak (`extend`) | `PemanfaatanService.php:987-1135`, `PemanfaatanBmdObserver.php:14-48` | Ya | `user_id` | Induk | Ya | Ya (baru) | `COMPLETE` | Rendah: deskripsi generik | Opsional cantumkan `parent_id` eksplisit |
| Pemanfaatan BMD | Pengakhiran kontrak & BAST (`terminate`) | `PemanfaatanService.php:1375-1414`, `PemanfaatanBmdObserver.php:28-48` | Ya | `user_id` | Ya | Ya | Kode di teks | `COMPLETE` | Rendah: tambah `id` kontrak di JSON | Standarisasi `subject_id` |
| Pemanfaatan BMD | Pembatalan kontrak (`cancel`) | `PemanfaatanService.php:1420-1464`, `PemanfaatanBmdObserver.php:28-48` | Ya | `user_id` | Ya | Ya | Kode di teks | `COMPLETE` | Rendah: tambah `id` kontrak di JSON | Standarisasi `subject_id` |
| Pemanfaatan BMD | Hapus draf/usulan (`destroy`) | `PemanfaatanController.php:238-282`, `PemanfaatanBmdObserver.php:50-63` | Ya | `user_id` | Ya | N/A | `old_data.id` | `COMPLETE` | Rendah | Pertahankan guard `cancelled`/`active` |
| Pemanfaatan BMD | Scheduler aktivasi penerus jatuh tempo | `routes/console.php:19-22`, `ActivateDuePemanfaatanSuccessorsCommand.php:22-58`, `PemanfaatanService.php:1149-1285` | Parsial (sukses via Observer; `held` tidak masuk `activities`) | `null` (CLI) | Ya | Ya | Kode di teks | `PARTIAL` | Sedang: item ditahan (`held`) hanya di `laravel.log` | Catat `actor_type='scheduler'` & hasil `held` |
| Pemanfaatan BMD | Master Mitra CRUD | `PemanfaatanMitraController.php:46-77` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: ubah data pihak ketiga tanpa jejak | Catat di `pemanfaatan` (redaksi `npwp_nik`) |
| Pemanfaatan BMD | Tahapan proses (`storeTahapan`, `destroyTahapan`) | `PemanfaatanController.php:301-363` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: hapus tahapan tanpa audit | Catat create/delete tahapan |
| Pemanfaatan BMD | Dokumen pendukung (`storeDokumen`, `destroyDokumen`) | `PemanfaatanController.php:368-420` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Tinggi**: hapus berkas SK/perjanjian/BAST silent | Catat upload/hapus dokumen |
| Pemanfaatan BMD | Pembayaran/Setoran RKUD: catat awal (`store`) | `PemanfaatanPembayaranController.php:100-128` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: tagihan/setoran awal tanpa jejak | Catat create pembayaran |
| Pemanfaatan BMD | Pembayaran/Setoran RKUD: verifikasi (`verify`) | `PemanfaatanPembayaranController.php:133-168` | Parsial | `user_id` | **Tidak (`null`)** | Ya | `new_data.id` | `PARTIAL` | Sedang: status sebelum verifikasi tidak terekam | Ambil `$oldData` sebelum `update()` |
| Pemanfaatan BMD | Pembayaran/Setoran RKUD: pembatalan (`cancel`) | `PemanfaatanPembayaranController.php:173-199` | Ya | `user_id` | Ya | Ya | `id` di JSON & teks | `COMPLETE` | Rendah | Jadikan rujukan pola modul |
| Pemanfaatan BMD | Pembayaran/Setoran RKUD: hapus draf (`destroy`) | `PemanfaatanPembayaranController.php:217-237` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: hapus draf & bukti setor silent | Catat `old_data` sebelum hapus |

### 3.6 Administrasi Sistem & Master Data (`23` aktif + `4` N/A)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| Auth | Login berhasil, login gagal, logout | `LoginController.php:10-66`, `AppServiceProvider.php:21-125` | Tidak (0 listener) | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Kritis**: buta audit akses masuk/keluar/brute-force | Pasang listener Auth Events (`module_key='system'`) |
| Auth | Permintaan link reset password | `ForgotPasswordController.php:10-32` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: tak ada jejak permintaan reset | Catat email + IP (tanpa token!) |
| Auth | Reset password mandiri | `ResetPasswordController.php:10-40`, `UserObserver.php:43-66` | Parsial (`erandis`) | `null` (guest) | Kosong `[]` | Kosong `[]` | Email di teks | `PARTIAL` | Sedang: log generik, password aman tak bocor | Gunakan listener `PasswordReset` |
| Admin Sistem | Profil pengguna: ubah nama/email/password/avatar | `ProfileController.php:47-75`, `UserObserver.php:43-66` | Parsial (`erandis`) | `user_id` | Ya (tanpa password) | Ya (tanpa password) | Email di teks | `PARTIAL` | Rendah: salah modul `erandis` | Pindahkan ke `system` |
| Admin Sistem | Ganti tema/template admin | `AdminTemplateController.php:13-38`, `UserObserver.php:43-66` | Parsial (`erandis`) | `user_id` | Ya | Ya | Email di teks | `PARTIAL` | Rendah: noise `warning` di tab E-RANDIS | Turunkan ke `info` modul `system` |
| Admin Sistem | User CRUD (termasuk ubah Role/OPD/Sub-OPD) | `UserController.php:84-149`, `UserObserver.php:21-89` | Parsial (`erandis`) | `user_id` | Ya (sanitized) | Ya (sanitized) | Update tanpa `id` | `PARTIAL` | **Tinggi**: bug `UserObserver::deleting()` hapus avatar sebelum FK RESTRICT | Pindahkan ke `DB::afterCommit()`, modul `system` |
| Admin Sistem | Generate akun OPD massal | `UserController.php:157-180`, `AccountService.php:20-51` | Parsial (`erandis`) | `user_id` | N/A | Per akun | `id` di JSON | `PARTIAL` | Rendah: tanpa ringkasan batch | Tambah log ringkasan batch |
| Admin Sistem | Reset password oleh Superadmin & CLI | `UserController.php:187-205`, `ResetSuperadminPasswordCommand.php:29-68` | Parsial (`erandis`) | Web: `user_id`; CLI: `null` | Kosong `[]` | Kosong `[]` | Email di teks | `PARTIAL` | Sedang: tidak menyebut aksi `reset_password` | Log eksplisit tanpa merekam password |
| Admin Sistem | Pengaturan sistem CMS (`SettingController::update`) | `SettingController.php:43-78` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: perubahan konfigurasi global silent | Catat diff (non-secret) ke `system` |
| Admin Sistem | Pengaturan AI (`AiSettingController::update`) | `AiSettingController.php:123-193` | Parsial (`erandis`) | `user_id` | Tidak | Tidak | Teks saja | `PARTIAL` | Rendah: API key aman tak dilog; tanpa diff model/prompt | Rekam diff aman ke `system` |
| Admin Sistem | Backup: buat manual (`RunBackupBg`) & jadwal | `BackupController.php:96-127`, `RunBackupBg.php:29-104`, `routes/console.php:13,16` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: tak ada bukti pencadangan di `activities` | Catat hasil + nama file + ukuran |
| Admin Sistem | Backup: download & hapus | `BackupController.php:135-171` | Parsial (`erandis`) | `user_id` | Tidak | Tidak | Nama file di teks | `PARTIAL` | Rendah: salah modul `erandis` | Pindahkan ke `system` + ukuran file |
| Admin Sistem | Sync DB background (`RunSyncDbBg`) | `BackupController.php:299-325`, `RunSyncDbBg.php:29-95` | Parsial (`erandis`) | **`null`** (CLI) | Tidak | Tidak | Tidak | `PARTIAL` | Sedang: pelaku hilang karena `exec()` | Teruskan `--actor_id` atau log di controller |
| Admin Sistem | Sync DB SSE & Restore SQL | `BackupController.php:189-291,333-443` | Parsial (`erandis`) | `user_id` | Tidak | Tidak | Nama DB/file | `PARTIAL` | **Tinggi**: restore menimpa `activities` sendiri | Catat jurnal eksternal pra/pasca-restore |
| Admin Sistem | `ActivityController::clear` (dinonaktifkan) | `ActivityController.php:108-121` | N/A (403) | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Terproteksi di 1A | Di 1B catat percobaan 403 ke jurnal admin |
| Admin Sistem | `AuditLogsController` viewer legacy | `AuditLogsController.php:11-78` | N/A (read-only) | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Risiko kebocoran (lihat Dokumen 03) | Tutup/sanitasi di B1 |
| Admin Sistem | `AiSettingController::testConnection` | `AiSettingController.php:198-256` | N/A (read-only) | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | — | — |
| Master Data | Master OPD CRUD (`store`, `update`, `destroy`) | `OpdController.php:148-209`, `OpdObserver.php:22-95` | Parsial (`erandis`) | `user_id` | Ya | Ya | Update tanpa `id` | `PARTIAL` | Sedang: lintas modul dilog ke `erandis` | Modul `system` + `subject_id` |
| Master Data | Master OPD truncate OPD kosong | `OpdController.php:216-279` | Ya (`withoutEvents`) | `user_id` | Ya (ringkasan) | N/A | Nama/email di array | `COMPLETE` | Rendah: pola anti-duplikat baik | Tambahkan `id` OPD ke ringkasan |
| Master Data | Master OPD `merge` & `convertToSubOpd` | `OpdController.php:77-139`, `VehicleService.php:706-727,896-914` | Ganda (Observer + summary) | `user_id` | Salah kolom | Tidak (`null`) | Nama saja | `DUPLICATE` | Sedang: `M+1` log & role user diubah silent | Pakai `withoutEvents` + catat diff lengkap |
| Master Data | Master Sub-OPD CRUD | `SubOpdController.php:70-144` | Parsial (`erandis`) | `user_id` | Tidak | Tidak | Nama di teks | `PARTIAL` | Rendah: tanpa diff & `id` | Tambahkan diff & `subject_id` |
| Master Data | Master Jenis Kendaraan (5 aksi inc. `cleanup`, `merge`) | `VehicleTypeController.php:63-182` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: `merge` mutasi massal `vehicles`/`ebmd_vehicles` | Catat CRUD & ringkasan `merge` |
| Master Data | Master Status & Kategori BPN (5/6 aksi) | `StatusProsesController.php:73-171,204-303` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: memengaruhi KPI & filter SIPAT | Catat 5 aksi mutasi |
| Master Data | Master Status Proses `destroy` | `StatusProsesController.php:173-199` | Parsial (`sipat`) | `user_id` | Tidak | Tidak | `[ID]` di teks | `PARTIAL` | Rendah: tanpa `old_data` | Rekam `old_data` sebelum hapus |
| Master Data | Master OPD SIPAT (redirect stub) | `MasterSipatOpdController.php:23-43` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Redirect ke `opds.index` | — |
| Master Data | Master Nama Aset Tanah (4 aksi + mass-update) | `MasterNamaAsetController.php:68-144` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: mass-update `aset_tanah.nama_aset` silent | Catat CRUD & jumlah terdampak |
| Master Data | Master Kop Surat & Master Wilayah/Pejabat/Pemohon/Judul (20 aksi) | `KopSettingsController.php:80-112`, `MasterDataWilayahController.php:43-383` | Tidak | Tidak | Tidak | Tidak | Tidak | `MISSING` | Sedang: `desaBulkDestroy` & `report_titles` silent | Catat via trait/service terpusat |

### 3.7 Modul Tambahan & Sumber Historis Legacy (`6 + 1` aktif, `2` N/A)

| Modul | Aktivitas | Lokasi Kode | Tercatat | Pelaku | Before | After | ID Objek | Status | Risiko | Rekomendasi |
|---|---|---|---|---|---|---|---|---|---|---|
| Bangunan KIB C | Tambah bangunan (`store`) | `BangunanController.php:84-103`, `BangunanObserver.php:14-27` | Ya (`module_key='bangunan'` → tab `Lainnya`) | `user_id` | N/A | Ya | `new_data.id` | `PARTIAL` | Rendah: tersembunyi di tab `Lainnya` | Daftarkan tab `Bangunan KIB C` |
| Bangunan KIB C | Ubah bangunan (`update`) | `BangunanController.php:142-171`, `BangunanObserver.php:32-54` | Ya (tab `Lainnya`) | `user_id` | Ya | Ya | Teks kode (`id` hilang) | `PARTIAL` | Rendah: tanpa `id` & tab khusus | Daftarkan tab & sertakan `id` |
| Bangunan KIB C | Hapus bangunan (`destroy`) | `BangunanController.php:176-192`, `BangunanObserver.php:59-70` | Ya (tab `Lainnya`) | `user_id` | Ya | N/A | `old_data.id` | `PARTIAL` | Rendah: tab `Lainnya` | Daftarkan tab `Bangunan KIB C` |
| Bangunan KIB C | Soft-delete & pulihkan bangunan | `app/Models/Bangunan.php:17-20` | N/A | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | Tanpa `SoftDeletes` | — |
| Bangunan KIB C | Impor massal AI Smart Import | `BangunanImportController.php:60-87`, `BangunanImportService.php:136-148` | Tidak (`withoutEvents`) | Tidak | Tidak | Tidak | Tidak | `MISSING` | **Kritis**: impor ratusan gedung 100% silent | Catat log batch + jumlah + file |
| Bangunan KIB C | Truncate bangunan (`DELETE /bangunan/truncate`) | `BangunanController.php:199-265` | Parsial (tab `Lainnya`) | `user_id` | Tidak | Tidak | Teks jumlah saja | `PARTIAL` | **Tinggi**: terbuka untuk role `OPD`/`KPB` | Review RBAC + simpan ringkasan |
| Bangunan / Lainnya | Laporan/Peta Bangunan, AI Assistant, Landing, HealthCheck | `BangunanLaporanController`, `BangunanPetaController`, `AiAssistantController` | N/A (read-only) | N/A | N/A | N/A | N/A | `NOT APPLICABLE` | — | — |
| Rekon e-BMD Terpadu | `adjustOpd` & `execute` lintas modul (tanah, bangunan, vehicle, ebmd) | `EbmdReconciliationController.php:680-1010` | Ganda (Observer + `IntegrationAuditLog` + `Activity::log` hardcoded `erandis`) | `user_id` & `created_by` | Di `integration_audit_logs` | Di `integration_audit_logs` | `nibar` + `correlation_id` | `DUPLICATE` | Sedang: `Activity::log` selalu salah modul ke `erandis` | Gunakan `withoutEvents` & `module_key` tepat |
| Legacy `audit_logs` | Provenansi penulis lama & integritas baris historis production | `2026_05_01_000005:15-27` (0 penulis aktif di kode) | Tidak terverifikasi | Tidak terverifikasi | Tidak terverifikasi | Tidak terverifikasi | `entity_id` | `UNVERIFIED` | Tinggi: memengaruhi kelayakan retensi `audit_logs` | Verifikasi read-only terpisah dengan izin pemilik |
