# Serah terima audit Pemanfaatan BMD R2

Audit ini mengacu pada commit `2fb86d75093a34145071d1958bcb41e4fb302004`. Berkas di folder ini hanya untuk dokumentasi dan reproduksi hasil audit.

1. Baca [laporan R2](AUDIT-R2.md) dan periksa temuan terhadap versi aplikasi yang sedang dikerjakan.
2. Gunakan [enam tes reproduksi](AuditR2Test.php) pada salinan pengembangan dengan database pengujian terpisah yang sudah dimigrasikan. Salin berkas ke `tests/Feature/AuditR2Test.php` bila nama itu belum digunakan, lalu jalankan `php artisan test --filter=AuditR2Test`.
3. **Enam tes yang lulus pada versi audit berarti masalah berhasil direproduksi.** Setelah memperbaiki aplikasi, ubah ekspektasi di salinan tes agar memeriksa perilaku yang benar. Pertahankan berkas asli di folder audit.
4. Untuk setiap temuan, catat ID, keputusan, commit perbaikan, nama tes dan hasilnya di laporan tindak lanjut. Tandai hal yang masih menunggu keputusan BPKAD.

Bukti awal tersedia di [regresi bawaan](regression.log), [tes reproduksi](extra.log), [migrasi](migrate.log) dan [build](build.log). Jalur sementara di log berasal dari mesin audit.
