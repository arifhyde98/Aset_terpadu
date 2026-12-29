# Review P3A dan perintah kerja Hydrogen untuk P3A.1

**Keputusan Codex** — Koreksi tes R01 diterima. Perbaiki kedua prototipe sebelum sesi petugas. P3B dan integrasi ke aplikasi belum disetujui. Pertahankan semua perubahan lokal. Jangan menjalankan commit, push, deployment atau menyentuh data operasional.

## Hasil audit

- [Hydrogen](16-P3A-HASIL.md) melaporkan SQLite 276/276 dengan 5.175 asersi. Codex menguji ulang di MySQL 8.0.46 privat tanpa TCP pada salinan sementara. Hasilnya 276/276, 5.174 asersi, 47,593 detik. Tes R01 kini menggunakan transaksi keluar resmi dan memeriksa daftar tujuan. Keterbatasan instalasi dari nol pada [P0](09-REVIEW-P0-PERINTAH-P1.md) tetap berlaku.
- Chrome lokal melalui file:// merender [A](../../README.md#arsip-pengembangan "evidence/p3a/A360.png"), [B](../../README.md#arsip-pengembangan "evidence/p3a/B360.png") dan [halaman statis tanpa JS](../../README.md#arsip-pengembangan "evidence/p3a/C360.png") pada 360×800 dan 1366×768 tanpa luapan horizontal dokumen. [Log](../../README.md#arsip-pengembangan "evidence/p3a/codex-chrome.log") mencatat 4/4 simulasi Surat Tugas fisik berhasil. Pengujian memakai event DOM di Chrome. Ini belum membuktikan kemudahan penggunaan oleh petugas.
- Bukti gambar, log, diff dan pengukuran mentah tersimpan lokal dalam evidence/. Git lokal mengecualikan berkas tersebut. Tautan bukti lokal memerlukan bundel bukti bila dokumen dipindahkan ke mesin lain. Lembar observasi Markdown tetap terlihat di Git.

## Instruksi P3A.1

Batasi perubahan pada [prototipe offline](../../README.md#arsip-pengembangan "prototype-p3a/index.html"), pengujiannya dan laporan baru. Jangan mengubah aplikasi, controller, policy, request, database, konfigurasi atau aturan Git.

### 1. Batalkan hasil simpan yang sudah kedaluwarsa

Pada [p3a-ui.js](../../README.md#arsip-pengembangan "prototype-p3a/assets/p3a-ui.js"), handleSimulatedSubmit menjadwalkan hasil setelah 450 ms dan membaca state yang dapat berubah. resetDraft mengganti state tanpa membatalkan timer. Dalam A dan B di kedua ukuran, simpan lalu reset segera menghasilkan panel sukses dengan savedSeq=1 setelah reset. Ini terjadi di prototipe. Belum ada bukti masalah serupa di aplikasi.

- Batalkan timer dan abaikan callback lama setelah reset atau perubahan konteks. Gunakan snapshot nilai yang sudah divalidasi. Selama simpan, lindungi perubahan unit, peran, isian dan perpindahan langkah. Reset tetap bisa membatalkan simulasi.
- Uji simpan → reset dalam 50 ms → tunggu minimal 650 ms. Pastikan tidak ada panel sukses, nomor register, data lama atau tombol terkunci. Ulangi dengan simpan baru segera setelah reset, klik ganda dan perubahan unit. Hanya satu hasil yang sah boleh muncul untuk draf baru.

### 2. Gunakan lampiran sintetis saja

A dan B masih memiliki input file asli dan membaca nama serta ukuran file lokal. Pembanding statis juga memiliki pemilih file. Tidak ditemukan bukti pengunggahan ke server. Hapus pemilih file asli dan cabang local-input pada ketiga halaman. Sediakan pilihan contoh PDF dan gambar dari data latihan. Periksa aturan wajib untuk fisik, elektronik dan gabungan, tombol hapus, perubahan jenis dan validasi fokus. Pembanding statis tetap hanya ilustrasi. Pastikan formulir latihan tidak mengirim nilai melalui URL saat skrip gagal.

### 3. Tampilkan kolom pertama pada layar awal ponsel

Pada 360×800, area judul, tautan antarvariasi dan pengaturan latihan menghabiskan hampir seluruh layar. Pertahankan penanda simulasi, identitas unit ringkas, nama variasi dan akses reset. Pindahkan pilihan peran, ganti unit serta navigasi pembanding ke bagian pengaturan yang bisa dibuka. Hilangkan judul dan tombol kembali yang berulang. Terapkan desain bagian atas yang setara untuk A dan B.

Kriteria penerimaan pada 360×800 adalah label Jenis Arsip dan kontrolnya terlihat utuh sebelum menggulir, tanpa memperkecil target sentuh. Periksa navigasi Tab, Enter, fokus kesalahan, pembatalan penggantian jenis dan input berikutnya. Simpan tangkapan awal dan ukur batas bawah kontrol di Chrome.

### 4. Serahkan bukti yang bisa diulang

- Simpan skrip tes yang dapat dijalankan ulang beserta perintah dan prasyaratnya dalam prototype-p3a/tests/. Skrip verify-p3a.mjs yang disebut dalam riwayat eksekusi tidak ditemukan di folder prototipe saat audit. Pisahkan tes logika dari tes DOM dan interaksi nyata. Jangan menambahkan dependensi global.
- Simpan bukti baru di evidence/p3a-1/ dan buat 18-P3A-1-HASIL.md. Sertakan hasil per variasi, ukuran, skenario, kendala dan berkas berubah. Jika Chrome tidak tersedia, tandai NOT TESTED dan serahkan skrip untuk verifikasi Codex.
- Pertahankan lembar uji manusia kosong sampai ada sesi nyata. Jangan memilih pemenang otomatis. Tetap gunakan perbandingan A/B dan B/A pada lima petugas baru dan dua admin berpengalaman sebagaimana [perintah P3A](15-REVIEW-P2-1-PERINTAH-P3A.md).
- Pertahankan keputusan untuk tidak menambah opd_id dan keterangan pada prototipe. Catat evaluasi kueri OPD dan pesan izin terbatas untuk P3B. Jangan mengubah otorisasi atau menjanjikan hak membuka dokumen setelah disimpan.

Berhenti setelah menyerahkan laporan P3A.1 untuk review Codex.
