# P0 — Matriks Role, Izin, Keamanan, dan Isolasi Arsip Bidang

Dokumen ini memetakan hak akses lintas peran dan seluruh **14 mekanisme keamanan & isolasi wajib** yang harus dipertahankan 100% sepanjang proyek redesign UX P1–P8.

> **Prinsip Mutlak Keamanan UX:** Rancangan UX mendatang **TIDAK BOLEH** mengandalkan penyembunyian tombol/menu di Blade sebagai mekanisme otorisasi. Setiap aksi, tautan langsung, parameter kueri, maupun pengiriman POST/PUT/PATCH/DELETE wajib tetap melewati middleware, FormRequest, Policy, dan pengecekan unit di server.

---

## 1. Matriks Akses Lintas Peran (Role Access Matrix)

Legenda: **✓** = Diizinkan penuh · **✓ (Unit)** = Hanya pada unit aktif berpenugasan · **✓ (Grant)** = Wajib izin per objek jika sensitif · **✗ (403/404)** = Ditolak server.

| Fitur / Area | Superadmin | Admin | Admin Arsip | OPD | KPB | Tamu |
|---|:---:|:---:|:---:|:---:|:---:|:---:|
| Dashboard Utama (`/home`), SIPAT, Bangunan, eRANDIS, Pemanfaatan | ✓ | ✓ | ✗ (`RestrictAdminArsip` → redirect/403) | ✓ (Tenant) | ✓ (Tenant) | ✗ |
| 3 Arsip Khusus (BPKB, Sertifikat, Surat Penyerahan) & `/elabel/dashboard` khusus | ✓ | ✓ | ✗ (403; `/elabel/dashboard` → beranda unit) | ✗ (403) | ✗ (403) | ✗ |
| Legacy Dynamic Archive (`/elabel/dynamic/{types,boxes,items,loans}`) | ✓ | ✓ (`types` ✗ 403) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ |
| Beranda Unit Arsip Bidang (`/elabel/dynamic/dashboard`) | ✓ | ✓ (Unit) | ✓ (Unit) | ✗ (403) | ✗ (403) | ✗ |
| Pemilihan Unit Aktif (`active-unit`) | ✓ (Semua unit pilot aktif) | ✓ (Unit berpenugasan & pilot) | ✓ (Unit berpenugasan & pilot) | ✗ (403) | ✗ (403) | ✗ |
| Manajemen Unit & Penugasan (`units.*`, `units.activate`) | ✓ | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ |
| Katalog, Registrasi, Sunting Metadata, Versi File | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✗ (403) | ✗ (403) | ✗ |
| Pratinjau File Privat (`items.versions.preview`) | ✓ (Unit + `viewMetadata` & `readFile` & `download`) | ✓ (sama) | ✓ (sama) | ✗ (403) | ✗ (403) | ✗ |
| Jenis Arsip, Form Builder, Konfigurasi Penyimpanan | ✓ (Unit) | ✓ (Unit) | ✓ (Unit) | ✗ (403) | ✗ (403) | ✗ |
| Ruangan, Rak, Box, Map, Cetak Label | ✓ (Unit) | ✓ (Unit) | ✓ (Unit) | ✗ (403) | ✗ (403) | ✗ |
| Layanan, Persetujuan, Pengembalian, Pemindahan, Arsip Keluar/Pulih | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✗ (403) | ✗ (403) | ✗ |
| Berkas Kegiatan & Templat (`dossier*`) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✗ (403) | ✗ (403) | ✗ |
| Stock Opname (`inventories.*`) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✗ (403) | ✗ (403) | ✗ |
| Impor Massal, Upload Massal, Ekspor Batch (`imports/uploads/exports`) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✗ (403) | ✗ (403) | ✗ |
| Laporan Terpadu & Riwayat Aktivitas | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✓ (Unit + Grant) | ✗ (403) | ✗ (403) | ✗ |
| Retensi JRA — Buat Aturan & Tinjauan/Keputusan | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✓ (Unit, jika fitur aktif) | ✗ (403) | ✗ (403) | ✗ |
| Retensi JRA — Persetujuan Aturan (`retention-rules.approve`) | ✓ (Unit) | ✓ (Unit) | ✗ (403 — `ArchiveRetentionPolicy@approveRule`) | ✗ (403) | ✗ (403) | ✗ |
| Halaman Konsolidasi Izin Sensitif (`sensitive-grants.index`) | ✓ | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ |
| Kelola Izin Per Objek (`items.grants.sync`) — `rahasia` / `sangat_rahasia` | ✓ (Unit) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ |
| Kelola Izin Per Objek (`items.grants.sync`) — `terbatas` | ✓ (Unit) | ✓ (Unit) | ✓ (Unit) | ✗ (403) | ✗ (403) | ✗ |
| Panduan Superadmin Privat (`manual.superadmin`) | ✓ | ✗ (403) | ✗ (403) | ✗ (403) | ✗ (403) | ✗ |

---

## 2. Peta 14 Mekanisme Keamanan & Isolasi Wajib Dipertahankan

