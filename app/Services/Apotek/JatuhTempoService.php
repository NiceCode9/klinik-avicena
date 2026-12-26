<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Penerimaan;
use Illuminate\Support\Collection;

class JatuhTempoService
{
    public function __construct(private HistoryPembelianService $history) {}

    /**
     * @return Collection<int, Penerimaan>
     */
    public function daftar(string $tampilan = 'belum'): Collection
    {
        $query = Penerimaan::with(['supplier' => fn ($query) => $query->withTrashed()])
            ->where('status', 'aktif')
            ->whereNotNull('tanggal_jatuh_tempo')
            ->whereDate('tanggal_jatuh_tempo', '<=', today()->addDays(7));

        if ($tampilan === 'lunas') {
            $query->whereDate('tanggal_jatuh_tempo', '>=', today()->subDays(30))
                ->orderByDesc('tanggal_jatuh_tempo')
                ->orderByDesc('id');
        } else {
            $query->orderBy('tanggal_jatuh_tempo')
                ->orderBy('id');
        }

        $hasil = $this->history->tempelAtribut($query->get());

        $hasil = $tampilan === 'lunas'
            ? $hasil->filter(fn (Penerimaan $p) => $p->status_bayar === 'lunas')
            : $hasil->filter(fn (Penerimaan $p) => bccomp((string) $p->sisa_bayar, '0', 2) > 0);

        return $hasil->map(function (Penerimaan $penerimaan) {
            [$teks, $kelas] = $this->pemberitahuanUntuk($penerimaan);
            $penerimaan->setAttribute('pemberitahuan', $teks);
            $penerimaan->setAttribute('kelas_pemberitahuan', $kelas);

            return $penerimaan;
        })->values();
    }

    /**
     * @param  Collection<int, Penerimaan>  $belum
     * @return array{lewat: array{jumlah: int, total: string}, hari_ini: array{jumlah: int, total: string}, tujuh_hari: array{jumlah: int, total: string}}
     */
    public function ringkasan(Collection $belum): array
    {
        $ringkasan = [
            'lewat' => ['jumlah' => 0, 'total' => '0.00'],
            'hari_ini' => ['jumlah' => 0, 'total' => '0.00'],
            'tujuh_hari' => ['jumlah' => 0, 'total' => '0.00'],
        ];

        foreach ($belum as $penerimaan) {
            $jatuhTempo = $penerimaan->tanggal_jatuh_tempo;

            $kunci = $jatuhTempo->lt(today())
                ? 'lewat'
                : ($jatuhTempo->eq(today()) ? 'hari_ini' : 'tujuh_hari');

            $ringkasan[$kunci]['jumlah']++;
            $ringkasan[$kunci]['total'] = bcadd($ringkasan[$kunci]['total'], (string) $penerimaan->sisa_bayar, 2);
        }

        return $ringkasan;
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function pemberitahuanUntuk(Penerimaan $penerimaan): array
    {
        if ($penerimaan->status_bayar === 'lunas') {
            return ['Sudah Dilunasi', 'success'];
        }

        $jatuhTempo = $penerimaan->tanggal_jatuh_tempo;
        $selisih = (int) today()->diffInDays($jatuhTempo, false);

        if ($selisih < 0) {
            return ['Faktur ini sudah lewat jatuh tempo '.abs($selisih).' hari', 'danger'];
        }

        if ($selisih === 0) {
            return ['Faktur ini jatuh tempo hari ini', 'danger'];
        }

        return ['Faktur ini akan jatuh tempo dalam '.$selisih.' hari', 'danger'];
    }
}
