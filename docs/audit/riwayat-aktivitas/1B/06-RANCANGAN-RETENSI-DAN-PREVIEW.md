# 06 — RANCANGAN RETENSI DAN PRATINJAU (WBS 1B.3)

**Tahap:** 1B Paket A  
**Tanggal:** 30 Desember 2026  
**Status:** Rancangan antarmuka, aturan kelayakan, dan skema pendukung (**tidak ada endpoint penghapusan pada Paket A maupun Paket B**).

---

## 1. Prinsip Dasar Kebijakan Retensi

1. **Tidak ada masa retensi sepihak.** Dokumen ini **tidak menetapkan** angka masa simpan (mis. 90 hari, 180 hari, 1 tahun, atau 5 tahun) sebagai ketentuan hukum tanpa keputusan tertulis Pemilik Sistem dan rujukan regulasi resmi.
2. **Default: pertahankan seluruh data.** Ketiadaan kebijakan aktif menghasilkan `0` kandidat penghapusan.
3. **Tutup penghapusan ad-hoc eksisting.** `POST /elabel/dashboard/cleanup-logs` (`180` hari sepihak di `ElabelDashboardController.php:26,167-189`) **wajib dinonaktifkan** pada Paket B1 agar selaras dengan penonaktifan `DELETE /activities/clear`.
4. **Backup ≠ Retensi.**

| Dimensi | Backup (Spatie Backup `config/backup.php`) | Retensi Riwayat Aktivitas (Tahap 1B) |
|---|---|---|
| Tujuan | Pemulihan bencana seluruh sistem (*disaster recovery*) | Tata kelola siklus hidup log sesuai kebijakan resmi |
| Cakupan | Full DB dump + `public`, `private/elabel`, `private/dynamic` (`:27-31`) | Selektif per `(source_table, source_id)` per modul |
| Siklus hapus otomatis | `backup:clean` (multi-tier s.d. 2 tahun / maks. 30 GB, `:335-370`) | **Tidak ada hapus otomatis**; wajib persetujuan manusia |
| Audit per baris | Tidak dapat diverifikasi tanpa restore DB penuh | Manifest beku SHA-256 + arsip dingin NDJSON/CSV |
| Risiko celah privat | `storage/app/private/activity-archives` **belum termasuk** include list `config/backup.php:27-31` | Wajib masuk disk/path khusus terpisah dari `storage/app/backups` agar tidak terhapus `backup:clean` |

---

## 2. Rancangan Kontrak Rute & UI Pratinjau (Paket B — Tanpa Penghapusan)

### Pendaftaran Rute Aman (Perbaikan Konflik `routes/web.php:115`)
Pada kondisi saat ini, `routes/web.php:115` adalah:
```php
Route::get('activities/{source}/{id}', [ActivityController::class, 'show'])->name('activities.show');
```
Tanpa *constraint*, rute `GET /activities/retention/preview` atau `GET /activities/retention/{id}` yang diletakkan sesudahnya **akan tertangkap oleh `activities.show`** dan menghasilkan `422`.

**Aturan wajib di Paket B:**
1. Daftarkan seluruh rute statis/prefiks **SEBELUM** `activities/{source}/{id}`:
   - `GET /activities/retention` (`activities.retention.index`) — halaman pratinjau & status kebijakan
   - `POST /activities/retention/preview` (`activities.retention.preview`) — simulasi pratinjau tanpa menulis ke tabel sumber
   - `GET /activities/retention/requests/{id}` (`activities.retention.requests.show`) — detail permohonan resmi (bila diaktifkan)
2. Tambahkan constraint ketat pada `routes/web.php:115`:
   `->whereIn('source', ActivityLogService::ALLOWED_SOURCES)->whereNumber('id')`
