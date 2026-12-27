<?php

use App\Http\Controllers\Pemanfaatan\PemanfaatanController;
use App\Http\Controllers\Pemanfaatan\PemanfaatanDashboardController;
use App\Http\Controllers\Pemanfaatan\PemanfaatanLaporanController;
use App\Http\Controllers\Pemanfaatan\PemanfaatanMitraController;
use App\Http\Controllers\Pemanfaatan\PemanfaatanPembayaranController;
use Illuminate\Support\Facades\Route;

// Modul Pemanfaatan BMD (Permendagri No. 19/2016 jo. Permendagri No. 7/2024)
Route::prefix('pemanfaatan')->name('pemanfaatan.')->group(function () {
    // Dashboard
    Route::get('/dashboard', [PemanfaatanDashboardController::class, 'index'])->name('dashboard');

    // Monitoring Jatuh Tempo & Lookup Aset Terpaginasi (P2-02)
    Route::get('/jatuh-tempo', [PemanfaatanController::class, 'jatuhTempo'])->name('jatuh-tempo');
    Route::get('/lookup-aset', [PemanfaatanController::class, 'lookupAset'])->name('lookup-aset');

    // Master Mitra Pemanfaatan (Superadmin & Admin)
    Route::prefix('mitra')->name('mitra.')->group(function () {
        Route::get('/', [PemanfaatanMitraController::class, 'index'])->name('index');
        Route::post('/', [PemanfaatanMitraController::class, 'store'])->name('store');
        Route::put('/{mitra}', [PemanfaatanMitraController::class, 'update'])->name('update');
        Route::delete('/{mitra}', [PemanfaatanMitraController::class, 'destroy'])->name('destroy');
    });

    // Penerimaan & Setoran RKUD (PAD)
    Route::prefix('pembayaran')->name('pembayaran.')->group(function () {
        Route::get('/', [PemanfaatanPembayaranController::class, 'index'])->name('index');
        Route::post('/', [PemanfaatanPembayaranController::class, 'store'])->name('store');
        Route::post('/{pembayaran}/verify', [PemanfaatanPembayaranController::class, 'verify'])->name('verify');
        Route::post('/{pembayaran}/cancel', [PemanfaatanPembayaranController::class, 'cancel'])->name('cancel');
        Route::get('/{pembayaran}/bukti', [PemanfaatanPembayaranController::class, 'viewBukti'])->name('bukti');
        Route::delete('/{pembayaran}', [PemanfaatanPembayaranController::class, 'destroy'])->name('destroy');
    });

    // Pusat Laporan & Cetak BAST
    Route::prefix('laporan')->name('laporan.')->group(function () {
        Route::get('/', [PemanfaatanLaporanController::class, 'index'])->name('index');
        Route::get('/export/xlsx', [PemanfaatanLaporanController::class, 'exportXlsx'])->name('exportXlsx');
        Route::get('/download-pdf', [PemanfaatanLaporanController::class, 'downloadPdf'])->name('downloadPdf');
    });

    // Katalog & CRUD Utama Pemanfaatan BMD
    Route::get('/', [PemanfaatanController::class, 'index'])->name('index');
    Route::get('/create', [PemanfaatanController::class, 'create'])->name('create');
    Route::post('/', [PemanfaatanController::class, 'store'])->name('store');
    Route::get('/{pemanfaatan}', [PemanfaatanController::class, 'show'])->name('show');
    Route::get('/{pemanfaatan}/modal', [PemanfaatanController::class, 'modal'])->name('modal');
    Route::get('/{pemanfaatan}/edit', [PemanfaatanController::class, 'edit'])->name('edit');
    Route::put('/{pemanfaatan}', [PemanfaatanController::class, 'update'])->name('update');
    Route::delete('/{pemanfaatan}', [PemanfaatanController::class, 'destroy'])->name('destroy');

    // Aksi Siklus Hidup: Tahapan, Dokumen Privat, Perpanjangan, Pengakhiran, & Cetak BAST
    Route::post('/{pemanfaatan}/tahapan', [PemanfaatanController::class, 'storeTahapan'])->name('tahapan.store');
    Route::delete('/{pemanfaatan}/tahapan/{tahapan}', [PemanfaatanController::class, 'destroyTahapan'])->name('tahapan.destroy');
    Route::post('/{pemanfaatan}/dokumen', [PemanfaatanController::class, 'storeDokumen'])->name('dokumen.store');
    Route::get('/{pemanfaatan}/dokumen/{dokumen}', [PemanfaatanController::class, 'viewDokumen'])->name('dokumen.view');
    Route::delete('/{pemanfaatan}/dokumen/{dokumen}', [PemanfaatanController::class, 'destroyDokumen'])->name('dokumen.destroy');
    Route::post('/{pemanfaatan}/extend', [PemanfaatanController::class, 'extend'])->name('extend');
    Route::post('/{pemanfaatan}/terminate', [PemanfaatanController::class, 'terminate'])->name('terminate');
    Route::post('/{pemanfaatan}/cancel', [PemanfaatanController::class, 'cancel'])->name('cancel');
    Route::get('/{pemanfaatan}/bast-pdf', [PemanfaatanLaporanController::class, 'printBast'])->name('bast-pdf');
});
