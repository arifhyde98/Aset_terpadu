<?php

use Illuminate\Support\Facades\Route;

// ===== DASHBOARD ARSIP (Cabang Terbatas untuk Admin Arsip) =====
Route::prefix('elabel')->name('elabel.')->middleware(['auth', 'role:superadmin,admin,admin_arsip'])->group(function () {
    Route::get('dashboard', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'index'])->name('dashboard');
});

// ===== ARSIP BIDANG (Dibatasi Sakelar Fitur archive.feature & Kesiapan Skema archive.schema) =====
Route::prefix('elabel/dynamic')->name('elabel.dynamic.')->middleware(['auth', 'archive.feature'])->group(function () {
    Route::get('dashboard', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'dynamicDashboard'])
        ->middleware(['role:superadmin,admin,admin_arsip'])
        ->name('dashboard');

    Route::get('manual/superadmin', static function () {
        return response()->file(resource_path('docs/panduan-pengguna-superadmin.pdf'), [
            'Cache-Control' => 'private, no-store',
        ]);
    })->middleware('role:superadmin')->name('manual.superadmin');

    Route::post('active-unit', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'selectActiveUnit'])
        ->middleware(['archive.schema:operational', 'role:superadmin,admin,admin_arsip'])
        ->name('active-unit');

    // Persiapan Unit Pengelola Arsip (cukup prasyarat skema A2)
    Route::middleware(['archive.schema:preparation', 'role:superadmin'])->group(function () {
        Route::get('units', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'index'])->name('units.index');
        Route::post('units', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'store'])->name('units.store');
        Route::patch('units/{unit}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'update'])->whereNumber('unit')->name('units.update');
        Route::get('units/{unit}/members', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'members'])->whereNumber('unit')->name('units.members');
        Route::put('units/{unit}/members', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'syncMembers'])->whereNumber('unit')->name('units.members.sync');
    });

    // Aktivasi Eksplisit Unit Pengelola Arsip (wajib skema operasional lengkap A2–A5)
    Route::post('units/{unit}/activate', [\App\Http\Controllers\Elabel\Dynamic\ArchiveUnitController::class, 'activate'])
        ->middleware(['archive.schema:operational', 'role:superadmin'])
        ->whereNumber('unit')
        ->name('units.activate');

    // A3–A5 · Operasional Arsip Bidang (wajib skema operasional lengkap A2–A5 & unit pilot teraktivasi)
    Route::middleware(['archive.schema:operational', 'role:superadmin,admin,admin_arsip', 'archive.unit:required'])->group(function () {
        // Menu 08 · Kategori Dinamis
        Route::get('categories', [\App\Http\Controllers\Elabel\Dynamic\ArchiveFormBuilderController::class, 'categoriesIndex'])->name('categories.index');

        // Menu 09 · Manajemen Ruangan
        Route::get('rooms', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'roomsIndex'])->name('rooms.index');
        Route::post('rooms', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'roomsStore'])->name('rooms.store');
        Route::patch('rooms/{room}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'roomsUpdate'])->whereNumber('room')->name('rooms.update');
        Route::delete('rooms/{room}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'roomsDestroy'])->whereNumber('room')->name('rooms.destroy');

        // Menu 10 · Manajemen Rak
        Route::get('racks', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'racksIndex'])->name('racks.index');
        Route::post('racks', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'racksStore'])->name('racks.store');
        Route::patch('racks/{rack}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'racksUpdate'])->whereNumber('rack')->name('racks.update');

        // Menu 11 · Box Arsip Unit & Rak
        Route::get('unit-boxes', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'boxesIndex'])->name('unit-boxes.index');
        Route::post('unit-boxes', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'boxesStore'])->name('unit-boxes.store');
        Route::patch('unit-boxes/{box}/location', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'boxesUpdateLocation'])->whereNumber('box')->name('unit-boxes.location');

        // Menu 12 · Manajemen Map
        Route::get('folders', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'foldersIndex'])->name('folders.index');
        Route::post('folders', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'foldersStore'])->name('folders.store');
        Route::patch('folders/{folder}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'foldersUpdate'])->whereNumber('folder')->name('folders.update');

        // Menu 13 · Cetak Label
        Route::get('labels', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'labelsIndex'])->name('labels.index');
        Route::get('labels/print/{box}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'printBoxLabel'])->whereNumber('box')->name('labels.print-single');
        Route::get('labels/print-batch', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLocationController::class, 'printBatchLabels'])->name('labels.print-batch');

        // Menu 31 · Form Builder & Penerbitan Versi
        Route::get('forms', [\App\Http\Controllers\Elabel\Dynamic\ArchiveFormBuilderController::class, 'formsIndex'])->name('forms.index');
        Route::post('forms/types', [\App\Http\Controllers\Elabel\Dynamic\ArchiveFormBuilderController::class, 'storeType'])->name('forms.types.store');
        Route::post('types/{type}/versions', [\App\Http\Controllers\Elabel\Dynamic\ArchiveFormBuilderController::class, 'publishVersion'])->whereNumber('type')->name('types.versions.store');

        // Menu 32 · Konfigurasi Penyimpanan
        Route::get('storage-settings', [\App\Http\Controllers\Elabel\Dynamic\ArchiveStorageSettingController::class, 'index'])->name('storage-settings.index');
        Route::put('storage-settings', [\App\Http\Controllers\Elabel\Dynamic\ArchiveStorageSettingController::class, 'update'])->name('storage-settings.update');

        // A4 · Registrasi (Menu 01), Katalog & Belum Digitalisasi (Menu 04 & 24), Versi File Privat & Grants
        Route::get('register', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'create'])->name('register.create');
        Route::post('register', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'store'])->name('register.store');
        Route::get('catalog', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'index'])->name('catalog.index');
        Route::get('catalog/search', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'search'])->name('catalog.search');
        Route::get('catalog/export', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'exportCsv'])->name('catalog.export');
        Route::get('catalog/{item}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'show'])->whereNumber('item')->name('catalog.show');
        Route::patch('catalog/{item}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'update'])->whereNumber('item')->name('catalog.update');
        Route::get('items/{item}/versions', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'versions'])->whereNumber('item')->name('items.versions.index');
        Route::post('items/{item}/versions', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'uploadVersion'])->whereNumber('item')->name('items.versions.store');
        Route::get('items/{item}/versions/{version}/download', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'downloadVersion'])->whereNumber(['item', 'version'])->name('items.versions.download');
        Route::get('items/{item}/versions/{version}/preview', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'previewVersion'])->whereNumber(['item', 'version'])->name('items.versions.preview');
        Route::put('items/{item}/grants', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'syncGrants'])->whereNumber('item')->name('items.grants.sync');
        Route::get('sensitive-grants', [\App\Http\Controllers\Elabel\Dynamic\ArchiveCatalogController::class, 'sensitiveGrantsIndex'])
            ->middleware('role:superadmin')
            ->name('sensitive-grants.index');

        // A5 · Perpindahan (Menu 14), Layanan & Pengembalian (Menu 15-19), Arsip Keluar & Pemulihan (Menu 20-21), Riwayat Aktivitas (Menu 28)
        Route::get('movements', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'movementsIndex'])->name('movements.index');
        Route::post('movements', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'movementsStore'])->name('movements.store');
        Route::get('services', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'servicesIndex'])->name('services.index');
        Route::post('services', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'servicesStore'])->name('services.store');
        Route::post('services/{loan}/approve', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'servicesApprove'])->whereNumber('loan')->name('services.approve');
        Route::post('services/{loan}/reject', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'servicesReject'])->whereNumber('loan')->name('services.reject');
        Route::get('returns', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'returnsIndex'])->name('returns.index');
        Route::post('services/{loan}/returned', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'servicesReturned'])->whereNumber('loan')->name('services.returned');
        Route::get('exits', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'exitsIndex'])->name('exits.index');
        Route::post('items/{item}/exit', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'exitItem'])->whereNumber('item')->name('items.exit');
        Route::post('exits/{exit}/restore', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'restoreExit'])->whereNumber('exit')->name('exits.restore');
        Route::get('reports/activity', [\App\Http\Controllers\Elabel\Dynamic\ArchiveOperationsController::class, 'activityIndex'])->name('reports.activity');

        // A6.1 · Berkas Kegiatan Manual (Tab Menu 04, sakelar & kesiapan skema independen dari A0–A5)
        Route::middleware(['archive.feature:dossier', 'archive.schema:dossier'])->group(function () {
            Route::get('dossiers', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'index'])->name('dossiers.index');
            Route::post('dossiers', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'store'])->name('dossiers.store');
            Route::get('dossiers/{dossier}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'show'])->whereNumber('dossier')->name('dossiers.show');
            Route::patch('dossiers/{dossier}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'update'])->whereNumber('dossier')->name('dossiers.update');
            Route::post('dossiers/{dossier}/entries', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'storeEntry'])->whereNumber('dossier')->name('dossiers.entries.store');
            Route::patch('dossiers/{dossier}/entries/{entry}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'updateEntry'])->whereNumber(['dossier', 'entry'])->name('dossiers.entries.update');
            Route::delete('dossiers/{dossier}/entries/{entry}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'destroyEntry'])->whereNumber(['dossier', 'entry'])->name('dossiers.entries.destroy');
            Route::post('dossiers/{dossier}/entries/{entry}/link', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'linkItem'])->whereNumber(['dossier', 'entry'])->name('dossiers.entries.link');
            Route::post('dossiers/{dossier}/entries/{entry}/unlink', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'unlinkItem'])->whereNumber(['dossier', 'entry'])->name('dossiers.entries.unlink');
            Route::get('dossiers/{dossier}/search-items', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'searchItems'])->whereNumber('dossier')->name('dossiers.search-items');
            Route::post('dossiers/{dossier}/close', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierController::class, 'close'])->whereNumber('dossier')->name('dossiers.close');
        });

        // Paket A6.2: Templat Berkas Kegiatan (sakelar fitur & kesiapan skema independen)
        Route::middleware(['archive.feature:dossier_template', 'archive.schema:dossier_template', 'archive.unit:required'])->group(function () {
            Route::get('dossier-templates', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierTemplateController::class, 'index'])->name('dossier-templates.index');
            Route::post('dossier-templates', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierTemplateController::class, 'store'])->name('dossier-templates.store');
            Route::get('dossier-templates/{template}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierTemplateController::class, 'show'])->whereNumber('template')->name('dossier-templates.show');
            Route::patch('dossier-templates/{template}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierTemplateController::class, 'update'])->whereNumber('template')->name('dossier-templates.update');
            Route::post('dossier-templates/{template}/deactivate', [\App\Http\Controllers\Elabel\Dynamic\ArchiveDossierTemplateController::class, 'deactivate'])->whereNumber('template')->name('dossier-templates.deactivate');
        });

        // Paket A6.3: Stock Opname Arsip Bidang (Tab Menu 11 Manajemen Box, sakelar & skema independen)
        Route::middleware(['archive.feature:inventory', 'archive.schema:inventory', 'archive.unit:required'])->group(function () {
            Route::get('inventories', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'index'])->name('inventories.index');
            Route::post('inventories/resolve-box', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'resolveBox'])->name('inventories.resolve-box');
            Route::post('inventories', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'store'])->name('inventories.store');
            Route::get('inventories/{inventory}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'show'])->whereNumber('inventory')->name('inventories.show');
            Route::put('inventories/{inventory}/lines/{item}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'updateLine'])->whereNumber(['inventory', 'item'])->name('inventories.lines.update');
            Route::post('inventories/{inventory}/unexpected-found', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'recordUnexpectedFound'])->whereNumber('inventory')->name('inventories.unexpected-found');
            Route::get('inventories/{inventory}/search-misplaced', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'searchMisplaced'])->whereNumber('inventory')->name('inventories.search-misplaced');
            Route::post('inventories/{inventory}/acknowledge-box-drift', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'acknowledgeBoxDrift'])->whereNumber('inventory')->name('inventories.acknowledge-box-drift');
            Route::post('inventories/{inventory}/close', [\App\Http\Controllers\Elabel\Dynamic\ArchiveInventoryController::class, 'close'])->whereNumber('inventory')->name('inventories.close');
        });

        // Paket A7.1: Fondasi Batch & Impor Massal Metadata Per Versi (Menu 02, sakelar & skema independen)
        Route::middleware(['archive.feature:batch', 'archive.schema:batch', 'archive.unit:required'])->group(function () {
            Route::get('imports', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'index'])->name('imports.index');
            Route::get('imports/template', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'template'])->name('imports.template');
            Route::post('imports/preview', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'preview'])->name('imports.preview');
            Route::post('imports/{batch}/commit', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'commit'])->whereNumber('batch')->name('imports.commit');
            Route::get('batches/{batch}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'show'])->whereNumber('batch')->name('batches.show');
            Route::get('batches/{batch}/errors', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'errors'])->whereNumber('batch')->name('batches.errors');
            Route::post('batches/{batch}/retry', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'retry'])->whereNumber('batch')->name('batches.retry');

            // Paket A7.2: Unggah Massal Non-Overwrite (Menu 03), Antrean & Ekspor Privat
            Route::get('uploads', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'uploadsIndex'])->name('uploads.index');
            Route::post('uploads', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'uploadsStore'])->name('uploads.store');
            Route::post('exports', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'exportsStore'])->name('exports.store');
            Route::get('exports/{batch}/download', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBatchController::class, 'exportsDownload'])->whereNumber('batch')->name('exports.download');
        });

        // Paket A7.3: Laporan Terpadu (Menu 25-27, sakelar independen)
        Route::middleware(['archive.feature:reports', 'archive.schema:operational', 'archive.unit:required'])->group(function () {
            Route::get('reports/items', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'items'])->name('reports.items');
            Route::get('reports/items/export', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'itemsExport'])->name('reports.items.export');
            Route::get('reports/storage', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'storage'])->name('reports.storage');
            Route::get('reports/storage/export', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'storageExport'])->name('reports.storage.export');
            Route::get('reports/loans', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'loans'])->name('reports.loans');
            Route::get('reports/loans/export', [\App\Http\Controllers\Elabel\Dynamic\ArchiveReportController::class, 'loansExport'])->name('reports.loans.export');
        });

        // Paket A8: Retensi & Tinjauan Penyusutan Arsip (JRA)
        Route::middleware(['archive.feature:retention', 'archive.schema:retention', 'archive.unit:required'])->group(function () {
            Route::get('retention-rules', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'rulesIndex'])->name('retention-rules.index');
            Route::post('retention-rules', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'storeRule'])->name('retention-rules.store');
            Route::post('retention-rules/{rule}/approve', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'approveRule'])->whereNumber('rule')->name('retention-rules.approve');
            Route::get('retention-reviews', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'reviewsIndex'])->name('retention-reviews.index');
            Route::post('retention-reviews/evaluate', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'evaluate'])->name('retention-reviews.evaluate');
            Route::post('retention-reviews/{review}/hold', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'hold'])->whereNumber('review')->name('retention-reviews.hold');
            Route::post('retention-reviews/{review}/release-hold', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'releaseHold'])->whereNumber('review')->name('retention-reviews.release-hold');
            Route::post('retention-reviews/{review}/decision', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'decision'])->whereNumber('review')->name('retention-reviews.decision');
            Route::get('retention-reviews/{review}/evidence', [\App\Http\Controllers\Elabel\Dynamic\ArchiveRetentionController::class, 'downloadEvidence'])->whereNumber('review')->name('retention-reviews.evidence');
        });
    });
});

