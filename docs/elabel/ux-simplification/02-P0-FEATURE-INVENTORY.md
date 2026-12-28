# P0 — Inventaris Lengkap Fitur Manajemen Arsip Bidang

Dokumen ini memetakan seluruh **26 fitur wajib** pada ruang lingkup P0 ditambah **3 fitur tambahan aktual** yang ditemukan dalam kode (`29 fitur` total) berdasarkan inspeksi langsung `routes/elabel.php`, `app/Http/Controllers/Elabel/`, `app/Services/Elabel/`, `app/Policies/Elabel/Dynamic/`, `resources/views/elabel/`, dan `tests/Feature/`.

---

## Ringkasan Cakupan Teknis

- **Rute Arsip Bidang (`archive.feature`):** `107` rute + `1` rute pintu masuk bersama `elabel.dashboard` = **108 rute**.
- **Rute Terpisah di Luar Ruang Lingkup Operasional Arsip Bidang:** `27` rute Legacy Dynamic (`elabel/dynamic/{types,boxes,items,loans}*`) dan `80` rute 3 Arsip Khusus (BPKB, Sertifikat Tanah, Surat Penyerahan, Peminjaman BPKB).
- **Middleware Inti Arsip Bidang:** `auth`, `archive.feature[:sub]`, `archive.schema[:stage]`, `role:...`, `archive.unit:required`, serta middleware global `RestrictAdminArsip` untuk peran `admin_arsip`.

---

## Matriks Inventaris Fitur (F01 – F29)

### F01. Dashboard Arsip Bidang
- **Tujuan:** Menyajikan beranda kerja per unit aktif (pencarian cepat, aksi cepat, antrean pekerjaan, ringkasan penyimpanan, dan tautan laporan).
- **Route:** `GET /elabel/dynamic/dashboard` (`elabel.dynamic.dashboard`), serta `GET /elabel/dashboard` (`elabel.dashboard`) khusus untuk `admin_arsip`.
- **Controller:** `ElabelDashboardController@dynamicDashboard`, `ElabelDashboardController@index` (cabang `ADMIN_ARSIP`).
- **Service:** `ArchiveSummaryQuery`, `ArchiveUnitContext`, `ArchiveFeatureFlag`, `ArchiveSchemaReadiness`.
- **Blade:** `resources/views/elabel/dashboard-unit.blade.php`.
- **JavaScript terkait:** Tidak ada skrip khusus halaman (hanya form GET/POST standar).
- **Policy & Middleware:** `auth`, `archive.feature` (pada `dynamic.dashboard`), `role:superadmin,admin,admin_arsip`, `RestrictAdminArsip`.
- **Tabel DB terkait:** `archive_units`, `archive_unit_users`, `archive_items`, `archive_item_grants`, `archive_loans`, `archive_boxes`, `archive_inventories`.
- **Feature flag:** `archives.enabled` (`ARSIP_BIDANG_ENABLED`) + `pilot_unit_ids`; sub-bagian mengikuti `batch`, `inventory`, `reports`.
- **Ketergantungan:** `ArchiveCatalogQuery` (visibilitas & `applyMissingDigitalScope`).
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveReportTest`, `ArchivePilotUnitGateTest`, `ArchiveOperationalTimeTest`, `ArchiveRoleBoundaryTest`, `ArchiveUxV3P1ConsistencyTest`.
- **Potensi dampak redesign UX:** **TINGGI (P1 & P2)** — Perubahan pintu masuk dashboard, pemisahan statistik vs antrean tugas, penambahan hitungan pinjaman fisik pending, dan pembedaan skema belum siap vs belum ada unit.

### F02. Pemilihan Unit Aktif
- **Tujuan:** Menetapkan dan mengganti unit pengelola arsip aktif pada sesi pengguna dengan validasi ulang penugasan & pilot di server.
- **Route:** `POST /elabel/dynamic/active-unit` (`elabel.dynamic.active-unit`).
- **Controller:** `ArchiveUnitController@selectActiveUnit`.
- **Service:** `ArchiveUnitContext`, `ArchiveEventLogger`.
- **Blade:** `resources/views/elabel/dashboard-unit.blade.php` (pemilih awal), `resources/views/elabel/dynamic/partials/unit-header-bar.blade.php` (pemilih header lintas halaman).
- **JavaScript terkait:** Skrip inline proteksi draf formulir di `unit-header-bar.blade.php` (event `arsip:form-dirty`, `arsip:form-submitting`, `arsip:form-submit-failed`, `arsip:form-clean`).
- **Policy & Middleware:** `auth`, `archive.feature`, `archive.schema:operational`, `role:superadmin,admin,admin_arsip`, `SelectActiveArchiveUnitRequest`.
- **Tabel DB terkait:** `archive_units`, `archive_unit_users`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Seluruh fitur operasional Arsip Bidang (`archive.unit:required` / `ResolveArchiveUnit`).
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveUnitAccessTest`, `ArchivePilotUnitGateTest`, `ArchiveUxV3P4OperatorConvenienceTest`, `ArchiveUxV31RevisionTest`, `tests/js/arsip-unit-draft-guard.test.mjs`.
- **Potensi dampak redesign UX:** **SEDANG (P1 & P2)** — Penambahan tautan kembali ke beranda unit pada `unit-header-bar.blade.php` wajib mempertahankan seluruh proteksi draf JS dan mekanisme `reselectRequired`.

