<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Http\Requests\Apotek\ImporStokAwalRequest;
use App\Services\Apotek\StokAwalImporService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use InvalidArgumentException;

class StokAwalController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.stok,tambah'),
        ];
    }

    public function impor(): View
    {
        return view('apotek.stok.impor');
    }

    public function template(): Response
    {
        $csv = implode(',', ['kode', 'nomor_batch', 'tanggal_kedaluwarsa', 'qty', 'harga_beli'])."\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-stok-awal.csv"',
        ]);
    }

    public function simpanImpor(ImporStokAwalRequest $request, StokAwalImporService $layanan): RedirectResponse
    {
        try {
            $ringkasan = $layanan->impor($request->file('berkas'), $request->user());
        } catch (InvalidArgumentException $e) {
            return redirect()->route('stok.impor')
                ->withErrors(['berkas' => $e->getMessage()])
                ->withInput();
        }

        return redirect()->route('stok.impor')->with('ringkasan', $ringkasan);
    }
}
