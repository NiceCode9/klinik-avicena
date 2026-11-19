<?php

use App\Http\Controllers\Apotek\PenerimaanController;
use Illuminate\Support\Facades\Route;

// Di routes/web.php tambahkan:  require __DIR__ . '/apotek.php';
Route::middleware('auth')->prefix('apotek')->group(function () {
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
