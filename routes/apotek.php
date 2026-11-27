<?php

use App\Http\Controllers\Apotek\PenerimaanController;
use App\Http\Controllers\Apotek\ResepApotekController;
use App\Http\Controllers\Apotek\StokController;
use Illuminate\Support\Facades\Route;

// Di routes/web.php tambahkan:  require __DIR__ . '/apotek.php';
Route::middleware('auth')->prefix('apotek')->group(function () {
    Route::get('resep', [ResepApotekController::class, 'index'])->name('apotek-resep.index');
    Route::get('resep/{resep}', [ResepApotekController::class, 'show'])->name('apotek-resep.show');
    Route::post('resep/{resep}/validasi', [ResepApotekController::class, 'validasi'])->name('apotek-resep.validasi');
    Route::post('resep/{resep}/diracik', [ResepApotekController::class, 'diracik'])->name('apotek-resep.diracik');
    Route::post('resep/{resep}/serahkan', [ResepApotekController::class, 'serahkan'])->name('apotek-resep.serahkan');

    Route::get('stok', [StokController::class, 'index'])->name('stok.index');
    Route::get('stok/{obat}', [StokController::class, 'show'])->name('stok.show');

    Route::get('obat/cari', [PenerimaanController::class, 'cariObat'])->name('penerimaan.cari-obat');

    Route::resource('obat-masuk', PenerimaanController::class)
        ->only(['index', 'create', 'store', 'show'])
        ->parameters(['obat-masuk' => 'penerimaan'])
        ->names([
            'index' => 'penerimaan.index',
            'create' => 'penerimaan.create',
            'store' => 'penerimaan.store',
            'show' => 'penerimaan.show',
        ]);
});
