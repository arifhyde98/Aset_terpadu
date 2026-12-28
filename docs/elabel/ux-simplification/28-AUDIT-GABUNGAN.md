# 28 — Audit gabungan Manajemen Arsip

## Penutupan P8 dan persiapan rilis · 28 Desember 2026

Pemilik menerima hasil pengujian dan menutup P8. Penerimaan ini berdasarkan konfirmasi pemilik. Hasil terukur dari seluruh peserta dalam rencana awal belum tersedia. Formulir observasi tetap berupa templat.

Pada pemeriksaan akhir setelah koreksi, seluruh 289 tes Archive dan Elabel lulus di MySQL privat dengan 5.520 asersi. Empat berkas tes JavaScript untuk katalog, registrasi, layanan dan pemilih jarak jauh lulus. Sebanyak 44 berkas aset di public/build identik dengan hasil build terisolasi. Manifest cocok setelah penyesuaian jalur node_modules pada salinan uji. Tidak diperlukan migrasi baru.

### Pelaksanaan rilis

1. Catat versi yang sedang berjalan dan simpan pasangan kode serta asetnya. Gunakan commit finalisasi beserta partial loan-decision-controls.blade.php. Siapkan dependensi dan jalankan `npm ci` lalu `npm run build` di direktori rilis terpisah.
2. Periksa manifest dan seluruh berkas yang dirujuk. Aktifkan kode dan aset bersama melalui prosedur rilis SIPAT. Pertahankan konfigurasi unit, izin dan penyimpanan yang berlaku.
3. Setelah aktivasi, periksa beranda, registrasi, katalog dan layanan sebagai Admin Arsip pada unit uji. Pastikan dokumen sensitif tanpa izin Lihat Metadata tidak muncul di katalog. Awasi galat aplikasi dan pemuatan CSS/JS.
4. Bila ada regresi, aktifkan kembali pasangan kode dan aset sebelumnya. Pertahankan dokumen, izin dan transaksi yang sudah tercatat.

Tindak lanjut UX mencakup tautan pengelolaan izin sensitif dan penjelasan setelah registrasi. Pembuat dokumen, termasuk Superadmin, tetap membutuhkan izin eksplisit sesuai tindakan. Penutupan ini tidak mengubah hak akses.

## Riwayat audit sebelum finalisasi

**Koreksi diterima untuk uji petugas.** Temuan kontrol keputusan tanpa JavaScript sudah ditutup. Tidak ada pekerjaan tambahan untuk Hydrogen pada paket ini.

Codex mengulang 18 tes MySQL (530 asersi), dua tes JS layanan dan build terisolasi (app-CgSvucAu.css). Semua lulus. Chrome memeriksa 24 kombinasi aksi dan pembatalan pada kartu 360×800 serta 1366×768 dan tabel 1920×1080 dengan JS aktif dan mati. Tujuan POST sesuai dan Batal tidak mengirim POST. Klik sangat cepat selama transisi modal dapat diabaikan. Pengujian setelah transisi lulus.

Putaran terakhir memakai salinan HTML sintetis dari Laravel setelah MySQL sementara berhenti pada putaran sebelumnya. Verifikasi transaksi dilakukan melalui PHPUnit. Chrome tidak mengirim keputusan nyata. Bukti lokal tersimpan di evidence/audit-final/penutup/. Manifest workspace masih menunjuk app-eTJ_JncK.css saat audit. Sertakan partial baru loan-decision-controls.blade.php dan hasil build terkini saat menyiapkan lingkungan uji. Belum ada deployment atau uji petugas.

## Bukti pemeriksaan Codex

