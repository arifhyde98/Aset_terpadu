<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\PublishArchiveTypeVersionRequest;
use App\Models\Elabel\Dynamic\ArchiveType;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveTypeVersionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Controller Kategori Dinamis (Menu 08) dan Form Builder Berversi (Menu 31).
 */
class ArchiveFormBuilderController extends Controller implements HasMiddleware
{
    public function __construct(private ArchiveTypeVersionService $versionService) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('archive.feature'),
            new Middleware('role:superadmin,admin,admin_arsip'),
            new Middleware('archive.unit:required'),
        ];
    }

    public function categoriesIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)
            ->active()
            ->with('latestVersion')
            ->withCount(['items', 'boxes'])
            ->orderBy('nama')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $types]);
        }

        return view('elabel.dynamic.categories.index', compact('unit', 'types'));
    }

    public function formsIndex(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $types = ArchiveType::forUnit($unit->id)
            ->with(['latestVersion', 'versions'])
            ->withCount(['items', 'boxes'])
            ->orderBy('nama')
            ->get();

        if ($request->expectsJson()) {
            return response()->json(['unit_id' => $unit->id, 'data' => $types]);
        }

        return view('elabel.dynamic.forms.index', compact('unit', 'types'));
    }

    public function publishVersion(PublishArchiveTypeVersionRequest $request, ArchiveType $type): RedirectResponse|JsonResponse
    {
        Gate::authorize('publishVersion', $type);

        $unit = $this->activeUnit($request);
        if ((int) $type->unit_id !== (int) $unit->id) {
            abort(403, 'Jenis arsip tidak termasuk dalam unit pengelola aktif Anda.');
        }

        $version = $this->versionService->publishVersion(
            $type,
            $request->validated()['schema_fields'],
            $request->user()
        );

        if ($request->expectsJson()) {
            return response()->json(['data' => $version], 201);
        }

        return redirect()
            ->route('elabel.dynamic.forms.index')
            ->with('success', "Versi formulir v{$version->version} untuk {$type->nama} berhasil diterbitkan.");
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