### F03. Katalog dan Pencarian
- **Tujuan:** Menampilkan, memfilter, mencari, dan mengekspor CSV daftar dokumen terotorisasi unit aktif, termasuk antrean `Belum Digitalisasi` (`?digital=missing`).
- **Route:** `GET /elabel/dynamic/catalog` (`catalog.index`), `GET /elabel/dynamic/catalog/search` (`catalog.search`), `GET /elabel/dynamic/catalog/export` (`catalog.export`), `GET /elabel/dynamic/catalog/{item}` (`catalog.show`), `PATCH /elabel/dynamic/catalog/{item}` (`catalog.update`).
- **Controller:** `ArchiveCatalogController@index`, `search`, `exportCsv`, `show`, `update`.
- **Service:** `ArchiveCatalogQuery`, `ArchiveRegistrationService`, `ArchiveEventLogger`.
- **Blade:** `catalog/index.blade.php`, `catalog/show.blade.php`, `catalog/partials/quick-view-modal-body.blade.php`, `catalog/partials/show-operation-modals.blade.php`.
- **JavaScript terkait:** `resources/js/arsip-remote-select.js` (konsumen `catalog.search`), skrip inline Lihat Ringkas & Unggah Scan Cepat di `catalog/index.blade.php`, skrip modal & pratinjau di `catalog/show.blade.php`.
- **Policy & Middleware:** `ArchiveItemPolicy` (`viewMetadata`, `edit`, `loan`, `readFile`, `download`, `preview`), `archive.unit:required`.
- **Tabel DB terkait:** `archive_items`, `archive_types`, `archive_type_versions`, `archive_boxes`, `archive_folders`, `archive_attachments`, `archive_item_grants`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Lokasi fisik, layanan, versi file, izin sensitif, berkas kegiatan.
- **Role:** `superadmin`, `admin`, `admin_arsip` (tunduk pada grant untuk dokumen sensitif).
- **Pengujian otomatis:** `ArchiveRegistrationTest`, `ArchiveGrantTest`, `ArchiveWebWorkflowTest`, `ArchiveUxRevisionV2Test`, `ArchiveUxV3P1ConsistencyTest`, `ArchiveUxV3P4OperatorConvenienceTest`, `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **TINGGI (P4)** — Prioritas informasi lokasi & status pinjaman, pemisahan tombol `Keluarkan Arsip`, perbaikan bug duplikasi `show-operation-modals` (`UX-P0-010`) dan `#modalCatalogQuickView` (`UX-P0-011`).

### F04. Registrasi Arsip
- **Tujuan:** Mendaftarkan satu dokumen baru (fisik, elektronik, atau fisik & digital) lengkap dengan metadata dinamis, lokasi penyimpanan, tingkat akses, dan file digital.
- **Route:** `GET /elabel/dynamic/register` (`register.create`), `POST /elabel/dynamic/register` (`register.store`).
- **Controller:** `ArchiveCatalogController@create`, `store`.
- **Service:** `ArchiveRegistrationService`, `ArchiveFileService`, `ArchiveBoxQuery`, `ArchiveEventLogger`.
- **Blade:** `resources/views/elabel/dynamic/catalog/create.blade.php`.
- **JavaScript terkait:** Skrip inline ~700 baris di `create.blade.php` (render metadata dinamis, aturan 3 bentuk dokumen, filter ruangan/rak/tingkat/box/map, refresh AJAX `location_options`, gate map hilang, konfirmasi ganti jenis).
- **Policy & Middleware:** `RegisterArchiveItemRequest`, `ArchiveBoxPolicy` (tautan kelola box), `archive.unit:required`.
- **Tabel DB terkait:** `archive_items`, `archive_types`, `archive_type_versions`, `archive_boxes`, `archive_folders`, `archive_rooms`, `archive_racks`, `archive_attachments`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Jenis arsip & versi formulir, box/map fisik, penyimpanan file privat.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveRegistrationTest`, `ArchiveRegistrationLocationTest`, `ArchivePostCommitFileSafetyTest`, `ArchiveUxRevisionV2Test`.
- **Potensi dampak redesign UX:** **TINGGI (P3 & P6)** — Pembagian formulir bertahap (identitas, penyimpanan, tinjauan) tanpa memecah endpoint `register.store`, penambahan peringatan dokumen sensitif, dan penjagaan mode tanpa JS.

### F05. Kategori dan Jenis Arsip Dinamis
- **Tujuan:** Menampilkan daftar kategori/jenis arsip unit (tampilan baca) dan membuat jenis arsip baru.
- **Route:** `GET /elabel/dynamic/categories` (`categories.index`), `POST /elabel/dynamic/forms/types` (`forms.types.store`).
- **Controller:** `ArchiveFormBuilderController@categoriesIndex`, `storeType`.
- **Service:** `ArchiveTypeQuery`, `ArchiveTypeVersionService`.
- **Blade:** `categories/index.blade.php`, `forms/index.blade.php`.
- **JavaScript terkait:** Skrip form builder di `forms/index.blade.php`.
- **Policy & Middleware:** `ArchiveTypePolicy`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_types`, `archive_type_versions`, `archive_items`, `archive_boxes`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Prasyarat utama registrasi, box, impor massal, dan retensi JRA.
- **Role:** `superadmin`, `admin`, `admin_arsip` (pada unit aktif).
- **Pengujian otomatis:** `ArchiveTypeVersionTest`, `ArchiveFormBuilderValidationTest`, `ArchiveBmdSeederTest`.
- **Potensi dampak redesign UX:** **SEDANG (P1, P3, P6)** — Penyesuaian label navigasi & petunjuk prasyarat saat jenis arsip belum tersedia.

