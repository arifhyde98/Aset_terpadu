# Penyimpanan fisik Arsip Bidang P1 dan P2

**Pengembangan selesai 27 Desember 2026** atas keputusan pemilik. R2 `d2a7e14` lulus audit teknis dan disetujui untuk integrasi. Pilot tetap pada Unit 1. [Uji penerimaan penyimpanan](uat-penyimpanan-unit-1.md) belum tercatat. UAT A9 sebelumnya tetap selesai.

## Cara menggunakan

1. Di **Lokasi & Box → Daftar Box**, buka **Atur Lokasi** pada box lama. Pilih ruangan, rak atau loker, lalu tingkat sesuai posisi fisik sebenarnya. Bandingkan posisi lama dan baru sebelum menyimpan. Gunakan **Tanpa rak** dengan konfirmasi jika penempatan perlu dilepas.
2. Identitas QR dan isi box tetap. Cetak ulang keterangan lokasi bila label lama memuat posisi yang sudah berubah. Selesaikan stock opname yang terbuka sebelum mengubah lokasi.
3. Pada **Tambah Arsip**, pilih jenis dan bentuk dokumen. Untuk Fisik atau Fisik & Digital, pilih box langsung atau gunakan filter ruangan, rak dan tingkat. Map bersifat opsional. Elektronik tidak memerlukan box.
4. Muat ulang daftar jika petugas lain baru membuat box. Jika map terpilih tidak lagi tersedia, pilih map lain atau setujui penyimpanan tanpa map. Pembatalan ganti jenis mempertahankan pilihan semula.

## Bukti teknis

Implementasi P1 `52e44e1` dan P2 `e2603c9` berasal dari `943777c`. Revisi R1 berakhir di `9f4dd83`. R2 mencakup `b16ebf6` dan `a17dc9e`. Ketujuh temuan awal termasuk tiga tindak lanjut R1 sudah ditutup pada skenario yang diuji.

| Pengujian terisolasi | Hasil |
|---|---|
| PHPUnit Archive atau Elabel pada SQLite | 257 tes, 4.727 asersi lulus |
| PHPUnit Archive atau Elabel pada MySQL 8 | 257 tes, 4.726 asersi lulus |
| Dua koneksi MySQL | 8 skenario lulus, mencakup stock opname, dua penempatan, pengurangan tingkat dan kapasitas terakhir |
| Chrome desktop dan simulasi lebar ponsel | Konfirmasi map berulang, pilihan tingkat eksplisit, pembatalan, respons terlambat dan fallback HTML lulus |
| Node, build, lint PHP dan pemeriksaan diff | Lulus |

Pengujian memakai data sintetis. Tidak ada perubahan skema, aset global, dependensi atau konfigurasi pilot. Tidak diperlukan migrasi maupun eksekusi seeder. Tiga arsip khusus tidak diubah. Penyimpanan langsung tanpa box (P3) tetap ditunda.

## Pemulihan

Jika posisi satu box salah, periksa posisi fisik dan riwayat terbaru lalu koreksi melalui Atur Lokasi. Jika perlu mengembalikan kode, gunakan revisi sebelum integrasi dalam prosedur rilis terkontrol dengan menjaga perubahan lokal. Pengembalian kode tidak mengembalikan posisi yang sudah disimpan. Pertahankan audit dan data petugas.
