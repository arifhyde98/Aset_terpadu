# Review P2.1 dan perintah kerja Hydrogen untuk P3A

28 Desember 2026 · Codex · Basis 1b0e673 dengan pekerjaan lokal sampai P2.1

**Keputusan** — Beranda diterima untuk uji coba pengembangan. Lengkapi tes kartu Arsip Keluar lalu siapkan prototipe pembanding P3A. Pilihan akhir desain registrasi menunggu bukti dari petugas. Belum ada izin untuk mengubah formulir aplikasi, menggabungkan perubahan, melakukan commit, push atau deployment.

## Bukti teknis

- [Hydrogen](14-P2-1-HASIL.md) melaporkan SQLite 276 tes dengan 5.152 asersi, tes pemilih jarak jauh dan build Vite lulus. Codex menjalankan MySQL 8.0.46 privat tanpa TCP pada salinan sementara, 276/276 lulus dengan 5.151 asersi dalam 45,999 detik. Tes Chrome perlindungan draf dijalankan sendiri dan lulus. Pemeriksaan git diff --check bersih. Catatan [migrasi MySQL lama](09-REVIEW-P0-PERINTAH-P1.md) tetap berlaku.
- Codex mengukur GET /elabel/dashboard pada Laravel PHPUnit dengan satu Admin Arsip, satu unit yang ditugaskan, satu dokumen dan 28 pengajuan sintetis. Dua putaran pemanasan lalu tujuh pengukuran per versi pada MySQL yang sama. P1 direkonstruksi dari salinan tampilan P1 serta controller dan kueri awal di direktori sementara. P1 mencatat 38 kueri per putaran dengan median 34,11 ms. P2.1 mencatat 36 kueri dengan median 33,05 ms. Pengurangan dua kueri konsisten pada sampel ini. Selisih waktu terlalu kecil untuk menyimpulkan percepatan production. Angka ini tidak dapat dibandingkan langsung dengan pengukuran SQLite Hydrogen.
- [Beranda](../../../resources/views/elabel/dashboard-unit.blade.php) sekarang mengutamakan pekerjaan positif, merangkum tautan nol, memisahkan sumber tidak tersedia, dan menghubungkan kartu digital, box serta arsip keluar ke tujuan masing-masing.

## Koreksi tes P2.1 sebelum prototipe

Pada [tes R01](../../../tests/Feature/ArchiveUxSimplificationP2HomeTest.php), dokumen REG-R01-5 langsung diberi lifecycle keluar. Beranda menghitung status tersebut sedangkan daftar state=open membaca catatan ArchiveExit. Pemeriksaan tambahan Codex dengan data uji yang sama menghasilkan kartu 1 dan daftar 0. Jumlah box 3 dan pinjaman aktif 1 sesuai. Ini menunjukkan kelemahan data uji. [Tes alur normal](../../../tests/Feature/ArchiveUxV3P1ConsistencyTest.php) lulus menggunakan transaksi pengeluaran yang membuat kedua catatan.

1. Di tes R01, buat arsip fisik pada box yang valid dan gunakan alur pengeluaran resmi dengan aktor berizin. Bandingkan angka utama setiap kartu dengan hasil daftar tujuannya. Baca elemen angka secara spesifik agar angka di keterangan tidak ikut memenuhi asersi. Untuk box, hitung elemen data pada respons.
2. Jika alur resmi berbeda dari kartu, laporkan bukti dan hentikan perubahan terkait. Jangan memperbaiki data production, mengubah query atau melonggarkan tes. Jika tes lulus, lanjutkan prototipe. Simpan perubahan tes dan bukti sebagai bagian terpisah dari P3A.

## Pemeriksaan Chrome P2.1

