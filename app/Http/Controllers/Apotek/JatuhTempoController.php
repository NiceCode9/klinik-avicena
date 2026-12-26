<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Services\Apotek\JatuhTempoService;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class JatuhTempoController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.jatuh_tempo,lihat', only: ['index']),
        ];
    }

    public function index(Request $request, JatuhTempoService $layanan): View
    {
        $validated = $request->validate([
            'tampilan' => ['nullable', 'in:belum,lunas'],
        ]);
        $tampilan = $validated['tampilan'] ?? 'belum';

        $semua = $layanan->daftar($tampilan);
        $halaman = max(1, (int) $request->query('page', 1));

        $data = new LengthAwarePaginator(
            $semua->slice(($halaman - 1) * 20, 20)->values(),
            $semua->count(),
            20,
            $halaman,
            ['path' => $request->url()],
        );

        return view('apotek.jatuh-tempo.index', [
            'data' => $data->withQueryString(),
            'tampilan' => $tampilan,
            'ringkasan' => $tampilan === 'belum' ? $layanan->ringkasan($semua) : null,
        ]);
    }
}
