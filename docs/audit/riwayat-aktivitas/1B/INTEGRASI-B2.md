# Integrasi kode B2 R2

Pemilik menyetujui integrasi kode, commit dan sinkronisasi sebelum B3. Keputusan ini memperbarui batas integrasi dokumen 27. Kode 27 berkas sama dengan patch lengkap R2 di atas 23eebd3. Seluruh patch di direktori ini menjadi bukti historis. Gunakan commit integrasi langsung untuk B3.

Uji di salinan terisolasi menghasilkan 81 tes SQLite lulus, 2 tes khusus MySQL dilewati, 2.668 asersi. Pemeriksaan sintaks 27 berkas, kompilasi konfigurasi dan rute lulus. Kedua opsi aktivasi B2 bernilai false di salinan uji. Hasil MySQL R2 sebelumnya tercatat di dokumen 26.

Pembacaan dan pencatatan production tetap memakai jalur B1. Integrasi ini tidak memasang skema, membangun proyeksi, mengaktifkan retensi atau menghapus log. Calon migrasi tetap di luar database/migrations.
