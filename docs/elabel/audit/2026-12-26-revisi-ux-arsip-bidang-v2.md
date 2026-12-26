# Laporan Revisi Final UX Arsip Bidang V2 (Tindak Lanjut Audit Codex) · 26 Desember 2026

**Lokasi kerja terisolasi:** Git worktree `/tmp/sipat_ux_v2` (direktori production `/home/arif/Projek/SIPAT_Terpadu` **tidak diubah, tidak di-checkout, tidak di-build, dan tidak disentuh** selama seluruh proses revisi V2).
**Branch & commit awal:** `dev/hydrogen-ux-arsip-bidang` @ `8d50a88` (baseline `main` @ `1d3066f`)
**Branch revisi V2:** `dev/hydrogen-ux-arsip-bidang-v2`
**Commit implementasi sebelum dokumentasi:** `c3573c3`
**Lingkungan uji:** PHP 8.3.33, SQLite terisolasi `/tmp/sipat_ux_v2_testing.sqlite` dengan **`DB_FOREIGN_KEYS=true`** (`PRAGMA foreign_keys = ON`, `PRAGMA foreign_key_check = 0`), `vendor/` fisik terpisah di `/tmp/sipat_ux_v2/vendor`, `.env` sintetis khusus testing tanpa rahasia production, `CACHE_STORE=array`, `SESSION_DRIVER=array`, `QUEUE_CONNECTION=sync`, `MAIL_MAILER=array`, `Storage::fake('local')`, Vite 6.4.2 (`public/build` lokal di `/tmp/sipat_ux_v2/public/build`).
**Migrasi baru:** 0 · **Rute baru:** 0 (tetap 133 rute `elabel/dynamic`) · **SSO:** tetap terhapus.

---

## 1. Daftar Commit Revisi V2 (`8d50a88..HEAD`)

1. `d0452b2` — `fix(arsip): responsive service decisions and narrow panels` (F01 & F04)
2. `025b2ab` — `fix(arsip): complete remote search pagination and filters` (F02 & F03)
3. `4a55647` — `fix(arsip): improve archive filter accessibility` (F05)
4. `c3573c3` — `test(arsip): add UX revision regression coverage` (Regression tests F01–F05)
5. Commit dokumentasi ini — `docs(arsip): document UX revision V2 verification`

---

## 2. Analisis Penyebab, Implementasi & Status F01–F05