### F06. Metadata dan Versi Formulir
- **Tujuan:** Menerbitkan versi skema kolom metadata dinamis (`schema_fields`) yang immutable per jenis arsip agar dokumen lama tetap mengikuti versi skema saat terdaftar.
- **Route:** `GET /elabel/dynamic/forms` (`forms.index`), `POST /elabel/dynamic/types/{type}/versions` (`types.versions.store`).
- **Controller:** `ArchiveFormBuilderController@formsIndex`, `publishVersion`.
- **Service:** `ArchiveTypeVersionService`, `ArchiveEventLogger`.
- **Blade:** `resources/views/elabel/dynamic/forms/index.blade.php`.
- **JavaScript terkait:** Skrip builder kolom dinamis di `forms/index.blade.php`.
- **Policy & Middleware:** `ArchiveTypePolicy@publishVersion`, `PublishArchiveTypeVersionRequest`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_types`, `archive_type_versions`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Registrasi, detail/sunting metadata, impor massal per versi.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveTypeVersionTest`, `ArchiveFormBuilderValidationTest`.
- **Potensi dampak redesign UX:** **RENDAH (P1 & P6)** — Label `Jenis & Form Builder` / `Kelola Jenis Arsip` dan bantuan contoh isian.

### F07. Ruangan, Rak, Tingkat, Box, dan Map
- **Tujuan:** Mengelola hierarki lokasi penyimpanan fisik unit (`Ruangan → Rak → Tingkat → Box → Map`) termasuk pengaturan lokasi box lama (*Atur Lokasi*).
- **Route:** `rooms.{index,store,update,destroy}` (4 rute), `racks.{index,store,update}` (3 rute), `unit-boxes.{index,store,location}` (3 rute), `folders.{index,store,update}` (3 rute) — total **13 rute**.
- **Controller:** `ArchiveLocationController`.
- **Service:** `ArchiveStorageService`, `ArchiveBoxQuery`, `ArchiveEventLogger`.
- **Blade:** `locations/rooms.blade.php`, `locations/racks.blade.php`, `locations/boxes.blade.php`, `locations/folders.blade.php`, `locations/partials/create-modal-script.blade.php`.
- **JavaScript terkait:** `create-modal-script.blade.php` (*Simpan & Tambah Lagi*, reset draf nyata, modal Atur Lokasi & tingkat rak).
- **Policy & Middleware:** `ArchiveBoxPolicy`, `StoreArchiveRoomRequest`, `StoreArchiveRackRequest`, `StoreArchiveFolderRequest`, `UpdateArchiveBoxLocationRequest`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_rooms`, `archive_racks`, `archive_boxes`, `archive_folders`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Registrasi fisik, pemindahan, cetak label, stock opname, pemulihan arsip keluar.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveLocationTest`, `ArchiveBoxLocationTest`, `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **SEDANG (P5)** — Penyederhanaan pencarian box/map dan alur prasyarat dari halaman registrasi.

### F08. Cetak Label
- **Tujuan:** Mencetak label QR & informasi lokasi untuk satu box atau hingga 50 box sekaligus.
- **Route:** `GET /elabel/dynamic/labels` (`labels.index`), `GET /elabel/dynamic/labels/print/{box}` (`labels.print-single`), `GET /elabel/dynamic/labels/print-batch` (`labels.print-batch`).
- **Controller:** `ArchiveLocationController@labelsIndex`, `printBoxLabel`, `printBatchLabels`.
- **Service:** `ArchiveQrCodeService`, `ArchiveBoxQuery`, `ArchiveStorageService`.
- **Blade:** `locations/labels.blade.php`, `locations/label-print.blade.php`.
- **JavaScript terkait:** Seleksi checkbox batch & cetak browser (`window.print()`).
- **Policy & Middleware:** `ArchiveBoxPolicy@printLabel`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_boxes`, `archive_racks`, `archive_rooms`, `archive_storage_settings`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Box fisik, konfigurasi penyimpanan, QR Stock Opname.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveBoxLabelAndPrivacyTest`, `ArchiveBoxLocationTest`.
- **Potensi dampak redesign UX:** **RENDAH** — Tetap dapat diakses lewat tab lokal Penyimpanan Fisik.

### F09. Penyimpanan Fisik dan Elektronik
- **Tujuan:** Menegakkan aturan 3 bentuk dokumen (`fisik`: box wajib, berkas opsional; `elektronik`: berkas wajib, tanpa box; `keduanya`: box & berkas wajib) di registrasi, katalog, detail, pemindahan, layanan, dan pemulihan.
- **Route:** Terintegrasi pada `register.*`, `catalog.*`, `movements.*`, `services.*`, `exits.*`.
- **Controller:** `ArchiveCatalogController`, `ArchiveOperationsController`.
- **Service:** `ArchiveRegistrationService`, `ArchiveCatalogQuery`, `ArchiveLoanService`, `ArchiveMovementService`, `ArchiveExitService`.
- **Blade:** `catalog/create.blade.php`, `catalog/index.blade.php`, `catalog/show.blade.php`, `operations/services.blade.php`, `operations/exits.blade.php`.
- **JavaScript terkait:** Toggle kolom box/file di `create.blade.php`, pencegahan `pinjam_fisik` untuk elektronik di `services.blade.php` & modal.
- **Policy & Middleware:** Validasi di `RegisterArchiveItemRequest` & service backend.
- **Tabel DB terkait:** `archive_items`, `archive_boxes`, `archive_attachments`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Inti lintas seluruh transaksi arsip.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveRegistrationTest`, `ArchiveRegistrationLocationTest`, `ArchiveUxV3P1ConsistencyTest`.
- **Potensi dampak redesign UX:** **TINGGI (P3, P4, P5)** — Aturan tampilan & validasi 3 bentuk harus 100% terjaga dengan dan tanpa JS.

