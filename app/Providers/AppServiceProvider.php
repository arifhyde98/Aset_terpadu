<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Pagination\Paginator;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(\App\Services\Elabel\ArchiveNavigation::class);
        $this->app->scoped(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class);
        $this->app->scoped(\App\Services\Elabel\Dynamic\ArchiveUnitContext::class);
        $this->app->scoped(\App\Services\UserDeletionContextStore::class);
        $this->app->scoped(\App\Support\ActivityBatchContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Paginator::useBootstrapFive();
        \Illuminate\Support\Facades\URL::forceRootUrl(config('app.url'));
        if (str_contains(config('app.url'), 'https://')) {
            \Illuminate\Support\Facades\URL::forceScheme('https');
        }

        // Register Observers
        \App\Models\Vehicle::observe(\App\Observers\VehicleObserver::class);
        \App\Models\Opd::observe(\App\Observers\OpdObserver::class);
        \App\Models\User::observe(\App\Observers\UserObserver::class);
        
        // SIPAT Observers (Global Cache Invalidation)
        \App\Models\AsetTanah::observe(\App\Observers\AsetTanahObserver::class);
        \App\Models\ProsesAset::observe(\App\Observers\ProsesAsetObserver::class);

        // eLABEL Observers (Sinkronisasi Luas Tanah Bersertifikat)
        \App\Models\Elabel\ElabelSertifikat::observe(\App\Observers\ElabelSertifikatObserver::class);

        // eLABEL Dynamic Archive Observer (Sidebar Cache Invalidation)
        \App\Models\Elabel\Dynamic\ArchiveType::observe(\App\Observers\ArchiveTypeObserver::class);

        // Modul Bangunan KIB C Observer
        \App\Models\Bangunan::observe(\App\Observers\BangunanObserver::class);

        // Modul Pemanfaatan BMD Observer
        \App\Models\Pemanfaatan\PemanfaatanBmd::observe(\App\Observers\PemanfaatanBmdObserver::class);

        // Pemetaan eksplisit Policy Manajemen Arsip Bidang
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveUnit::class,
            \App\Policies\Elabel\Dynamic\ArchiveUnitPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveType::class,
            \App\Policies\Elabel\Dynamic\ArchiveTypePolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveItem::class,
            \App\Policies\Elabel\Dynamic\ArchiveItemPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveDossier::class,
            \App\Policies\Elabel\Dynamic\ArchiveDossierPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveDossierTemplate::class,
            \App\Policies\Elabel\Dynamic\ArchiveDossierTemplatePolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveBox::class,
            \App\Policies\Elabel\Dynamic\ArchiveBoxPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveInventory::class,
            \App\Policies\Elabel\Dynamic\ArchiveInventoryPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveBatch::class,
            \App\Policies\Elabel\Dynamic\ArchiveBatchPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveRetentionRule::class,
            \App\Policies\Elabel\Dynamic\ArchiveRetentionPolicy::class
        );
        \Illuminate\Support\Facades\Gate::policy(
            \App\Models\Elabel\Dynamic\ArchiveRetentionReview::class,
            \App\Policies\Elabel\Dynamic\ArchiveRetentionPolicy::class
        );

        \Illuminate\Support\Facades\View::composer('layouts.app', function ($view) {
            $navigation = app(\App\Services\Elabel\ArchiveNavigation::class);
            $activeUnitId = null;

            try {
                $user = request()->user();
                if ($user && app(\App\Services\Elabel\Dynamic\ArchiveFeatureFlag::class)->isEnabled()) {
                    $readiness = app(\App\Services\Elabel\Dynamic\ArchiveSchemaReadiness::class);
                    if ($readiness->isOperationalReady()) {
                        $activeUnit = app(\App\Services\Elabel\Dynamic\ArchiveUnitContext::class)
                            ->resolveActiveUnit(request(), $user, operationalOnly: true);
                        $activeUnitId = $activeUnit?->id;
                    }
                }
            } catch (\Throwable) {
                $activeUnitId = null;
            }

            $view->with('archiveGroups', $navigation->groups(request(), $view->getData(), $activeUnitId));
        });

        // Pastikan direktori penyimpanan privat arsip tersedia sebelum backup dijalankan (termasuk saat config di-cache)
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Console\Events\CommandStarting::class, function (\Illuminate\Console\Events\CommandStarting $event): void {
            if ($event->command === 'backup:run') {
                foreach (config('backup.backup.source.files.include', []) as $directory) {
                    if (is_string($directory) && str_starts_with($directory, storage_path('app/private/'))) {
                        \Illuminate\Support\Facades\File::ensureDirectoryExists($directory);
                    }
                }
            }
        });

        // Listener autentikasi AuthActivityListener ditemukan otomatis oleh Laravel 12 Event Discovery
        // (tidak didaftarkan ulang manual untuk mencegah eksekusi ganda).
    }
}
