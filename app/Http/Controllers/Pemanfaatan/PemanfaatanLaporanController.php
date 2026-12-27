<?php

namespace App\Http\Controllers\Pemanfaatan;

use App\Enums\Pemanfaatan\BentukPemanfaatan;
use App\Enums\Pemanfaatan\StatusPemanfaatan;
use App\Exports\PemanfaatanBmdExport;
use App\Http\Controllers\Controller;
use App\Models\Opd;
use App\Models\Pemanfaatan\PemanfaatanBmd;
use App\Models\Setting;
use App\Services\Pemanfaatan\PemanfaatanService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Maatwebsite\Excel\Facades\Excel;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PemanfaatanLaporanController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly PemanfaatanService $service
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
        ];
    }

    /**
     * Pusat Laporan Pemanfaatan BMD (2-kolom .report-shell mengikuti SIPAT).
     */
    public function index(Request $request): View
    {
        $query = $this->service->buildQuery($request);
        $items = (clone $query)->paginate(25)->withQueryString();

        $summary = [
            'total' => (clone $query)->count(),
            'aktif' => (clone $query)->where('status', StatusPemanfaatan::AKTIF)->count(),
            'nilai_kontrak' => (float) (clone $query)->sum('nilai_sewa_atau_kontribusi'),
            'total_terbayar' => (float) (clone $query)->get()->sum('total_terbayar'),
        ];

        $opds = Opd::orderBy('nama')->get();
        $bentukList = BentukPemanfaatan::cases();
        $statusList = StatusPemanfaatan::cases();

        return view('pemanfaatan.laporan.index', compact(
            'items',
            'summary',
            'opds',
            'bentukList',
            'statusList'
        ));
    }

    public function exportXlsx(Request $request): BinaryFileResponse
    {
        $items = $this->service->buildQuery($request)->get();
        $filename = 'Laporan_Pemanfaatan_BMD_' . now()->format('Ymd_His') . '.xlsx';

        return Excel::download(new PemanfaatanBmdExport($items), $filename);
    }

    public function downloadPdf(Request $request): Response
    {
        $items = $this->service->buildQuery($request)->get();
        $selectedOpd = $request->filled('opd_id') ? Opd::find($request->integer('opd_id')) : null;

        $kop = $this->resolveKop($selectedOpd);
        $totalNilai = (float) $items->sum('nilai_sewa_atau_kontribusi');
        $totalTerbayar = (float) $items->sum('total_terbayar');

        $html = view('pemanfaatan.laporan.pdf', compact(
            'items',
            'selectedOpd',
            'kop',
            'totalNilai',
            'totalTerbayar'
        ))->render();

        return $this->renderPdf($html, 'Laporan_Pemanfaatan_BMD_' . now()->format('Ymd_His') . '.pdf', 'A4-L');
    }

    /**
     * Cetak Draft BAST Penyerahan / Pengembalian Objek Pemanfaatan BMD (PDF).
     */
    public function printBast(Request $request, PemanfaatanBmd $pemanfaatan): Response
    {
        $this->service->checkOwnership($pemanfaatan, auth()->user());
        $pemanfaatan->load(['opd', 'subOpd', 'mitra', 'objek']);

        $jenis = $request->string('jenis', 'serah')->toString() === 'kembali' ? 'kembali' : 'serah';
        $kop = $this->resolveKop($pemanfaatan->opd);

        $html = view('pemanfaatan.laporan.bast_pdf', compact('pemanfaatan', 'jenis', 'kop'))->render();
        $filename = 'BAST_' . strtoupper($jenis) . '_' . $pemanfaatan->kode_pemanfaatan . '.pdf';

        return $this->renderPdf($html, $filename, 'A4');
    }

    private function resolveKop(?Opd $opd = null): array
    {
        return [
            'line1' => Setting::get('kop_baris_1', 'PEMERINTAH KABUPATEN DONGGALA'),
            'line2' => $opd ? strtoupper($opd->nama) : Setting::get('kop_baris_2', 'BADAN PENGELOLA KEUANGAN DAN ASET DAERAH'),
            'alamat' => Setting::get('kop_alamat', 'Jl. Jati No. 1, Gunung Bale, Banawa, Kabupaten Donggala'),
            'ttd_kiri_jabatan' => Setting::get('ttd_kiri_jabatan', 'Kepala Bidang Pengelolaan BMD'),
            'ttd_kiri_nama' => Setting::get('ttd_kiri_nama', '.......................................'),
            'ttd_kiri_nip' => Setting::get('ttd_kiri_nip', 'NIP. .................................'),
            'ttd_kanan_jabatan' => Setting::get('ttd_kanan_jabatan', 'Kepala BPKAD Kabupaten Donggala'),
            'ttd_kanan_nama' => Setting::get('ttd_kanan_nama', '.......................................'),
            'ttd_kanan_nip' => Setting::get('ttd_kanan_nip', 'NIP. .................................'),
        ];
    }

    private function renderPdf(string $html, string $filename, string $format = 'A4-L'): Response
    {
        if (!class_exists(\Mpdf\Mpdf::class)) {
            return response($html, 200, ['Content-Type' => 'text/html; charset=utf-8']);
        }

        $tempDir = storage_path('framework/cache/mpdf');
        if (!is_dir($tempDir)) {
            mkdir($tempDir, 0775, true);
        }

        $mpdf = new \Mpdf\Mpdf([
            'format' => $format,
            'margin_left' => 12,
            'margin_right' => 12,
            'margin_top' => 12,
            'margin_bottom' => 14,
            'tempDir' => $tempDir,
        ]);

        $mpdf->WriteHTML($html);
        $content = $mpdf->Output($filename, \Mpdf\Output\Destination::STRING_RETURN);

        return response($content, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="' . $filename . '"',
        ]);
    }
}