### F10. Upload dan Versi File
- **Tujuan:** Mengunggah, menyimpan privat, melihat daftar versi, mempratinjau (`preview`), dan mengunduh (`download`) berkas digital (PDF/JPG/PNG) dengan versioning non-overwrite dan checksum SHA-256.
- **Route:** `GET /elabel/dynamic/items/{item}/versions` (`items.versions.index`), `POST /elabel/dynamic/items/{item}/versions` (`items.versions.store`), `GET .../download` (`items.versions.download`), `GET .../preview` (`items.versions.preview`).
- **Controller:** `ArchiveCatalogController@versions`, `uploadVersion`, `downloadVersion`, `previewVersion`.
- **Service:** `ArchiveFileService`, `ArchiveEventLogger`.
- **Blade:** `catalog/show.blade.php`, `catalog/index.blade.php` (modal `#modalQuickScanUpload`).
- **JavaScript terkait:** Modal pratinjau privat di `catalog/show.blade.php` dan modal Unggah Scan Cepat di `catalog/index.blade.php`.
- **Policy & Middleware:** `ArchiveItemPolicy` (`viewMetadata`, `readFile`, `download`, `preview`, `edit`), `UploadArchiveVersionRequest`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_attachments`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Disk privat `local` (`storage/app/private/dynamic/`), `ArchiveCatalogQuery::quickScanState()`.
- **Role:** `superadmin`, `admin`, `admin_arsip` (per kemampuan grant untuk dokumen sensitif).
- **Pengujian otomatis:** `ArchiveFileVersionTest`, `ArchivePostCommitFileSafetyTest`, `ArchiveSensitiveOperationsTest`, `ArchiveUxV3P4OperatorConvenienceTest`, `ArchiveUxV31RevisionTest`.
- **Potensi dampak redesign UX:** **SEDANG (P4)** — Penyederhanaan informasi versi file tanpa mengubah batas izin `preview` (`viewMetadata && readFile && download`).

### F11. Impor Data dan Upload Massal
- **Tujuan:** Mengimpor metadata dokumen massal (template → preview → commit/retry/errors), mengunggah banyak scan file non-overwrite (`register_nos[]`), dan memantau/mengunduh ekspor asinkron privat.
- **Route:** `imports.{index,template,preview,commit}`, `batches.{show,errors,retry}`, `uploads.{index,store}`, `exports.{store,download}` — total **11 rute**.
- **Controller:** `ArchiveBatchController`.
- **Service:** `ArchiveBatchImportService`, `ArchiveBulkUploadService`, `ArchiveExportService`, `ArchiveBatchQuery`.
- **Blade:** `imports/index.blade.php`, `imports/show.blade.php`, `imports/_guide-modal.blade.php`, `uploads/index.blade.php`, `uploads/_guide-modal.blade.php`.
- **JavaScript terkait:** `resources/js/arsip-remote-select.js` (pemetaan file ke dokumen), polling status ekspor 5 detik (maks. 2 menit) di `imports/show.blade.php`, XHR upload + event `arsip:form-submitting` di `uploads/index.blade.php`.
- **Policy & Middleware:** `ArchiveBatchPolicy`, `archive.feature:batch`, `archive.schema:batch`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_batches`, `archive_batch_rows`, `archive_items`, `archive_attachments`, `jobs`.
- **Feature flag:** `archives.features.batch` (`ARSIP_BIDANG_BATCH_ENABLED`).
- **Ketergantungan:** Versi formulir, lokasi box, queue worker `arsip-exports`, `catalog.search`.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveBatchTest`, `tests/js/arsip-remote-select.test.mjs`, `tests/js/arsip-unit-draft-guard.test.mjs`.
- **Potensi dampak redesign UX:** **SEDANG (P1 & P2)** — Pemisahan jelas antara Tambah Satu Arsip, Impor Data, dan Unggah Massal pada navigasi lokal & beranda.

### F12. Berkas Kegiatan
- **Tujuan:** Mengelompokkan dokumen-dokumen `archive_items` milik satu kegiatan ke dalam daftar persyaratan (manual atau dari templat) hingga penutupan berkas.
- **Route:** `dossiers.{index,store,show,update,close,search-items}`, `dossiers.entries.{store,update,destroy,link,unlink}` — total **11 rute**.
- **Controller:** `ArchiveDossierController`.
- **Service:** `ArchiveDossierService`, `ArchiveDossierQuery`.
- **Blade:** `dossiers/index.blade.php`, `dossiers/show.blade.php`, `dossiers/partials/guide-modal.blade.php`.
- **JavaScript terkait:** Pencarian AJAX item dengan `AbortController` + `searchSeq` di `dossiers/show.blade.php`.
- **Policy & Middleware:** `ArchiveDossierPolicy`, `archive.feature:dossier`, `archive.schema:dossier`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_dossiers`, `archive_dossier_entries`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.features.dossier` (`ARSIP_BIDANG_DOSSIER_ENABLED`).
- **Ketergantungan:** Independen penuh dari 3 arsip khusus; dapat memakai Templat Berkas Kegiatan (A6.2).
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveDossierTest`.
- **Potensi dampak redesign UX:** **RENDAH–SEDANG (P1, P3, P6)** — Ditawarkan sebagai langkah lanjutan pasca-registrasi & penjelasan pembeda berkas kegiatan vs map fisik.

