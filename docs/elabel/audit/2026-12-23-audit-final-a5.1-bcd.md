# Audit independen A5.1-A sampai D • 23 Desember 2026

**Belum lulus. Tahan pilot, A6 dan penerapan ke production.** Audit memakai salinan bd7e8c6 dengan 40 perubahan B–D, data sintetis, storage sendiri dan MySQL 8.0.46 privat tanpa TCP. Tidak ada perubahan kode live, migrasi produksi, commit atau sync.

## Temuan dan syarat penutupan

1. **P0 • Detail dokumen mengembalikan 500 di MySQL.** ArchiveCatalogController.php baris 203–208 menggunakan active pada archive_unit_users. Scope active() di ArchiveUnitUser memakai revoked_at IS NULL. Registrasi internal 302 lalu detail 500 bagi pengelola izin. ArchiveWebWorkflowTest.php baris 197 gagal dengan SQL 1054. Periksa hasil daftar anggota juga di SQLite. Bukti mydetail.log, myclean.log dan mycached.log.
2. **P0 • PDF baru hilang jika pemeriksaan referensi gagal sesudah commit.** Pada jalur dinamis lama, DynamicArchiveService.php baris 156–169 menangkap exception callback afterCommit lalu memanggil cleanupPaths. ArchiveFileService.php baris 254–259 memeriksa referensi di luar try. Simulasi kegagalan pembacaan referensi pada SQLite dan disk palsu menghasilkan database sudah menunjuk PDF baru, PDF lama ada, PDF baru hilang. Lihat CommitTest.php dan commit.log. Pastikan kegagalan pascacommit tidak pernah memicu pembersihan rollback. Tidak ada bukti kehilangan berkas produksi.
3. **P1 • Registrasi rahasia tersimpan lalu 403.** ArchiveCatalogController.php baris 154–179. Detail menuntut viewMetadata, panel izin ada di detail. Petugas dan Superadmin tanpa grant ditolak. Pertahankan penolakan itu, ubah tujuan sukses dan sediakan alur izin pertama. Respons JSON saat ini mengirim objek item, tinjau data yang boleh dikembalikan. Lihat browser.log dan mydetail.log. Tes observasi mencetak kode tujuan dan tidak menegaskan bahwa tujuan sukses.
4. **P1 • Form Builder belum sesuai §5.3.** forms/index.blade.php baris 29–46 dan 89–118 tidak menyediakan options atau pratinjau. Hanya satu baris awal atau tambahan. ArchiveTypeVersionService.php baris 104–119 mensyaratkan opsi untuk select. Pada catalog/create.blade.php baris 170 label dari skema dimasukkan melalui innerHTML. Gunakan textContent dan elemen terpisah untuk tanda wajib. Ini hasil telaah kode, belum diuji interaktif.
5. **Distribusi.** AUDIT-DIFF-FROM-HEAD.patch AGY memuat 64 penghapusan di luar cakupan. Patch BCD-ONLY memakai path absolut dan melewatkan AI_HANDOVER.md serta PROJECT_MASTER.md. Folder kerja AGY mode 777 dan .env 666. Batasi akses dan hindari penggunaan ulang environment itu. BCD-40.patch merupakan snapshot untuk perbaikan saja. git apply --check dan penerapan pada salinan bersih berhasil, isi 40 file identik. Saat pemeriksaan read-only dari workspace ada peringatan mode AI_HANDOVER.md, indeks Git 100755. SHA-256 snapshot 2a1a875e9f35a2de017ad796035117e0b93c589b6e1b17ac8e7b1dd114ccaeeb.

## Hasil uji

| Pemeriksaan | Hasil | Bukti lokal |
|---|---|---|
| MySQL terfokus | 78/79, satu gagal | my.log |
| MySQL seluruh Archive dan eLABEL | 110/111, satu gagal sama, 1.371 assertion. Uji awal setelah seed backup bentrok data STG dan jumlah inventaris. Diulang sesudah membersihkan fixture di DB kedua | myclean.log, mywide.log |
| MySQL config dan route cache | 16/17, satu gagal sama | mycached.log |
| SQLite terfokus dan cache | 79/79 dan 17/17 | agy.log, cached.log |
| SQLite diperluas dan semua tes | 110/111 dengan FK ElabelBpkbArchiveTest:69. Dari 189 tes penuh ada 35 error dan 1 gagal, nama sesuai baseline sebelum A0 | wide.log, full.log |
| Skema sebelum A2 hingga lengkap | Lima tahap OFF/ON sesuai 404, 503 dan 200. Dashboard dan tiga katalog khusus 200 untuk Superadmin. Migrasi kosong sempat berhenti karena FK lama aset_bangunan.opd_id 3780. Pengulangan melewati tabel yang sudah dibuat, sehingga instalasi baru dari nol belum terbukti | mysql-stage0 hingga 4, migrate.log, retry.log |
| A5.1-A | Waktu UTC, konteks unit, kesiapan skema lolos. Untuk 1, 2, 5 unit katalog tetap 9 kueri dan dashboard 25 | my*Test.log |
| Akses lintas modul | 5 role × 2 status fitur × 7 halaman. Admin Arsip mendapat 403 pada SIPAT, eRANDIS, Bangunan dan tiga katalog khusus. Dashboard Arsip 200 saat aktif. Admin dan Superadmin 200. OPD/KPB 200 di tiga modul pertama dan redirect pada eLABEL | myrole.log |
| Dua koneksi | Aktivasi satu event. Satu pemenang untuk slot terakhir, persetujuan dan pengembalian. Tiga tabel dan tiga berkas khusus tetap identik dalam skenario U07 | checks.log |
| U06 aktual | Spatie backup:run database dan file dengan config cache, impor SQL ke restore_check. Dump data berurutan 72 tabel sama SHA-256. Ukuran dan SHA-256 tujuh berkas cocok termasuk dua versi dinamis, dua berkas lama dan tiga katalog khusus | checks.log, manifest.json |
| Inventaris | Satu referensi cermin kompatibilitas, tidak ada referensi hilang atau berbagi lintas dokumen | inventory.json |
| PHP dan Vite | 326 pemeriksaan sintaks dan build lulus | lint, build.log |

## Batas verifikasi

Chrome headless merender salinan HTML hasil permintaan Laravel pada desktop 1366 dan seluler 390 piksel. Ada indikasi tombol Terapkan terpotong dan formulir sempit. Aset eksternal dibatasi. Lihat dashboard.png, dynamic.forms.index.png dan dynamic.register.create.png. Alur klik dengan JS dan SSO riil belum diverifikasi. Autentikasi pengujian memakai akun sintetis. Hasil ini tidak menyatakan kesiapan produksi.

Server sementara telah dihentikan. File log dan skrip uji di folder ini adalah bukti lokal sementara. Gunakan PROMPT-AGY.md untuk koreksi gabungan.
