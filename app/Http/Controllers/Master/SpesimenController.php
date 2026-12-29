<?php

namespace App\Http\Controllers\Master;

use App\Http\Controllers\Controller;
use App\Models\Lab\Permintaan;
use App\Models\Lab\Spesimen;
use App\Rules\KodeTerminologi;
use App\Services\Erm\Exceptions\DataTerkunciException;
use App\Services\Lab\SpesimenService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\View\View;

class SpesimenController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:lab.spesimen,lihat', only: ['index']),
            new Middleware('izin:lab.spesimen,tambah', only: ['create', 'store']),
            new Middleware('izin:lab.spesimen,ubah', only: ['edit', 'update']),
        ];
    }

    public function index(): View
    {
        $permintaan = Permintaan::with(['kunjungan.pasien', 'spesimen', 'permintaanDetail.pemeriksaanLab'])
            ->orderByDesc('created_at')
            ->paginate(20);

        return view('lab.spesimen.index', compact('permintaan'));
    }

    public function create(Request $request): View
    {
        $permintaanId = $request->query('permintaan_id');
        $permintaan = $permintaanId
            ? Permintaan::with(['kunjungan.pasien'])->find((int) $permintaanId)
            : null;

        return view('lab.spesimen.create', [
            'permintaanId' => $permintaanId,
            'permintaan' => $permintaan,
        ]);
    }

    public function store(Request $request, SpesimenService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'permintaan_id' => ['required', 'integer', 'exists:lab_permintaan,id'],
            'kode_spesimen' => ['nullable', 'string', 'max:30', new KodeTerminologi('specimen')],
            'nama_spesimen' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', 'in:menunggu_diambil,diambil,diterima,ditolak'],
            'catatan' => ['nullable', 'string', 'max:255'],
            'asal' => ['nullable', 'in:antrean'],
        ]);

        $permintaan = Permintaan::findOrFail((int) $data['permintaan_id']);
        $data['detail_ids'] = $permintaan->permintaanDetail()->pluck('id')->all();

        try {
            $layanan->catatSpesimen($permintaan, $data, $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        }

        if (($data['asal'] ?? null) === 'antrean') {
            return redirect()->route('lab-antrean.index')->with('sukses', 'Pengambilan spesimen dicatat.');
        }

        return redirect()->route('spesimen.index')->with('sukses', 'Pengambilan spesimen dicatat.');
    }

    public function edit(Spesimen $spesimen): View
    {
        return view('lab.spesimen.edit', compact('spesimen'));
    }

    public function update(Request $request, Spesimen $spesimen, SpesimenService $layanan): RedirectResponse
    {
        $data = $request->validate([
            'status' => ['required', 'in:menunggu_diambil,diambil,diterima,ditolak'],
            'catatan' => ['nullable', 'string', 'max:255'],
        ]);

        try {
            $layanan->ubahStatus($spesimen, $data['status'], $data['catatan'] ?? null, $request->user());
        } catch (DataTerkunciException $e) {
            return back()->with('galat', $e->getMessage());
        }

        return redirect()->route('spesimen.index')->with('sukses', 'Status spesimen diperbarui.');
    }
}