### F13. Templat Berkas Kegiatan
- **Tujuan:** Mengelola templat daftar persyaratan standar untuk pembuatan Berkas Kegiatan berulang.
- **Route:** `dossier-templates.{index,store,show,update,deactivate}` — total **5 rute**.
- **Controller:** `ArchiveDossierTemplateController`.
- **Service:** `ArchiveDossierTemplateService`.
- **Blade:** `dossier-templates/index.blade.php`.
- **JavaScript terkait:** Form dinamis item persyaratan templat di `dossier-templates/index.blade.php`.
- **Policy & Middleware:** `ArchiveDossierTemplatePolicy`, `archive.feature:dossier_template`, `archive.schema:dossier_template`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_dossier_templates`, `archive_dossier_template_items`, `archive_events`.
- **Feature flag:** `archives.features.dossier_template` (mensyaratkan `dossier` aktif).
- **Ketergantungan:** Berkas Kegiatan (A6.1).
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveDossierTemplateTest`, `ArchiveBmdSeederTest`.
- **Potensi dampak redesign UX:** **RENDAH (P1)** — Tetap di kelompok Katalog & Registrasi dan navigasi lokal Berkas Kegiatan.

### F14. Peminjaman Fisik
- **Tujuan:** Mengajukan, memantau, dan menyaring peminjaman dokumen fisik (dengan jatuh tempo WITA dan pencegahan pinjaman ganda aktif).
- **Route:** `GET /elabel/dynamic/services` (`services.index`), `POST /elabel/dynamic/services` (`services.store`).
- **Controller:** `ArchiveOperationsController@servicesIndex`, `servicesStore`.
- **Service:** `ArchiveLoanService`, `ArchiveCatalogQuery`.
- **Blade:** `operations/services.blade.php`, `catalog/partials/show-operation-modals.blade.php`.
- **JavaScript terkait:** `resources/js/arsip-remote-select.js`, skrip sinkronisasi bentuk/tenggat di `services.blade.php` & modal detail.
- **Policy & Middleware:** `ArchiveItemPolicy@loan`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_loans`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Katalog, status `keluar`, pengembalian, dashboard ringkasan.
- **Role:** `superadmin`, `admin`, `admin_arsip` (tunduk pada grant `loan` untuk dokumen sensitif).
- **Pengujian otomatis:** `ArchiveLoanConcurrencyTest`, `ArchiveOperationalTimeTest`, `ArchiveWebWorkflowTest`, `ArchiveUxRevisionV2Test`, `ArchiveUxV31RevisionTest`, `ArchiveUxV32RevisionTest`.
- **Potensi dampak redesign UX:** **TINGGI (P2, P4, P5)** — Penambahan hitungan `pinjam_fisik` pending di dashboard, perbaikan nilai awal layanan (`UX-P0-003`), pemisahan tombol `Ajukan pinjam fisik` vs `Minta scan` di detail.

### F15. Permintaan Scan Digital
- **Tujuan:** Mengajukan dan memproses permohonan salinan digital (`scan_digital`) tanpa mengubah ketersediaan fisik dan tanpa tenggat pengembalian fisik.
- **Route:** Berbagi `services.index` (`?jenis_layanan=scan_digital`) & `services.store`.
- **Controller:** `ArchiveOperationsController@servicesIndex`, `servicesStore`.
- **Service:** `ArchiveLoanService`.
- **Blade:** `operations/services.blade.php`, `catalog/partials/show-operation-modals.blade.php`.
- **JavaScript terkait:** Penyembunyian field `due_on` saat `scan_digital` dipilih.
- **Policy & Middleware:** `ArchiveItemPolicy@loan`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_loans`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Sama dengan F14.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveLoanConcurrencyTest`, `ArchiveUxV31RevisionTest`, `ArchiveUxV32RevisionTest`.
- **Potensi dampak redesign UX:** **TINGGI (P5)** — Perbaikan bug ternary `services.blade.php` L46 (`UX-P0-003`) dan pengujian dengan/tanpa JS.

### F16. Persetujuan dan Penolakan Layanan
- **Tujuan:** Memproses keputusan `approved` atau `rejected` atas permohonan `pending` dengan catatan opsional (maks. 1.000 karakter) dan penguncian baris anti-keputusan ganda (`409 Conflict`).
- **Route:** `POST /elabel/dynamic/services/{loan}/approve` (`services.approve`), `POST /elabel/dynamic/services/{loan}/reject` (`services.reject`).
- **Controller:** `ArchiveOperationsController@servicesApprove`, `servicesReject`.
- **Service:** `ArchiveLoanService`.
- **Blade:** `operations/services.blade.php` (dialog konfirmasi keputusan).
- **JavaScript terkait:** Modal/dialog keputusan Setujui vs Tolak di `services.blade.php`.
- **Policy & Middleware:** `ArchiveItemPolicy@loan` / unit guard, `archive.unit:required`.
- **Tabel DB terkait:** `archive_loans`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Peminjaman fisik & permintaan scan.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveLoanConcurrencyTest`, `ArchiveUxRevisionV2Test`.
- **Potensi dampak redesign UX:** **SEDANG (P5)** — Mempertahankan ringkasan permohonan, catatan admin, dan perlindungan konkurensi.

