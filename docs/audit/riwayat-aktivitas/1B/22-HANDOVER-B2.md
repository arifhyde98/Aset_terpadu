# 22 — Handover Tahap 1B Paket B2 kepada Direktur Proyek

**Tanggal:** 30 Desember 2026  
**Direktur Proyek:** Codex  
**Orkestrator & Eksekutor:** Neon  
**Status Akhir:** **`READY FOR DIRECTOR B2 REVIEW`**

---

## 1. Identitas Baseline & Deliverable

| Atribut | Nilai |
|---|---|
| **Baseline Git HEAD** | `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0` |
| **Salinan Kerja Terisolasi Baru** | `/tmp/sipat_1b_b2` (dibuat dari `git archive`, bukan `/tmp/sipat_1b_b1`) |
| **Berkas Patch** | [b2-isolated.patch](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/b2-isolated.patch) |
| **SHA-256 Patch** | `4f8ecbe4010ceb986e367e5e75dc3641dcc530164e930591973af9adcd87c180` |
| **Statistik Patch** | 25 berkas, **+3.675 baris**, **0 penghapusan** |
| **Verifikasi `git apply --check`** | **LULUS (exit 0)** pada salinan bersih `51c19475a0992aa7ad2a7b47f70c989b4c3e37c0` |
| **Skrip Benchmark Reproduksi** | [reproduce_benchmark_b2.php](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/reproduce_benchmark_b2.php) |

