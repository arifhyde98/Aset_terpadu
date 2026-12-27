# Desain teknis restrukturisasi Arsip Dinamis

**[Rilis production 26 Desember 2026](audit/2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. [UAT A9 selesai pada 27 Desember 2026](audit/2026-12-27-implementasi-ux-arsip-bidang-v4.md#penutupan-uat-a9) atas keputusan pemilik.

Dokumen ini mendampingi [spesifikasi fungsi](../../resources/features/arsip-bidang/requirements.md), [paket kerja](eksekusi-arsip-bidang.md), [laporan audit A0–A5](audit-arsip-bidang-a0-a5.md), dan [rancangan hardening A5.1](hardening-arsip-bidang-a5.1.md). Seluruh nama baru di bawah adalah target implementasi. Acuan awal ialah commit 57231d8, [migration dinamis](../../database/migrations/2026_09_02_000001_create_dynamic_archives_tables.php) dan [rute eLABEL](../../routes/elabel.php). Bandingkan skema aktual lingkungan tujuan sebelum menulis migration.

## Peta kode

| Lokasi saat ini | Keputusan dan tanggung jawab |
|---|---|
| [DynamicArchiveService](../../app/Services/Elabel/DynamicArchiveService.php) | Pertahankan antarmuka selama transisi. Pindahkan isi bertahap ke ArchiveRegistrationService, ArchiveFileService, ArchiveStorageService dan ArchiveLoanService di app/Services/Elabel/Dynamic. Satu aksi tulis memiliki satu pemilik transaksi. |
| [Model](../../app/Models/Elabel/Dynamic) dan [controller dinamis](../../app/Http/Controllers/Elabel/Dynamic) | Pertahankan nama dan relasi awal. Controller Laravel 12 HasMiddleware mengotorisasi aksi dan memanggil service. Form Request di app/Http/Requests/Elabel/Dynamic. Policy di app/Policies/Elabel/Dynamic dengan pemetaan eksplisit dan tes registrasi. |
| [ArchiveNavigation](../../app/Services/Elabel/ArchiveNavigation.php), [provider](../../app/Providers/AppServiceProvider.php), [observer](../../app/Observers/ArchiveTypeObserver.php) | Gunakan satu pembangun navigasi per permintaan, terima konteks unit dan kemampuan, pecah metode per kelompok. Pindahkan pengambilan jenis ke ArchiveTypeQuery. Pertahankan menu lama saat kategori gagal. |
| [Rute](../../routes/elabel.php), [CheckRole](../../app/Http/Middleware/CheckRole.php), [bootstrap](../../bootstrap/app.php) | Tambah middleware pembatas Admin Arsip di lapisan yang meliputi seluruh permintaan terautentikasi termasuk API. Tambah ResolveArchiveUnit hanya untuk operasi dinamis. Jangan mengubah perilaku global role lain. Policy tetap diperlukan setelah pemeriksaan rute. |
| [UserRole](../../app/Enums/UserRole.php), [kelola akun](../../app/Http/Controllers/Admin/UserController.php), [beranda](../../app/Http/Controllers/HomeController.php) | Periksa semua match enum, validasi create/update, form role, login dan redirect. Hindari loop home ke dashboard. Pisahkan penugasan dari users.opd_id yang dapat dikosongkan controller. |
| [Dashboard](../../app/Http/Controllers/Elabel/ElabelDashboardController.php), [Blade dinamis](../../resources/views/elabel/dynamic) | Gunakan ArchiveSummaryQuery dengan konteks izin yang sama seperti ArchiveCatalogQuery. Batasi pengambilan data di database sebelum agregasi. Jangan menjalankan query lama lalu menyembunyikan hasil lewat Blade. |
| Controller BPKB, sertifikat, surat penyerahan dan service file khusus | Tetap menggunakan alur semula. Jika diperlukan, buat pembaca khusus yang memanggil jalur baca terotorisasi. Tidak ada observer baru yang menulis ke tabel khusus. |

## ERD inti

```mermaid
erDiagram
    opds ||--o{ archive_units : menaungi
    users ||--o{ archive_unit_users : ditugaskan
    archive_units ||--o{ archive_unit_users : memiliki
    archive_units ||--o{ archive_types : mengelola
    archive_types ||--o{ archive_type_versions : menerbitkan
    archive_type_versions ||--o{ archive_items : mendefinisikan
    archive_types ||--o{ archive_boxes : mengelompokkan
    archive_units ||--o{ archive_rooms : memiliki
    archive_rooms ||--o{ archive_racks : memuat
    archive_racks ||--o{ archive_boxes : menyimpan
    archive_boxes ||--o{ archive_folders : memuat
    archive_boxes o|--o{ archive_items : menampung
    archive_folders o|--o{ archive_items : merinci
    opds o|--o{ archive_items : asal
    archive_items ||--o{ archive_attachments : memiliki
    archive_items ||--o{ archive_loans : dilayani
    archive_items ||--o{ archive_movements : dipindahkan
    archive_items ||--o{ archive_exits : dikeluarkan
    archive_items ||--o{ archive_item_grants : dibatasi
    archive_dossiers ||--o{ archive_dossier_entries : merangkum
    archive_items o|--o{ archive_dossier_entries : dirujuk
```

## Kontrak migration

Nama tabel berawalan `archive_` disingkat pada tabel di bawah. Semua tabel baru memakai id bigint, timestamps, dan indeks FK. ID relasi bertipe sama dengan PK induk. Kode dan status varchar(50), nomor register varchar(100), nama varchar(255), catatan text, waktu timestamp, tanggal date, nilai terstruktur JSON. Tanda ? berarti nullable, U berarti unique gabungan. Gunakan RESTRICT untuk induk yang digunakan. Referensi aktor historis nullable SET NULL dengan snapshot identitas seperlunya. Arsip, riwayat dan versi tidak boleh hilang saat akun dinonaktifkan.

| Paket | Tabel | Kolom dan batasan kunci |
|---|---|---|
| A2 | units | opd_id → opds, kode, nama, active boolean, activated_at?, U(opd_id,kode). Cegah penghapusan OPD yang memiliki unit dan jelaskan dependensinya pada layar admin. |
| A2 | unit_users | unit_id → units, user_id → users, assigned_by, assigned_at, revoked_at?, U(unit_id,user_id). Penugasan ulang memperbarui baris dan mencatat peristiwa. |
| A2 | events | unit_id?, actor_id?, action, subject_type, subject_id, request_id, old_data JSON?, new_data JSON?, occurred_at. Indeks (unit_id,occurred_at,id). Catat penugasan, baca sensitif, unduh, ekspor dan perubahan tanpa isi file atau kredensial. |
| A3 | types, boxes, items yang ada | Tambah unit_id → units secara nullable dahulu. Pertahankan types.kode unik global selama URL dan jalur lama masih bergantung padanya. Nonaktifkan jenis terpakai. |
| A3 | type_versions | archive_type_id → types, version int, schema_fields JSON, published_at, published_by, U(archive_type_id,version). Versi terbit tidak diubah. types.schema_fields menjadi salinan kompatibilitas versi terkini dalam transaksi yang sama. |
| A3 | rooms, racks, folders | rooms(unit_id,kode,nama,active), racks(room_id,kode,levels int,active), folders(archive_box_id,kode,nama,active). U(induk,kode) pada masing-masing. |
| A3 | boxes yang ada | rack_id → racks, shelf_no int, active boolean. Pertahankan nomor_box, barcode_code, lokasi_rak dan kapasitas_maksimal. U(unit_id,nomor_box), U(barcode_code) setelah cek konflik. Lokasi lama dipertahankan selama pemetaan. |
| A3 | storage_settings | unit_id unik, capacity_default int positif, label_format, max_upload_bytes bigint. Batas sistem berlaku jika lebih ketat. |
| A4 | items yang ada | register_no, type_version_id → type_versions, folder_id? → folders, medium, access_level, lifecycle, registered_at, lock_version int. U(unit_id,register_no). Indeks (unit_id,archive_type_id,tahun_dokumen,id), (unit_id,lifecycle,id), (unit_id,nomor_dokumen). Pertahankan metadata, status fisik, opd_id asal dan archive_box_id. |
| A4 | attachments yang ada | Gunakan untuk file utama dan pendukung. Tambah kind, logical_key varchar(100), version int, disk, mime, checksum char(64), uploaded_by, verified_at?. U(archive_item_id,logical_key,version). Gunakan file_path dan file_size lama. Versi terkini ialah versi terverifikasi tertinggi per kunci. |
| A4 | item_grants | archive_item_id → items, user_id → users, ability varchar(50), granted_by, expires_at?, revoked_at?, U(archive_item_id,user_id,ability). Akses tak boleh melebihi izin role dan unit. |
| A5 | loans yang ada | Tambah due_on?, returned_at?, returned_by?, return_condition?. Jangan menebak arti tanggal_kembali historis. Indeks (archive_item_id,jenis_layanan,status_persetujuan), (status_persetujuan,due_on). |
| A5 | movements, exits | movements(archive_item_id,from_box_id,to_box_id,from_folder_id?,to_folder_id?,actor_id,moved_at,reason). exits(archive_item_id,reason,location_snapshot JSON,exited_at,exited_by,restored_at?,restored_by?). FK lokasi ke boxes dan folders. |
| A6.1 | dossiers, dossier_entries | **Keputusan final (independen tanpa katalog khusus):** `dossiers(unit_id,kode,nama,tahun,keterangan?,responsible_user_id?,status,access_level,created_by?,closed_by?,closed_at?,lock_version)`, `U(unit_id,kode)`. `entries(dossier_id,archive_item_id?,expected_label,required,sort_order,created_by?)`, `U(dossier_id,archive_item_id)`. **Tanpa** `special_source` dan `special_id`; sumber eksklusif `archive_items` pada unit yang sama. |
| A6.3 | inventories, inventory_lines | inventories(unit_id,archive_box_id,started_by,started_at,closed_at?,state). Lines(inventory_id,archive_item_id,expected_location JSON,result,observed_at?,actor_id?), U(inventory_id,archive_item_id). V3 menyimpan versi sesi, keadaan terakhir yang ditinjau, riwayat hasil, konfirmasi dokumen masuk serta catatan awal dan akhir terpisah. |
| A7 | batches, batch_rows | batches(unit_id,actor_id,kind,source_path?,source_checksum?,idempotency_key,result_path?,state,expires_at), U(unit_id,kind,idempotency_key). Rows(batch_id,row_no int,errors JSON?,archive_item_id?,state), U(batch_id,row_no). |
| A8 | retention_rules, retention_reviews | rules(archive_type_id,version int,basis,trigger_event,active_months int,inactive_months int,approved_by,approved_at), U(archive_type_id,version). Reviews(archive_item_id,rule_id,due_on,hold_reason?,decision?,decided_by?,decided_at?,evidence_path?). |

### Urutan perubahan skema

1. Buat migration berurutan per paket. Periksa tabel, kolom, nama indeks, tipe role aktual, FK dan data yatim. Gunakan pemeriksaan keberadaan sesuai [aturan proyek](../../ATURAN_PENAMBAHAN_FITUR.md). Uji di MySQL dan PostgreSQL bila digunakan. Jangan memakai perintah reset pada database bersama.
2. Tambahkan kolom transisi nullable. Bila tabel kosong, langsung validasi dan perketat. Bila ada data, buat simulasi pemetaan terpisah, simpan pasangan ID lama ke unit dan versi beserta anomali, proses per batch yang dapat diulang. Tanpa pemetaan, isolasi data dari pengguna unit. Jangan menetapkan semua data ke unit pertama.
3. Beri versi awal pada skema dan file yang berhasil diverifikasi. Pertahankan path dan ID lama. Pembaca memakai attachments terlebih dahulu dan fallback privat terotorisasi ke file_scan_pdf lama. File publik lama harus diinventarisasi dan diamankan sebelum dipakai. Jangan menulis ke dua sumber kebenaran. Batasi perubahan ke jalur baru selama transisi dan uji pembaca versi sebelumnya.
4. Setelah hitungan cocok dan tidak ada konflik, pasang batasan wajib serta ganti CASCADE dari types ke boxes/items dan items ke attachments/loans dengan RESTRICT. Lindungi box dan map dari penghapusan saat masih digunakan. Tinjau hasil SQL dan dampak penguncian pada salinan. Arsip digital tetap boleh tanpa box dan map. Jangan hapus kolom lama di rilis awal.
5. Tambahkan constraint unik pada pasangan induk (unit_id,id) untuk relasi lintas unit yang memakai FK gabungan. Validasi kecocokan box, jenis, versi, map dan unit dalam transaksi. Pertahankan foreign key ID lama sampai penggantinya terverifikasi.

## Kontrak transaksi dan file

- Urutkan kunci secara konsisten pada service yang bersinggungan. Kunci item, box menurut ID menaik, lalu transaksi layanan terkait. Registrasi baru mengunci box sebelum menghitung kapasitas. Hitung ulang di dalam transaksi dengan pembacaan mutakhir. Status pinjam tetap mengisi slot. Untuk keluar, simpan lokasi, kosongkan lokasi aktif dan lepas slot. Restore harus memperoleh slot yang valid. Gunakan nomor register buatan server unik per unit, tanpa pola hitung jumlah baris.
- Periksa lock_version sebelum mengubah metadata. Bila dua petugas menyunting versi sama, kembalikan konflik dan minta muat ulang. Validasi semua ID pada query berizin. Cegah penghapusan riwayat pinjaman melalui aksi DELETE lama. Jalur dinamis lama tidak boleh melewati aturan baru atau menghapus file versi baru ketika sakelar mati.
- Gunakan disk local di `dynamic/{unit_id}/{uuid}`. Izinkan PDF, JPEG, PNG terlebih dahulu. Tambah DOCX dan XLSX pada A7 setelah validasi format internal, batas dekompresi dan pemeriksaan malware tersedia. Simpan file tidak lolos pemeriksaan di karantina privat tanpa akses baca pengguna. Data formulir tidak boleh membentuk jalur file. Unduhan melewati controller dan pemeriksaan izin terbaru.
- Validasi dan tulis file baru ke path unik, cek ukuran serta checksum, baru simpan versi dan audit dalam transaksi. Kegagalan commit hanya membersihkan unggahan percobaan itu. Setelah proses terputus, rekonsiliasi file tak terhubung lewat laporan sebelum pembersihan. Sertakan versi dan bukti keputusan retensi di backup. Keluarkan cache sementara dari hasil distribusi.
- Catat perubahan dalam transaksi. Observer setelah commit memperbarui versi cache `archive:{unit}:types:v{n}` untuk jenis, `archive:{unit}:summary:v{n}` untuk dokumen, box dan layanan. Cache hanya data yang identik bagi pengguna berizin sama. Pada awal implementasi jangan cache hasil sensitif. Periksa penugasan dan grant pada setiap akses. Jangan gunakan flush global.
- Untuk pemberkasan kegiatan (A6.1), seluruh dokumen bersumber eksklusif dari `archive_items` milik unit aktif (tanpa referensi lintas katalog khusus BPKB/Sertifikat/Surat Penyerahan). Izin berkas kegiatan dan izin metadata dokumen (`view_metadata`) keduanya wajib; saring nama, jumlah, persentase, filter kelengkapan, dan riwayat (Menu 28 & detail); wajib `lock_version` positif ketat pada seluruh mutasi berkas eksisting. Pada A6.3, QR menyimpan rujukan bukan token akses, dan Stock Opname mencatat selisih tanpa mengubah lokasi otomatis (didahului BACKLOG-01 & BACKLOG-02).
- Tindakan retensi hanya membuat daftar tinjau berdasarkan aturan yang disahkan. Ketika aturan, tanggal pemicu atau otorisasi tidak tersedia, tahan proses. Penahanan aktif mencegah tindak lanjut. Tidak ada pekerjaan terjadwal yang menghapus file atau data.

## Endpoint pelengkap yang direncanakan

Semua relatif terhadap `/elabel/dynamic/`. Gunakan validasi, Policy, CSRF untuk perubahan via web dan audit yang sama. Respons web dapat melakukan redirect sesuai konvensi SIPAT. Respons JSON membedakan tidak masuk, ditolak, objek di luar cakupan, konflik dan validasi.

| Paket | Operasi |
|---|---|
| A2 | POST active-unit, GET units/{id}/members |
| A4 | GET items/{id}/versions, POST items/{id}/versions, GET items/{id}/versions/{versionId}/download, PUT items/{id}/grants |
| A6.1 | `GET` dan `POST dossiers`, `GET` dan `PATCH dossiers/{dossier}`, `POST dossiers/{dossier}/entries`, `PATCH dossiers/{dossier}/entries/{entry}`, `DELETE dossiers/{dossier}/entries/{entry}`, `POST dossiers/{dossier}/entries/{entry}/link`, `POST dossiers/{dossier}/entries/{entry}/unlink`, `GET dossiers/{dossier}/search-items`, `POST dossiers/{dossier}/close` (di balik `archive.feature:dossier` & `archive.schema:dossier`) |
| A6.3 | GET dan POST inventories, POST inventories/resolve-box, GET inventories/{id}, PUT inventories/{id}/lines/{itemId} dengan lock_version dan review_token, GET inventories/{id}/search-misplaced, POST inventories/{id}/unexpected-found, POST inventories/{id}/acknowledge-box-drift dengan lock_version dan scope_token, POST inventories/{id}/close |
| A7 | GET batches/{id}, GET batches/{id}/errors, POST batches/{id}/retry, POST exports, GET exports/{id}/download. Gunakan batches untuk pekerjaan ekspor dengan file hasil privat dan batas waktu. |
| A8 | GET dan POST retention-rules, GET retention-reviews, POST retention-reviews/{id}/hold, POST retention-reviews/{id}/decision |
