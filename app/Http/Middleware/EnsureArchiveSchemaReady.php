<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use App\Services\Elabel\Dynamic\ArchiveSchemaReadiness;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pemeriksaan kesiapan struktur database Arsip Bidang sebelum
 * route model binding maupun validasi database dijalankan.
 */
class EnsureArchiveSchemaReady
{
    public function __construct(
        private ArchiveSchemaReadiness $readiness,
        private ArchiveFeatureFlag $featureFlag
    ) {}

    public function handle(Request $request, Closure $next, string $stage = 'operational'): Response
    {
        if (! $this->featureFlag->isEnabled()) {
            return $next($request);
        }
        $missing = $stage === 'preparation'
            ? $this->readiness->missingForPreparation()
            : $this->readiness->missingForOperation();

        if (empty($missing)) {
            return $next($request);
        }

        $message = $stage === 'preparation'
            ? 'Struktur database persiapan Unit Pengelola Arsip (A2) belum tersedia. Jalankan migrasi yang diperlukan terlebih dahulu.'
            : 'Struktur database operasional Arsip Bidang (A2–A5) belum lengkap sehingga aktivasi atau operasi ini belum dapat dijalankan.';

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'missing' => $missing,
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Hindari redirect loop atau 500 bila persiapan unit juga belum tersedia
        $user = $request->user();
        if ($user && $user->role === UserRole::ADMIN_ARSIP) {
            if ($request->routeIs('elabel.dashboard')) {
                abort(Response::HTTP_SERVICE_UNAVAILABLE, $message);
            }

            return redirect()->route('elabel.dashboard')->with('error', $message);
        }

        if ($stage === 'operational' && $this->readiness->isPreparationReady() && ! $request->routeIs('elabel.dynamic.units.index')) {
            return redirect()->route('elabel.dynamic.units.index')->with('error', $message);
        }

        if (! $request->routeIs('elabel.dashboard')) {
            return redirect()->route('elabel.dashboard')->with('error', $message);
        }

        abort(Response::HTTP_SERVICE_UNAVAILABLE, $message);
    }
}