### F17. Pengembalian Dokumen
- **Tujuan:** Mencatat pengembalian pinjaman fisik aktif beserta kondisi dokumen (`baik`, `rusak_ringan`, `rusak_berat`) dan catatan pengembalian.
- **Route:** `GET /elabel/dynamic/returns` (`returns.index`), `POST /elabel/dynamic/services/{loan}/returned` (`services.returned`).
- **Controller:** `ArchiveOperationsController@returnsIndex`, `servicesReturned`.
- **Service:** `ArchiveLoanService`.
- **Blade:** `operations/returns.blade.php`.
- **JavaScript terkait:** Konfirmasi & pencegahan klik ganda.
- **Policy & Middleware:** `archive.unit:required`, validasi unit & status `approved`.
- **Tabel DB terkait:** `archive_loans`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Peminjaman fisik aktif; membuka kembali kelayakan pemindahan/pengeluaran.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveLoanConcurrencyTest`, `ArchiveOperationalTimeTest`, `ArchiveWebWorkflowTest`.
- **Potensi dampak redesign UX:** **SEDANG (P2 & P5)** — Akses cepat `Catat pengembalian` dari beranda & menampilkan lokasi penyimpanan ulang pasca-kembali.

### F18. Pemindahan Arsip
- **Tujuan:** Memindahkan dokumen fisik aktif antar box/map dalam unit yang sama dengan validasi kapasitas, jenis arsip, pinjaman aktif, dan catatan riwayat pergerakan.
- **Route:** `GET /elabel/dynamic/movements` (`movements.index`), `POST /elabel/dynamic/movements` (`movements.store`).
- **Controller:** `ArchiveOperationsController@movementsIndex`, `movementsStore`.
- **Service:** `ArchiveMovementService`, `ArchiveBoxQuery`.
- **Blade:** `operations/movements.blade.php`, `catalog/partials/show-operation-modals.blade.php`.
- **JavaScript terkait:** `resources/js/arsip-remote-select.js`, sinkronisasi map tujuan & ringkasan asal → tujuan.
- **Policy & Middleware:** `ArchiveItemPolicy@edit`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_movements`, `archive_items`, `archive_boxes`, `archive_folders`, `archive_loans`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Lokasi box/map, status pinjaman aktif.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveMovementTest`, `ArchiveUxRevisionV2Test`, `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **SEDANG (P5)** — Memperjelas ringkasan asal → tujuan dan pencarian box tujuan.

### F19. Pengeluaran dan Pemulihan Arsip
- **Tujuan:** Mengeluarkan dokumen dari katalog aktif (`lifecycle = keluar`) sambil melepas slot box dan mempertahankan riwayat/file, serta memulihkan kembali ke box valid.
- **Route:** `GET /elabel/dynamic/exits` (`exits.index`), `POST /elabel/dynamic/items/{item}/exit` (`items.exit`), `POST /elabel/dynamic/exits/{exit}/restore` (`exits.restore`).
- **Controller:** `ArchiveOperationsController@exitsIndex`, `exitItem`, `restoreExit`.
- **Service:** `ArchiveExitService`.
- **Blade:** `operations/exits.blade.php`, `catalog/show.blade.php`, `catalog/partials/show-operation-modals.blade.php`.
- **JavaScript terkait:** Modal `#modalRestoreExit` di `exits.blade.php`, modal `#modalShowExitItem` di detail.
- **Policy & Middleware:** `ArchiveItemPolicy@edit`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_exits`, `archive_items`, `archive_boxes`, `archive_folders`, `archive_loans`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Pinjaman fisik aktif (dilarang keluar saat dipinjam), kapasitas box saat pulih.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveExitTest`, `ArchiveUxV3P1ConsistencyTest`, `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **TINGGI (P4)** — Memindahkan tombol `Keluarkan Arsip` ke menu tindakan lanjutan agar tidak tertukar dengan peminjaman (`UX-P0-004`).

### F20. Stock Opname
- **Tujuan:** Melakukan pemeriksaan fisik isi box arsip (scan QR/kode box, verifikasi ditemukan/hilang/salah box, deteksi drift isi box, penutupan sesi).
- **Route:** `inventories.{index,resolve-box,store,show,lines.update,unexpected-found,search-misplaced,acknowledge-box-drift,close}` — total **9 rute**.
- **Controller:** `ArchiveInventoryController`.
- **Service:** `ArchiveInventoryService`, `ArchiveInventoryQuery`.
- **Blade:** `inventories/index.blade.php`, `inventories/show.blade.php`, `inventories/_guide-modal.blade.php`.
- **JavaScript terkait:** Scanner QR/resolve box & pencarian dokumen salah tempat.
- **Policy & Middleware:** `ArchiveInventoryPolicy`, `archive.feature:inventory`, `archive.schema:inventory`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_inventories`, `archive_inventory_lines`, `archive_boxes`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.features.inventory` (`ARSIP_BIDANG_INVENTORY_ENABLED`).
- **Ketergantungan:** Box fisik, memblokir perubahan lokasi box saat sesi terbuka.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveInventoryTest`, `ArchiveBoxLocationTest`.
- **Potensi dampak redesign UX:** **SEDANG (P1 & P5)** — Penyederhanaan label menjadi *"Cek Fisik Arsip (Stock Opname)"* tanpa mengubah rute/kontrak.

### F21. Laporan Terpadu Arsip
- **Tujuan:** Menyajikan dan mengekspor (PDF/Excel/CSV via batch/stream) laporan Rekapitulasi Arsip, Laporan Penyimpanan, dan Laporan Peminjaman.
- **Route:** `reports.{items,items.export,storage,storage.export,loans,loans.export}` — total **6 rute**.
- **Controller:** `ArchiveReportController`.
- **Service:** `ArchiveReportQuery`, `ArchiveReportExportService`.
- **Blade:** `reports/items.blade.php`, `reports/storage.blade.php`, `reports/loans.blade.php`, `reports/pdf-layout.blade.php`, `reports/_guide-modal.blade.php`.
- **JavaScript terkait:** Filter standar & pemicu ekspor.
- **Policy & Middleware:** `archive.feature:reports`, `archive.schema:operational`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_items`, `archive_boxes`, `archive_rooms`, `archive_racks`, `archive_loans`, `archive_item_grants`.
- **Feature flag:** `archives.features.reports` (`ARSIP_BIDANG_REPORTS_ENABLED`).
- **Ketergantungan:** Visibilitas dokumen sensitif (`ArchiveCatalogQuery`).
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveReportTest`.
- **Potensi dampak redesign UX:** **RENDAH (P1 & P2)** — Penataan pintasan di beranda dan navigasi lokal.