// ===== MODUL ELABEL (Khusus Superadmin & Admin Aset/BMD) =====
Route::prefix('elabel')->name('elabel.')->middleware(['auth', 'role:superadmin,admin'])->group(function () {
    // Dashboard Actions (Khusus Superadmin & Admin Aset)
    Route::post('dashboard/cleanup-logs', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'cleanupActivityLogs'])->name('dashboard.cleanup-logs');
    
    // Diagnosis & Resolusi Duplikasi eLABEL
    Route::get('check-duplicates', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'checkDuplicates'])->name('check-duplicates');
    Route::post('resolve-duplicate-bpkb', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'resolveDuplicateBpkb'])->name('resolve-duplicate-bpkb');
    Route::post('resolve-duplicate-sertifikat', [\App\Http\Controllers\Elabel\ElabelDashboardController::class, 'resolveDuplicateSertifikat'])->name('resolve-duplicate-sertifikat');

    // BPKB Kendaraan (R4 / R2)
    Route::get('bpkb', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'index'])->name('bpkb.index');
    Route::get('bpkb/create', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'create'])->name('bpkb.create');
    Route::post('bpkb', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'store'])->name('bpkb.store');
    Route::get('bpkb/export', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'export'])->name('bpkb.export');
    Route::post('bpkb/import', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'import'])->name('bpkb.import');
    Route::get('bpkb/template', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'downloadImportTemplate'])->name('bpkb.template');
    Route::get('bpkb/{id}', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'show'])->name('bpkb.show');
    Route::get('bpkb/{id}/edit', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'edit'])->name('bpkb.edit');
    Route::post('bpkb/{id}/update', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'update'])->name('bpkb.update');
    Route::post('bpkb/{id}/delete', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'delete'])->name('bpkb.delete');
    Route::post('bpkb/{id}/delete-pdf', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'deletePdf'])->name('bpkb.delete-pdf');
    Route::get('bpkb/{id}/view-pdf', [\App\Http\Controllers\Elabel\ElabelBpkbController::class, 'viewPdf'])->name('bpkb.view-pdf');

    // BPKB OCR Staging & Review Pipeline
    Route::get('bpkb-staging/summary', [\App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController::class, 'summary'])->name('bpkb.staging.summary');
    Route::get('bpkb-staging/{id}/review', [\App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController::class, 'review'])->name('bpkb.staging.review');
    Route::post('bpkb-staging/{id}/apply', [\App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController::class, 'apply'])->name('bpkb.staging.apply');
    Route::post('bpkb-staging/{id}/reject', [\App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController::class, 'reject'])->name('bpkb.staging.reject');
    Route::post('bpkb/{id}/trigger-scan', [\App\Http\Controllers\Elabel\ElabelBpkbOcrStagingController::class, 'triggerScan'])->name('bpkb.trigger-scan');


    // Smart BPKB Extractor (Halaman Terpisah)
    Route::get('bpkb-smart-extractor', [\App\Http\Controllers\Elabel\ElabelSmartBpkbExtractorController::class, 'index'])->name('bpkb.smart-extractor.index');
    Route::post('bpkb-smart-extractor/scan', [\App\Http\Controllers\Elabel\ElabelSmartBpkbExtractorController::class, 'scan'])->name('bpkb.smart-extractor.scan');
    Route::post('bpkb-smart-extractor/execute', [\App\Http\Controllers\Elabel\ElabelSmartBpkbExtractorController::class, 'execute'])->name('bpkb.smart-extractor.execute');
    Route::get('bpkb-smart-extractor/preview', [\App\Http\Controllers\Elabel\ElabelSmartBpkbExtractorController::class, 'previewPdf'])->name('bpkb.smart-extractor.preview');

    // BPKB Keluar (Soft Delete)
    Route::get('bpkb-deleted', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'index'])->name('bpkb-deleted.index');
    Route::get('bpkb-deleted/export', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'export'])->name('bpkb-deleted.export');
    Route::get('bpkb-deleted/{id}', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'show'])->name('bpkb-deleted.show');
    Route::post('bpkb-deleted/{id}/restore', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'restore'])->name('bpkb-deleted.restore');
    Route::delete('bpkb-deleted/{id}', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'destroy'])->middleware('role:superadmin')->name('bpkb-deleted.destroy');
    Route::get('bpkb-deleted/{id}/view-pdf', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'viewPdf'])->name('bpkb-deleted.view-pdf');
    Route::get('bpkb-deleted/{id}/view-doc', [\App\Http\Controllers\Elabel\ElabelBpkbDeletedController::class, 'viewSupportDoc'])->name('bpkb-deleted.view-doc');

    // Box BPKB
    Route::get('boxes', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'index'])->name('boxes.index');
    Route::get('boxes/create', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'create'])->name('boxes.create');
    Route::post('boxes', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'store'])->name('boxes.store');
    Route::get('boxes/{id}', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'show'])->name('boxes.show');
    Route::post('boxes/{id}/merge', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'merge'])->name('boxes.merge');
    Route::get('boxes/{id}/label', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'label'])->name('boxes.label');
    Route::delete('boxes/{id}', [\App\Http\Controllers\Elabel\ElabelBoxController::class, 'destroy'])->name('boxes.destroy');

    // Sertifikat Tanah
    Route::get('sertifikat', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'index'])->name('sertifikat.index');
    Route::get('sertifikat/create', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'create'])->name('sertifikat.create');
    Route::post('sertifikat', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'store'])->name('sertifikat.store');
    Route::get('sertifikat/export', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'export'])->name('sertifikat.export');
    Route::post('sertifikat/import', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'import'])->name('sertifikat.import');
    Route::get('sertifikat/template', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'downloadImportTemplate'])->name('sertifikat.template');
    Route::get('sertifikat/{id}', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'show'])->name('sertifikat.show');
    Route::get('sertifikat/{id}/edit', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'edit'])->name('sertifikat.edit');
    Route::put('sertifikat/{id}', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'update'])->name('sertifikat.update');
    Route::delete('sertifikat/{id}', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'destroy'])->name('sertifikat.destroy');
    Route::get('sertifikat/{id}/view-pdf', [\App\Http\Controllers\Elabel\ElabelSertifikatController::class, 'viewPdf'])->name('sertifikat.view-pdf');

    // Box Sertifikat Tanah
    Route::get('sertifikat-boxes', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'index'])->name('sertifikat-boxes.index');
    Route::post('sertifikat-boxes', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'store'])->name('sertifikat-boxes.store');
    Route::get('sertifikat-boxes/{id}', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'show'])->name('sertifikat-boxes.show');
    Route::get('sertifikat-boxes/{id}/label', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'label'])->name('sertifikat-boxes.label');
    Route::post('sertifikat-boxes/{id}/merge', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'merge'])->name('sertifikat-boxes.merge');
    Route::post('sertifikat-boxes/{id}/split', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'split'])->name('sertifikat-boxes.split');
    Route::delete('sertifikat-boxes/{id}', [\App\Http\Controllers\Elabel\ElabelSertifikatBoxController::class, 'destroy'])->name('sertifikat-boxes.destroy');

    // Surat Penyerahan
    Route::get('surat-penyerahan', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'index'])->name('surat-penyerahan.index');
    Route::get('surat-penyerahan/create', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'create'])->name('surat-penyerahan.create');
    Route::post('surat-penyerahan', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'store'])->name('surat-penyerahan.store');
    Route::get('surat-penyerahan/export', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'export'])->name('surat-penyerahan.export');
    Route::get('surat-penyerahan/template', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'downloadImportTemplate'])->name('surat-penyerahan.template');
    Route::get('surat-penyerahan/{id}', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'show'])->name('surat-penyerahan.show');
    Route::get('surat-penyerahan/{id}/edit', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'edit'])->name('surat-penyerahan.edit');
    Route::put('surat-penyerahan/{id}', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'update'])->name('surat-penyerahan.update');
    Route::delete('surat-penyerahan/{id}', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'destroy'])->name('surat-penyerahan.destroy');
    Route::get('surat-penyerahan/{id}/pdf', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanController::class, 'pdf'])->name('surat-penyerahan.pdf');

    // Box Surat Penyerahan
    Route::get('surat-penyerahan-boxes', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanBoxController::class, 'index'])->name('surat-penyerahan-boxes.index');
    Route::post('surat-penyerahan-boxes', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanBoxController::class, 'store'])->name('surat-penyerahan-boxes.store');
    Route::get('surat-penyerahan-boxes/{id}', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanBoxController::class, 'show'])->name('surat-penyerahan-boxes.show');
    Route::delete('surat-penyerahan-boxes/{id}', [\App\Http\Controllers\Elabel\ElabelSuratPenyerahanBoxController::class, 'destroy'])->name('surat-penyerahan-boxes.destroy');

    // Peminjaman / Scan Request
    Route::get('peminjaman', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'index'])->name('peminjaman.index');
    Route::post('peminjaman/store-manual', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'storeManual'])->name('peminjaman.store-manual');
    Route::post('peminjaman/{id}/approve', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'approve'])->name('peminjaman.approve');
    Route::post('peminjaman/{id}/reject', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'reject'])->name('peminjaman.reject');
    Route::post('peminjaman/{id}/return', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'markReturned'])->name('peminjaman.return');
    Route::get('peminjaman/{id}/view-ba/{type}', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'viewBa'])->name('peminjaman.view-ba');
    Route::delete('peminjaman/{id}', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'destroy'])->name('peminjaman.destroy');
    Route::get('peminjaman/{id}/download', [\App\Http\Controllers\Elabel\ElabelLoanController::class, 'download'])->name('peminjaman.download');

    // ===== UNIVERSAL DYNAMIC ARCHIVE ENGINE =====
    Route::prefix('dynamic')->name('dynamic.')->group(function () {
        // Master Jenis Arsip & Form Builder
        Route::get('types', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'index'])->name('types.index');
        Route::get('types/create', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'create'])->name('types.create');
        Route::post('types', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'store'])->name('types.store');
        Route::get('types/{id}/edit', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'edit'])->name('types.edit');
        Route::put('types/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'update'])->name('types.update');
        Route::delete('types/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveTypeController::class, 'destroy'])->name('types.destroy');

        // Manajemen Box Fisik Arsip Dinamis
        Route::get('boxes', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBoxController::class, 'index'])->name('boxes.index');
        Route::post('boxes', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBoxController::class, 'store'])->name('boxes.store');
        Route::get('boxes/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBoxController::class, 'show'])->name('boxes.show');
        Route::get('boxes/{id}/label', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBoxController::class, 'label'])->name('boxes.label');
        Route::delete('boxes/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveBoxController::class, 'destroy'])->name('boxes.destroy');

        // Katalog Dokumen Berkas Arsip Dinamis
        Route::get('items', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'index'])->name('items.index');
        Route::get('items/create', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'create'])->name('items.create');
        Route::post('items', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'store'])->name('items.store');
        Route::get('items/export', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'export'])->name('items.export');
        Route::get('items/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'show'])->name('items.show');
        Route::get('items/{id}/edit', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'edit'])->name('items.edit');
        Route::put('items/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'update'])->name('items.update');
        Route::delete('items/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'destroy'])->name('items.destroy');
        Route::get('items/{id}/view-pdf', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'viewPdf'])->name('items.view-pdf');
        Route::get('items/{id}/attachments/{attachmentId}/download', [\App\Http\Controllers\Elabel\Dynamic\ArchiveItemController::class, 'downloadAttachment'])->name('items.download-attachment');

        // Layanan Peminjaman & Scan Berkas Dinamis
        Route::get('loans', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'index'])->name('loans.index');
        Route::post('loans', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'store'])->name('loans.store');
        Route::post('loans/{id}/approve', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'approve'])->name('loans.approve');
        Route::post('loans/{id}/reject', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'reject'])->name('loans.reject');
        Route::post('loans/{id}/returned', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'markReturned'])->name('loans.returned');
        Route::delete('loans/{id}', [\App\Http\Controllers\Elabel\Dynamic\ArchiveLoanController::class, 'destroy'])->name('loans.destroy');
    });
});