Dokumen deliverable lengkap pada `docs/audit/riwayat-aktivitas/1B/`:
- [19-B2-SKEMA-DAN-METADATA.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/19-B2-SKEMA-DAN-METADATA.md)
- [20-B2-BENCHMARK.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/20-B2-BENCHMARK.md)
- [21-B2-TEST-DAN-PEMULIHAN.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/21-B2-TEST-DAN-PEMULIHAN.md)
- [22-HANDOVER-B2.md](file:///home/arif/Projek/SIPAT_Terpadu/docs/audit/riwayat-aktivitas/1B/22-HANDOVER-B2.md)

---

## 2. Daftar Berkas dalam `b2-isolated.patch`

**Diubah (1 berkas existing):**
- `config/logging.php` (+7 baris: hanya menambah channel lokal `audit_fallback`).

**Baru (24 berkas terisolasi, default non-aktif):**
- `config/activity_b2.php`
- `database/migrations_candidates/phase1b_b2/2026_12_30_000001_create_activity_event_projections_table.php`
- `database/migrations_candidates/phase1b_b2/2026_12_30_000002_create_activity_admin_journals_table.php`
- `database/migrations_candidates/phase1b_b2/2026_12_30_000003_create_activity_retention_foundation_tables.php`
- `database/migrations_candidates/phase1b_b2/2026_12_30_000004_add_activity_source_timeline_indexes.php`
- `app/Support/Phase1bB2/B2CandidateSchemaManager.php`
- `app/Models/ActivityEventProjection.php`
- `app/Models/ActivityAdminJournal.php`
- `app/Models/ActivityRetentionPolicy.php`
- `app/Models/ActivityRetentionHold.php`
- `app/Models/ActivityRetentionRequest.php`
- `app/Models/ActivityRetentionCandidate.php`
- `app/Services/Phase1bB2/ActivityProjectionService.php`
- `app/Services/Phase1bB2/ActivityProjectionSearchService.php`
- `app/Services/Phase1bB2/ActivityAdminJournalService.php`
- `app/Services/Phase1bB2/ActivityRetentionFoundationService.php`
- `app/Services/Phase1bB2/AuditFallbackLogger.php`
- `tests/Feature/Phase1bB2/ActivityProjectionIdentityTest.php`
- `tests/Feature/Phase1bB2/ActivityAdminJournalTest.php`
- `tests/Feature/Phase1bB2/ActivityRetentionFoundationTest.php`
- `tests/Feature/Phase1bB2/ActivitySearchParityTest.php`
- `tests/Feature/Phase1bB2/B2CompatibilityAndRecoveryTest.php`
- `scripts/benchmark_b2.php`
- `scripts/test_journal_concurrency.php`

---

## 3. Rekomendasi Teknis Utama untuk Tahap B3

1. **Strategi Indeks & Pencarian:**
   - **Terima** 3 indeks sumber non-redundan (`V1D`): `activities(created_at)`, `activities(module_key, module_id, created_at)`, dan `audit_logs(created_at)` — ketiganya mendukung `ALGORITHM=INPLACE, LOCK=NONE` dan memangkas listing 100k dari **67,87 ms → 22,22 ms**.
   - **Tolak** suffix `id` eksplisit (`(created_at, id)`) karena redundan di InnoDB.
   - **Terima** `activity_event_projections` mode **`LIKE` tanpa `FULLTEXT` (`V2_PROJECTION_LIKE`)** khusus untuk pencarian teks (**15/15 paritas**, **62–89 ms @ 10k**, **268–964 ms @ 100k**, tanpa *lock* DDL, kompatibel MySQL & MariaDB).
   - **Tolak** `FULLTEXT` standar (`7/15` gagal paritas, Error 1846 `LOCK=NONE` ditolak) maupun `FULLTEXT ngram` (`1/15` gagal paritas pada `A1`, Error 1846, tidak didukung MariaDB).
   - **Pemisahan jalur baca:** tetap arahkan listing tanpa pencarian ke `V1D` (`22 ms`) dan pencarian teks ke `V2_PROJECTION_LIKE` (`268–964 ms`) agar terhindar dari biaya `GROUP BY` 236 ms pada halaman awal proyeksi.
2. **Identitas Historis & Jurnal:** pertahankan keputusan tanpa `actor_email`, tanpa backfill data lama dari `users`, serta wajibkan penulisan bukti jurnal dalam transaksi bisnis yang sama.

---

## 4. Risiko Tersisa & Pekerjaan yang Ditunda ke B3/B4

- **Metadata produksi belum diverifikasi:** checklist pada dokumen `19` wajib dijalankan atas izin pemilik sistem sebelum DDL nyata B3.
- **Regresi 57 tes 1A+B1 dengan skema B2 pada MySQL privat:** status saat ini `terhalang` pada sisa skema benchmark & kontensi lock; wajib diulang di database CI kosong sebelum integrasi B3.
- **Ruang disk proyeksi:** pada 100k baris sintetis, `activity_event_projections` berukuran **54,20 MB** (dibanding 19,75 MB gabungan 3 tabel sumber baseline). Evaluasi kapasitas disk produksi wajib dilakukan sebelum backfill.
- **Ditunda ke B3/B4:** aktivasi *writer*/*listener* kejadian bisnis, UI pengelolaan retensi/pratinjau, penetapan masa retensi resmi berbasis regulasi, serta penjadwalan operasional.

---

## 5. Keputusan yang Dibutuhkan dari Direktur & Pemilik Sistem

1. **Persetujuan Arsitektur B2:** mengesahkan `V1D` (listing) + `V2_PROJECTION_LIKE` (pencarian) serta menolak `FULLTEXT`/`ngram`.
2. **Izin Pemeriksaan Metadata Produksi Minimum:** menyetujui eksekusi kueri metadata baca-saja (daftar pada `19-B2-SKEMA-DAN-METADATA.md` §2) untuk memastikan versi MySQL/MariaDB, `sql_mode`, zona waktu, collation, kapasitas disk, dan privilege `TRIGGER`.
3. **Otorisasi Paket B3:** menyetujui mulai perancangan/implementasi *writer* atomik dan pemisahan akun DB aplikasi terbatas (`SELECT, INSERT` pada jurnal).

---

## 6. Pernyataan Kepatuhan Mutlak

- Kode aplikasi aktif pada `/home/arif/Projek/SIPAT_Terpadu` diubah: **TIDAK**
- Database produksi disentuh atau diakses: **TIDAK**
- Migrasi dijalankan pada produksi: **TIDAK**
- `.env` produksi atau cache global diubah: **TIDAK**
- `git commit`, `git push`, atau *deployment* dilakukan: **TIDAK**
- Spatie Activitylog dipasang: **TIDAK**
- Penghapusan riwayat diaktifkan: **TIDAK**
- Tahap B3 / B4 dimulai: **TIDAK**
