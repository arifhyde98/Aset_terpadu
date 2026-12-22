# Rancangan Eksekusi Tahap A5.1 — Hardening Arsip Bidang A0–A5

**Status:** Tahap 0 (Persiapan Dokumentasi) — **Aktivasi pilot Bidang Aset dan Paket A6 ditahan** sampai seluruh sub-paket `A5.1-A` hingga `A5.1-D` selesai dieksekusi dan lulus audit independen.

| Dokumen rujukan | Peran |
|---|---|
| [Laporan Audit Independen A0–A5](audit-arsip-bidang-a0-a5.md) | Daftar 7 temuan prioritas, catatan inventaris, dan bukti teknis MySQL/SQLite |
| [Panduan Eksekusi A0–A9](eksekusi-arsip-bidang.md) | Urutan paket utama, skenario penerimaan U01–U10, dan aturan aktivasi per unit |
| [Desain Teknis](desain-teknis-arsip-bidang.md) | ERD, kontrak migrasi, penguncian transaksi, file privat, dan endpoint |
| [Rancangan Final](rancangan-arsip-bidang.md) | Batas perubahan, pembagian kewenangan, dan matriks regresi |
| [Spesifikasi Fitur](../../resources/features/arsip-bidang/requirements.md) | Cerita pengguna, 32 submenu, dan aturan operasional |

---

## 1. Pembagian Peran & Prinsip Pengamanan Tambahan Wajib

- **Pelaksana pengembangan (AGY):** Mengeksekusi satu sub-paket per tahap sesuai rancangan, memperbarui tes dan dokumentasi, lalu berhenti di akhir sub-paket.
- **Auditor independen (Codex):** Memeriksa kode dan menjalankan verifikasi terisolasi pada akhir setiap sub-paket sebelum masuk ke sub-paket berikutnya.
- **Pemilik sistem (User):** Mengambil keputusan lanjut antar-paket serta keputusan aktivasi pilot di lingkungan production.

### Empat Pengamanan Tambahan & Standar Kelulusan Global yang Mengikat Seluruh Sub-Paket A5.1
1. **Penghapusan file aman:** File fisik hanya boleh dihapus setelah `DB::afterCommit()` **dan** setelah pemeriksaan ulang memastikan path tidak lagi direferensikan oleh baris lain pada `archive_items.file_scan_pdf` maupun `archive_attachments.file_path`.
2. **Otorisasi eksplisit per kemampuan (*least privilege*) pada dokumen sensitif:** Izin `view_metadata` hanya mengizinkan tampilan metadata/daftar dan **tidak pernah** memberi izin implisit untuk `read_file`, `download`, `edit` (ubah metadata, unggah versi, pindah, keluar, pulih), atau `loan` (ajukan, setujui, tolak, kembalikan).
3. **Isolasi penuh katalog khusus dari `admin_arsip`:** Memperbaiki visibilitas grup Manajemen Arsip pada navigasi untuk `admin_arsip` tidak boleh membuka tautan maupun akses ke BPKB, Sertifikat Tanah, Surat Penyerahan, dan modul non-arsip.
4. **Pengujian terisolasi mutlak:** Seluruh pengujian otomatis dan manual wajib berjalan pada salinan aplikasi, database, dan storage terisolasi. Dilarang menjalankan migrasi uji, reset, atau uji tulis pada `db_sipat_terpadu` dan direktori berkas/backup production.
5. **Standar Kriteria Kelulusan Global (R5):**
   - Seluruh tes baru pada setiap sub-paket wajib lulus 100%.
   - Seluruh tes arsip dan eLABEL pada mesin **MySQL** wajib lulus 100%.
   - Tidak boleh ada satu pun tambahan kegagalan dibandingkan baseline sebelum A0.
   - Masalah bawaan SQLite (seperti 2 migrasi legacy khusus MySQL) wajib dipisahkan secara eksplisit dari regresi baru dalam laporan pengujian.
   - **Dilarang keras** mengurangi *assertion* atau melemahkan skenario pengujian hanya untuk memperoleh hasil lulus.

---

## 2. Ringkasan Urutan Sub-Paket A5.1

| Sub-Paket | Fokus | Prioritas | Temuan Audit yang Ditutup |
|---|---|---|---|
| **A5.1-A** | Kompatibilitas skema lama, OPD, feature flag & unit pilot | P0 | Temuan #1, Temuan #2 |
| **A5.1-B** | Isolasi Arsip Dinamis lama, keamanan file & otorisasi dokumen sensitif | P0 | Temuan #3, Temuan #4 |
| **A5.1-C** | Navigasi `admin_arsip`, konteks unit & penyelesaian seluruh UI web A3–A5 | P1 | Temuan #5, Temuan #6 |
| **A5.1-D** | Keterulangan tes backup/restore SQL aktual, sinyal inventaris & regresi akhir | P1 | Temuan #7, Catatan Inventaris |

---

## 3. A5.1-A — Kompatibilitas Skema dan Unit Pilot (P0)

### 3.1 Tujuan dan Akar Permasalahan
- **Akar masalah #1 (Temuan Audit 1):** `OpdController::destroy()` (baris 181) dan `OpdController::truncate()` (baris 225) mengakses relasi `archiveUnits()` tanpa memeriksa keberadaan tabel `archive_units`. `ArchiveTypeController::destroy()` (baris 146) juga mengakses `ArchiveTypeVersion` tanpa memeriksa keberadaan tabel `archive_type_versions`. Pada skema sebelum migrasi A2/A3 (roll-forward bertahap), operasi ini menimbulkan galat SQL `table does not exist`.
- **Akar masalah #2 (Temuan Audit 2):** `ArchiveFeatureFlag::isUnitEnabled()` belum dipanggil pada alur request (`ResolveArchiveUnit` / `ArchiveUnitContext`). Saat `ARSIP_BIDANG_ENABLED=true` dan `ARSIP_BIDANG_PILOT_UNITS` kosong, `admin_arsip` pada unit aktif masih memperoleh HTTP 200—melanggar aturan *"daftar kosong menutup akses baru"* dan belum memanfaatkan penanda peralihan `activated_at`.
- **Tujuan:** Menjamin operasi OPD dan jenis arsip kompatibel pada skema lama, parsial, dan baru tanpa pernah mengabaikan galat relasi untuk meloloskan penghapusan; serta menyatukan gerbang akses unit pilot pada satu titik pemeriksaan.

