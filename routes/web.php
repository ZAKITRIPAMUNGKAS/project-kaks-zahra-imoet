<?php

use App\Http\Controllers\ActivityLogController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\BudgetGroupController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\MappingController;
use App\Http\Controllers\PresentationController;
use App\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
});

Route::middleware('auth')->group(function () {
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

    // Visitors and administrators can read and export published balances.
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/data-saldo', [DashboardController::class, 'dataSaldo'])->name('data-saldo');
    Route::get('/riwayat', [DashboardController::class, 'history'])->name('history');
    Route::get('/saldo/{snapshot}/akun/{row}', [DashboardController::class, 'detail'])
        ->whereNumber(['snapshot', 'row'])->name('balances.detail');
    Route::get('/ekspor/{snapshot}', [DashboardController::class, 'export'])->name('export');
    Route::get('/presentasi', [PresentationController::class, 'index'])->name('presentation');
    Route::get('/presentasi/unduh', [PresentationController::class, 'download'])->name('presentation.download');

    Route::middleware('role:admin')->group(function () {
        Route::get('/impor', [ImportController::class, 'showEfsForm'])->name('import.efs');
        Route::post('/impor', [ImportController::class, 'storeEfs'])->name('import.efs.store');

        Route::get('/impor/rekap', [ImportController::class, 'showRekapForm'])->name('import.rekap');
        Route::post('/impor/rekap/unggah', [ImportController::class, 'uploadRekap'])->block(120)->name('import.rekap.upload');
        Route::post('/impor/rekap/sheet', [ImportController::class, 'previewRekapSheet'])->block(120)->name('import.rekap.sheet');
        Route::post('/impor/rekap/simpan', [ImportController::class, 'stageRekap'])->block(120)->name('import.rekap.stage');

        Route::get('/impor/draf/{draft}', [ImportController::class, 'review'])->name('import.review');
        Route::delete('/impor/draf/{draft}', [ImportController::class, 'destroy'])->name('import.destroy');
        Route::post('/impor/draf/{draft}/terbitkan', [ImportController::class, 'publish'])->name('import.publish');

        Route::get('/pemetaan', [MappingController::class, 'index'])->name('mapping.index');
        Route::post('/pemetaan', [MappingController::class, 'store'])->name('mapping.store');
        Route::get('/grup-anggaran', [BudgetGroupController::class, 'index'])->name('groups.index');
        Route::post('/grup-anggaran', [BudgetGroupController::class, 'store'])->name('groups.store');
        Route::delete('/grup-anggaran/{group}', [BudgetGroupController::class, 'destroy'])->name('groups.destroy');
        Route::get('/log-aktivitas', [ActivityLogController::class, 'index'])->name('activity.index');
        Route::delete('/riwayat/{snapshot}', [DashboardController::class, 'destroySnapshot'])
            ->whereNumber('snapshot')->name('history.destroy');
        Route::post('/pemetaan/{mapping}/aktifkan', [MappingController::class, 'activate'])->name('mapping.activate');
        Route::get('/akun', [UserController::class, 'index'])->name('users.index');
        Route::post('/akun', [UserController::class, 'store'])->name('users.store');
        Route::post('/akun/{user}/status', [UserController::class, 'toggleActive'])->name('users.toggle');
    });
});
