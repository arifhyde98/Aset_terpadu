# Laporan Audit Independen & Berita Acara Kesiapan Perluasan — Paket A8 & A9

- **Tanggal Audit:** 25 Desember 2026 (WITA)
- **Auditor / PM / Senior Developer:** Neon
- **Eksekutor:** Hydrogen
- **Branch Pengembangan:** `dev/neon-hydrogen-a8-a9` (bercabang dari `feat/pemisahan-3-arsip-khusus` @ `eb544fd`)
- **Branch Terlindungi (Tidak Disentuh):**
  - `main` (`4d5e943`) — bersih, tidak di-commit/merge/push
  - `dev/neon-hydrogen-a6.3.1-a7` (`51f1152`) — beku untuk audit Direktur CGPT
  - `feat/pemisahan-3-arsip-khusus` (`eb544fd`) — bersih

---

## 1. Ringkasan Cakupan yang Diaudit

### A. Paket A8 — Retensi & Tinjauan Penyusutan Arsip (JRA) (`a7c55e4`)
- **Skema Database Idempoten:** [2026_12_25_000002_create_archive_retentions_tables.php](../../../database/migrations/2026_12_25_000002_create_archive_retentions_tables.php)
  - `archive_retention_rules` (`unit_id`, `archive_type_id`, `version` immutable, `basis`, `trigger_event`, `active_months`, `inactive_months`, `final_disposition`, `approved_by`, `approved_at`).
  - `archive_retention_reviews` (`unit_id`, `archive_item_id`, `rule_id`, `trigger_date`, `inactive_on`, `due_on`, `status`, `hold_reason`, `held_by`, `held_at`, `decision`, `decision_notes`, `decided_by`, `decided_at`, `evidence_path`, `evidence_name`, `lock_version`).
- **Sakelar & Kesiapan Skema Independen:** `ARSIP_BIDANG_RETENTION_ENABLED=false` (bawaan nonaktif), `ArchiveFeatureFlag::isRetentionEnabled()`, `ArchiveSchemaReadiness::isRetentionReady()`, `EnsureArchiveFeatureEnabled`, `EnsureArchiveSchemaReady`, serta `RestrictAdminArsip::ALLOWED_RETENTION_ROUTES`.
- **Aturan Keselamatan Mutlak Terverifikasi:**
  - Nol penghapusan atau pemindahan otomatis (*zero auto-delete/auto-move*).
  - Aturan kosong atau belum disahkan (`approved_at IS NULL`) menahan evaluasi.
  - Pengesahan aturan (`approve`) dibatasi khusus `Superadmin` & `Admin` (`Admin Arsip` → `403`).
  - Penahanan aktif (*Hold*) memblokir pencatatan keputusan (`422`) sampai dilepas eksplisit.
  - Optimistic locking `lock_version` (`409 Conflict`) pada `hold`, `release-hold`, dan `decision`.
  - File bukti keputusan (*evidence*) tersimpan privat di disk `local` (`dynamic/{unit_id}/retention-evidence/{uuid}.{ext}`) dengan batas ukuran `min(system, unit)` dan unduhan terotorisasi.
- **Temuan Audit Neon yang Langsung Diperbaiki:**
  - Pada `ArchiveRetentionService::evaluateUnit()`, query awal mengambil seluruh `ArchiveItem` unit sehingga ringkasan `evaluated_total`/`created_count` berpotensi membocorkan jumlah dokumen sensitif kepada aktor tanpa grant. Diperketat menggunakan `ArchiveCatalogQuery::visibleTo($actor, $unit)` dan dibuktikan dengan asersi eksplisit di `ArchiveRetentionTest`.
- **Integrasi UI:** Tab **Aturan Retensi (JRA)** pada Form Builder (Menu 31) dan tab **Tinjauan Retensi** pada Rekapitulasi Arsip (Menu 25), seluruhnya bebas dari elemen `.alert` non-flash.

