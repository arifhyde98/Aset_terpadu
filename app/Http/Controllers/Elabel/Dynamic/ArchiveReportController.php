<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveReportExportService;
use App\Services\Elabel\Dynamic\ArchiveReportQuery;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Controller Laporan Terpadu Arsip Bidang (Paket A7.3 - Menu 25, 26, 27).
 */
class ArchiveReportController extends Controller
{
    public function __construct(
        private ArchiveReportQuery $queries,
        private ArchiveReportExportService $exports
    ) {}

    public function items(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['archive_type_id', 'tahun', 'medium', 'lifecycle', 'access_level']);
        $report = $this->queries->itemsReport($request->user(), $unit, $filters);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'totals' => $report['totals'],
                'by_type' => $report['by_type'],
                'by_year' => $report['by_year'],
                'printed_at_wita' => $report['printed_at_wita'],
                'data' => $report['rows']->map(static fn ($i): array => [
                    'id' => $i->id,
                    'register_no' => $i->register_no,
                    'nomor_dokumen' => $i->nomor_dokumen,
                    'nama_dokumen' => $i->nama_dokumen,
                    'tahun_dokumen' => $i->tahun_dokumen,
                    'medium' => $i->medium,
                    'access_level' => $i->access_level,
                    'lifecycle' => $i->lifecycle,
                    'archive_type' => $i->archiveType?->nama,
                    'box_nomor' => $i->box?->nomor_box,
                    'has_digital' => ! empty($i->file_scan_pdf),
                ])->values(),
            ]);
        }

        $types = ArchiveType::query()->where('unit_id', $unit->id)->orderBy('nama')->get(['id', 'kode', 'nama']);

        return view('elabel.dynamic.reports.items', [
            'unit' => $unit,
            'report' => $report,
            'filters' => $filters,
            'types' => $types,
        ]);
    }

    public function itemsExport(Request $request): StreamedResponse|BinaryFileResponse|Response
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['archive_type_id', 'tahun', 'medium', 'lifecycle', 'access_level']);
        $format = (string) $request->query('format', 'csv');
        $report = $this->queries->itemsReport($request->user(), $unit, $filters);

        return $this->exports->exportItems($unit, $request->user(), $report, $format);
    }

    public function storage(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['q', 'room_id', 'rack_id', 'archive_type_id', 'active']);
        $report = $this->queries->storageReport($request->user(), $unit, $filters);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'totals' => $report['totals'],
                'printed_at_wita' => $report['printed_at_wita'],
                'data' => $report['rows'],
            ]);
        }

        $rooms = ArchiveRoom::query()->where('unit_id', $unit->id)->orderBy('nama')->get(['id', 'kode', 'nama']);
        $racks = ArchiveRack::query()
            ->whereHas('room', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderBy('kode')
            ->get(['id', 'room_id', 'kode']);
        $types = ArchiveType::query()->where('unit_id', $unit->id)->orderBy('nama')->get(['id', 'kode', 'nama']);

        return view('elabel.dynamic.reports.storage', [
            'unit' => $unit,
            'report' => $report,
            'filters' => $filters,
            'rooms' => $rooms,
            'racks' => $racks,
            'types' => $types,
        ]);
    }

    public function storageExport(Request $request): StreamedResponse|BinaryFileResponse|Response
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['q', 'room_id', 'rack_id', 'archive_type_id', 'active']);
        $format = (string) $request->query('format', 'csv');
        $report = $this->queries->storageReport($request->user(), $unit, $filters);

        return $this->exports->exportStorage($unit, $request->user(), $report, $format);
    }

    public function loans(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['jenis_layanan', 'status_persetujuan', 'state', 'date_from', 'date_to']);
        $report = $this->queries->loansReport($request->user(), $unit, $filters);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'totals' => $report['totals'],
                'printed_at_wita' => $report['printed_at_wita'],
                'data' => $report['rows'],
            ]);
        }

        return view('elabel.dynamic.reports.loans', [
            'unit' => $unit,
            'report' => $report,
            'filters' => $filters,
        ]);
    }

    public function loansExport(Request $request): StreamedResponse|BinaryFileResponse|Response
    {
        $unit = $this->activeUnit($request);
        $filters = $request->only(['jenis_layanan', 'status_persetujuan', 'state', 'date_from', 'date_to']);
        $format = (string) $request->query('format', 'csv');
        $report = $this->queries->loansReport($request->user(), $unit, $filters);

        return $this->exports->exportLoans($unit, $request->user(), $report, $format);
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
