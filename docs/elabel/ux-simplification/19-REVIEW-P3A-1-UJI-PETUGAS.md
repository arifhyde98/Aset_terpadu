# Review P3A.1 dan panduan uji petugas

**Keputusan Codex** — Kedua prototipe diterima untuk uji petugas. P3B belum disetujui. Perubahan formulir aplikasi, commit, push dan deployment menunggu keputusan tersendiri.

## Verifikasi teknis

Codex mengulang 3 tes logika dan 7 tes DOM. Semuanya lulus. Pengujian Chrome independen menggunakan event DOM lewat file lokal dengan profil sementara. Skrip pengukuran Codex memakai ID kontrol dari halaman dan menjalankan pembanding statis dengan JavaScript dimatikan. [Log Chrome lokal](../../README.md#arsip-pengembangan "evidence/p3a-1/codex-chrome.log") berisi ukuran lebar dokumen, posisi label dan kontrol, tinggi tombol, serta hasil simpan dan reset.

| Tampilan | Batas bawah Jenis Arsip di 360×800 | Batas bawah di 1366×768 |
|---|---:|---:|
| Satu halaman | [323 px](../../README.md#arsip-pengembangan "evidence/p3a-1/A360.png") | [274 px](../../README.md#arsip-pengembangan "evidence/p3a-1/A1366.png") |
| Tiga langkah | [450 px](../../README.md#arsip-pengembangan "evidence/p3a-1/B360.png") | [360 px](../../README.md#arsip-pengembangan "evidence/p3a-1/B1366.png") |
| Statis tanpa JS | [751 px](../../README.md#arsip-pengembangan "evidence/p3a-1/C360.png") | [462 px](../../README.md#arsip-pengembangan "evidence/p3a-1/C1366.png") |

- A dan B masing-masing berhasil menyimpan satu Surat Tugas fisik sintetis pada dua ukuran. Saat penyimpanan berikutnya berlangsung, kontrol unit dan nomor terkunci sementara Reset tetap aktif. Reset setelah 50 ms diikuti tunggu 650 ms menghasilkan panel sukses tersembunyi dan penghitung kembali nol dalam 4/4 percobaan.
- Kontrol Jenis Arsip setinggi 44 px. Tidak ada luapan horizontal dokumen dan tidak ditemukan input file asli pada enam tampilan. Gambar dan log disimpan di evidence/p3a-1/ pada mesin audit, dikecualikan dari Git lokal.
- Pengujian belum mengukur kenyamanan pengguna, alur keyboard lengkap, fokus dialog pada perangkat fisik, atau penyimpanan di server. Formulir aktif belum diubah. Hasil MySQL pada [review sebelumnya](17-REVIEW-P3A-PERINTAH-P3A-1.md) merupakan hasil fase sebelumnya.

## Pelaksanaan sesi

Buka [peluncur offline](../../README.md#arsip-pengembangan "prototype-p3a/index.html") di browser. Gunakan unit UNIT-LAT-01 dan peran Admin Arsip. Jangan gunakan data atau dokumen asli. [Lembar pencatatan CSV](observasi-registrasi-p3a.csv) sudah memuat urutan tiap peserta. Kolom hasil dikosongkan. Setiap peserta menggunakan perangkat yang sama untuk kedua variasi. Catat hambatan tanpa nama peserta.

Gunakan tugas dan data T1, T2 serta T5 pada [laporan 16 bagian 7](16-P3A-HASIL.md). Untuk T2 gunakan contoh PDF sintetis yang sama. Agar perbandingan setara, gunakan pengganti berikut untuk T3 dan T4. Versi awal T3 membandingkan dua jenis dengan kolom wajib berbeda dan T4 membandingkan dua tingkat akses.

| Tugas | Set 1 | Set 2 |
|---|---|---|
| T3. Daftarkan Surat Tugas fisik dan digital, internal, lampiran PDF latihan, tanpa map | 094/501/LAT/2026, Audit A, Inspektorat A, 18 Desember 2026, BOX-STG-01 | 094/602/LAT/2026, Audit B, Inspektorat B, 19 Desember 2026, BOX-STG-02 |
| T4. Daftarkan SKP elektronik rahasia dengan PDF latihan | SK/901/LAT/2026, Penghapusan A, SK-901/2026 | SK/902/LAT/2026, Penghapusan B, SK-902/2026 |

Setelah T4 tanyakan apakah detail langsung terbuka, siapa yang mengatur izin dan apakah harus mendaftar ulang. Kunci fasilitator untuk kedua set adalah akses memerlukan izin terpisah, Superadmin mengelola izin rahasia, dan dokumen tidak perlu didaftarkan ulang. Uji TERBATAS terpisah bila perlu. Jangan gabungkan nilainya dengan T4.

Mulai waktu saat tugas dibacakan dan formulir siap. Hentikan ketika nomor simulasi terlihat. Catat waktu, bantuan, salah pilih, salah unit atau akses dan hasil pemahaman. Untuk T5 catat waktu seluruh lima surat. Pembanding formulir aktif hanya pada lingkungan latihan terisolasi. Catat bila latensi server memengaruhi perbandingan.

## Instruksi Hydrogen dan keputusan P3B

Pertahankan kedua prototipe selama pengumpulan hasil. Tidak ada pekerjaan pemrograman lanjutan sebelum evaluasi. Bila menerima hasil anonim, rangkum per tugas dan variasi dalam 20-HASIL-UJI-PETUGAS.md. Pisahkan hasil mesin dari manusia. Tandai data belum tersedia tanpa mengisi nilai nol. Jangan menghubungi peserta sendiri.

Sasaran per variasi adalah minimal empat dari lima petugas baru mandiri pada setiap tugas, median T1 maksimal 120 detik dan tidak ada kesalahan unit atau akses. Bandingkan waktu dan kesalahan admin secara terpisah. Bila keduanya lolos, utamakan variasi dengan lebih sedikit bantuan dan kesalahan, lalu kecepatan input berulang. Bila hasil berbeda antarperangkat, laporkan perbedaan sebelum memilih. Jangan memulai P3B sebelum review Codex.
