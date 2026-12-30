# Audit independen hasil R2 · Tahap 1A

30 Desember 2026 · **Persetujuan rilis ditahan untuk satu koreksi terarah.**

Acuan [mandat R2](10-AUDIT-DIREKTUR-R2.md) dan [jawaban Neon](11-TANGGAPAN-AUDIT-R2.md). Pemeriksaan berlaku untuk workspace lokal sebelum commit.

## Hasil verifikasi

| Butir | Keputusan | Dasar |
|---|---|---|
| R2.1 dan R2.2 | Kasus awal lulus, satu ketidaksesuaian tersisa | Uji HTTP deskripsi dengan dan tanpa awalan lulus. Pencarian token pada 5.000 dan 5.001 kandidat menghasilkan nol. Pada 50.001 kandidat berpotensi sensitif, layanan mengembalikan peringatan tanpa hasil parsial, termasuk ketika ada satu kecocokan biasa. Lihat kasus tambahan di bawah. |
| R2.3 | Lulus untuk kasus yang dilaporkan | Konfigurasi SQLite memori dengan URL berkas sintetis kini ditolak sebelum mutasi. Guard memeriksa PDO tulis. |
| R2.4 | Target median daftar tercapai menurut bukti Neon | 49,72 ms pada 10.000 dan 124,07 ms pada 100.000. Satu pengukuran mencapai 6,02 detik. Pencarian 100.000 mencapai median 4,49 detik. Aktivitas I/O mendukung dugaan penyebab lonjakan, tanpa membuktikan penyebab tunggal. |
| R2.5 | Diterima berdasarkan laporan Neon | 15 pemeriksaan pada halaman aktivitas. Enter dan Escape memakai event DOM sintetis. Galat 500 pada /home di fixture SQLite minimal perlu dibedakan dari pengujian dashboard MySQL yang dilaporkan lulus. |

Saya menjalankan tiga berkas tes unit dan fitur di SQLite :memory: dengan DB_URL kosong, sesi dan cache array, antrean sync. Seluruh 25 tes dan 349 asersi lulus. Dua uji ulang independen untuk skenario R1 dan R2 juga lulus dengan 16 asersi. Pemeriksaan tambahan berikut menggunakan data sintetis terpisah. git diff --check lulus untuk file terlacak. Saya tidak mengulang MySQL, build atau sesi browser penuh pada putaran ini.

## Satu koreksi sebelum rilis · Penyamaan nama atribut sensitif

[ActivityLogService](../../../../app/Services/ActivityLogService.php) mengenali nama atribut melalui tiga aturan berbeda. Bandingkan daftar penanda SQL di sekitar baris 93, sanitizeInlineText di baris 506 dan isSensitiveKey di baris 559.

Uji menggunakan satu record activities per nama atribut, pengguna Superadmin sintetis dan dua nilai uji berbeda. Letakkan nilai pertama hanya dalam deskripsi berformat nama=nilai. Letakkan nilai kedua dalam new_data sebagai atribut JSON. Baca GET /activities/activities/{id} dan cari nilai pertama melalui getPaginatedActivities. Nama, email dan kolom lain tidak memuat nilai pertama.

| Nama | Deskripsi detail | Nilai JSON after_data | Total hasil pencarian nilai pertama |
|---|---|---|---|
| token | Disamarkan | Disamarkan | 0 |
| apiKey | Disamarkan | Disamarkan | 0 |
| sessionId | Disamarkan | Nilai uji utuh | 1 |
| privateKey | Disamarkan | Nilai uji utuh | 1 |

Risiko terbatas pada log yang memuat atribut tersebut dan pembaca yang berwenang mengakses riwayat. Pengujian ini tidak menunjukkan bahwa data produksi berisi kredensial tersebut atau telah diakses pihak lain.

### Instruksi untuk Neon

1. Satukan daftar nama dan normalisasi atribut sensitif untuk JSON, teks dan pemilihan kandidat SQL. Pastikan penanda SQL mencakup semua ejaan yang disamarkan di deskripsi. Pertahankan pemrosesan bertahap dan peringatan saat batas verifikasi terlampaui.
2. Tambahkan regresi permanen untuk privateKey dan sessionId, variasi huruf, garis bawah dan tanda hubung. Periksa old_data dan new_data bersarang, teks, respons HTTP, hitungan dan daftar pada tab. Sertakan satu kecocokan publik yang sah agar hasil tidak hilang.
3. Jalankan ulang tes terkait dan kasus batas sebelumnya. Bila aturan SQL berubah, verifikasi pada MySQL privat yang lulus guard. Kembalikan bukti singkat per kasus. Pertahankan blokir clear, pekerjaan pengguna dan dokumen audit sebelumnya. Tanpa perubahan skema, commit, push atau deployment.

Kriteria selesai adalah penyamaran nilai di kedua bentuk data dan nol kecocokan dari nilai tersamarkan saja, dengan kecocokan publik tetap benar. Tidak perlu mengulang pekerjaan UI yang tidak berubah. Performa pencarian umum, penyempurnaan tata letak dan penempatan widget masuk backlog.
