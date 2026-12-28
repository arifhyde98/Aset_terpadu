# Tanggapan & Tindak Lanjut Audit Pemanfaatan BMD R3

- **Tanggal Tanggapan:** 28 Desember 2026
- **Commit Acuan Audit R3 (`origin/main`):** `657fbed56622283957d0d7a8bcb69ece92e3fa81` (`657fbed`)
- **Status Git Lokal:** Perubahan tersedia langsung di working tree lokal pada workspace bersama (`main`, belum di-commit/push/merge agar dapat diperiksa langsung oleh Codex sebelum commit final).
- **Acuan Audit:** [`AUDIT-R3.md`](AUDIT-R3.md) & [`INSTRUKSI-HYDROGEN-R3.md`](INSTRUKSI-HYDROGEN-R3.md)
- **Database Uji Terisolasi:** MySQL 8.0.46 terisolasi (`/tmp/sipat-r3-mysql/mysql.sock`, database `e_randis_php_testing`); database utama (`db_sipat_terpadu`) tidak disentuh.
- **Arsip Bukti Asli R3:** Seluruh berkas asli paket audit R3 (`AUDIT-R3.md`, `INSTRUKSI-HYDROGEN-R3.md`, `AuditR3Test.php`, `sequence-r3.php`, `seq.log`, `seq2.log`, `extra.log`, `schedule.log`, `regression.log`, `build.log`) disimpan utuh di `docs/audit/pemanfaatan/r3/`. Salinan tes dengan ekspektasi terbalik & diperluas disimpan sebagai tes regresi permanen di `tests/Feature/AuditR3Test.php`.

---

## 1. Ringkasan Status Penutupan Temuan R3 (R3-01 s/d R3-04)

