# Persetujuan teknis B1 R1

30 Desember 2026 · **Disetujui untuk integrasi terkontrol.** Patch belum diterapkan pada aplikasi aktif.

Keputusan ini berlaku untuk [patch lengkap R1](b1-revised-r1.patch) dengan SHA-256 `3f2e802aac26e142d72ae96b5f87f3c337e05e300fffa9a317a44794ac5809cb` terhadap commit `6729afcd8b926aea0ea524b12f0b7840583497fa`. Gunakan patch lengkap satu kali. Jangan menumpuk patch awal atau patch tes Direktur di atasnya.

## Penutupan temuan

- **B1.3 lulus.** Invalidasi berdasarkan ID KPB kini menyegarkan ringkasan OPD induk. Uji semula menghasilkan tiga aset pada induk dan dua pada KPB. Subunit yang tidak dikenal memicu perubahan versi cache dashboard. Cache yang tidak terkait tetap utuh.
- **B1.5 lulus.** Dua event observer berbagi konteks melalui layanan scoped yang menggunakan WeakMap. Uji perubahan identitas di tengah operasi mempertahankan pelaku awal. Penghapusan melalui controller, kegagalan FK, rollback, kegagalan penyimpanan dan percobaan ulang tercakup dalam rangkaian yang lulus.
- Penerimaan B1.1, B1.2 dan B1.4 pada [audit awal](14-AUDIT-DIREKTUR-B1.md) tetap berlaku. Perbandingan terhadap patch awal menunjukkan perubahan terbatas pada empat berkas aplikasi dan dua berkas pengujian.

## Bukti independen

- Hash patch awal dan revisi cocok dengan [serah terima Neon](15-TANGGAPAN-B1-R1.md). Pemeriksaan git apply --check --whitespace=error lulus.
- Patch diterapkan pada salinan git archive bersih di luar direktori aktif. PHP 8.3.33 dan SQLite dalam memori, tanpa .env produksi. Rangkaian 1A dan B1 lulus 57 tes dengan 1.043 asersi.
- Pada kode revisi yang sama, dua berkas uji terkait diganti sementara di salinan uji dengan versi audit awal beserta patch regresi Direktur. Tiga tes asli lulus dengan 14 asersi. Ini pemeriksaan ulang, bukan tiga tes unik tambahan.
- Pembuatan cache rute dan Blade berhasil pada salinan terisolasi.
- MySQL privat menurut Neon mencatat 56 lulus, satu dilewati khusus SQLite dan 1.040 asersi. Saya tidak mengulang MySQL pada putaran ini.

## Batas keputusan

Tidak ada perubahan pada kode aktif, database produksi, cache server atau Git remote. Sebelum integrasi cocokkan ulang hash dan baseline serta pastikan perubahan lokal tidak tertimpa. Karena Nginx melayani workspace utama secara langsung, penerapan patch di sana merupakan tindakan rilis. Pertahankan pemblokiran penghapusan ketika melakukan pemulihan. B2 dan penghapusan fisik belum termasuk dalam persetujuan ini.
