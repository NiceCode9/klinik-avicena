<?php

namespace App\Services\Apotek;

use App\Events\ResepDiserahkan;
use App\Models\Apotek\PengeluaranResep;
use App\Models\Apotek\StokBatch;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Apotek\Exceptions\StokTidakCukupException;
use App\Services\Billing\TagihanService;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ResepApotekService
{
    public function __construct(
        private StokService $stok,
        private TagihanService $tagihan,
        private StatusKunjunganService $statusKunjungan,
        private HargaJualService $harga,
    ) {}

    /**
     * @return array<int, string> obat_id => total stok batch belum kedaluwarsa
     */
    public function stokPerItem(Resep $resep): array
    {
        $obatIds = $resep->resepItem()
            ->with(['resepRacikanBahan'])
            ->get()
            ->flatMap(fn ($item) => $item->jenis === 'reguler'
                ? [$item->obat_id]
                : $item->resepRacikanBahan->pluck('obat_id'))
            ->filter()
            ->unique()
            ->all();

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

    /**
     * @return array<int, string> obat_id => total kebutuhan seluruh item dan bahan
     */
    public function kebutuhanPerObat(Resep $resep): array
    {
        $items = $resep->relationLoaded('resepItem')
            ? $resep->resepItem
            : $resep->resepItem()->with(['obat', 'resepRacikanBahan.obat'])->get();

        return $this->kebutuhan($items);
    }

    public function validasi(Resep $resep, User $oleh): Resep
    {
        return DB::transaction(function () use ($resep, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            $this->pastikanStatus($terkunci, 'diterbitkan');
            $this->pastikanAdaItem($terkunci);

            $stok = $this->stokPerItem($terkunci);
            $items = $terkunci->resepItem()->with(['obat', 'resepRacikanBahan.obat'])->get();
            $nama = [];

            foreach ($items as $item) {
                if ($item->jenis === 'reguler') {
                    if ($item->obat === null) {
                        throw new InvalidArgumentException('Obat pada resep tidak ditemukan.');
                    }

                    $nama[$item->obat_id] = $item->obat->nama;

                    continue;
                }

                if ($item->resepRacikanBahan->isEmpty()) {
                    throw new InvalidArgumentException('Racikan wajib memiliki minimal satu bahan.');
                }

                foreach ($item->resepRacikanBahan as $bahan) {
                    if ($bahan->obat === null) {
                        throw new InvalidArgumentException('Obat bahan racikan tidak ditemukan.');
                    }

                    $nama[$bahan->obat_id] = $bahan->obat->nama;
                }
            }

            $butuh = $this->kebutuhan($items);

            foreach ($butuh as $obatId => $jumlah) {
                $tersedia = $stok[$obatId] ?? '0.00';

                if (bccomp($tersedia, $jumlah, 2) < 0) {
                    throw new StokTidakCukupException(
                        "Stok {$nama[$obatId]} tidak mencukupi: diminta {$jumlah}, tersedia {$tersedia}."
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

    /**
     * @return array<int, PengeluaranResep>
     */
    public function serahkan(Resep $resep, User $oleh): array
    {
        return DB::transaction(function () use ($resep, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            $items = $terkunci->resepItem()
                ->with(['obat', 'racikan', 'pengeluaranResep'])
                ->get();

            $adaRacikan = $items->contains(fn ($item) => $item->jenis === 'racikan');

            if ($adaRacikan && $terkunci->status === 'divalidasi') {
                throw new InvalidArgumentException('Racikan belum dikonfirmasi selesai diracik.');
            }

            $this->pastikanStatus($terkunci, $adaRacikan ? 'diracik' : 'divalidasi');
            $this->pastikanAdaItem($terkunci);

            foreach ($items as $item) {
                if ($item->jenis === 'reguler') {
                    if ($item->obat === null) {
                        throw new InvalidArgumentException('Obat pada resep tidak ditemukan.');
                    }

                    if ($item->obat->margin_persen === null) {
                        throw new InvalidArgumentException("Margin obat {$item->obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum menyerahkan resep.");
                    }

                    continue;
                }

                if ($item->pengeluaranResep->isEmpty()) {
                    throw new InvalidArgumentException('Racikan belum dikonfirmasi selesai diracik.');
                }
            }

            $kunjungan = $terkunci->pemeriksaan->kunjungan;
            $tagihan = $this->tagihan->susunFarmasi($kunjungan);
            $embalase = (string) (Pengaturan::where('kunci', 'embalase')->value('nilai') ?? '0');

            foreach ($items as $item) {
                if ($item->jenis === 'racikan') {
                    $subtotal = $this->subtotalBatch($item->pengeluaranResep);
                    $nama = $item->nama_racikan ?? $item->racikan?->nama_menu ?? 'Racikan';

                    $this->tagihan->tambahDetail($tagihan, [
                        'komponen' => 'obat',
                        'referensi_tipe' => 'erm_resep_item',
                        'referensi_id' => $item->id,
                        'deskripsi' => $nama,
                        'jumlah' => '1',
                        'harga_satuan' => $subtotal,
                    ]);

                    $this->tagihan->tambahDetail($tagihan, [
                        'komponen' => 'jasa_racik',
                        'referensi_tipe' => 'erm_resep_item',
                        'referensi_id' => $item->id,
                        'deskripsi' => 'Jasa racik',
                        'jumlah' => '1',
                        'harga_satuan' => (string) $item->biaya_jasa_racik,
                    ]);

                    continue;
                }

                $obat = $item->obat;
                $dipakai = $this->stok->kurangi($obat, (string) $item->jumlah, 'resep', $item, $oleh);
                $batch = StokBatch::with('penerimaanDetail.penerimaan')
                    ->whereIn('id', array_keys($dipakai))
                    ->get()
                    ->keyBy('id');

                $subtotal = '0';

                foreach ($dipakai as $batchId => $jumlahBatch) {
                    $baris = $batch->get($batchId);
                    $harga = $this->harga->perBatch($baris, $obat);

                    PengeluaranResep::create([
                        'resep_item_id' => $item->id,
                        'stok_batch_id' => $baris->id,
                        'obat_id' => $obat->id,
                        'jumlah' => $jumlahBatch,
                        'harga_jual_satuan' => $harga,
                    ]);

                    $subtotal = bcadd($subtotal, bcmul($jumlahBatch, $harga, 6), 6);
                }

                $subtotal = number_format(round((float) $subtotal, 2), 2, '.', '');
                $item->update(['harga_satuan' => $this->harga->bagi($subtotal, (string) $item->jumlah)]);

                $this->tagihan->tambahDetail($tagihan, [
                    'komponen' => 'obat',
                    'referensi_tipe' => 'erm_resep_item',
                    'referensi_id' => $item->id,
                    'deskripsi' => $obat->nama,
                    'jumlah' => '1',
                    'harga_satuan' => $subtotal,
                ]);

                $this->tagihan->tambahDetail($tagihan, [
                    'komponen' => 'embalase',
                    'referensi_tipe' => 'erm_resep_item',
                    'referensi_id' => $item->id,
                    'deskripsi' => 'Embalase',
                    'jumlah' => '1',
                    'harga_satuan' => $embalase,
                ]);
            }

            $terkunci->update([
                'status' => 'diserahkan',
                'apoteker_id' => $terkunci->apoteker_id ?? $oleh->id,
                'diserahkan_pada' => now(),
            ]);

            LogAktivitas::catat($oleh, 'serahkan_resep', 'erm_resep', $terkunci->id);

            $pengeluaran = PengeluaranResep::query()
                ->whereIn('resep_item_id', $items->pluck('id'))
                ->orderBy('id')
                ->get()
                ->all();

            ResepDiserahkan::dispatch($terkunci->refresh(), $pengeluaran);

            if ($this->semuaResepDiserahkan($kunjungan)) {
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            return $pengeluaran;
        }, 3);
    }

    public function batalkanValidasi(Resep $resep, User $oleh): Resep
    {
        return DB::transaction(function () use ($resep, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            $this->pastikanStatus($terkunci, 'divalidasi');

            $pemeriksaan = Pemeriksaan::whereKey($terkunci->pemeriksaan_id)->lockForUpdate()->firstOrFail();

            if ($pemeriksaan->dikunci) {
                throw new InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Validasi tidak dapat dibatalkan.');
            }

            $terkunci->update([
                'status' => 'diterbitkan',
                'apoteker_id' => null,
                'divalidasi_pada' => null,
            ]);

            LogAktivitas::catat($oleh, 'batal_validasi_resep', 'erm_resep', $terkunci->id);

            return $terkunci->refresh();
        });
    }

    public function batalkan(Resep $resep, User $oleh, string $alasan): Resep
    {
        $alasan = trim($alasan);

        if ($alasan === '') {
            throw new InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($resep, $oleh, $alasan) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            if (! in_array($terkunci->status, ['diterbitkan', 'divalidasi'], true)) {
                throw new InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            $terkunci->update(['status' => 'batal', 'catatan' => $alasan]);

            LogAktivitas::catat($oleh, 'batal_resep', 'erm_resep', $terkunci->id, ['alasan' => $alasan]);

            $kunjungan = $terkunci->pemeriksaan->kunjungan;

            if ($this->semuaResepDiserahkan($kunjungan)) {
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            return $terkunci->refresh();
        });
    }

    /**
     * @param  Collection<int, PengeluaranResep>  $pengeluaran
     */
    private function subtotalBatch(Collection $pengeluaran): string
    {
        $subtotal = '0';

        foreach ($pengeluaran as $baris) {
            $subtotal = bcadd($subtotal, bcmul((string) $baris->jumlah, (string) $baris->harga_jual_satuan, 6), 6);
        }

        return number_format(round((float) $subtotal, 2), 2, '.', '');
    }

    private function semuaResepDiserahkan(Kunjungan $kunjungan): bool
    {
        return ! Resep::whereHas('pemeriksaan', fn ($q) => $q->where('kunjungan_id', $kunjungan->id))
            ->whereNotIn('status', ['diserahkan', 'batal'])
            ->exists();
    }

    private function pastikanStatus(Resep $resep, string $status): void
    {
        if ($resep->status !== $status) {
            throw new InvalidArgumentException("Resep berstatus {$resep->status} tidak dapat diproses.");
        }
    }

    /**
     * @param  Collection<int, ResepItem>  $items
     * @return array<int, string>
     */
    private function kebutuhan(Collection $items): array
    {
        $butuh = [];

        foreach ($items as $item) {
            if ($item->jenis === 'reguler') {
                if ($item->obat !== null) {
                    $butuh[$item->obat_id] = bcadd($butuh[$item->obat_id] ?? '0', (string) $item->jumlah, 2);
                }

                continue;
            }

            foreach ($item->resepRacikanBahan as $bahan) {
                if ($bahan->obat === null) {
                    continue;
                }

                $butuh[$bahan->obat_id] = bcadd($butuh[$bahan->obat_id] ?? '0', (string) $bahan->jumlah_bahan, 2);
            }
        }

        return $butuh;
    }

    private function pastikanAdaItem(Resep $resep): void
    {
        if (! $resep->resepItem()->exists()) {
            throw new InvalidArgumentException('Resep tidak memiliki item.');
        }
    }
}
