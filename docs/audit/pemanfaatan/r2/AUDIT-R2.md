# Audit ulang Pemanfaatan BMD

27 Desember 2026 • origin/main 2fb86d75093a34145071d1958bcb41e4fb302004 • pembanding c237a9a

**Keputusan yang disarankan — tunda rilis produksi.** Migrasi tambahan pada salinan database audit sebelumnya berhasil. Vite dan git diff --check berhasil. PemanfaatanBmdTest dan PriorityOneRbacTest lulus 10/10 dengan 105 asersi. AuditR2Test mengonfirmasi enam perilaku berikut dengan 27 asersi menggunakan transaksi rollback. Ekspektasi tes tambahan merekam perilaku saat ini. Balik ekspektasi tersebut setelah perbaikan.

## Bukti pengujian tambahan

| Temuan | Hasil uji | Perbaikan dan syarat penutupan |
|---|---|---|
| P1-07 • test_partial_capacity | Tanah 800 m² menerima dua sewa sebagian masing-masing 600 m² untuk periode yang sama. PemanfaatanService.php 485–518 mengabaikan sesama pemanfaatan sebagian. | Kunci master aset di transaksi, validasi kapasitas pada setiap irisan tanggal, termasuk objek berulang dalam satu pengajuan. Uji batas tepat 800, lebih dari 800 dan periode terpisah. |
| P1-07 • test_overlapping_successor | Pinjam Pakai hingga 31 Desember 2027 menerima penerus mulai 1 Januari 2027. PemanfaatanService.php 576–608 mengecualikan induk dari pemeriksaan. | Bandingkan tanggal mulai penerus dengan akhir induk saat baris induk dikunci. Uji pengalihan status pada tanggal efektif. Fixture bawaan PemanfaatanBmdTest.php 284–315 juga menerima periode tumpang tindih. |
| P1-04 • test_report_year | Satu kontrak dengan penerimaan 100 tahun 2025 dan 200 tahun 2026 menghasilkan 300 saat laporan memakai tahun=2026. Dengan tahun_kas=2026 hasilnya 200. Laporan memakai input tahun di laporan/index.blade.php 46–47. Agregasi kas memakai tahun_kas di PemanfaatanService.php 96–107. | Pisahkan label dan kontrol tahun kontrak, kewajiban dan kas. Pastikan halaman, PDF dan Excel menggunakan filter yang sama. Hanya halaman ringkasan diuji langsung. |
| P1-05 • test_cancelled_contract_accepts_new_payment | Setelah pembatalan kontrak, setoran sewa baru 200 masih dapat dicatat dan diverifikasi. PemanfaatanPembayaranController.php 97–143. | Bedakan pembayaran kewajiban lama dan transaksi baru. Tolak tagihan baru biasa sesudah pembatalan dan verifikasi ulang status pada saat pengesahan. Bila penyelesaian piutang diperbolehkan, wajib ada referensi kewajiban lama dan dasar koreksi. Pertahankan histori sah sebelum pembatalan. |
| P1-03 • test_manual_bgs | BGS aktif tersimpan dengan nama tanah manual tanpa aset_tanah_id. StorePemanfaatanRequest.php 178–183 membolehkan nama saja. | Wajibkan referensi KIB A valid sebelum aktivasi BGS/BSG. Data manual perlu rekonsiliasi agar kepemilikan dan benturan dapat diperiksa. Pada status disetujui hanya tanggal periode yang wajib. Nomor dan tanggal perjanjian baru wajib ketika aktif. Sesuaikan klaim dokumentasi dengan kebijakan. |
| P1-01 • test_opd_subunit_consistency | OPD induk membuat usulan untuk subunit Dua dengan tanah milik subunit Satu. Keduanya dalam OPD yang sama. PemanfaatanService.php 443–469 memeriksa OPD operator tanpa mencocokkan subunit tujuan pada cabang OPD. | Periksa unit aset terhadap unit tujuan selain hak operator. Jika lintas unit dibenarkan, catat dasar kewenangan. Hasil ini tidak membuktikan akses langsung oleh akun KPB lain. |

## Status lainnya

- P1-02 dan P1-06 lulus pada ruang lingkup tes bawaan. P1-06 mencakup tenggat dan perpanjangan lanjutan. Urutan tanggal penerus tetap dibahas di P1-07.
- P2-01 diimplementasikan. Tes yang memanggil generateKode dua kali berurutan belum membuktikan keamanan alokasi paralel saat prefix pertama dibuat.
- P2-02 parsial. PemanfaatanController.php 406–440 menyediakan lookup, tetapi formulir belum memanggil endpoint. Daftar awal masih dibatasi 500. Uji pemilihan aset ke-501 pada pembuatan baru.
- P2-05 parsial. Dokumentasi diperbarui. Migrasi tambahan tidak menambahkan FK master aset, OPD dan sub-OPD yang disebut dalam audit awal. Tetapkan kebijakan integritas referensi.
- P2-03 dan P2-04 tetap terbuka sesuai catatan pengembang. Desain cicilan dapat dipersiapkan terpisah dari validasi kebijakan bentuk pemanfaatan.

## Batas verifikasi

Pengujian di salinan sementara dengan MySQL lokal tanpa jaringan. Database audit awal digunakan kembali sehingga instalasi bersih belum terbukti. Tidak ada perubahan pada repositori pengguna dan database operasional. Tidak dilakukan audit hukum menyeluruh, uji konkuren, uji browser, validasi visual ekspor atau regresi seluruh aplikasi. Berkas terkait berada di folder ini yaitu regression.log, extra.log, migrate.log, build.log dan tests/Feature/AuditR2Test.php.