### B. Paket A9 — Uji Penerimaan Multi-Unit (Matriks U01–U10), Backup/Restore & Skalabilitas
- **Suite Uji Penerimaan Baru:** [ArchiveExpansionAcceptanceTest.php](../../../tests/Feature/ArchiveExpansionAcceptanceTest.php)
  - Simulasi **2 Unit Pengelola Arsip aktif serentak** (`Unit A` — Bidang Aset & `Unit B` — Bidang Perbendaharaan) dalam 1 OPD lengkap dengan 7 peran (`Superadmin`, `Admin`, `Admin Arsip A`, `Admin Arsip B`, `Admin Arsip Unassigned`, `OPD`, `KPB`).
  - **U01 & U07:** Nol selisih (*0 delta*) pada `elabel_bpkb`, `elabel_sertifikat`, `elabel_surat_penyerahan`, dan `elabel_boxes` sebelum & sesudah operasi penuh 2 unit; 3 arsip khusus tetap `200 OK` bagi `Superadmin`/`Admin` dan `403` bagi `Admin Arsip`.
  - **U02, U03 & U04:** Versioning v1→v2 immutable, validasi 3 bentuk dokumen, penolakan box lintas unit, isolasi penuh Unit A vs Unit B, dan pencabutan penugasan real-time (`403` seketika).
  - **U05, U06, U08 & U09:** Siklus pinjam–kembali & unggah versi file non-overwrite, privasi dokumen sensitif pada Berkas Kegiatan/Retensi, serta rekonsiliasi laporan terpisah per unit.
  - **U10:** Sakelar global OFF memblokir seluruh jalur Arsip Bidang tanpa mengganggu 3 arsip khusus; saat ON kembali, seluruh data & tinjauan retensi utuh 100%.
  - **Skalabilitas Query:** Perbandingan 3 dokumen vs 25 dokumen pada Katalog, Rekapitulasi Laporan, dan Tinjauan Retensi terkonfirmasi konstan (`<= 25` query dan selisih `<= 2`, nol N+1).
  - **Backup & Restore:** `ArchiveBackupAndRestoreProofTest` (termasuk `spatie/laravel-backup` + restore SQL ke database kedua terisolasi) lulus 100% bersama skema A8.

---

## 2. Hasil Verifikasi 5-Gerbang (MySQL `e_randis_php_testing`)

| Gerbang Verifikasi | Perintah / Cakupan | Hasil |
| :--- | :--- | :--- |
| 1. Syntax & Whitespace | `php -l` seluruh berkas PHP + `git diff --check` | **LULUS** (0 error) |
| 2. Uji Terisolasi A8 + A9 + Backup (Cache Aktif) | `config:cache`, `route:cache`, `view:cache` + `ArchiveRetentionTest`, `ArchiveExpansionAcceptanceTest`, `ArchiveBackupAndRestoreProofTest` lalu `optimize:clear` | **LULUS** — 13/13 tes (`229 assertions`, `3.98s`) |
| 3. Regresi Penuh `Archive\|Elabel` (Flag Default `false`) | `php artisan test --filter="Archive\|Elabel"` pada MySQL `e_randis_php_testing` | **LULUS** — 206/206 tes (0 kegagalan) |
| 4. Build Aset Frontend | `npm run build` | **LULUS** (`1.71s`) |
| 5. Isolasi Branch & Legacy | `git status -sb`, `git branch -vv`, cek nol perubahan 3 arsip khusus & `main` | **LULUS** |

---

## 3. Keputusan Audit & Catatan Operasional Sebelum Rollout Production
- **Keputusan:** **LULUS AUDIT TEKNIS A8 & A9** di cabang `dev/neon-hydrogen-a8-a9`.
- **Prasyarat Sebelum Aktivasi Production:**
  1. Menunggu hasil audit Direktur CGPT atas `dev/neon-hydrogen-a6.3.1-a7` dan persetujuan pengelola untuk urutan merge (`a6.3.1-a7` → `feat/pemisahan-3-arsip-khusus` → `a8-a9`).
  2. Jalankan backup database & storage sebelum migrasi `2026_12_25_000002_create_archive_retentions_tables.php` di production.
  3. Untuk Paket A8, gunakan data simulasi retensi sampai kebijakan Jadwal Retensi Arsip (JRA) resmi instansi disahkan oleh pejabat berwenang.
  4. Untuk perluasan bidang kedua (A9), tambahkan ID unit baru ke `ARSIP_BIDANG_PILOT_UNITS` setelah unit diaktivasi eksplisit oleh Superadmin.
