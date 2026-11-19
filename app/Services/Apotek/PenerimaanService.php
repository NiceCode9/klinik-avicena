<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Master\Obat;
use App\Models\Master\Supplier;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Penerimaan obat dari supplier (business-rules §8.3).
 */
class PenerimaanService
{
    public function __construct(private StokService $stok) {}

    /**
     * @param  array<string, mixed>  $data
     */
    public function simpan(array $data, User $oleh): Penerimaan
    {
        return DB::transaction(function () use ($data, $oleh) {
            $supplierId = (int) $data['supplier_id'];
            $noFaktur = (string) $data['no_faktur'];

            Supplier::whereKey($supplierId)->lockForUpdate()->firstOrFail();

            if (Penerimaan::where('supplier_id', $supplierId)->where('no_faktur', $noFaktur)->exists()) {
                throw new InvalidArgumentException("Faktur {$noFaktur} sudah pernah diterima dari supplier ini.");
            }

            $ppn = $data['ppn_persen'] ?? null;
            $ppn = ($ppn === null || $ppn === '') ? null : (string) $ppn;

            $penerimaan = Penerimaan::create([
                'no_faktur' => $noFaktur,
                'supplier_id' => $supplierId,
                'tanggal_faktur' => $data['tanggal_faktur'],
                'tanggal_terima' => $data['tanggal_terima'],
                'ppn_persen' => $ppn,
                'catatan' => $data['catatan'] ?? null,
                'penerima_id' => $oleh->id,
                'total' => '0',
            ]);

            $subtotal = '0';

            foreach ($data['detail'] as $baris) {
                $obat = Obat::findOrFail((int) $baris['obat_id']);

                if (Carbon::parse($baris['tanggal_kedaluwarsa'])->lt(today())) {
                    throw new InvalidArgumentException("Tanggal kedaluwarsa {$obat->nama} tidak boleh di masa lalu.");
                }

                $detail = PenerimaanDetail::create([
                    'penerimaan_id' => $penerimaan->id,
                    'obat_id' => $obat->id,
                    'nomor_bets' => $baris['nomor_bets'],
                    'tanggal_kedaluwarsa' => $baris['tanggal_kedaluwarsa'],
                    'jumlah' => $baris['jumlah'],
                    'harga_beli' => $baris['harga_beli'],
                ]);

                $this->stok->tambahBatch(
                    $detail,
                    $this->hargaJual($obat, (string) $baris['harga_beli'], $ppn),
                    $oleh,
                );

                $subtotal = bcadd(
                    $subtotal,
                    bcmul((string) $baris['jumlah'], (string) $baris['harga_beli'], 2),
                    2,
                );
            }

            $total = $ppn === null ? $subtotal : bcmul($subtotal, $this->faktor($ppn), 2);
            $penerimaan->update(['total' => bcadd($total, '0', 2)]);

            LogAktivitas::catat($oleh, 'terima_obat', 'apt_penerimaan', $penerimaan->id);

            return $penerimaan->refresh();
        });
    }

    private function hargaJual(Obat $obat, string $hargaBeli, ?string $ppn): string
    {
        $margin = (string) (Pengaturan::where('kunci', 'margin_'.$obat->golongan)->value('nilai') ?? '0');
        $harga = bcmul($hargaBeli, $this->faktor($margin), 4);

        return $ppn === null ? $harga : bcmul($harga, $this->faktor($ppn), 4);
    }

    private function faktor(string $persen): string
    {
        return bcadd('1', bcdiv($persen, '100', 6), 6);
    }
}
