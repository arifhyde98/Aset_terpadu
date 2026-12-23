<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveFolderRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveRackRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveRoomRequest;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveFolder;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveStorageService;
use Illuminate\Validation\ValidationException;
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
    public function __construct(private ArchiveStorageService $storage) {}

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

        return redirect()->route('elabel.dynamic.rooms.index')->with('success', "Ruangan {$room->nama} berhasil ditambahkan.");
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

        return redirect()->route('elabel.dynamic.racks.index')->with('success', "Rak {$rack->kode} berhasil ditambahkan.");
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
        $types = ArchiveType::forUnit($unit->id)->active()->orderBy('nama')->get();
        $racks = ArchiveRack::with('room')
            ->where('active', true)
            ->whereHas('room', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderBy('kode')
            ->get();
        $boxes = ArchiveBox::forUnit($unit->id)
            ->with(['archiveType', 'rack.room'])
            ->withCount('items')
            ->orderByDesc('id')
            ->get();
        $setting = $this->storage->getSettingsForUnit($unit);

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $boxes]);
        }

        return view('elabel.dynamic.locations.boxes', compact('unit', 'types', 'racks', 'boxes', 'setting'));
    }

    public function boxesStore(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $setting = $this->storage->getSettingsForUnit($unit);

        $validated = $request->validate([
            'archive_type_id' => ['required', 'integer', 'exists:archive_types,id'],
            'rack_id' => ['nullable', 'integer', 'exists:archive_racks,id'],
            'shelf_no' => ['nullable', 'integer', 'min:1', 'max:20'],
            'nomor_box' => ['required', 'string', 'max:100'],
            'kapasitas_maksimal' => ['nullable', 'integer', 'min:1', 'max:5000'],
            'tahun' => ['nullable', 'integer', 'min:1900', 'max:2100'],
            'keterangan' => ['nullable', 'string', 'max:500'],
        ]);

        $type = ArchiveType::whereKey((int) $validated['archive_type_id'])->where('unit_id', $unit->id)->first();
        if (! $type) {
            throw ValidationException::withMessages(['archive_type_id' => ['Jenis arsip tidak termasuk dalam unit aktif Anda.']]);
        }

        $rack = null;
        if (! empty($validated['rack_id'])) {
            $rack = ArchiveRack::with('room')->find((int) $validated['rack_id']);
            if (! $rack || (int) $rack->room?->unit_id !== (int) $unit->id) {
                throw ValidationException::withMessages(['rack_id' => ['Rak tidak termasuk dalam unit aktif Anda.']]);
            }
            if (! empty($validated['shelf_no']) && (int) $validated['shelf_no'] > (int) $rack->levels) {
                throw ValidationException::withMessages(['shelf_no' => ["Tingkat rak melebihi kapasitas rak ({$rack->levels} tingkat)."]]);
            }
        }

        $nomorBox = trim((string) $validated['nomor_box']);
        if (ArchiveBox::where('nomor_box', $nomorBox)->exists()) {
            throw ValidationException::withMessages(['nomor_box' => ['Nomor box sudah digunakan.']]);
        }

        $box = ArchiveBox::create([
            'unit_id' => $unit->id,
            'archive_type_id' => $type->id,
            'rack_id' => $rack?->id,
            'shelf_no' => $rack ? (! empty($validated['shelf_no']) ? (int) $validated['shelf_no'] : 1) : null,
            'nomor_box' => $nomorBox,
            'barcode_code' => $nomorBox,
            'lokasi_rak' => $rack ? trim(($rack->room?->kode ?? '').' / '.$rack->kode.' / T'.($validated['shelf_no'] ?? 1)) : null,
            'tahun' => $validated['tahun'] ?? null,
            'kapasitas_maksimal' => (int) ($validated['kapasitas_maksimal'] ?? $setting->capacity_default ?? 100),
            'keterangan' => $validated['keterangan'] ?? null,
            'active' => true,
            'created_by' => $request->user()->id,
        ]);

        app(ArchiveEventLogger::class)->log(
            action: 'box_created',
            subjectType: ArchiveBox::class,
            subjectId: $box->id,
            unitId: $unit->id,
            oldData: null,
            newData: ['nomor_box' => $box->nomor_box, 'rack_id' => $box->rack_id, 'shelf_no' => $box->shelf_no],
            actor: $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $box], 201);
        }

        return redirect()->route('elabel.dynamic.unit-boxes.index')->with('success', "Box {$box->nomor_box} berhasil dibuat pada unit {$unit->kode}.");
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

        return redirect()->route('elabel.dynamic.folders.index')->with('success', "Map {$folder->nama} berhasil ditambahkan.");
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
        $boxes = ArchiveBox::forUnit($unit->id)
            ->with(['archiveType', 'rack.room'])
            ->withCount('items')
            ->orderBy('nomor_box')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $boxes]);
        }

        return view('elabel.dynamic.locations.labels', compact('unit', 'boxes'));
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
