# Tanggapan & Tindak Lanjut Audit Pemanfaatan BMD R2

- **Tanggal Tanggapan:** 28 Desember 2026
- **Commit Baseline Audit R2:** `2fb86d75093a34145071d1958bcb41e4fb302004` (`2fb86d7`)
- **Commit Perbaikan R2:** `0e2e7e9b8c98c8f7b68c2dc0938687f28c3b4f01` (`0e2e7e9`)
- **Acuan Audit:** [`AUDIT-R2.md`](AUDIT-R2.md) & [`README.md`](README.md)
- **Catatan Berkas Audit:** Berkas asli [`AuditR2Test.php`](AuditR2Test.php) dipertahankan utuh di folder audit ini; salinan dengan ekspektasi terbalik disimpan sebagai tes regresi permanen di `tests/Feature/AuditR2Test.php`.

---

## 1. Status Penutupan Temuan P1 (6 Temuan Audit R2)

| ID | Tes Reproduksi R2 | Status | Commit | Implementasi Perbaikan | Nama Tes Regresi & Hasil |
|---|---|---:|---|---|---|
| **P1-07 (a)** | `test_partial_capacity` | **DITUTUP** | `0e2e7e9` | `PemanfaatanService::assertNoObjectOverlap()` kini mengunci baris master aset (`AsetTanah` / `Bangunan` / `Vehicle` dengan `lockForUpdate()`), mengelompokkan objek berulang dalam satu pengajuan, mewajibkan `luas_dimanfaatkan_m2 > 0` untuk lingkup `sebagian`, dan menjalankan pemeriksaan kapasitas *sweep-line* pada setiap irisan tanggal agar total luas tidak melampaui `luas` / `luas_lantai` master. | `AuditR2Test::test_partial_capacity` — **PASS** (uji 600+600 > 800 ditolak, tepat 600+200 = 800 lulus, periode terpisah 2028–2029 lulus, objek duplikat 500+400 dalam 1 pengajuan ditolak). |
| **P1-07 (b)** | `test_overlapping_successor` | **DITUTUP** | `0e2e7e9` | `PemanfaatanService::extendPemanfaatan()` kini memeriksa `$mulaiBaru->lte($lockedParent->tanggal_selesai)` saat baris induk dikunci dan menolak kontrak penerus yang tumpang tindih dengan akhir induk. Ditambahkan `PemanfaatanService::activateDueSuccessors(?Carbon $asOfDate)` untuk mengalihkan status penerus `disetujui -> aktif` dan induk `aktif -> diperpanjang` secara atomik pada tanggal efektif. Fixture `PemanfaatanBmdTest::test_p1_06_*` juga diperbaiki agar memakai tanggal penerus non-tumpang tindih. | `AuditR2Test::test_overlapping_successor` & `PemanfaatanBmdTest::test_p1_06_pasal_155_permendagri_7_2024_tenggat_2_bulan_dan_perpanjangan_lanjutan` — **PASS**. |
| **P1-04** | `test_report_year` | **DITUTUP** | `0e2e7e9` | `PemanfaatanService::buildQuery()` memisahkan 3 filter eksplisit: `tahun_kontrak`, `tahun_kewajiban` (menyaring `total_tagihan` berdasarkan `periode_tahun`), dan `tahun_kas` (menyaring `total_terbayar` berdasarkan `YEAR(COALESCE(tanggal_bayar, verified_at))` khusus setoran terverifikasi & tidak dibatalkan). Parameter legacy `tahun` diselaraskan ke `tahun_kas` agar tidak menjumlah lintas tahun. Tampilan `resources/views/pemanfaatan/laporan/index.blade.php` menampilkan ketiga kontrol tersebut dan meneruskannya seragam ke ringkasan, Excel, dan PDF. | `AuditR2Test::test_report_year` — **PASS** (`tahun=2026` menghasilkan `200`, `tahun_kas=2026` menghasilkan `200`, bukan `300`). |
| **P1-05** | `test_cancelled_contract_accepts_new_payment` | **DITUTUP** | `0e2e7e9` | `PemanfaatanPembayaranController::store()` menolak pencatatan tagihan/setoran baru pada kontrak yang sudah dibatalkan (`cancelled_at !== null` atau `status === dibatalkan`). `PemanfaatanPembayaranController::verify()` memverifikasi ulang status kontrak induk dan menolak pengesahan setoran pending apabila kontrak sudah dibatalkan, sementara histori setoran terverifikasi sebelum pembatalan tetap dipertahankan utuh. | `AuditR2Test::test_cancelled_contract_rejects_new_payment` — **PASS**. |
| **P1-03** | `test_manual_bgs` | **DITUTUP** | `0e2e7e9` | `StorePemanfaatanRequest` dan `UpdatePemanfaatanRequest` kini mewajibkan tautan referensi Tanah KIB A valid (`aset_tanah_id` tidak kosong) untuk aktivasi/persetujuan (`status` `disetujui` atau `aktif`) bentuk `BGS` dan `BSG`. Entri tanah manual tanpa `aset_tanah_id` ditolak pada status `disetujui`/`aktif` (hanya diperbolehkan sementara pada tahap `draft`/`diusulkan` untuk rekonsiliasi). | `AuditR2Test::test_manual_bgs` & `PemanfaatanBmdTest::test_p1_03_tolak_kontrak_aktif_tanpa_objek_valid_atau_tanggal_dan_validasi_bgs_saat_edit` — **PASS**. |
| **P1-01** | `test_opd_subunit_consistency` | **DITUTUP** | `0e2e7e9` | `PemanfaatanService::assertAssetBelongsToScope()` kini memeriksa konsistensi `opd_id` dan `sub_opd_id` aset terhadap `opd_id` dan `sub_opd_id` tujuan perjanjian untuk **semua peran** (OPD induk, KPB, Admin, dan Superadmin), bukan hanya cabang Admin. OPD induk tidak lagi dapat menautkan aset milik Sub-OPD Satu ke usulan untuk Sub-OPD Dua. | `AuditR2Test::test_opd_subunit_consistency` — **PASS**. |

