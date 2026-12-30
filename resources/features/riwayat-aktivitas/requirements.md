# Spesifikasi Riwayat Aktivitas Terpadu • Tahap 1A

Draf 30 Desember 2026 · Prioritas P0 untuk pencegahan penghapusan lintas modul, P1 untuk akurasi, keamanan detail, dan kinerja.

## Tujuan dan pengguna

Sebagai Superadmin, saya ingin menelusuri aktivitas E-RANDIS, SIPAT, eLABEL, dan Pemanfaatan BMD sesuai sumbernya, membandingkan perubahan, dan menjaga riwayat seluruh OPD tetap utuh.

## Alur pengguna

```text
Superadmin → Riwayat Aktivitas → pilih modul atau cari → halaman pertama
    → pilih aktivitas → lihat perbandingan → tutup → kembali ke daftar dan filter semula
    → jika detail gagal dimuat → tampilkan pesan dan pilihan coba lagi
```

## Alur sistem dan data

```text
Permintaan → autentikasi dan peran → FormRequest → ActivityController
  ├─ daftar → layanan baca → gabungan sumber → hitung dan ambil halaman → Blade
  ├─ detail → sumber yang diizinkan + ID → baca satu log → samarkan → JSON
  └─ bersihkan → tolak sebelum operasi tulis
```

## Arsitektur dan batas akses

- Pertahankan GET /activities. Usulkan GET /activities/{source}/{id} untuk detail. Batasi sumber pada pemetaan internal dan ID pada bilangan bulat positif.
- Pertahankan middleware auth dan role:superadmin. Akses lintas OPD hanya tersedia bagi Superadmin. Tolak peran lain sebelum membaca log.
- Nonaktifkan DELETE /activities/clear di server dan hilangkan kontrolnya dari halaman selama Tahap 1A.
- Gunakan activities, audit_logs, elabel_activity_logs dan users yang sudah ada. Tanpa tabel, kolom, indeks, foreign key, cache persisten, observer atau perubahan penulis log. Respons detail memakai Cache-Control private, no-store.
- Ekspor, cetak, retensi, rekonstruksi identitas historis dan penghapusan selektif berada di luar Tahap 1A.

## Kriteria penerimaan

- [x] Permintaan penghapusan langsung ditolak termasuk dari Superadmin. Isi ketiga sumber tetap utuh.
- [x] Pengguna tamu, Admin, Admin Arsip dan OPD tidak memperoleh daftar atau detail lintas unit.
- [x] Setiap pasangan sumber dan ID muncul tepat sekali pada hasil lengkap untuk data uji tetap. Jumlah kategori termasuk Lainnya sama dengan total.
- [x] Pencarian deskripsi, nama atau email dapat dikombinasikan dengan filter. Pergantian filter kembali ke halaman pertama.
- [x] Daftar memuat maksimal 20 baris tanpa data mentah sebelum/sesudah. Jumlah kueri tetap untuk skema dan kondisi filter yang sama ketika volume naik.
- [x] Detail sesuai sumber dan ID, data sensitif disamarkan di server, nilai dinamis tampil sebagai teks. JSON rusak tidak membocorkan isi mentah.
- [x] Riwayat lama, waktu kosong dan pelaku tidak diketahui tampil tanpa mengarang informasi.
- [x] Tampilan desktop dan seluler, akses keyboard, penanganan galat dan regresi pencatatan empat modul lulus uji lokal. *(Revisi R2: `12/12` Unit, `13/13` SQLite `:memory:`, `27/27` MySQL `8.0.46` terisolasi [1 skip khusus SQLite], mixed-collation & 5 dashboard HTTP `200`, benchmark Top-K `49.72 ms` di 10k / `124.07 ms` di 100k, serta `15/15` cek browser halaman penuh Chrome headless `154.0.8037.57` + 6 tangkapan layar `1366 px` & `390 px` mode terang/gelap. Detail di [`11-TANGGAPAN-AUDIT-R2.md`](../../../docs/audit/riwayat-aktivitas/1A/11-TANGGAPAN-AUDIT-R2.md).)*

Bukti pengujian mengikuti [rencana pelaksanaan](../../../docs/rencana/RIWAYAT_AKTIVITAS_TAHAP_1A.md).
