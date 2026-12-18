<?php

namespace App\Http\Controllers\Elabel;

use App\Http\Controllers\Controller;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Elabel\ElabelLoan;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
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
        $item = ElabelBpkbDelete::find($id);
        if (!$item) {
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Data BPKB keluar tidak ditemukan.');
        }

        if ($item->isRestored()) {
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Data BPKB ini sudah pernah dikembalikan sebelumnya.');
        }

        $targetBoxId = ($item->box_id && ElabelBox::where('id', $item->box_id)->exists())
            ? $item->box_id
            : ElabelBox::orderBy('id', 'asc')->value('id');

        if (!$targetBoxId) {
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Box arsip tujuan tidak ditemukan. Buat minimal satu Box BPKB terlebih dahulu.');
        }

        $originalPdfPath = $item->pdf_path;
        $restoredPdfPath = $this->restoreBpkbPdfPath($originalPdfPath);
        $restoreNote = trim((string) $request->get('restore_note')) ?: null;

        DB::beginTransaction();
        try {
            $restoredBpkb = ElabelBpkb::create([
                'box_id'       => $targetBoxId,
                'year'         => $item->year,
                'vehicle_type' => $item->vehicle_type ?: 'R4',
                'plate_number' => $item->plate_number,
                'no_bpkb'      => $item->no_bpkb,
                'nibar'        => $item->nibar,
                'no_rangka'    => $item->no_rangka,
                'no_mesin'     => $item->no_mesin,
                'merek'        => $item->merek,
                'tipe'         => $item->tipe,
                'isi_silinder' => $item->isi_silinder,
                'warna'        => $item->warna,
                'pengguna'     => $item->pengguna,
                'status'       => 'Tersedia',
                'pdf_path'     => $restoredPdfPath,
                'sipat_opd_id' => $item->sipat_opd_id,
                'input_by'     => $item->input_by ?: (Auth::id() ?: 1),
            ]);

            $item->update([
                'restored_at'  => now(),
                'restored_by'  => Auth::id() ?: 1,
                'restore_note' => $restoreNote,
            ]);

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($restoredPdfPath && $originalPdfPath && $restoredPdfPath !== $originalPdfPath) {
                if (Storage::disk('local')->exists($restoredPdfPath)) {
                    Storage::disk('local')->move($restoredPdfPath, $originalPdfPath);
                }
                if (Storage::disk('public')->exists($restoredPdfPath)) {
                    Storage::disk('public')->move($restoredPdfPath, $originalPdfPath);
                }
            }
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Gagal mengembalikan data BPKB: ' . $e->getMessage());
        }

        ElabelActivityLog::create([
            'user_id'        => Auth::id() ?: 1,
            'action'         => 'restore',
            'module'         => 'BPKB Keluar',
            'description'    => 'Mengembalikan BPKB ' . ($item->plate_number ?? '-') . ' dari BPKB keluar ke katalog BPKB aktif.',
            'reference_type' => 'bpkb',
            'reference_id'   => $restoredBpkb->id,
            'ip_address'     => $request->ip(),
            'user_agent'     => $request->userAgent(),
            'new_data'       => json_encode($restoredBpkb->toArray()),
            'created_at'     => now(),
        ]);

        return redirect()->route('elabel.bpkb.index')->with('success', 'Data BPKB berhasil dikembalikan ke katalog aktif. Riwayat keluar tetap tersimpan untuk audit.');
    }

    private function restoreBpkbPdfPath(?string $currentPath): ?string
    {
        if (empty($currentPath) || str_starts_with($currentPath, 'elabel/bpkb/')) {
            return $currentPath;
        }

        $filename = basename($currentPath);
        $targetPath = 'elabel/bpkb/' . $filename;

        if (Storage::disk('local')->exists($currentPath) && !Storage::disk('local')->exists($targetPath)) {
            Storage::disk('local')->move($currentPath, $targetPath);
            return $targetPath;
        }

        if (Storage::disk('public')->exists($currentPath) && !Storage::disk('public')->exists($targetPath)) {
            Storage::disk('public')->move($currentPath, $targetPath);
            return $targetPath;
        }

        return $currentPath;
    }

    public function destroy(int $id): RedirectResponse
    {
        $item = ElabelBpkbDelete::find($id);
        if (!$item) {
            return redirect()->route('elabel.bpkb-deleted.index')->with('error', 'Data BPKB keluar tidak ditemukan.');
        }

        if ($item->pdf_path && !$item->isRestored()) {
            if (Storage::disk('local')->exists($item->pdf_path)) {
                Storage::disk('local')->delete($item->pdf_path);
            }
            if (Storage::disk('public')->exists($item->pdf_path)) {
                Storage::disk('public')->delete($item->pdf_path);
            }
        }

        if ($item->support_doc_path && !ElabelLoan::where('ba_pinjam_path', $item->support_doc_path)->exists()) {
            if (Storage::disk('local')->exists($item->support_doc_path)) {
                Storage::disk('local')->delete($item->support_doc_path);
            }
            if (Storage::disk('public')->exists($item->support_doc_path)) {
                Storage::disk('public')->delete($item->support_doc_path);
            }
        }

        $item->delete();

        ElabelActivityLog::create([
            'user_id'     => Auth::id() ?: 1,
            'action'      => 'delete',
            'module'      => 'BPKB Keluar',
            'description' => 'Menghapus permanen riwayat BPKB keluar ' . ($item->plate_number ?? '-') . '.',
            'created_at'  => now(),
        ]);

        return redirect()->route('elabel.bpkb-deleted.index')->with('success', 'Data BPKB keluar berhasil dihapus permanen.');
    }

    public function viewPdf(int $id)
    {
        $item = ElabelBpkbDelete::find($id);
        if (!$item || !$item->pdf_path) {
            return redirect()->back()->with('error', 'File PDF tidak ditemukan.');
        }



        $fullPath = null;
        if (Storage::disk('local')->exists($item->pdf_path)) {
            $fullPath = Storage::disk('local')->path($item->pdf_path);
        } elseif (Storage::disk('public')->exists($item->pdf_path)) {
            $fullPath = Storage::disk('public')->path($item->pdf_path);
        }

        if (!$fullPath) {
            return redirect()->back()->with('error', 'File PDF tidak ditemukan.');
        }

        return response()->file($fullPath, [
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



        $fullPath = null;
        if (Storage::disk('local')->exists($item->support_doc_path)) {
            $fullPath = Storage::disk('local')->path($item->support_doc_path);
        } elseif (Storage::disk('public')->exists($item->support_doc_path)) {
            $fullPath = Storage::disk('public')->path($item->support_doc_path);
        }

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