3. **Hak akses & respons:**
   - Middleware: `auth`, `role:superadmin` (diperketat dengan `FormRequest` dan Policy terpisah bila kewenangan penyetuju berbeda ditambahkan).
   - Catatan `CheckRole.php:36-44`: untuk permintaan JSON dari role selain `superadmin`/`admin_arsip`, perbaiki atau pastikan mengembalikan HTTP `403` JSON (bukan redirect `302`).
   - Proteksi CSRF wajib, header `Cache-Control: private, no-store, max-age=0`, **tanpa cache persisten** untuk keputusan otorisasi, kebijakan, atau status penahanan (*hold*).
   - **TIDAK ADA** endpoint `DELETE` atau `POST .../execute` pada Paket B.

### Elemen Halaman Pratinjau Retensi
- Pemilih **1 modul** per pratinjau (`erandis`, `sipat`, `elabel`, `pemanfaatan`, `bangunan`, `system`, `other`) agar rekonsiliasi jelas.
- Pemilih jenis aktivitas (opsional; default semua jenis pada modul).
- Input **batas tanggal & waktu** lengkap dengan label zona waktu eksplisit (`Asia/Makassar / WITA`) serta rujukan kebijakan aktif (nomor & versi).
- Kartu ringkasan **per sumber** (`activities`, `audit_logs`, `elabel_activity_logs`) dan total:
  - Total baris diperiksa
  - Jumlah **kandidat memenuhi syarat**
  - Jumlah **dilindungi** (penahanan aktif, sumber di luar daftar izin, kebijakan tidak ada)
  - Jumlah **tidak memenuhi syarat** (dalam masa simpan, tanggal kosong/tidak valid, klasifikasi ambigu)
  - Status kelengkapan (`LENGKAP` vs `TIDAK LENGKAP` jika salah satu tabel sumber tidak tersedia → blokir pengajuan resmi).
- Tabel rincian **alasan pengecualian** beserta jumlah per alasan dan contoh ringkas tersanitasi (maks. 20 baris per halaman).
- Indikator tegas: *"Mode Simulasi / Pratinjau — Tidak Ada Data yang Dihapus"*.

---

## 3. Aturan Kualifikasi & Prioritas Pengecualian

**Perbandingan waktu ketat:**
- Baris hanya dapat memenuhi batas usia bila `timestamp < cutoff_at` secara **strict**. Baris tepat `timestamp == cutoff_at` **dipertahankan**.
- Normalisasi zona waktu wajib menangani perbedaan `activities.created_at` (`TIMESTAMP`) vs `audit_logs.created_at` & `elabel_activity_logs.created_at` (`DATETIME`) serta memastikan koneksi MySQL memiliki zona waktu eksplisit (`UTC` atau `Asia/Makassar`).

**7 Kode Pengecualian Terurut (1 alasan utama untuk hitungan + daftar alasan tambahan untuk inspeksi):**

| Urutan | Kode Alasan | Kategori | Penjelasan |
|---:|---|---|---|
| 1 | `NO_ACTIVE_POLICY` | Dilindungi | Belum ada kebijakan retensi aktif ber-nomor/versi untuk modul tersebut |
| 2 | `PROTECTED_TABLE_OUT_OF_SCOPE` | Dilindungi | Sumber di luar daftar izin (`activity_admin_journals`, `integration_audit_logs`, `archive_events`, tabel bisnis/dokumen) |
| 3 | `INCOMPLETE_SOURCE_AVAILABILITY` | Dilindungi | Salah satu tabel sumber wajib tidak tersedia (pratinjau ditandai tidak lengkap; persetujuan diblokir) |
| 4 | `ACTIVE_LEGAL_OR_AUDIT_HOLD` | Dilindungi | Baris/modul/rentang tanggal sedang ditahan (*hold*), atau status penahanan gagal diverifikasi (*fail-closed*) |
| 5 | `MISSING_OR_INVALID_TIMESTAMP` | Tidak Memenuhi Syarat | `created_at` bernilai `NULL`, kosong, atau gagal dikonversi ke tanggal sah |
| 6 | `AMBIGUOUS_CLASSIFICATION` | Tidak Memenuhi Syarat | Klasifikasi hanya mengandalkan tebakan kata dalam deskripsi, `module_key` asing/kosong tanpa bukti kuat, atau nilai default `erandis` historis belum terverifikasi |
| 7 | `WITHIN_RETENTION_WINDOW` | Tidak Memenuhi Syarat | `timestamp >= cutoff_at` |

