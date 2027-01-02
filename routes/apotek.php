<?php

use App\Http\Controllers\Apotek\HistoryPembelianController;
use App\Http\Controllers\Apotek\JatuhTempoController;
use App\Http\Controllers\Apotek\KartuStokController;
use App\Http\Controllers\Apotek\KasirController;
use App\Http\Controllers\Apotek\MutasiController;
use App\Http\Controllers\Apotek\OpnameController;
use App\Http\Controllers\Apotek\PembayaranSupplierController;
use App\Http\Controllers\Apotek\PenerimaanController;
use App\Http\Controllers\Apotek\PenjualanUmumController;
use App\Http\Controllers\Apotek\ResepApotekController;
use App\Http\Controllers\Apotek\ReturPasienController;
use App\Http\Controllers\Apotek\ReturSupplierController;
use App\Http\Controllers\Apotek\StokAwalController;
use App\Http\Controllers\Apotek\StokController;
use Illuminate\Support\Facades\Route;

// Di routes/web.php tambahkan:  require __DIR__ . '/apotek.php';
Route::middleware('auth')->prefix('apotek')->group(function () {
    Route::get('kasir', [KasirController::class, 'index'])->name('apotek-kasir.index');
    Route::get('kasir/kwitansi/{pembayaran}', [KasirController::class, 'kwitansi'])->name('apotek-kasir.kwitansi');
    Route::post('kasir/buka-shift', [KasirController::class, 'bukaShift'])->name('apotek-kasir.buka-shift');
    Route::post('kasir/tutup-shift', [KasirController::class, 'tutupShift'])->name('apotek-kasir.tutup-shift');
    Route::get('kasir/{tagihan}/bayar', [KasirController::class, 'formBayar'])->name('apotek-kasir.bayar.form');
    Route::post('kasir/{tagihan}/bayar', [KasirController::class, 'bayar'])->name('apotek-kasir.bayar');
    Route::get('kasir/{tagihan}/batalkan', [KasirController::class, 'formBatalkan'])->name('apotek-kasir.batalkan.form');
    Route::post('kasir/{tagihan}/batalkan', [KasirController::class, 'batalkan'])->name('apotek-kasir.batalkan');

    Route::get('resep', [ResepApotekController::class, 'index'])->name('apotek-resep.index');
    Route::get('resep/{resep}', [ResepApotekController::class, 'show'])->name('apotek-resep.show');
    Route::post('resep/{resep}/validasi', [ResepApotekController::class, 'validasi'])->name('apotek-resep.validasi');
    Route::post('resep/{resep}/diracik', [ResepApotekController::class, 'diracik'])->name('apotek-resep.diracik');
    Route::post('resep/{resep}/serahkan', [ResepApotekController::class, 'serahkan'])->name('apotek-resep.serahkan');
    Route::post('resep/{resep}/batalkan-validasi', [ResepApotekController::class, 'batalkanValidasi'])->name('apotek-resep.batalkan-validasi');
    Route::post('resep/{resep}/batalkan', [ResepApotekController::class, 'batalkan'])->name('apotek-resep.batalkan');

    Route::get('stok/impor/template', [StokAwalController::class, 'template'])->name('stok.impor.template');
    Route::get('stok/impor', [StokAwalController::class, 'impor'])->name('stok.impor');
    Route::post('stok/impor', [StokAwalController::class, 'simpanImpor'])->name('stok.impor.simpan');

    Route::get('stok', [StokController::class, 'index'])->name('stok.index');
    Route::get('stok/{obat}', [StokController::class, 'show'])->name('stok.show');

    Route::get('penjualan-umum', [PenjualanUmumController::class, 'index'])->name('penjualan-umum.index');
    Route::get('penjualan-umum/create', [PenjualanUmumController::class, 'create'])->name('penjualan-umum.create');
    Route::post('penjualan-umum', [PenjualanUmumController::class, 'store'])->name('penjualan-umum.store');
    Route::get('penjualan-umum/pasien/cari', [PenjualanUmumController::class, 'cariPasien'])->name('penjualan-umum.cari-pasien');
    Route::get('penjualan-umum/{penjualan}', [PenjualanUmumController::class, 'show'])->name('penjualan-umum.show');

    Route::get('retur-supplier', [ReturSupplierController::class, 'index'])->name('retur-supplier.index');
    Route::get('retur-supplier/create', [ReturSupplierController::class, 'create'])->name('retur-supplier.create');
    Route::post('retur-supplier', [ReturSupplierController::class, 'store'])->name('retur-supplier.store');
    Route::post('retur-supplier/{retur}/kirim', [ReturSupplierController::class, 'kirim'])->name('retur-supplier.kirim');
    Route::post('retur-supplier/{retur}/terima', [ReturSupplierController::class, 'terima'])->name('retur-supplier.terima');
    Route::post('retur-supplier/{retur}/batal', [ReturSupplierController::class, 'batal'])->name('retur-supplier.batal');
    Route::get('retur-supplier/{retur}/edit', [ReturSupplierController::class, 'edit'])->name('retur-supplier.edit');
    Route::put('retur-supplier/{retur}', [ReturSupplierController::class, 'update'])->name('retur-supplier.update');
    Route::get('retur-supplier/{retur}', [ReturSupplierController::class, 'show'])->name('retur-supplier.show');

    Route::get('retur-pasien', [ReturPasienController::class, 'index'])->name('retur-pasien.index');
    Route::get('retur-pasien/create', [ReturPasienController::class, 'create'])->name('retur-pasien.create');
    Route::post('retur-pasien', [ReturPasienController::class, 'store'])->name('retur-pasien.store');
    Route::post('retur-pasien/{retur}/setujui', [ReturPasienController::class, 'setujui'])->name('retur-pasien.setujui');
    Route::get('retur-pasien/{retur}', [ReturPasienController::class, 'show'])->name('retur-pasien.show');

    Route::get('opname', [OpnameController::class, 'index'])->name('opname.index');
    Route::get('opname/create', [OpnameController::class, 'create'])->name('opname.create');
    Route::post('opname', [OpnameController::class, 'store'])->name('opname.store');
    Route::post('opname/{opname}/final', [OpnameController::class, 'final'])->name('opname.final');
    Route::post('opname/{opname}/muat-batch', [OpnameController::class, 'muatBatch'])->name('opname.muat-batch');
    Route::post('opname/{opname}/batal', [OpnameController::class, 'batal'])->name('opname.batal');
    Route::post('opname/{opname}', [OpnameController::class, 'update'])->name('opname.update');
    Route::get('opname/{opname}', [OpnameController::class, 'show'])->name('opname.show');

    Route::get('history-pembelian', [HistoryPembelianController::class, 'index'])->name('history-pembelian.index');
    Route::get('jatuh-tempo', [JatuhTempoController::class, 'index'])->name('jatuh-tempo.index');
    Route::get('kartu-stok', [KartuStokController::class, 'index'])->name('kartu-stok.index');
    Route::get('mutasi-penyesuaian', [MutasiController::class, 'index'])->name('mutasi-penyesuaian.index');
    Route::post('obat-masuk/{penerimaan}/batal', [PenerimaanController::class, 'batalkan'])->name('penerimaan.batal');
    Route::post('obat-masuk/{penerimaan}/bayar', [PembayaranSupplierController::class, 'store'])->name('penerimaan.bayar');
    Route::post('obat-masuk/{penerimaan}/pembayaran/{pembayaran}/batal', [PembayaranSupplierController::class, 'batalkan'])->name('penerimaan.pembayaran.batal');

    Route::get('obat/cari', [PenerimaanController::class, 'cariObat'])->name('penerimaan.cari-obat');
    Route::get('obat/list', [PenerimaanController::class, 'daftarObat'])->name('penerimaan.daftar-obat');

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
