# Pengujian Otomatis Prototipe P3A.1

Seluruh skrip di direktori ini **tidak memerlukan dependensi npm tambahan** dan hanya memakai **Node.js `>= 22`** bawaan.

## Prasyarat
- Node.js `v22+` (`node --version`)
- Untuk uji tangkapan layar & pengukuran piksel Chrome (`test-chrome-viewport.mjs`): biner Google Chrome / Chromium lokal yang dapat dieksekusi (opsional; skrip mencetak `NOT TESTED` bila Chrome tidak tersedia).

## Perintah Pengujian

### 1. Tes Logika & Kepatuhan Offline (Statis + Mesin Aturan)
```bash
node --test docs/elabel/ux-simplification/prototype-p3a/tests/test-logic.mjs
```
Menguji:
- 0 URL eksternal (`http/https`), 0 `fetch`/`XHR`, 0 penyimpanan permanen browser, 0 form `POST`, 0 `<input type="file">`, 0 cabang `local-input`.
- Pembanding tanpa JS bebas `<script>`, bebas `method="get"`, dan bebas tombol kirim URL; tombol simpan A/B terkunci di HTML statis bila JS gagal.
- Aturan bentuk dokumen (Fisik, Elektronik, Gabungan), prasyarat box vs filter kosong, box tidak cocok, map hilang, dokumen sensitif, dan isolasi ganti unit.

### 2. Tes DOM & Interaksi Nyata (Timer Reset, Snapshot, Lampiran Sintetis, Wizard)
```bash
node --test docs/elabel/ux-simplification/prototype-p3a/tests/test-dom-interactions.mjs
```
Menguji pada **Variasi A** dan **Variasi B**:
- Simpan → Reset dalam `50 ms` → tunggu `650 ms` (tidak ada panel sukses, nomor register, data lama, atau tombol terkunci; `savedSeq === 0`).
- Simpan → Reset dalam `50 ms` → simpan draf baru segera + klik ganda → tepat 1 hasil untuk draf baru + uji *Input Arsip Berikutnya*.
- Kunci pemilih unit, peran, dan kontrol selama proses simpan berlangsung.
- Lampiran sintetis (PDF & JPG), tombol hapus, validasi fokus ke `archiveMockFileSelect`, dan pembatalan / persetujuan ganti jenis.
- Variasi B: tombol `Enter` melangkah `1 → 2 → 3`, tombol *Kembali* mempertahankan nilai tanpa simpan, dan batal meninggalkan draf.

### 3. Tes Visual & Ukuran Layar Chrome (`360×800` dan `1366×768`)
```bash
node docs/elabel/ux-simplification/prototype-p3a/tests/test-chrome-viewport.mjs
```
Mengukur `scrollWidth`, batas bawah kontrol `Jenis Arsip`, tinggi tombol target sentuh (`>= 44px`), dan menyimpan tangkapan layar ke `docs/elabel/ux-simplification/evidence/p3a-1/`.
