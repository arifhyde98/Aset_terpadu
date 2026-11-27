<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Opd;
use App\Services\Erandis\Vehicle3WayReconciliationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller Pengaturan Rekonsiliasi Kendaraan 3-Arah (e-BMD <-> Real Fisik <-> BPKB)
 * Menu: Pengaturan -> Rekon Kendaraan Terpadu
 */
class VehicleReconciliationSettingController extends Controller implements HasMiddleware
{
    protected Vehicle3WayReconciliationService $reconService;

    public function __construct(Vehicle3WayReconciliationService $reconService)
    {
        $this->reconService = $reconService;
    }

    /**
     * Hak akses: Hanya Admin dan Superadmin
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin,admin'),
        ];
    }

    /**
     * Tampilan utama halaman rekonsiliasi kendaraan 3-arah di menu Pengaturan.
     */
    public function index(Request $request): View
    {
        $filters = [
            'opd_id' => $request->query('opd_id'),
            'status' => $request->query('status', 'all'),
            'search' => $request->query('search', ''),
        ];

        $analysis = $this->reconService->analyze($filters);
        $opds = Opd::orderBy('nama', 'asc')->get();

        return view('settings.rekon_kendaraan.index', [
            'stats'         => $analysis['stats'],
            'results'       => $analysis['results'],
            'opds'          => $opds,
            'currentOpdId'  => $filters['opd_id'],
            'currentStatus' => $filters['status'],
            'currentSearch' => $filters['search'],
        ]);
    }

    /**
     * Menjalankan inisialisasi NIBAR untuk satu pasangan terpilih.
     */
    public function initialize(Request $request): JsonResponse
    {
        $request->validate([
            'nibar'      => 'required|string|max:100',
            'ebmd_id'    => 'nullable|integer',
            'vehicle_id' => 'nullable|integer',
            'bpkb_id'    => 'nullable|integer',
        ], [
            'nibar.required' => 'Nomor NIBAR target wajib diisi.',
        ]);

        try {
            $payload = [
                'nibar'      => $request->input('nibar'),
                'ebmd_id'    => $request->input('ebmd_id'),
                'vehicle_id' => $request->input('vehicle_id'),
                'bpkb_id'    => $request->input('bpkb_id'),
            ];

            $userId = auth()->id() ?? 1;
            $result = $this->reconService->initializeNibar($payload, $userId);

            return response()->json($result);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ], 422);
        }
    }

    /**
     * Menjalankan inisialisasi NIBAR secara massal (Batch Sync).
     */
    public function batchInitialize(Request $request): JsonResponse
    {
        $request->validate([
            'items'         => 'required|array|min:1',
            'items.*.nibar' => 'required|string|max:100',
        ], [
            'items.required' => 'Tidak ada item yang dipilih untuk inisialisasi.',
        ]);

        try {
            $userId = auth()->id() ?? 1;
            $result = $this->reconService->batchInitializeNibar($request->input('items'), $userId);

            return response()->json([
                'success' => true,
                'message' => "Proses batch selesai: {$result['success_count']} berhasil, {$result['failed_count']} gagal.",
                'data'    => $result,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Gagal memproses batch inisialisasi: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Export hasil analisis rekonsiliasi kendaraan 3-arah ke berkas CSV (Dukungan penuh Excel / UTF-8).
     */
    public function export(Request $request): StreamedResponse
    {
        $filters = [
            'opd_id' => $request->query('opd_id'),
            'status' => $request->query('status', 'all'),
            'search' => $request->query('search', ''),
        ];

        $analysis = $this->reconService->analyze($filters);
        $results = $analysis['results'];

        $filename = 'rekon_kendaraan_3arah_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($results) {
            $handle = fopen('php://output', 'w');

            // Write UTF-8 BOM agar Microsoft Excel membaca format karakter dan simbol dengan benar
            fprintf($handle, chr(0xEF) . chr(0xBB) . chr(0xBF));

            // Header Kolom
            fputcsv($handle, [
                'No',
                'Status Rekon',
                'Status NIBAR',
                'NIBAR Terinisialisasi/Usulan',
                'e-BMD: Plat',
                'e-BMD: Register/NIBAR',
                'e-BMD: No Rangka',
                'e-BMD: No Mesin',
                'e-BMD: Merk/Tipe',
                'e-BMD: OPD',
                'Fisik: Plat',
                'Fisik: Register/NIBAR',
                'Fisik: No Rangka',
                'Fisik: No Mesin',
                'Fisik: Merk/Tipe',
                'Fisik: Pemegang',
                'BPKB: No BPKB',
                'BPKB: Plat',
                'BPKB: NIBAR',
                'BPKB: No Rangka',
                'BPKB: No Mesin',
                'Catatan Rekon'
            ]);

            $no = 1;
            foreach ($results as $item) {
                $ebmd = $item['ebmd'];
                $veh = $item['vehicle'];
                $bpkb = $item['bpkb'];

                fputcsv($handle, [
                    $no++,
                    $item['status_label'],
                    $item['is_synced'] ? 'Sudah Terinisialisasi' : 'Belum Sinkron',
                    $item['suggested_nibar'],
                    $ebmd?->no_polisi ?? '-',
                    $ebmd?->nomor_register ?? '-',
                    $ebmd?->no_rangka ?? '-',
                    $ebmd?->no_mesin ?? '-',
                    trim(($ebmd?->merk ?? '') . ' ' . ($ebmd?->tipe ?? '')) ?: '-',
                    $ebmd?->opdRelation?->nama ?? $ebmd?->opd ?? '-',
                    $veh?->no_polisi ?? '-',
                    $veh?->nomor_register ?? '-',
                    $veh?->no_rangka ?? '-',
                    $veh?->no_mesin ?? '-',
                    trim(($veh?->merk ?? '') . ' ' . ($veh?->tipe ?? '')) ?: '-',
                    $veh?->pemegang ?? '-',
                    $bpkb?->no_bpkb ?? '-',
                    $bpkb?->plate_number ?? '-',
                    $bpkb?->nibar ?? '-',
                    $bpkb?->no_rangka ?? '-',
                    $bpkb?->no_mesin ?? '-',
                    $item['notes'],
                ]);
            }

            fclose($handle);
        }, $filename, [
            'Content-Type'        => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}
