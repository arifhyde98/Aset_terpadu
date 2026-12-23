<?php

namespace App\Http\Middleware;

use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pembatas rute baru Manajemen Arsip Bidang berdasarkan sakelar fitur.
 *
 * Kondisi fitur sengaja dipisahkan dari pemeriksaan izin pengguna (CheckRole/Policy).
 */
class EnsureArchiveFeatureEnabled
{
    public function __construct(private ArchiveFeatureFlag $features) {}

    public function handle(Request $request, Closure $next, string $feature = 'core'): Response
    {
        $enabled = $feature === 'dossier'
            ? $this->features->isDossierEnabled()
            : $this->features->isEnabled();

        if (! $enabled) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => $feature === 'dossier'
                        ? 'Fitur Berkas Kegiatan Arsip Bidang belum diaktifkan.'
                        : 'Fitur Manajemen Arsip Bidang belum diaktifkan.',
                ], Response::HTTP_NOT_FOUND);
            }

            abort(Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
