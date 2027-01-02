<?php

use App\Http\Controllers\Master\DokterController;
use App\Http\Controllers\Master\Icd10Controller;
use App\Http\Controllers\Master\KategoriObatController;
use App\Http\Controllers\Master\LokasiController;
use App\Http\Controllers\Master\MetodeBayarController;
use App\Http\Controllers\Master\NakesController;
use App\Http\Controllers\Master\ObatController;
use App\Http\Controllers\Master\ParameterLabController;
use App\Http\Controllers\Master\PemeriksaanLabController;
use App\Http\Controllers\Master\PoliController;
use App\Http\Controllers\Master\RacikanController;
use App\Http\Controllers\Master\RadiologiController;
use App\Http\Controllers\Master\SatuanController;
use App\Http\Controllers\Master\SupplierController;
use App\Http\Controllers\Master\TindakanController;
use Illuminate\Support\Facades\Route;

// Di routes/web.php tambahkan:  require __DIR__ . '/master.php';
Route::middleware('auth')->prefix('master')->group(function () {
    Route::resource('satuan', SatuanController::class)->except('show');

    Route::resource('poli', PoliController::class)->except('show');
    Route::resource('dokter', DokterController::class)->except('show');
    Route::resource('nakes', NakesController::class)->except('show')
        ->parameters(['nakes' => 'nakes']);
    Route::resource('lokasi', LokasiController::class)->except('show');
    Route::resource('metode-bayar', MetodeBayarController::class)->except('show')
        ->parameters(['metode-bayar' => 'metodeBayar']);
    Route::resource('kategori-obat', KategoriObatController::class)->except('show')
        ->parameters(['kategori-obat' => 'kategoriObat']);

    Route::resource('supplier', SupplierController::class)->except('show');
    Route::resource('tindakan', TindakanController::class)->except('show');
    Route::get('obat/impor/template', [ObatController::class, 'template'])->name('obat.impor.template');
    Route::get('obat/impor', [ObatController::class, 'impor'])->name('obat.impor');
    Route::post('obat/impor', [ObatController::class, 'simpanImpor'])->name('obat.impor.simpan');
    Route::resource('obat', ObatController::class)->except('show');
    Route::resource('racikan', RacikanController::class)->except('show');

    Route::get('icd10/impor', [Icd10Controller::class, 'impor'])->name('icd10.impor');
    Route::post('icd10/impor', [Icd10Controller::class, 'simpanImpor'])->name('icd10.impor.simpan');
    Route::resource('icd10', Icd10Controller::class)->except('show');
    Route::resource('pemeriksaan-lab', PemeriksaanLabController::class)->except('show')
        ->parameters(['pemeriksaan-lab' => 'pemeriksaanLab']);
    Route::resource('parameter-lab', ParameterLabController::class)->except('show')
        ->parameters(['parameter-lab' => 'parameterLab']);
    Route::resource('radiologi', RadiologiController::class)->except('show');
});