| ID | Referensi | Status | Ringkasan Implementasi Perbaikan | Verifikasi Utama |
|---|---|---:|---|---|
| **R3-01** | `P1-07` — Urutan tanggal induk & penerus | **DITUTUP** | Menyatukan pemeriksaan urutan tanggal di `PemanfaatanService::assertParentSuccessorDateOrder()` (mulai penerus wajib `>` akhir induk) serta penguncian keluarga kontrak berurutan ID menaik (`lockContractFamily()`) pada `extendPemanfaatan()`, `updatePemanfaatan()` (sisi penerus, sisi induk, dan aktivasi), dan `activateDueSuccessorsWithReport()`. Kegagalan validasi me-rollback transaksi sehingga data lama dan histori `pemanfaatan_tahapan` tetap utuh. | `AuditR3Test::test_successor_edit_overlap_and_parent_edit_boundaries` — **PASS** (tolak sehari sebelum & tanggal sama, terima sehari sesudah pada extend/edit penerus; tolak ubah akhir induk yang menabrak penerus; data lama & histori utuh). |
| **R3-02** | `P1-07` — Pengamanan & penjadwalan `activateDueSuccessors` | **DITUTUP** | Memperkuat `PemanfaatanService::activateDueSuccessorsWithReport()` (dan delegasi `activateDueSuccessors(): int`) untuk hanya mengaktifkan penerus `disetujui`, tidak dibatalkan/dihapus, dalam rentang periode efektif, dengan induk berstatus `aktif` yang sah, tidak dibatalkan/dihapus, dan periode induk sudah selesai (`tanggal_selesai < tanggal_bisnis`). Induk hilang, dihapus, dibatalkan, tidak aktif, periode induk belum selesai, urutan tanggal tak valid, atau penerus kedaluwarsa ditahan untuk tinjauan, dicatat ke `Log::warning` serta histori sistem idempoten di `pemanfaatan_tahapan`. Aktivasi sah memperbarui status induk (`diperpanjang`) & penerus (`aktif`), mencatat histori sistem pada keduanya, dan membersihkan cache dashboard terkait. Menambahkan perintah Artisan `pemanfaatan:activate-due-successors` (`ActivateDuePemanfaatanSuccessorsCommand`) dan mendaftarkannya di `routes/console.php` setiap hari pukul `00:05` timezone bisnis (`Asia/Makassar` / WITA) dengan `withoutOverlapping(15)`. | `AuditR3Test::test_artisan_successor_activation_lifecycle_and_idempotency`, `AuditR3Test::test_cancelled_deleted_missing_parent_and_expired_successor_are_held`, dan `php artisan schedule:list` — **PASS**. |
| **R3-03** | `P1-07` — Kapasitas master tidak valid & luas sebagian eksplisit | **DITUTUP** | Menghilangkan substitusi diam-diam luas master untuk lingkup `sebagian` di `PemanfaatanService::resolveAndValidateObjek()`. Pada `StorePemanfaatanRequest`, `UpdatePemanfaatanRequest`, dan `PemanfaatanService::assertNoObjectOverlap()`, mewajibkan luas dimanfaatkan eksplisit positif (`> 0`) dan menolak persetujuan/aktivasi/edit/perpanjangan pemanfaatan sebagian tanah/bangunan apabila kapasitas master kosong (`null`), `0`, atau negatif. Mempertahankan sweep-line kapasitas per irisan tanggal, objek berulang dalam satu pengajuan, serta menjaga alur `draft`/`diusulkan` tetap dapat disimpan. | `AuditR3Test::test_unknown_capacity_and_explicit_partial_area_rules` & `AuditR2Test::test_partial_capacity` — **PASS** (tanah & bangunan: 0, null, tepat batas, kelebihan, periode tak beririsan, draft, edit, perpanjangan). |
| **R3-04** | `P2-01` — Deadlock `generateKode` & konkurensi transaksi | **DITUTUP** | Mengganti pola `insertOrIgnore` + `lockForUpdate` (penyebab deadlock S-to-X lock upgrade MySQL 1213) dengan operasi counter atomik MySQL `INSERT ... ON DUPLICATE KEY UPDATE last_number = LAST_INSERT_ID(GREATEST(last_number, ?) + 1)` diikuti `SELECT LAST_INSERT_ID()`. Menambahkan `runWithDeadlockRetry()` (maks. 5 percobaan, backoff acak, **hanya pada transaksi terluar** `DB::transactionLevel() === 0` tanpa mengulang efek samping eksternal), pengurutan kunci konsisten (`ksort` master aset, `orderBy('id')` pada kontrak & objek), serta **current read** (`PemanfaatanObjek::where(...)->orderBy('id')->lockForUpdate()`) di `assertNoObjectOverlap()` agar transaksi paralel di bawah `REPEATABLE READ` tidak membaca snapshot MVCC lama saat perebutan objek yang sama. | `AuditR3Test::test_atomic_sequence_preserves_format_and_continuity` + `docs/audit/pemanfaatan/r3/concurrency-r3-verify.php` — **PASS** (Putaran 1: 80/80 unik, Putaran 2: 80/80 unik, 160 unik lintas putaran, 20/20 kontrak paralel objek berbeda, 1 sukses + 3 ditolak validasi pada perebutan 1 objek, 0 kegagalan akhir). |

> **Catatan Item Terpisah (P2-03, P2-04, P2-05):** Sesuai instruksi R3 dan keputusan R2, item P2-03 (skema cicilan one-to-many), P2-04 (KETUPI & pengecualian jangka waktu Perda/Perbup), dan P2-05 (kebijakan FK lintas-tabel master) tetap terpisah dan tidak diubah pada rilis ini.

---

## 2. Bukti Sebelum & Sesudah Perbaikan

