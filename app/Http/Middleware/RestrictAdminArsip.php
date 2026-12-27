<?php

namespace App\Http\Middleware;

use App\Enums\UserRole;
use App\Services\Elabel\Dynamic\ArchiveEventLogger;
use App\Services\Elabel\Dynamic\ArchiveFeatureFlag;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware pembatas lintas modul khusus untuk peran Admin Arsip.
 *
 * Tidak mengubah perilaku role Superadmin, Admin Aset, OPD, KPB, maupun tamu.
 * Untuk Admin Arsip, hanya mengizinkan rute akun yang diperlukan, logout,
 * dashboard arsip terbatas, pemilihan unit aktif, dan fungsi arsip dinamis yang diizinkan.
 */
class RestrictAdminArsip
{
    /**
     * Rute akun dasar yang selalu diizinkan untuk Admin Arsip.
     *
     * @var array<int, string>
     */
    private const ALLOWED_ACCOUNT_ROUTES = [
        'logout',
        'profile.index',
        'profile.update',
        'settings.admin-template',
    ];

    /**
     * Rute arsip bidang yang diizinkan untuk Admin Arsip saat fitur aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_ARCHIVE_ROUTES = [
        'elabel.dashboard',
        'elabel.dynamic.dashboard',
        'elabel.dynamic.active-unit',
        'elabel.dynamic.categories.index',
        'elabel.dynamic.rooms.index',
        'elabel.dynamic.rooms.store',
        'elabel.dynamic.rooms.update',
        'elabel.dynamic.rooms.destroy',
        'elabel.dynamic.racks.index',
        'elabel.dynamic.racks.store',
        'elabel.dynamic.racks.update',
        'elabel.dynamic.unit-boxes.index',
        'elabel.dynamic.unit-boxes.store',
        'elabel.dynamic.unit-boxes.location',
        'elabel.dynamic.folders.index',
        'elabel.dynamic.folders.store',
        'elabel.dynamic.folders.update',
        'elabel.dynamic.labels.index',
        'elabel.dynamic.labels.print-single',
        'elabel.dynamic.labels.print-batch',
        'elabel.dynamic.forms.index',
        'elabel.dynamic.forms.types.store',
        'elabel.dynamic.types.versions.store',
        'elabel.dynamic.storage-settings.index',
        'elabel.dynamic.storage-settings.update',
        'elabel.dynamic.register.create',
        'elabel.dynamic.register.store',
        'elabel.dynamic.catalog.index',
        'elabel.dynamic.catalog.search',
        'elabel.dynamic.catalog.export',
        'elabel.dynamic.catalog.show',
        'elabel.dynamic.catalog.update',
        'elabel.dynamic.items.versions.index',
        'elabel.dynamic.items.versions.store',
        'elabel.dynamic.items.versions.download',
        'elabel.dynamic.items.versions.preview',
        'elabel.dynamic.items.grants.sync',
        'elabel.dynamic.movements.index',
        'elabel.dynamic.movements.store',
        'elabel.dynamic.services.index',
        'elabel.dynamic.services.store',
        'elabel.dynamic.services.approve',
        'elabel.dynamic.services.reject',
        'elabel.dynamic.returns.index',
        'elabel.dynamic.services.returned',
        'elabel.dynamic.exits.index',
        'elabel.dynamic.items.exit',
        'elabel.dynamic.exits.restore',
        'elabel.dynamic.reports.activity',
    ];

    /**
     * Rute sub-fitur Berkas Kegiatan (A6.1) yang diizinkan untuk Admin Arsip saat A6.1 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_DOSSIER_ROUTES = [
        'elabel.dynamic.dossiers.index',
        'elabel.dynamic.dossiers.store',
        'elabel.dynamic.dossiers.show',
        'elabel.dynamic.dossiers.update',
        'elabel.dynamic.dossiers.entries.store',
        'elabel.dynamic.dossiers.entries.update',
        'elabel.dynamic.dossiers.entries.destroy',
        'elabel.dynamic.dossiers.entries.link',
        'elabel.dynamic.dossiers.entries.unlink',
        'elabel.dynamic.dossiers.search-items',
        'elabel.dynamic.dossiers.close',
    ];

    /**
     * Rute sub-fitur Templat Berkas Kegiatan (A6.2) yang diizinkan untuk Admin Arsip saat A6.2 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_DOSSIER_TEMPLATE_ROUTES = [
        'elabel.dynamic.dossier-templates.index',
        'elabel.dynamic.dossier-templates.store',
        'elabel.dynamic.dossier-templates.show',
        'elabel.dynamic.dossier-templates.update',
        'elabel.dynamic.dossier-templates.deactivate',
    ];

    /**
     * Rute sub-fitur Stock Opname (A6.3) yang diizinkan untuk Admin Arsip saat A6.3 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_INVENTORY_ROUTES = [
        'elabel.dynamic.inventories.index',
        'elabel.dynamic.inventories.resolve-box',
        'elabel.dynamic.inventories.store',
        'elabel.dynamic.inventories.show',
        'elabel.dynamic.inventories.lines.update',
        'elabel.dynamic.inventories.unexpected-found',
        'elabel.dynamic.inventories.search-misplaced',
        'elabel.dynamic.inventories.acknowledge-box-drift',
        'elabel.dynamic.inventories.close',
    ];

    /**
     * Rute sub-fitur Batch & Impor Massal (A7.1) yang diizinkan untuk Admin Arsip saat A7.1 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_BATCH_ROUTES = [
        'elabel.dynamic.imports.index',
        'elabel.dynamic.imports.template',
        'elabel.dynamic.imports.preview',
        'elabel.dynamic.imports.commit',
        'elabel.dynamic.batches.show',
        'elabel.dynamic.batches.errors',
        'elabel.dynamic.batches.retry',
        'elabel.dynamic.uploads.index',
        'elabel.dynamic.uploads.store',
        'elabel.dynamic.exports.store',
        'elabel.dynamic.exports.download',
    ];

    /**
     * Rute sub-fitur Laporan Terpadu (A7.3) yang diizinkan untuk Admin Arsip saat A7.3 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_REPORT_ROUTES = [
        'elabel.dynamic.reports.items',
        'elabel.dynamic.reports.items.export',
        'elabel.dynamic.reports.storage',
        'elabel.dynamic.reports.storage.export',
        'elabel.dynamic.reports.loans',
        'elabel.dynamic.reports.loans.export',
    ];

    /**
     * Rute sub-fitur Retensi & Tinjauan Penyusutan JRA (A8) yang diizinkan untuk Admin Arsip saat A8 aktif.
     *
     * @var array<int, string>
     */
    private const ALLOWED_RETENTION_ROUTES = [
        'elabel.dynamic.retention-rules.index',
        'elabel.dynamic.retention-rules.store',
        'elabel.dynamic.retention-rules.approve',
        'elabel.dynamic.retention-reviews.index',
        'elabel.dynamic.retention-reviews.evaluate',
        'elabel.dynamic.retention-reviews.hold',
        'elabel.dynamic.retention-reviews.release-hold',
        'elabel.dynamic.retention-reviews.decision',
        'elabel.dynamic.retention-reviews.evidence',
    ];

