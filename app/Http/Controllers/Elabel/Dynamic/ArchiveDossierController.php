<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\LinkArchiveDossierItemRequest;
use App\Http\Requests\Elabel\Dynamic\RequireArchiveDossierLockVersionRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveDossierEntryRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveDossierRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveDossierEntryRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveDossierRequest;
use App\Models\Elabel\Dynamic\ArchiveDossier;
use App\Models\Elabel\Dynamic\ArchiveDossierEntry;
use App\Models\Elabel\Dynamic\ArchiveItem;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Models\User;
use App\Services\Elabel\Dynamic\ArchiveDossierQuery;
use App\Services\Elabel\Dynamic\ArchiveDossierService;
use App\Services\Elabel\Dynamic\ArchiveDossierTemplateService;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/**
 * Controller Berkas Kegiatan Manual (Paket A6.1) pada Tab Menu 04 (Katalog Dokumen).
 *
 * Seluruh dokumen bersumber eksklusif dari archive_items milik unit pengelola aktif,
 * tanpa rujukan maupun ketergantungan pada katalog khusus.
 */
class ArchiveDossierController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveDossierQuery $query,
        private ArchiveDossierService $service,
        private ArchiveDossierTemplateService $templateService,
        private ArchiveFeatureFlag $features,
        private ArchiveSchemaReadiness $readiness
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature:dossier'),
            new Middleware('archive.schema:dossier'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveDossier::class, $unit]);

        $filters = $request->only(['q', 'tahun', 'status', 'completeness']);
        $dossiers = $this->query->paginateForUser($request->user(), $unit, $filters, 15);

        if ($request->expectsJson()) {
            $payload = $dossiers->getCollection()->map(static function (ArchiveDossier $dossier): array {
                /** @var array<string, mixed> $progress */
                $progress = $dossier->getAttribute('progress_summary') ?? [];

                return [
                    'id' => $dossier->id,
                    'unit_id' => $dossier->unit_id,
                    'kode' => $dossier->kode,
                    'nama' => $dossier->nama,
                    'tahun' => $dossier->tahun,
                    'status' => $dossier->status,
                    'status_label' => $dossier->statusLabel(),
                    'responsible_user' => $dossier->responsibleUser ? [
                        'id' => $dossier->responsibleUser->id,
                        'name' => $dossier->responsibleUser->name,
                    ] : null,
                    'progress' => $progress,
                    'created_at' => $dossier->created_at?->utc()->toIso8601String(),
                    'closed_at' => $dossier->closed_at?->utc()->toIso8601String(),
                ];
            })->all();

            return response()->json([
                'unit_id' => $unit->id,
                'total' => $dossiers->total(),
                'data' => $payload,
            ]);
        }

        $unitMembers = $this->eligibleUnitMembers($unit);
        $availableYears = $this->query->baseForUnit($unit)
            ->select('tahun')
            ->distinct()
            ->orderByDesc('tahun')
            ->pluck('tahun');

        $hasActiveFilters = collect($filters)->contains(
            static fn (mixed $v): bool => $v !== null && trim((string) $v) !== ''
        );

        $dossierTemplateEnabled = $this->features->isDossierTemplateUnitEnabled((int) $unit->id)
            && $this->readiness->isDossierTemplateReady();

        $activeTemplates = $dossierTemplateEnabled
            ? $this->templateService->activeTemplatesForUnit($unit)
                ->map(fn ($tpl): array => $this->templateService->formatPayload($tpl))
                ->values()
                ->all()
            : [];

        return view('elabel.dynamic.dossiers.index', [
            'unit' => $unit,
            'dossiers' => $dossiers,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'unitMembers' => $unitMembers,
            'availableYears' => $availableYears,
            'dossierTemplateEnabled' => $dossierTemplateEnabled,
            'activeTemplates' => $activeTemplates,
        ]);
    }

    public function store(StoreArchiveDossierRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveDossier::class, $unit]);

        try {
            $dossier = $this->service->create($unit, $request->validated(), $request->user());
        } catch (ConflictHttpException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }

            return redirect()
                ->route('elabel.dynamic.dossiers.index')
                ->withInput($request->except('_token'))
                ->withErrors(['template_lock_version' => $e->getMessage()])
                ->with('error', $e->getMessage());
        }

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatDossierPayload($dossier)], 201);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', "Berkas kegiatan {$dossier->kode} berhasil dibuat.");
    }

    public function show(Request $request, ArchiveDossier $dossier): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('view', $dossier);

        $detail = $this->query->presentDetail($request->user(), $unit, $dossier);
        $activities = $this->query->activityHistoryForUser($request->user(), $unit, $dossier, 30);

        if ($request->expectsJson()) {
            return response()->json([
                'data' => [
                    'id' => $dossier->id,
                    'unit_id' => $dossier->unit_id,
                    'kode' => $dossier->kode,
                    'nama' => $dossier->nama,
                    'tahun' => $dossier->tahun,
                    'keterangan' => $dossier->keterangan,
                    'status' => $dossier->status,
                    'status_label' => $dossier->statusLabel(),
                    'lock_version' => $dossier->lock_version,
                    'responsible_user' => $dossier->responsibleUser ? [
                        'id' => $dossier->responsibleUser->id,
                        'name' => $dossier->responsibleUser->name,
                    ] : null,
                    'creator' => $dossier->creator ? [
                        'id' => $dossier->creator->id,
                        'name' => $dossier->creator->name,
                    ] : null,
                    'closer' => $dossier->closer ? [
                        'id' => $dossier->closer->id,
                        'name' => $dossier->closer->name,
                    ] : null,
                    'created_at' => $dossier->created_at?->utc()->toIso8601String(),
                    'closed_at' => $dossier->closed_at?->utc()->toIso8601String(),
                    'progress' => $detail['progress'],
                    'entries' => $detail['entries'],
                    'can_close_full_scope' => $detail['can_close_full_scope'],
                    'activities' => $activities->map(static fn ($ev): array => [
                        'id' => $ev->id,
                        'action' => $ev->action,
                        'actor_name' => $ev->actor?->name,
                        'occurred_at' => $ev->occurred_at?->utc()->toIso8601String(),
                        'old_data' => $ev->old_data,
                        'new_data' => $ev->new_data,
                    ])->all(),
                ],
            ]);
        }

        $unitMembers = $this->eligibleUnitMembers($unit);
        $linkableItems = ! $dossier->isClosed()
            ? $this->query->searchLinkableItems($request->user(), $unit, $dossier, null, 25)
            : collect();
        $activityItems = $this->query->visibleActivityItemsForUser($request->user(), $unit, $activities);

        return view('elabel.dynamic.dossiers.show', [
            'unit' => $unit,
            'dossier' => $dossier,
            'progress' => $detail['progress'],
            'entries' => $detail['entries'],
            'canCloseFullScope' => $detail['can_close_full_scope'],
            'activities' => $activities,
            'activityItems' => $activityItems,
            'unitMembers' => $unitMembers,
            'linkableItems' => $linkableItems,
        ]);
    }

    public function update(UpdateArchiveDossierRequest $request, ArchiveDossier $dossier): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('update', $dossier);

        $updated = $this->service->update($unit, $dossier, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatDossierPayload($updated)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $updated)
            ->with('success', 'Informasi berkas kegiatan berhasil diperbarui.');
    }

    public function storeEntry(StoreArchiveDossierEntryRequest $request, ArchiveDossier $dossier): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageEntries', $dossier);

        $entry = $this->service->addEntry($unit, $dossier, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatEntryPayload($entry)], 201);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', 'Persyaratan dokumen berhasil ditambahkan.');
    }

    public function updateEntry(UpdateArchiveDossierEntryRequest $request, ArchiveDossier $dossier, ArchiveDossierEntry $entry): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageEntries', $dossier);

        $updated = $this->service->updateEntry($unit, $dossier, $entry, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatEntryPayload($updated)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', 'Persyaratan dokumen berhasil diperbarui.');
    }

    public function linkItem(LinkArchiveDossierItemRequest $request, ArchiveDossier $dossier, ArchiveDossierEntry $entry): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageEntries', $dossier);

        $validated = $request->validated();
        $linked = $this->service->linkItem(
            $unit,
            $dossier,
            $entry,
            (int) $validated['archive_item_id'],
            $request->user(),
            (int) $validated['lock_version']
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatEntryPayload($linked)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', 'Dokumen berhasil ditautkan pada persyaratan.');
    }

    public function unlinkItem(RequireArchiveDossierLockVersionRequest $request, ArchiveDossier $dossier, ArchiveDossierEntry $entry): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageEntries', $dossier);

        $lockVersion = (int) $request->validated()['lock_version'];
        $unlinked = $this->service->unlinkItem($unit, $dossier, $entry, $request->user(), $lockVersion);

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatEntryPayload($unlinked)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', 'Tautan dokumen berhasil dilepas tanpa menghapus dokumen sumber.');
    }

    /**
     * DELETE dossiers/{dossier}/entries/{entry}:
     * - Jika masih tertaut dokumen: melepas tautan (mempertahankan persyaratan & dokumen sumber).
     * - Jika belum tertaut & dikirim remove_slot=1: menghapus slot persyaratan kosong.
     */
    public function destroyEntry(RequireArchiveDossierLockVersionRequest $request, ArchiveDossier $dossier, ArchiveDossierEntry $entry): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('manageEntries', $dossier);

        $lockVersion = (int) $request->validated()['lock_version'];

        if ($request->boolean('remove_slot')) {
            $this->service->removeEmptyEntry($unit, $dossier, $entry, $request->user(), $lockVersion);

            if ($request->expectsJson()) {
                return response()->json(['message' => 'Persyaratan kosong berhasil dihapus.']);
            }

            return redirect()
                ->route('elabel.dynamic.dossiers.show', $dossier)
                ->with('success', 'Persyaratan kosong berhasil dihapus.');
        }

        $unlinked = $this->service->unlinkItem($unit, $dossier, $entry, $request->user(), $lockVersion);

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatEntryPayload($unlinked), 'message' => 'Tautan dokumen berhasil dilepas.']);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $dossier)
            ->with('success', 'Tautan dokumen berhasil dilepas tanpa menghapus dokumen sumber.');
    }

    public function searchItems(Request $request, ArchiveDossier $dossier): JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('view', $dossier);

        $keyword = (string) $request->query('q', '');
        $items = $this->query->searchLinkableItems($request->user(), $unit, $dossier, $keyword, 20);

        return response()->json([
            'data' => $items->map(static fn (ArchiveItem $item): array => [
                'id' => $item->id,
                'register_no' => $item->register_no,
                'nomor_dokumen' => $item->nomor_dokumen,
                'nama_dokumen' => $item->nama_dokumen,
                'tahun_dokumen' => $item->tahun_dokumen,
                'medium' => $item->medium,
                'type_name' => $item->archiveType?->nama,
            ])->all(),
        ]);
    }

    public function close(RequireArchiveDossierLockVersionRequest $request, ArchiveDossier $dossier): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $dossier->unit_id !== (int) $unit->id) {
            abort(403, 'Berkas kegiatan berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('close', $dossier);

        $lockVersion = (int) $request->validated()['lock_version'];
        $closed = $this->service->close($unit, $dossier, $request->user(), $lockVersion);

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->formatDossierPayload($closed)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossiers.show', $closed)
            ->with('success', "Berkas kegiatan {$closed->kode} berhasil ditutup dan dikunci.");
    }

    /**
     * @return Collection<int, User>
     */
    private function eligibleUnitMembers(ArchiveUnit $unit): Collection
    {
        return User::query()
            ->where(static function ($q) use ($unit): void {
                $q->where('role', UserRole::SUPERADMIN->value)
                    ->orWhereHas('archiveUnitMemberships', static function ($m) use ($unit): void {
                        $m->where('unit_id', $unit->id)->active();
                    });
            })
            ->orderBy('name')
            ->get(['id', 'name', 'email', 'role']);
    }

    /**
     * Daftar kolom eksplisit untuk respons JSON Berkas Kegiatan.
     *
     * @return array<string, mixed>
     */
    private function formatDossierPayload(ArchiveDossier $dossier): array
    {
        return [
            'id' => $dossier->id,
            'unit_id' => $dossier->unit_id,
            'kode' => $dossier->kode,
            'nama' => $dossier->nama,
            'tahun' => $dossier->tahun,
            'keterangan' => $dossier->keterangan,
            'responsible_user_id' => $dossier->responsible_user_id,
            'status' => $dossier->status,
            'status_label' => $dossier->statusLabel(),
            'lock_version' => $dossier->lock_version,
            'created_by' => $dossier->created_by,
            'closed_by' => $dossier->closed_by,
            'created_at' => $dossier->created_at?->utc()->toIso8601String(),
            'closed_at' => $dossier->closed_at?->utc()->toIso8601String(),
        ];
    }

    /**
     * Daftar kolom eksplisit untuk respons JSON persyaratan & tautan dokumen.
     * Tidak pernah menyertakan jalur storage (file_scan_pdf), isi berkas, maupun atribut teknis sensitif.
     *
     * @return array<string, mixed>
     */
    private function formatEntryPayload(ArchiveDossierEntry $entry): array
    {
        $item = $entry->relationLoaded('archiveItem') ? $entry->archiveItem : null;

        return [
            'id' => $entry->id,
            'dossier_id' => $entry->dossier_id,
            'expected_label' => $entry->expected_label,
            'required' => (bool) $entry->required,
            'sort_order' => (int) $entry->sort_order,
            'archive_item_id' => $entry->archive_item_id,
            'is_linked' => $entry->archive_item_id !== null,
            'item' => $item !== null ? [
                'id' => $item->id,
                'register_no' => $item->register_no,
                'nomor_dokumen' => $item->nomor_dokumen,
                'nama_dokumen' => $item->nama_dokumen,
                'tahun_dokumen' => $item->tahun_dokumen,
                'medium' => $item->medium,
                'lifecycle' => $item->lifecycle,
                'access_level' => $item->access_level,
                'type_name' => $item->relationLoaded('archiveType') ? $item->archiveType?->nama : null,
            ] : null,
        ];
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
