<?php

namespace App\Http\Controllers\SatuSehat;

use App\Http\Controllers\Controller;
use App\Models\SatuSehat\Sinkronisasi;
use App\Services\SatuSehat\MonitorService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SinkronisasiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:satusehat.sinkronisasi,lihat', only: ['index', 'ekspor']),
            new Middleware('izin:satusehat.sinkronisasi,ubah', only: ['detail', 'resync', 'resyncMassal']),
        ];
    }

    public function index(Request $request, MonitorService $monitor): View
    {
        $filter = $this->filter($request);

        return view('satusehat.sinkronisasi.index', [
            'ringkasan' => $monitor->ringkasan(),
            'gagal' => $monitor->gagal($filter),
            'terbaru' => $monitor->berhasilTerbaru(),
            'rasio' => $monitor->rasioHariIni(),
            'kegagalanListener' => $monitor->kegagalanListenerHariIni(),
            'jenis' => $monitor->jenisResource(),
            'filter' => $filter,
        ]);
    }

    public function resync(Request $request, Sinkronisasi $sinkronisasi, MonitorService $monitor): RedirectResponse
    {
        $monitor->resync($sinkronisasi, $request->user());

        return back()->with('sukses', 'Sinkronisasi dijadwalkan ulang.');
    }

    public function detail(Sinkronisasi $sinkronisasi): View
    {
        return view('satusehat.sinkronisasi.detail', ['baris' => $sinkronisasi]);
    }

    public function ekspor(Request $request, MonitorService $monitor): StreamedResponse
    {
        return $monitor->eksporGagal($this->filter($request));
    }

    public function resyncMassal(Request $request, MonitorService $monitor): RedirectResponse
    {
        $jumlah = $monitor->resyncMassal($this->filter($request), $request->user());

        return back()->with('sukses', "{$jumlah} sinkronisasi gagal dijadwalkan ulang.");
    }

    /**
     * @return array{tanggal: string|null, jenis: string|null}
     */
    private function filter(Request $request): array
    {
        $data = $request->validate([
            'tanggal' => ['nullable', 'date'],
            'jenis' => ['nullable', 'string', 'max:50'],
        ]);

        return [
            'tanggal' => $data['tanggal'] ?? null,
            'jenis' => $data['jenis'] ?? null,
        ];
    }
}