### 3.2 Daftar File Terdampak
- `app/Http/Controllers/Erandis/OpdController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveTypeController.php`
- `app/Services/Elabel/Dynamic/ArchiveTypeQuery.php`
- `app/Services/Elabel/Dynamic/ArchiveUnitContext.php`
- `app/Services/Elabel/Dynamic/ArchiveFeatureFlag.php`
- `app/Services/Elabel/Dynamic/ArchiveUnitService.php`
- `app/Policies/Elabel/Dynamic/ArchiveUnitPolicy.php`
- `app/Http/Middleware/ResolveArchiveUnit.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveUnitController.php`
- `app/Http/Controllers/Elabel/ElabelDashboardController.php`
- `routes/elabel.php` *(penambahan endpoint aktivasi eksplisit unit oleh Superadmin)*
- `resources/views/elabel/dynamic/units/index.blade.php` *(tombol & konfirmasi eksplisit aktivasi unit)*
- `tests/Feature/ArchiveSchemaCompatibilityTest.php` *(baru)*
- `tests/Feature/ArchivePilotUnitGateTest.php` *(baru)*
- Pembaruan penyesuaian pilot unit & aktivasi eksplisit pada tes A2–A5 yang mengaktifkan fitur (`ArchiveUnitAccessTest`, `ArchiveRoleBoundaryTest`, `ArchiveTypeVersionTest`, `ArchiveLocationTest`, `ArchiveRegistrationTest`, `ArchiveFileVersionTest`, `ArchiveGrantTest`, `ArchiveLoanConcurrencyTest`, `ArchiveMovementTest`, `ArchiveExitTest`) tanpa mengurangi satu pun assertion yang sudah ada

### 3.3 Langkah Implementasi Teknis
1. **Guard skema lama di `OpdController`, `ArchiveTypeController`, dan `ArchiveTypeQuery` (R2):**
   - Tambahkan pengecekan `Schema::hasTable('archive_units')` sebelum evaluasi `$opd->archiveUnits()->exists()` pada `destroy()` dan sebelum `whereDoesntHave('archiveUnits')` pada `truncate()`.
   - Jangan membungkus pemeriksaan relasi dengan `try/catch` yang menelan galat koneksi/SQL lain; bila tabel ada dan query gagal, penghapusan wajib tetap gagal.
   - Proteksi OPD yang memiliki `archive_units` tetap berlaku penuh meskipun `ARSIP_BIDANG_ENABLED=false`.
   - Tambahkan pengecekan `Schema::hasTable('archive_type_versions')` di `ArchiveTypeController::destroy()` dan pengecekan `Schema::hasColumn('archive_types', 'unit_id')` di `ArchiveTypeController` serta `ArchiveTypeQuery` agar seluruh query kompatibel dengan database sebelum migrasi A2/A3.
2. **Aktivasi unit eksplisit oleh Superadmin (R1):**
   - **Dilarang mengisi `activated_at` secara otomatis** ketika halaman pertama kali diakses oleh pengguna mana pun.
   - Sediakan tindakan khusus terotorisasi Superadmin (`POST /elabel/dynamic/units/{unit}/activate` → `ArchiveUnitController@activate`, dijaga `role:superadmin`, `archive.feature`, dan `ArchiveUnitPolicy::activate`) melalui `ArchiveUnitService::activateUnit(ArchiveUnit $unit, User $actor)`:
     - Memerlukan konfirmasi eksplisit pada antarmuka Menu 29.
     - Bersifat **idempoten**: jika `activated_at` sudah terisi, pertahankan timestamp awal tanpa menimpa dan kembalikan status sudah aktif.
     - Mencatat peristiwa `unit_activated` ke `archive_events` lengkap dengan aktor dan waktu UTC.
     - Menonaktifkan sakelar global (`ARSIP_BIDANG_ENABLED=false`) atau mengeluarkan unit dari `pilot_unit_ids` **tidak pernah menghapus** nilai `activated_at`.
   - Pastikan tahap persiapan unit (buat unit, ubah unit, tugaskan/cabut anggota di Menu 29) tetap dapat dilakukan oleh Superadmin **sebelum** unit diaktivasi.
3. **Sentralisasi gerbang unit pilot di `ArchiveUnitContext` dan `ResolveArchiveUnit`:**
   - Tambahkan metode terpadu `isUnitOperational(ArchiveUnit $unit): bool` yang memverifikasi seluruh syarat sekaligus: `ArchiveFeatureFlag::isEnabled() === true`, `$unit->active === true`, `$unit->activated_at !== null`, dan `ArchiveFeatureFlag::isUnitEnabled($unit->id) === true`.
   - Perbarui `accessibleUnits()`, `hasAccessToUnit()`, `resolveActiveUnit()`, dan `setActiveUnit()` sehingga pada operasi operasional Arsip Bidang (`archive.unit:required` dan `POST active-unit`):
     - Daftar `pilot_unit_ids` kosong menutup akses baru (`403` JSON / redirect error pada web).
     - Unit di luar `pilot_unit_ids` atau unit yang belum diaktivasi (`activated_at === null`) ditolak dan dicatat di `archive_events` (`pilot_unit_denied`).
     - Penugasan yang dicabut atau unit yang dikeluarkan dari `pilot_unit_ids` langsung memutus sesi pada permintaan berikutnya.

### 3.4 Batasan Perubahan
- Tidak menambah atau mengubah file migrasi.
- Tidak mengubah perilaku role Superadmin, Admin Aset, OPD, dan KPB pada modul SIPAT, eRANDIS, Bangunan, BPKB, Sertifikat Tanah, dan Surat Penyerahan.
- Tidak mengubah perilaku bawaan `ARSIP_BIDANG_ENABLED=false` dan `ARSIP_BIDANG_PILOT_UNITS=[]`.