    public function __construct(
        private ArchiveFeatureFlag $features,
        private ArchiveEventLogger $events
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::user();

        if (! $user || $user->role !== UserRole::ADMIN_ARSIP) {
            return $next($request);
        }

        $routeName = (string) ($request->route()?->getName() ?? '');

        if (in_array($routeName, self::ALLOWED_ACCOUNT_ROUTES, true)) {
            return $next($request);
        }

        // Tangani /home agar tidak terjadi redirect loop
        if ($routeName === 'home') {
            if ($this->features->isEnabled()) {
                return redirect()->route('elabel.dashboard');
            }

            return $this->deny($request, 'Fitur Manajemen Arsip Bidang belum diaktifkan.');
        }

        if ($this->features->isEnabled() && in_array($routeName, self::ALLOWED_ARCHIVE_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isDossierEnabled() && in_array($routeName, self::ALLOWED_DOSSIER_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isDossierTemplateEnabled() && in_array($routeName, self::ALLOWED_DOSSIER_TEMPLATE_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isInventoryEnabled() && in_array($routeName, self::ALLOWED_INVENTORY_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isBatchEnabled() && in_array($routeName, self::ALLOWED_BATCH_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isReportsEnabled() && in_array($routeName, self::ALLOWED_REPORT_ROUTES, true)) {
            return $next($request);
        }

        if ($this->features->isRetentionEnabled() && in_array($routeName, self::ALLOWED_RETENTION_ROUTES, true)) {
            return $next($request);
        }

        return $this->deny($request, 'Akses ditolak untuk peran Admin Arsip.');
    }

    private function deny(Request $request, string $message): Response
    {
        try {
            $this->events->log(
                action: 'role_boundary_denied',
                subjectType: 'route',
                subjectId: null,
                unitId: null,
                oldData: null,
                newData: [
                    'method' => $request->method(),
                    'path' => '/'.ltrim($request->path(), '/'),
                    'route' => $request->route()?->getName(),
                ],
                actor: $request->user()
            );
        } catch (\Throwable) {
            // Jangan gagalkan respons 403 bila pencatatan event gagal
        }

        if ($request->expectsJson() || $request->is('api/*') || $request->is('ai/*') || $request->is('search/*')) {
            return response()->json(['message' => $message], Response::HTTP_FORBIDDEN);
        }

        abort(Response::HTTP_FORBIDDEN, $message);
    }
}
