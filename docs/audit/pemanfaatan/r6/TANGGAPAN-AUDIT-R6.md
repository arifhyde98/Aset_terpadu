# Tanggapan & Penyempurnaan Perlindungan Histori Audit Pemanfaatan BMD R6

- **Tanggal Tanggapan:** 28 Desember 2026
- **Commit Acuan Baseline (`origin/main`):** `657fbed56622283957d0d7a8bcb69ece92e3fa81` (`657fbed`) + perubahan lokal R3, R4, R5, dan R6 yang belum di-commit.
- **Status Git Lokal:** Perubahan tersedia langsung di workspace bersama (`main`, tanpa commit/push/pull/merge sebelum verifikasi bersama Codex).
- **Database Uji Terisolasi:** MySQL 8.0.46 terisolasi (`/tmp/sipat-r3-mysql/mysql.sock`, database `e_randis_php_testing`); database utama (`db_sipat_terpadu`) tidak disentuh.
- **Acuan Audit:** `/tmp/audit-pmf.lYNVOu55/r6/AUDIT-R6.md` & `tests/Feature/AuditR6Test.php`.

---

## 1. Ringkasan Status Penutupan Temuan R6 (R6-01 & R6-02)

| ID | Tes Reproduksi R6 | Status | Ringkasan Implementasi Perbaikan | Verifikasi Utama |
|---|---|---:|---|---|
| **R6-01** | `test_cancellation_history_is_retained` | **DITUTUP** | `PemanfaatanController::destroyTahapan()` kini menjalankan pemeriksaan dalam `DB::transaction()`, mengunci dan membaca ulang kontrak induk (`PemanfaatanBmd::withoutGlobalScopes()->whereKey(...)->lockForUpdate()`) beserta baris tahapan terkait, mempertahankan pemeriksaan relasi (`abort(404)` bila tidak cocok), serta menolak penghapusan apabila `$lockedContract->isCancelled()`. Pada `resources/views/pemanfaatan/show.blade.php`, kolom dan tombol hapus tahapan disembunyikan ketika `$pemanfaatan->isCancelled()`. | `AuditR6Test::test_cancellation_history_is_retained` & `AuditR6Test::test_valid_draft_deletion_and_cancelled_ui_protections` — **PASS**. |
| **R6-02** | `test_cancelled_contract_remains_in_register` | **DITUTUP** | `PemanfaatanController::destroy()` kini menjalankan pemeriksaan dalam `DB::transaction()`, mengunci dan membaca ulang kontrak (`lockForUpdate()`), dan menolak *soft delete* apabila `$locked->isCancelled()` (baik berdasarkan `status = dibatalkan` maupun `cancelled_at IS NOT NULL`) selain proteksi sebelumnya (kontrak aktif/berakhir/diperpanjang atau memiliki setoran terverifikasi). Pada `resources/views/pemanfaatan/index.blade.php`, tombol *Edit* dan *Hapus* disembunyikan untuk kontrak yang dibatalkan (dan *Hapus* disembunyikan untuk status aktif/berakhir/diperpanjang). Penghapusan draf sah tetap berjalan normal. | `AuditR6Test::test_cancelled_contract_remains_in_register` & `AuditR6Test::test_valid_draft_deletion_and_cancelled_ui_protections` — **PASS**. |

---

## 2. Bukti Sebelum & Sesudah Perbaikan

### 2.1. Reproduksi Awal Sebelum Perbaikan R6
Menjalankan `tests/Feature/AuditR6Test.php` sebelum perbaikan R6 menghasilkan `FF` (`Tests: 2, Assertions: 6, Failures: 2`):
- `test_cancellation_history_is_retained` — **FAIL** (baris `pemanfaatan_tahapan` tahap `pengakhiran` terhapus permanen lewat `destroyTahapan`).
- `test_cancelled_contract_remains_in_register` — **FAIL** (kontrak dibatalkan ter-*soft-delete* lewat `destroy` dengan `deleted_at` terisi).

