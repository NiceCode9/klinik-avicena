<?php

namespace App\Http\Controllers\SatuSehat;

use App\Http\Controllers\Controller;
use App\Services\SatuSehat\IhsService;
use App\Services\SatuSehat\PemetaanService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class PemetaanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:satusehat.pemetaan,lihat', only: ['index']),
            new Middleware('izin:satusehat.pemetaan,ubah', only: ['cariIhs']),
        ];
    }

    public function index(Request $request, PemetaanService $pemetaan): View
    {
        $kategori = $request->query('kategori', 'pasien');
        $kategori = is_string($kategori) ? $kategori : 'pasien';

        $data = $pemetaan->belumTerpetakan($kategori);
        $data['lokasiTerisi'] = $pemetaan->lokasiTerisi();

        return view('satusehat.pemetaan.index', $data);
    }

    public function cariIhs(string $kategori, int $id, PemetaanService $pemetaan, IhsService $ihs): RedirectResponse
    {
        $model = $pemetaan->model($kategori, $id);

        abort_if($model === null, 404);

        $hasil = match ($kategori) {
            'pasien' => $ihs->pasien($model),
            'dokter' => $ihs->dokter($model),
            'nakes' => $ihs->nakes($model),
            'poli', 'lokasi' => $ihs->lokasi($model),
            default => abort(404),
        };

        $pesanSukses = in_array($kategori, ['poli', 'lokasi'], true)
            ? 'IHS Location berhasil diverifikasi.'
            : 'IHS berhasil disimpan.';

        return redirect()
            ->route('satusehat-pemetaan.index', ['kategori' => $kategori])
            ->with(
                $hasil->berhasil ? 'sukses' : 'galat',
                $hasil->berhasil ? $pesanSukses : ($hasil->pesan ?? 'Gagal memproses IHS.'),
            );
    }
}