| Temuan | Penyebab | Implementasi Perbaikan | Status Verifikasi |
|---|---|---|---|
| **F01 · Tombol persetujuan terpotong** *(Prioritas Tinggi)* | Pada layout Classic 1366 px dengan sidebar terbuka (~260 px), panel kanan layanan (`col-lg-8`) hanya mendapat lebar ~729 px, sedangkan breakpoint `d-xl-block` aktif pada viewport `>= 1200 px` sehingga merender tabel 850 px di ruang ~729 px. | Menerapkan **CSS Container Queries** scoped pada `.arsip-bidang-scope .arsip-adaptive-panel` (`container-type: inline-size; container-name: arsip-panel;`) di `resources/css/pages/_arsip-bidang.scss` (tanpa mengubah `_tables.scss` global). Tabel hanya muncul saat ruang panel aktual `>= 880 px` (dengan `min-width: 0`); di bawah 880 px (termasuk Classic 1366 px panel ~729 px) otomatis merender kartu sehingga tombol **Setujui** & **Tolak** langsung terlihat tanpa scroll horizontal. Satu modal `#modalLoanDecision` dipertahankan. | **Lulus (kode, CSS build, PHPUnit)** · Verifikasi Chrome nyata: **TERHALANG di sandbox** (Chrome/Playwright tidak terpasang; siap diuji ulang Codex). |
| **F02 · Paginasi pencarian dokumen belum lengkap** *(Prioritas Tinggi)* | `arsip-remote-select.js` hanya memuat `per_page=20` halaman 1 tanpa mengirim parameter `page`, tanpa tombol muat lanjutan/infinite scroll, dan tanpa melacak `has_more`/`last_page`. | Memperbarui `resources/js/arsip-remote-select.js` dengan state paginasi penuh (`page=1..N`), tombol **Muat Lebih Banyak** (menampilkan `Menampilkan X dari Y`) + **infinite scroll** di dropdown Tom Select, `score: () => () => 1` agar hasil halaman 2+ tidak terfilter ulang di klien, reset halaman saat kata kunci/filter berubah, `loadedKeys` anti-duplikasi, `AbortController` + `requestSeq` + guard `unit_id`, penanganan gagal + **Coba lagi**, serta debounce 300 ms. Diterapkan pada Layanan, Pemindahan, dan Pemetaan Unggah Massal. | **Lulus (PHPUnit 125 dokumen / 45 kata sama hingga hasil ke-41 pada halaman 3, 0 duplikasi, isolasi unit & sensitif)** · Uji interaktif Chrome nyata: **TERHALANG di sandbox**. |
| **F03 · Filter tahun dan box belum terhubung** *(Prioritas Menengah)* | Backend `catalog.search` sudah menerima `tahun` dan `box_id`, tetapi frontend Layanan, Pemindahan, dan Unggah Massal belum menyediakan kontrol filter dan `getExtraParams`. | Menambahkan `$boxes` pada `ArchiveOperationsController::servicesIndex()` dan `ArchiveBatchController::uploadsIndex()`; menambahkan panel **Filter Pencarian** yang dapat dilipat (`collapse`) berisi input **Tahun**, select **Box Arsip**, badge indikator aktif (`N aktif`), dan tombol **Reset Filter** pada `services.blade.php`, `movements.blade.php`, dan `uploads/index.blade.php`; terhubung melalui `getExtraParams` dan `reloadArchiveSearch()` untuk mereset paginasi ke halaman 1. | **Lulus (PHPUnit filter tahun+box, penolakan box unit lain, dan keberadaan kontrol UI)** · Uji interaktif Chrome nyata: **TERHALANG di sandbox**. |
| **F04 · Responsivitas pemindahan dan retensi** *(Prioritas Menengah)* | Panel kanan `movements.blade.php` dan `retentions/rules.blade.php` memicu scroll horizontal pada Classic 1366 px (terang & gelap) karena breakpoint viewport tidak memperhitungkan lebar panel aktual. | Menerapkan `.arsip-adaptive-panel` (`@container arsip-panel (min-width: 880px)`) pada `movements.blade.php` dan menyatukan `retentions/rules.blade.php` menjadi satu daftar responsif tunggal tanpa duplikasi form pengesahan (`Sahkan`). Nama dokumen panjang memakai `.arsip-break-anywhere`. | **Lulus (kode, CSS build, PHPUnit anti-duplikasi form)** · Verifikasi Chrome nyata: **TERHALANG di sandbox**. |
| **F05 · Aksesibilitas filter** *(Prioritas Rendah)* | Input pencarian `q` dan select `state`/`kind` pada `imports/index.blade.php` & `uploads/index.blade.php` belum memiliki `<label for>` + `id` unik, dan input hasil transformasi Tom Select belum menyalin nama aksesibel. | Menambahkan `<label class="visually-hidden" for="...">` + `id` unik pada 4 kontrol filter impor/unggah (`filterImportBatchQ`, `filterImportBatchState`, `filterUploadBatchQ`, `filterUploadBatchKind`), menambahkan `.arsip-bidang-scope` & fokus ring `.ts-wrapper.focus .ts-control`, serta menyalin `aria-label` & `aria-describedby` ke `control_input` Tom Select di `arsip-remote-select.js` dan `app.js`. | **Lulus (PHPUnit & inspeksi kode)** · Uji pembaca layar & keyboard browser nyata: **TERHALANG di sandbox**. |

---

## 3. Penanganan Skema SQLite Pengujian (Temuan 4)

- **Penyebab perbedaan skema:** Pada migrasi awal `2026_08_22_113900_add_sipat_opd_id_to_elabel_tables`, kolom `sipat_opd_id` mereferensi `opd(id)`. Migrasi `2026_09_15_110000_unify_master_opd_tables` memindahkan FK ke `opds(id)` menggunakan sintaks khusus MySQL (`SET FOREIGN_KEY_CHECKS=0; ALTER TABLE ...`). Selain itu, `aset_bangunan.aset_tanah_id` di migrasi awal mereferensi `aset_tanah(id)` alih-alih `aset_tanah(id_aset)`.
- **Solusi pada database uji terisolasi (`/tmp/sipat_ux_v2_testing.sqlite`):**
  1. Menjalankan seluruh migrasi Laravel pada file SQLite kosong (melewati 2 migrasi yang mengandung `SET FOREIGN_KEY_CHECKS` / `SET SESSION sql_mode`).
  2. Memperbarui definisi FK pada `sqlite_master` untuk menyelaraskan referensi `opd(id)` → `opds(id)` (termasuk `elabel_bpkb.sipat_opd_id`, `elabel_sertifikat_tanah.sipat_opd_id`, `elabel_surat_penyerahan.sipat_opd_id`, `elabel_bpkb_deletes.sipat_opd_id`, `elabel_loans`, `aset_tanah`, `aset_bangunan`, `opd_mappings`) dan `aset_tanah(id)` → `aset_tanah(id_aset)`, lalu `VACUUM`.
  3. Mengaktifkan `DB_FOREIGN_KEYS=true` (`PRAGMA foreign_keys = ON`) dan memverifikasi `PRAGMA foreign_key_check` menghasilkan **0 pelanggaran** serta `elabel_bpkb.sipat_opd_id -> opds.id`.
  4. **Tidak ada modifikasi pada logika BPKB maupun skema/migrasi production.**

