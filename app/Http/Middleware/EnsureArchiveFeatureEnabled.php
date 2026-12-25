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
        $enabled = match ($feature) {
            'dossier' => $this->features->isDossierEnabled(),
            'dossier_template' => $this->features->isDossierTemplateEnabled(),
            'inventory' => $this->features->isInventoryEnabled(),
            'batch' => $this->features->isBatchEnabled(),
            'reports' => $this->features->isReportsEnabled(),
            'retention' => $this->features->isRetentionEnabled(),
            default => $this->features->isEnabled(),
        };

        if (! $enabled) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => match ($feature) {
                        'dossier' => 'Fitur Berkas Kegiatan Arsip Bidang belum diaktifkan.',
                        'dossier_template' => 'Fitur Templat Berkas Kegiatan Arsip Bidang belum diaktifkan.',
                        'inventory' => 'Fitur Stock Opname Arsip Bidang belum diaktifkan.',
                        'batch' => 'Fitur Impor Massal & Batch Arsip Bidang belum diaktifkan.',
                        'reports' => 'Fitur Laporan Terpadu Arsip Bidang belum diaktifkan.',
                        'retention' => 'Fitur Retensi & Tinjauan Penyusutan Arsip (JRA) belum diaktifkan.',
                        default => 'Fitur Manajemen Arsip Bidang belum diaktifkan.',
                    },
                ], Response::HTTP_NOT_FOUND);
            }

            abort(Response::HTTP_NOT_FOUND);
        }

        return $next($request);
    }
}
