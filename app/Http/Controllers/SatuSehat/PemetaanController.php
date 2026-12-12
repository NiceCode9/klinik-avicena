<?php

namespace App\Http\Controllers\SatuSehat;

use App\Http\Controllers\Controller;
use App\Jobs\SatuSehat\CariIhsJob;
use App\Services\SatuSehat\OrganizationLocationService;
use App\Services\SatuSehat\PemetaanService;
use App\Services\SatuSehat\PrasyaratBelumLengkapException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

class PemetaanController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:satusehat.pemetaan,lihat', only: ['index']),
            new Middleware('izin:satusehat.pemetaan,ubah', only: ['cariIhs', 'syncOrganization', 'syncLocation']),
        ];
    }

    public function index(Request $request, PemetaanService $pemetaan): View
    {
        $kategori = $request->query('kategori', 'pasien');
        $kategori = is_string($kategori) ? $kategori : 'pasien';

        $data = $pemetaan->belumTerpetakan($kategori);
        $data['lokasiTerisi'] = $pemetaan->lokasiTerisi();
        $data['organization'] = $pemetaan->organization();
        $data['ringkasanLokasi'] = $pemetaan->ringkasanLokasi();

        $penggunaId = (int) $request->user()->id;
        $data['hasilIhs'] = Cache::pull('ihs_hasil:'.$penggunaId);
        $data['ihsDiproses'] = Cache::has('ihs_proses:'.$penggunaId);

        return view('satusehat.pemetaan.index', $data);
    }

    public function cariIhs(Request $request, string $kategori, int $id, PemetaanService $pemetaan): RedirectResponse
    {
        $model = $pemetaan->model($kategori, $id);

        abort_if($model === null, 404);

        $penggunaId = (int) $request->user()->id;

        Cache::put('ihs_proses:'.$penggunaId, true, now()->addMinute());

        CariIhsJob::dispatch($kategori, (int) $model->getKey(), $penggunaId);

        return redirect()
            ->route('satusehat-pemetaan.index', ['kategori' => $kategori])
            ->with('sukses', 'Pencarian IHS dijadwalkan. Hasil akan tampil setelah proses selesai.');
    }

    public function syncOrganization(OrganizationLocationService $sync): RedirectResponse
    {
        try {
            $hasil = $sync->syncOrganization();
        } catch (PrasyaratBelumLengkapException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with($hasil['berhasil'] ? 'sukses' : 'galat', $hasil['pesan']);
    }

    public function syncLocation(OrganizationLocationService $sync): RedirectResponse
    {
        try {
            $hasil = $sync->syncLocation();
        } catch (PrasyaratBelumLengkapException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return back()->with($hasil['berhasil'] ? 'sukses' : 'galat', $hasil['pesan']);
    }
}