---

## 2. Status Temuan Lanjutan (P2) & Item Menunggu Keputusan BPKAD

| ID | Status | Keterangan Tindak Lanjut |
|---|---:|---|
| **P2-01** | **DITUTUP** (`0e2e7e9`) | `PemanfaatanService::generateKode()` diperkuat menggunakan `DB::table('pemanfaatan_sequences')->insertOrIgnore(...)` sebelum `lockForUpdate()` agar inisialisasi prefix pertama aman terhadap permintaan paralel. |
| **P2-02** | **DITUTUP** (`0e2e7e9`) | Formulir `resources/views/pemanfaatan/_form.blade.php` kini menyediakan kolom pencarian master aset langsung ke endpoint terpaginasi `GET /pemanfaatan/lookup-aset`, sehingga aset di luar 500 baris awal dapat dicari dan dipilih saat tambah baru maupun edit. |
| **P2-03** | **MENUNGGU KEPUTUSAN BPKAD** | Pemisahan penuh tabel tagihan/kewajiban vs tabel cicilan multi-setoran (*one-to-many* per tagihan) belum diubah pada rilis ini; menunggu konfirmasi mekanisme penagihan cicilan dari Bidang Aset / Perbendaharaan BPKAD. |
| **P2-04** | **MENUNGGU KEPUTUSAN BPKAD** | Aktivasi opsi `KETUPI` serta kriteria pengecualian jangka waktu Sewa (>5 tahun) dan KSP (>30 tahun) menunggu penetapan kebijakan daerah (Perda/Perbup Kabupaten Donggala). |
| **P2-05** | **MENUNGGU KEPUTUSAN BPKAD** | Dokumentasi `PROJECT_MASTER.md` & `AI_HANDOVER.md` telah diperbarui. Pemasangan FK lintas-tabel ke `aset_tanah`/`aset_bangunan`/`opds`/`sub_opds` sengaja ditahan karena tabel legacy `aset_tanah` menggunakan `unsignedInteger` (`id_aset`) dan instalasi uji memiliki riwayat perbedaan tipe kolom pada migrasi lama; kebijakan penghapusan master & retensi snapshot menunggu persetujuan arsitektur database BPKAD. |

