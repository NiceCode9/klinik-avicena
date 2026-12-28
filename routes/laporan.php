<?php

use App\Http\Controllers\Laporan\LaporanController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('laporan')->group(function () {
    Route::get('shift', [LaporanController::class, 'shift'])->name('laporan-shift.index');
    Route::get('apotek', [LaporanController::class, 'apotek'])->name('laporan-apotek.index');
    Route::get('apotek/export/excel', [LaporanController::class, 'exportExcel'])->name('laporan-apotek.export-excel');
    Route::get('apotek/export/pdf', [LaporanController::class, 'exportPdf'])->name('laporan-apotek.export-pdf');
    Route::get('lab', [LaporanController::class, 'lab'])->name('laporan-lab.index');
    Route::get('setoran-dokter', [LaporanController::class, 'setoranDokter'])->name('laporan-setoran-dokter.index');
});
