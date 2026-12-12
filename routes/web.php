<?php

use App\Http\Controllers\Auth\KataSandiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\SatuSehat\PemetaanController;
use App\Http\Controllers\SatuSehat\SinkronisasiController;
use App\Http\Controllers\SatuSehat\TerminologiController;
use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

Route::middleware('guest')->controller(LoginController::class)->group(function () {
    Route::get('login', 'form')->name('login');
    Route::post('login', 'login')->name('login.attempt')->middleware('throttle:login');
});

Route::post('logout', [LoginController::class, 'logout'])->middleware('auth')->name('logout');

Route::middleware('auth')->group(function () {
    Route::get('/dashboard', DashboardController::class)
        ->name('dashboard')
        ->middleware('izin:dasbor,lihat');

    Route::get('satusehat/sinkronisasi', [SinkronisasiController::class, 'index'])->name('satusehat.index');
    Route::get('satusehat/sinkronisasi/ekspor', [SinkronisasiController::class, 'ekspor'])->name('satusehat.ekspor');
    Route::get('satusehat/sinkronisasi/{sinkronisasi}', [SinkronisasiController::class, 'detail'])->name('satusehat.detail');
    Route::post('satusehat/sinkronisasi/resync-massal', [SinkronisasiController::class, 'resyncMassal'])
        ->name('satusehat.resync-massal');
    Route::post('satusehat/sinkronisasi/{sinkronisasi}/resync', [SinkronisasiController::class, 'resync'])
        ->name('satusehat.resync');

    Route::get('satusehat/pemetaan', [PemetaanController::class, 'index'])->name('satusehat-pemetaan.index');
    Route::post('satusehat/pemetaan/organization/sync', [PemetaanController::class, 'syncOrganization'])
        ->name('satusehat-pemetaan.organization.sync');
    Route::post('satusehat/pemetaan/location/sync', [PemetaanController::class, 'syncLocation'])
        ->name('satusehat-pemetaan.location.sync');
    Route::post('satusehat/pemetaan/{kategori}/{id}/ihs', [PemetaanController::class, 'cariIhs'])
        ->whereIn('kategori', ['pasien', 'dokter', 'nakes', 'poli', 'lokasi'])
        ->name('satusehat-pemetaan.ihs');
    Route::get('satusehat/terminologi/cari', [TerminologiController::class, 'cari'])->name('satusehat-terminologi.cari');

    Route::get('ganti-kata-sandi', [KataSandiController::class, 'edit'])->name('kata-sandi.edit');
    Route::put('ganti-kata-sandi', [KataSandiController::class, 'update'])->name('kata-sandi.update');
});

require __DIR__.'/sistem.php';
require __DIR__.'/master.php';
require __DIR__.'/registrasi.php';
require __DIR__.'/apotek.php';
require __DIR__.'/laporan.php';