---

## 4. Hasil Pengujian & Isolasi

| Pengujian | Hasil | Keterangan |
|---|---|---|
| PHPUnit `Archive\|Elabel` (SQLite `/tmp/sipat_ux_v2_testing.sqlite`, `DB_FOREIGN_KEYS=true`) | **LULUS — 225 tes, 3.795 asersi, 0 gagal, 0 error** | Termasuk `ElabelBpkbArchiveTest` & 3 tes baru `ArchiveUxRevisionV2Test` (53 asersi). |
| `npm run build` di `/tmp/sipat_ux_v2` | **LULUS** (1.70s) | Output hanya di `/tmp/sipat_ux_v2/public/build` (`app-DvbQidkY.css`, `app-C-LnHkPU.js`). |
| `php -l` & `git diff --check` | **LULUS** | 0 galat sintaks, 0 konflik whitespace. |
| Isolasi direktori production (`/home/arif/Projek/SIPAT_Terpadu`) | **TERVERIFIKASI** | Branch tetap `dev/hydrogen-ux-arsip-bidang`, `HEAD` tetap `8d50a88`, working tree bersih, tidak ada build/migrasi/edit selama revisi V2. |
| MySQL 8 terisolasi dengan cache (`config:cache`, `route:cache`, `view:cache`) | **TERHALANG di sandbox** | Tidak ada instance MySQL 8 uji terpisah di dalam sandbox; dilarang mengakses MySQL production. |
| Pengujian browser Chrome nyata (360/390/768/1366/1920 px, Classic/Horizontal, Light/Dark, 21 halaman) + bukti visual | **TERHALANG di sandbox** | Binary Chrome/Chromium/Playwright tidak terpasang di lingkungan sandbox ini. |

---

## 5. Sisa Risiko & Tindak Lanjut

1. **Verifikasi akhir Codex** diperlukan untuk menjalankan:
   - Regresi MySQL 8 terisolasi dengan cache konfigurasi, rute, dan tampilan pada cabang `dev/hydrogen-ux-arsip-bidang-v2`.
   - Verifikasi Chrome nyata (336+ kombinasi termasuk 1920 px) untuk memastikan 0 scroll horizontal pada `services`, `movements`, dan `retention-rules` (F01 & F04), paginasi halaman ke-3 / hasil ke-41 pada dropdown Tom Select (F02), filter Tahun & Box (F03), serta nama aksesibel (F05).
2. **Catatan pemulihan aset production (di luar wewenang revisi ini):** Karena sebelumnya build kandidat V1 sempat berjalan di `/home/arif/Projek/SIPAT_Terpadu` sebelum peringatan lingkungan production diterima, pengelola server perlu meninjau kembali penyajian aset `public/build` di direktori production sesuai prosedur server (revisi V2 sengaja tidak menyentuh atau melakukan rollback production sesuai instruksi).
3. **UAT A9 bersama petugas Unit 1** tetap terbuka sebelum integrasi ke `main` dan perluasan pilot.

---

## 6. Revisi Tambahan V2.1 — Perbaikan F02-R1 (Pencarian Berulang `alpha → beta → alpha`)

Menindaklanjuti verifikasi independen Codex terhadap commit `7f57a85` (`/tmp/uxv2-audit.vzMnZZzJ/verifikasi-v2.md`), di mana seluruh F01, F03, F04, F05, SQLite FK, dan MySQL 8 dengan cache telah lulus, namun ditemukan **F02-R1** (pencarian berulang `alpha → beta → alpha` masih menampilkan hasil `beta`):

- **Akar masalah:** Pada Tom Select v2.4.1, `_onInput()` memanggil `shouldLoad(value)` terlebih dahulu, lalu `this.load(value)` yang mengecek `this.loadedSearches.hasOwnProperty(value)`, baru kemudian `onType`. Karena `loadedSearches['alpha']` tetap bernilai `true` setelah opsi `alpha` dibuang saat mencari `beta`, pengetikan ulang `alpha` melompati permintaan server dan `score` yang selalu `1` tetap menampilkan opsi `beta`.
- **Perbaikan pada `resources/js/arsip-remote-select.js`:**
  1. Membersihkan `this.loadedSearches = {}`, membatalkan request aktif (`AbortController`), menaikkan `requestSeq`, mereset state paginasi (`currentPage = 1`, `loadedKeys.clear()`), dan memanggil `clearOptions()` di dalam `shouldLoad(query)` (tepat sebelum `canLoad`/`load`) maupun di `load`, `fetchPage`, dan `reloadArchiveSearch`.
  2. Mengubah `score` agar hanya memberi skor `1` pada item yang benar-benar ada di `loadedKeys` (hasil resmi pencarian & halaman aktif), sehingga opsi lama atau opsi terpilih yang tidak cocok tidak pernah tampil atau dapat dipilih saat pencarian berubah atau gagal.
  3. Mengosongkan `loadedKeys` & opsi tidak terpilih ketika permintaan gagal agar tidak ada hasil lama yang dapat dipilih sebelum pengguna menekan **Coba lagi**.
