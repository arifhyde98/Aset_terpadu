<?php

namespace App\Http\Controllers\Elabel\Dynamic;

use App\Http\Controllers\Controller;
use App\Http\Requests\Elabel\Dynamic\UpdateArchiveStorageSettingRequest;
use App\Models\Elabel\Dynamic\ArchiveUnit;
use App\Services\Elabel\Dynamic\ArchiveStorageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Controller Konfigurasi Penyimpanan per Unit (Menu 32).
 */
class ArchiveStorageSettingController extends Controller implements HasMiddleware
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

    public function index(Request $request): View|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $setting = $this->storage->getSettingsForUnit($unit);
        $systemMaxUploadBytes = (int) config('archives.storage.max_upload_bytes', 20 * 1024 * 1024);

        if ($request->expectsJson()) {
            return response()->json([
                'unit_id' => $unit->id,
                'data' => $setting,
                'system_max_upload_bytes' => $systemMaxUploadBytes,
            ]);
        }

        return view('elabel.dynamic.settings.storage', compact('unit', 'setting', 'systemMaxUploadBytes'));
    }

    public function update(UpdateArchiveStorageSettingRequest $request): RedirectResponse|JsonResponse
    {
        $unit = $this->activeUnit($request);
        $setting = $this->storage->updateSettings($unit, $request->validated(), $request->user());

        if ($request->expectsJson()) {
            return response()->json(['data' => $setting]);
        }

        return redirect()
            ->route('elabel.dynamic.storage-settings.index')
            ->with('success', "Konfigurasi penyimpanan unit {$unit->nama} berhasil diperbarui.");
    }

    private function activeUnit(Request $request): ArchiveUnit
    {
        /** @var ArchiveUnit $unit */
        $unit = $request->attributes->get('archive_unit');

        return $unit;
    }
}
