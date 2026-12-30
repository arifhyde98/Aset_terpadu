# 06 — ROLLBACK PLAN (SELEKTIF — REVISI R2)

**Tahap:** 1A + Revisi R1 + Revisi R2  
**Prinsip Utama:** Pemulihan **selektif**, menjaga pekerjaan lokal pengguna (`ArchiveFileService.php`, `config/archives.php`, `docs/rencana/*`, `08-AUDIT-DIREKTUR-R1.md`, `09-TANGGAPAN-AUDIT-R1.md`, `10-AUDIT-DIREKTUR-R2.md`), tanpa rollback database (0 migrasi), dan **mempertahankan blokir `DELETE /activities/clear` (HTTP `403`)**.

---

## 1. File yang Dilindungi (DILARANG Di-rollback)

- `app/Services/Elabel/Dynamic/ArchiveFileService.php`
- `config/archives.php`
- `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md`
- `docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md`
- `docs/audit/riwayat-aktivitas/1A/08-AUDIT-DIREKTUR-R1.md`
- `docs/audit/riwayat-aktivitas/1A/09-TANGGAPAN-AUDIT-R1.md`
- `docs/audit/riwayat-aktivitas/1A/10-AUDIT-DIREKTUR-R2.md`

---

## 2. Opsi A — Rollback Parsial Pembacaan/UI (Direkomendasikan)

1. Pertahankan `ActivityController::clear()` mengembalikan HTTP `403` tanpa operasi tulis.
2. Nonaktifkan rute `activities.show` di `routes/web.php` bila endpoint detail bermasalah.
3. Pulihkan `ActivityLogService.php` atau `index.blade.php` secara selektif (tanpa mengembalikan form/tombol `activities.clear`).
4. Jalankan `npm run build && php artisan view:clear`, lalu pastikan `DELETE /activities/clear` tetap `403`.

## 3. Opsi B — Rollback Penuh Tahap 1A + R1 + R2 (Hanya Atas Persetujuan Pemilik Sistem)

```bash
git checkout -- app/Http/Controllers/Admin/ActivityController.php
git checkout -- resources/views/activities/index.blade.php
git checkout -- routes/web.php

rm -f app/Services/ActivityLogService.php
rm -f app/Http/Requests/Admin/ActivityIndexRequest.php
rm -f app/Http/Requests/Admin/ActivityDetailRequest.php
rm -f tests/Support/IsolatedDatabaseGuard.php
rm -f tests/Unit/IsolatedDatabaseGuardTest.php
rm -f tests/Unit/ActivityLogServiceTest.php
rm -f tests/Feature/ActivityLogTest.php
rm -f docs/audit/riwayat-aktivitas/1A/reproduce_benchmark_r2.php

npm run build
php artisan view:clear
git status --short
```

> **Peringatan:** Opsi B mengembalikan `ActivityController::clear()` ke versi lama yang memiliki risiko P0 `truncate()` lintas modul. Segera terapkan kembali penonaktifan `clear()` bila Opsi B terpaksa dijalankan.

## 4. Pemulihan Database

Tidak diperlukan — Tahap 1A, Revisi R1, dan Revisi R2 tidak menambahkan migrasi, indeks, maupun modifikasi data historis.
