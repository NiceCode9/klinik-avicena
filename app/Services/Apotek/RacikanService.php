<?php

namespace App\Services\Apotek;

use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\StokBatch;
use App\Models\Erm\Resep;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Konfirmasi selesai diracik: potong seluruh bahan racikan dalam satu transaksi (business-rules §8.5).
 */
class RacikanService
{
    public function __construct(
        private StokService $stok,
        private HargaJualService $harga,
    ) {}

    public function selesaiDiracik(Resep $resep, User $oleh): Resep
    {
        return DB::transaction(function () use ($resep, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'divalidasi') {
                throw new InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat dikonfirmasi selesai diracik.");
            }

            $items = $terkunci->resepItem()
                ->where('jenis', 'racikan')
                ->with(['resepRacikanBahan.obat'])
                ->get();

            if ($items->isEmpty()) {
                throw new InvalidArgumentException('Resep tidak memiliki item racikan.');
            }

            foreach ($items as $item) {
                if ($item->resepRacikanBahan->isEmpty()) {
                    throw new InvalidArgumentException('Racikan wajib memiliki minimal satu bahan.');
                }

                foreach ($item->resepRacikanBahan as $bahan) {
                    if ($bahan->obat === null) {
                        throw new InvalidArgumentException('Obat bahan racikan tidak ditemukan.');
                    }

                    if ($bahan->obat->margin_persen === null) {
                        throw new InvalidArgumentException("Margin obat {$bahan->obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum meracik.");
                    }
                }
            }

            $nilaiJasa = Pengaturan::where('kunci', 'biaya_jasa_racik')->value('nilai');
            $jasaRacik = $nilaiJasa === null || $nilaiJasa === '' ? '0.00' : bcadd((string) $nilaiJasa, '0', 2);

            foreach ($items as $item) {
                $subtotal = '0';

                foreach ($item->resepRacikanBahan as $bahan) {
                    $dipakai = $this->stok->kurangi(
                        $bahan->obat,
                        (string) $bahan->jumlah_bahan,
                        'racikan',
                        $item,
                        $oleh,
                    );

                    $batch = StokBatch::with('penerimaanDetail.penerimaan')
                        ->whereIn('id', array_keys($dipakai))
                        ->get()
                        ->keyBy('id');

                    foreach ($dipakai as $batchId => $jumlahBatch) {
                        $baris = $batch->get($batchId);
                        $harga = $this->harga->perBatch($baris, $bahan->obat);

                        PengeluaranResep::create([
                            'resep_item_id' => $item->id,
                            'stok_batch_id' => $baris->id,
                            'obat_id' => $bahan->obat_id,
                            'jumlah' => $jumlahBatch,
                            'harga_jual_satuan' => $harga,
                        ]);

                        $subtotal = bcadd($subtotal, bcmul($jumlahBatch, $harga, 6), 6);
                    }
                }

                $subtotal = number_format(round((float) $subtotal, 2), 2, '.', '');

                $item->update([
                    'harga_satuan' => $this->harga->bagi($subtotal, (string) $item->jumlah),
                    'biaya_jasa_racik' => $jasaRacik,
                ]);
            }

            $terkunci->update(['status' => 'diracik']);

            LogAktivitas::catat($oleh, 'diracik_resep', 'erm_resep', $terkunci->id);

            return $terkunci->refresh();
        }, 3);
    }
}