### 2.1. Reproduksi Awal Sebelum Perbaikan (Baseline `657fbed` pada MySQL 8 Terisolasi)
- `AuditR3Test.php` asli (karakterisasi masalah): `OK (3 tests, 9 assertions)` — mengonfirmasi R3-01 (`test_successor_edit_overlap`), R3-02 (`test_cancelled_parent`), dan R3-03 (`test_unknown_capacity`).
- `php artisan schedule:list`: tidak memuat perintah aktivasi penerus pemanfaatan BMD.
- Konkurensi R3-04 (`seq.log` & `seq2.log` asli): 2 putaran 4×20 `generateKode(KSP)` menghasilkan 55 unik dan **25 kegagalan** `SQLSTATE[40001] MySQL 1213 Deadlock` pada masing-masing putaran.

### 2.2. Verifikasi Sesudah Perbaikan (Sebelum Pembalikan Tes)
- Menjalankan `AuditR3Test.php` asli sesudah perbaikan menghasilkan `FAILURES! Tests: 3, Assertions: 7, Failures: 3` (ketiga perilaku bermasalah telah terblokir dengan pesan validasi & status `DISETUJUI` tertahan).

### 2.3. Suite Regresi Permanen PHPUnit (Sesudah Pembalikan & Perluasan Tes)
Perintah uji pada MySQL 8 terisolasi (`e_randis_php_testing`):
```bash
vendor/bin/phpunit tests/Feature/AuditR2Test.php tests/Feature/AuditR3Test.php tests/Feature/PemanfaatanBmdTest.php tests/Feature/PriorityOneRbacTest.php --testdox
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

OK (21 tests, 258 assertions)
```
- **Total Tes:** `21 passed`, `0 failed`, `0 skipped` (`258` asersi).

### 2.4. Verifikasi Scheduler (`php artisan schedule:list`)
```text
  0 0 * * *  php artisan backup:run --only-to-disk=backups  Next Due: 14 jam dari sekarang
  0 1 * * *  php artisan backup:clean ......... Next Due: 15 jam dari sekarang
  5 0 * * *  php artisan pemanfaatan:activate-due-successors  Next Due: 14 jam dari sekarang
  * * * * *  php artisan queue:work database --queue=arsip-exports --stop-when-empty --max-time=50 --timeout=75 --tries=1 --sleep=0  Next Due: 47 detik dari sekarang
```

### 2.5. Hasil Pengujian Konkurensi Paralel R3-04
Dijalankan menggunakan skrip lintas platform (Linux & Windows) `docs/audit/pemanfaatan/r3/concurrency-r3-verify.php` bersama adaptasi `docs/audit/pemanfaatan/r3/sequence-r3-adapted.php` terhadap database uji terisolasi `e_randis_php_testing`:

| Skenario Uji Konkurensi | Total Permintaan | Sukses | Kode Unik | Ditolak Bisnis (`ValidationException`) | Deadlock Internal | Retry | Kegagalan Akhir |
|---|---:|---:|---:|---:|---:|---:|---:|
| **Putaran 1:** `4 × 20 generateKode(KSP)` — Prefix Baru | 80 | **80** | **80** | 0 | 0 | 0 | **0** |
| **Putaran 2:** `4 × 20 generateKode(KSP)` — Prefix Existing | 80 | **80** | **80** | 0 | 0 | 0 | **0** |
| **Lintas Putaran (1 + 2)** | 160 | **160** | **160** (0 duplikat) | 0 | 0 | 0 | **0** |
| **Skenario 3:** `4 × 5 createPemanfaatan` (Objek Berbeda) | 20 | **20** | **20** | 0 | 7 | 7 | **0** |
| **Skenario 4:** `4 × 1 createPemanfaatan` (Perebutan 1 Objek Sama, `seluruhnya`) | 4 | **1** | **1** | **3** | 0 | 0 | **0** |

> **Catatan Teknis Skenario 3 & 4:**
> - Pada Skenario 3, 7 konflik lock/deadlock internal pada transaksi paralel (kombinasi gap lock indeks & invalidasi cache) berhasil dipulihkan 100% secara otomatis oleh `runWithDeadlockRetry()` sehingga menghasilkan `20/20` sukses, `20` kode unik, dan `0` kegagalan akhir.
> - Pada Skenario 4, penggantian subquery `whereHas`/`with` non-locking menjadi *current read* `PemanfaatanObjek::where(...)->orderBy('id')->lockForUpdate()` menutup celah *stale MVCC snapshot* di bawah MySQL `REPEATABLE READ`, sehingga dari 4 proses serentak yang memperebutkan 1 tanah berlingkup `seluruhnya`, tepat **1** berhasil dan **3** ditolak bersih oleh validasi bisnis (`ValidationException`) tanpa kegagalan sistem.

