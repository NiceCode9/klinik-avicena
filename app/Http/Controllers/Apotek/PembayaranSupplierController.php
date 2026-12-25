<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\BatalkanPembayaranSupplierRequest;
use App\Http\Requests\Apotek\SimpanPembayaranSupplierRequest;
use App\Models\Apotek\PembayaranSupplier;
use App\Models\Apotek\Penerimaan;
use App\Services\Apotek\PembayaranSupplierService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use InvalidArgumentException;

class PembayaranSupplierController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.penerimaan,tambah', only: ['store']),
            new Middleware('izin:apotek.penerimaan,ubah', only: ['batalkan']),
        ];
    }

    public function store(SimpanPembayaranSupplierRequest $request, Penerimaan $penerimaan, PembayaranSupplierService $layanan): RedirectResponse
    {
        try {
            $layanan->bayar($penerimaan, $request->validated(), $request->user());
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['pembayaran' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('penerimaan.show', $penerimaan)
            ->with('sukses', 'Pembayaran supplier berhasil dicatat.');
    }

    public function batalkan(BatalkanPembayaranSupplierRequest $request, Penerimaan $penerimaan, PembayaranSupplier $pembayaran, PembayaranSupplierService $layanan): RedirectResponse
    {
        abort_unless((int) $pembayaran->penerimaan_id === (int) $penerimaan->id, 404);

        try {
            $layanan->batalkan($pembayaran, $request->user(), (string) $request->validated('alasan'));
        } catch (InvalidArgumentException $e) {
            return back()->withErrors(['pembayaran' => $e->getMessage()])->withInput();
        }

        return redirect()
            ->route('penerimaan.show', $penerimaan)
            ->with('sukses', 'Pembayaran supplier dibatalkan.');
    }
}
