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
        $missing = match ($stage) {
            'preparation' => $this->readiness->missingForPreparation(),
            'dossier' => array_values(array_unique(array_merge(
                $this->readiness->missingForOperation(),
                $this->readiness->missingForDossier()
            ))),
            'dossier_template' => array_values(array_unique(array_merge(
                $this->readiness->missingForOperation(),
                $this->readiness->missingForDossier(),
                $this->readiness->missingForDossierTemplate()
            ))),
            'inventory' => array_values(array_unique(array_merge(
                $this->readiness->missingForOperation(),
                $this->readiness->missingForInventory()
            ))),
            'batch' => array_values(array_unique(array_merge(
                $this->readiness->missingForOperation(),
                $this->readiness->missingForBatch()
            ))),
            'retention' => array_values(array_unique(array_merge(
                $this->readiness->missingForOperation(),
                $this->readiness->missingForRetention()
            ))),
            default => $this->readiness->missingForOperation(),
        };

        if (empty($missing)) {
            return $next($request);
        }

        $message = match ($stage) {
            'preparation' => 'Struktur database persiapan Unit Pengelola Arsip (A2) belum tersedia. Jalankan migrasi yang diperlukan terlebih dahulu.',
            'dossier' => 'Struktur database Berkas Kegiatan (A6.1) belum tersedia. Jalankan migrasi A6.1 terlebih dahulu sebelum menggunakan fitur ini.',
            'dossier_template' => 'Struktur database Templat Berkas Kegiatan (A6.2) belum tersedia. Jalankan migrasi A6.2 terlebih dahulu sebelum menggunakan fitur ini.',
            'inventory' => 'Struktur database Stock Opname (A6.3) belum tersedia. Jalankan migrasi A6.3 terlebih dahulu sebelum menggunakan fitur ini.',
            'batch' => 'Struktur database Batch & Impor Massal (A7.1) belum tersedia. Jalankan migrasi A7.1 terlebih dahulu sebelum menggunakan fitur ini.',
            'retention' => 'Struktur database Retensi & Penyusutan JRA (A8) belum tersedia. Jalankan migrasi A8 terlebih dahulu sebelum menggunakan fitur ini.',
            default => 'Struktur database operasional Arsip Bidang (A2–A5) belum lengkap sehingga aktivasi atau operasi ini belum dapat dijalankan.',
        };

        if ($request->expectsJson()) {
            return response()->json([
                'message' => $message,
                'missing' => $missing,
            ], Response::HTTP_SERVICE_UNAVAILABLE);
        }

        // Untuk tahap A8, arahkan kembali ke Form Builder bila operasional A0-A5 sudah siap
        if ($stage === 'retention' && $this->readiness->isOperationalReady()) {
            return redirect()->route('elabel.dynamic.forms.index')->with('error', $message);
        }

        // Untuk tahap A7.1, arahkan kembali ke katalog dokumen A0-A5 bila operasional A0-A5 sudah siap
        if ($stage === 'batch' && $this->readiness->isOperationalReady()) {
            return redirect()->route('elabel.dynamic.catalog.index')->with('error', $message);
        }

        // Untuk tahap A6.3, arahkan kembali ke Manajemen Box bila operasional A0-A5 sudah siap
        if ($stage === 'inventory' && $this->readiness->isOperationalReady()) {
            return redirect()->route('elabel.dynamic.unit-boxes.index')->with('error', $message);
        }

        // Untuk tahap A6.2, arahkan kembali ke daftar Berkas Kegiatan bila skema A6.1 sudah siap
        if ($stage === 'dossier_template' && $this->readiness->isDossierReady()) {
            return redirect()->route('elabel.dynamic.dossiers.index')->with('error', $message);
        }

        // Untuk tahap A6.1, arahkan kembali ke katalog dokumen A0-A5 bila operasional A0-A5 sudah siap
        if ($stage === 'dossier' && $this->readiness->isOperationalReady()) {
            return redirect()->route('elabel.dynamic.catalog.index')->with('error', $message);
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
