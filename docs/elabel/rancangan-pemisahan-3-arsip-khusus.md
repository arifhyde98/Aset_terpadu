# Rancangan Pemisahan 3 Arsip Khusus Lama (BPKB, Sertifikat Tanah, Surat Penyerahan) dari Modul Manajemen Arsip Bidang

**Tanggal Penyusunan:** 25 Desember 2026 WITA
**Penyusun:** Neon (Project Manager & Senior Developer)
**Status:** **RANCANGAN / PERENCANAAN** *(Belum dieksekusi; dijadwalkan pada branch terpisah `feat/pemisahan-3-arsip-khusus` setelah audit Direktur CGPT atas `dev/neon-hydrogen-a6.3.1-a7`)*
**Dokumen Rujukan:** [requirements.md](../../resources/features/arsip-bidang/requirements.md), [rancangan-arsip-bidang.md](rancangan-arsip-bidang.md), [eksekusi-arsip-bidang.md](eksekusi-arsip-bidang.md)

---

## 1. Latar Belakang & Tujuan

Secara arsitektur database dan layanan bisnis (A0–A7), **Modul Manajemen Arsip Bidang** sudah **100% independen** — tidak memiliki relasi foreign key, query gabungan, maupun ketergantungan tulis terhadap 3 katalog khusus lama (`elabel_bpkb`, `elabel_sertifikat_tanah`, `elabel_surat_penyerahan`).

Namun pada lapisan **antarmuka navigasi (Sidebar, Topbar, Bottom-Nav)** dan **Dashboard eLABEL milik Superadmin/Admin Aset**, ketiga arsip khusus lama tersebut masih menempel di dalam kelompok menu **Manajemen Arsip**. Hal ini menyebabkan:
1. Tampilan menu & dashboard Superadmin tampak bercampur antara arsip umum multi-bidang dan arsip teknis kendaraan/pertanahan.
2. Petugas & pengelola aset kesulitan melihat batas tegas antara modul **eRANDIS**, **SIPAT**, dan **Manajemen Arsip Bidang**.
3. Rute & menu Arsip Dinamis lama (`unit_id IS NULL`, yang di database saat ini sudah `0` baris) juga masih ikut tampil pada Superadmin.

**Tujuan Proyek Pemisahan Ini:**
- Memindahkan pintasan & ringkasan **BPKB** ke rumah alaminya di **Modul eRANDIS (Kendaraan Dinas)**.
- Memindahkan pintasan & ringkasan **Sertifikat Tanah & Surat Penyerahan** ke rumah alaminya di **Modul SIPAT (Pertanahan)**.
- Menjadikan **Modul Manajemen Arsip Bidang** 100% murni, seragam, dan universal untuk seluruh bidang/OPD.
- **Zero Breaking Change:** Mempertahankan seluruh tabel, URL, nama rute, QR fisik lama, integrasi NIBAR, dan layanan existing agar tidak ada gangguan operasional.

---

## 2. Hasil Analisis Dampak (Impact Analysis)

### 2.1 Peta Pemindahan Menu & Komponen

| Entitas / Fitur Lama | Posisi Saat Ini | Rumah Baru (Target) | Perubahan URL / DB? |
|---|---|---|---|
| **Katalog BPKB**, **Box BPKB**, **Smart Folder Scanner**, **Verifikasi OCR BPKB**, **Request Scan & Pinjam BPKB**, **BPKB Keluar** | `ArchiveNavigation.php` (dalam grup Manajemen Arsip) | **Sidebar/Topbar/Bottom-Nav → Modul eRANDIS (`#moduleErandis`)** pada sub-kelompok baru **`ARSIP BPKB` (`#erandisSubBpkb`)** | **TIDAK** (tetap `elabel.bpkb.*`, `elabel.boxes.*`, `elabel.peminjaman.*`, `elabel.bpkb-deleted.*`) |
| **Katalog Sertifikat Tanah**, **Box Sertifikat Tanah**, **Surat Penyerahan**, **Box Surat Penyerahan** | `ArchiveNavigation.php` (dalam grup Manajemen Arsip) | **Sidebar/Topbar/Bottom-Nav → Modul SIPAT (`#moduleSipat`)** pada sub-kelompok baru **`ARSIP PERTANAHAN` (`#sipatSubArsip`)** | **TIDAK** (tetap `elabel.sertifikat.*`, `elabel.sertifikat-boxes.*`, `elabel.surat-penyerahan.*`, `elabel.surat-penyerahan-boxes.*`) |
| **Dashboard eLABEL (Superadmin/Admin)** | `ElabelDashboardController@index` mencampur kartu BPKB/Sertifikat/Surat + ringkasan dinamis | • **Dashboard Arsip (`/elabel/dashboard`)** fokus murni **Arsip Bidang** (dengan pemilih unit aktif bagi Superadmin/Admin/Admin Arsip).<br>• Ringkasan BPKB tampil di **Dashboard eRANDIS** (atau tab terpisah).<br>• Ringkasan Sertifikat & Surat Penyerahan tampil di **Dashboard SIPAT** (atau tab terpisah). | **TIDAK** (tanpa perubahan tabel/migrasi) |
| **Pintasan Arsip Dinamis Lama (Superadmin)** (*Semua Berkas Dinamis*, *Peminjaman Arsip Dinamis*) | `ArchiveNavigation.php` (tampil khusus Superadmin) | Disembunyikan dari menu saat `ARSIP_BIDANG_ENABLED=true` & data `unit_id IS NULL` = 0 (rute tetap dijaga `ArchiveLegacyGuard` sampai Fase 3). | **TIDAK** |

