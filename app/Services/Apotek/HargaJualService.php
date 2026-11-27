<?php

namespace App\Services\Apotek;

use App\Models\Apotek\StokBatch;
use App\Models\Master\Obat;
use InvalidArgumentException;

/**
 * Harga jual obat dihitung saat batch keluar, bukan disimpan di batch (D47, business-rules §8.5).
 */
class HargaJualService
{
    public function perBatch(StokBatch $batch, Obat $obat): string
    {
        if ($obat->margin_persen === null) {
            throw new InvalidArgumentException("Margin obat {$obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum transaksi.");
        }

        $ppn = $batch->penerimaanDetail?->penerimaan?->ppn_persen;
        $faktorPpn = $ppn === null ? '1' : bcadd('1', bcdiv((string) $ppn, '100', 6), 6);
        $faktorMargin = bcadd('1', bcdiv((string) $obat->margin_persen, '100', 6), 6);
        $harga = bcmul(bcmul((string) $batch->harga_beli, $faktorPpn, 6), $faktorMargin, 6);

        return number_format(round((float) $harga, 2), 2, '.', '');
    }

    public function bagi(string $subtotal, string $jumlah): string
    {
        if (bccomp($jumlah, '0', 2) <= 0) {
            return '0.00';
        }

        return number_format(round((float) bcdiv($subtotal, $jumlah, 6), 2), 2, '.', '');
    }
}
