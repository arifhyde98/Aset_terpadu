# Stabilisasi Arsip Bidang untuk peninjauan sebelum integrasi

26 Desember 2026 WITA · Cabang lokal `dev/codex-stabilisasi-arsip-a6.3-a9` · Dasar `5fee36e0b5f2cc586ac0eb1e8933bb38a27f3fab`

> Catatan di bawah merekam kondisi pra-integrasi. **[Rilis production 26 Desember 2026](2026-12-26-rilis-production-arsip-bidang.md)** · `016c496` · A6.3.1, A7 dan A8 aktif hanya untuk Unit 1 (Bidang Aset). Uji teknis A9 lulus. UAT petugas masih terbuka.

**Belum dirilis.** Production tetap di `4d5e943`. Kandidat memuat 26 commit pengembangan termasuk pemisahan menu tiga arsip lama. Keputusan pemindahan menu perlu persetujuan pemilik. Commit eksternal `c229d57` yang menghapus SSO dikecualikan. Perubahan stabilisasi tidak menyentuh implementasi katalog khusus.

## Perubahan yang perlu diperiksa

| Tahap | Perilaku dan konsekuensi |
|---|---|
| S1 | Kategori dan Form Builder menghitung dokumen dengan cakupan metadata pengguna dan unit aktif. |
| S2 | Persetujuan pinjaman fisik, pengembalian, pemindahan, keluar dan pemulihan menaikkan versi dokumen. Stock Opname menyimpan versi saat pemeriksaan. Formulir lama dapat ditolak dan pemeriksaan sesi terbuka yang belum menyimpan versi wajib diulang. Sesi tertutup tetap historis. |
| S2 | Temuan yang masih terdaftar di box lain tidak dapat diberi hasil Lengkap. Petugas tetap bisa menutup pemeriksaan dengan selisih. Jika petugas telah menyelesaikan mutasi resmi, muat ulang dan periksa kembali. |
| S3 | Ekspor privat menyimpan daftar ID sumber di metadata internal. Unduhan memeriksa kembali izin metadata seluruh sumber. Ekspor lama tanpa daftar sumber harus dibuat ulang. Laporan menampilkan jumlah terlihat. Jika jumlah itu belum mencapai batas, status meminta pemeriksaan kapasitas fisik agar tidak menjanjikan slot dan tidak mengungkap jumlah tersembunyi. |
| S4 | Keputusan retensi memeriksa semua penahanan aktif untuk dokumen yang sama dalam transaksi terkunci. Evaluasi ulang menghormati hasil final dan penahanan, serta menaikkan versi apabila data tinjauan berubah. |
| S5 | Pintasan Katalog Dokumen dan Penyimpanan Fisik memakai pembangun navigasi bersama. Tab dan tombol semula tetap tersedia. |
| S6 | Kolom waktu operasional delapan model memakai UTC. Tanggal bisnis tetap berupa tanggal. Waktu input tanpa zona mengikuti zona aplikasi. Tidak ada penulisan ulang data historis. Verifikasi contoh waktu lama terutama masa berlaku grant sebelum aktivasi. Panduan Superadmin dilayani dari resources melalui rute khusus Superadmin. Pastikan artefak rilis tidak menyisakan salinan publik dari staging. |
| S7 | Penghitungan retensi memakai ulang total tanpa filter. Respons JSON tidak memuat daftar jenis untuk tampilan HTML. Ambang uji 25 kueri dipertahankan. Pengujian navigasi menetapkan fitur aktif secara eksplisit. |
| S8 | Dokumen modul membedakan status pilot dan kandidat. Dokumen induk production diperbarui setelah persetujuan integrasi sesuai handover Neon. |

## Batas rilis

Tidak ada migrasi atau sakelar baru khusus stabilisasi. Untuk keseluruhan kandidat, masih diperlukan dua migrasi A7.1 dan A8 serta pemeriksaan empat tabel baru. Biarkan sakelar batch, laporan dan retensi nonaktif sampai disetujui. Pertahankan pilot Unit 1. Jangan mengulang migrasi A6.3. Putuskan SSO terpisah.

Verifikasi hasil pada salinan lain sebelum integrasi. Uji penyimpanan dan pemulihan lengkap dengan semua tabel baru, antrean pekerja paralel, impor besar, validasi tampilan dua panduan PDF dan penerimaan petugas dengan kamera dan printer nyata masih perlu diselesaikan. Tidak ada persetujuan perluasan unit.

## Bukti uji kandidat

- MySQL 8.0.46 melalui soket privat, TCP nonaktif. Basis pengujian dibuat dari struktur kosong 78 tabel pada salinan A6.3 terisolasi. Dua migrasi kandidat menambah empat tabel. Dengan cache konfigurasi, rute dan tampilan aktif, 212 tes Archive dan Elabel lulus dengan 3.587 asersi.
- SQLite tanpa cache, 212 tes yang sama lulus dengan 3.588 asersi. Struktur sintetis menyelaraskan foreign key sipat_opd_id dengan migrasi penyatuan ke opds. Salinan uji lama masih mengarah ke opd dan menyebabkan uji kendaraan gagal. Tidak ada perubahan kode BPKB. Perbedaan satu asersi mencakup simulasi tabel inventaris hilang pada SQLite.
- Uji web mencakup perubahan versi 2 → 3 → 4 → 5 → 6 sejak revisi metadata, persetujuan pinjaman, pengembalian, keluar dan pemulihan. Pengujian tambahan mencakup perjalanan pulang-pergi dokumen, perubahan izin ekspor, aturan JRA versi kedua, hitungan sensitif, akses panduan dan pergantian tanggal WITA.
- Chrome headless memakai HTML Laravel sintetis dengan aset lokal. Daftar dan detail Stock Opname diperiksa di tata letak klasik dan horizontal, dua tema dan empat lebar 390, 768, 1366, 1920 piksel. Uji awal satu modal dimulai sebelum halaman siap. Pada pengulangan setelah halaman dimuat, 32 tampilan tanpa luapan horizontal, tiga pintasan terdeteksi pada delapan halaman, delapan uji modal lulus. Izin kamera dan pemindaian terlambat disimulasikan.
- Uji backup aplikasi menggunakan berkas dan data contoh. Hasil tersebut tidak menyatakan bahwa backup kantor telah dipulihkan.
- Pemulihan tambahan dari MySQL uji ke basis kedua menghasilkan 82 tabel. Daftar kolom dan tipenya, nama serta jenis constraint, dan checksum dump data berurutan cocok. Data uji transaksional sudah di-rollback sebelum ekspor. Pemeriksaan ini tidak mencakup volume atau berkas production. Server privat telah dimatikan.
- Build Vite lulus. Pemeriksaan sintaks 81 berkas PHP dan Blade yang berubah sejak main serta pemeriksaan whitespace Git lulus. Patch stabilisasi dapat diterapkan pada dasar 5fee36e dan menghasilkan Git tree yang sama dengan kandidat.
