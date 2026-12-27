<?php

namespace App\Http\Controllers\Apotek;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Apotek\MutasiService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class MutasiController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('izin:apotek.mutasi_penyesuaian,lihat', only: ['index']),
        ];
    }

    public function index(Request $request, MutasiService $layanan): View
    {
        $validated = $request->validate([
            'dari' => ['nullable', 'date'],
            'sampai' => ['nullable', 'date'],
            'cari' => ['nullable', 'string', 'max:50'],
            'jenis_mutasi' => ['nullable', 'in:penerimaan,resep,racikan,penjualan_umum,retur_supplier,retur_pasien,opname_plus,opname_minus,batal_penerimaan'],
            'petugas_id' => ['nullable', 'integer', 'exists:sys_pengguna,id'],
        ]);

        $dari = Carbon::parse($validated['dari'] ?? now()->startOfMonth())->toDateString();
        $sampai = Carbon::parse($validated['sampai'] ?? today())->toDateString();

        if (Carbon::parse($dari)->gt(Carbon::parse($sampai))) {
            throw ValidationException::withMessages([
                'sampai' => 'Tanggal sampai tidak boleh mendahului tanggal dari.',
            ]);
        }

        $filter = [
            'dari' => $dari,
            'sampai' => $sampai,
            'cari' => $validated['cari'] ?? null,
            'jenis_mutasi' => $validated['jenis_mutasi'] ?? null,
            'petugas_id' => $validated['petugas_id'] ?? null,
        ];

        return view('apotek.mutasi-penyesuaian.index', [
            'data' => $layanan->daftar($filter)->withQueryString(),
            'filter' => $filter,
            'daftarPetugas' => User::withTrashed()->orderBy('nama')->get(),
            'daftarJenis' => [
                'penerimaan' => 'Obat Masuk',
                'resep' => 'Pengeluaran Resep',
                'racikan' => 'Pengeluaran Racikan',
                'penjualan_umum' => 'Penjualan Umum',
                'retur_supplier' => 'Retur Supplier',
                'retur_pasien' => 'Retur Pasien',
                'opname_plus' => 'Opname Tambah',
                'opname_minus' => 'Opname Kurang',
                'batal_penerimaan' => 'Pembatalan Penerimaan',
            ],
        ]);
    }
}
