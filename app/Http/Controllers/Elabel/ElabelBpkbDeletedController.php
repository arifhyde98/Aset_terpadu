<?php

namespace App\Http\Controllers\Elabel;

use App\Services\Elabel\BpkbArchiveService;
use App\Services\Elabel\BpkbFileService;
use App\Http\Controllers\Controller;
use App\Models\Elabel\ElabelBpkbDelete;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElabelBpkbDeletedController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin', only: ['destroy']),
            new Middleware('role:superadmin,admin'),
        ];
    }

    public function index(Request $request): View
    {
        $query = trim((string) $request->get('q'));
        $reasonFilter = (string) $request->get('reason');
        $statusFilter = (string) $request->get('status', 'active');
        if (!in_array($statusFilter, ['active', 'restored', 'all'], true)) {
            $statusFilter = 'active';
        }

        $builder = ElabelBpkbDelete::with(['deleter', 'inputUser', 'restorer', 'opd']);

        if ($statusFilter === 'active') {
            $builder->whereNull('restored_at');
        } elseif ($statusFilter === 'restored') {
            $builder->whereNotNull('restored_at');
        }

        if ($reasonFilter !== '') {
            $builder->where('reason', $reasonFilter);
        }

        if ($query !== '') {
            $builder->where(function ($q) use ($query) {
                $q->where('plate_number', 'LIKE', "%{$query}%")
                  ->orWhere('no_bpkb', 'LIKE', "%{$query}%")
                  ->orWhere('nibar', 'LIKE', "%{$query}%")
                  ->orWhere('no_rangka', 'LIKE', "%{$query}%")
                  ->orWhere('no_mesin', 'LIKE', "%{$query}%")
                  ->orWhere('box_code', 'LIKE', "%{$query}%")
                  ->orWhere('reason', 'LIKE', "%{$query}%")
                  ->orWhere('reason_detail', 'LIKE', "%{$query}%");
            });
        }

        $items = $builder->orderBy('deleted_at', 'desc')->get();

        return view('elabel.bpkb_deleted.index', [
            'items'        => $items,
            'reasonFilter' => $reasonFilter,
            'statusFilter' => $statusFilter,
            'searchQuery'  => $query,
            'activeMenu'   => 'bpkb_deleted',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $item = ElabelBpkbDelete::with(['deleter', 'inputUser', 'restorer', 'opd'])->find($id);
        if (!$item) {
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Data BPKB keluar tidak ditemukan.');
        }

        return view('elabel.bpkb_deleted.show', [
            'item'       => $item,
            'activeMenu' => 'bpkb_deleted',
        ]);
    }

    public function restore(Request $request, int $id): RedirectResponse
    {
        $request->validate(['restore_note' => ['nullable', 'string', 'max:255']]);
        return $this->changeArchive(fn () => app(BpkbArchiveService::class)
            ->restore($id, trim((string) $request->input('restore_note')) ?: null), 'BPKB berhasil dipulihkan.');
    }

    public function destroy(int $id): RedirectResponse
    {
        return $this->changeArchive(fn () => app(BpkbArchiveService::class)->destroy($id), 'Arsip BPKB dihapus permanen.');
    }

    private function changeArchive(callable $action, string $message): RedirectResponse
    {
        try {
            $action();
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        } catch (\RuntimeException $e) {
            report($e);
            return back()->with('error', 'Perubahan dibatalkan. Periksa referensi BPKB dan berkas terkait.');
        }
        return redirect()->route('elabel.bpkb-deleted.index')->with('success', $message);
    }

    public function viewPdf(int $id)
    {
        $item = ElabelBpkbDelete::find($id);
        if (!$item || !$item->pdf_path) {
            return redirect()->back()->with('error', 'File PDF tidak ditemukan.');
        }

        $fullPath = app(BpkbFileService::class)->resolvePdf($item->pdf_path);

        if (!$fullPath) {
            return redirect()->back()->with('error', 'File PDF tidak ditemukan.');
        }

        return response()->file($fullPath, [
            'Cache-Control' => 'private, no-store',
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bpkb-keluar-' . $id . '.pdf"',
        ]);
    }

    public function viewSupportDoc(int $id)
    {
        $item = ElabelBpkbDelete::find($id);
        if (!$item || !$item->support_doc_path) {
            return redirect()->back()->with('error', 'Dokumen pendukung tidak ditemukan.');
        }

        $fullPath = app(BpkbFileService::class)->resolveSupportDocument($item->support_doc_path);

        if (!$fullPath) {
            return redirect()->back()->with('error', 'Dokumen pendukung tidak ditemukan.');
        }

        $ext = strtolower(pathinfo($item->support_doc_path, PATHINFO_EXTENSION));
        $mime = match($ext) {
            'pdf' => 'application/pdf',
            'png' => 'image/png',
            'jpg', 'jpeg' => 'image/jpeg',
            default => 'application/octet-stream',
        };

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="dokumen-pendukung-' . $id . '.' . $ext . '"',
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $statusFilter = (string) $request->get('status', 'active');
        $builder = ElabelBpkbDelete::with(['deleter', 'restorer', 'opd'])->orderBy('deleted_at', 'desc');
        if ($statusFilter === 'active') {
            $builder->whereNull('restored_at');
        } elseif ($statusFilter === 'restored') {
            $builder->whereNotNull('restored_at');
        }
        $items = $builder->get();
        $filename = 'bpkb-keluar-' . date('Ymd') . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('BPKB Keluar');

        $sheet->fromArray([
            ['No', 'No. Polisi', 'No. BPKB', 'Nibar', 'No. Rangka', 'No. Mesin', 'Merek', 'Tipe', 'Tahun', 'OPD', 'Box Asli', 'Alasan Keluar', 'Detail Alasan', 'Dihapus Oleh', 'Tanggal Keluar', 'Status Arsip', 'Tanggal Restore'],
        ], null, 'A1');

        $rowIndex = 2;
        $i = 1;
        foreach ($items as $row) {
            $sheet->fromArray([[
                $i++,
                $row->plate_number ?? '',
                $row->no_bpkb ?? '',
                $row->nibar ?? '',
                $row->no_rangka ?? '',
                $row->no_mesin ?? '',
                $row->merek ?? '',
                $row->tipe ?? '',
                $row->year ?? '',
                $row->opd->nama ?? '-',
                $row->box_code ?? '',
                $row->reason ?? '',
                $row->reason_detail ?? '',
                $row->deleter->name ?? '-',
                $row->deleted_at ? $row->deleted_at->format('Y-m-d H:i') : '',
                $row->isRestored() ? 'Sudah Dikembalikan' : 'Keluar',
                $row->restored_at ? $row->restored_at->format('Y-m-d H:i') : '',
            ]], null, 'A' . $rowIndex);
            $rowIndex++;
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }
}
