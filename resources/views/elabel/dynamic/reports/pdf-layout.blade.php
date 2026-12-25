<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        body {
            font-family: sans-serif;
            color: #0f172a;
            font-size: 9pt;
        }
        .header {
            border-bottom: 3px double #1e293b;
            padding-bottom: 8px;
            margin-bottom: 12px;
        }
        .header-table {
            width: 100%;
            border-collapse: collapse;
        }
        .header-main {
            text-align: center;
        }
        .instansi {
            font-size: 11.5pt;
            font-weight: bold;
            letter-spacing: 0.8px;
        }
        .unit {
            font-size: 13pt;
            font-weight: bold;
            color: #0b4f84;
            margin-top: 2px;
        }
        .subunit,
        .meta-line {
            font-size: 8.5pt;
            color: #334155;
        }
        .report-title {
            margin: 10px 0 12px;
            text-align: center;
        }
        .report-title .title-main {
            font-size: 12pt;
            font-weight: bold;
            text-transform: uppercase;
            color: #000000;
            margin-bottom: 3px;
        }
        .report-title .title-sub {
            font-size: 9.5pt;
            color: #334155;
        }
        .table-report {
            width: 100%;
            border-collapse: collapse;
            font-size: 8.5pt;
            margin-bottom: 14px;
        }
        .table-report th,
        .table-report td {
            border: 1px solid #000000;
            padding: 5px 7px;
            vertical-align: top;
        }
        .table-report thead th {
            background: #d9d9d9;
            color: #000000;
            font-weight: bold;
            text-align: center;
        }
        .table-report tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        .table-report tfoot tr {
            background: #eaeaea;
            font-weight: bold;
        }
        .signature-table {
            width: 100%;
            border-collapse: collapse;
            border: none;
            margin-top: 22px;
            page-break-inside: avoid;
        }
        .signature-table td {
            border: none;
            padding: 0;
            vertical-align: top;
        }
        .signature-col {
            text-align: center;
        }
        .signature-city {
            font-size: 9pt;
            color: #334155;
            margin-bottom: 4px;
        }
        .signature-job {
            font-size: 9.5pt;
            color: #0f172a;
            font-weight: bold;
            text-transform: uppercase;
        }
        .signature-space {
            height: 68px;
        }
        .signature-name {
            font-weight: bold;
            text-decoration: underline;
        }
    </style>
</head>
<body>
    <div class="header">
        <table class="header-table">
            <tr>
                @if(!empty($logoPath))
                    <td style="width: 72px; text-align: center; vertical-align: middle;">
                        <img src="{{ $logoPath }}" alt="Logo" style="height: 60px;">
                    </td>
                @endif
                <td class="header-main">
                    <div class="instansi">{{ $kop['kop_instansi'] ?? 'PEMERINTAH KABUPATEN DONGGALA' }}</div>
                    <div class="unit">{{ $kop['kop_unit'] ?? 'SIPAT TERPADU' }}</div>
                    <div class="subunit">{{ $kop['kop_subunit'] ?? '' }}</div>
                    <div class="meta-line">{{ $kop['kop_alamat'] ?? '' }}</div>
                </td>
            </tr>
        </table>
    </div>

    <div class="report-title">
        <div class="title-main">{{ $title }}</div>
        <div class="title-sub">
            Unit Pengelola: {{ $unit->kode }} — {{ $unit->nama }} | Waktu Cetak: {{ $printedAtWita }} | Dicetak oleh: {{ $actorName }}
        </div>
    </div>

    <table class="table-report">
        <thead>
            <tr>
                @foreach($headers as $h)
                    <th>{{ $h }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse($rows as $row)
                <tr>
                    @foreach($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ count($headers) }}" style="text-align: center;">Tidak ada data yang sesuai dengan filter.</td>
                </tr>
            @endforelse
        </tbody>
        @if(!empty($summaryRows))
            <tfoot>
                @foreach($summaryRows as $sRow)
                    <tr>
                        @foreach($sRow as $cell)
                            <td>{{ $cell }}</td>
                        @endforeach
                    </tr>
                @endforeach
            </tfoot>
        @endif
    </table>

    <table class="signature-table">
        <tr>
            <td style="width: 55%;"></td>
            <td class="signature-col" style="width: 45%;">
                <div class="signature-city">{{ $kop['kop_kota'] ?? 'Donggala' }}, {{ now('Asia/Makassar')->format('d/m/Y') }}</div>
                <div class="signature-job">{{ $kop['kop_jabatan_ttd'] ?? 'Kepala Unit Pengelola Arsip' }}</div>
                <div class="signature-space"></div>
                <div class="signature-name">{{ $kop['kop_nama_ttd'] ?? '........................................' }}</div>
                <div>{{ $kop['kop_nip_ttd'] ?? 'NIP. ................................' }}</div>
            </td>
        </tr>
    </table>
</body>
</html>
