<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>BAST {{ $jenis === 'kembali' ? 'Pengembalian' : 'Penyerahan' }} Objek Pemanfaatan BMD</title>
    <style>
        body { font-family: serif; font-size: 11pt; line-height: 1.5; color: #111; }
        .kop { text-align: center; border-bottom: 3px double #000; padding-bottom: 8px; margin-bottom: 16px; }
        .kop h3 { margin: 0; font-size: 13pt; }
        .kop h2 { margin: 2px 0; font-size: 14pt; }
        .kop p { margin: 0; font-size: 9.5pt; }
        .judul { text-align: center; font-weight: bold; margin: 14px 0; }
        .judul u { font-size: 12pt; }
        table.info { width: 100%; border-collapse: collapse; margin: 10px 0; }
        table.info td { padding: 3px 4px; vertical-align: top; }
        table.objek { width: 100%; border-collapse: collapse; margin: 12px 0; font-size: 10pt; }
        table.objek th, table.objek td { border: 1px solid #333; padding: 6px; }
        table.objek th { background: #f0f0f0; }
        table.ttd { width: 100%; margin-top: 32px; text-align: center; }
        table.ttd td { width: 50%; vertical-align: top; }
    </style>
</head>
<body>
    <div class="kop">
        <h3>{{ $kop['line1'] }}</h3>
        <h2>{{ $kop['line2'] }}</h2>
        <p>{{ $kop['alamat'] }}</p>
    </div>

    <div class="judul">
        <u>BERITA ACARA SERAH TERIMA {{ $jenis === 'kembali' ? 'PENGEMBALIAN' : 'PENYERAHAN' }} OBJEK PEMANFAATAN BMD</u><br>
        <span style="font-weight: normal; font-size: 10.5pt;">
            Nomor: {{ $jenis === 'kembali' ? ($pemanfaatan->nomor_bast_kembali ?: '.................................') : ($pemanfaatan->nomor_bast_serah ?: '.................................') }}
        </span>
    </div>

    <p>
        Pada hari ini tanggal {{ ($jenis === 'kembali' ? $pemanfaatan->tanggal_bast_kembali : $pemanfaatan->tanggal_bast_serah)?->format('d/m/Y') ?? now()->format('d/m/Y') }},
        berdasarkan Perjanjian Pemanfaatan Barang Milik Daerah Nomor <strong>{{ $pemanfaatan->nomor_perjanjian ?? '-' }}</strong>
        ({{ $pemanfaatan->bentuk_pemanfaatan->label() }}), telah dilakukan serah terima {{ $jenis === 'kembali' ? 'pengembalian' : 'penyerahan' }} objek BMD antara:
    </p>

    <table class="info">
        <tr><td style="width: 28%;"><strong>PIHAK PERTAMA</strong></td><td style="width: 3%;">:</td><td>{{ $pemanfaatan->opd?->nama ?? 'Pemerintah Kabupaten Donggala' }} ({{ $pemanfaatan->status_penguasaan->shortLabel() }})</td></tr>
        <tr><td><strong>PIHAK KEDUA (Mitra)</strong></td><td>:</td><td>{{ $pemanfaatan->mitra?->nama_mitra ?? '-' }} ({{ $pemanfaatan->mitra?->nama_penanggung_jawab ?? '-' }})</td></tr>
        <tr><td><strong>Kode Pemanfaatan</strong></td><td>:</td><td>{{ $pemanfaatan->kode_pemanfaatan }}</td></tr>
        <tr><td><strong>Peruntukan</strong></td><td>:</td><td>{{ $pemanfaatan->judul_peruntukan }}</td></tr>
        <tr><td><strong>Masa Berlaku</strong></td><td>:</td><td>{{ $pemanfaatan->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $pemanfaatan->tanggal_selesai?->format('d/m/Y') ?? '-' }}</td></tr>
    </table>

    <p>Adapun rincian objek Barang Milik Daerah yang diserahterimakan adalah sebagai berikut:</p>

    <table class="objek">
        <thead>
            <tr>
                <th style="width: 6%;">No</th>
                <th style="width: 18%;">Jenis Aset</th>
                <th style="width: 18%;">Kode / NIBAR</th>
                <th>Nama Objek &amp; Lokasi</th>
                <th style="width: 16%;">Lingkup / Luas</th>
            </tr>
        </thead>
        <tbody>
            @foreach($pemanfaatan->objek as $i => $obj)
                <tr>
                    <td style="text-align: center;">{{ $i + 1 }}</td>
                    <td>{{ $obj->jenis_aset_label }}</td>
                    <td>{{ $obj->kode_aset_snapshot ?? '-' }}</td>
                    <td>{{ $obj->nama_objek_snapshot }}{{ $obj->lokasi_snapshot ? ' — ' . $obj->lokasi_snapshot : '' }}</td>
                    <td>{{ ucfirst($obj->lingkup_pemanfaatan) }}{{ $obj->luas_dimanfaatkan_m2 ? ' (' . number_format((float) $obj->luas_dimanfaatkan_m2, 2, ',', '.') . ' m²)' : '' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    @if($jenis === 'kembali' && $pemanfaatan->catatan_pengakhiran)
        <p><strong>Catatan Kondisi Pengembalian:</strong> {{ $pemanfaatan->catatan_pengakhiran }}</p>
    @endif

    <p>Demikian Berita Acara Serah Terima ini dibuat untuk dipergunakan sebagaimana mestinya sesuai ketentuan Permendagri No. 19 Tahun 2016 jo. Permendagri No. 7 Tahun 2024.</p>

    <table class="ttd">
        <tr>
            <td>
                <strong>PIHAK PERTAMA</strong><br>
                {{ $pemanfaatan->opd?->nama ?? 'Pengelola / Pengguna Barang' }}
                <br><br><br><br>
                <u>( ............................................ )</u>
            </td>
            <td>
                <strong>PIHAK KEDUA</strong><br>
                {{ $pemanfaatan->mitra?->nama_mitra ?? 'Mitra Pemanfaatan' }}
                <br><br><br><br>
                <u>( {{ $pemanfaatan->mitra?->nama_penanggung_jawab ?: '............................................' }} )</u>
            </td>
        </tr>
    </table>
</body>
</html>