**Rumus Rekonsiliasi Wajib (per sumber dan total):**
`Total Diperiksa = Kandidat + Dilindungi + Tidak Memenuhi Syarat`

---

## 4. Rancangan Tabel Fondasi Kebijakan, Penahanan, & Maker-Checker

Seluruh tabel berikut bersifat **aditif** (disiapkan di Paket B2/B4 untuk simulasi & pengajuan; **eksekusi hapus tetap terkunci hingga Paket C/D**):

1. **`activity_retention_policies`**
   - `id`, `policy_code`, `version`, `module_key`, `action_scope` (`JSON NULL`), `retention_days` (`INT UNSIGNED NULL` — **`NULL` berarti simpan selamanya**), `legal_basis_ref` (`VARCHAR(255)`), `effective_from`, `approved_by_name`, `approved_at`, `is_active`, `timestamps()`.
   - Perubahan kebijakan wajib menaikkan `version` dan **membatalkan seluruh persetujuan/permohonan pending lama**.
2. **`activity_retention_holds`**
   - `id`, `hold_code`, `scope_type` (`record` | `module` | `date_range` | `global`), `source_table` (`NULL` untuk non-record), `source_id` (`NULL` untuk non-record), `module_key` (`NULL`), `range_start`, `range_end`, `reason`, `reference_no` (nomor surat tugas/pemeriksaan), `placed_by`, `placed_at`, `released_by`, `released_at`, `release_reason`, `status` (`active` | `released`).
   - **Fail-closed:** bila kueri `activity_retention_holds` gagal, seluruh baris otomatis diperlakukan sebagai tertahan (`ACTIVE_LEGAL_OR_AUDIT_HOLD`).
3. **`activity_retention_requests`** *(Maker-Checker)*
   - `id`, `operation_id` (`CHAR(36)` UNIQUE), `policy_id`, `policy_version`, `module_key`, `cutoff_at`, `cutoff_timezone`, `requested_by`, `approved_by` (**wajib `approved_by != requested_by`**), `reason`, `status` (`draft_preview` | `submitted` | `approved` | `rejected` | `cancelled` | `expired` | `executing` | `completed` | `failed`), `counts_summary` (`JSON`), `manifest_hash` (`CHAR(64)`), `expires_at`, `timestamps()`.
4. **`activity_retention_candidates`** *(Manifest Beku Server-Side)*
   - `id`, `request_id` (FK ke `activity_retention_requests`), `source_table`, `source_id`, `content_hash` (`CHAR(64)` — hash isi baris untuk mendeteksi mutasi setelah persetujuan), `status` (`frozen` | `excluded_on_recheck` | `archived` | `deleted`).
   - **Dilarang** mempercayai daftar ID yang dikirim browser saat pengajuan maupun eksekusi.

---

## 5. Keterkaitan dengan Kriteria Uji Tahap 1B

- **Paket B (`B01–B09`):** Hak akses per peran & anti-tampering (`B01`), default simpan semua tanpa kebijakan & penolakan `DELETE` lama (`B02`), uji `-1 detik / = / +1 detik` dan zona waktu `TIMESTAMP` vs `DATETIME` (`B03`), tabrakan ID 3 tabel & default `erandis` (`B04`), hold aktif & sumber hilang (`B05`), identitas pelaku log baru (`B06`), jurnal append-only tanpa rahasia (`B07`), performa (`B08`), UI desktop/seluler/keyboard (`B09`).
- **Paket C (`C01–C06`, terkunci):** Validasi ulang `content_hash`, hold & versi kebijakan (`C01–C02`), rollback atomik lintas sumber (`C03`), konkurensi & idempotensi (`C04`), uji lintas 2 sumber SIPAT (`C05`), dan uji pemulihan selektif dari arsip dingin terisolasi (`C06`).
