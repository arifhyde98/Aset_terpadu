<?php

namespace App\Http\Controllers\Elabel;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\StoreElabelBpkbRequest;
use App\Http\Requests\Elabel\UpdateElabelBpkbRequest;
use App\Models\Elabel\ElabelActivityLog;
use App\Models\Elabel\ElabelBox;
use App\Models\Elabel\ElabelBoxYear;
use App\Models\Elabel\ElabelBpkb;
use App\Models\Elabel\ElabelBpkbDelete;
use App\Models\Elabel\ElabelBpkbOcrStaging;
use App\Models\Elabel\ElabelLoan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ElabelBpkbController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }

    public function index(Request $request, ?string $type = null): View
    {
        $vehicleType = $this->normalizeVehicleType($type ?: $request->get('type'));
        $vehicleLabel = $this->vehicleLabel($vehicleType);
        $query = trim((string) $request->get('q'));
        $pdfStatus = $request->get('pdf_status');
        $boxId = $request->get('box_id');
        $year = $request->get('year');
        $opdId = $request->get('opd_id');
        $status = $request->get('status');
        $nibarStatus = $request->get('nibar_status');
        $ocrStatus = $request->get('ocr_status');

        $baseBuilder = ElabelBpkb::where('status', '!=', 'Dihapus');

        if ($vehicleType !== null) {
            $baseBuilder->where(function ($q) use ($vehicleType) {
                $q->where('vehicle_type', $vehicleType)
                  ->orWhere('vehicle_type', strtolower($vehicleType))
                  ->orWhere('vehicle_type', $vehicleType === 'R4' ? 'mobil' : 'motor');
            });
        }

        // Global metrics for current category (R2, R4, or Semua)
        $totalBpkbCount = (clone $baseBuilder)->count();
        $totalBpkbWithFileCount = (clone $baseBuilder)->whereNotNull('pdf_path')->where('pdf_path', '!=', '')->count();
        $totalBpkbWithoutFileCount = max(0, $totalBpkbCount - $totalBpkbWithFileCount);
        $totalBpkbWithNibarCount = (clone $baseBuilder)->whereNotNull('nibar')->where('nibar', '!=', '')->count();
        $totalBpkbWithoutNibarCount = max(0, $totalBpkbCount - $totalBpkbWithNibarCount);
        $pendingOcrCount = (clone $baseBuilder)->whereHas('latestPendingOcr')->count();

        $builder = (clone $baseBuilder)->with(['box', 'inputUser', 'opdSipat', 'latestPendingOcr']);

        // Filter: OCR Staging Status
        if ($ocrStatus === 'pending') {
            $builder->whereHas('latestPendingOcr');
        }

        // Filter: PDF Status
        if ($pdfStatus === 'no_pdf') {
            $builder->where(function ($q) {
                $q->whereNull('pdf_path')->orWhere('pdf_path', '');
            });
        } elseif ($pdfStatus === 'has_pdf') {
            $builder->whereNotNull('pdf_path')->where('pdf_path', '!=', '');
        }

        // Filter: Box Fisik
        if (!empty($boxId)) {
            $builder->where('box_id', $boxId);
        }

        // Filter: Tahun
        if (!empty($year)) {
            $builder->where('year', $year);
        }

        // Filter: OPD
        if (!empty($opdId)) {
            $builder->where('sipat_opd_id', $opdId);
        }

        // Filter: Status Ketersediaan
        if (!empty($status)) {
            $builder->where('status', $status);
        }

        // Filter: NIBAR Status
        if ($nibarStatus === 'has_nibar') {
            $builder->whereNotNull('nibar')->where('nibar', '!=', '');
        } elseif ($nibarStatus === 'no_nibar') {
            $builder->where(function ($q) {
                $q->whereNull('nibar')->orWhere('nibar', '');
            });
        }

        if ($query !== '') {
            $builder->where(function ($q) use ($query) {
                $q->where('plate_number', 'LIKE', "%{$query}%")
                  ->orWhere('no_bpkb', 'LIKE', "%{$query}%")
                  ->orWhere('nibar', 'LIKE', "%{$query}%")
                  ->orWhere('no_rangka', 'LIKE', "%{$query}%")
                  ->orWhere('no_mesin', 'LIKE', "%{$query}%")
                  ->orWhere('merek', 'LIKE', "%{$query}%")
                  ->orWhere('tipe', 'LIKE', "%{$query}%")
                  ->orWhere('isi_silinder', 'LIKE', "%{$query}%")
                  ->orWhere('warna', 'LIKE', "%{$query}%")
                  ->orWhere('pengguna', 'LIKE', "%{$query}%")
                  ->orWhereHas('box', function ($bq) use ($query) {
                      $bq->where('box_code', 'LIKE', "%{$query}%");
                  });
            });
        }

        $perPage = $request->input('per_page', 15);
        $orderQuery = $builder->orderBy('year', 'desc')
            ->orderBy('plate_number', 'asc');

        if ($perPage === 'all') {
            $items = $orderQuery->paginate(1000)->withQueryString();
        } else {
            $perPageInt = in_array((int)$perPage, [10, 15, 25, 50, 100], true) ? (int)$perPage : 15;
            $items = $orderQuery->paginate($perPageInt)->withQueryString();
        }

        // Box options for vehicleType
        $boxesBuilder = ElabelBox::orderBy('box_code', 'asc');
        if ($vehicleType !== null) {
            $boxesBuilder->where(function ($q) use ($vehicleType) {
                $q->where('vehicle_type', $vehicleType)
                  ->orWhere('vehicle_type', strtolower($vehicleType))
                  ->orWhere('vehicle_type', $vehicleType === 'R4' ? 'mobil' : 'motor');
            });
        }
        $boxes = $boxesBuilder->get();

        // Available years
        $yearsBuilder = ElabelBoxYear::select('elabel_box_years.year')
            ->distinct()
            ->join('elabel_boxes', 'elabel_boxes.id', '=', 'elabel_box_years.box_id');

        if ($vehicleType !== null) {
            $yearsBuilder->where(function ($q) use ($vehicleType) {
                $q->where('elabel_boxes.vehicle_type', $vehicleType)
                  ->orWhere('elabel_boxes.vehicle_type', strtolower($vehicleType))
                  ->orWhere('elabel_boxes.vehicle_type', $vehicleType === 'R4' ? 'mobil' : 'motor');
            });
        }
        $boxYears = $yearsBuilder->pluck('year')->toArray();

        $bpkbYearsBuilder = ElabelBpkb::whereNotNull('year')->where('year', '>', 0);
        if ($vehicleType !== null) {
            $bpkbYearsBuilder->where(function ($q) use ($vehicleType) {
                $q->where('vehicle_type', $vehicleType)
                  ->orWhere('vehicle_type', strtolower($vehicleType))
                  ->orWhere('vehicle_type', $vehicleType === 'R4' ? 'mobil' : 'motor');
            });
        }
        $bpkbYears = $bpkbYearsBuilder->distinct()->pluck('year')->toArray();

        $years = array_values(array_unique(array_filter(array_merge($boxYears, $bpkbYears))));
        rsort($years);

        // OPD list
        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();

        return view('elabel.bpkb.index', [
            'items'                       => $items,
            'years'                       => $years,
            'boxes'                       => $boxes,
            'opds'                        => $opds,
            'vehicleType'                 => $vehicleType,
            'vehicleLabel'                => $vehicleLabel,
            'vehicleRoute'                => $vehicleType ? $this->routeSegment($vehicleType) : null,
            'activeMenu'                  => $vehicleType === 'R2' ? 'bpkb_motor' : ($vehicleType === 'R4' ? 'bpkb_mobil' : 'bpkb'),
            'searchQuery'                 => $query,
            'pdfStatus'                   => $pdfStatus,
            'selectedBoxId'               => $boxId,
            'selectedYear'                => $year,
            'selectedOpdId'               => $opdId,
            'selectedStatus'              => $status,
            'nibarStatus'                 => $nibarStatus,
            'perPage'                     => $perPage,
            'totalBpkbCount'              => $totalBpkbCount,
            'totalBpkbWithFileCount'      => $totalBpkbWithFileCount,
            'totalBpkbWithoutFileCount'   => $totalBpkbWithoutFileCount,
            'totalBpkbWithNibarCount'     => $totalBpkbWithNibarCount,
            'totalBpkbWithoutNibarCount'  => $totalBpkbWithoutNibarCount,
            'pendingOcrCount'             => $pendingOcrCount,
            'ocrStatus'                   => $ocrStatus,
        ]);
    }

    public function create(Request $request, ?string $type = null): View
    {
        $vehicleType = $this->normalizeVehicleType($type ?: $request->get('type'));
        $vehicleLabel = $this->vehicleLabel($vehicleType);
        $boxes = ElabelBox::orderBy('box_code', 'asc')->get();
        $years = $this->availableYears($vehicleType);
        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();

        return view('elabel.bpkb.create', [
            'boxes'        => $boxes,
            'years'        => $years,
            'opds'         => $opds,
            'vehicleType'  => $vehicleType,
            'vehicleLabel' => $vehicleLabel,
            'vehicleRoute' => $vehicleType ? $this->routeSegment($vehicleType) : null,
            'activeMenu'   => $vehicleType === 'R2' ? 'bpkb_motor' : ($vehicleType === 'R4' ? 'bpkb_mobil' : 'bpkb'),
        ]);
    }

    public function store(StoreElabelBpkbRequest $request): RedirectResponse
    {
        $year = (int) $request->get('year');
        $vehicleType = $this->normalizeVehicleType((string) $request->get('vehicle_type')) ?: 'R4';
        $identity = $this->normalizeBpkbIdentity([
            'plate_number' => (string) $request->get('plate_number'),
            'no_bpkb'      => (string) $request->get('no_bpkb'),
            'nibar'        => (string) $request->get('nibar'),
            'no_rangka'    => (string) $request->get('no_rangka'),
            'no_mesin'     => (string) $request->get('no_mesin'),
        ]);

        $duplicate = $this->findDuplicateBpkb($identity, $year);
        if ($duplicate !== null) {
            return redirect()->back()->withInput()->with('error', $this->duplicateBpkbMessage($duplicate));
        }

        if (!$this->isYearAvailable($year, $vehicleType)) {
            return redirect()->back()->withInput()->with('error', 'Tahun dokumen belum tersedia di data box.');
        }

        $boxId = $this->resolveBoxForYear($year, $vehicleType);
        if (!$boxId) {
            return redirect()->back()->withInput()->with('error', 'Box untuk tahun tersebut belum tersedia.');
        }

        $pdfPath = null;
        if ($request->hasFile('pdf') && $request->file('pdf')->isValid()) {
            $box = ElabelBox::find($boxId);
            $pdfPath = $this->storeBpkbPdf(
                $request->file('pdf'),
                $identity['plate_number'],
                $year,
                (string) ($box->box_code ?? '')
            );
        }

        $bpkb = ElabelBpkb::create([
            'box_id'       => $boxId,
            'year'         => $year,
            'vehicle_type' => $vehicleType,
            'plate_number' => $identity['plate_number'],
            'no_bpkb'      => $identity['no_bpkb'],
            'nibar'        => $identity['nibar'],
            'no_rangka'    => $identity['no_rangka'],
            'no_mesin'     => $identity['no_mesin'],
            'merek'        => $this->normalizeTextField((string) $request->get('merek')),
            'tipe'         => $this->normalizeTextField((string) $request->get('tipe')),
            'isi_silinder' => $this->normalizeTextField((string) $request->get('isi_silinder')),
            'warna'        => $this->normalizeTextField((string) $request->get('warna')),
            'pengguna'     => $this->normalizeTextField((string) $request->get('pengguna')),
            'status'       => 'Tersedia',
            'pdf_path'     => $pdfPath,
            'input_by'     => Auth::id() ?: 1,
            'sipat_opd_id' => $request->get('sipat_opd_id'),
        ]);

        $this->logActivity('create', 'BPKB', 'Menambahkan BPKB ' . $identity['plate_number'] . ' tahun ' . $year . '.', 'bpkb', $bpkb->id, null, $bpkb->toArray());

        $redirectRoute = $vehicleType === 'R2' ? route('elabel.bpkb.index', ['type' => 'r2']) : route('elabel.bpkb.index', ['type' => 'r4']);
        return redirect($redirectRoute)->with('success', 'Data BPKB berhasil ditambahkan.');
    }

    public function edit(int $id): View|RedirectResponse
    {
        $item = ElabelBpkb::with('box')->find($id);
        if (!$item || $item->status === 'Dihapus') {
            return redirect()->route('elabel.bpkb.index')->with('error', 'Data BPKB tidak ditemukan.');
        }

        $vehicleType = $this->normalizeVehicleType($item->vehicle_type);
        $opds = \App\Models\Opd::where('aktif', 1)->orderBy('nama', 'asc')->get();

        return view('elabel.bpkb.edit', [
            'item'         => $item,
            'years'        => $this->availableYears(null),
            'opds'         => $opds,
            'vehicleType'  => $vehicleType,
            'vehicleLabel' => $this->vehicleLabel($vehicleType),
            'vehicleRoute' => $vehicleType ? $this->routeSegment($vehicleType) : null,
            'activeMenu'   => $vehicleType === 'R2' ? 'bpkb_motor' : 'bpkb_mobil',
        ]);
    }

    public function show(int $id): View|RedirectResponse
    {
        $item = ElabelBpkb::with(['box', 'inputUser'])->find($id);
        if (!$item) {
            return redirect()->route('elabel.bpkb.index')->with('error', 'Data BPKB tidak ditemukan.');
        }

        return view('elabel.bpkb.show', [
            'item'       => $item,
            'activeMenu' => $this->normalizeVehicleType($item->vehicle_type) === 'R2' ? 'bpkb_motor' : 'bpkb_mobil',
        ]);
    }

    public function update(UpdateElabelBpkbRequest $request, int $id): RedirectResponse
    {
        $item = ElabelBpkb::find($id);
        if (!$item || $item->status === 'Dihapus') {
            return redirect()->route('elabel.bpkb.index')->with('error', 'Data BPKB tidak ditemukan.');
        }

        $year = (int) $request->get('year');
        $vehicleType = $this->normalizeVehicleType((string) $request->get('vehicle_type')) ?: 'R4';
        $identity = $this->normalizeBpkbIdentity([
            'plate_number' => (string) $request->get('plate_number'),
            'no_bpkb'      => (string) $request->get('no_bpkb'),
            'nibar'        => (string) $request->get('nibar'),
            'no_rangka'    => (string) $request->get('no_rangka'),
            'no_mesin'     => (string) $request->get('no_mesin'),
        ]);

        $duplicate = $this->findDuplicateBpkb($identity, $year, $id);
        if ($duplicate !== null) {
            return redirect()->back()->withInput()->with('error', $this->duplicateBpkbMessage($duplicate));
        }

        if (!$this->isYearAvailable($year, $vehicleType)) {
            return redirect()->back()->withInput()->with('error', 'Tahun dokumen belum tersedia di data box.');
        }

        $boxId = $this->resolveBoxForYear($year, $vehicleType, $id);
        if (!$boxId) {
            return redirect()->back()->withInput()->with('error', 'Box untuk tahun tersebut belum tersedia.');
        }

        $pdfPath = $item->pdf_path;
        if ($request->boolean('delete_pdf')) {
            if ($pdfPath) {
                if (Storage::disk('local')->exists($pdfPath)) {
                    Storage::disk('local')->delete($pdfPath);
                }
                if (Storage::disk('public')->exists($pdfPath)) {
                    Storage::disk('public')->delete($pdfPath);
                }
                $pdfPath = null;
            }
        } elseif ($request->hasFile('pdf') && $request->file('pdf')->isValid()) {
            $box = ElabelBox::find($boxId);
            $newPdfPath = $this->storeBpkbPdf(
                $request->file('pdf'),
                $identity['plate_number'],
                $year,
                (string) ($box->box_code ?? '')
            );

            if ($pdfPath && $pdfPath !== $newPdfPath) {
                if (Storage::disk('local')->exists($pdfPath)) {
                    Storage::disk('local')->delete($pdfPath);
                }
                if (Storage::disk('public')->exists($pdfPath)) {
                    Storage::disk('public')->delete($pdfPath);
                }
            }
            $pdfPath = $newPdfPath;
        }

        $oldBpkb = $item->toArray();
        $item->update([
            'box_id'       => $boxId,
            'year'         => $year,
            'vehicle_type' => $vehicleType,
            'plate_number' => $identity['plate_number'],
            'no_bpkb'      => $identity['no_bpkb'],
            'nibar'        => $identity['nibar'],
            'no_rangka'    => $identity['no_rangka'],
            'no_mesin'     => $identity['no_mesin'],
            'merek'        => $this->normalizeTextField((string) $request->get('merek')),
            'tipe'         => $this->normalizeTextField((string) $request->get('tipe')),
            'isi_silinder' => $this->normalizeTextField((string) $request->get('isi_silinder')),
            'warna'        => $this->normalizeTextField((string) $request->get('warna')),
            'pengguna'     => $this->normalizeTextField((string) $request->get('pengguna')),
            'pdf_path'     => $pdfPath,
            'sipat_opd_id' => $request->get('sipat_opd_id'),
        ]);

        $this->logActivity('update', 'BPKB', 'Mengubah BPKB ' . $identity['plate_number'] . ' tahun ' . $year . '.', 'bpkb', $id, $oldBpkb, $item->fresh()->toArray());

        $redirectRoute = $vehicleType === 'R2' ? route('elabel.bpkb.index', ['type' => 'r2']) : route('elabel.bpkb.index', ['type' => 'r4']);
        return redirect($redirectRoute)->with('success', 'Data BPKB berhasil diperbarui.');
    }

    public function viewPdf(int $id)
    {
        $item = ElabelBpkb::find($id);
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
            return redirect()->back()->with('error', 'File PDF tidak tersedia di storage.');
        }

        return response()->file($fullPath, [
            'Content-Type'        => 'application/pdf',
            'Content-Disposition' => 'inline; filename="bpkb-' . $id . '.pdf"',
            'Cache-Control'       => 'no-store, no-cache, must-revalidate, max-age=0',
            'Pragma'              => 'no-cache',
            'Expires'             => '0',
        ]);
    }

    /**
     * Menghapus file scan fisik BPKB (misal jika salah upload file).
     */
    public function deletePdf(Request $request, int $id): JsonResponse|RedirectResponse
    {
        $item = ElabelBpkb::find($id);
        if (!$item || $item->status === 'Dihapus') {
            if ($request->wantsJson() || $request->ajax()) {
                return response()->json(['success' => false, 'message' => 'Data BPKB tidak ditemukan.'], 404);
            }
            return redirect()->back()->with('error', 'Data BPKB tidak ditemukan.');
        }

        $oldPdf = $item->pdf_path;
        if ($oldPdf) {
            if (Storage::disk('local')->exists($oldPdf)) {
                Storage::disk('local')->delete($oldPdf);
            }
            if (Storage::disk('public')->exists($oldPdf)) {
                Storage::disk('public')->delete($oldPdf);
            }
            $item->pdf_path = null;
            $item->save();

            // Batalkan juga OCR staging yang pending jika ada
            if (Schema::hasTable('elabel_bpkb_ocr_staging')) {
                ElabelBpkbOcrStaging::where('bpkb_id', $id)
                    ->where('status', 'pending')
                    ->update(['status' => 'rejected']);
            }

            $this->logActivity(
                'update',
                'BPKB',
                'Menghapus file scan BPKB ' . $item->plate_number . ' (salah upload berkas fisik).',
                'bpkb',
                $item->id,
                ['pdf_path' => $oldPdf],
                ['pdf_path' => null]
            );
        }

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Berkas scan BPKB ' . $item->plate_number . ' berhasil dihapus dari sistem.'
            ]);
        }

        return redirect()->back()->with('success', 'Berkas scan BPKB ' . $item->plate_number . ' berhasil dihapus.');
    }

    public function delete(Request $request, int $id): RedirectResponse
    {
        $item = ElabelBpkb::find($id);
        if (!$item || $item->status === 'Dihapus') {
            return redirect()->route('elabel.bpkb.index')->with('error', 'Data BPKB tidak ditemukan.');
        }

        if ($item->status === 'Dipinjam') {
            return redirect()->back()->with('error', 'BPKB sedang berstatus Dipinjam fisik. Proses pengembalian di menu Request Scan & Pinjam terlebih dahulu.');
        }

        if (ElabelLoan::where('bpkb_id', $id)->exists()) {
            return redirect()->back()->with('error', 'BPKB ini memiliki riwayat permintaan scan/peminjaman sehingga tidak dapat dipindahkan ke BPKB Keluar karena terikat relasi data.');
        }

        $deletePassword = (string) $request->get('delete_password');
        if ($deletePassword === '' || !Hash::check($deletePassword, Auth::user()->password)) {
            return redirect()->back()->with('error', 'Password login tidak valid. Data BPKB tidak dihapus.');
        }

        $reason = (string) $request->get('reason');
        $detail = (string) $request->get('reason_detail');

        if (strtolower(trim($reason)) === 'di pinjam' || strtolower(trim($reason)) === 'dipinjam') {
            return redirect()->back()->with('error', 'Untuk peminjaman fisik BPKB, silakan gunakan menu Request Scan & Pinjam agar status dan pengembalian tercatat.');
        }

        $allowed = ['Penjualan', 'Dihibahkan', 'Kendaraan hilang', 'Kendaraan tidak ditemukan', 'Lainnya'];

        if (!in_array($reason, $allowed, true)) {
            return redirect()->back()->with('error', 'Alasan penghapusan tidak valid.');
        }

        if ($reason === 'Lainnya' && $detail === '') {
            return redirect()->back()->with('error', 'Keterangan tambahan wajib diisi.');
        }

        $request->validate([
            'support_doc' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ]);

        $supportPath = null;
        if ($request->hasFile('support_doc') && $request->file('support_doc')->isValid()) {
            $supportPath = $request->file('support_doc')->store('elabel/bpkb_delete', 'local');
        }

        $originalPdfPath = $item->pdf_path;
        $pdfPath = $this->moveBpkbPdfToDeletedFolder($originalPdfPath, $reason);
        $box = ElabelBox::find($item->box_id);
        $oldBpkb = $item->toArray();

        DB::beginTransaction();
        try {
            ElabelBpkbDelete::create([
                'bpkb_id'          => $id,
                'box_id'           => $item->box_id,
                'box_code'         => $box->box_code ?? null,
                'year'             => $item->year,
                'vehicle_type'     => $item->vehicle_type,
                'plate_number'     => $item->plate_number,
                'no_bpkb'          => $item->no_bpkb,
                'nibar'            => $item->nibar,
                'no_rangka'        => $item->no_rangka,
                'no_mesin'         => $item->no_mesin,
                'merek'            => $item->merek,
                'tipe'             => $item->tipe,
                'isi_silinder'     => $item->isi_silinder,
                'warna'            => $item->warna,
                'pengguna'         => $item->pengguna,
                'status'           => $item->status,
                'pdf_path'         => $pdfPath,
                'sipat_opd_id'     => $item->sipat_opd_id,
                'input_by'         => $item->input_by,
                'deleted_by'       => Auth::id() ?: 1,
                'deleted_at'       => now(),
                'reason'           => $reason,
                'reason_detail'    => $detail ?: null,
                'support_doc_path' => $supportPath,
            ]);

            $item->delete();
            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            if ($supportPath && Storage::disk('local')->exists($supportPath)) {
                Storage::disk('local')->delete($supportPath);
            }
            if ($pdfPath && $originalPdfPath && $pdfPath !== $originalPdfPath) {
                if (Storage::disk('local')->exists($pdfPath)) {
                    Storage::disk('local')->move($pdfPath, $originalPdfPath);
                }
                if (Storage::disk('public')->exists($pdfPath)) {
                    Storage::disk('public')->move($pdfPath, $originalPdfPath);
                }
            }
            return redirect()->back()->with('error', 'Gagal memindahkan BPKB ke BPKB keluar: ' . $e->getMessage());
        }

        $this->logActivity('delete', 'BPKB', 'Memindahkan BPKB ' . ($item->plate_number ?? '-') . ' ke BPKB keluar. Alasan: ' . $reason . '.', 'bpkb', $id, $oldBpkb, null);

        return redirect()->route('elabel.bpkb-deleted.index')->with('success', 'Data BPKB berhasil dipindahkan ke BPKB keluar.');
    }

    public function export(Request $request): StreamedResponse
    {
        $type = (string) $request->get('type');
        $vehicleType = $this->normalizeVehicleType($type !== '' ? $type : null);
        $query = trim((string) $request->get('q'));
        $pdfStatus = $request->get('pdf_status');
        $boxId = $request->get('box_id');
        $year = $request->get('year');
        $opdId = $request->get('opd_id');
        $status = $request->get('status');
        $nibarStatus = $request->get('nibar_status');

        $builder = ElabelBpkb::with(['box', 'opdSipat'])->where('status', '!=', 'Dihapus');
        if ($vehicleType !== null) {
            $builder->where(function ($q) use ($vehicleType) {
                $q->where('vehicle_type', $vehicleType)
                  ->orWhere('vehicle_type', strtolower($vehicleType))
                  ->orWhere('vehicle_type', $vehicleType === 'R4' ? 'mobil' : 'motor');
            });
        }

        // Filter: PDF Status
        if ($pdfStatus === 'no_pdf') {
            $builder->where(function ($q) {
                $q->whereNull('pdf_path')->orWhere('pdf_path', '');
            });
        } elseif ($pdfStatus === 'has_pdf') {
            $builder->whereNotNull('pdf_path')->where('pdf_path', '!=', '');
        }

        // Filter: Box Fisik
        if (!empty($boxId)) {
            $builder->where('box_id', $boxId);
        }

        // Filter: Tahun
        if (!empty($year)) {
            $builder->where('year', $year);
        }

        // Filter: OPD
        if (!empty($opdId)) {
            $builder->where('sipat_opd_id', $opdId);
        }

        // Filter: Status Ketersediaan
        if (!empty($status)) {
            $builder->where('status', $status);
        }

        // Filter: NIBAR Status
        if ($nibarStatus === 'has_nibar') {
            $builder->whereNotNull('nibar')->where('nibar', '!=', '');
        } elseif ($nibarStatus === 'no_nibar') {
            $builder->where(function ($q) {
                $q->whereNull('nibar')->orWhere('nibar', '');
            });
        }

        if ($query !== '') {
            $builder->where(function ($q) use ($query) {
                $q->where('plate_number', 'LIKE', "%{$query}%")
                  ->orWhere('no_bpkb', 'LIKE', "%{$query}%")
                  ->orWhere('nibar', 'LIKE', "%{$query}%")
                  ->orWhere('no_rangka', 'LIKE', "%{$query}%")
                  ->orWhere('no_mesin', 'LIKE', "%{$query}%")
                  ->orWhere('merek', 'LIKE', "%{$query}%")
                  ->orWhere('tipe', 'LIKE', "%{$query}%")
                  ->orWhere('isi_silinder', 'LIKE', "%{$query}%")
                  ->orWhere('warna', 'LIKE', "%{$query}%")
                  ->orWhere('pengguna', 'LIKE', "%{$query}%")
                  ->orWhereHas('box', function ($bq) use ($query) {
                      $bq->where('box_code', 'LIKE', "%{$query}%");
                  });
            });
        }

        $items = $builder->orderBy('year', 'desc')->orderBy('plate_number', 'asc')->get();

        $label = $vehicleType ? strtolower($vehicleType) : 'semua';
        if ($pdfStatus === 'no_pdf') {
            $label .= '-belum-ada-pdf';
        } elseif ($pdfStatus === 'has_pdf') {
            $label .= '-ada-pdf';
        }
        $filename = 'bpkb-' . $label . '-' . date('Ymd') . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Data BPKB');
        $lastColumn = 'Q';
        $headerRow = 3;

        $sheet->mergeCells('A1:' . $lastColumn . '1');
        $sheetTitle = 'DATA BPKB ' . strtoupper($vehicleType ?? 'SEMUA');
        if ($pdfStatus === 'no_pdf') {
            $sheetTitle .= ' (BELUM ADA SCAN PDF)';
        } elseif ($pdfStatus === 'has_pdf') {
            $sheetTitle .= ' (SUDAH ADA SCAN PDF)';
        }
        $sheet->setCellValue('A1', $sheetTitle);
        $sheet->getStyle('A1')->applyFromArray([
            'font' => ['bold' => true, 'size' => 14, 'color' => ['argb' => 'FFFFFFFF']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'color' => ['argb' => 'FF1D4ED8']],
        ]);
        $sheet->getRowDimension(1)->setRowHeight(28);

        $sheet->fromArray([
            ['No', 'No. Polisi', 'No. BPKB', 'Nibar', 'No. Rangka', 'No. Mesin', 'Merek', 'Tipe', 'Isi Silinder', 'Warna', 'Pemegang / Pengguna', 'OPD / Dinas', 'Tahun', 'Jenis', 'Box', 'Status', 'Scan PDF'],
        ], null, 'A' . $headerRow);

        $rowIndex = $headerRow + 1;
        $i = 1;
        foreach ($items as $row) {
            $hasPdf = !empty($row->pdf_path);
            $sheet->fromArray([[
                $i++,
                $row->plate_number ?? '',
                $row->no_bpkb ?? '',
                $row->nibar ?? '',
                $row->no_rangka ?? '',
                $row->no_mesin ?? '',
                $row->merek ?? '',
                $row->tipe ?? '',
                $row->isi_silinder ?? '',
                $row->warna ?? '',
                $row->pengguna ?? '',
                $row->opdSipat ? $row->opdSipat->nama : ($row->pengguna ?? ''),
                $row->year ?? '',
                $row->vehicle_type ?? '',
                $row->box->box_code ?? '',
                $row->status ?? '',
                $hasPdf ? 'Ada PDF' : 'Belum Ada PDF',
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

    public function downloadImportTemplate(Request $request): StreamedResponse
    {
        $type = (string) $request->get('type');
        $vehicleType = $this->normalizeVehicleType($type !== '' ? $type : null);
        $label = $vehicleType ? strtolower($vehicleType) : 'semua';
        $filename = 'format-import-bpkb-' . $label . '.xlsx';

        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Import BPKB');
        $sheet->fromArray([
            ['No', 'No. Polisi', 'No. BPKB', 'Nibar', 'No. Rangka', 'No. Mesin', 'Merek', 'Tipe', 'Isi Silinder', 'Warna', 'Pengguna', 'Tahun', 'Jenis'],
            [1, 'DN 1234 AB', 'BPKB001', 'NIBAR001', 'RANGKA001', 'MESIN001', 'Toyota', 'Avanza', '1500 CC', 'Hitam', 'Sekretariat', '2024', $vehicleType ?? 'R4'],
        ], null, 'A1');

        foreach (range('A', 'M') as $column) {
            $sheet->getColumnDimension($column)->setAutoSize(true);
        }

        $writer = new Xlsx($spreadsheet);
        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'no-store, no-cache, must-revalidate',
        ]);
    }

    private function resolveBoxForYear(int $year, ?string $vehicleType, ?int $excludeBpkbId = null): ?int
    {
        if ($year <= 0) return null;

        $boxYears = ElabelBoxYear::select('elabel_box_years.box_id', 'elabel_boxes.box_code', 'elabel_boxes.location')
            ->join('elabel_boxes', 'elabel_boxes.id', '=', 'elabel_box_years.box_id')
            ->where('elabel_box_years.year', $year)
            ->when($vehicleType !== null, function ($q) use ($vehicleType) {
                $q->where('elabel_boxes.vehicle_type', $vehicleType);
            })
            ->orderBy('elabel_box_years.box_id', 'asc')
            ->get();

        if ($boxYears->isEmpty()) {
            $typeLabel = $vehicleType ?: 'R4';
            $newCode = "BOX-{$year}-{$typeLabel}";
            
            $counter = 1;
            $checkCode = $newCode;
            while (ElabelBox::where('box_code', $checkCode)->exists()) {
                $checkCode = $newCode . '-' . $counter;
                $counter++;
            }

            $newBox = ElabelBox::create([
                'box_code'     => $checkCode,
                'location'     => 'Lemari Arsip Utama',
                'vehicle_type' => $typeLabel,
                'created_by'   => Auth::id() ?: 1,
            ]);

            ElabelBoxYear::create([
                'box_id' => $newBox->id,
                'year'   => $year,
            ]);

            return (int) $newBox->id;
        }

        foreach ($boxYears as $row) {
            $countQuery = ElabelBpkb::where('box_id', $row->box_id)->where('status', '!=', 'Dihapus');
            if ($excludeBpkbId !== null) {
                $countQuery->where('id', '!=', $excludeBpkbId);
            }
            if ($countQuery->count() < 55) {
                return (int) $row->box_id;
            }
        }

        // All boxes full, create new box
        $baseCode = (string) $boxYears[0]->box_code;
        $location = $boxYears[0]->location ?? null;
        $newCode = $this->nextBoxCodeSuffix($baseCode);

        $newBox = ElabelBox::create([
            'box_code'     => $newCode,
            'location'     => $location,
            'vehicle_type' => $vehicleType ?? 'R4',
            'created_by'   => Auth::id() ?: 1,
        ]);

        ElabelBoxYear::create([
            'box_id' => $newBox->id,
            'year'   => $year,
        ]);

        return (int) $newBox->id;
    }

    private function nextBoxCodeSuffix(string $baseCode): string
    {
        $existing = ElabelBox::select('box_code')
            ->where('box_code', 'LIKE', $baseCode . '%')
            ->orderBy('box_code', 'asc')
            ->get();

        $max = 1;
        foreach ($existing as $row) {
            $code = (string) $row->box_code;
            if (preg_match('/^' . preg_quote($baseCode, '/') . ' \((\d+)\)$/', $code, $m)) {
                $max = max($max, (int) $m[1]);
            }
        }
        return $baseCode . ' (' . ($max + 1) . ')';
    }

    private function moveBpkbPdfToDeletedFolder(?string $currentPath, string $reason): ?string
    {
        if (empty($currentPath)) return null;

        $folders = [
            'Di pinjam'                 => 'bpkb_dipinjam',
            'Penjualan'                 => 'bpkb_penjualan',
            'Dihibahkan'                => 'bpkb_dihibahkan',
            'Kendaraan hilang'          => 'bpkb_kendaraan_hilang',
            'Kendaraan tidak ditemukan' => 'bpkb_kendaraan_tidak_ditemukan',
            'Lainnya'                   => 'bpkb_lainnya',
        ];

        $targetFolder = $folders[$reason] ?? 'bpkb_lainnya';
        $filename = basename($currentPath);
        $newPath = 'elabel/' . $targetFolder . '/' . $filename;

        $moved = false;
        if (Storage::disk('local')->exists($currentPath)) {
            Storage::disk('local')->move($currentPath, $newPath);
            $moved = true;
        }
        if (Storage::disk('public')->exists($currentPath)) {
            Storage::disk('public')->move($currentPath, $newPath);
            $moved = true;
        }

        if ($moved) {
            return $newPath;
        }

        return $currentPath;
    }

    private function storeBpkbPdf($file, string $plateNumber, int $year, string $boxCode): string
    {
        // 1. Always save a local copy as local backup
        $extension = strtolower($file->getClientOriginalExtension()) ?: 'pdf';
        $baseName = $this->filenameToken($plateNumber) . '_' . $year . '_' . strtoupper($this->filenameToken($boxCode));
        $newName = $baseName . '.' . $extension;

        $path = 'elabel/bpkb/' . $newName;
        $counter = 2;
        while (Storage::disk('local')->exists($path) || Storage::disk('public')->exists($path)) {
            $path = 'elabel/bpkb/' . $baseName . '_' . $counter . '.' . $extension;
            $counter++;
        }

        $file->storeAs('elabel/bpkb', basename($path), 'local');



        return $path;
    }

    private function filenameToken(string $value): string
    {
        $value = strtolower(trim($value));
        return preg_replace('/[^a-z0-9]+/', '', $value) ?: '';
    }

    private function normalizeVehicleType(?string $type): ?string
    {
        if ($type === null) return null;
        $type = strtolower(trim($type));
        if (in_array($type, ['motor', 'r2'], true)) return 'R2';
        if (in_array($type, ['mobil', 'r4'], true)) return 'R4';
        return strtoupper($type);
    }

    private function vehicleLabel(?string $type): string
    {
        return match($type) {
            'R2' => 'R2 (Motor)',
            'R4' => 'R4 (Mobil)',
            default => 'Semua Kendaraan',
        };
    }

    private function routeSegment(?string $type): string
    {
        return $type === 'R2' ? 'r2' : 'r4';
    }

    private function availableYears(?string $vehicleType): array
    {
        $existingYears = ElabelBoxYear::select('elabel_box_years.year')
            ->distinct()
            ->join('elabel_boxes', 'elabel_boxes.id', '=', 'elabel_box_years.box_id')
            ->when($vehicleType !== null, function ($q) use ($vehicleType) {
                $q->where('elabel_boxes.vehicle_type', $vehicleType);
            })
            ->pluck('year')
            ->toArray();

        $defaultRange = range((int) date('Y') + 1, 1990);
        $allYears = array_unique(array_merge($defaultRange, $existingYears));
        rsort($allYears);

        return $allYears;
    }

    private function isYearAvailable(int $year, ?string $vehicleType): bool
    {
        return $year >= 1900 && $year <= 2100;
    }

    private function normalizeBpkbIdentity(array $data): array
    {
        $norm = static fn($v) => ($v = strtoupper(trim((string)$v))) === '' || $v === '-' || $v === '0' ? null : $v;
        return [
            'plate_number' => strtoupper(trim((string) ($data['plate_number'] ?? ''))),
            'no_bpkb'      => $norm($data['no_bpkb'] ?? null),
            'nibar'        => $norm($data['nibar'] ?? null),
            'no_rangka'    => $norm($data['no_rangka'] ?? null),
            'no_mesin'     => $norm($data['no_mesin'] ?? null),
        ];
    }

    private function findDuplicateBpkb(array $identity, int $year, ?int $excludeId = null): ?array
    {
        $plateNumber = trim((string) ($identity['plate_number'] ?? ''));
        if ($plateNumber === '' || $year <= 0) return null;

        $query = ElabelBpkb::where('plate_number', $plateNumber)->where('year', $year);
        if ($excludeId !== null) {
            $query->where('id', '!=', $excludeId);
        }

        $duplicate = $query->first();
        if ($duplicate === null) return null;

        return [
            'field'  => 'plate_number',
            'value'  => $plateNumber,
            'year'   => $year,
            'record' => $duplicate->toArray(),
        ];
    }

    private function duplicateBpkbMessage(array $duplicate): string
    {
        $plate = (string) ($duplicate['record']['plate_number'] ?? '-');
        $year = (string) ($duplicate['record']['year'] ?? '-');
        return 'No. Polisi "' . $duplicate['value'] . '" tahun ' . $year . ' sudah terdaftar pada data BPKB.';
    }

    private function normalizeTextField(?string $value): ?string
    {
        $v = trim((string) $value);
        return $v === '' ? null : $v;
    }

    private function logActivity(string $action, string $module, string $description, ?string $refType = null, ?int $refId = null, ?array $oldData = null, ?array $newData = null): void
    {
        ElabelActivityLog::create([
            'user_id'        => Auth::id() ?: 1,
            'action'         => $action,
            'module'         => $module,
            'description'    => $description,
            'old_data'       => !is_null($oldData) ? json_encode($oldData) : null,
            'new_data'       => !is_null($newData) ? json_encode($newData) : null,
            'reference_type' => $refType,
            'reference_id'   => $refId,
            'ip_address'     => request()->ip(),
            'user_agent'     => request()->userAgent(),
            'created_at'     => now(),
        ]);
    }
}
