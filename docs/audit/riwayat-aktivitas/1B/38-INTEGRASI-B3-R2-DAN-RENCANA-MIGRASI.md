# 38 · Integrasi B3 R2 dan rencana migrasi B2–B3

## Batas rilis

Acuan 09e6b8c, patch B3 R2 sesuai [keputusan 37A](37A-KEPUTUSAN-LINGKUP-B3.md). Seluruh 24 berkas identik dengan salinan uji. Pencatatan B3 melalui observer dan listener berlaku pada permintaan baru. Kode ini tetap memakai tabel sumber lama saat B2 nonaktif. Tidak ada perubahan pada jalur migrasi otomatis. Tidak ada migrasi, pengisian proyeksi, pengaktifan B2, sinkronisasi staging, pemulihan cadangan atau penghapusan log di production pada rilis ini.

Dua keterbatasan diterima pemilik. Pengulangan permintaan rekonsiliasi dapat menggandakan ringkasan. Status sukses sinkronisasi staging tidak menjamin seluruh tabel tersalin. Jangan gunakan fitur itu sebagai bukti pemulihan.

## Bukti uji

- PHP lint 24 berkas, kompilasi rute serta penemuan lima listener autentikasi lulus pada salinan terpisah. SQLite dalam memori menghasilkan 104 lulus dari 106 tes, 2.781 asersi. Dua tes khusus MySQL dilewati. Regresi MySQL lengkap sebelumnya tercatat di [laporan 35](35-TANGGAPAN-B3-R2.md).
- Simulasi migrasi terpisah memakai MySQL 8.0.46 privat tanpa jaringan, socket khusus, guard isolasi dengan direktori privat disesuaikan hanya di salinan uji, serta tiga tabel sintetis minimal dengan satu baris penanda per tabel. Lima migrasi dijalankan melalui Laravel satu berkas per langkah. Pemeriksaan struktur B2 menghasilkan complete. Tujuh tabel baru, enam trigger dan tiga indeks sumber terverifikasi. Semua penanda utuh. Pengulangan kelima langkah dengan riwayat migrasi yang sama tidak menjalankan DDL lagi.
- Simulasi ini belum mengukur waktu kunci atau kebutuhan ruang pada volume production. Metadata production dan pemulihan cadangan production belum diverifikasi.

## Sebelum jendela migrasi

1. Pastikan SHA rilis sama pada server dan remote. Dari akar proyek verifikasi dengan `sha256sum -c docs/audit/riwayat-aktivitas/1B/38-b2-b3.sha256`. Pertahankan ACTIVITY_B2_ENABLED dan ACTIVITY_B2_USE_PROJECTION_SEARCH bernilai false. Jangan aktifkan kebijakan retensi.
2. Setelah pemilik mengizinkan pemeriksaan metadata, jalankan [SQL baca-saja](38-b2-b3-metadata.sql) pada koneksi yang dituju. Simpan hasil secara privat. Pastikan server, skema dan versi benar, engine InnoDB, tipe ID, kolasi, zona waktu dan kolom sumber sesuai. Verifikasi hak CREATE, ALTER, INDEX, REFERENCES dan TRIGGER dengan DBA. Pastikan ruang disk, waktu pemeliharaan dan batas tunggu kunci memadai.
3. Hentikan bila ada konflik nama tabel, indeks ekuivalen, foreign key tak sesuai, objek parsial atau riwayat migrasi yang tidak cocok. Kandidat 000002 dan 000003 dapat mengganti trigger bernama sama. Kandidat 000004 mengecek nama indeks saja. Periksa juga urutan kolom dan indeks redundan. Jangan menimpa objek yang belum dikenali.
4. Ambil cadangan konsisten termasuk skema, data dan trigger. Verifikasi checksum dan uji pemulihan terisolasi. Bandingkan jumlah baris ketiga sumber dan uji baca. Siapkan pemulihan ke titik waktu bila ada penulisan baru. Sepakati penanggung jawab, waktu penghentian dan persetujuan eksekusi terpisah.

## Urutan saat eksekusi disetujui

Batasi satu operator dan satu proses migrasi. Hentikan sementara penulis yang relevan dan pastikan transaksi panjang sudah selesai. Gunakan jalur relatif lengkap dari berkas checksum. Jalankan hanya satu berkas per langkah dengan bentuk `php artisan migrate --path=<jalur-berkas> --force`. Verifikasi setiap langkah dengan SQL metadata sebelum melanjutkan. Jangan menjalankan seluruh direktori sekaligus.

| Urutan | Kandidat | Bukti yang diperiksa |
|---|---|---|
| 1 | B2 000001 | activity_event_projections dan indeks unik UUID serta pasangan sumber dan ID |
| 2 | B2 000002 | activity_admin_journals dan dua trigger penolakan perubahan serta penghapusan |
| 3 | B2 000003 | activity_retention_policies, activity_retention_holds, activity_retention_requests, activity_retention_candidates, dua FK dan empat trigger. Seluruh riwayat tetap disimpan |
| 4 | B2 000004 | Dua indeks activities dan satu audit_logs. Jadwalkan terpisah jika perlu. LOCK=NONE tetap dapat menunggu kunci metadata. Bila opsi ditolak, hentikan tanpa beralih otomatis ke operasi yang memblokir |
| 5 | B3 000005 | activity_idempotency_keys, uq_aik_key dan idx_aik_correlation_id. Layanan langsung memakai tabel ini jika tersedia meski B2 nonaktif. Periksa perilaku percobaan ulang sebelum membuka akses |

## Verifikasi dan pemulihan

- Periksa lima catatan migrasi, definisi objek, jumlah baris dan sampel pencarian yang sudah diketahui. Uji akses berdasarkan peran, login, satu aktivitas terkontrol, serta latensi dan galat. Jangan memicu operasi hapus, restore atau sinkronisasi nyata untuk uji cepat.
- Bila langkah gagal, hentikan langkah berikutnya, catat status objek dan pertahankan kedua opsi B2 nonaktif. DDL MySQL dapat melakukan commit sendiri. Jangan menggunakan migrate:fresh, rollback massal, atau menghapus tabel, jurnal dan kunci. Perbaiki objek parsial berdasarkan hasil inspeksi sebelum mengulang.
- Bila pencatatan B3 bermasalah, pulihkan versi aplikasi sebelumnya melalui prosedur rilis terkontrol dengan tetap menjaga data dan perlindungan B1. Menonaktifkan B2 saja tidak menghentikan listener B3 atau penggunaan tabel kunci. Jangan memulihkan cadangan lama di atas penulisan baru tanpa rekonsiliasi.
- Pisahkan aktivasi jurnal dan proyeksi dari migrasi. Sebelum mengaktifkan pembacaan proyeksi, siapkan pengisian bertahap, lindungi identitas historis, cocokkan pasangan sumber dan ID, urutan serta hitungan dengan B1. Jangan mengisi identitas lama dengan profil terbaru. Retensi tetap nonaktif.
