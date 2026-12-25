<?php

namespace App\Services\Elabel\Dynamic;

use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Layanan ekspor CSV, Excel (.xlsx), dan Cetak PDF Formal (mPDF)
 * untuk Laporan Terpadu Arsip Bidang (Menu 25-27).
 */
class ArchiveReportExportService
{
    public function __construct(private ArchiveEventLogger $events) {}

    public function sanitizeSpreadsheetCell(mixed $value): string
    {
        $str = (string) ($value ?? '');
        if ($str === '') {
            return '';
        }

        $first = $str[0];
        if (in_array($first, ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$str;
        }

        return $str;
    }

    /**
     * @param  array<string, mixed>  $reportData
     */
    public function exportItems(ArchiveUnit $unit, User $actor, array $reportData, string $format): StreamedResponse|BinaryFileResponse|Response
    {
        $headers = [
            'No',
            'Nomor Register',
            'Jenis Arsip',
            'Nomor Dokumen',
            'Nama Dokumen',
            'Tahun',
            'Bentuk',
            'Akses',
            'Siklus',
            'Box',
            'Map',
            'Digital',
        ];

        $rows = [];
        foreach ($reportData['rows'] as $idx => $item) {
            /** @var ArchiveItem $item */
            $rows[] = [
                (string) ($idx + 1),
                $this->sanitizeSpreadsheetCell($item->register_no),
                $this->sanitizeSpreadsheetCell($item->archiveType?->nama ?? '-'),
                $this->sanitizeSpreadsheetCell($item->nomor_dokumen),
                $this->sanitizeSpreadsheetCell($item->nama_dokumen),
                (string) ($item->tahun_dokumen ?? '-'),
                $this->sanitizeSpreadsheetCell($item->medium),
                $this->sanitizeSpreadsheetCell($item->access_level),
                $this->sanitizeSpreadsheetCell($item->lifecycle),
                $this->sanitizeSpreadsheetCell($item->box?->nomor_box ?? '-'),
                $this->sanitizeSpreadsheetCell($item->folder?->kode ?? '-'),
                ! empty($item->file_scan_pdf) ? 'Lengkap' : 'Belum',
            ];
        }

        $totals = $reportData['totals'];
        $summaryRows = [[
            '',
            'TOTAL',
            '',
            '',
            "Total: {$totals['total']} dokumen",
            '',
            "Fisik: {$totals['fisik']}, Elektronik: {$totals['elektronik']}, Keduanya: {$totals['keduanya']}",
            '',
            "Tersimpan: {$totals['tersimpan']}, Keluar: {$totals['keluar']}",
            '',
            '',
            "Lengkap: {$totals['digital_lengkap']}",
        ]];

        return $this->deliver(
            unit: $unit,
            actor: $actor,
            reportKind: 'items',
            title: 'LAPORAN REKAPITULASI ARSIP BIDANG',
            headers: $headers,
            rows: $rows,
            summaryRows: $summaryRows,
            totals: $totals,
            printedAtWita: (string) ($reportData['printed_at_wita'] ?? now('Asia/Makassar')->format('d/m/Y H:i').' WITA'),
            format: $format
        );
    }

    /**
     * @param  array<string, mixed>  $reportData
     */
    public function exportStorage(ArchiveUnit $unit, User $actor, array $reportData, string $format): StreamedResponse|BinaryFileResponse|Response
    {
        $headers = [
            'No',
            'Nomor Box',
            'Jenis Arsip',
            'Lokasi Penyimpanan',
            'Status Box',
            'Kapasitas Maks',
            'Dokumen Terlihat',
            'Status Kapasitas',
            'Stock Opname Terakhir',
            'Selisih SO',
        ];

        $rows = [];
        foreach ($reportData['rows'] as $idx => $r) {
            $lastInv = $r['last_inventory'];
            $rows[] = [
                (string) ($idx + 1),
                $this->sanitizeSpreadsheetCell($r['nomor_box']),
                $this->sanitizeSpreadsheetCell($r['jenis_arsip']),
                $this->sanitizeSpreadsheetCell($r['lokasi']),
                $r['active'] ? 'Aktif' : 'Nonaktif',
                (string) $r['kapasitas_maksimal'],
                (string) $r['visible_items_count'],
                $this->sanitizeSpreadsheetCell($r['status_kapasitas']),
                $this->sanitizeSpreadsheetCell($lastInv ? ($lastInv['kode'].' ('.$lastInv['state'].')') : 'Belum pernah'),
                (string) ($lastInv ? $lastInv['discrepancy_count'] : 0),
            ];
        }

        $totals = $reportData['totals'];
        $summaryRows = [[
            '',
            'TOTAL',
            '',
            "Box Aktif: {$totals['active_boxes']} / {$totals['total_boxes']}",
            '',
            (string) $totals['total_capacity'],
            (string) $totals['visible_items_total'],
            '',
            '',
            "Box Berselisih: {$totals['boxes_with_discrepancy']}",
        ]];

        return $this->deliver(
            unit: $unit,
            actor: $actor,
            reportKind: 'storage',
            title: 'LAPORAN PENYIMPANAN & HASIL STOCK OPNAME ARSIP BIDANG',
            headers: $headers,
            rows: $rows,
            summaryRows: $summaryRows,
            totals: $totals,
            printedAtWita: (string) ($reportData['printed_at_wita'] ?? now('Asia/Makassar')->format('d/m/Y H:i').' WITA'),
            format: $format
        );
    }

    /**
     * @param  array<string, mixed>  $reportData
     */
    public function exportLoans(ArchiveUnit $unit, User $actor, array $reportData, string $format): StreamedResponse|BinaryFileResponse|Response
    {
        $headers = [
            'No',
            'Nomor Register',
            'Nomor Dokumen',
            'Nama Dokumen',
            'Jenis Layanan',
            'Pemohon',
            'Instansi / Bidang',
            'Tanggal Pinjam',
            'Jatuh Tempo',
            'Status',
            'Keterangan Terlambat',
        ];

        $rows = [];
        foreach ($reportData['rows'] as $idx => $r) {
            $statusLabel = $r['returned_at_wita'] !== ''
                ? 'Dikembalikan ('.$r['returned_at_wita'].')'
                : ucfirst((string) $r['status_persetujuan']);

            $rows[] = [
                (string) ($idx + 1),
                $this->sanitizeSpreadsheetCell($r['register_no']),
                $this->sanitizeSpreadsheetCell($r['nomor_dokumen']),
                $this->sanitizeSpreadsheetCell($r['nama_dokumen']),
                $this->sanitizeSpreadsheetCell($r['jenis_layanan']),
                $this->sanitizeSpreadsheetCell($r['requester_name']),
                $this->sanitizeSpreadsheetCell($r['requester_org'] ?? '-'),
                $this->sanitizeSpreadsheetCell($r['tanggal_pinjam']),
                $this->sanitizeSpreadsheetCell($r['due_on']),
                $this->sanitizeSpreadsheetCell($statusLabel),
                $r['is_overdue'] ? 'TERLAMBAT' : '-',
            ];
        }

        $totals = $reportData['totals'];
        $summaryRows = [[
            '',
            'TOTAL',
            '',
            "Total: {$totals['total']} transaksi",
            "Fisik: {$totals['pinjam_fisik']}, Scan: {$totals['scan_digital']}",
            '',
            '',
            '',
            '',
            "Aktif: {$totals['approved_active']}, Kembali: {$totals['returned']}",
            "Terlambat: {$totals['overdue']}",
        ]];

        return $this->deliver(
            unit: $unit,
            actor: $actor,
            reportKind: 'loans',
            title: 'LAPORAN PEMINJAMAN & KETERLAMBATAN ARSIP BIDANG',
            headers: $headers,
            rows: $rows,
            summaryRows: $summaryRows,
            totals: $totals,
            printedAtWita: (string) ($reportData['printed_at_wita'] ?? now('Asia/Makassar')->format('d/m/Y H:i').' WITA'),
            format: $format
        );
    }

    /**
     * @param  array<int, string>  $headers
     * @param  array<int, array<int, string>>  $rows
     * @param  array<int, array<int, string>>  $summaryRows
     * @param  array<string, mixed>  $totals
     */
    private function deliver(
        ArchiveUnit $unit,
        User $actor,
        string $reportKind,
        string $title,
        array $headers,
        array $rows,
        array $summaryRows,
        array $totals,
        string $printedAtWita,
        string $format
    ): StreamedResponse|BinaryFileResponse|Response {
        $format = strtolower(trim($format));
        if (! in_array($format, ['csv', 'xlsx', 'pdf'], true)) {
            $format = 'csv';
        }

        $this->events->log(
            action: 'report_exported',
            subjectType: ArchiveUnit::class,
            subjectId: $unit->id,
            unitId: $unit->id,
            oldData: null,
            newData: [
                'report_kind' => $reportKind,
                'format' => $format,
                'row_count' => count($rows),
            ],
            actor: $actor
        );

        $stamp = now('Asia/Makassar')->format('Ymd_His');
        $safeKode = preg_replace('/[^A-Za-z0-9_-]/', '-', (string) $unit->kode) ?: 'unit';
        $filenameBase = "laporan-{$reportKind}-{$safeKode}-{$stamp}";

        if ($format === 'xlsx') {
            $allRows = array_merge($rows, $summaryRows);
            $export = new class($headers, $allRows) implements FromArray, WithHeadings
            {
                /**
                 * @param  array<int, string>  $headings
                 * @param  array<int, array<int, string>>  $rows
                 */
                public function __construct(private array $headings, private array $rows) {}

                public function headings(): array
                {
                    return $this->headings;
                }

                public function array(): array
                {
                    return $this->rows;
                }
            };

            return Excel::download($export, "{$filenameBase}.xlsx");
        }

        if ($format === 'pdf') {
            $kop = $this->readKopSettings();
            $logoPath = $this->resolveLogoPath($kop);
            $html = view('elabel.dynamic.reports.pdf-layout', [
                'unit' => $unit,
                'title' => $title,
                'headers' => $headers,
                'rows' => $rows,
                'summaryRows' => $summaryRows,
                'totals' => $totals,
                'printedAtWita' => $printedAtWita,
                'kop' => $kop,
                'logoPath' => $logoPath,
                'actorName' => $actor->name,
            ])->render();

            $tempDir = storage_path('app/mpdf_tmp');
            if (! is_dir($tempDir)) {
                mkdir($tempDir, 0775, true);
            }

            $mpdf = new Mpdf([
                'mode' => 'utf-8',
                'format' => 'A4-L',
                'margin_top' => 10,
                'margin_bottom' => 24,
                'margin_left' => 10,
                'margin_right' => 10,
                'tempDir' => $tempDir,
            ]);
            $mpdf->SetTitle($title);
            $footerNote = htmlspecialchars((string) ($kop['kop_footer'] ?? 'SIPAT Terpadu — Manajemen Arsip Bidang'), ENT_QUOTES, 'UTF-8');
            $mpdf->SetHTMLFooter('<div style="font-size:8.5pt;color:#64748b;border-top:1px solid #cbd5e1;padding-top:5px;text-align:center;">Halaman {PAGENO} dari {nbpg} | '.$footerNote.'</div>');
            $mpdf->WriteHTML($html);

            return response($mpdf->Output("{$filenameBase}.pdf", 'S'))
                ->header('Content-Type', 'application/pdf')
                ->header('Content-Disposition', 'inline; filename="'.$filenameBase.'.pdf"');
        }

        return response()->streamDownload(function () use ($headers, $rows, $summaryRows): void {
            $out = fopen('php://output', 'w');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $headers);
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            foreach ($summaryRows as $sRow) {
                fputcsv($out, $sRow);
            }
            fclose($out);
        }, "{$filenameBase}.csv", [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Baca pengaturan kop surat secara read-only dengan fallback aman Pemkab Donggala.
     *
     * @return array<string, string>
     */
    private function readKopSettings(): array
    {
        $defaults = [
            'kop_instansi' => 'PEMERINTAH KABUPATEN DONGGALA',
            'kop_unit' => 'BADAN PENGELOLAAN KEUANGAN DAN ASET DAERAH',
            'kop_subunit' => 'SIPAT TERPADU — MANAJEMEN ARSIP BIDANG',
            'kop_alamat' => 'Jl. Jati No. 1 Gunung Bale, Banawa, Kabupaten Donggala, Sulawesi Tengah',
            'kop_footer' => 'Dokumen dicetak dari SIPAT Terpadu Kabupaten Donggala',
            'kop_kota' => 'Donggala',
            'kop_jabatan_ttd' => 'Kepala Unit Pengelola Arsip',
            'kop_nama_ttd' => '........................................',
            'kop_nip_ttd' => 'NIP. ................................',
            'kop_logo' => '',
        ];

        try {
            if (! Schema::hasTable('kop_settings')) {
                return $defaults;
            }
            $row = DB::table('kop_settings')->first();
            if (! $row) {
                return $defaults;
            }
            foreach ($defaults as $k => $v) {
                if (isset($row->$k) && trim((string) $row->$k) !== '') {
                    $defaults[$k] = (string) $row->$k;
                }
            }
        } catch (\Throwable) {
            return $defaults;
        }

        return $defaults;
    }

    /**
     * @param  array<string, string>  $kop
     */
    private function resolveLogoPath(array $kop): ?string
    {
        $candidates = array_filter([
            $kop['kop_logo'] ?? '',
            public_path('images/logo-donggala.png'),
            public_path('assets/img/logo-donggala.png'),
            public_path('logo.png'),
        ]);

        foreach ($candidates as $path) {
            if (is_string($path) && $path !== '' && is_file($path)) {
                return $path;
            }
        }

        return null;
    }
}
