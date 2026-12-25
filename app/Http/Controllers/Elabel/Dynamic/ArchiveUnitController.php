<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\SelectActiveArchiveUnitRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveUnitRequest;
use App\Http\Requests\Elabel\Dynamic\SyncArchiveUnitMembersRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveUnitRequest;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\Opd;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveUnitContext;
use App\Services\Elabel\Dynamic\ArchiveUnitService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Controller pengelolaan Unit Pengelola Arsip (Menu 29), penugasan anggota,
 * dan pemilihan unit aktif pengguna.
 */
class ArchiveUnitController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveUnitService $unitService,
        private ArchiveUnitContext $unitContext
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature'),
            new Middleware('role:superadmin', except: ['selectActiveUnit']),
            new Middleware('role:superadmin,admin,admin_arsip', only: ['selectActiveUnit']),
        ];
    }

    public function index(): View
    {
        Gate::authorize('viewAny', ArchiveUnit::class);

        $units = ArchiveUnit::with(['opd', 'activeMemberships.user'])
            ->orderBy('nama')
            ->get();

        $opds = Opd::orderBy('nama')->get(['id', 'nama']);
        $eligibleUsers = User::whereIn('role', [UserRole::ADMIN->value, UserRole::ADMIN_ARSIP->value])
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);

        return view('elabel.dynamic.units.index', compact('units', 'opds', 'eligibleUsers'));
    }

    public function store(StoreArchiveUnitRequest $request): RedirectResponse|JsonResponse
    {
        Gate::authorize('create', ArchiveUnit::class);

        $unit = $this->unitService->createUnit($request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $unit->load('opd')], 201);
        }

        return redirect()
            ->route('elabel.dynamic.units.index')
            ->with('success', "Unit pengelola arsip {$unit->nama} berhasil ditambahkan.");
    }

    public function update(UpdateArchiveUnitRequest $request, ArchiveUnit $unit): RedirectResponse|JsonResponse
    {
        Gate::authorize('update', $unit);

        $updated = $this->unitService->updateUnit($unit, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $updated]);
        }

        return redirect()
            ->route('elabel.dynamic.units.index')
            ->with('success', "Unit pengelola arsip {$updated->nama} berhasil diperbarui.");
    }

    public function members(Request $request, ArchiveUnit $unit): JsonResponse
    {
        Gate::authorize('manageMembers', $unit);

        $members = $unit->memberships()
            ->with('user:id,name,email,role')
            ->orderByRaw('revoked_at IS NOT NULL')
            ->orderByDesc('assigned_at')
            ->get()
            ->map(static fn ($m): array => [
                'id' => $m->id,
                'user_id' => $m->user_id,
                'name' => $m->user?->name,
                'email' => $m->user?->email,
                'role' => $m->user?->role?->value,
                'assigned_at' => $m->assigned_at?->toIso8601String(),
                'revoked_at' => $m->revoked_at?->toIso8601String(),
                'active' => $m->revoked_at === null,
            ]);

        return response()->json([
            'unit' => [
                'id' => $unit->id,
                'kode' => $unit->kode,
                'nama' => $unit->nama,
            ],
            'members' => $members,
        ]);
    }

    public function syncMembers(SyncArchiveUnitMembersRequest $request, ArchiveUnit $unit): RedirectResponse|JsonResponse
    {
        Gate::authorize('manageMembers', $unit);

        $result = $this->unitService->syncMembers($unit, $request->validated()['user_ids'], $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $result]);
        }

        return redirect()
            ->route('elabel.dynamic.units.index')
            ->with('success', "Penugasan anggota untuk unit {$unit->nama} berhasil diperbarui.");
    }

    public function activate(Request $request, ArchiveUnit $unit): RedirectResponse|JsonResponse
    {
        Gate::authorize('activate', $unit);

        $result = $this->unitService->activateUnit($unit, $request->user());
        $activatedUnit = $result['unit'];
        $already = $result['already_activated'];

        if ($request->expectsJson()) {
            return response()->json([
                'data' => $activatedUnit,
                'already_activated' => $already,
            ]);
        }

        $message = $already
            ? "Unit pengelola arsip {$activatedUnit->nama} sudah aktif sebelumnya."
            : "Unit pengelola arsip {$activatedUnit->nama} berhasil diaktivasi.";

        return redirect()
            ->route('elabel.dynamic.units.index')
            ->with($already ? 'info' : 'success', $message);
    }

    public function selectActiveUnit(SelectActiveArchiveUnitRequest $request): RedirectResponse|JsonResponse
    {
        $unitId = (int) $request->validated()['unit_id'];
        $selected = $this->unitContext->setActiveUnit($request, $request->user(), $unitId);
        $redirectRoute = $this->resolveUnitDashboardRedirectRoute($request);

        if (! $selected) {
            $message = 'Anda tidak memiliki penugasan aktif pada unit pengelola arsip yang dipilih.';

            if ($request->expectsJson()) {
                return response()->json(['message' => $message], 403);
            }

            return redirect()->route($redirectRoute)->with('error', $message);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'unit_id' => $selected->id,
                    'kode' => $selected->kode,
                    'nama' => $selected->nama,
                ],
            ]);
        }

        return redirect()
            ->route($redirectRoute)
            ->with('success', "Unit aktif beralih ke {$selected->nama}.");
    }

    private function resolveUnitDashboardRedirectRoute(Request $request): string
    {
        $previousPath = (string) parse_url((string) url()->previous(), PHP_URL_PATH);
        if (str_contains($previousPath, '/elabel/dynamic/dashboard')) {
            return 'elabel.dynamic.dashboard';
        }

        if ($request->user() && $request->user()->role !== \App\Enums\UserRole::ADMIN_ARSIP) {
            return 'elabel.dynamic.dashboard';
        }

        return 'elabel.dashboard';
    }
}
