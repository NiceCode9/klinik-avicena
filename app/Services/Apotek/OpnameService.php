<?php

namespace App\Services\Apotek;

use App\Models\Apotek\Opname;
use App\Models\Apotek\OpnameDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class OpnameService
{
    public function __construct(private StokService $stok) {}

    /**
     * @param  array{tanggal: string, catatan?: string|null}  $data
     */
    public function simpan(array $data, User $oleh): Opname
    {
        return DB::transaction(function () use ($data, $oleh) {
            $penghitung = $this->kunciPenomoran();

            if (Opname::where('status', 'draf')->lockForUpdate()->first() !== null) {
                throw new InvalidArgumentException('Masih ada draf opname. Selesaikan atau batalkan draf tersebut.');
            }

            $batch = StokBatch::with('obat')
                ->orderBy('obat_id')
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->get();

            if ($batch->isEmpty()) {
                throw new InvalidArgumentException('Tidak ada batch untuk diopname.');
            }

            $opname = Opname::create([
                'no_opname' => $this->nomorOpname($penghitung),
                'tanggal' => $data['tanggal'],
                'apoteker_id' => $oleh->id,
                'status' => 'draf',
                'catatan' => $data['catatan'] ?? null,
            ]);

            foreach ($batch as $item) {
                OpnameDetail::create([
                    'opname_id' => $opname->id,
                    'stok_batch_id' => $item->id,
                    'stok_sistem' => (string) $item->jumlah_sisa,
                    'stok_fisik' => (string) $item->jumlah_sisa,
                    'selisih' => '0.00',
                    'keterangan' => null,
                ]);
            }

            LogAktivitas::catat($oleh, 'mulai_opname', 'apt_opname', $opname->id, [
                'no_opname' => $opname->no_opname,
            ]);

            return $opname->refresh();
        });
    }

    /**
     * @param  array{detail: array<int, array{opname_detail_id: int, stok_fisik: string, keterangan?: string|null}>}  $data
     */
    public function perbarui(Opname $opname, array $data, User $oleh): Opname
    {
        return DB::transaction(function () use ($opname, $data, $oleh) {
            $terkunci = Opname::whereKey($opname->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Opname berstatus {$terkunci->status} tidak dapat diubah.");
            }

            $this->terapkanDetail($terkunci, $data['detail']);

            LogAktivitas::catat($oleh, 'simpan_opname', 'apt_opname', $terkunci->id, [
                'no_opname' => $terkunci->no_opname,
            ]);

            return $terkunci->refresh();
        });
    }

    public function batal(Opname $opname, User $oleh): Opname
    {
        return DB::transaction(function () use ($opname, $oleh) {
            $terkunci = Opname::whereKey($opname->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Opname berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            $terkunci->update(['status' => 'batal']);

            LogAktivitas::catat($oleh, 'batal_opname', 'apt_opname', $terkunci->id, [
                'no_opname' => $terkunci->no_opname,
            ]);

            return $terkunci->refresh();
        });
    }

    public function muatBatchBaru(Opname $opname, User $oleh): int
    {
        return DB::transaction(function () use ($opname, $oleh) {
            $terkunci = Opname::whereKey($opname->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Opname berstatus {$terkunci->status} tidak dapat dimuat batch baru.");
            }

            $idAda = $terkunci->opnameDetail()->pluck('stok_batch_id')->all();
            $baru = StokBatch::whereNotIn('id', $idAda)
                ->orderBy('obat_id')
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->get();

            foreach ($baru as $batch) {
                OpnameDetail::create([
                    'opname_id' => $terkunci->id,
                    'stok_batch_id' => $batch->id,
                    'stok_sistem' => (string) $batch->jumlah_sisa,
                    'stok_fisik' => (string) $batch->jumlah_sisa,
                    'selisih' => '0.00',
                    'keterangan' => null,
                ]);
            }

            if ($baru->isNotEmpty()) {
                LogAktivitas::catat($oleh, 'muat_batch_opname', 'apt_opname', $terkunci->id, [
                    'no_opname' => $terkunci->no_opname,
                    'jumlah' => $baru->count(),
                ]);
            }

            return $baru->count();
        });
    }

    /**
     * @param  array{detail: array<int, array{opname_detail_id: int, stok_fisik: string, keterangan?: string|null}>}  $data
     */
    public function finalkan(Opname $opname, User $oleh, ?array $data = null): Opname
    {
        return DB::transaction(function () use ($opname, $oleh, $data) {
            $terkunci = Opname::whereKey($opname->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'draf') {
                throw new InvalidArgumentException("Opname berstatus {$terkunci->status} tidak dapat difinalkan.");
            }

            if ($data !== null) {
                $this->terapkanDetail($terkunci, $data['detail']);
            }

            $detail = $terkunci->opnameDetail()->orderBy('id')->get();

            if ($detail->isEmpty()) {
                throw new InvalidArgumentException('Opname tidak memiliki rincian batch.');
            }

            if (StokBatch::whereNotIn('id', $detail->pluck('stok_batch_id'))->lockForUpdate()->first() !== null) {
                throw new InvalidArgumentException('Ada batch baru yang belum masuk opname. Muat batch baru terlebih dahulu.');
            }

            $idBatch = $detail->pluck('stok_batch_id');
            $stale = Opname::where('status', 'final')
                ->whereKeyNot($terkunci->id)
                ->whereNotNull('finalized_pada')
                ->where('finalized_pada', '>', $terkunci->created_at)
                ->whereHas('opnameDetail', fn ($query) => $query->whereIn('stok_batch_id', $idBatch))
                ->exists();

            if ($stale) {
                throw new InvalidArgumentException('Ada opname lain yang difinalkan setelah draf ini dibuat. Buat opname baru.');
            }

            // Urutan lock sama dengan FEFO StokService::kurangi agar tidak deadlock dengan pengeluaran.
            $batchPerId = StokBatch::whereIn('id', $detail->pluck('stok_batch_id'))
                ->orderBy('obat_id')
                ->orderBy('tanggal_kedaluwarsa')
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            foreach ($detail as $baris) {
                $batch = $batchPerId->get($baris->stok_batch_id);

                if ($batch === null) {
                    throw new InvalidArgumentException('Batch opname tidak ditemukan.');
                }

                $sistem = (string) $batch->jumlah_sisa;
                $fisik = (string) $baris->stok_fisik;
                $selisih = bcsub($fisik, $sistem, 2);

                $baris->update([
                    'stok_sistem' => $sistem,
                    'selisih' => $selisih,
                ]);

                if (bccomp($selisih, '0', 2) !== 0) {
                    $this->stok->sesuaikan($batch, $fisik, $terkunci, $oleh);
                }
            }

            $terkunci->update([
                'status' => 'final',
                'finalized_pada' => now()->format('Y-m-d H:i:s.u'),
            ]);

            LogAktivitas::catat($oleh, 'final_opname', 'apt_opname', $terkunci->id, [
                'no_opname' => $terkunci->no_opname,
            ]);

            return $terkunci->refresh();
        });
    }

    /**
     * @param  array<int, array{stok_fisik: string, keterangan?: string|null}>  $baris
     */
    private function terapkanDetail(Opname $opname, array $baris): void
    {
        $detail = $opname->opnameDetail()->get()->keyBy('id');
        $idDetail = $detail->keys()->sort()->values()->all();
        $idKirim = collect(array_keys($baris))
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        if ($idDetail !== $idKirim) {
            throw new InvalidArgumentException('Semua detail opname wajib dikirim.');
        }

        foreach ($baris as $id => $item) {
            $row = $detail->get((int) $id);

            if ($row === null) {
                throw new InvalidArgumentException('Detail opname tidak ditemukan pada opname ini.');
            }

            $fisik = (string) $item['stok_fisik'];

            if (bccomp($fisik, '0', 2) < 0) {
                throw new InvalidArgumentException('Stok fisik tidak boleh negatif.');
            }

            $row->update([
                'stok_fisik' => $fisik,
                'selisih' => bcsub($fisik, (string) $row->stok_sistem, 2),
                'keterangan' => $item['keterangan'] ?? null,
            ]);
        }
    }

    private function kunciPenomoran(): Pengaturan
    {
        $sekarang = now();

        Pengaturan::insertOrIgnore([
            'kunci' => 'no_opname_terakhir',
            'nilai' => '0',
            'keterangan' => 'Nomor stock opname terakhir (otomatis)',
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ]);

        return Pengaturan::where('kunci', 'no_opname_terakhir')
            ->lockForUpdate()
            ->firstOrFail();
    }

    private function nomorOpname(Pengaturan $penghitung): string
    {
        $tanggal = now()->format('Ymd');

        [$tanggalTerakhir, $nomorTerakhir] = array_pad(
            explode(':', (string) $penghitung->nilai, 2),
            2,
            '0',
        );

        $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;

        $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

        return sprintf('OP-%s-%04d', $tanggal, $nomor);
    }
}