### 2.2. Suite Regresi Lengkap PHPUnit (R1 + R2 + R3 + R4 + R5 + R6)
Perintah:
```bash
vendor/bin/phpunit tests/Feature/AuditR2Test.php tests/Feature/AuditR3Test.php tests/Feature/AuditR4Test.php tests/Feature/AuditR5Test.php tests/Feature/AuditR6Test.php tests/Feature/PemanfaatanBmdTest.php tests/Feature/PriorityOneRbacTest.php --testdox
```
Hasil:
```text
Audit R2 (Tests\Feature\AuditR2)
 ✔ Partial capacity
 ✔ Overlapping successor
 ✔ Report year
 ✔ Cancelled contract rejects new payment
 ✔ Manual bgs
 ✔ Opd subunit consistency

Audit R3 (Tests\Feature\AuditR3)
 ✔ Successor edit overlap and parent edit boundaries
 ✔ Artisan successor activation lifecycle and idempotency
 ✔ Cancelled deleted missing parent and expired successor are held
 ✔ Unknown capacity and explicit partial area rules
 ✔ Atomic sequence preserves format and continuity

Audit R4 (Tests\Feature\AuditR4)
 ✔ Capacity at effective date
 ✔ Manual cancelled parent
 ✔ Manual early
 ✔ Manual due
 ✔ Manual early and expired preserve status and history
 ✔ Manual due updates history cache and scheduler does not duplicate
 ✔ Invalid capacity hold is idempotent and does not block other valid pair

Audit R5 (Tests\Feature\AuditR5)
 ✔ Cancelled successor cannot be reactivated via edit
 ✔ Cancellation requires reason on edit
 ✔ Create cannot set dibatalkan and forms hide dibatalkan option
 ✔ Repeated cancellation preserves initial audit and blocks edit or terminate

Audit R6 (Tests\Feature\AuditR6)
 ✔ Cancellation history is retained
 ✔ Cancelled contract remains in register
 ✔ Valid draft deletion and cancelled ui protections

Pemanfaatan Bmd (Tests\Feature\PemanfaatanBmd)
 ✔ Admin dapat mengakses halaman utama dan lookup aset
 ✔ P1 01 isolasi aset opd dan penolakan aset instansi lain
 ✔ P1 02 opd tidak bisa ubah kontrak aktif dan admin wajib alasan koreksi
 ✔ P1 03 tolak kontrak aktif tanpa objek valid atau tanggal dan validasi bgs saat edit
 ✔ P1 04 dan p1 05 realisasi rkud terverifikasi dan proteksi hapus pembatalan
 ✔ P1 06 pasal 155 permendagri 7 2024 tenggat 2 bulan dan perpanjangan lanjutan
 ✔ P1 07 anti bentrok periode objek dan p2 01 kode atomik

Priority One Rbac (Tests\Feature\PriorityOneRbac)
 ✔ Guest cannot access settings or pinjam pakai
 ✔ Non superadmin cannot access settings
 ✔ Opd and kpb cannot access vehicle and pinjam pakai imports

OK (35 tests, 361 assertions)
```
- **Total Tes:** `35 passed`, `0 failed`, `0 skipped` (`361` asersi) — melampaui target minimal `34/34` dengan mempertahankan seluruh tes R2–R5 dan 2 tes bawaan R6 secara utuh ditambah uji positif penghapusan draf sah & proteksi UI.

### 2.3. Hasil Pengujian Konkurensi Paralel (`concurrency-r3-verify.php`)
| Skenario Uji Konkurensi | Total Permintaan | Sukses | Kode Unik | Ditolak Bisnis | Deadlock Internal | Retry | Kegagalan Akhir |
|---|---:|---:|---:|---:|---:|---:|---:|
| **Putaran 1:** `4 × 20 generateKode(KSP)` — Prefix Baru | 80 | **80** | **80** | 0 | 0 | 0 | **0** |
| **Putaran 2:** `4 × 20 generateKode(KSP)` — Prefix Existing | 80 | **80** | **80** | 0 | 0 | 0 | **0** |
| **Lintas Putaran (1 + 2)** | 160 | **160** | **160** (0 duplikat) | 0 | 0 | 0 | **0** |
| **Skenario 3:** `4 × 5 createPemanfaatan` (Objek Berbeda) | 20 | **20** | **20** | 0 | 5 | 5 | **0** |
| **Skenario 4:** `4 × 1 createPemanfaatan` (Perebutan 1 Objek Sama) | 4 | **1** | **1** | **3** | 0 | 0 | **0** |

### 2.4. Verifikasi Scheduler, Build & Kebersihan Diff
- `php artisan schedule:list`: menampilkan `5 0 * * *  php artisan pemanfaatan:activate-due-successors` (`Asia/Makassar` / WITA).
- `npm run build`: **PASS** (`✓ built in 1.80s`, exit code `0`).
- `git diff --check`: **BERSIH** (exit code `0`).

---

## 3. Daftar Berkas yang Diubah / Ditambahkan pada R6

- `app/Http/Controllers/Pemanfaatan/PemanfaatanController.php` (`destroy()` dan `destroyTahapan()` dengan transaksi, `lockForUpdate()`, dan cek `isCancelled()`)
- `resources/views/pemanfaatan/show.blade.php` (sembunyikan kolom/tombol hapus tahapan untuk kontrak dibatalkan)
- `resources/views/pemanfaatan/index.blade.php` (sembunyikan tombol edit & hapus untuk kontrak dibatalkan)
- `tests/Feature/AuditR6Test.php` (2 tes bawaan R6 + uji positif hapus draf sah & proteksi UI)
- `docs/audit/pemanfaatan/r6/TANGGAPAN-AUDIT-R6.md`, `AI_HANDOVER.md`, & `PROJECT_MASTER.md`