| # | Mekanisme | Lokasi Implementasi Aktual | Kontrak yang Wajib Dipertahankan |
|---|---|---|---|
| 1 | **Isolasi Unit** | `ArchiveUnitContext.php`, `ResolveArchiveUnit.php` (`archive.unit:required`), query `where('unit_id', $unit->id)` di seluruh controller/query | Setiap permintaan memverifikasi ulang penugasan aktif, `unit.active`, `activated_at !== null`, dan `pilot_unit_ids`. Operasi tulis wajib menyertakan `_archive_unit_id` atau header `X-Archive-Unit-Id` yang cocok dengan unit aktif server (tolak `409 Conflict` jika stale/tab lama). |
| 2 | **Pembatasan `Admin Arsip`** | `app/Http/Middleware/RestrictAdminArsip.php` (whitelist eksplisit per kelompok rute) | `admin_arsip` hanya boleh mengakses rute akun dasar + rute Arsip Bidang yang sakelar fiturnya aktif. Akses ke SIPAT, Bangunan, eRANDIS, Pemanfaatan, 3 Arsip Khusus, AI widget, atau API lain wajib diblokir `403` dan dicatat ke `archive_events` (`role_boundary_denied`). |
| 3 | **Pemeriksaan Role** | `routes/elabel.php`, `CheckRole` middleware, `HasMiddleware` pada tiap controller | Setiap grup rute dan controller tetap mendeklarasikan `role:...` secara eksplisit. |
| 4 | **Policy Dokumen & Entitas** | `app/Policies/Elabel/Dynamic/` (9 kelas Policy) | Seluruh operasi baca/tulis objek memanggil `Gate::authorize(...)`. Tidak ada bypass berbasis UI. |
| 5 | **Izin Eksplisit Dokumen Sensitif** | `ArchiveItemPolicy.php` L72–81, `ArchiveCatalogQuery::visibleTo()`, `ArchiveGrantService.php` | Dokumen `terbatas`, `rahasia`, `sangat_rahasia` wajib memiliki baris `archive_item_grants` aktif (belum dicabut & belum kedaluwarsa) per kemampuan, **termasuk bagi Superadmin**. Pencarian/katalog/ekspor/ringkasan dashboard tidak boleh membocorkan keberadaan dokumen sensitif tanpa grant `view_metadata`. |
| 6 | **Hak Metadata, Baca File, Download, Edit, Pinjam, Preview** | `ArchiveItemPolicy.php` L18–57 (`viewMetadata`, `readFile`, `download`, `preview`, `edit`, `loan`) | Keenam kemampuan diperiksa terpisah. `preview` secara konservatif mensyaratkan ketiga izin: `viewMetadata && readFile && download` (mencegah unduhan terselubung melalui browser). |
| 7 | **Validasi Backend** | `app/Http/Requests/Elabel/Dynamic/` (`27` FormRequest) + validasi layanan (`ArchiveRegistrationService` dll.) | Validasi skema metadata menolak kunci asing; aturan 3 bentuk dokumen, tipe MIME, dan batas ukuran ditegakkan di server baik dengan maupun tanpa JS. |
| 8 | **Pencegahan Transaksi Ganda** | `DB::transaction()` + `lockForUpdate()` deterministik pada `ArchiveLoanService`, `ArchiveMovementService`, `ArchiveExitService`, `ArchiveGrantService`, `ArchiveInventoryService`; `lock_version` optimistic locking; `idempotency_key` pada `ArchiveBatch`; `grant_snapshot_token` (HMAC-SHA256) pada izin sensitif | Urutan kunci deterministik (`item → box menaik → loan/exit`), menolak konflik serentak dengan `409 Conflict` tanpa mutasi parsial. |
| 9 | **Konsistensi Status Peminjaman** | `ArchiveLoanService.php` (`pending → approved → returned` / `rejected`) | Maksimal 1 `pinjam_fisik` berstatus `approved` per dokumen; riwayat pinjaman tidak boleh dihapus; dokumen `elektronik` & `keluar` dilarang dipinjam fisik; keterlambatan dihitung konsisten pada zona waktu operasional `Asia/Makassar` (WITA). |
| 10 | **Integritas Lokasi Penyimpanan** | `ArchiveMovementService`, `ArchiveExitService`, `ArchiveRegistrationService`, `ArchiveStorageService` | Kapasitas box dihitung real-time ber-lock; box harus satu unit, aktif, dan satu jenis arsip; map harus milik box terkait dan aktif; dokumen sedang dipinjam fisik dilarang dipindahkan atau dikeluarkan; lokasi box dilarang diubah saat Stock Opname terbuka. |
| 11 | **Penyimpanan File Privat** | `ArchiveFileService.php`, `config/archives.php` (`disk: local`, `directory: dynamic`) | Berkas disimpan di `storage/app/private/dynamic/`, disajikan hanya melalui rute terotorisasi dengan header `Cache-Control: private, no-store` (tanpa URL publik). File baru yang gagal transaksi DB dibersihkan otomatis tanpa menyentuh file lama. |
| 12 | **Riwayat Versi** | `archive_attachments` (`kind`, `logical_key`, `version`, `checksum`, `verified_at`) & `ArchiveFileService::uploadVersion()` | Unggahan baru selalu menambah versi (non-overwrite). Quick scan menolak unggahan jika sudah ada versi utama atau path lama inkonsisten (`409 Conflict`). |
| 13 | **Audit Trail** | `ArchiveEventLogger` → tabel `archive_events` | Mencatat seluruh transaksi, penolakan akses (`role_boundary_denied`, `pilot_unit_denied`, `stale_unit_context_denied`), pembacaan metadata sensitif (`sensitive_metadata_viewed`), perubahan izin, pemindahan, layanan, pengeluaran, pemulihan, dan retensi. |
| 14 | **Feature Flag & Kesiapan Skema** | `ArchiveFeatureFlag`, `ArchiveSchemaReadiness`, `EnsureArchiveFeatureEnabled`, `EnsureArchiveSchemaReady` | Membaca konfigurasi melalui `config('archives.*')` (aman untuk `config:cache`), memisahkan skema `preparation` vs `operational` vs sub-fitur (`dossier`, `dossier_template`, `inventory`, `batch`, `retention`), dan mencegah HTTP 500 saat skema parsial. |
