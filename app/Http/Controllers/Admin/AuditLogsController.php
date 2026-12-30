<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Services\ActivityLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

/**
 * Penampil log legacy SIPAT yang dikonsolidasikan ke Riwayat Aktivitas Terpadu (Tahap 1B B1.4).
 *
 * - Akses dibatasi khusus Superadmin.
 * - Daftar dialihkan ke activities.index?module=sipat tanpa pencarian payload mentah.
 * - Detail menggunakan kembali ActivityLogService dengan sumber terkunci audit_logs.
 */
class AuditLogsController extends Controller implements HasMiddleware
{
    public function __construct(
        private readonly ActivityLogService $activityLogService
    ) {}

    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('role:superadmin'),
        ];
    }

    public function index(Request $request): RedirectResponse
    {
        $params = ['module' => 'sipat'];
        $search = trim((string) $request->query('search', ''));
        if ($search !== '') {
            $params['search'] = mb_substr($search, 0, 200, 'UTF-8');
        }

        return redirect()
            ->route('activities.index', $params)
            ->withHeaders($this->privateNoStoreHeaders());
    }

    public function show(Request $request, string $id): JsonResponse
    {
        $headers = $this->privateNoStoreHeaders();

        if (!preg_match('/^[1-9][0-9]*$/', $id)) {
            return response()->json([
                'message' => 'ID aktivitas harus berupa bilangan bulat positif.',
            ], 422, $headers);
        }

        $detail = $this->activityLogService->findDetail(
            ActivityLogService::SOURCE_AUDIT_LOGS,
            (int) $id
        );

        if ($detail === null) {
            return response()->json([
                'message' => 'Data aktivitas tidak ditemukan.',
            ], 404, $headers);
        }

        return response()->json([
            'data' => $detail,
        ], 200, $headers);
    }

    /**
     * @return array<string, string>
     */
    private function privateNoStoreHeaders(): array
    {
        return [
            'Cache-Control' => 'private, no-store, max-age=0',
            'Pragma' => 'no-cache',
            'X-Content-Type-Options' => 'nosniff',
        ];
    }
}
