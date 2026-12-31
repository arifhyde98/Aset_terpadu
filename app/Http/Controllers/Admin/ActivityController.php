<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\Admin\ActivityDetailRequest;
use App\Http\Requests\Admin\ActivityIndexRequest;
use App\Services\ActivityHistoryPresenter;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

/**
 * Controller tipis untuk Riwayat Aktivitas Terpadu (Tahap 1A).
 *
 * Akses dibatasi khusus Superadmin. Penghapusan riwayat dinonaktifkan
 * sementara untuk mencegah penghapusan lintas modul pada tabel activities.
 */
class ActivityController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ActivityLogService $activityLogService,
        private readonly ActivityHistoryPresenter $presenter
    ) {}

    /**
     * Mendapatkan middleware yang ditugaskan ke controller ini.
     *
     * @return array<int, Middleware>
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin'),
        ];
    }

    /**
     * Menampilkan daftar riwayat aktivitas sistem terpaginasi dari database.
     */
    public function index(ActivityIndexRequest $request): View
    {
        $selectedModule = $request->selectedModule();
        $search = $request->searchTerm();
        $page = $request->currentPage();

        $queryParams = array_filter([
            'module' => $selectedModule !== 'all' ? $selectedModule : null,
            'search' => $search !== '' ? $search : null,
        ], static fn ($value) => $value !== null);

        $result = $this->activityLogService->getPaginatedActivities(
            selectedModule: $selectedModule,
            search: $search,
            page: $page,
            path: $request->url(),
            queryParams: $queryParams,
            perPage: ActivityLogService::PER_PAGE
        );

        $this->presenter->present($result['activities']->items());

        return view('activities.index', [
            'activities' => $result['activities'],
            'modules' => $result['modules'],
            'selectedModule' => $selectedModule,
            'counts' => $result['counts'],
            'search' => $search,
            'unavailableSources' => $result['unavailable_sources'],
            'searchWarning' => $result['search_warning'] ?? null,
        ]);
    }

    /**
     * Mengambil detail satu record aktivitas yang telah disanitasi dari server.
     */
    public function show(ActivityDetailRequest $request, string $source, string $id): JsonResponse
    {
        $headers = [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];

        $detail = $this->activityLogService->findDetail(
            $request->source(),
            $request->recordId()
        );

        if ($detail === null) {
            return response()->json([
                'message' => 'Data aktivitas tidak ditemukan.',
            ], 404, $headers);
        }

        $row = (object) $detail;
        $this->presenter->present([$row]);

        return response()->json([
            'data' => (array) $row,
        ], 200, $headers);
    }

    /**
     * Menonaktifkan penghapusan riwayat aktivitas selama Tahap 1A.
     *
     * Tidak melakukan operasi tulis, hapus, atau truncate apa pun.
     */
    public function clear(Request $request): JsonResponse
    {
        $message = 'Penghapusan riwayat aktivitas dinonaktifkan sementara untuk menjaga integritas audit lintas modul.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
            ], 403, [
                'Cache-Control' => 'private, no-store, max-age=0',
                'Pragma' => 'no-cache',
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        abort(403, $message);
    }
}