### F22. Retensi dan JRA
- **Tujuan:** Mengelola aturan Jadwal Retensi Arsip (masa aktif/inaktif, nasib akhir, persetujuan aturan) serta evaluasi, penahanan hukum (*legal hold*), keputusan penyusutan, dan bukti keputusan.
- **Route:** `retention-rules.{index,store,approve}`, `retention-reviews.{index,evaluate,hold,release-hold,decision,evidence}` — total **9 rute**.
- **Controller:** `ArchiveRetentionController`.
- **Service:** `ArchiveRetentionService`, `ArchiveRetentionQuery`.
- **Blade:** `retentions/rules.blade.php`, `retentions/reviews.blade.php`, `retentions/_guide-modal.blade.php`.
- **JavaScript terkait:** Form modal/interaksi tinjauan retensi.
- **Policy & Middleware:** `ArchiveRetentionPolicy` (`approveRule` khusus `superadmin`/`admin`), `archive.feature:retention`, `archive.schema:retention`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_retention_rules`, `archive_retention_reviews`, `archive_items`, `archive_events`.
- **Feature flag:** `archives.features.retention` (`ARSIP_BIDANG_RETENTION_ENABLED`).
- **Ketergantungan:** Jenis arsip; independen dari sakelar laporan (`reports`).
- **Role:** `superadmin`, `admin` (termasuk `approveRule`), `admin_arsip` (buat aturan & tinjau/putuskan sesuai policy, tidak bisa `approveRule`).
- **Pengujian otomatis:** `ArchiveRetentionTest`, `ArchiveUxV3P2LocalNavigationTest`, `ArchiveUxV3P3FiveGroupNavigationTest`.
- **Potensi dampak redesign UX:** **RENDAH (P1 & P6)** — Penjelasan singkatan JRA (*Jadwal Retensi Arsip*).

### F23. Riwayat Aktivitas Unit
- **Tujuan:** Menampilkan log audit seluruh transaksi dan kejadian Arsip Bidang pada unit aktif.
- **Route:** `GET /elabel/dynamic/reports/activity` (`reports.activity`).
- **Controller:** `ArchiveOperationsController@activityIndex`.
- **Service:** `ArchiveEventLogger`.
- **Blade:** `operations/activity.blade.php`.
- **JavaScript terkait:** Filter standar.
- **Policy & Middleware:** `archive.unit:required`, terisolasi per `unit_id`.
- **Tabel DB terkait:** `archive_events`, `users`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids` (tetap aktif meski `reports` mati).
- **Ketergantungan:** Seluruh service penulis `ArchiveEventLogger`.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveWebWorkflowTest`, `ArchiveUxV3P2LocalNavigationTest`.
- **Potensi dampak redesign UX:** **RENDAH** — Tetap pada kelompok Laporan & Retensi.

### F24. Hak Akses Dokumen Sensitif (Per Objek)
- **Tujuan:** Mengatur izin eksplisit per petugas (`view_metadata`, `read_file`, `download`, `edit`, `loan`) beserta masa berlaku (`expires_at`), proteksi konflik 2 tab (`grant_snapshot_token`), dan tahap tinjauan pencabutan tanpa JS.
- **Route:** `PUT /elabel/dynamic/items/{item}/grants` (`items.grants.sync`), `GET /elabel/dynamic/sensitive-grants` (`sensitive-grants.index` khusus `superadmin`).
- **Controller:** `ArchiveCatalogController@syncGrants`, `sensitiveGrantsIndex`.
- **Service:** `ArchiveGrantService`, `ArchiveEventLogger`.
- **Blade:** `catalog/sensitive-grants.blade.php`, `catalog/show.blade.php`, `catalog/partials/grant-review-card.blade.php`.
- **JavaScript terkait:** Modal `#modalManageSensitiveGrant` & live diff ringkasan perubahan di `sensitive-grants.blade.php` & `show.blade.php`.
- **Policy & Middleware:** `ArchiveItemPolicy@manageGrants` (`rahasia`/`sangat_rahasia` khusus `superadmin`; `terbatas` untuk `superadmin`/`admin`/`admin_arsip` dalam unit), `SyncArchiveItemGrantsRequest`, `role:superadmin` pada `sensitive-grants.index`.
- **Tabel DB terkait:** `archive_item_grants`, `archive_items`, `archive_unit_users`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** Katalog, detail, versi file, layanan, laporan.
- **Role:** `superadmin` (penuh + halaman konsolidasi `sensitive-grants`), `admin`/`admin_arsip` (hanya `manageGrants` untuk `terbatas` pada detail yang sudah dapat dilihat).
- **Pengujian otomatis:** `ArchiveGrantTest`, `ArchiveSensitiveOperationsTest`, `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **TINGGI (P3, P4, P6)** — Wajib menambahkan edukasi konsekuensi sensitif saat registrasi (`UX-P0-009`) tanpa melemahkan proteksi V4.1–V4.3.

### F25. Pengaturan Penyimpanan
- **Tujuan:** Mengatur konfigurasi penyimpanan unit (batas ukuran unggahan efektif, preferensi/format penyimpanan unit).
- **Route:** `GET /elabel/dynamic/storage-settings` (`storage-settings.index`), `PUT /elabel/dynamic/storage-settings` (`storage-settings.update`).
- **Controller:** `ArchiveStorageSettingController@index`, `update`.
- **Service:** `ArchiveStorageService`, `ArchiveEventLogger`.
- **Blade:** `settings/storage.blade.php`.
- **JavaScript terkait:** Tidak ada skrip kompleks.
- **Policy & Middleware:** `UpdateArchiveStorageSettingRequest`, `archive.unit:required`.
- **Tabel DB terkait:** `archive_storage_settings`, `archive_events`.
- **Feature flag:** `archives.enabled` + `pilot_unit_ids`.
- **Ketergantungan:** `config/archives.php` (`max_upload_bytes`, `allowed_mimes`), `ArchiveFileService`.
- **Role:** `superadmin`, `admin`, `admin_arsip`.
- **Pengujian otomatis:** `ArchiveLocationTest`, `ArchiveFileVersionTest`.
- **Potensi dampak redesign UX:** **RENDAH (P1)** — Penyesuaian label `Konfigurasi Penyimpanan` → `Pengaturan Penyimpanan`.

### F26. Unit dan Penugasan Pengguna
- **Tujuan:** Membuat/mengubah unit pengelola arsip, menugaskan/mencabut anggota (`admin`/`admin_arsip`), dan melakukan aktivasi eksplisit unit (`activated_at`).
- **Route:** `units.{index,store,update,members,members.sync}` (`archive.schema:preparation`), `units.activate` (`archive.schema:operational`) — total **6 rute**.
- **Controller:** `ArchiveUnitController`.
- **Service:** `ArchiveUnitService`, `ArchiveEventLogger`.
- **Blade:** `units/index.blade.php`.
- **JavaScript terkait:** Modal/form manajemen unit & anggota.
- **Policy & Middleware:** `ArchiveUnitPolicy`, `role:superadmin`, `StoreArchiveUnitRequest`, `UpdateArchiveUnitRequest`, `SyncArchiveUnitMembersRequest`.
- **Tabel DB terkait:** `archive_units`, `archive_unit_users`, `opds`, `users`, `archive_events`.
- **Feature flag:** `archives.enabled`.
- **Ketergantungan:** `Opd` (master OPD terpadu), `User`.
- **Role:** **Eksklusif `superadmin`**.
- **Pengujian otomatis:** `ArchiveUnitAccessTest`, `ArchivePilotUnitGateTest`, `ArchiveSchemaCompatibilityTest`, `ArchiveUxV31RevisionTest`.
- **Potensi dampak redesign UX:** **RENDAH** — Tetap khusus Superadmin; pesan ketiadaan unit di dashboard perlu membedakan penugasan vs aktivasi vs pilot.

---

## Fitur Tambahan yang Ditemukan di Kode Aktual

### F27. Lihat Ringkas Dokumen (Quick View 4-Tab)
- **Tujuan:** Membuka ringkasan cepat dokumen (tab Informasi, Lokasi Fisik, Dokumen, Riwayat) langsung dari tabel/kartu katalog tanpa berpindah halaman.
- **Route:** `GET /elabel/dynamic/catalog/{item}?format=quick_view` (`catalog.show`).
- **Controller:** `ArchiveCatalogController@show` (cabang `format=quick_view`).
- **Blade:** `catalog/partials/quick-view-modal-body.blade.php` & `#modalCatalogQuickView` di `catalog/index.blade.php`.
- **JavaScript terkait:** `AbortController` + `quickViewSeq` di `catalog/index.blade.php`.
- **Policy & Middleware:** `ArchiveItemPolicy` (`viewMetadata`, `readFile`, `download`), mencatat `sensitive_metadata_viewed`.
- **Pengujian otomatis:** `ArchiveUxV41ModalRevisionTest`.
- **Potensi dampak redesign UX:** **SEDANG (P4)** — Memperbaiki penempatan `#modalCatalogQuickView` agar keluar dari `<form method="GET">` (`UX-P0-011`).

