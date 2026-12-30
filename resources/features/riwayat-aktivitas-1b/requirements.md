# Spesifikasi Tahap 1B · Perlindungan riwayat dan retensi

Draf 30 Desember 2026 · Belum diimplementasikan · [Rencana pelaksanaan](../../../docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1B.md)

## Tujuan dan pengguna

- **P0 — Integritas.** Sebagai pengelola arsip, saya ingin riwayat yang ditahan, belum jelas asalnya atau belum punya kebijakan tetap tersedia.
- **P1 — Akuntabilitas.** Sebagai Superadmin, saya ingin mengetahui identitas pelaku pada waktu aktivitas baru terjadi dan membedakan pelaku yang tidak diketahui.
- **P1 — Pratinjau.** Sebagai petugas yang diberi kewenangan, saya ingin melihat berapa log yang memenuhi syarat per sumber serta alasan log lain dipertahankan.
- **Bersyarat — Pelaksanaan.** Sebagai penyetuju, saya ingin keputusan saya hanya berlaku bagi daftar yang telah diperiksa. Hak akses daftar 1A tidak otomatis memberikan hak pemusnahan.

## Alur pengguna

```text
Pilih modul → periksa kebijakan → pratinjau jumlah dan pengecualian
  ├─ belum ada kebijakan atau kewenangan → simpan seluruh log
  ├─ simulasi selesai → tinjau hasil tanpa mengubah riwayat
  └─ mandat lanjutan tersedia → ajukan dengan alasan → tinjauan penyetuju
       ├─ ditolak, berubah atau kedaluwarsa → tutup permintaan
       └─ disetujui → verifikasi cadangan dan cakupan → konfirmasi → lihat jurnal
```

## Alur sistem

```text
Autentikasi → otorisasi aksi dan OPD → kebijakan aktif → klasifikasi 1A
  → evaluasi usia dan penahanan → jumlah per sumber dan alasan pengecualian
  → pengajuan resmi → daftar kandidat tetap + jurnal → keputusan
  → jika diizinkan → kunci dan validasi ulang → transaksi terbatas
       ├─ sukses → hapus kandidat + catat hasil + tutup permintaan secara atomik
       └─ gagal → batalkan transaksi → catat kegagalan → rekonsiliasi
```

## Kontrak arsitektur yang diusulkan

- Sumber hanya activities, audit_logs dan elabel_activity_logs. Identitas log memakai pasangan sumber dan ID. Ikat kandidat dengan versi isi agar perubahan pada ID yang sama terdeteksi.
- Usulan penyimpanan baru meliputi identitas peristiwa, permintaan retensi, daftar kandidat dan jurnal administratif. Nama tabel, kolom, indeks dan foreign key diputuskan setelah evaluasi 1B.4. Jangan mengaitkan jurnal dengan penghapusan berantai akun atau log.
- Usulan rute lokal untuk paket B adalah POST /activities/retention/preview dan GET /activities/retention/requests/{id} bila pengajuan resmi diaktifkan. Periksa konflik dengan rute detail 1A. Rute lama DELETE /activities/clear tetap ditolak. Paket B tidak menyediakan endpoint penghapusan.
- Pratinjau menerima modul yang diizinkan dan referensi kebijakan. Server menetapkan cakupan OPD, batas waktu dan daftar sumber. Gunakan FormRequest, otorisasi per aksi, proteksi CSRF dan respons privat tanpa cache. Jangan menaruh keputusan otorisasi atau penahanan dalam cache persisten.
- Setiap kandidat memiliki satu status. Bila beberapa alasan pengecualian berlaku, tentukan satu alasan utama untuk perhitungan dan pertahankan alasan tambahan untuk pemeriksaan. Untuk setiap sumber, jumlah diperiksa sama dengan kandidat ditambah baris yang dikecualikan.
- Masa simpan, zona waktu, batas volume, umur persetujuan dan peran belum ditetapkan. Ketiadaan kebijakan tidak boleh memicu operasi tulis terhadap log sumber.