### 3.5 Risiko dan Mitigasi
- **Risiko:** Tes A2–A5 sebelumnya hanya menyetel `archives.enabled = true` tanpa `pilot_unit_ids`, sehingga bisa gagal setelah gerbang pilot ditegakkan.
- **Mitigasi:** Perbarui `setUp()` / penyiapan unit pada tes A2–A5 agar secara eksplisit mendaftarkan ID unit pilot yang diuji, dan tambahkan tes khusus untuk membuktikan penolakan saat `pilot_unit_ids` kosong atau unit berada di luar daftar pilot.

### 3.6 Skenario Pengujian Positif dan Negatif
- **Positif:**
  - Hapus OPD kosong berhasil pada skema lama (tanpa tabel `archive_units`), skema parsial (hanya A2), dan skema penuh (A2–A5); `ArchiveTypeQuery` & `ArchiveTypeController` berjalan bersih pada skema sebelum A2/A3.
  - Superadmin dapat menyiapkan unit dan menugaskan anggota sebelum aktivasi, lalu mengaktivasi unit secara eksplisit (`POST units/{unit}/activate`) sehingga `activated_at` terisi dan tercatat di `archive_events`. Pemanggilan aktivasi ulang bersifat idempoten (tidak menimpa timestamp awal).
  - Admin Arsip pada unit yang sudah diaktivasi dan masuk `pilot_unit_ids` (dengan `enabled=true`) mendapat HTTP 200; saat `enabled=false`, `activated_at` tetap tersimpan.
- **Negatif:**
  - Hapus OPD yang memiliki `archive_units` ditolak pada skema baru meskipun `ARSIP_BIDANG_ENABLED=false`.
  - Membuka halaman dashboard/katalog pada unit yang belum diaktivasi (`activated_at = null`) **tidak mengisi `activated_at` secara otomatis** dan menolak akses operasional (`403` / terkunci).
  - Non-Superadmin (`admin`, `admin_arsip`, `opd`, `kpb`) ditolak saat mencoba memanggil `POST units/{unit}/activate`.
  - Admin Arsip pada unit aktif namun `pilot_unit_ids` kosong ditolak (`403` JSON / redirect error pada web).
  - Admin Arsip mencoba memilih atau mengakses unit di luar `pilot_unit_ids` ditolak (`403`) dan tercatat di `archive_events`.
  - Sesi aktif yang penugasannya dicabut atau unitnya dihapus dari `pilot_unit_ids` langsung ditolak pada permintaan berikutnya.

### 3.7 Kriteria Kelulusan Terukur
- `ArchiveSchemaCompatibilityTest` dan `ArchivePilotUnitGateTest` lulus 100%.
- Seluruh suite arsip & eLABEL lulus 100% pada MySQL (serta tanpa tambahan kegagalan dibanding baseline sebelum A0 pada SQLite, dengan pemisahan eksplisit kendala bawaan SQLite); tidak ada assertion yang dikurangi.

### 3.8 Strategi Rollback yang Aman (R3)
- Selaras dengan prosedur penghentian pada [eksekusi-arsip-bidang.md](eksekusi-arsip-bidang.md): jika terjadi kendala pascarilis A5.1-A, **bekukan tulisan/worker baru**, set `ARSIP_BIDANG_ENABLED=false` dan kosongkan `ARSIP_BIDANG_PILOT_UNITS=`, lalu cabut sesi `admin_arsip`.
- **Dilarang menurunkan kode ke versi lama** yang tidak memiliki guard skema, tidak mengenal `admin_arsip`, atau membuka kembali akses unit di luar pilot. Pertahankan kolom `activated_at` dan seluruh tabel/data yang sudah terbentuk; perbaikan dilakukan dengan *forward-fix* yang kompatibel.

### 3.9 Checklist Validasi Auditor Independen (A5.1-A)
- [ ] `OpdController::destroy()` & `truncate()` diverifikasi pada simulasi skema sebelum A2, parsial A2, dan penuh A2–A5.
- [ ] OPD yang memiliki `archive_units` tetap tidak dapat dihapus saat `ARSIP_BIDANG_ENABLED=false`.
- [ ] `ArchiveTypeController` & `ArchiveTypeQuery` aman pada skema sebelum A2/A3.
- [ ] `activated_at` tidak pernah terisi otomatis saat halaman dibuka; hanya terisi lewat tindakan aktivasi eksplisit Superadmin yang idempoten dan tercatat di `archive_events`.
- [ ] Persiapan unit & penugasan anggota tetap dapat dilakukan Superadmin sebelum unit diaktivasi.
- [ ] `ARSIP_BIDANG_ENABLED=true` dengan `ARSIP_BIDANG_PILOT_UNITS=` menolak akses katalog & operasi unit; unit di luar pilot dan sesi dicabut ditolak seketika serta tercatat di audit.

---

## 4. A5.1-B — Isolasi Arsip Dinamis Lama, Keamanan File dan Otorisasi Dokumen Sensitif (P0)

### 4.1 Tujuan dan Akar Permasalahan
- **Akar masalah #3 (Temuan Audit 3):** Grup rute dinamis lama (`routes/elabel.php:191`) menggunakan tabel bersama (`archive_items`, `archive_boxes`, `archive_loans`, `archive_types`). `ArchiveItemController`, `ArchiveBoxController`, `ArchiveLoanController`, dan `DynamicArchiveService` lama belum memblokir objek yang sudah dialihkan ke unit pilot (`unit_id !== null` atau milik unit ber-`activated_at`). Selain itu, `DynamicArchiveService::updateItem()` dan `deleteItem()` menghapus file fisik sebelum transaksi database berhasil commit, serta tidak memeriksa apakah file masih direferensikan dokumen/versi lain.
- **Akar masalah #4 (Temuan Audit 4):** `ArchiveOperationsController` (baris 57, 115, 205, 248, 316) menyaring `unit_id` tanpa menerapkan filter visibilitas dokumen sensitif (`ArchiveCatalogQuery::visibleTo`) dan tanpa memverifikasi ability spesifik pada tindakan persetujuan/penolakan/pengembalian/pemulihan. `ArchiveSummaryQuery` (baris 44–53) menghitung semua dokumen unit (termasuk sensitif tanpa grant) serta mencampur layanan `scan_digital` dan `pinjam_fisik`.
- **Tujuan:** Memutus celah bypass melalui endpoint dinamis lama, mengamankan siklus penghapusan berkas fisik secara mutlak, dan menyamakan penegakan izin dokumen sensitif per ability di seluruh daftar, riwayat, detail, tindakan, dan ringkasan.

