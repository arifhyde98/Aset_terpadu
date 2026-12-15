# SPESIFIKASI FITUR: PEMINJAMAN FISIK BPKB & PENGAMANAN BPKB KELUAR/RESTORE

## 1. Ringkasan Eksekutif
- **Nama Fitur**: Peminjaman Fisik & Scan Digital BPKB serta Pengamanan Arsip BPKB Keluar/Restore
- **Modul Terkait**: eLABEL (Terintegrasi Dashboard Terpadu)
- **Tujuan Bisnis**: Memisahkan konsep peminjaman fisik BPKB dari penghapusan/keluarnya BPKB tanpa mengganggu sistem production yang sudah berjalan, menyediakan pelacakan tanggal pinjam/kembali & bukti serah terima, serta menjaga integritas data OPD, file PDF, dan jejak audit saat proses BPKB Keluar & Restore.
- **User Target**: Superadmin & Admin eLABEL (operasional arsip BPKB)
- **Tingkat Prioritas**: P1 - Tinggi (Production-Safe Additive Enhancement)
- **Status**: Selesai Diimplementasikan (2026-12-15)

---

## 2. Prinsip Zero-Downtime & Backward Compatibility
Karena aplikasi sudah berjalan 100% di production:
1. **Migrasi Additive-Only:** Hanya menambah kolom baru (`nullable` atau ber-`default` aman) pada tabel `elabel_loans` dan `elabel_bpkb_deletes` dengan guard `Schema::hasColumn()`. Tidak ada penghapusan tabel/kolom atau perubahan tipe kolom eksisting.
2. **Alur Request Scan Lama Tetap Utuh:** Seluruh data lama di `elabel_loans` otomatis memiliki `loan_type = 'scan_digital'` dan fungsi download PDF ber-watermark tetap berjalan persis seperti sebelumnya.
3. **Data BPKB Keluar Lama Tetap Utuh:** Data lama di `elabel_bpkb_deletes` (termasuk 5 data riwayat beralasan `Di pinjam` yang telah dimigrasikan ke modul Peminjaman Fisik) tetap tersimpan di filter `Riwayat Sudah Dikembalikan`. Opsi alasan `Di pinjam` pada modal & validasi BPKB Keluar telah resmi ditutup untuk transaksi baru dan diarahkan penuh ke menu **Request Scan & Pinjam** (`/elabel/peminjaman`).

---

## 3. Alur Status (State Machine)

### 3.1 Layanan Peminjaman & Request Scan BPKB (`/elabel/peminjaman`)
1. **`scan_digital` (Request Scan PDF):**
   - `Menunggu` → `Disetujui` (dapat download PDF ber-watermark) atau `Ditolak`.
   - Input manual admin (`storeManual`) langsung berstatus `Disetujui`.
   - Status `elabel_bpkb.status` tetap `Tersedia`.
2. **`pinjam_fisik` (Peminjaman Fisik BPKB):**
   - `Menunggu` → `Dipinjam` (saat disetujui) atau `Ditolak`.
   - Input manual admin (`storeManual`) langsung berstatus `Dipinjam`.
   - Saat berstatus `Dipinjam`, `elabel_bpkb.status` diubah menjadi `Dipinjam` (baris di `elabel_bpkb` **tidak dihapus**, sehingga relasi OPD, Box, dan riwayat tetap utuh).
   - Saat dikembalikan (`POST /elabel/peminjaman/{id}/return`): status berubah menjadi `Dikembalikan`, mencatat `tanggal_kembali_aktual`, `returned_by`, `return_note`, opsional unggah `ba_kembali`, dan `elabel_bpkb.status` kembali ke `Tersedia`.

### 3.2 BPKB Keluar & Restore (`/elabel/bpkb-deleted`)
1. **Pindah ke BPKB Keluar (`POST /elabel/bpkb/{id}/delete`):**
   - Menolak jika BPKB sedang berstatus `Dipinjam` (harus dikembalikan terlebih dahulu) atau masih memiliki relasi `elabel_loans` yang terikat FK `ON DELETE RESTRICT`.
   - Menyalin seluruh atribut termasuk `sipat_opd_id` ke `elabel_bpkb_deletes` di dalam `DB::transaction()`.
   - Validasi dokumen pendukung `mimes:pdf,jpg,jpeg,png|max:5120`.
