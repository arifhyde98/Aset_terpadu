# 37A · Penutupan audit B3 R2

Pemilik sistem mengecualikan kedua temuan [audit 37](37-AUDIT-DIREKTUR-B3-R2.md) dari syarat kelulusan B3. Keputusan ini menggantikan mandat koreksi R3 untuk kedua temuan tersebut.

- Pencatatan rekonsiliasi e-BMD tidak akan digunakan lagi. Pengiriman ulang permintaan yang sama masih dapat menghasilkan dua ringkasan.
- Sinkronisasi database ke staging direncanakan untuk dihapus. Status sukses dapat muncul meskipun penyalinan gagal.

Keduanya tetap tercatat sebagai keterbatasan yang diterima. Pengecualian hanya berlaku pada kedua jalur ini. Perlindungan audit untuk akun, autentikasi, backup, restore dan modul lain tetap berlaku.

Patch B3 R2 yang telah diuji pada acuan 09e6b8c lulus tinjauan teknis sesuai lingkup baru. Gunakan [patch R2](b3-revised-r2.patch) dengan SHA-256 `ea7729469c18379747fc1e7621e12a0ae393beec3c877bad04592eae5933617b` sebagai acuan integrasi. Pisahkan pekerjaan R3 yang belum ditinjau. Tidak diperlukan patch R3 untuk menutup audit ini.

Keputusan ini tidak menghapus fitur, mengubah data, atau mengaktifkan B2 maupun B3 di production.
