<?php

use App\Http\Controllers\Auth\KataSandiController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\SatuSehat\PemetaanController;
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
    Route::get('/dashboard', function () {
        return view('dashboard');
    })->name('dashboard')->middleware('izin:dasbor,lihat');

    Route::get('satusehat/pemetaan', [PemetaanController::class, 'index'])->name('satusehat-pemetaan.index');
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
