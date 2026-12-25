<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\CloseArchiveInventoryRequest;
use App\Http\Requests\Elabel\Dynamic\RecordInventoryLineRequest;
use App\Http\Requests\Elabel\Dynamic\RecordUnexpectedFoundRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveInventoryRequest;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveInventoryLine;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveInventoryQuery;
use App\Services\Elabel\Dynamic\ArchiveInventoryService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Controller Stock Opname Arsip Bidang (Paket A6.3).
 *
 * Terintegrasi sebagai tab Stock Opname pada Menu 11 Manajemen Box
 * di balik sakelar independen archive.feature:inventory dan archive.schema:inventory.
 */
class ArchiveInventoryController extends Controller
{
    public function __construct(
        private ArchiveInventoryQuery $queries,
        private ArchiveInventoryService $service
    ) {}

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveInventory::class, $unit]);

        $filters = [
            'q' => trim((string) $request->query('q', '')),
            'state' => (string) $request->query('state', ''),
            'box_id' => $request->integer('box_id') ?: null,
        ];

        $inventories = $this->queries->paginateForUnit($request->user(), $unit, $filters);
        $boxes = $this->queries->activeBoxesForUnit($unit);
        $totalUnitInventories = ArchiveInventory::forUnit($unit->id)->count();
        $hasActiveFilters = $filters['q'] !== '' || $filters['state'] !== '' || ! empty($filters['box_id']);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'total' => $inventories->total(),
                'data' => collect($inventories->items())->map(static fn (ArchiveInventory $inv): array => [
                    'id' => $inv->id,
                    'kode' => $inv->kode,
                    'unit_id' => $inv->unit_id,
                    'archive_box_id' => $inv->archive_box_id,
                    'box_nomor' => $inv->box?->nomor_box ?? ($inv->expected_box_snapshot['nomor_box'] ?? null),
                    'state' => $inv->state,
                    'lock_version' => (int) $inv->lock_version,
                    'started_by' => $inv->starter?->name,
                    'started_at_wita' => $inv->started_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'closed_by' => $inv->closer?->name,
                    'closed_at_wita' => $inv->closed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'summary' => $inv->getAttribute('summary'),
                ])->values(),
            ]);
        }

        return view('elabel.dynamic.inventories.index', [
            'unit' => $unit,
            'inventories' => $inventories,
            'boxes' => $boxes,
            'filters' => $filters,
            'totalUnitInventories' => $totalUnitInventories,
            'hasActiveFilters' => $hasActiveFilters,
        ]);
    }

    /**
     * Validasi kode QR / kode manual secara server-side sebelum memulai pemeriksaan.
     */
    public function resolveBox(Request $request): JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveInventory::class, $unit]);

        $qrCode = $request->has('qr_code') ? (string) $request->input('qr_code') : null;
        $boxId = $request->filled('archive_box_id') ? (int) $request->input('archive_box_id') : null;

        $resolved = $this->service->resolveBoxForInventory($unit, $qrCode, $boxId);
        $box = $resolved['box'];
        $open = $resolved['open_inventory'];

        return response()->json([
            'data' => [
                'id' => $box->id,
                'nomor_box' => $box->nomor_box,
                'barcode_code' => $resolved['effective_code'],
                'archive_type' => $box->archiveType?->nama,
                'location_label' => $resolved['location_label'],
                'has_open_session' => $open !== null,
                'open_inventory_id' => $open?->id,
                'open_inventory_kode' => $open?->kode,
                'open_inventory_url' => $open ? route('elabel.dynamic.inventories.show', $open) : null,
            ],
        ]);
    }

    public function store(StoreArchiveInventoryRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveInventory::class, $unit]);

        try {
            $inventory = $this->service->startSession($unit, $request->validated(), $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.inventories.index')->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            $summary = $this->queries->summarizeForUser($inventory, $request->user(), $unit);

            return response()->json([
                'data' => [
                    'id' => $inventory->id,
                    'kode' => $inventory->kode,
                    'archive_box_id' => $inventory->archive_box_id,
                    'state' => $inventory->state,
                    'lock_version' => (int) $inventory->lock_version,
                    'expected_box_snapshot' => $inventory->expected_box_snapshot,
                    'summary' => $summary,
                ],
            ], 201);
        }

        return redirect()
            ->route('elabel.dynamic.inventories.show', $inventory)
            ->with('success', "Sesi Stock Opname {$inventory->kode} berhasil dimulai. Silakan periksa setiap dokumen pada daftar di bawah.");
    }

    public function show(Request $request, ArchiveInventory $inventory): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $inventory->unit_id !== (int) $unit->id) {
            abort(403, 'Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        $inventory->loadMissing([
            'unit',
            'box.rack.room',
            'box.archiveType',
            'starter:id,name',
            'closer:id,name',
        ]);
        Gate::authorize('view', $inventory);

        $resultFilter = (string) $request->query('result', '');
        $validResultFilter = in_array($resultFilter, ArchiveInventoryLine::RESULTS, true) ? $resultFilter : null;

        $summary = $this->queries->summarizeForUser($inventory, $request->user(), $unit);
        $lines = $this->queries->visibleLines($inventory, $request->user(), $unit, $validResultFilter);
        $canCloseCoverage = $this->queries->hasFullCoverage($inventory, $request->user(), $unit);
        $unitBoxes = $this->queries->activeBoxesForUnit($unit);
        $scope = $this->queries->detectBoxScopeDrift($inventory, $request->user(), $unit);
        $incoming = $scope['visible_new_items']->map(static fn ($item) => [
            'id' => $item->id,
            'register_no' => $item->register_no,
            'nama_dokumen' => $item->nama_dokumen,
            'reviewed' => (bool) $item->getAttribute('is_drift_reviewed'),
        ])->values();
        $scopeToken = $canCloseCoverage && $scope['unreviewed_visible_count'] > 0 ? ($scope['scope_token'] ?? null) : null;
        $canClose = $inventory->isOpen() && $canCloseCoverage && $summary['all_checked']
            && ! $summary['has_unreviewed_drift'] && ! $scope['has_unreviewed_all'];

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'id' => $inventory->id,
                    'kode' => $inventory->kode,
                    'unit_id' => $inventory->unit_id,
                    'archive_box_id' => $inventory->archive_box_id,
                    'state' => $inventory->state,
                    'lock_version' => (int) $inventory->lock_version,
                    'notes' => $canCloseCoverage ? $inventory->notes : null,
                    'closing_notes' => $canCloseCoverage ? $inventory->closing_notes : null,
                    'incoming' => $incoming,
                    'scope_token' => $scopeToken,
                    'expected_box_snapshot' => $inventory->expected_box_snapshot,
                    'started_by' => $inventory->starter?->name,
                    'started_at_wita' => $inventory->started_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'closed_by' => $inventory->closer?->name,
                    'closed_at_wita' => $inventory->closed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'summary' => $summary,
                    'can_close' => $canClose,
                    'lines' => $lines->map(static fn (ArchiveInventoryLine $line): array => [
                        'id' => $line->id,
                        'archive_item_id' => $line->archive_item_id,
                        'line_type' => $line->line_type,
                        'register_no' => $line->item?->register_no,
                        'nomor_dokumen' => $line->item?->nomor_dokumen,
                        'nama_dokumen' => $line->item?->nama_dokumen,
                        'medium' => $line->item?->medium,
                        'lifecycle' => $inventory->isOpen() ? $line->item?->lifecycle : ($line->reviewed_state['lifecycle'] ?? null),
                        'expected_location' => $line->expected_location,
                        'result' => $line->result,
                        'notes' => $line->notes,
                        'actual_box_id' => $line->actual_box_id,
                        'actual_box_nomor' => $line->actualBox?->nomor_box,
                        'actual_location_note' => $line->actual_location_note,
                        'active_loan_id' => $line->active_loan_id,
                        'live_active_loan_id' => $line->getAttribute('live_active_loan')?->id,
                        'has_drift' => (bool) $line->getAttribute('has_drift'),
                        'review_token' => $line->getAttribute('review_token'),
                        'needs_review' => (bool) $line->getAttribute('needs_review'),
                        'review_reasons' => $line->getAttribute('review_reasons') ?? [],
                        'drift_reasons' => $line->getAttribute('drift_reasons') ?? [],
                        'observed_at_wita' => $line->observed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                        'actor_name' => $line->actor?->name,
                        'result_history' => $line->result_history ?? [],
                    ])->values(),
                ],
            ]);
        }

        return view('elabel.dynamic.inventories.show', [
            'unit' => $unit,
            'inventory' => $inventory,
            'summary' => $summary,
            'lines' => $lines,
            'resultFilter' => $validResultFilter,
            'canCloseCoverage' => $canCloseCoverage,
            'canClose' => $canClose,
            'incoming' => $incoming,
            'scopeToken' => $scopeToken,
            'unitBoxes' => $unitBoxes,
        ]);
    }

    public function updateLine(RecordInventoryLineRequest $request, ArchiveInventory $inventory, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $inventory->unit_id !== (int) $unit->id) {
            abort(403, 'Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        $inventory->loadMissing('unit');
        Gate::authorize('view', $inventory);

        try {
            $line = $this->service->recordLineResult($unit, $inventory, $item, $request->validated(), $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.inventories.show', $inventory)->with('error', $e->getMessage());
        }

        $freshInventory = $inventory->fresh();
        $summary = $this->queries->summarizeForUser($freshInventory, $request->user(), $unit);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Hasil pemeriksaan dokumen berhasil disimpan.',
                'lock_version' => (int) $freshInventory->lock_version,
                'summary' => $summary,
                'data' => [
                    'id' => $line->id,
                    'archive_item_id' => $line->archive_item_id,
                    'result' => $line->result,
                    'notes' => $line->notes,
                    'actual_box_id' => $line->actual_box_id,
                    'actual_location_note' => $line->actual_location_note,
                    'active_loan_id' => $line->active_loan_id,
                    'observed_at_wita' => $line->observed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                    'actor_name' => $line->actor?->name,
                    'result_history' => $line->result_history ?? [],
                ],
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.inventories.show', $inventory)
            ->with('success', 'Hasil pemeriksaan dokumen berhasil disimpan.');
    }

    public function recordUnexpectedFound(RecordUnexpectedFoundRequest $request, ArchiveInventory $inventory): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $inventory->unit_id !== (int) $unit->id) {
            abort(403, 'Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        $inventory->loadMissing('unit');
        Gate::authorize('view', $inventory);

        try {
            $line = $this->service->recordUnexpectedFound($unit, $inventory, $request->validated(), $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.inventories.show', $inventory)->with('error', $e->getMessage());
        }

        $freshInventory = $inventory->fresh();

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Temuan dokumen salah lokasi berhasil dicatat tanpa mengubah lokasi dokumen asli.',
                'lock_version' => (int) $freshInventory->lock_version,
                'data' => [
                    'id' => $line->id,
                    'archive_item_id' => $line->archive_item_id,
                    'line_type' => $line->line_type,
                    'result' => $line->result,
                    'actual_box_id' => $line->actual_box_id,
                    'actual_location_note' => $line->actual_location_note,
                ],
            ], 201);
        }

        return redirect()
            ->route('elabel.dynamic.inventories.show', $inventory)
            ->with('success', 'Temuan dokumen salah lokasi berhasil dicatat tanpa mengubah lokasi dokumen asli.');
    }

    public function searchMisplaced(Request $request, ArchiveInventory $inventory): JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $inventory->unit_id !== (int) $unit->id) {
            abort(403, 'Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        $inventory->loadMissing('unit');
        Gate::authorize('view', $inventory);

        $keyword = trim((string) $request->query('q', ''));
        $items = $this->queries->searchMisplacedCandidates($inventory, $request->user(), $unit, $keyword);

        return response()->json([
            'data' => $items->map(static fn (ArchiveItem $item): array => [
                'id' => $item->id,
                'register_no' => $item->register_no,
                'nomor_dokumen' => $item->nomor_dokumen,
                'nama_dokumen' => $item->nama_dokumen,
                'archive_type' => $item->archiveType?->nama,
                'box_nomor' => $item->box?->nomor_box ?? 'Belum ditempatkan',
                'lokasi_rak' => $item->box?->lokasi_rak,
            ])->values(),
        ]);
    }

    public function acknowledgeBoxDrift(Request $request, ArchiveInventory $inventory): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        abort_unless((int) $inventory->unit_id === (int) $unit->id, 403);
        $inventory->loadMissing('unit');
        Gate::authorize('view', $inventory);
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:1'],
            'scope_token' => ['required', 'string', 'size:64'],
        ]);

        try {
            $updated = $this->service->acknowledgeBoxDrift($unit, $inventory, $data, $request->user());
        } catch (ConflictHttpException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : redirect()->route('elabel.dynamic.inventories.show', $inventory)->with('error', $e->getMessage());
        }

        return $request->expectsJson()
            ? response()->json(['lock_version' => (int) $updated->lock_version])
            : redirect()->route('elabel.dynamic.inventories.show', $updated)->with('success', 'Tinjauan dokumen masuk tersimpan.');
    }

    public function close(CloseArchiveInventoryRequest $request, ArchiveInventory $inventory): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $inventory->unit_id !== (int) $unit->id) {
            abort(403, 'Sesi Stock Opname berada di luar unit pengelola aktif Anda.');
        }

        $inventory->loadMissing('unit');
        Gate::authorize('view', $inventory);

        try {
            $closed = $this->service->closeSession($unit, $inventory, $request->validated(), $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                return response()->json(['message' => $e->getMessage()], 409);
            }

            return redirect()->route('elabel.dynamic.inventories.show', $inventory)->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json([
                'message' => "Sesi Stock Opname {$closed->kode} berhasil ditutup dan dikunci.",
                'data' => [
                    'id' => $closed->id,
                    'kode' => $closed->kode,
                    'state' => $closed->state,
                    'lock_version' => (int) $closed->lock_version,
                    'closed_by' => $closed->closer?->name,
                    'closed_at_wita' => $closed->closed_at?->timezone('Asia/Makassar')->format('Y-m-d H:i:s'),
                ],
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.inventories.show', $closed)
            ->with('success', "Sesi Stock Opname {$closed->kode} berhasil ditutup dan dikunci.");
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