### F28. Panduan Pengguna PDF (Admin Arsip & Superadmin)
- **Tujuan:** Menyediakan dokumen panduan operasional PDF langsung dari katalog; panduan Superadmin disajikan via rute privat (`Cache-Control: private, no-store`).
- **Route:** `GET /elabel/dynamic/manual/superadmin` (`elabel.dynamic.manual.superadmin`) & aset publik `public/docs/panduan-pengguna-admin-arsip.pdf`.
- **Policy & Middleware:** `role:superadmin` untuk manual Superadmin.
- **Potensi dampak redesign UX:** **SEDANG (P8)** — Wajib diperbarui pada fase P8 agar selaras dengan label dan alur UI akhir.

### F29. Legacy Universal Dynamic Archive Engine (Terpisah)
- **Tujuan:** Mesin arsip dinamis versi lama sebelum Arsip Bidang (`types`, `boxes`, `items`, `loans` tanpa `archive.feature` maupun `unit_id`).
- **Route:** `27` rute pada `routes/elabel.php` L290–333 (`elabel.dynamic.{types,boxes,items,loans}.*`).
- **Controller:** `ArchiveTypeController`, `ArchiveBoxController`, `ArchiveItemController`, `ArchiveLoanController`.
- **Blade:** `resources/views/elabel/dynamic/{types,boxes,items,loans}/*.blade.php` (`11` berkas).
- **Role:** `superadmin`, `admin` (`ArchiveTypeController` khusus `superadmin`); diblokir untuk `admin_arsip` oleh `RestrictAdminArsip`.
- **Pengujian otomatis:** `ArchiveLegacyIsolationTest`, `ElabelAccessControlTest`.
- **Potensi dampak redesign UX:** **TIDAK BOLEH DIUBAH (Kategori C)** — Tetap terisolasi agar URL/data lama tidak terganggu.
