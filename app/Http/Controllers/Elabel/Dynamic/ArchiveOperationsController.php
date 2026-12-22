<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Models\Elabel\Dynamic\ArchiveBox;
use App\Models\Elabel\Dynamic\ArchiveEvent;
use App\Models\Elabel\Dynamic\ArchiveExit;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveLoan;
use App\Models\Elabel\Dynamic\ArchiveMovement;
use App\Models\Elabel\Dynamic\ArchiveUnit;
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
        $records = ArchiveMovement::with(['item', 'fromBox', 'toBox', 'fromFolder', 'toFolder', 'actor'])
            ->whereHas('item', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderByDesc('moved_at')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $records->items()]);
        }

        $items = $this->catalog->visibleTo($request->user(), $unit)
            ->where('medium', '!=', 'elektronik')
            ->where('lifecycle', '!=', 'keluar')
            ->orderByDesc('id')
            ->get(['id', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'archive_box_id']);
        $boxes = ArchiveBox::forUnit($unit->id)->where('active', true)->orderBy('nomor_box')->get();

        return view('elabel.dynamic.operations.movements', compact('unit', 'records', 'items', 'boxes'));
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
        $query = ArchiveLoan::with(['item', 'approver', 'returner'])
            ->whereHas('item', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderByDesc('id');

        if ($request->filled('jenis_layanan')) {
            $query->where('jenis_layanan', (string) $request->query('jenis_layanan'));
        }
        if ($request->filled('status')) {
            $query->where('status_persetujuan', (string) $request->query('status'));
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

        $items = $this->catalog->visibleTo($request->user(), $unit)
            ->where('lifecycle', '!=', 'keluar')
            ->orderByDesc('id')
            ->get(['id', 'register_no', 'nomor_dokumen', 'nama_dokumen', 'medium']);

        return view('elabel.dynamic.operations.services', [
            'unit' => $unit,
            'loans' => $loans,
            'items' => $items,
            'filters' => $request->only(['jenis_layanan', 'status', 'date_from', 'date_to']),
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
        $approved = $this->loans->approve($unit, $loan, $request->user(), $request->input('catatan_admin'));

        if ($request->expectsJson()) {
            return response()->json(['data' => $approved]);
        }

        return redirect()->back()->with('success', 'Permohonan layanan arsip berhasil disetujui.');
    }

    public function servicesReject(Request $request, ArchiveLoan $loan): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $rejected = $this->loans->reject($unit, $loan, $request->user(), $request->input('catatan_admin'));

        if ($request->expectsJson()) {
            return response()->json(['data' => $rejected]);
        }

        return redirect()->back()->with('warning', 'Permohonan layanan arsip ditolak.');
    }

    public function returnsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $activeLoans = ArchiveLoan::with(['item.box', 'approver'])
            ->where('jenis_layanan', 'pinjam_fisik')
            ->where('status_persetujuan', 'approved')
            ->whereHas('item', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderBy('due_on')
            ->paginate(25)
            ->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $activeLoans->items()]);
        }

        return view('elabel.dynamic.operations.returns', compact('unit', 'activeLoans'));
    }

    public function servicesReturned(Request $request, ArchiveLoan $loan): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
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
        $query = ArchiveExit::with(['item', 'exiter', 'restorer'])
            ->whereHas('item', static fn ($q) => $q->where('unit_id', $unit->id))
            ->orderByDesc('exited_at');

        if ($request->query('state') === 'open') {
            $query->open();
        }

        $exits = $query->paginate(25)->withQueryString();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $exits->total(), 'data' => $exits->items()]);
        }

        $boxes = ArchiveBox::forUnit($unit->id)->where('active', true)->orderBy('nomor_box')->get();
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

    public function activityIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $query = ArchiveEvent::with('actor:id,name,email')
            ->where('unit_id', $unit->id)
            ->orderByDesc('occurred_at')
            ->orderByDesc('id');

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

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'total' => $events->total(), 'data' => $events->items()]);
        }

        return view('elabel.dynamic.operations.activity', [
            'unit' => $unit,
            'events' => $events,
            'filters' => $request->only(['action', 'actor_id', 'date_from', 'date_to']),
        ]);
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