[Log pengujian](../../README.md#arsip-pengembangan "evidence/p2-1/codex-chrome.log") memuat 12 pemeriksaan HTML dengan data sintetis untuk tiga peran dan empat tampilan. Tiga pengujian tambahan menggunakan server lokal yang meneruskan permintaan GET ke Laravel PHPUnit sebagai Admin Arsip satu unit dengan data sintetis MySQL.

- [Sebelum](../../README.md#arsip-pengembangan "evidence/p2/p2-live-mobile.png") dan [sesudah](../../README.md#arsip-pengembangan "evidence/p2-1/p21-live-mobile.png") pada 360×800. Batas bawah angka 28 berada di y=691,61 dan bilah navigasi mulai di y=743. Keempat tombol utama setinggi 44 piksel. Hasil sama [tanpa JavaScript](../../README.md#arsip-pengembangan "evidence/p2-1/p21-live-nojs.png"). Petunjuk “Nomor atau perihal” masih terpotong pada lebar ini. Tindak lanjut kecil yang disarankan adalah memindahkan petunjuk ke label terlihat dan memakai contoh singkat di input. Catat untuk iterasi beranda berikutnya.
- [Desktop](../../README.md#arsip-pengembangan "evidence/p2-1/p21-live-desktop.png"), ponsel dan ponsel tanpa JS berhasil membuka daftar pinjaman menunggu, kembali ke beranda, menemukan dokumen latihan melalui pencarian dan membuka registrasi. Pada desktop dengan JS, menekan Enter di tautan beranda saat nomor dokumen sudah diisi memunculkan peringatan. Pembatalan mempertahankan nilai draf.
- [Keadaan kosong](../../README.md#arsip-pengembangan "evidence/p2-1/p21-admin-nojs-dashboard.png") menampilkan pesan ringkas. Belum diuji langsung melalui browser untuk login asli, pergantian unit via POST dan fitur opsional mati. Pengujian manusia belum dilakukan. Gunakan [lembar observasi](evidence/p2-1/lembar-observasi-uji-pemahaman-p2.md) sebelum menetapkan desain akhir.

## Perintah Hydrogen P3A — dua prototipe registrasi

**Tujuan** — Cari tahu apakah petugas baru terbantu oleh pembagian langkah dan apakah admin yang menginput berulang tetap cepat. P3A boleh berjalan sambil menunggu sesi manusia. Pilihan akhir dan penerapan pada aplikasi adalah keputusan P3B setelah review.

### Ruang lingkup

- Baca [rencana utama](../analisis-penyederhanaan-manajemen-arsip.md), [formulir aktif](../../../resources/views/elabel/dynamic/catalog/create.blade.php), request, controller registrasi, kebijakan izin dan tes registrasi. Buat tabel antara input aktif, aturan wajib, kondisi ditampilkan, serta lokasi pada kedua desain. Laporkan perbedaan antara kode dan rancangan.
- Selain koreksi tes R01, hanya buat berkas baru dalam docs/elabel/ux-simplification/prototype-p3a/ dan laporan 16-P3A-HASIL.md. Jangan menyentuh aplikasi, konfigurasi, database existing atau mengubah fitur di production.
- Buat index.html dan aset lokal yang dapat dibuka offline. Tampilkan penanda “Simulasi pelatihan — data tidak disimpan”. Pakai contoh sintetis dan lampiran tiruan. Tanpa permintaan jaringan, file asli, data pribadi, penyimpanan browser permanen, atau POST. Reset simulasi menghapus semua isian.
- Gunakan tampilan SIPAT yang familier. Kedua variasi menggunakan bahasa, data, aturan, dan tugas setara. Variabel pembanding utama adalah penyusunan formulir.

### Dua variasi

**A · Satu halaman** — Identitas, informasi khusus, penyimpanan dan akses tersusun vertikal. Tampilkan isian sesuai bentuk dokumen. Filter lokasi tambahan dapat dibuka saat dibutuhkan. Ringkasan sebelum simpan tersedia tanpa meninggalkan halaman.

**B · Tiga langkah** — Identitas dan informasi khusus → lokasi, file dan akses → periksa dan simpan. Gunakan indikator langkah dan tombol Kembali. Perpindahan langkah mempertahankan nilai dan tidak menyimpan arsip. Dari ringkasan, petugas bisa memperbaiki bagian tertentu. Buka bagian pertama yang salah dan arahkan fokus ke kolom terkait.

### Interaksi yang harus dicoba

1. Fisik memerlukan box. File opsional. Elektronik memerlukan file tanpa box. Gabungan memerlukan keduanya. Ketika bentuk berubah, nilai tersembunyi yang tidak relevan tidak boleh masuk ringkasan.
2. Gunakan minimal dua jenis arsip dengan isian khusus berbeda. Uji pembatalan ganti jenis, perubahan yang disetujui, box tidak cocok, map yang tidak lagi tersedia, dan filter tanpa hasil. Bedakan prasyarat belum tersedia dari hasil pencarian kosong.
3. Untuk dokumen sensitif jelaskan sebelum simpan bahwa hak membuka detail dapat memerlukan izin terpisah. Setelah simulasi berhasil, tampilkan nomor latihan dan petunjuk sesuai izin. Jangan memberi akses otomatis atau mendorong registrasi ulang.
4. Uji kesalahan kolom wajib, percobaan simpan ganda, ketikan Enter, batal meninggalkan draf, pergantian unit simulasi dan input berikutnya. Jangan membawa isian ke unit lain. Beri akses keyboard pada semua kontrol dan label terlihat. Sediakan pembanding statis untuk kondisi tanpa JS dan catat batasannya. Aplikasi asli harus tetap memiliki jalur tanpa JS saat fase implementasi.

### Pengukuran dan penyerahan

- Uji pada 360×800 dan 1366×768. Sertakan bukti kedua desain, hasil per skenario, kendala, dan cara menjalankan prototipe. Bila alat tidak tersedia, tulis NOT TESTED. Jalankan ulang tes R01, alur pengeluaran normal dan regresi Archive/Elabel pada lingkungan terisolasi. Jangan menjalankan migrasi pada database existing.
- Buat lembar pengamatan kosong. Untuk lima petugas baru dan dua admin berpengalaman, tukar urutan A/B dan B/A. Gunakan dua set data latihan setara untuk mengurangi pengaruh hafalan. Ukur tingkat selesai mandiri, waktu, kesalahan dan permintaan bantuan. Uji fisik, elektronik, gabungan, dan pemahaman akses sensitif. Ukur input lima surat berturut-turut untuk admin.
- Usulan target awal adalah empat dari lima pemula mandiri per tugas, median registrasi sederhana maksimal dua menit dan tanpa kesalahan pemberian akses atau salah unit. Bandingkan waktu input berulang dengan formulir saat ini. Pisahkan hasil mesin dari pengamatan manusia. Jangan mengarang hasil, menghubungi peserta, memilih pemenang tanpa data, atau menjadikan penantian peserta sebagai alasan menunda prototipe.
- Serahkan laporan, tautan relatif ke prototipe, bukti pengujian, daftar file dan risiko tersisa. Berhenti untuk review Codex sebelum implementasi P3B.
