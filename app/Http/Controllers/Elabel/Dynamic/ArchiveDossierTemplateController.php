<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\DeactivateArchiveDossierTemplateRequest;
use App\Http\Requests\Elabel\Dynamic\StoreArchiveDossierTemplateRequest;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveDossierTemplateRequest;
use App\Models\Elabel\Dynamic\ArchiveDossierTemplate;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveDossierTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Controller Pengelolaan Templat Berkas Kegiatan (Paket A6.2).
 *
 * Berada di bawah Menu 04 -> Berkas Kegiatan tanpa menambah menu utama sidebar baru.
 * Seluruh operasi dipagari sakelar fitur independen A6.2, kesiapan skema A6.2,
 * isolasi unit pengelola aktif, policy Arsip Bidang, dan optimistic locking.
 */
class ArchiveDossierTemplateController extends Controller implements HasMiddleware
{
    public function __construct(
        private ArchiveDossierTemplateService $service
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature:dossier_template'),
            new Middleware('archive.schema:dossier_template'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('viewAny', [ArchiveDossierTemplate::class, $unit]);

        $filters = [
            'q' => $request->query('q'),
            'status' => $request->query('status', 'active'),
        ];

        $templates = $this->service->paginateForUnit($unit, $filters, 15);

        if ($request->expectsJson()) {
            $payload = $templates->getCollection()
                ->map(fn (ArchiveDossierTemplate $tpl): array => $this->service->formatPayload($tpl))
                ->all();

            return response()->json([
                'unit_id' => $unit->id,
                'total' => $templates->total(),
                'data' => $payload,
            ]);
        }

        $totalUnitTemplates = ArchiveDossierTemplate::query()
            ->where('unit_id', $unit->id)
            ->count();

        $hasActiveFilters = trim((string) ($filters['q'] ?? '')) !== ''
            || (($filters['status'] ?? 'active') !== 'active');

        $templatePayloads = $templates->getCollection()
            ->mapWithKeys(fn (ArchiveDossierTemplate $tpl): array => [$tpl->id => $this->service->formatPayload($tpl)])
            ->all();

        // Pemulihan target edit templat hanya bila sesuai unit aktif & templat aktif
        $editRecoveryTemplate = null;
        if (
            old('_form_context') === 'edit_template'
            && (string) old('_archive_unit_id', '') === (string) $unit->id
            && is_numeric(old('_form_template_id'))
        ) {
            $targetId = (int) old('_form_template_id');
            $targetModel = ArchiveDossierTemplate::query()
                ->where('unit_id', $unit->id)
                ->where('active', true)
                ->whereKey($targetId)
                ->with('items')
                ->first();
            if ($targetModel) {
                $editRecoveryTemplate = $this->service->formatPayload($targetModel);
                $templatePayloads[$targetModel->id] = $editRecoveryTemplate;
            }
        }

        return view('elabel.dynamic.dossier-templates.index', [
            'unit' => $unit,
            'templates' => $templates,
            'templatePayloads' => $templatePayloads,
            'editRecoveryTemplate' => $editRecoveryTemplate,
            'filters' => $filters,
            'hasActiveFilters' => $hasActiveFilters,
            'totalUnitTemplates' => $totalUnitTemplates,
        ]);
    }

    public function show(Request $request, ArchiveDossierTemplate $template): JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $template->unit_id !== (int) $unit->id) {
            abort(403, 'Templat berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('view', $template);

        $consistent = $this->service->loadConsistent($template);

        return response()->json([
            'data' => $this->service->formatPayload($consistent),
        ]);
    }

    public function store(StoreArchiveDossierTemplateRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        Gate::authorize('create', [ArchiveDossierTemplate::class, $unit]);

        $template = $this->service->create($unit, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->service->formatPayload($template)], 201);
        }

        return redirect()
            ->route('elabel.dynamic.dossier-templates.index')
            ->with('success', "Templat {$template->kode} ({$template->nama}) berhasil dibuat.");
    }

    public function update(UpdateArchiveDossierTemplateRequest $request, ArchiveDossierTemplate $template): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $template->unit_id !== (int) $unit->id) {
            abort(403, 'Templat berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('update', $template);

        $updated = $this->service->update($unit, $template, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $this->service->formatPayload($updated)]);
        }

        return redirect()
            ->route('elabel.dynamic.dossier-templates.index')
            ->with('success', "Templat {$updated->kode} berhasil diperbarui.");
    }

    public function deactivate(DeactivateArchiveDossierTemplateRequest $request, ArchiveDossierTemplate $template): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        if ((int) $template->unit_id !== (int) $unit->id) {
            abort(403, 'Templat berada di luar unit pengelola aktif Anda.');
        }

        Gate::authorize('deactivate', $template);

        $deactivated = $this->service->deactivate(
            $unit,
            $template,
            $request->user(),
            $request->validated('lock_version')
        );

        if ($request->expectsJson()) {
            return response()->json([
                'message' => 'Templat berhasil dinonaktifkan. Berkas kegiatan yang sudah dibuat tetap utuh.',
                'data' => $this->service->formatPayload($deactivated),
            ]);
        }

        return redirect()
            ->route('elabel.dynamic.dossier-templates.index')
            ->with('success', "Templat {$deactivated->kode} berhasil dinonaktifkan. Berkas kegiatan yang sudah dibuat tetap utuh.");
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit|null $unit */
        $unit = $request->attributes->get('archive_unit');
        if (! $unit instanceof ArchiveUnit) {
            abort(403, 'Unit pengelola arsip aktif tidak ditemukan.');
        }

        return $unit;
    }
}