### 2.6. Build Frontend & Kebersihan Diff
- `npm run build`: **PASS** (`✓ built in 2.78s`, exit code `0`).
- `git diff --check`: **BERSIH** (exit code `0`).

---

## 3. Daftar Berkas yang Diubah / Ditambahkan

- `app/Services/Pemanfaatan/PemanfaatanService.php` (R3-01, R3-02, R3-03, R3-04)
- `app/Http/Requests/Pemanfaatan/StorePemanfaatanRequest.php` (R3-03)
- `app/Http/Requests/Pemanfaatan/UpdatePemanfaatanRequest.php` (R3-03)
- `app/Console/Commands/ActivateDuePemanfaatanSuccessorsCommand.php` (R3-02 — baru)
- `routes/console.php` (R3-02)
- `tests/Feature/AuditR3Test.php` (tes regresi permanen R3-01 s/d R3-04 — baru)
- `docs/audit/pemanfaatan/r3/*` (arsip bukti asli R3, `sequence-r3-adapted.php`, `concurrency-r3-verify.php`, dan `TANGGAPAN-AUDIT-R3.md`)
- `AI_HANDOVER.md` & `PROJECT_MASTER.md` (pembaruan dokumentasi proyek)

---

## 4. Catatan Deployment & Kebutuhan Scheduler Server

1. **Tidak ada migrasi baru** pada perbaikan R3 ini (memanfaatkan skema `pemanfaatan_*` yang sudah ada sejak R1/R2).
2. **Kebutuhan Scheduler Server (Wajib untuk R3-02):**
   - Pastikan cron entry Laravel Scheduler aktif di server produksi/staging (zona waktu aplikasi `APP_TIMEZONE=Asia/Makassar` / WITA):
     ```cron
     * * * * * cd /path/ke/SIPAT_Terpadu && php artisan schedule:run >> /dev/null 2>&1
     ```
   - Perintah `pemanfaatan:activate-due-successors` terjadwal berjalan setiap hari pukul `00:05` WITA dengan proteksi `withoutOverlapping(15)` sehingga mencegah eksekusi ganda.
   - Untuk eksekusi manual/inspeksi tanggal tertentu dapat dijalankan dengan:
     ```bash
     php artisan pemanfaatan:activate-due-successors --date=YYYY-MM-DD
     ```
   - Kontrak penerus yang ditahan (misalnya karena induk dibatalkan/dihapus/hilang atau penerus kedaluwarsa) akan tercatat di `storage/logs/laravel.log` (level `WARNING`) dan pada riwayat `pemanfaatan_tahapan` dengan penanda `[SISTEM][TINJAUAN:<kode_alasan>]` untuk ditindaklanjuti operator/admin BPKAD.

---

## 5. Risiko Tersisa

1. **Pengujian Browser & UX Lookup Aset:** Seperti dicatat pada `AUDIT-R3.md`, formulir pencarian master aset (`/pemanfaatan/lookup-aset`) belum diaudit melalui browser penuh dan perilaku default memilih hasil pertama pada 30 hasil awal dapat disempurnakan pada iterasi UX berikutnya.
2. **Konfigurasi Cron Eksternal Server:** Aktivasi otomatis penerus bergantung pada aktifnya cron `php artisan schedule:run` pada server operasional.
3. **Item Menunggu Keputusan BPKAD (`P2-03`, `P2-04`, `P2-05`):** Tetap ditangguhkan sampai penetapan kebijakan Bidang Aset / Perbendaharaan BPKAD.
