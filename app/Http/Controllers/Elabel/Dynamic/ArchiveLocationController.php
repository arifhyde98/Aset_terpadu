<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveFolderRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveRackRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveRoomRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveBoxLocationRequest;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveBoxQuery;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveQrCodeService;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use App\Services\Elabel\Dynamic\ArchiveStorageService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Controller struktur lokasi penyimpanan fisik: Ruangan (Menu 09),
 * Rak (Menu 10), Map (Menu 12), dan Cetak Label (Menu 13).
 */
class ArchiveLocationController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveStorageService $storage,
        private ArchiveBoxQuery $boxQuery
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function roomsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $rooms = ArchiveRoom::forUnit($unit->id)->withCount('racks')->orderBy('kode')->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $rooms]);
        }

        return view('elabel.dynamic.locations.rooms', compact('unit', 'rooms'));
    }

    public function roomsStore(StoreArchiveRoomRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $room = $this->storage->createRoom($unit, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $room], 201);
        }

        $redirect = redirect()->route('elabel.dynamic.rooms.index')
            ->with('success', "Ruangan {$room->nama} berhasil ditambahkan.");

        if ($request->boolean('save_and_add')) {
            $redirect->with('location_modal_reopen', 'rooms');
        }

        return $redirect;
    }

    public function roomsUpdate(Request $request, ArchiveRoom $room): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $validated = $request->validate([
            'kode' => ['sometimes', 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->storage->updateRoom($unit, $room, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        return redirect()->route('elabel.dynamic.rooms.index')->with('success', "Ruangan {$updated->nama} berhasil diperbarui.");
    }

    public function roomsDestroy(Request $request, ArchiveRoom $room): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $this->storage->deleteRoom($unit, $room, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['status' => 'deleted']);
        }

        return redirect()->route('elabel.dynamic.rooms.index')->with('success', 'Ruangan berhasil dihapus.');
    }

    public function racksIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $rooms = ArchiveRoom::forUnit($unit->id)->active()->orderBy('kode')->get();
        $racks = ArchiveRack::with('room')
            ->whereHas('room', static fn ($q) => $q->where('unit_id', $unit->id))
            ->withCount('boxes')
            ->orderBy('kode')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $racks]);
        }

        return view('elabel.dynamic.locations.racks', compact('unit', 'rooms', 'racks'));
    }

    public function racksStore(StoreArchiveRackRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $room = ArchiveRoom::findOrFail((int) $request->validated()['room_id']);
        $rack = $this->storage->createRack($unit, $room, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $rack], 201);
        }

        $redirect = redirect()->route('elabel.dynamic.racks.index')
            ->with('success', "Rak {$rack->kode} berhasil ditambahkan.");

        if ($request->boolean('save_and_add')) {
            $redirect
                ->with('location_modal_reopen', 'racks')
                ->with('location_modal_preserve', [
                    'room_id' => $rack->room_id,
                    'levels' => $rack->levels,
                ]);
        }

        return $redirect;
    }

    public function racksUpdate(Request $request, ArchiveRack $rack): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $validated = $request->validate([
            'kode' => ['sometimes', 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'levels' => ['sometimes', 'required', 'integer', 'min:1', 'max:20'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->storage->updateRack($unit, $rack, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        return redirect()->route('elabel.dynamic.racks.index')->with('success', "Rak {$updated->kode} berhasil diperbarui.");
    }

    public function boxesIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveBox::class, $unit]);

        $types = ArchiveType::forUnit($unit->id)->active()->orderBy('nama')->get();
        $rooms = ArchiveRoom::forUnit($unit->id)
            ->active()
            ->with(['racks' => static fn ($q) => $q->where('active', true)->orderBy('kode')])
            ->orderBy('kode')
            ->get();
        $racks = $rooms->flatMap(static fn (ArchiveRoom $room) => $room->racks->each(static fn (ArchiveRack $rack) => $rack->setRelation('room', $room)))->values();
        $boxes = $this->boxQuery->forUnitWithVisibleCount($request->user(), $unit, [], 'id_desc');
        foreach ($boxes as $box) {
            $box->setAttribute('location_snapshot_token', $this->storage->locationSnapshotToken($box));
        }
        $setting = $this->storage->getSettingsForUnit($unit);
        $inventoryTabAvailable = app(ArchiveFeatureFlag::class)->isInventoryUnitEnabled($unit->id)
            && app(ArchiveSchemaReadiness::class)->isInventoryReady();

        $openInventoryBoxIds = [];
        if ($boxes->isNotEmpty() && Schema::hasTable('archive_inventories')) {
            $boxIds = $boxes->pluck('id')->all();
            $invQuery = DB::table('archive_inventories')->whereIn('archive_box_id', $boxIds);
            if (Schema::hasColumn('archive_inventories', 'active_box_id')) {
                $invQuery->where(static function ($q) use ($boxIds): void {
                    $q->whereIn('active_box_id', $boxIds)
                        ->orWhere('state', 'open');
                });
            } elseif (Schema::hasColumn('archive_inventories', 'state')) {
                $invQuery->where('state', 'open');
            }
            $openInventoryBoxIds = $invQuery->pluck('archive_box_id')
                ->map(static fn ($id): int => (int) $id)
                ->unique()
                ->flip()
                ->all();
        }

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'data' => $boxes->map(fn (ArchiveBox $b): array => $this->boxQuery->formatBoxForJson($b))->values()->all(),
            ]);
        }

        return view('elabel.dynamic.locations.boxes', compact(
            'unit',
            'types',
            'rooms',
            'racks',
            'boxes',
            'setting',
            'inventoryTabAvailable',
            'openInventoryBoxIds'
        ));
    }

    public function boxesStore(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveBox::class, $unit]);
        $setting = $this->storage->getSettingsForUnit($unit);

        $qrService = app(ArchiveQrCodeService::class);
        $validated = $request->validate([
            'archive_type_id' => ['required', 'integer', 'exists:archive_types,id'],
            'rack_id' => ['nullable', 'integer', 'exists:archive_racks,id'],
            'shelf_no' => ['nullable', 'required_with:rack_id', 'integer', 'min:1', 'max:20'],
            'nomor_box' => [
                'bail',
                'required',
                'string',
                'max:100',
                static function (string $attribute, mixed $value, \Closure $fail) use ($qrService): void {
                    $err = $qrService->validatePayloadError(is_scalar($value) ? (string) $value : null);
                    if ($err !== null) {
                        $fail($err);
                    }
                },
            ],
            'kapasitas_maksimal' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $type = ArchiveType::whereKey((int) $validated['archive_type_id'])
            ->where('unit_id', $unit->id)
            ->where('is_active', true)
            ->first();
        if (! $type) {
            throw ValidationException::withMessages(['archive_type_id' => ['Jenis arsip tidak aktif atau tidak termasuk dalam unit aktif Anda.']]);
        }

        $targetRackId = ! empty($validated['rack_id']) ? (int) $validated['rack_id'] : null;
        $nomorBox = trim((string) $validated['nomor_box']);

        try {
            $box = DB::transaction(function () use ($unit, $type, $targetRackId, $validated, $setting, $nomorBox, $request): ArchiveBox {
                $rack = null;
                if ($targetRackId !== null) {
                    $rack = ArchiveRack::with('room')
                        ->whereKey($targetRackId)
                        ->lockForUpdate()
                        ->first();
                    if (! $rack || ! $rack->room || (int) $rack->room->unit_id !== (int) $unit->id) {
                        throw ValidationException::withMessages(['rack_id' => ['Rak tidak termasuk dalam unit aktif Anda.']]);
                    }
                    if (! $rack->room->active) {
                        throw ValidationException::withMessages(['rack_id' => ['Ruangan tujuan sedang nonaktif sehingga tidak dapat digunakan untuk penempatan box.']]);
                    }
                    if (! $rack->active) {
                        throw ValidationException::withMessages(['rack_id' => ['Rak tujuan sedang nonaktif sehingga tidak dapat digunakan untuk penempatan box.']]);
                    }
                    if (! empty($validated['shelf_no']) && (int) $validated['shelf_no'] > (int) $rack->levels) {
                        throw ValidationException::withMessages(['shelf_no' => ["Tingkat rak melebihi kapasitas rak ({$rack->levels} tingkat)."]]);
                    }
                }

                $conflict = ArchiveBox::query()
                    ->where(static function ($q) use ($nomorBox): void {
                        $q->where('nomor_box', $nomorBox)
                            ->orWhere('barcode_code', $nomorBox)
                            ->orWhereRaw('TRIM(COALESCE(barcode_code, "")) = ?', [$nomorBox])
                            ->orWhereRaw('TRIM(COALESCE(nomor_box, "")) = ?', [$nomorBox]);
                    })
                    ->lockForUpdate()
                    ->exists();

                if ($conflict) {
                    throw ValidationException::withMessages([
                        'nomor_box' => ['Nomor atau kode identifikasi box sudah digunakan.'],
                    ]);
                }

                $created = ArchiveBox::create([
                    'unit_id' => $unit->id,
                    'archive_type_id' => $type->id,
                    'rack_id' => $rack?->id,
                    'shelf_no' => $rack ? (int) $validated['shelf_no'] : null,
                    'nomor_box' => $nomorBox,
                    'barcode_code' => $nomorBox,
                    'lokasi_rak' => $rack ? trim(($rack->room?->kode ?? '').' / '.$rack->kode.' / T'.(int) $validated['shelf_no']) : null,
                    'tahun' => $validated['tahun'] ?? null,
                    'kapasitas_maksimal' => (int) ($validated['kapasitas_maksimal'] ?? $setting->capacity_default ?? 100),
                    'keterangan' => $validated['keterangan'] ?? null,
                    'active' => true,
                    'created_by' => $request->user()->id,
                ]);

                app(ArchiveEventLogger::class)->log(
                    action: 'box_created',
                    subjectType: ArchiveBox::class,
                    subjectId: $created->id,
                    unitId: $unit->id,
                    oldData: null,
                    newData: ['nomor_box' => $created->nomor_box, 'rack_id' => $created->rack_id, 'shelf_no' => $created->shelf_no],
                    actor: $request->user()
                );

                return $created;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages([
                'nomor_box' => ['Nomor atau kode identifikasi box sudah digunakan.'],
            ]);
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $box], 201);
        }

        $redirect = redirect()->route('elabel.dynamic.unit-boxes.index')
            ->with('success', "Box {$box->nomor_box} berhasil dibuat pada unit {$unit->kode}.");

        if ($request->boolean('save_and_add')) {
            $redirect
                ->with('location_modal_reopen', 'boxes')
                ->with('location_modal_preserve', [
                    'archive_type_id' => $box->archive_type_id,
                    'rack_id' => $box->rack_id,
                    'shelf_no' => $box->rack_id ? $box->shelf_no : null,
                    'kapasitas_maksimal' => $box->kapasitas_maksimal,
                    'tahun' => $box->tahun,
                ]);
        }

        return $redirect;
    }

    public function boxesUpdateLocation(UpdateArchiveBoxLocationRequest $request, ArchiveBox $box): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $box->unit_id !== (int) $unit->id) {
            abort(403, 'Box berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('updateLocation', $box);

        try {
            $result = $this->storage->updateBoxLocation($unit, $box, $request->validated(), $request->user());
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()
                ->route('elabel.dynamic.unit-boxes.index')
                ->withErrors($e->errors(), 'boxLocation')
                ->withInput()
                ->with('location_edit_box_id', $box->id);
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()
                ->route('elabel.dynamic.unit-boxes.index')
                ->with('error', $e->getMessage());
        }

        /** @var ArchiveBox $updated */
        $updated = $this->boxQuery->loadVisibleCountForBox($result['box'], $request->user(), $unit);

        if ($request->expectsJson()) {
            return response()->json([
                'changed' => $result['changed'],
                'mode' => $result['mode'],
                'data' => $this->boxQuery->formatBoxForJson($updated),
            ]);
        }

        if (! $result['changed']) {
            return redirect()
                ->route('elabel.dynamic.unit-boxes.index')
                ->with('success', "Lokasi box {$updated->nomor_box} tidak berubah.");
        }

        $message = $result['mode'] === 'detached'
            ? "Penempatan rak untuk box {$updated->nomor_box} berhasil dilepas (Tanpa rak)."
            : "Lokasi box {$updated->nomor_box} berhasil diperbarui ke {$updated->lokasi_rak}.";

        return redirect()
            ->route('elabel.dynamic.unit-boxes.index')
            ->with('success', $message);
    }

    public function foldersIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $boxes = ArchiveBox::forUnit($unit->id)->where('active', true)->orderBy('nomor_box')->get();
        $folders = ArchiveFolder::with('box')
            ->whereHas('box', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderBy('kode')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $folders]);
        }

        return view('elabel.dynamic.locations.folders', compact('unit', 'boxes', 'folders'));
    }

    public function foldersStore(StoreArchiveFolderRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $box = ArchiveBox::findOrFail((int) $request->validated()['archive_box_id']);
        $folder = $this->storage->createFolder($unit, $box, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $folder], 201);
        }

        $redirect = redirect()->route('elabel.dynamic.folders.index')
            ->with('success', "Map {$folder->nama} berhasil ditambahkan.");

        if ($request->boolean('save_and_add')) {
            $redirect
                ->with('location_modal_reopen', 'folders')
                ->with('location_modal_preserve', [
                    'archive_box_id' => $folder->archive_box_id,
                ]);
        }

        return $redirect;
    }

    public function foldersUpdate(Request $request, ArchiveFolder $folder): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $validated = $request->validate([
            'kode' => ['sometimes', 'required', 'string', 'max:50', 'regex:/^[A-Za-z0-9_-]+$/'],
            'nama' => ['sometimes', 'required', 'string', 'max:255'],
            'active' => ['sometimes', 'boolean'],
        ]);

        $updated = $this->storage->updateFolder($unit, $folder, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        return redirect()->route('elabel.dynamic.folders.index')->with('success', "Map {$updated->nama} berhasil diperbarui.");
    }

    public function labelsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveBox::class, $unit]);

        $filters = ['q' => $request->query('q')];
        $boxes = $this->boxQuery->forUnitWithVisibleCount($request->user(), $unit, $filters, 'nomor_asc');
        $totalUnitBoxes = ArchiveBox::forUnit($unit->id)->count();
        $hasActiveFilters = trim((string) ($filters['q'] ?? '')) !== '';

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'data' => $boxes->map(fn (ArchiveBox $b): array => $this->boxQuery->formatBoxForJson($b))->values()->all(),
            ]);
        }

        return view('elabel.dynamic.locations.labels', compact('unit', 'boxes', 'filters', 'totalUnitBoxes', 'hasActiveFilters'));
    }

    /**
     * Pratinjau & cetak QR label mandiri untuk satu box milik unit aktif (BACKLOG-01).
     */
    public function printBoxLabel(Request $request, ArchiveBox $box): View|JsonResponse|RedirectResponse
    {
        $unit = $this->activeUnit($request);

        try {
            $labels = $this->boxQuery->resolvePrintableLabels($request->user(), $unit, [$box->id]);
        } catch (ConflictHttpException|ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            $msg = $e instanceof ValidationException
                ? (collect($e->errors())->flatten()->first() ?: 'Label box tidak dapat dicetak.')
                : $e->getMessage();

            return redirect()->route('elabel.dynamic.labels.index')->with('error', $msg);
        }

        app(ArchiveEventLogger::class)->log(
            action: 'box_label_printed',
            subjectType: ArchiveBox::class,
            subjectId: $box->id,
            unitId: $unit->id,
            oldData: null,
            newData: ['mode' => 'single', 'box_ids' => [$box->id], 'count' => 1],
            actor: $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'count' => $labels->count(), 'data' => $labels->all()]);
        }

        return view('elabel.dynamic.locations.label-print', [
            'unit' => $unit,
            'labels' => $labels,
            'isBatch' => false,
        ]);
    }

    /**
     * Pratinjau & cetak QR label mandiri untuk beberapa box terpilih sekaligus (BACKLOG-01).
     */
    public function printBatchLabels(Request $request): View|JsonResponse|RedirectResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveBox::class, $unit]);

        $rawIds = $request->query('box_ids', []);
        if (is_string($rawIds)) {
            $rawIds = explode(',', $rawIds);
        }
        if (! is_array($rawIds)) {
            $rawIds = [];
        }

        $boxIds = array_values(array_unique(array_filter(
            array_map(static fn (mixed $v): int => (int) trim((string) $v), $rawIds),
            static fn (int $v): bool => $v > 0
        )));

        if (empty($boxIds)) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Pilih minimal satu box untuk dicetak.'], 422);
            }

            return redirect()->route('elabel.dynamic.labels.index')->with('error', 'Pilih minimal satu box sebelum mencetak label.');
        }

        if (count($boxIds) > 50) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Maksimal 50 label box per sekali cetak.'], 422);
            }

            return redirect()->route('elabel.dynamic.labels.index')->with('error', 'Maksimal 50 label box per sekali cetak.');
        }

        try {
            $labels = $this->boxQuery->resolvePrintableLabels($request->user(), $unit, $boxIds);
        } catch (ConflictHttpException|ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            $msg = $e instanceof ValidationException
                ? (collect($e->errors())->flatten()->first() ?: 'Sebagian label box tidak dapat dicetak.')
                : $e->getMessage();

            return redirect()->route('elabel.dynamic.labels.index')->with('error', $msg);
        }

        app(ArchiveEventLogger::class)->log(
            action: 'box_label_printed',
            subjectType: ArchiveBox::class,
            subjectId: $boxIds[0],
            unitId: $unit->id,
            oldData: null,
            newData: ['mode' => 'batch', 'box_ids' => $boxIds, 'count' => count($boxIds)],
            actor: $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'count' => $labels->count(), 'data' => $labels->all()]);
        }

        return view('elabel.dynamic.locations.label-print', [
            'unit' => $unit,
            'labels' => $labels,
            'isBatch' => true,
        ]);
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
