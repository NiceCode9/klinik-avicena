<?php

namespace App\Services\SatuSehat;

use App\Jobs\SatuSehat\SatuSehatSyncJob;
use App\Models\SatuSehat\Sinkronisasi;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Symfony\Component\HttpFoundation\StreamedResponse;

class MonitorService
{
    /** Jeda antar job Re-sync massal agar worker tidak mengambil seluruh antrean sekaligus. */
    private const JEDA_MASSAL_DETIK = 1;

    /**
     * @param  array{tanggal?: string|null, jenis?: string|null}  $filter
     */
    public function gagal(array $filter): LengthAwarePaginator
    {
        return $this->queryFilter($filter)
            ->where('status', 'gagal')
            ->latest('id')
            ->paginate(20)
            ->withQueryString();
    }

    public function berhasilTerbaru(int $batas = 10): Collection
    {
        return Sinkronisasi::where('status', 'berhasil')
            ->latest('terkirim_pada')
            ->limit($batas)
            ->get();
    }

    public function kegagalanListenerHariIni(): int
    {
        return LogAktivitas::where('aksi', 'gagal_listener_satusehat')
            ->whereDate('created_at', today())
            ->count();
    }

    public function jumlahGagal(): int
    {
        return Sinkronisasi::where('status', 'gagal')->count();
    }

    /**
     * Ekspor CSV baris gagal (tanpa payload/respons).
     *
     * @param  array{tanggal?: string|null, jenis?: string|null}  $filter
     */
    public function eksporGagal(array $filter): StreamedResponse
    {
        $query = $this->queryFilter($filter)->where('status', 'gagal');

        return response()->streamDownload(function () use ($query) {
            $keluaran = fopen('php://output', 'w');

            fwrite($keluaran, "\xEF\xBB\xBF");
            fputcsv($keluaran, [
                'ID', 'Dibuat', 'Resource', 'Aksi', 'Referensi', 'Sub kunci',
                'Percobaan', 'IHS ID', 'Pesan galat',
            ]);

            $query->chunkById(500, function (Collection $baris) use ($keluaran) {
                foreach ($baris as $item) {
                    $pesan = (string) $item->pesan_galat;

                    // Cegah formula injection saat CSV dibuka di Excel.
                    if (preg_match('/^[=+\-@]/', $pesan)) {
                        $pesan = "'".$pesan;
                    }

                    fputcsv($keluaran, [
                        $item->id,
                        $item->created_at?->format('Y-m-d H:i:s'),
                        $item->jenis_resource,
                        $item->aksi,
                        $item->referensi_tabel.'#'.$item->referensi_id,
                        $item->sub_kunci,
                        $item->jumlah_percobaan,
                        $item->ihs_id,
                        $pesan,
                    ]);
                }
            });

            fclose($keluaran);
        }, 'satusehat-gagal-'.now()->format('Ymd-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * @return Collection<string, array<string, int>>
     */
    public function ringkasan(): Collection
    {
        return Sinkronisasi::query()
            ->selectRaw('jenis_resource, status, count(*) as jumlah')
            ->groupBy('jenis_resource', 'status')
            ->orderBy('jenis_resource')
            ->get()
            ->groupBy('jenis_resource')
            ->map(fn (Collection $baris) => [
                'menunggu' => (int) $baris->firstWhere('status', 'menunggu')?->jumlah,
                'berhasil' => (int) $baris->firstWhere('status', 'berhasil')?->jumlah,
                'gagal' => (int) $baris->firstWhere('status', 'gagal')?->jumlah,
            ]);
    }

    /**
     * @return array{encounter: int, composition: int, persen: float|null}
     */
    public function rasioHariIni(): array
    {
        $encounter = Sinkronisasi::where('jenis_resource', 'Encounter')
            ->where('aksi', 'PUT')
            ->where('sub_kunci', 'finished')
            ->where('status', 'berhasil')
            ->whereDate('terkirim_pada', today())
            ->count();

        $composition = Sinkronisasi::where('jenis_resource', 'Composition')
            ->where('status', 'berhasil')
            ->whereDate('terkirim_pada', today())
            ->count();

        return [
            'encounter' => $encounter,
            'composition' => $composition,
            'persen' => $encounter > 0 ? round($composition / $encounter * 100, 1) : null,
        ];
    }

    /**
     * @return array<int, string>
     */
    public function jenisResource(): array
    {
        return Sinkronisasi::query()
            ->distinct()
            ->orderBy('jenis_resource')
            ->pluck('jenis_resource')
            ->all();
    }

    public function resync(Sinkronisasi $baris, User $oleh, int $jedaDetik = 0): Sinkronisasi
    {
        $baris->forceFill([
            'status' => 'menunggu',
            'pesan_galat' => null,
            'jumlah_percobaan' => 0,
        ])->save();

        $job = SatuSehatSyncJob::dispatch($baris);

        if ($jedaDetik > 0) {
            $job->delay(now()->addSeconds($jedaDetik));
        }

        LogAktivitas::catat($oleh, 'resync_satusehat', 'sts_sinkronisasi', $baris->id, [
            'jenis_resource' => $baris->jenis_resource,
            'aksi' => $baris->aksi,
            'ihs_id' => $baris->ihs_id,
        ]);

        return $baris;
    }

    /**
     * @param  array{tanggal?: string|null, jenis?: string|null}  $filter
     */
    public function resyncMassal(array $filter, User $oleh): int
    {
        $jumlah = 0;
        $jeda = self::JEDA_MASSAL_DETIK;

        $this->queryFilter($filter)
            ->where('status', 'gagal')
            ->orderBy('id')
            ->chunkById(100, function (Collection $baris) use (&$jumlah, &$jeda, $oleh) {
                foreach ($baris as $item) {
                    $this->resync($item, $oleh, $jeda);
                    $jumlah++;
                    $jeda += self::JEDA_MASSAL_DETIK;
                }
            });

        LogAktivitas::catat($oleh, 'resync_satusehat_massal', 'sts_sinkronisasi', null, [
            'jumlah' => $jumlah,
            'tanggal' => $filter['tanggal'] ?? null,
            'jenis_resource' => $filter['jenis'] ?? null,
        ]);

        return $jumlah;
    }

    /**
     * @param  array{tanggal?: string|null, jenis?: string|null}  $filter
     */
    private function queryFilter(array $filter)
    {
        return Sinkronisasi::query()
            ->when($filter['tanggal'] ?? null, fn ($q, $tanggal) => $q->whereDate('created_at', $tanggal))
            ->when($filter['jenis'] ?? null, fn ($q, $jenis) => $q->where('jenis_resource', $jenis));
    }
}
