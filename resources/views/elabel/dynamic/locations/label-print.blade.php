<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cetak Label QR Box — {{ $unit->kode }} ({{ $labels->count() }} Label)</title>
    <style>
        @page {
            size: A4 portrait;
            margin: 10mm;
        }
        * {
            box-sizing: border-box;
        }
        html, body {
            margin: 0;
            padding: 0;
            font-family: Arial, Helvetica, sans-serif;
            color: #111111;
            background: #f1f5f9;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }
        .toolbar {
            position: sticky;
            top: 0;
            z-index: 10;
            background: #0f172a;
            color: #f8fafc;
            padding: 12px 20px;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            border-bottom: 1px solid #334155;
        }
        .toolbar-info {
            font-size: 13px;
            line-height: 1.4;
        }
        .toolbar-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
        }
        .btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 8px 14px;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 700;
            text-decoration: none;
            cursor: pointer;
            border: 1px solid transparent;
        }
        .btn-print {
            background: #2563eb;
            color: #ffffff;
        }
        .btn-back {
            background: transparent;
            color: #e2e8f0;
            border-color: #64748b;
        }
        .sheet-wrap {
            max-width: 210mm;
            width: 100%;
            margin: 16px auto 32px;
            padding: 0 8px;
        }
        .labels-grid {
            display: grid;
            grid-template-columns: {{ $isBatch ? 'repeat(2, minmax(0, 1fr))' : 'minmax(0, 1fr)' }};
            gap: 5mm;
            width: 100%;
        }
        .label-card {
            background: #ffffff;
            border: 1.5px solid #111111;
            border-radius: 4px;
            padding: 4.5mm;
            min-width: 0;
            max-width: 100%;
            width: 100%;
            overflow: hidden;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
            break-inside: avoid;
            page-break-inside: avoid;
            {{ $isBatch ? '' : 'max-width: 140mm; margin: 0 auto;' }}
        }
        .label-head {
            border-bottom: 1.5px solid #111111;
            padding-bottom: 2.5mm;
            margin-bottom: 3mm;
            min-width: 0;
        }
        .instansi {
            font-size: 9px;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.3px;
            color: #333333;
            margin-bottom: 2px;
            line-height: 1.25;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .unit-name {
            font-size: 11px;
            font-weight: 800;
            color: #111111;
            line-height: 1.25;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .label-body {
            display: grid;
            grid-template-columns: minmax(0, 1fr) 34mm;
            gap: 3.5mm;
            align-items: start;
            min-width: 0;
        }
        .label-meta {
            min-width: 0;
            overflow: hidden;
        }
        .box-no-label {
            font-size: 8.5px;
            text-transform: uppercase;
            letter-spacing: 0.4px;
            color: #444444;
            margin-bottom: 2px;
        }
        .box-no {
            font-size: {{ $isBatch ? '14px' : '18px' }};
            line-height: 1.2;
            font-weight: 900;
            font-family: "Courier New", Courier, monospace;
            letter-spacing: 0.3px;
            margin-bottom: 2.5mm;
            overflow-wrap: anywhere;
            word-break: break-all;
        }
        .meta-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            font-size: {{ $isBatch ? '9.5px' : '11px' }};
            line-height: 1.3;
        }
        .meta-table td {
            padding: 1.5px 0;
            vertical-align: top;
        }
        .meta-key {
            width: 15mm;
            padding-right: 1.5mm;
            font-weight: 700;
            color: #333333;
            white-space: nowrap;
        }
        .meta-val {
            color: #111111;
            overflow-wrap: anywhere;
            word-break: break-word;
        }
        .meta-val-code {
            font-family: "Courier New", Courier, monospace;
            font-weight: 700;
            overflow-wrap: anywhere;
            word-break: break-all;
        }
        .qr-panel {
            width: 34mm;
            min-width: 34mm;
            max-width: 34mm;
            text-align: center;
            border: 1px solid #111111;
            padding: 2mm;
            background: #ffffff;
        }
        .qr-panel svg {
            display: block;
            width: 30mm;
            height: 30mm;
            margin: 0 auto;
        }
        .qr-code-text {
            margin-top: 1.5mm;
            font-family: "Courier New", Courier, monospace;
            font-size: 8px;
            line-height: 1.2;
            font-weight: 700;
            overflow-wrap: anywhere;
            word-break: break-all;
            max-width: 100%;
        }
        .label-foot {
            margin-top: 3mm;
            padding-top: 2mm;
            border-top: 1px dashed #666666;
            display: flex;
            flex-wrap: wrap;
            justify-content: space-between;
            gap: 2mm;
            font-size: 8.5px;
            color: #444444;
        }
        @media (max-width: 640px) {
            .labels-grid {
                grid-template-columns: minmax(0, 1fr);
            }
            .label-body {
                grid-template-columns: minmax(0, 1fr);
            }
            .qr-panel {
                justify-self: start;
            }
        }
        @media print {
            html, body {
                background: #ffffff;
            }
            .no-print {
                display: none !important;
            }
            .sheet-wrap {
                margin: 0;
                padding: 0;
                max-width: none;
                width: 100%;
            }
            .labels-grid {
                grid-template-columns: {{ $isBatch ? 'repeat(2, minmax(0, 1fr))' : 'minmax(0, 1fr)' }};
                gap: 5mm;
            }
        }
    </style>
</head>
<body>
    <div class="toolbar no-print">
        <div class="toolbar-info">
            <strong>Pratinjau Cetak Label QR Box Arsip Bidang</strong> — Unit {{ $unit->kode }} ({{ $labels->count() }} label, format kertas A4 hemat tinta).<br>
            <span>QR hanya memuat kode identifikasi box untuk pemindaian cepat dan tidak mencantumkan isi maupun jumlah dokumen.</span>
        </div>
        <div class="toolbar-actions">
            <a href="{{ route('elabel.dynamic.labels.index') }}" class="btn btn-back">Kembali ke Daftar Label</a>
            <button type="button" class="btn btn-print" onclick="window.print()">Cetak Sekarang (A4)</button>
        </div>
    </div>

    <div class="sheet-wrap">
        <div class="labels-grid">
            @foreach($labels as $label)
                <article class="label-card" data-box-code="{{ $label['barcode_code'] }}">
                    <header class="label-head">
                        <div class="instansi">{{ $label['opd_name'] }}</div>
                        <div class="unit-name">{{ $label['unit_kode'] }} — {{ $label['unit_nama'] }}</div>
                    </header>

                    <div class="label-body">
                        <div class="label-meta">
                            <div class="box-no-label">Nomor Box Arsip</div>
                            <div class="box-no">{{ $label['nomor_box'] }}</div>
                            <table class="meta-table">
                                <tr>
                                    <td class="meta-key">Kode ID</td>
                                    <td class="meta-val meta-val-code">{{ $label['barcode_code'] }}</td>
                                </tr>
                                <tr>
                                    <td class="meta-key">Jenis</td>
                                    <td class="meta-val">{{ $label['archive_type_kode'] }} — {{ $label['archive_type_nama'] }}</td>
                                </tr>
                                <tr>
                                    <td class="meta-key">Ruangan</td>
                                    <td class="meta-val">{{ $label['room_label'] }}</td>
                                </tr>
                                <tr>
                                    <td class="meta-key">Rak / Tkt</td>
                                    <td class="meta-val">{{ $label['rack_label'] }} / {{ $label['shelf_label'] }}</td>
                                </tr>
                                @if($label['tahun'])
                                    <tr>
                                        <td class="meta-key">Tahun</td>
                                        <td class="meta-val">{{ $label['tahun'] }}</td>
                                    </tr>
                                @endif
                            </table>
                        </div>

                        <div class="qr-panel">
                            {!! $label['qr_svg'] !!}
                            <div class="qr-code-text">{{ $label['barcode_code'] }}</div>
                        </div>
                    </div>

                    <footer class="label-foot">
                        <span>SIPAT Terpadu · Arsip Bidang</span>
                        <span>Dicetak {{ now()->timezone('Asia/Makassar')->format('d/m/Y H:i') }} WITA</span>
                    </footer>
                </article>
            @endforeach
        </div>
    </div>

    <script>
        window.addEventListener('load', function () {
            if (window.location.search.indexOf('autoprint=1') !== -1) {
                window.print();
            }
        });
    </script>
</body>
</html>