---

## 3. Bukti Pengujian & Verifikasi Teknis

Seluruh verifikasi dijalankan pada lingkungan pengembangan dengan database pengujian terpisah (`e_randis_php_testing`, transaksi rollback):

1. **Suite Regresi PHPUnit (`AuditR2Test` + `PemanfaatanBmdTest` + `PriorityOneRbacTest`):**
   ```text
   PASS  Tests\Feature\AuditR2Test
     ✓ partial capacity
     ✓ overlapping successor
     ✓ report year
     ✓ cancelled contract rejects new payment
     ✓ manual bgs
     ✓ opd subunit consistency

   PASS  Tests\Feature\PemanfaatanBmdTest
     ✓ admin dapat mengakses halaman utama dan lookup aset
     ✓ p1 01 isolasi aset opd dan penolakan aset instansi lain
     ✓ p1 02 opd tidak bisa ubah kontrak aktif dan admin wajib alasan koreksi
     ✓ p1 03 tolak kontrak aktif tanpa objek valid atau tanggal dan validasi bgs saat edit
     ✓ p1 04 dan p1 05 realisasi rkud terverifikasi dan proteksi hapus pembatalan
     ✓ p1 06 pasal 155 permendagri 7 2024 tenggat 2 bulan dan perpanjangan lanjutan
     ✓ p1 07 anti bentrok periode objek dan p2 01 kode atomik

   PASS  Tests\Feature\PriorityOneRbacTest
     ✓ guest cannot access settings or pinjam pakai
     ✓ non superadmin cannot access settings
     ✓ opd and kpb cannot access vehicle and pinjam pakai imports

   Tests:    16 passed (154 assertions)
   Duration: 4.71s
   ```
2. **Kompilasi Frontend (`npm run build`):** `✓ built in 5.66s` (exit code `0`).
3. **Kebersihan Diff (`git diff --check`):** Bersih (exit code `0`).
4. **Berkas yang Diubah pada Commit `0e2e7e9`:**
   - `app/Services/Pemanfaatan/PemanfaatanService.php`
   - `app/Http/Requests/Pemanfaatan/StorePemanfaatanRequest.php`
   - `app/Http/Requests/Pemanfaatan/UpdatePemanfaatanRequest.php`
   - `app/Http/Controllers/Pemanfaatan/PemanfaatanPembayaranController.php`
   - `resources/views/pemanfaatan/_form.blade.php`
   - `resources/views/pemanfaatan/laporan/index.blade.php`
   - `tests/Feature/AuditR2Test.php`
   - `tests/Feature/PemanfaatanBmdTest.php`

---

## 4. Kesiapan Audit Ulang (Codex Linux)

Untuk melakukan audit ulang di lingkungan Linux:
1. Checkout commit perbaikan `0e2e7e9` (atau commit terbaru yang menyertakan `TANGGAPAN-AUDIT-R2.md`).
2. Jalankan migrasi pada database uji (`pemanfaatan` + `sub_opds`).
3. Jalankan:
   ```bash
   php artisan test tests/Feature/AuditR2Test.php tests/Feature/PemanfaatanBmdTest.php tests/Feature/PriorityOneRbacTest.php
   ```
4. Seluruh 6 perilaku bermasalah pada Audit R2 kini telah dibalik menjadi tes regresi positif dan lulus 16/16 (154 asersi).