2. **Restore BPKB (`POST /elabel/bpkb-deleted/{id}/restore`):**
   - Memvalidasi keberadaan `box_id` asal (fallback ke box aktif pertama jika box lama sudah dihapus/di-merge).
   - Mengembalikan file PDF dari folder alasan (mis. `elabel/bpkb_dipinjam/`) ke `elabel/bpkb/` secara aman (jika file tersedia).
   - Mengembalikan record ke `elabel_bpkb` beserta `sipat_opd_id` di dalam `DB::transaction()`.
   - **Retensi Audit:** Record di `elabel_bpkb_deletes` **tidak dihapus**, melainkan ditandai `restored_at`, `restored_by`, dan `restore_note` agar riwayat keluar-masuk & bukti pendukung tetap dapat diaudit.

---

## 4. Perubahan Skema Database (Additive)

### Tabel `elabel_loans`
| Kolom | Tipe | Default / Nullable | Keterangan |
|---|---|---|---|
| `loan_type` | `string(20)` | default `'scan_digital'` | Jenis layanan: `scan_digital` atau `pinjam_fisik` |
| `tanggal_pinjam` | `date` | nullable | Tanggal mulai peminjaman fisik |
| `tanggal_rencana_kembali` | `date` | nullable | Target tanggal pengembalian fisik |
| `tanggal_kembali_aktual` | `dateTime` | nullable | Waktu aktual BPKB fisik dikembalikan |
| `returned_by` | `unsignedBigInteger` | nullable | ID user admin yang memproses pengembalian |
| `return_note` | `string(255)` | nullable | Catatan kondisi saat pengembalian |
| `ba_pinjam_path` | `string(255)` | nullable | Path privat bukti/BA serah terima peminjaman |
| `ba_kembali_path` | `string(255)` | nullable | Path privat bukti/BA pengembalian |

### Tabel `elabel_bpkb_deletes`
| Kolom | Tipe | Default / Nullable | Keterangan |
|---|---|---|---|
| `restored_at` | `dateTime` | nullable | Waktu data dikembalikan ke katalog aktif |
| `restored_by` | `unsignedBigInteger` | nullable | ID user admin yang melakukan restore |
| `restore_note` | `string(255)` | nullable | Catatan alasan/keterangan pemulihan |

---

## 5. Daftar Rute Baru & Perintah CLI
- `POST /elabel/peminjaman/{id}/return` (`elabel.peminjaman.return`) → `ElabelLoanController@markReturned`
- `GET /elabel/peminjaman/{id}/view-ba/{type}` (`elabel.peminjaman.view-ba`) → `ElabelLoanController@viewBa` (`pinjam` | `kembali`)
- `GET /elabel/bpkb-deleted/{id}` (`elabel.bpkb-deleted.show`) → Melengkapi view `resources/views/elabel/bpkb_deleted/show.blade.php` yang sebelumnya hilang.
- `php artisan elabel:migrate-borrowed-bpkb {--dry-run}` → Menyalin BPKB Keluar aktif beralasan `Di pinjam` ke modul Peminjaman Fisik BPKB secara idempotent.

---

## 6. Checklist Kriteria Keberterimaan
- [x] Migrasi bersifat additive & idempotent (`Schema::hasColumn`).
- [x] Request scan digital eksisting tetap berfungsi tanpa perubahan.
- [x] Peminjaman fisik mengubah status BPKB menjadi `Dipinjam` dan pengembalian mengembalikannya ke `Tersedia`.
- [x] Proses BPKB Keluar & Restore menjaga `sipat_opd_id`, transaksi DB, dan retensi riwayat (`restored_at`).
- [x] Halaman detail `bpkb_deleted/show.blade.php` tersedia dan dapat menampilkan bukti pendukung & status restore.
- [x] Dashboard utama & Dashboard eLABEL menampilkan metrik akurat (`BPKB Keluar` aktif dan `Arsip Dipinjam`).
- [x] Dokumentasi `PROJECT_MASTER.md` dan `AI_HANDOVER.md` diperbarui.
