<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Models\Master\Obat;
use App\Services\Apotek\KartuStokService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class KartuStokController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.kartu_stok,lihat', only: ['index']),
        ];
    }

    public function index(Request $request, KartuStokService $layanan): View
    {
        $validated = $request->validate([
            'obat_id' => ['nullable', 'integer', Rule::exists('mtr_obat', 'id')->whereNull('deleted_at')],
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
        ]);

        $dari = Carbon::parse($validated['dari'] ?? now()->startOfMonth())->toDateString();
        $sampai = Carbon::parse($validated['sampai'] ?? today())->toDateString();

        if (Carbon::parse($dari)->gt(Carbon::parse($sampai))) {
            throw ValidationException::withMessages([
                'sampai' => 'Tanggal sampai tidak boleh mendahului tanggal dari.',
            ]);
        }

        $obat = ! empty($validated['obat_id'] ?? null)
            ? Obat::with('satuan')->findOrFail((int) $validated['obat_id'])
            : null;

        return view('apotek.kartu-stok.index', [
            'daftarObat' => Obat::with('satuan')->orderBy('nama')->get(),
            'obat' => $obat,
            'dari' => $dari,
            'sampai' => $sampai,
            'kartu' => $obat ? $layanan->kartu($obat, $dari, $sampai) : null,
        ]);
    }
}