- **Pengujian V2.1:**
  - `node tests/js/arsip-remote-select.test.mjs`: **LULUS 100%** pada ketiga konteks (`service`, `movement`, `upload`) mencakup: `alpha → beta → alpha` (permintaan ke-3 benar-benar terkirim, 0 hasil `beta` tersisa, `Muat Lebih Banyak` halaman 2 & 3 lalu pilih `REG-ALPHA-0041` tanpa menyentuh filter), `alpha → kosong → alpha`, filter Tahun+Box & Reset, gagal jaringan + Coba lagi, pengetikan cepat anti-stale, dan penolakan respons lintas unit.
  - `ArchiveUxRevisionV2Test`: **4/4 lulus (98 asersi)**; regresi penuh `Archive|Elabel` pada SQLite ber-FK aktif (`DB_FOREIGN_KEYS=true`): **226 tes lulus, 3.840 asersi, 0 gagal, 0 error**.
  - `npm run build` di `/tmp/sipat_ux_v2`: **Lulus** (1.67s, `app-COuVSoLP.js`).
  - Verifikasi Chrome nyata pada V2.1: **TERHALANG di sandbox** (Chrome tidak terpasang; siap untuk verifikasi akhir Codex).

---

## 7. Finalisasi V2.2 — Perbaikan F02-R2 (Pencegahan Pemilihan Hasil Lama pada Enter Cepat)

Menindaklanjuti audit independen Codex terhadap commit `874718e` (`/tmp/arsip-v21.5evmAHx9/AUDIT-V2.1.md`), di mana F02-R1 dan seluruh 226 tes MySQL 8 dengan cache (3.839 asersi) serta SQLite FK aktif (3.840 asersi) lulus, namun ditemukan **F02-R2** (menekan Enter sekitar 95 ms setelah mengganti kata kunci `alpha` → `beta` masih dapat memilih `alpha-1`):

- **Akar masalah:** Tom Select v2.4.1 memiliki `refreshThrottle` bawaan 300 ms untuk input nonkosong sehingga menunda pemanggilan `shouldLoad` selama 300 ms; selama jeda itu opsi lama masih aktif dan dapat dipilih via Enter.
- **Implementasi patch Codex (`/tmp/arsip-v21.5evmAHx9/F02-R2.patch`) + perluasan uji:**
  1. Menerapkan patch Codex secara bersih pada `resources/js/arsip-remote-select.js` (`refreshThrottle: 0`, mempertahankan `loadThrottle: 300` untuk debounce permintaan server).
  2. Menerapkan patch portabilitas `import.meta.url` pada `tests/js/arsip-remote-select.test.mjs` serta memperluas simulasi `simulateEnter()` pada jeda **95 ms**, **150 ms**, dan **250 ms** (memverifikasi 0 opsi lama terpilih, pilihan sah sebelumnya tetap dipertahankan, dan debounce server tetap 300 ms) pada ketiga konteks (`service`, `movement`, `upload`).
- **Hasil pengujian V2.2:**
  - `node --check` & `node tests/js/arsip-remote-select.test.mjs`: **LULUS 100%** pada ketiga konteks (`service`, `movement`, `upload`) termasuk `alpha → beta → alpha`, `alpha → kosong → alpha`, Enter cepat 95/150/250 ms, pemilihan ke-41 halaman 3, filter Tahun+Box & Reset, gagal jaringan + Coba lagi, respons lambat, dan penolakan lintas unit.
  - PHPUnit `Archive|Elabel` pada SQLite terisolasi (`/tmp/sipat_ux_v2_testing.sqlite`, `DB_FOREIGN_KEYS=true`): **226 tes lulus, 3.840 asersi, 0 gagal, 0 error**.
  - `npm run build` di `/tmp/sipat_ux_v2`: **Lulus** (1.85s, `app-DvcJEp4x.js`).
  - `git diff --check`: **Bersih**.
  - Pengujian Chrome nyata & MySQL 8 terisolasi dengan cache untuk V2.2: **BELUM DIUJI di sandbox** (diserahkan ke Codex untuk audit akhir; tidak ada perubahan production, tiga arsip lama, migrasi, maupun `main`; UAT A9 tetap terbuka).
