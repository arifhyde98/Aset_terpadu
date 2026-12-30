<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Models\Elabel\Dynamic\ArchiveAttachment;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveInventory;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveRack;
use App\Models\Elabel\Dynamic\ArchiveRoom;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveActivityPresenter;
use App\Services\Elabel\Dynamic\ArchiveCatalogQuery;
use App\Services\Elabel\Dynamic\ArchiveExitService;
use App\Services\Elabel\Dynamic\ArchiveLoanService;
use App\Services\Elabel\Dynamic\ArchiveMovementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Controller Operasional Arsip Bidang:
 * - Menu 14: Pemindahan Arsip (movements)
 * - Menu 15–19: Layanan Arsip, Peminjaman Fisik, Sedang Dipinjam, Pengembalian, Riwayat Layanan
 * - Menu 20–21: Arsip Keluar & Pemulihan Arsip (exits)
 * - Menu 28: Riwayat Aktivitas Unit (reports/activity)
 */
class ArchiveOperationsController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveMovementService $movements,
        private ArchiveLoanService $loans,
        private ArchiveExitService $exits,
        private ArchiveCatalogQuery $catalog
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

    // ===== MENU 14 · PEMINDAHAN ARSIP =====

    public function movementsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();
        $records = ArchiveMovement::with(['item', 'fromBox', 'toBox', 'fromFolder', 'toFolder', 'actor'])
            ->whereHas('item', fn ($q) => $this->catalog->applyVisibilityScope($q, $user, $unit))
            ->orderByDesc('moved_at')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $records->total(), 'data' => $records->items()]);
        }

        $selectedItemId = (int) ($request->old('archive_item_id') ?: $request->query('item_id', 0));
        $selectedItem = null;
        if ($selectedItemId > 0) {
            $selectedItem = $this->catalog->searchForOperation($user, $unit, 'movement')
                ->with(['box:id,nomor_box', 'folder:id,kode,nama'])
                ->whereKey($selectedItemId)
                ->first();
        }

        $boxes = ArchiveBox::forUnit($unit->id)
            ->where('active', true)
            ->with('activeFolders:id,archive_box_id,kode,nama')
            ->withCount(['items as visible_active_count' => function ($q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit)
                    ->where('lifecycle', '!=', 'keluar');
            }])
            ->orderBy('nomor_box')
            ->get();

        return view('elabel.dynamic.operations.movements', compact('unit', 'records', 'selectedItem', 'boxes'));
    }

    public function movementsStore(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $validated = $request->validate([
            'archive_item_id' => ['required', 'integer', 'exists:archive_items,id'],
            'to_box_id' => ['required', 'integer', 'exists:archive_boxes,id'],
            'to_folder_id' => ['nullable', 'integer', 'exists:archive_folders,id'],
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'archive_item_id.required' => 'Dokumen arsip wajib dipilih.',
            'to_box_id.required' => 'Box tujuan wajib dipilih.',
            'reason.required' => 'Alasan pemindahan wajib diisi.',
        ]);

        $item = ArchiveItem::findOrFail((int) $validated['archive_item_id']);
        Gate::authorize('edit', $item);

        $movement = $this->movements->move(
            $unit,
            $item,
            (int) $validated['to_box_id'],
            ! empty($validated['to_folder_id']) ? (int) $validated['to_folder_id'] : null,
            (string) $validated['reason'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $movement], 201);
        }

        return redirect()->route('elabel.dynamic.movements.index')->with('success', 'Perpindahan arsip berhasil dicatat.');
    }

    // ===== MENU 15–19 · LAYANAN ARSIP & PENGEMBALIAN =====

    public function servicesIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();
        $query = ArchiveLoan::with(['item', 'approver', 'returner'])
            ->whereHas('item', fn ($q) => $this->catalog->applyVisibilityScope($q, $user, $unit))
            ->orderByDesc('id');

        if ($request->filled('jenis_layanan')) {
            $query->where('jenis_layanan', (string) $request->query('jenis_layanan'));
        }
        if ($request->filled('status')) {
            $query->where('status_persetujuan', (string) $request->query('status'));
        }
        $isOverdue = $request->boolean('overdue');
        if ($isOverdue) {
            $todayWita = now('Asia/Makassar')->toDateString();
            $query->where('jenis_layanan', 'pinjam_fisik')
                ->where('status_persetujuan', 'approved')
                ->whereNull('returned_at')
                ->whereNotNull('due_on')
                ->where('due_on', '<', $todayWita);
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', (string) $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', (string) $request->query('date_to'));
        }

        $loans = $query->paginate(25)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $loans->total(), 'data' => $loans->items()]);
        }

        $selectedItemId = (int) ($request->old('archive_item_id') ?: $request->query('item_id', 0));
        $selectedItem = null;
        if ($selectedItemId > 0) {
            $selectedItem = $this->catalog->searchForOperation($user, $unit, 'service')
                ->whereKey($selectedItemId)
                ->first(['id', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'medium']);
        }

        $boxes = ArchiveBox::forUnit($unit->id)
            ->where('active', true)
            ->orderBy('nomor_box')
            ->get(['id', 'nomor_box']);

        return view('elabel.dynamic.operations.services', [
            'unit' => $unit,
            'loans' => $loans,
            'selectedItem' => $selectedItem,
            'boxes' => $boxes,
            'filters' => [
                'jenis_layanan' => (string) $request->query('jenis_layanan', ''),
                'status' => (string) $request->query('status', ''),
                'overdue' => $isOverdue,
                'date_from' => (string) $request->query('date_from', ''),
                'date_to' => (string) $request->query('date_to', ''),
            ],
        ]);
    }

    public function servicesStore(Request $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $validated = $request->validate([
            'archive_item_id' => ['required', 'integer', 'exists:archive_items,id'],
            'jenis_layanan' => ['required', 'string', Rule::in(['scan_digital', 'pinjam_fisik'])],
            'requester_name' => ['nullable', 'string', 'max:150'],
            'requester_org' => ['nullable', 'string', 'max:150'],
            'due_on' => ['nullable', 'date'],
            'keperluan' => ['required', 'string', 'max:1000'],
        ], [
            'archive_item_id.required' => 'Dokumen arsip wajib dipilih.',
            'keperluan.required' => 'Keperluan layanan wajib diisi.',
        ]);

        $item = ArchiveItem::findOrFail((int) $validated['archive_item_id']);
        Gate::authorize('loan', $item);

        $loan = $this->loans->requestLoan($unit, $item, $validated, $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $loan], 201);
        }

        return redirect()->route('elabel.dynamic.services.index')->with('success', 'Permohonan layanan arsip berhasil dicatat.');
    }

    public function servicesApprove(Request $request, ArchiveLoan $loan): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $loan->loadMissing('item');
        if (! $loan->item) {
            abort(404);
        }
        Gate::authorize('loan', $loan->item);

        $validated = $request->validate([
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ], [
            'catatan_admin.max' => 'Catatan admin maksimal 1.000 karakter.',
        ]);

        try {
            $approved = $this->loans->approve($unit, $loan, $request->user(), $validated['catatan_admin'] ?? null);
        } catch (HttpException $e) {
            if ($request->expectsJson() || $e->getStatusCode() !== 409) {
                throw $e;
            }

            return redirect()->back()->with('error', $e->getMessage().' Muat ulang halaman untuk melihat status terbaru.');
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $approved]);
        }

        return redirect()->back()->with('success', 'Permohonan layanan arsip berhasil disetujui.');
    }

    public function servicesReject(Request $request, ArchiveLoan $loan): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $loan->loadMissing('item');
        if (! $loan->item) {
            abort(404);
        }
        Gate::authorize('loan', $loan->item);

        $validated = $request->validate([
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ], [
            'catatan_admin.max' => 'Catatan admin maksimal 1.000 karakter.',
        ]);

        try {
            $rejected = $this->loans->reject($unit, $loan, $request->user(), $validated['catatan_admin'] ?? null);
        } catch (HttpException $e) {
            if ($request->expectsJson() || $e->getStatusCode() !== 409) {
                throw $e;
            }

            return redirect()->back()->with('error', $e->getMessage().' Muat ulang halaman untuk melihat status terbaru.');
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $rejected]);
        }

        return redirect()->back()->with('warning', 'Permohonan layanan arsip ditolak.');
    }

    public function returnsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();
        $activeLoans = ArchiveLoan::with(['item.box', 'approver'])
            ->where('jenis_layanan', 'pinjam_fisik')
            ->where('status_persetujuan', 'approved')
            ->whereHas('item', fn ($q) => $this->catalog->applyVisibilityScope($q, $user, $unit))
            ->orderBy('due_on')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $activeLoans->total(), 'data' => $activeLoans->items()]);
        }

        return view('elabel.dynamic.operations.returns', compact('unit', 'activeLoans'));
    }

    public function servicesReturned(Request $request, ArchiveLoan $loan): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $loan->loadMissing('item');
        if (! $loan->item) {
            abort(404);
        }
        Gate::authorize('loan', $loan->item);

        $validated = $request->validate([
            'return_condition' => ['sometimes', 'string', Rule::in(ArchiveLoanService::RETURN_CONDITIONS)],
            'catatan_admin' => ['nullable', 'string', 'max:1000'],
        ]);

        $returned = $this->loans->markReturned(
            $unit,
            $loan,
            $request->user(),
            (string) ($validated['return_condition'] ?? 'baik'),
            $validated['catatan_admin'] ?? null
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $returned]);
        }

        return redirect()->route('elabel.dynamic.returns.index')->with('success', 'Pengembalian arsip fisik berhasil dicatat.');
    }

    // ===== MENU 20–21 · ARSIP KELUAR & PEMULIHAN =====

    public function exitsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();
        $query = ArchiveExit::with(['item', 'exiter', 'restorer'])
            ->whereHas('item', fn ($q) => $this->catalog->applyVisibilityScope($q, $user, $unit))
            ->orderByDesc('exited_at');

        if ($request->query('state') === 'open') {
            $query->open();
        }

        $exits = $query->paginate(25)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $exits->total(), 'data' => $exits->items()]);
        }

        $boxes = ArchiveBox::forUnit($unit->id)
            ->where('active', true)
            ->with('activeFolders:id,archive_box_id,kode,nama')
            ->withCount(['items as visible_active_count' => function ($q) use ($user, $unit): void {
                $this->catalog->applyVisibilityScope($q, $user, $unit)
                    ->where('lifecycle', '!=', 'keluar');
            }])
            ->orderBy('nomor_box')
            ->get();
        $state = (string) $request->query('state', 'all');

        return view('elabel.dynamic.operations.exits', compact('unit', 'exits', 'boxes', 'state'));
    }

    public function exitItem(Request $request, ArchiveItem $item): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('edit', $item);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:1000'],
        ], [
            'reason.required' => 'Alasan pengeluaran arsip wajib diisi.',
        ]);

        $exit = $this->exits->exitItem($unit, $item, (string) $validated['reason'], $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $exit], 201);
        }

        return redirect()->route('elabel.dynamic.exits.index')->with('success', 'Arsip berhasil dicatat sebagai dokumen keluar.');
    }

    public function restoreExit(Request $request, ArchiveExit $exit): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $exit->loadMissing('item');
        if (! $exit->item) {
            abort(404);
        }
        Gate::authorize('edit', $exit->item);

        $validated = $request->validate([
            'archive_box_id' => ['nullable', 'integer', 'exists:archive_boxes,id'],
            'folder_id' => ['nullable', 'integer', 'exists:archive_folders,id'],
        ]);

        $restored = $this->exits->restoreExit(
            $unit,
            $exit,
            $request->user(),
            ! empty($validated['archive_box_id']) ? (int) $validated['archive_box_id'] : null,
            ! empty($validated['folder_id']) ? (int) $validated['folder_id'] : null
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $restored]);
        }

        return redirect()->route('elabel.dynamic.exits.index', ['state' => 'open'])->with('success', 'Arsip berhasil dipulihkan ke katalog aktif.');
    }

    // ===== MENU 28 · RIWAYAT AKTIVITAS UNIT =====

    public function activityIndex(Request $request, ArchiveActivityPresenter $presenter): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $user = $request->user();

        // Hitung ID item sensitif pada unit yang TIDAK diizinkan dilihat pengguna ini (O(1) kueri)
        $hiddenItemIds = ArchiveItem::query()
            ->where('unit_id', $unit->id)
            ->where('access_level', '!=', 'internal')
            ->whereDoesntHave('activeGrants', static function ($g) use ($user): void {
                $g->where('user_id', $user->id)
                    ->where('ability', 'view_metadata');
            })
            ->pluck('id');

        $query = ArchiveEvent::with('actor:id,name,email')
            ->where('unit_id', $unit->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

        if ($hiddenItemIds->isNotEmpty()) {
            $hiddenAttachmentIds = ArchiveAttachment::whereIn('archive_item_id', $hiddenItemIds)->pluck('id');
            $hiddenLoanIds = ArchiveLoan::whereIn('archive_item_id', $hiddenItemIds)->pluck('id');
            $hiddenMovementIds = ArchiveMovement::whereIn('archive_item_id', $hiddenItemIds)->pluck('id');
            $hiddenExitIds = ArchiveExit::whereIn('archive_item_id', $hiddenItemIds)->pluck('id');

            $query->where(static function ($q) use ($hiddenItemIds, $hiddenAttachmentIds, $hiddenLoanIds, $hiddenMovementIds, $hiddenExitIds): void {
                $q->whereNot(static function ($sub) use ($hiddenItemIds): void {
                    $sub->where('subject_type', ArchiveItem::class)
                        ->whereIn('subject_id', $hiddenItemIds);
                });

                if ($hiddenAttachmentIds->isNotEmpty()) {
                    $q->whereNot(static function ($sub) use ($hiddenAttachmentIds): void {
                        $sub->where('subject_type', ArchiveAttachment::class)
                            ->whereIn('subject_id', $hiddenAttachmentIds);
                    });
                }

                if ($hiddenLoanIds->isNotEmpty()) {
                    $q->whereNot(static function ($sub) use ($hiddenLoanIds): void {
                        $sub->where('subject_type', ArchiveLoan::class)
                            ->whereIn('subject_id', $hiddenLoanIds);
                    });
                }

                if ($hiddenMovementIds->isNotEmpty()) {
                    $q->whereNot(static function ($sub) use ($hiddenMovementIds): void {
                        $sub->where('subject_type', ArchiveMovement::class)
                            ->whereIn('subject_id', $hiddenMovementIds);
                    });
                }

                if ($hiddenExitIds->isNotEmpty()) {
                    $q->whereNot(static function ($sub) use ($hiddenExitIds): void {
                        $sub->where('subject_type', ArchiveExit::class)
                            ->whereIn('subject_id', $hiddenExitIds);
                    });
                }

                // Saring event ArchiveDossier & ArchiveInventory yang merujuk dokumen sensitif tersembunyi (aman terhadap SQL NULL)
                $q->where(static function ($sub) use ($hiddenItemIds): void {
                    $sub->whereNotIn('subject_type', [ArchiveDossier::class, ArchiveInventory::class])
                        ->orWhere(static function ($scopedQ) use ($hiddenItemIds): void {
                            $scopedQ->where(static function ($newQ) use ($hiddenItemIds): void {
                                $newQ->whereNull('new_data->archive_item_id')
                                    ->orWhereNotIn('new_data->archive_item_id', $hiddenItemIds);
                            })->where(static function ($oldQ) use ($hiddenItemIds): void {
                                $oldQ->whereNull('old_data->archive_item_id')
                                    ->orWhereNotIn('old_data->archive_item_id', $hiddenItemIds);
                            });
                        });
                });
            });
        }

        if ($request->filled('action')) {
            $query->where('action', (string) $request->query('action'));
        }
        if ($request->filled('actor_id')) {
            $query->where('actor_id', (int) $request->query('actor_id'));
        }
        if ($request->filled('date_from')) {
            $query->whereDate('occurred_at', '>=', (string) $request->query('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->whereDate('occurred_at', '<=', (string) $request->query('date_to'));
        }

        $events = $query->paginate(30)->withQueryString();

        // F01-R1: Saring payload lokasi lintas unit pada event box_location_updated sebelum dikirim ke HTML/JSON
        $this->sanitizeCrossUnitBoxLocationEvents($events->getCollection(), $unit);

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $events->total(), 'data' => $events->items()]);
        }

        return view('elabel.dynamic.operations.activity', [
            'unit' => $unit,
            'events' => $events,
            'rows' => $presenter->rows($events->getCollection(), $unit->id, $hiddenItemIds),
            'filters' => $request->only(['action', 'actor_id', 'date_from', 'date_to']),
        ]);
    }

    /**
     * Saring data lokasi lintas unit pada event box_location_updated (tanpa mengubah rekaman DB).
     *
     * @param  \Illuminate\Support\Collection<int, ArchiveEvent>  $events
     */
    private function sanitizeCrossUnitBoxLocationEvents(\Illuminate\Support\Collection $events, ArchiveUnit $unit): void
    {
        $locationEvents = $events->filter(static fn (ArchiveEvent $ev): bool => $ev->action === 'box_location_updated');
        if ($locationEvents->isEmpty()) {
            return;
        }

        $roomIds = [];
        $rackIds = [];
        foreach ($locationEvents as $ev) {
            foreach ([$ev->old_data, $ev->new_data] as $payload) {
                if (! is_array($payload)) {
                    continue;
                }
                if (! empty($payload['room_id'])) {
                    $roomIds[(int) $payload['room_id']] = true;
                }
                if (! empty($payload['rack_id'])) {
                    $rackIds[(int) $payload['rack_id']] = true;
                }
            }
        }

        $validRoomIds = empty($roomIds)
            ? []
            : ArchiveRoom::query()
                ->where('unit_id', $unit->id)
                ->whereIn('id', array_keys($roomIds))
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all();

        $validRackIds = empty($rackIds)
            ? []
            : ArchiveRack::query()
                ->whereIn('id', array_keys($rackIds))
                ->whereHas('room', static fn ($q) => $q->where('unit_id', $unit->id))
                ->pluck('id')
                ->map(static fn ($id): int => (int) $id)
                ->flip()
                ->all();

        $sanitizePayload = static function (mixed $payload) use ($validRoomIds, $validRackIds): mixed {
            if (! is_array($payload)) {
                return $payload;
            }

            $roomForeign = ! empty($payload['room_id']) && ! isset($validRoomIds[(int) $payload['room_id']]);
            $rackForeign = ! empty($payload['rack_id']) && ! isset($validRackIds[(int) $payload['rack_id']]);

            if (! $roomForeign && ! $rackForeign) {
                return $payload;
            }

            return array_merge($payload, [
                'rack_id' => null,
                'room_id' => null,
                'room_kode' => null,
                'rack_kode' => null,
                'shelf_no' => null,
                'lokasi_rak' => null,
                'location_inconsistent' => true,
            ]);
        };

        foreach ($locationEvents as $ev) {
            $ev->setAttribute('old_data', $sanitizePayload($ev->old_data));
            $ev->setAttribute('new_data', $sanitizePayload($ev->new_data));
        }
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
