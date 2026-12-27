<?php

namespace App\Services\Apotek;

use App\Models\Apotek\MutasiStok;
use App\Models\Apotek\Opname;
use App\Models\Apotek\PenjualanUmum;
use App\Models\Apotek\ReturPasien;
use App\Models\Apotek\ReturSupplier;
use App\Models\Erm\ResepItem;
use App\Models\Master\Obat;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class KartuStokService
{
    /**
     * @return array{saldo_awal: string, mutasi: Collection<int, MutasiStok>, total_masuk: string, total_keluar: string, saldo_akhir: string}
     */
    public function kartu(Obat $obat, string $dari, string $sampai): array
    {
        $awal = Carbon::parse($dari)->startOfDay();
        $akhir = Carbon::parse($sampai)->endOfDay();

        $saldoAwalRaw = MutasiStok::where('obat_id', $obat->id)
            ->where('created_at', '<', $awal)
            ->sum('jumlah');

        $saldo = bcadd((string) ($saldoAwalRaw ?: '0'), '0', 3);
        $saldoAwal = $saldo;

        $mutasi = MutasiStok::with(['stokBatch.penerimaanDetail.penerimaan.supplier', 'pembuat'])
            ->where('obat_id', $obat->id)
            ->whereBetween('created_at', [$awal, $akhir])
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $totalMasuk = '0.000';
        $totalKeluar = '0.000';

        foreach ($mutasi as $item) {
            $jumlah = bcadd((string) $item->jumlah, '0', 3);
            $saldo = bcadd($saldo, $jumlah, 3);
            $item->setAttribute('saldo_berjalan', $saldo);

            if (bccomp($jumlah, '0', 3) > 0) {
                $totalMasuk = bcadd($totalMasuk, $jumlah, 3);
            } elseif (bccomp($jumlah, '0', 3) < 0) {
                $totalKeluar = bcadd($totalKeluar, bcsub('0', $jumlah, 3), 3);
            }
        }

        $this->tempelKeterangan($mutasi);

        return [
            'saldo_awal' => $saldoAwal,
            'mutasi' => $mutasi,
            'total_masuk' => $totalMasuk,
            'total_keluar' => $totalKeluar,
            'saldo_akhir' => $saldo,
        ];
    }

    /**
     * Tempel atribut keterangan dokumen sumber pada setiap mutasi (dipakai Kartu Stock dan daftar Mutasi global).
     *
     * @param  Collection<int, MutasiStok>  $mutasi
     * @return Collection<int, MutasiStok>
     */
    public function tempelKeterangan(Collection $mutasi): Collection
    {
        $peta = $this->petaReferensi($mutasi);

        foreach ($mutasi as $item) {
            $item->setAttribute('keterangan', $this->keteranganUntuk($item, $peta));
        }

        return $mutasi;
    }

    /**
     * @return array<string, Collection<int, mixed>>
     */
    private function petaReferensi(Collection $mutasi): array
    {
        $ids = fn (string $tipe) => $mutasi->where('referensi_tipe', $tipe)->pluck('referensi_id')->unique()->values();

        return [
            'erm_resep_item' => ResepItem::with('resep.pemeriksaan.kunjungan.pasien')
                ->whereIn('id', $ids('erm_resep_item'))->get()->keyBy('id'),
            'apt_penjualan_umum' => PenjualanUmum::with('pasien')
                ->whereIn('id', $ids('apt_penjualan_umum'))->get()->keyBy('id'),
            'apt_retur_supplier' => ReturSupplier::with('supplier')
                ->whereIn('id', $ids('apt_retur_supplier'))->get()->keyBy('id'),
            'apt_retur_pasien' => ReturPasien::with('pasien')
                ->whereIn('id', $ids('apt_retur_pasien'))->get()->keyBy('id'),
            'apt_opname' => Opname::whereIn('id', $ids('apt_opname'))->get()->keyBy('id'),
        ];
    }

    /**
     * @param  array<string, Collection<int, mixed>>  $peta
     */
    private function keteranganUntuk(MutasiStok $mutasi, array $peta): string
    {
        $tanggal = $mutasi->created_at?->format('d-m-Y') ?? '-';

        return match ($mutasi->referensi_tipe) {
            'apt_penerimaan_detail' => $mutasi->stokBatch?->penerimaanDetail?->penerimaan?->supplier?->nama ?? '-',
            'erm_resep_item' => $this->keteranganResep($peta['erm_resep_item']->get($mutasi->referensi_id), $tanggal),
            'apt_penjualan_umum' => $this->keteranganPenjualan($peta['apt_penjualan_umum']->get($mutasi->referensi_id), $tanggal),
            'apt_retur_supplier' => $this->keteranganReturSupplier($peta['apt_retur_supplier']->get($mutasi->referensi_id), $tanggal),
            'apt_retur_pasien' => $this->keteranganReturPasien($peta['apt_retur_pasien']->get($mutasi->referensi_id), $tanggal),
            'apt_opname' => $peta['apt_opname']->get($mutasi->referensi_id)?->no_opname ?? '-',
            default => '-',
        };
    }

    private function keteranganResep(?ResepItem $item, string $tanggal): string
    {
        $resep = $item?->resep;
        $pasien = $resep?->pemeriksaan?->kunjungan?->pasien;

        return ($resep?->no_resep ?? '-').' | '.$tanggal.' | '.($pasien?->nama_lengkap ?? '-');
    }

    private function keteranganPenjualan(?PenjualanUmum $penjualan, string $tanggal): string
    {
        return ($penjualan?->no_penjualan ?? '-').' | '.$tanggal.' | '.($penjualan?->pasien?->nama_lengkap ?? $penjualan?->nama_pembeli ?? '-');
    }

    private function keteranganReturSupplier(?ReturSupplier $retur, string $tanggal): string
    {
        return ($retur?->no_retur ?? '-').' | '.$tanggal.' | '.($retur?->supplier?->nama ?? '-');
    }

    private function keteranganReturPasien(?ReturPasien $retur, string $tanggal): string
    {
        return ($retur?->no_retur ?? '-').' | '.$tanggal.' | '.($retur?->pasien?->nama_lengkap ?? '-');
    }
}