- Salinan terisolasi, MySQL 8.0.46 privat tanpa jaringan, regresi Archive|Elabel lulus 289 tes dan 5.487 asersi. Memakai skema uji sebelumnya, bukan uji migrasi dari nol. [Laporan Hydrogen](27-P5-P6-HASIL.md) mencatat 289 tes dan 5.488 asersi SQLite.
- Empat berkas JS lulus untuk katalog, registrasi, pemilih jarak jauh dan layanan/pemindahan. Tes pelindung draf Chrome lulus saat diulang tanpa perubahan. Percobaan pertama gagal saat menghapus direktori profil sementara dengan ENOTEMPTY.
- Build Vite terisolasi lulus dan git diff --check bersih. CSS hasil audit app-wYGkulB9.css, manifest workspace masih app-eTJ_JncK.css. Cocokkan build dengan Blade saat menyiapkan lingkungan uji. Aset produksi tidak diperiksa.
- Chrome headless memakai Admin Arsip sintetis melalui Laravel dalam transaksi uji. Katalog, detail, layanan umum dan filter scan, pengembalian, pemindahan, box, map dan cek fisik menghasilkan 36 tampilan HTTP 200 pada 360×800 dan 1366×768 dengan JS aktif dan mati. Tidak terdeteksi halaman melebar melampaui viewport. Ini pemeriksaan render dan kontrol terlihat, tanpa transaksi POST lewat Chrome pada putaran ini.
- Log dan gambar ada di evidence/audit-final/ lokal. Pengujian serentak nyata, login dan CSRF produksi, serta pemahaman petugas belum dibuktikan. Gunakan lembar observasi yang ada sebelum penerapan luas.

## Riwayat koreksi Hydrogen yang sudah selesai

**Prioritas utama — keputusan layanan tanpa JavaScript.** Buka antrean dengan permohonan pending yang boleh diproses. Nonaktifkan JS dan muat ulang pada dua ukuran di atas. Kedua ukuran menampilkan kartu. Setujui Pinjam dan Tolak terlihat sebagai button biasa, tanpa formulir keputusan yang terlihat. Masalah sama berlaku pada aksi Selesaikan Scan yang memakai pola tombol tersebut.

[Blade layanan](../../../resources/views/elabel/dynamic/operations/services.blade.php) sekitar baris 326 hanya menyediakan formulir noscript dalam tabel. Kartu sekitar baris 390 bergantung pada listener JS. [SCSS](../../../resources/css/pages/_arsip-bidang.scss) memilih tabel ketika lebar panel mencapai 880 px. Desktop dengan sidebar dan kolom pengajuan pun dapat memakai kartu.

1. Gunakan satu partial keputusan yang dipakai kartu dan tabel. Saat JS mati, sediakan tindakan native yang bisa dikonfirmasi dan dibatalkan sebelum POST. Sembunyikan tombol modal yang tidak bekerja. Pertahankan identitas dokumen dan pemohon, izin, CSRF, unit, catatan sesuai aturan dan rute lama. Saat JS aktif pertahankan modal dan satu pengiriman.
2. Pada formulir tanpa JS yang belum memiliki pilihan dokumen, tampilkan petunjuk dan tautan ke katalog untuk memilih dokumen melalui detail → Ajukan Layanan. Pemilih jarak jauh kosong tanpa JS. Saat scan dipilih tanpa JS, tanggal masih bisa diisi untuk dokumen fisik. Jelaskan bahwa tenggat diabaikan untuk scan dan pastikan pengguna tetap dapat memasukkan tanggal bila beralih ke pinjam. Backend sudah menyimpan null untuk scan.
3. Uji keputusan pinjam, scan dan tolak dari kartu serta tabel, dengan dan tanpa JS, termasuk batal dan akun tanpa izin. Periksa kontrol yang benar-benar terlihat dan tujuan POST, bukan hanya keberadaan teks dalam HTML. Jalankan tes terkait, build terisolasi bila aset berubah dan git diff --check. Lampirkan hasil singkat di balasan, tanpa laporan baru. Bila Chrome tidak tersedia, sebutkan agar Codex menguji ulang bagian ini.

Batasi koreksi pada tampilan layanan, partial, gaya lokal bila perlu dan tes. Jangan mengubah backend, data riil, aset aktif atau pekerjaan lain. Tanpa commit, push atau deploy.
