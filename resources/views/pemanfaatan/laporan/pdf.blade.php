<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <title>Laporan Pemanfaatan BMD</title>
    <style>
        body { font-family: sans-serif; font-size: 9pt; color: #111; }
        .kop { text-align: center; border-bottom: 2px solid #000; padding-bottom: 8px; margin-bottom: 12px; }
        .kop h3 { margin: 0; font-size: 12pt; }
        .kop h2 { margin: 2px 0; font-size: 13pt; }
        .kop p { margin: 0; font-size: 8.5pt; color: #444; }
        .title { text-align: center; font-weight: bold; font-size: 11pt; margin: 10px 0 12px; }
        table.data { width: 100%; border-collapse: collapse; margin-bottom: 16px; }
        table.data th, table.data td { border: 1px solid #333; padding: 5px 6px; vertical-align: top; }
        table.data th { background: #e9eef8; text-align: center; font-weight: bold; }
        .text-end { text-align: right; }
        .text-center { text-align: center; }
        .ttd { width: 100%; margin-top: 24px; }
        .ttd td { width: 50%; text-align: center; vertical-align: top; }
    </style>
</head>
<body>
    <div class="kop">
        <h3>{{ $kop['line1'] }}</h3>
        <h2>{{ $kop['line2'] }}</h2>
        <p>{{ $kop['alamat'] }}</p>
    </div>

    <div class="title">
        LAPORAN PEMANFAATAN BARANG MILIK DAERAH (BMD)<br>
        <span style="font-size: 8.5pt; font-weight: normal;">Sesuai Permendagri No. 19 Tahun 2016 jo. Permendagri No. 7 Tahun 2024 &middot; Dicetak {{ now()->format('d/m/Y') }}</span>
    </div>

    <table class="data">
        <thead>
            <tr>
                <th style="width: 3%;">No</th>
                <th style="width: 11%;">Kode &amp; Bentuk</th>
                <th style="width: 14%;">OPD</th>
                <th style="width: 14%;">Mitra</th>
                <th style="width: 18%;">Peruntukan &amp; Objek</th>
                <th style="width: 12%;">No. Perjanjian &amp; Masa</th>
                <th style="width: 10%;">Nilai Kontrak (Rp)</th>
                <th style="width: 10%;">Realisasi RKUD (Rp)</th>
                <th style="width: 8%;">Status</th>
            </tr>
        </thead>
        <tbody>
            @forelse($items as $idx => $item)
                <tr>
                    <td class="text-center">{{ $idx + 1 }}</td>
                    <td><strong>{{ $item->kode_pemanfaatan }}</strong><br>{{ $item->bentuk_pemanfaatan->shortLabel() }}</td>
                    <td>{{ $item->opd?->nama ?? '-' }}</td>
                    <td>{{ $item->mitra?->nama_mitra ?? '-' }}</td>
                    <td>
                        {{ $item->judul_peruntukan }}<br>
                        <small>{{ $item->objek->pluck('nama_objek_snapshot')->implode('; ') ?: '-' }}</small>
                    </td>
                    <td>
                        {{ $item->nomor_perjanjian ?? '-' }}<br>
                        {{ $item->tanggal_mulai?->format('d/m/Y') ?? '-' }} s/d {{ $item->tanggal_selesai?->format('d/m/Y') ?? '-' }}
                    </td>
                    <td class="text-end">{{ number_format((float) $item->nilai_sewa_atau_kontribusi, 0, ',', '.') }}</td>
                    <td class="text-end">{{ number_format((float) ($item->total_terbayar ?? 0), 0, ',', '.') }}</td>
                    <td class="text-center">{{ $item->status->label() }}</td>
                </tr>
            @empty
                <tr><td colspan="9" class="text-center">Tidak ada data pemanfaatan BMD.</td></tr>
            @endforelse
        </tbody>
        <tfoot>
            <tr>
                <th colspan="6" class="text-end">TOTAL</th>
                <th class="text-end">{{ number_format($totalNilai, 0, ',', '.') }}</th>
                <th class="text-end">{{ number_format($totalTerbayar, 0, ',', '.') }}</th>
                <th></th>
            </tr>
        </tfoot>
    </table>

    <table class="ttd">
        <tr>
            <td>
                Mengetahui,<br>
                {{ $kop['ttd_kiri_jabatan'] }}
                <br><br><br><br>
                <strong>{{ $kop['ttd_kiri_nama'] }}</strong><br>
                {{ $kop['ttd_kiri_nip'] }}
            </td>
            <td>
                Donggala, {{ now()->format('d/m/Y') }}<br>
                {{ $kop['ttd_kanan_jabatan'] }}
                <br><br><br><br>
                <strong>{{ $kop['ttd_kanan_nama'] }}</strong><br>
                {{ $kop['ttd_kanan_nip'] }}
            </td>
        </tr>
    </table>
</body>
</html>