## Uji penerimaan paket A dan B

Semua kotak di bawah merupakan rencana uji. Gunakan data sintetis dan MySQL terisolasi untuk perilaku khusus mesin database.

- [ ] **B01** Verifikasi hak tamu, OPD, Admin Arsip, Admin dan Superadmin untuk setiap aksi. Tolak akses lintas cakupan melalui URL langsung maupun perubahan parameter.
- [ ] **B02** Tanpa kebijakan, seluruh log dipertahankan. Pratinjau murni tidak mengubah sumber. DELETE lama tetap ditolak.
- [ ] **B03** Uji satu detik sebelum, tepat pada dan satu detik setelah batas. Periksa zona waktu aplikasi dan koneksi, waktu kosong serta waktu yang tidak dapat ditafsirkan.
- [ ] **B04** Uji ID identik di tiga tabel, Pemanfaatan yang berbagi module_id SIPAT, nilai bawaan erandis, OPD tak diketahui dan klasifikasi ambigu. Tidak ada penggabungan berdasarkan ID saja.
- [ ] **B05** Uji log tertahan dan status penahanan tidak diketahui. Sumber hilang menyebabkan status tidak lengkap. Jumlah kandidat dan pengecualian dapat direkonsiliasi per sumber.
- [ ] **B06** Buat log baru dari tiap modul, ubah profil pelaku dan periksa identitas historis. Uji akun dihapus hanya jika relasi mengizinkan. Jangan mengubah riwayat lama atau aturan foreign key.
- [ ] **B07** Periksa jurnal tidak memuat rahasia, tidak dapat diubah melalui aplikasi dan dikecualikan dari retensi. Uji penolakan pengajuan jika jurnal wajib tidak dapat ditulis.
- [ ] **B08** Bandingkan query, latensi baca/tulis, memori dan penguncian dengan baseline 1A. Uji kode lama terhadap rancangan skema tambahan di database sementara.
- [ ] **B09** Periksa tampilan pada desktop dan seluler, navigasi keyboard, label zona waktu, alasan pengecualian, serta kondisi data kosong dan sumber tidak tersedia.

## Uji penerimaan paket C setelah izin terpisah

- [ ] **C01** Tolak operasi tanpa izin aktif, bukti pemulihan, persetujuan sah atau batas volume. Uji pencabutan peran dan persetujuan kedaluwarsa.
- [ ] **C02** Ubah satu kandidat, tambahkan penahanan atau ganti versi kebijakan setelah persetujuan. Seluruh operasi dibatalkan. Log baru yang bertanggal mundur tetap ada.
- [ ] **C03** Simulasikan kegagalan sumber kedua, jurnal keberhasilan gagal dan jumlah terdampak berbeda. Pastikan isi ketiga sumber kembali utuh dan kegagalan dapat ditelusuri.
- [ ] **C04** Kirim dua permintaan bersamaan untuk kandidat yang sama. Uji pengulangan sesudah koneksi terputus. Hanya satu hasil sukses yang boleh tercatat untuk satu operasi.
- [ ] **C05** Uji operasi SIPAT lintas dua sumber. Cocokkan pasangan sumber dan ID sebelum serta sesudah. Periksa log E-RANDIS, eLABEL, Pemanfaatan, jurnal, dokumen dan data bisnis tetap utuh.
- [ ] **C06** Pulihkan kandidat dari cadangan terisolasi. Uji konflik ID dan data baru setelah backup. Buktikan pemulihan selektif tanpa menimpa log baru.

## Bukti kelulusan

Laporkan status setiap skenario sebagai lulus, gagal, terhalang atau belum diuji. Sertakan versi aplikasi dan MySQL, konfigurasi waktu, jumlah per sumber, hasil perbandingan dan batasan tanpa menyertakan data pribadi. Penilaian paket B terpisah dari paket C. Kelulusan pengujian lokal tidak memberi izin deployment atau penghapusan data nyata.