### 2.2 Daftar Berkas Terdampak (Per Fase)

- **Navigasi & Layout (3 berkas UI + 1 service):**
  - `app/Services/Elabel/ArchiveNavigation.php`
  - `resources/views/layouts/partials/sidebar.blade.php`
  - `resources/views/layouts/partials/horizontal-topbar.blade.php`
  - `resources/views/layouts/partials/bottom-nav.blade.php`
- **Dashboard (3 controller + view terkait):**
  - `app/Http/Controllers/Elabel/ElabelDashboardController.php` & `resources/views/elabel/dashboard.blade.php` / `dashboard-unit.blade.php`
  - `app/Http/Controllers/Erandis/DashboardController.php` *(opsional Fase 2: kartu ringkasan BPKB)*
  - `app/Http/Controllers/Sipat/DashboardController.php` *(opsional Fase 2: kartu ringkasan Sertifikat & Surat Penyerahan)*
- **Konfigurasi Sakelar Pemisahan (Opsional tapi Direkomendasikan):**
  - `config/archives.php` → tambahkan sakelar `ARSIP_BIDANG_DETACH_SPECIAL_MENUS=false` agar pemisahan menu dapat diaktifkan/diuji bertahap tanpa merusak baseline sebelum disahkan!
- **Tes Regresi yang Wajib Diselaraskan:**
  - `tests/Feature/ArchiveBaselineNavigationTest.php`
  - `tests/Feature/ArchiveNavigationTest.php`
  - `tests/Feature/ArchiveRoleBoundaryTest.php`
  - `tests/Feature/ArchiveSpecialCatalogProtectionTest.php`

### 2.3 Risiko & Mitigasi

| Risiko | Dampak | Mitigasi |
|---|---|---|
| State `active` / `collapse` accordion sidebar tidak terbuka saat user membuka `/elabel/bpkb*` atau `/elabel/sertifikat*` | User bingung di modul mana ia sedang berada | Perbarui kondisi `Request::is(...)` pada `#moduleErandis` (`elabel/bpkb*`, `elabel/boxes*`, `elabel/peminjaman*`, `elabel/bpkb-deleted*`) dan `#moduleSipat` (`elabel/sertifikat*`, `elabel/surat-penyerahan*`). |
| `Admin Arsip` tidak sengaja melihat menu eRANDIS atau SIPAT | Pelanggaran isolasi peran A2 | Pertahankan guard `@if(auth()->user()->role !== UserRole::ADMIN_ARSIP)` di seluruh blok `#moduleSipat`, `#moduleErandis`, dan `#moduleBangunan` + pertahankan `RestrictAdminArsip` di middleware backend. |
| Tes navigasi baseline (`ArchiveBaselineNavigationTest`) gagal karena ekspektasi posisi menu berubah | Regresi palsu pada CI/audit | Gunakan sakelar `ARSIP_BIDANG_DETACH_SPECIAL_MENUS=false` sebagai bawaan pada Fase 1 sehingga mode lama tetap lulus 100%, sambil menambahkan suite uji khusus `ArchiveMenuSeparationTest` untuk mode `true`. |
| Link bookmark / QR fisik lama BPKB atau NIBAR rusak | Gangguan operasional kantor | **DILARANG** mengubah URI (`/elabel/bpkb/...`, `/elabel/sertifikat/...`) maupun nama rute (`elabel.bpkb.*`, `elabel.sertifikat.*`) pada Fase 1 & Fase 2. |