### 4.2 Daftar File Terdampak
- `app/Services/Elabel/DynamicArchiveService.php`
- `app/Services/Elabel/Dynamic/ArchiveTypeQuery.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveTypeController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveItemController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveBoxController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveLoanController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveOperationsController.php`
- `app/Services/Elabel/Dynamic/ArchiveSummaryQuery.php`
- `app/Services/Elabel/Dynamic/ArchiveFileService.php`
- `app/Http/Controllers/Elabel/ElabelDashboardController.php`
- `tests/Feature/ArchiveLegacyIsolationTest.php` *(baru)*
- `tests/Feature/ArchiveSensitiveOperationsTest.php` *(baru)*

### 4.3 Langkah Implementasi Teknis
1. **Isolasi menyeluruh jalur Arsip Dinamis lama dari objek yang sudah beralih ke unit (R2):**
   - Pastikan seluruh pemeriksaan kolom `unit_id` pada jalur lama dilindungi guard `Schema::hasColumn(..., 'unit_id')` agar tetap berjalan mulus pada skema sebelum migrasi A2/A3.
   - Pada `ArchiveTypeController`, `ArchiveTypeQuery` (jalur global lama), `ArchiveItemController`, `ArchiveBoxController`, dan `ArchiveLoanController`:
     - **Daftar & ekspor (`index`, `export`):** hanya menampilkan data lama (`whereNull('unit_id')`, atau untuk `loans` via `whereHas('item', fn ($q) => $q->whereNull('unit_id'))`). Pada `ArchiveTypeQuery` mode global (`$unitId === null`), kecualikan jenis arsip milik unit yang sudah beralih bila kolom `unit_id` tersedia.
     - **Seluruh operasi baca/tulis/unduh (`create`, `store`, `show`, `edit`, `update`, `destroy`, `label`, `viewPdf`, `downloadAttachment`, `approve`, `reject`, `markReturned`):** tolak dengan `403` (atau redirect error yang jelas) jika objek target memiliki `unit_id !== null` atau terkait unit yang sudah memiliki `activated_at`—**termasuk saat `ARSIP_BIDANG_ENABLED=false`**.
     - **Validasi referensi antarobjek pada `store`/`update` jalur lama:** tolak bila `archive_type_id` atau `archive_box_id` atau `archive_item_id` yang dikirimkan menunjuk ke objek ber-`unit_id !== null` (mencegah penyisipan item/box/loan lama ke dalam jenis/box/item milik unit pilot).
   - Jalur khusus BPKB, Sertifikat Tanah, dan Surat Penyerahan tidak diubah sama sekali.
