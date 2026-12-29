# Review P3B dan instruksi P3B.1 untuk Hydrogen

**Keputusan Codex** — Pertahankan desain tiga langkah dan implementasi lokal. Tahan P4, penggabungan dan rilis sampai koreksi di bawah ditinjau. Jangan mengubah backend, rute, hak akses, skema, layout global atau data existing. Jangan melakukan commit, push atau deployment.

## Hasil audit

- [Laporan Hydrogen](21-P3B-HASIL.md) mencatat SQLite 279/279 dengan 5.230 asersi. Codex menjalankan MySQL 8.0.46 privat tanpa TCP pada salinan terisolasi, 279/279 dengan 5.229 asersi, 44,962 detik. Catatan instalasi kosong P0 tetap berlaku. Build Vite di salinan uji lulus. Tes JS wizard lulus. Tes draf sempat gagal saat menghapus profil Chrome lalu lulus ketika diulang.
- [Log Chrome](../../README.md#arsip-pengembangan "evidence/p3b/codex-chrome.log") memakai HTML Blade, aset build P3B dan browser lokal. Server uji meneruskan nilai multipart dan berkas sintetis ke Laravel PHPUnit dalam transaksi MySQL dengan Storage::fake. Aktor menggunakan actingAs. Hasil SAVED mencatat status HTTP, bentuk, ada box, ada referensi file dan jumlah arsip untuk nomor tersebut. Pengujian ini tidak mencakup login asli, validasi CSRF production, penyimpanan permanen atau halaman akhir setelah pengalihan.
- Lima percobaan masing-masing menghasilkan satu POST dan satu arsip. Fisik menggunakan box tanpa file, gabungan menggunakan box dan PDF, elektronik memakai PDF tanpa box. Kedua pilihan PDF tetap ada saat kembali dari tinjauan. Pengisian fisik tanpa JS berhasil pada kedua ukuran. Data diisi dengan bantuan DevTools dan navigasi dilakukan melalui klik. Belum ada hasil sesi petugas.
- Bukti lokal meliputi [ponsel langkah 1](../../README.md#arsip-pengembangan "evidence/p3b/case1-initial.png"), [langkah 2](../../README.md#arsip-pengembangan "evidence/p3b/case1-step2.png"), [langkah 3](../../README.md#arsip-pengembangan "evidence/p3b/case1-step3.png"), [desktop gabungan](../../README.md#arsip-pengembangan "evidence/p3b/case2-step3.png"), [elektronik](../../README.md#arsip-pengembangan "evidence/p3b/case3-step3.png") dan [tanpa JS](../../README.md#arsip-pengembangan "evidence/p3b/case4-initial.png").

## R01 · Tahan tinjauan lokasi yang belum selesai diperbarui

**Prioritas utama.** [Formulir](../../../resources/views/elabel/dynamic/catalog/create.blade.php) membentuk ringkasan saat masuk langkah 3 sekitar baris 1381. Pembaruan asinkron di sekitar baris 1481–1583 dapat mengubah data lokasi setelah itu. Validasi akhir memeriksa ID dan jenis box tetapi tidak menjamin ringkasan yang dibaca petugas sesuai lokasi terkini.

Reproduksi Codex menggunakan salinan sementara [tes JS](../../../tests/js/arsip-register-wizard.test.mjs) dengan fetch yang sengaja ditunda. Pilih box 1000, jalankan btnRefreshBoxOptions, lalu btnWizardStep2Next sebelum respons. Kembalikan payload unit yang benar dengan ID dan jenis box tetap sama tetapi location_short dan location_path berubah. Setelah promise selesai, archiveSelectedLocationText sudah baru, wizardReviewContent masih lama dan satu event submit lolos. [Bukti kegagalan tes tambahan](../../README.md#arsip-pengembangan "evidence/p3b/codex-refresh.log"). Belum ada bukti salah tulis data pada server.

- Cegah langkah 3 dan submit selama penyegaran lokasi yang masih relevan berlangsung. Terapkan penjagaan terpusat untuk Lanjut, indikator langkah, Enter dan submit langsung. Beri status terlihat di luar panel filter yang bisa ditutup. Menonaktifkan satu tombol saja tidak cukup.
- Saat respons terbaru diterapkan, tampilkan lokasi baru sebelum pengguna meninjau kembali. Jika box atau map hilang, pertahankan mekanisme pemilihan ulang dan konfirmasi. Jika respons gagal atau dibatalkan, jangan membuat form terkunci. Respons lama tidak boleh menimpa respons baru atau membuka kunci permintaan baru. Pertahankan perlindungan draf, file dan aturan saat beralih ke elektronik.
- Tambahkan tes yang gagal sebelum perbaikan dan lulus sesudahnya. Gunakan promise tertunda, perubahan lokasi dengan ID sama, kehilangan map, dua respons terbalik, kegagalan lalu coba ulang, dan pembatalan. Hitung jumlah submit yang lolos sebelum dan setelah tinjauan. Buktikan ringkasan sama dengan lokasi terbaru dan satu simpan sah dapat dilakukan.

## R02 · Perbaiki keterbacaan ponsel

Pada [360×800](../../README.md#arsip-pengembangan "evidence/p3b/case1-initial.png"), teks “Penyimpanan” melewati batas indikator langkah kedua. Identitas unit berulang di kepala unit dan judul registrasi. Batas bawah Jenis Arsip berada di y=757, tertutup sebagian bilah bawah yang mulai sekitar y=743.

- Gunakan label pendek “Identitas”, “Lokasi & Akses”, “Periksa” di layar sempit. Pertahankan judul lengkap per bagian, nama aksesibel, fokus dan aria-current. Cegah teks bertumpuk atau terpotong tanpa memperkecil sasaran sentuh. Pertimbangkan label tombol lanjut yang lebih pendek bila perlu.
- Hilangkan pengulangan identitas unit pada registrasi saat kepala unit sudah menampilkannya. Kurangi ruang vertikal secara lokal. Jaga akses ke Impor dan Unggah Massal. Jangan mengubah partial navigasi global atau menyembunyikan informasi unit satu-satunya.
- Uji pada 360×800 serta 1366×768 dengan dan tanpa JS. Periksa batas teks anak tombol dan posisi kontrol terhadap bilah navigasi saat halaman pertama dibuka. Periksa juga fokus kesalahan, akses keyboard dan file tetap terpilih saat Ubah.

## Penyerahan

Batasi perubahan pada Blade registrasi, gaya khusus registrasi serta tes terkait. Simpan pembanding lokal sebelum perubahan dan jangan menimpa bukti P3B. Jalankan tes JS wizard, remote select dan perlindungan draf secara terpisah, regresi Archive dan Elabel pada database uji terisolasi, build terisolasi serta git diff --check. Bila lingkungan tidak mendukung Chrome atau MySQL, tulis NOT TESTED disertai langkah reproduksi. Buat 23-P3B-1-HASIL.md dan evidence/p3b-1/ berisi bukti, risiko, daftar file, serta cara pemulihan terbatas P3B.1. Berhenti untuk review Codex.