---

## 3. Rencana Eksekusi Bertahap (3 Fase Terukur)

### Fase 1 — Pemisahan Navigasi 3 Layout (Sidebar, Topbar, Bottom-Nav) — *Zero DB Risk*
- **Ruang Lingkup:**
  1. Tambah sakelar `ARSIP_BIDANG_DETACH_SPECIAL_MENUS=false` di `config/archives.php` dan helper `ArchiveFeatureFlag::isSpecialMenusDetached()`.
  2. Saat sakelar `true`:
     - `ArchiveNavigation.php` tidak lagi memasukkan tautan BPKB, Sertifikat Tanah, dan Surat Penyerahan ke dalam grup **Manajemen Arsip** (sehingga grup Manajemen Arsip 100% murni Arsip Bidang).
     - `sidebar.blade.php`, `horizontal-topbar.blade.php`, dan `bottom-nav.blade.php` menampilkan sub-kelompok **Arsip BPKB** di bawah **eRANDIS** dan **Arsip Pertanahan** di bawah **SIPAT** (khusus `Superadmin` & `Admin`, tertutup bagi `Admin Arsip`).
     - Perbarui kondisi `collapse show` / `active` pada `#moduleErandis` dan `#moduleSipat`.
  3. Buat `tests/Feature/ArchiveMenuSeparationTest.php` yang memverifikasi kedua mode (`false` & `true`) untuk semua peran (`superadmin`, `admin`, `admin_arsip`, `opd`, `kpb`) di ketiga layout.
- **Kriteria Lulus:** 5 Gerbang Audit Penuh (MySQL uncached + cached, regresi penuh `Archive|Elabel`, Chrome Headless `390/768/1366px` Light/Dark, `npm run build`, `git diff --check`).

### Fase 2 — Penyelarasan Dashboard & Pemisahan Kartu Statistik — *Zero DB Risk*
- **Ruang Lingkup:**
  1. Saat `isSpecialMenusDetached()` aktif, `/elabel/dashboard` untuk Superadmin/Admin menampilkan **Dashboard Arsip Bidang** (pemilih unit + indikator unit dari `ArchiveSummaryQuery`), dengan tombol/tautan ringkas menuju *Dashboard eRANDIS (BPKB)* dan *Dashboard SIPAT (Sertifikat/Surat)*.
  2. Tambahkan kartu ringkasan BPKB di **Dashboard eRANDIS** dan kartu ringkasan Sertifikat Tanah + Surat Penyerahan di **Dashboard SIPAT** (dengan cache terpisah & invalidasi yang sudah ada).
  3. Verifikasi akses tombol *Diagnosis Duplikasi* & *Pembersihan Log* khusus BPKB tetap dapat dijangkau oleh Superadmin/Admin dari halaman Katalog BPKB / Dashboard eRANDIS.

### Fase 3 — Decommissioning Arsip Dinamis Lama (`unit_id IS NULL`) — *Pasca-A9*
- **Prasyarat Mutlak:** Paket A8 & A9 selesai, seluruh bidang berjalan pada Arsip Bidang, dan audit production mengonfirmasi `0` baris `unit_id IS NULL` pada `archive_types`, `archive_boxes`, `archive_items`, dan `archive_loans`.
- **Ruang Lingkup:** Menghapus controller/service/rute Arsip Dinamis lama (`ArchiveItemController`, `ArchiveBoxController`, `ArchiveLoanController`, `DynamicArchiveService`) dalam PR bersih tersendiri tanpa menyentuh 3 katalog khusus.

---

## 4. Aturan Tata Kelola Branch & Urutan Prioritas

1. **Branch Kerja:** Kerjakan pada branch baru **`feat/pemisahan-3-arsip-khusus`** (berangkat dari `main` atau pasca-merge A7) — **JANGAN** dicampur ke `dev/neon-hydrogen-a6.3.1-a7`.
2. **Urutan yang Direkomendasikan:**
   - Selesaikan audit **Direktur CGPT** atas `dev/neon-hydrogen-a6.3.1-a7` minggu depan.
   - Eksekusi **Fase 1 Pemisahan Navigasi** (paling cepat, dampak UX paling terasa, 0 risiko database).
   - Lanjutkan **Fase 2 Dashboard** dan **Paket A8 (Retensi)** secara paralel/berurutan.
