<?php

namespace App\Services\Apotek;

use App\Models\Apotek\StokBatch;
use App\Models\Erm\Resep;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ResepApotekService
{
    /**
     * @return array<int, string> obat_id => total stok batch belum kedaluwarsa
     */
    public function stokPerItem(Resep $resep): array
    {
        $obatIds = $resep->resepItem()->pluck('obat_id')->filter()->unique()->all();

        if ($obatIds === []) {
            return [];
        }

        return StokBatch::query()
            ->whereIn('obat_id', $obatIds)
            ->where('jumlah_sisa', '>', 0)
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->groupBy('obat_id')
            ->selectRaw('obat_id, SUM(jumlah_sisa) as total')
            ->pluck('total', 'obat_id')
            ->map(fn ($total) => bcadd((string) $total, '0', 2))
            ->all();
    }

    public function validasi(Resep $resep, User $oleh): Resep
    {
        return DB::transaction(function () use ($resep, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            $this->pastikanStatus($terkunci, 'diterbitkan');
            $this->pastikanHanyaReguler($terkunci);
            $this->pastikanAdaItem($terkunci);

            $stok = $this->stokPerItem($terkunci);

            foreach ($terkunci->resepItem()->with('obat')->get() as $item) {
                if ($item->obat === null) {
                    throw new InvalidArgumentException('Obat pada resep tidak ditemukan.');
                }

                $tersedia = $stok[$item->obat_id] ?? '0.00';

                if (bccomp($tersedia, (string) $item->jumlah, 2) < 0) {
                    throw new StokTidakCukupException(
                        "Stok {$item->obat->nama} tidak mencukupi: diminta {$item->jumlah}, tersedia {$tersedia}."
                    );
                }
            }

            $terkunci->update([
                'status' => 'divalidasi',
                'apoteker_id' => $oleh->id,
                'divalidasi_pada' => now(),
            ]);

            LogAktivitas::catat($oleh, 'validasi_resep', 'erm_resep', $terkunci->id);

            return $terkunci->refresh();
        });
    }

    private function pastikanStatus(Resep $resep, string $status): void
    {
        if ($resep->status !== $status) {
            throw new InvalidArgumentException("Resep berstatus {$resep->status} tidak dapat diproses.");
        }
    }

    private function pastikanHanyaReguler(Resep $resep): void
    {
        if ($resep->resepItem()->where('jenis', '!=', 'reguler')->exists()) {
            throw new InvalidArgumentException('Resep ini memuat item racikan. Validasi dan penyerahan racikan tersedia pada tahap berikutnya.');
        }
    }

    private function pastikanAdaItem(Resep $resep): void
    {
        if (! $resep->resepItem()->exists()) {
            throw new InvalidArgumentException('Resep tidak memiliki item.');
        }
    }
}