2. **Keamanan penghapusan berkas fisik (Pengamanan Tambahan #1):**
   - Tambahkan helper `ArchiveFileService::safeDeleteUnreferencedFile(string $disk, string $path): bool` yang hanya menghapus berkas fisik jika path tidak lagi direferensikan oleh baris mana pun pada `archive_items.file_scan_pdf` maupun `archive_attachments.file_path`.
   - Di `DynamicArchiveService::updateItem()` dan `deleteItem()`:
     - Jangan hapus file fisik sebelum `DB::transaction()` commit.
     - Kumpulkan daftar kandidat file lama, lalu daftarkan penghapusan melalui `DB::afterCommit(fn () => ...)` menggunakan `safeDeleteUnreferencedFile()`.
     - Jangan pernah menyentuh baris `archive_attachments` yang memiliki `verified_at !== null` (versi berkas baru A4).
3. **Penyamaan filter & otorisasi dokumen sensitif (Pengamanan Tambahan #2):**
   - Di `ArchiveOperationsController`:
     - `movementsIndex`, `servicesIndex`, `returnsIndex`, `exitsIndex`: saring relasi `item` menggunakan `ArchiveCatalogQuery::applyVisibilityScope($q, $user, $unit)` sehingga dokumen sensitif tanpa grant `view_metadata` tidak pernah muncul.
     - `activityIndex`: untuk event yang subjeknya `ArchiveItem`, `ArchiveAttachment`, `ArchiveLoan`, `ArchiveMovement`, atau `ArchiveExit`, saring agar hanya menampilkan event dari item yang diizinkan `view_metadata` bagi pengguna tersebut (dan tidak pernah menampilkan payload sensitif dokumen yang ditolak).
     - Otorisasi eksplisit per ability pada setiap tindakan:
       - `movementsStore`, `exitItem`, `restoreExit`: wajib `Gate::authorize('edit', $item)` (bukan hanya `view_metadata`).
       - `servicesStore`, `servicesApprove`, `servicesReject`, `servicesReturned`: wajib `Gate::authorize('loan', $item)` (dan tidak ada eskalasi dari `view_metadata`).
   - Di `ArchiveSummaryQuery::forUnit(?ArchiveUnit $unit, ?User $user = null)`:
     - Terima `$user` dan gunakan `ArchiveCatalogQuery::visibleTo($user, $unit)` untuk menghitung `documents_count`, `digital_complete_count`, dan `digital_missing_count`.
     - Pisahkan `active_physical_loans_count` (`jenis_layanan = 'pinjam_fisik'`, `status_persetujuan = 'approved'`) dan `pending_scan_requests_count` (`jenis_layanan = 'scan_digital'`, `status_persetujuan = 'pending'`), keduanya tersaring hanya untuk item yang `visibleTo($user, $unit)`.

### 4.4 Batasan Perubahan
- Tidak menghapus rute lama (27 rute dinamis lama tetap terdaftar untuk kompatibilitas data non-unit).
- Tidak mengubah aturan akses, tabel, atau file milik BPKB, Sertifikat Tanah, dan Surat Penyerahan.
- Tidak mengubah UI Blade di luar penyesuaian label ringkasan pinjaman fisik vs scan pada `dashboard-unit.blade.php`.

### 4.5 Risiko dan Mitigasi
- **Risiko:** Query penyaringan `activityIndex` untuk banyak event bisa menimbulkan N+1 query bila tidak dioptimalkan.
- **Mitigasi:** Gunakan subquery / join terindeks atau daftar ID item sensitif yang dibatasi pada unit aktif agar jumlah query tetap konstan (*O(1)* query per halaman).

### 4.6 Skenario Pengujian Positif dan Negatif
- **Positif:**
  - Data lama (`unit_id = null`) tetap dapat dibuka, dibuat, diubah, diekspor, dan diunduh di jalur dinamis lama oleh Superadmin/Admin Aset (baik pada skema lama maupun skema baru).
  - Dua petugas pada satu unit: Petugas 1 (punya grant `view_metadata` + `loan`) melihat dokumen rahasia di katalog, daftar layanan, dan dapat menyetujui pinjaman; ringkasan dashboard memisahkan angka pinjaman fisik dan permintaan scan.
  - Penghapusan file pada pembaruan/hapus item lama yang commit dan tidak direferensikan baris lain membersihkan file fisik setelah commit.
- **Negatif:**
  - Seluruh operasi jalur dinamis lama (`types`, `items`, `boxes`, `loans`: `index`, `store`, `show`, `edit`, `update`, `destroy`, `export`, `viewPdf`, `downloadAttachment`, `approve`, `reject`, `markReturned`) menolak objek ber-`unit_id` maupun referensi antarobjek lintas unit (`archive_type_id`/`archive_box_id`/`archive_item_id` milik unit), baik saat fitur hidup maupun mati.
  - Simulasi rollback transaksi pada `DynamicArchiveService::updateItem()`/`deleteItem()` mempertahankan seluruh file fisik asli dan seluruh versi berkas utuh 100%.
  - File yang masih direferensikan oleh item atau versi lain **tidak dihapus** oleh `safeDeleteUnreferencedFile()` meskipun transaksi commit.
  - Petugas 2 (satu unit, tanpa grant) mendapat total `0` pada `movements`, `services`, `returns`, `exits`, `reports/activity`, dan `ArchiveSummaryQuery` untuk dokumen rahasia tersebut.
  - Petugas dengan grant **hanya `view_metadata`** ditolak `403` saat mencoba `download`, `edit`, `move`, `exit`, `restore`, `servicesStore`, `servicesApprove`, `servicesReject`, atau `servicesReturned`.

### 4.7 Kriteria Kelulusan Terukur
- `ArchiveLegacyIsolationTest` dan `ArchiveSensitiveOperationsTest` lulus 100%.
- Seluruh suite arsip & eLABEL lulus 100% pada MySQL (tanpa tambahan kegagalan dibanding baseline sebelum A0 pada SQLite, dengan pemisahan eksplisit kendala bawaan SQLite) dan tanpa pengurangan assertion.

### 4.8 Strategi Rollback yang Aman (R3)
- **Dilarang mengembalikan kode ke versi lama** sebelum A5.1-B apabila tindakan tersebut membuka kembali akses jalur dinamis lama terhadap objek yang sudah dialihkan (`unit_id !== null`) atau mengembalikan perilaku hapus file sebelum commit yang membahayakan berkas berversi.
- Sesuai prosedur penghentian dan pemulihan pada [eksekusi-arsip-bidang.md](eksekusi-arsip-bidang.md): jika terjadi gangguan, hentikan tulisan & worker Arsip Bidang, matikan sakelar (`ARSIP_BIDANG_ENABLED=false`), cabut sesi `admin_arsip`, **pertahankan blokir jalur dinamis lama dan proteksi file**, lalu lakukan *forward-fix* atau pemulihan selektif dari salinan backup terisolasi setelah rekonsiliasi transaksi.

### 4.9 Checklist Validasi Auditor Independen (A5.1-B)
- [ ] Seluruh operasi jalur dinamis lama (`ArchiveTypeController`, `ArchiveTypeQuery`, `ArchiveItemController`, `ArchiveBoxController`, `ArchiveLoanController`) termasuk `store`, `update`, `delete`, `export`, `download`, dan validasi referensi antarobjek menolak objek ber-`unit_id` saat fitur aktif maupun nonaktif.
- [ ] Query `unit_id` di jalur lama aman pada database sebelum migrasi A2/A3.
- [ ] Rollback transaksi `DynamicArchiveService` tidak menghapus file lama atau versi berkas A4.
- [ ] File yang masih direferensikan baris lain tidak terhapus meskipun transaksi commit.
- [ ] Dua petugas satu unit dengan grant berbeda memperoleh hasil daftar, riwayat, ringkasan, dan respons tindakan yang terisolasi akurat.
- [ ] Pemegang `view_metadata` saja ditolak `403` pada unduh, ubah, pindah, pinjam/setujui/kembalikan, keluar, dan pulih.
- [ ] `ArchiveSummaryQuery` membedakan pinjaman fisik dan layanan scan.

---

## 5. A5.1-C — Navigasi dan Penyelesaian Seluruh UI Web A3–A5 (P1)

### 5.1 Tujuan dan Akar Permasalahan
- **Akar masalah #5 (Temuan Audit 5):** Guard `@if` pada `sidebar.blade.php` (baris 291), `horizontal-topbar.blade.php` (baris 94), dan `bottom-nav.blade.php` (baris 213) belum menyertakan `admin_arsip` untuk blok Manajemen Arsip, sehingga menu yang dibangun `ArchiveNavigation` tidak tampil di halaman `admin_arsip`. Selain itu, `AppServiceProvider.php` (baris 64) belum meneruskan ID unit aktif ke `ArchiveNavigation::groups(...)`.
- **Akar masalah #6 (Temuan Audit 6):** Formulir HTML `catalog/create.blade.php` belum merender input `metadata[...]` sesuai versi skema jenis arsip (misalnya kolom wajib `tujuan` pada Surat Tugas) maupun pilihan `folder_id` (Map). Selain itu, beberapa aksi A3–A5 (penerbitan versi di Form Builder, pembuatan box pada unit & rak, unggah versi baru & pengelolaan grants di detail dokumen, pengajuan layanan di halaman layanan, serta pengeluaran dokumen) belum tersedia lengkap di formulir HTML.
- **Tujuan:** Memastikan seluruh alur operasional pilot (U01–U05) dapat dijalankan end-to-end dari antarmuka web desktop dan seluler tanpa injeksi data lewat model/JSON, sekaligus menjaga isolasi penuh katalog khusus dari `admin_arsip`.

### 5.2 Daftar File Terdampak
- `resources/views/layouts/partials/sidebar.blade.php`
- `resources/views/layouts/partials/horizontal-topbar.blade.php`
- `resources/views/layouts/partials/bottom-nav.blade.php`
- `app/Providers/AppServiceProvider.php`
- `app/Services/Elabel/ArchiveNavigation.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveCatalogController.php`
- `app/Http/Controllers/Elabel/Dynamic/ArchiveLocationController.php` *(penambahan manajemen box unit & rak bila diperlukan via endpoint unit-scoped)*
- `app/Http/Controllers/Elabel/Dynamic/ArchiveFormBuilderController.php`
- `routes/elabel.php` & `app/Http/Middleware/RestrictAdminArsip.php` *(hanya jika perlu rute unit-scoped create box/type dari UI)*
- `resources/views/elabel/dashboard-unit.blade.php`
- `resources/views/elabel/dynamic/catalog/create.blade.php`
- `resources/views/elabel/dynamic/catalog/show.blade.php`
- `resources/views/elabel/dynamic/forms/index.blade.php`
- `resources/views/elabel/dynamic/operations/services.blade.php`
- `resources/views/elabel/dynamic/operations/exits.blade.php`
- `tests/Feature/ArchiveWebWorkflowTest.php` *(baru)*

### 5.3 Langkah Implementasi Teknis
1. **Perbaikan navigasi `admin_arsip` & konteks unit (Pengamanan Tambahan #3):**
   - Pada `sidebar.blade.php`, `horizontal-topbar.blade.php`, dan `bottom-nav.blade.php`: tampilkan blok Manajemen Arsip saat `!empty($archiveGroups)` (dan pastikan non-arsip seperti SIPAT, Bangunan, eRANDIS, Master Data, dan Pengaturan Sistem disembunyikan bagi `admin_arsip` pada ketiga tampilan).
   - Di `AppServiceProvider::boot()`, pada `View::composer('layouts.app')`: resolusi unit aktif via `ArchiveUnitContext::resolveActiveUnit(request(), request()->user())` (hanya bila tabel `archive_units` tersedia & fitur aktif) lalu teruskan `$activeUnit?->id` ke `$navigation->groups(request(), $view->getData(), $activeUnit?->id)`.
   - Verifikasi `ArchiveNavigation` tetap mengembalikan `can_access_special = false` untuk `admin_arsip` sehingga BPKB, Sertifikat, Surat Penyerahan, Smart Scanner, OCR, dan BPKB Keluar **tidak pernah muncul** di HTML `admin_arsip`.
2. **Penyelesaian seluruh formulir UI A3–A5 (Bootstrap 5 Navy/Slate, SweetAlert2 tunggal, tanpa auto-submit agresif):**
   - **Registrasi Arsip (`catalog/create.blade.php`):** Render kolom `metadata[name]` dinamis (text, textarea, number, date, select, checkbox) berdasarkan `latestVersion->schema_fields` dari jenis arsip terpilih (mendukung `?type_id=...` server-side maupun pergantian dinamis via JS), serta dropdown `folder_id` (Map) yang tersaring sesuai Box terpilih.
   - **Detail Dokumen (`catalog/show.blade.php`):** Tambahkan form edit metadata (`PATCH catalog/{item}` dengan hidden `lock_version` dan kolom sesuai `typeVersion` asal), form unggah versi baru berkas (`POST items/{item}/versions`), panel & form pengelolaan hak per objek (`PUT items/{item}/grants` khusus yang berizin `manageGrants`), serta tombol/form keluarkan arsip (`POST items/{item}/exit` dengan alasan wajib).
   - **Form Builder (`forms/index.blade.php`):** Tambahkan form tambah jenis arsip unit (bila belum ada) dan form penerbitan versi baru (`POST types/{type}/versions`) dengan input kolom dinamis (`name`, `label`, `type`, `required`, `options`) serta pratinjau skema.
   - **Box Unit & Rak (`locations/boxes.blade.php` atau integrasi di Menu 11):** Sediakan formulir pembuatan box pada unit aktif yang memilih jenis arsip unit, rak, tingkat (`shelf_no`), dan kapasitas bawaan dari `ArchiveStorageSetting`.
   - **Layanan Arsip (`operations/services.blade.php`):** Tambahkan form pengajuan permohonan baru (`POST services` untuk `pinjam_fisik` / `scan_digital` dengan input `due_on` dan `keperluan`).
   - **Dashboard Unit (`dashboard-unit.blade.php`):** Tambahkan tautan cepat terotorisasi ke *Tambah Arsip*, *Seluruh Arsip*, *Layanan Arsip*, dan *Pemindahan Arsip* saat unit aktif terpilih.

### 5.4 Batasan Perubahan
- Tidak menyentuh layout atau fungsionalitas halaman BPKB, Sertifikat Tanah, Surat Penyerahan, SIPAT, eRANDIS, dan Bangunan.
- Tidak memasang inline `onsubmit="return confirm(...)"` pada form `.delete-confirm`.
- Tidak mengubah CSS di luar `resources/sass/`.

### 5.5 Risiko dan Mitigasi
- **Risiko:** `View::composer('layouts.app')` terpanggil di halaman non-arsip termasuk halaman publik/login atau skema lama sebelum migrasi A2.
- **Mitigasi:** Hanya panggil `ArchiveUnitContext` bila `auth()->check()`, fitur aktif, dan `Schema::hasTable('archive_units')` bernilai true; bungkus fallback aman agar halaman lain tidak pernah gagal render.

### 5.6 Skenario Pengujian Positif dan Negatif
- **Positif:**
  - `admin_arsip` pada unit pilot melihat blok **Manajemen Arsip** (Tambah Arsip, Seluruh Arsip, Ruangan, Rak, Map, Layanan, Keluar, Riwayat) pada sidebar, topbar, dan mobile bottom-nav.
  - Alur web end-to-end tanpa injeksi model: buat jenis Surat Tugas (kolom wajib `tujuan`) → terbitkan v2 → buat ruangan/rak/box/map → buka `GET register?type_id=...` dan pastikan input `name="metadata[tujuan]"` hadir di HTML → submit form registrasi → buka detail → unggah v2 → ajukan & setujui pinjaman → kembalikan → keluarkan → pulihkan.
- **Negatif:**
  - HTML halaman `admin_arsip` (sidebar, topbar, mobile) **tidak memuat** tautan Katalog BPKB, Katalog Sertifikat, Surat Penyerahan, SIPAT, eRANDIS, Bangunan, Master Data, maupun Pengaturan Sistem.
  - OPD dan KPB tetap tidak melihat menu Manajemen Arsip di ketiga navigasi.
  - Submit form registrasi tanpa mengisi kolom wajib `metadata[tujuan]` gagal validasi dan mempertahankan input aman (`old()`).

### 5.7 Kriteria Kelulusan Terukur
- `ArchiveWebWorkflowTest` lulus 100% (mencakup seluruh alur HTML form dari pembuatan jenis hingga pemulihan).
- `ArchiveNavigationTest` diperluas mencakup `admin_arsip` pada ketiga navigasi dan lulus 100%.
- `npm run build` sukses bersih tanpa error Vite/SCSS.

### 5.8 Strategi Rollback yang Aman
- Kembalikan perubahan Blade, `AppServiceProvider`, dan `ArchiveNavigation`. Saat `ARSIP_BIDANG_ENABLED=false`, seluruh tampilan menu baru otomatis tersembunyi.

### 5.9 Checklist Validasi Auditor Independen (A5.1-C)
- [ ] Sidebar, topbar, dan mobile bottom-nav merender grup Manajemen Arsip bagi `admin_arsip` tanpa satu pun tautan katalog khusus atau modul non-arsip.
- [ ] `AppServiceProvider` meneruskan ID unit aktif ke `ArchiveNavigation::groups(...)` dengan aman pada skema lama dan baru.
- [ ] `catalog/create.blade.php` merender input `metadata[...]` sesuai versi skema dan pilihan Map.
- [ ] Seluruh aksi A3–A5 (terbit versi, buat box di rak, unggah versi, atur grants, ajukan layanan, keluarkan arsip) tersedia dan lulus uji dari formulir HTML.

---

## 6. A5.1-D — Backup, Inventarisasi dan Regresi Akhir (P1)

### 6.1 Tujuan dan Akar Permasalahan
- **Akar masalah #7 (Temuan Audit 7):** `ArchiveBackupAndRestoreProofTest.php` (baris 47) mengharapkan direktori `storage/app/private/dynamic` sudah ada sebelum tes berjalan, sehingga gagal pada salinan bersih. Selain itu, uji pemulihan bawaan masih merakit ZIP/tabel buatan sendiri alih-alih juga menguji perintah `backup:run` Spatie dan impor SQL aktual terisolasi.
- **Akar masalah Inventaris (Catatan Audit):** Setelah A4, berkas utama terbaru dirujuk oleh `archive_items.file_scan_pdf` sekaligus `archive_attachments.file_path` (milik `archive_item_id` yang sama). `DynamicArchiveInventory` menganggapnya sebagai `shared_references` (`has_issues=true`), sehingga berisiko menjadi *false positive* syarat aktivasi.
- **Tujuan:** Menjadikan seluruh tes 100% mandiri/berulang pada salinan bersih, membedakan referensi kompatibilitas satu dokumen dari referensi bersama lintas dokumen pada `archive:inventory`, dan menjalankan regresi menyeluruh A0–A5.

### 6.2 Daftar File Terdampak
- `app/Services/Elabel/DynamicArchiveInventory.php`
- `app/Console/Commands/ArchiveInventoryCommand.php`
- `tests/Feature/ArchiveInventoryCommandTest.php`
- `tests/Feature/ArchiveBackupAndRestoreProofTest.php`
- `docs/elabel/eksekusi-arsip-bidang.md`
- `AI_HANDOVER.md`
- `PROJECT_MASTER.md`

### 6.3 Langkah Implementasi Teknis
1. **Pemisahan referensi kompatibilitas vs referensi lintas dokumen di `DynamicArchiveInventory`:**
   - Saat mengelompokkan referensi per path ternormalisasi, hitung jumlah **`archive_item_id` unik** yang merujuk path tersebut:
     - Jika hanya merujuk **1 `archive_item_id` yang sama** (yaitu pasangan sah `archive_items.file_scan_pdf` + `archive_attachments.file_path` pada dokumen tersebut), masukkan ke metrik informasional `compatibility_mirrored_references` dan **JANGAN** masukkan ke `shared_references` atau menaikkan `has_issues`.
     - Jika merujuk **> 1 `archive_item_id` berbeda** (atau > 1 baris pada tabel yang sama untuk path identik), tetap laporkan sebagai `shared_references` dengan `has_issues = true`.
   - Perbarui tampilan ringkasan `ArchiveInventoryCommand` untuk menampilkan kedua metrik secara jelas tanpa mengubah sifat baca-saja (tidak pernah menghapus file otomatis).
2. **Perbaikan keterulangan `ArchiveBackupAndRestoreProofTest` & Syarat Wajib U06 Aktual (R4):**
   - Hilangkan asumsi bahwa `storage/app/private/dynamic` sudah ada sebelum tes dimulai: uji secara eksplisit bahwa memicu `CommandStarting('backup:run', ...)` membentuk direktori tersebut bila belum ada, lalu verifikasi direktori tersedia.
   - **Syarat wajib kelulusan akhir U06 (pengujian `--only-files` saja tidak cukup):**
     - Jalankan perintah `backup:run` Spatie aktual pada salinan/koneksi database dan disk backup terisolasi di `/tmp` yang mencakup **dump database penuh beserta seluruh berkas** (`public`, `private/elabel`, `private/dynamic`) dengan konfigurasi ter-cache (`config:cache`).
     - Lakukan **restore SQL aktual** hasil dump ke database kedua yang terisolasi.
     - Bandingkan **seluruh isi tabel** (jumlah tabel dan SHA-256 dump isi tabel yang diurutkan antara database sumber dan database hasil restore).
     - Verifikasi ukuran byte dan checksum **SHA-256** hasil ekstraksi untuk **dua versi berkas dokumen dinamis** (`v1` & `v2`), arsip dinamis lama beserta lampiran, serta **ketiga katalog khusus (BPKB, Sertifikat Tanah, dan Surat Penyerahan)**.
3. **Regresi & Validasi Akhir A0–A5 (R5):**
   - Jalankan seluruh suite pengujian arsip & eLABEL (termasuk `ArchiveInventoryCommandTest`, `ArchiveBackupAndRestoreProofTest`, `ElabelSpecialArchiveProtectionTest`, `ElabelAccessControlTest`, dan seluruh tes A5.1-A/B/C/D) pada database uji terisolasi, `config:cache`, `npm run build`, dan `git diff --check`.
   - Pisahkan secara eksplisit masalah bawaan SQLite dari regresi baru, dan verifikasi **nol tambahan kegagalan** dibandingkan baseline sebelum A0 serta **100% lulus pada suite arsip & eLABEL di MySQL**.
   - Perbarui status checklist di `docs/elabel/eksekusi-arsip-bidang.md`, `AI_HANDOVER.md`, dan `PROJECT_MASTER.md`.

### 6.4 Batasan Perubahan
- Tidak pernah menjalankan `backup:clean` atau mengubah arsip backup di `storage/app/backups`.
- Tidak mengubah data atau berkas pada database dan storage production.
- Tidak melanjutkan ke A6 atau mengubah `ARSIP_BIDANG_ENABLED` di `.env` production.

### 6.5 Risiko dan Mitigasi
- **Risiko:** Tes `backup:run` yang menggunakan disk/temporary directory bawaan berisiko menulis ke `storage/app/backups` atau `storage/app/backup-temp`.
- **Mitigasi:** Override `config('filesystems.disks.backups.root')`, `config('backup.backup.temporary_directory')`, dan `config('backup.backup.source.files.include')` secara ketat ke direktori sementara unik di `sys_get_temp_dir()` dan bersihkan di blok `finally`.

### 6.6 Skenario Pengujian Positif dan Negatif
- **Positif:**
  - `ArchiveInventoryCommandTest`: dokumen A4 yang menyimpan path sama di `archive_items.file_scan_pdf` dan `archive_attachments.file_path` pada `archive_item_id` yang sama menghasilkan `shared_references = 0`, `compatibility_mirrored_references = 1`, dan `has_issues = false`.
  - `ArchiveBackupAndRestoreProofTest` lulus pada salinan kerja bersih tanpa persiapan direktori manual sebelumnya.
- **Negatif:**
  - Dua dokumen berbeda (`item_id` berbeda) yang merujuk path file yang sama tetap ditandai `shared_references = 1` dan `has_issues = true`.
  - Pengujian backup terisolasi tidak meninggalkan file apa pun di `storage/app/backups`.

### 6.7 Kriteria Kelulusan Terukur (R4 & R5)
- `ArchiveInventoryCommandTest` dan `ArchiveBackupAndRestoreProofTest` lulus 100% pada run pertama di salinan kerja bersih tanpa prasyarat manual.
- Uji **U06 aktual** (Spatie `backup:run` database + file dengan konfigurasi ter-cache → restore SQL ke database kedua terisolasi → kecocokan seluruh isi tabel via SHA-256 + kecocokan ukuran & SHA-256 dua versi file dinamis dan ketiga katalog khusus) lulus 100%.
- Seluruh tes baru A5.1-A/B/C/D lulus 100%, seluruh tes arsip & eLABEL pada **MySQL** lulus 100%, nol tambahan kegagalan dibanding baseline sebelum A0, masalah bawaan SQLite dipisahkan secara eksplisit, dan tidak ada pengurangan assertion.
- `php artisan config:cache && php artisan config:clear`, `npm run build`, dan `git diff --check` lulus 100%.

### 6.8 Strategi Rollback yang Aman
- Perubahan hanya pada layanan baca-saja `DynamicArchiveInventory`, perintah CLI inventaris, dan berkas pengujian/dokumentasi—tidak ada dampak runtime terhadap transaksi aplikasi.

### 6.9 Checklist Validasi Auditor Independen (A5.1-D)
- [ ] `ArchiveBackupAndRestoreProofTest` lulus pada run pertama di salinan bersih `/tmp`.
- [ ] `php artisan archive:inventory` setelah registrasi A4 membedakan salinan kompatibilitas satu dokumen (`has_issues=false`) dari referensi lintas dokumen (`has_issues=true`).
- [ ] Uji U06 aktual (Spatie `backup:run` database + file, restore SQL ke DB kedua terisolasi, kecocokan SHA-256 seluruh tabel, 2 versi file dinamis, dan 3 katalog khusus) lulus 100% — tidak hanya `--only-files`.
- [ ] Uji U05 (2 koneksi MySQL), U07 (hash 3 katalog khusus), dan U10 (toggle fitur) lulus 100% tanpa temuan P0/P1.
- [ ] Seluruh tes arsip & eLABEL pada MySQL lulus 100%, nol regresi dibanding baseline sebelum A0, dan tidak ada assertion yang dikurangi.
- [ ] Keputusan akhir auditor dan pemilik sistem dicatat sebelum aktivasi pilot Bidang Aset atau memulai Paket A6.
