# Audit ulang revisi R1 dan mandat R2

30 Desember 2026 · **REVISION REQUIRED** · Tahan rilis. Pertahankan pemblokiran penghapusan.

Acuan [audit awal](08-AUDIT-DIREKTUR-R1.md) dan [tanggapan Neon](09-TANGGAPAN-AUDIT-R1.md). Pemeriksaan dilakukan pada perubahan lokal termasuk file baru. Tiga berkas tes ActivityLogServiceTest, IsolatedDatabaseGuardTest dan ActivityLogTest lulus dengan 22 tes dan 293 asersi pada PHP dan SQLite dalam memori. git diff --check lulus untuk perubahan terlacak. Pengujian tambahan di bawah dilakukan terpisah.

## Prioritas perbaikan

### 1. R1.3 · P1 · Isolasi belum menjamin target koneksi efektif

[IsolatedDatabaseGuard.php](../../../../tests/Support/IsolatedDatabaseGuard.php#L36) sudah memeriksa konfigurasi sebelum persiapan skema. Namun guard mengambil database mentah, sedangkan Laravel memproses URL koneksi. Dalam simulasi tanpa membuka database tujuan, database SQLite disetel ke :memory: dengan URL sintetis yang menunjuk berkas dummy. Pemeriksaan untuk drop tabel lolos, sementara ConfigurationUrlParser menghasilkan nama berkas. Ada risiko mutasi di luar memori jika konfigurasi bertentangan. Tidak ditemukan bukti mutasi data nyata.

**Kerjakan dahulu.** Tolak URL koneksi yang terisi dan konfigurasi read/write terpisah pada semua driver untuk lingkungan khusus ini sebelum membuka koneksi. Pastikan koneksi tulis aktual sesuai dengan target yang diperiksa sebelum skema atau data disentuh. Probe MySQL saat ini memakai selectOne dengan jalur baca bawaan. Verifikasi PDO tulis secara eksplisit. Tambahkan tes konfigurasi bertentangan dan pastikan berhenti sebelum membuka target. Terapkan juga pada skrip benchmark. Untuk uji lokal gunakan DB_URL kosong secara eksplisit.

### 2. R1.1a · P1 · Nilai sensitif setelah awalan deskripsi tetap terlihat

[ActivityLogService.php](../../../../app/Services/ActivityLogService.php#L519) berhasil menyamarkan kasus asli. Dalam uji HTTP terisolasi menggunakan fixture R1, deskripsi sintetis `Verifikasi: token=CONTOHUJI` masih memperlihatkan nilai contoh satu kali di HTML dan satu kali di JSON detail. Token dalam atribut terstruktur tetap tersamarkan. Pencocokan pasangan luar yang tidak sensitif menghabiskan teks yang seharusnya diperiksa lagi.

Tambahkan regresi yang mencakup awalan kalimat, JSON dalam deskripsi, teks biasa dan payload bertingkat. Pastikan nama bidang nonsensitif tidak menutup pemeriksaan isi. Uji seluruh respons daftar, detail dan pencarian. Jangan menyertakan kredensial nyata dalam bukti.

### 3. R1.1b · P1 · Pencarian tidak konsisten setelah 5.000 kandidat

[findRedactedOnlySearchExclusions](../../../../app/Services/ActivityLogService.php#L1058) membatasi pemeriksaan pada 5.000 kandidat. Pada data sintetis dengan kata uji hanya di nilai token yang disamarkan, pencarian memberikan total 0 untuk 5.000 baris dan 1 untuk 5.001 baris. Temuan ini menyangkut hasil dan jumlah kecocokan. Nilai contoh pada kasus ini tetap tersamarkan di tampilan.

Gunakan aturan yang konsisten untuk seluruh hasil dan hitungan, termasuk tab dan halaman lanjut. Jangan sekadar menaikkan batas atau memuat semua log ke PHP. Bila cakupan tidak dapat diverifikasi, hentikan pencarian dengan pesan yang jelas tanpa hasil parsial. Tambahkan tes 4.999, 5.000, 5.001 serta data campuran dengan satu kecocokan biasa yang sah. Ukur ulang biaya pencarian setelah perbaikan.

## Hasil lainnya

- **R1.2 lulus.** Uji ulang HTTP untuk update pembayaran satu sisi menampilkan Pembaruan Data dan tidak menampilkan Data Baru. Pertahankan tes ini.
- **R1.4 memenuhi target median yang dilaporkan Neon.** [Benchmark](04-PERFORMANCE-BENCHMARK.md) mencatat median daftar halaman pertama 49,21 ms pada 10.000 dan 125,39 ms pada 100.000. Satu dari lima pengukuran 100.000 mencapai 31,12 detik. Penyebabnya belum terbukti. Pencarian meningkat dari 2,29 ke 3,37 detik. Ulangi pengukuran setelah perbaikan pada MySQL privat, pisahkan kondisi setelah pengisian data dan kondisi stabil. Simpan urutan pengukuran asli sebelum menghitung median. Saya tidak mengulang benchmark MySQL.
- **R1.5 lulus sebagian.** Chrome headless dengan profil sementara berhasil memuat komponen Blade hasil render sintetis, CSS aplikasi dan Bootstrap lokal. Pada lebar aktual 500 px (tema gelap) dan 1.366 px, Enter membuka modal, galat memunculkan coba lagi, percobaan ulang berhasil, respons lama tidak menimpa yang lebih baru, fokus kembali dan tidak ada luapan horizontal dokumen. Uji memakai fetch simulasi dan event sintetis. Lengkapi uji halaman penuh dengan aset aplikasi, endpoint uji nyata, dua baris berbeda, lebar ponsel 390 px dan pemeriksaan visual. Hindari ketergantungan profil Chrome pengguna.

## Serah terima

Neon agar menambahkan tes permanen untuk temuan di atas, memperbarui bukti 03–07 dan checklist, lalu menulis 11-TANGGAPAN-AUDIT-R2.md. Pertahankan 08–10. Tetap lokal tanpa perubahan production, migrasi aplikasi, commit, push, deployment atau perluasan ke 1B. Jangan menyentuh perubahan pengguna pada Arsip Bidang.
