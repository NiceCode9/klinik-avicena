<?php

namespace App\Services\Erm;

use App\Events\ResepDiterbitkan;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Erm\ResepRacikanBahan;
use App\Models\Master\Obat;
use App\Models\Master\Racikan;
use App\Models\Master\Satuan;
use App\Models\Sys\LogAktivitas;
use App\Models\Sys\Pengaturan;
use App\Models\User;
use App\Services\Registrasi\StatusKunjunganService;
use Illuminate\Support\Facades\DB;

class ResepService
{
    /** Pesan tunggal untuk gerbang satu resep aktif per kunjungan. */
    public static function pesanResepAktif(Resep $resepAktif): string
    {
        return "Kunjungan ini sudah memiliki resep aktif (NoResep {$resepAktif->no_resep}, status {$resepAktif->status}). Resep baru tidak dapat dibuat.";
    }

    /** Label rute pemberian obat (kode FHIR/terminologi -> nama Indonesia). */
    public const RUTE = [
        'PO' => 'Oral',
        'SL' => 'Sublingual',
        'PR' => 'Rektal',
        'TOP' => 'Topikal',
        'INH' => 'Inhalasi',
        'IM' => 'Intramuskular',
        'IV' => 'Intravena',
        'SC' => 'Subkutan',
    ];

    public function __construct(private StatusKunjunganService $statusKunjungan) {}

    public function buatResep(Pemeriksaan $pemeriksaan, User $oleh): Resep
    {
        return DB::transaction(function () use ($pemeriksaan, $oleh) {
            // Kunci baris pemeriksaan lebih dulu agar pembuatan resep terserialisasi
            // terhadap pembayaran tagihan farmasi (PembayaranService mengunci baris yang sama).
            $pemeriksaanTerkunci = Pemeriksaan::whereKey($pemeriksaan->id)->lockForUpdate()->firstOrFail();

            if ($pemeriksaanTerkunci->dikunci) {
                throw new \InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Resep tidak dapat dibuat.');
            }

            $sudahDibayar = Tagihan::where('kunjungan_id', $pemeriksaanTerkunci->kunjungan_id)
                ->where('jenis', 'farmasi')
                ->whereHas('pembayaran')
                ->exists();

            if ($sudahDibayar) {
                throw new \InvalidArgumentException('Tagihan farmasi sudah dibayar sebagian. Resep tidak dapat dibuat sebelum pembayaran diselesaikan.');
            }

            $resepAktif = Resep::where('pemeriksaan_id', $pemeriksaanTerkunci->id)
                ->where('status', '!=', 'batal')
                ->latest('id')
                ->first();
            if ($resepAktif !== null) {
                throw new \InvalidArgumentException(self::pesanResepAktif($resepAktif));
            }

            $tanggal = now()->format('Ymd');
            $penghitung = Pengaturan::firstOrCreate(
                ['kunci' => 'no_resep_terakhir'],
                ['nilai' => '0', 'keterangan' => 'Nomor resep terakhir', 'created_at' => now(), 'updated_at' => now()],
            );
            $penghitung = Pengaturan::where('kunci', 'no_resep_terakhir')->lockForUpdate()->first();
            [$tanggalTerakhir, $nomorTerakhir] = array_pad(explode(':', (string) $penghitung->nilai, 2), 2, '0');
            $nomor = $tanggalTerakhir === $tanggal ? ((int) $nomorTerakhir) + 1 : 1;
            $penghitung->update(['nilai' => "{$tanggal}:{$nomor}"]);

            $resep = Resep::create([
                'pemeriksaan_id' => $pemeriksaan->id,
                'dokter_id' => $pemeriksaan->dokter_id,
                'no_resep' => sprintf('RP-%s-%04d', $tanggal, $nomor),
                'status' => 'diterbitkan',
            ]);

            LogAktivitas::catat($oleh, 'terbit_resep', 'erm_resep', $resep->id);
            ResepDiterbitkan::dispatch($resep);

            return $resep->fresh();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function tambahItem(Resep $resep, array $data, User $oleh): ResepItem
    {
        if ($resep->status !== 'diterbitkan') {
            throw new \RuntimeException('Resep tidak dapat diubah setelah divalidasi.');
        }

        return DB::transaction(function () use ($resep, $data, $oleh) {
            $jenis = $data['jenis'] ?? 'reguler';
            $jumlah = (float) ($data['jumlah'] ?? 0);
            if ($jumlah <= 0) {
                throw new \InvalidArgumentException('Jumlah harus lebih dari 0.');
            }

            $dosis = $data['dosis'] ?? null;
            $satuanDosis = $data['satuan_dosis'] ?? null;
            $frekuensi = $data['frekuensi'] ?? null;
            $periode = $data['periode'] ?? null;
            $satuanPeriode = $data['satuan_periode'] ?? null;
            $kodeRute = $data['kode_rute'] ?? null;
            $namaRute = $data['nama_rute'] ?? (self::RUTE[$kodeRute] ?? null);
            $lamaHari = $data['lama_hari'] ?? null;
            $aturanTambahan = $data['aturan_tambahan'] ?? null;

            if ($jenis === 'reguler') {
                $obat = Obat::findOrFail($data['obat_id']);
                $item = ResepItem::create([
                    'resep_id' => $resep->id,
                    'jenis' => 'reguler',
                    'obat_id' => $obat->id,
                    'jumlah' => $jumlah,
                    'harga_satuan' => 0,
                    'aturan_pakai' => $data['aturan_pakai'] ?? $this->aturanPakai($dosis, $satuanDosis, $frekuensi, $periode, $satuanPeriode, $kodeRute, $lamaHari, $aturanTambahan),
                    'dosis' => $dosis,
                    'satuan_dosis' => $satuanDosis,
                    'frekuensi' => $frekuensi,
                    'periode' => $periode,
                    'satuan_periode' => $satuanPeriode,
                    'kode_rute' => $kodeRute,
                    'nama_rute' => $namaRute,
                    'lama_hari' => $lamaHari,
                    'aturan_tambahan' => $aturanTambahan,
                    'catatan' => $data['catatan'] ?? null,
                ]);
            } else {
                $racikan = ! empty($data['racikan_id']) ? Racikan::find($data['racikan_id']) : null;
                $item = ResepItem::create([
                    'resep_id' => $resep->id,
                    'jenis' => 'racikan',
                    'racikan_id' => $racikan?->id,
                    'nama_racikan' => $data['nama_racikan'] ?? $racikan?->nama,
                    'jumlah' => $jumlah,
                    'harga_satuan' => 0,
                    'biaya_jasa_racik' => 0,
                    'aturan_pakai' => $data['aturan_pakai'] ?? $this->aturanPakai($dosis, $satuanDosis, $frekuensi, $periode, $satuanPeriode, $kodeRute, $lamaHari, $aturanTambahan),
                    'dosis' => $dosis,
                    'satuan_dosis' => $satuanDosis,
                    'frekuensi' => $frekuensi,
                    'periode' => $periode,
                    'satuan_periode' => $satuanPeriode,
                    'kode_rute' => $kodeRute,
                    'nama_rute' => $namaRute,
                    'lama_hari' => $lamaHari,
                    'aturan_tambahan' => $aturanTambahan,
                    'catatan' => $data['catatan'] ?? null,
                ]);

                foreach (($data['bahan'] ?? []) as $bahan) {
                    ResepRacikanBahan::create([
                        'resep_item_id' => $item->id,
                        'obat_id' => $bahan['obat_id'],
                        'jumlah_bahan' => $bahan['jumlah_bahan'],
                        'satuan_id' => $bahan['satuan_id'],
                    ]);
                }
            }

            LogAktivitas::catat($oleh, 'tambah_item_resep', 'erm_resep_item', $item->id);

            return $item->fresh();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function perbaruiDenganItem(Resep $resep, array $items, User $oleh): Resep
    {
        return DB::transaction(function () use ($resep, $items, $oleh) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'diterbitkan') {
                throw new \InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat diubah.");
            }

            if ($items === []) {
                throw new \InvalidArgumentException('Resep wajib memiliki minimal satu item.');
            }

            $sebelum = $this->payloadRiwayat($terkunci->load('resepItem.resepRacikanBahan'));

            $terkunci->resepItem()->delete();

            foreach ($items as $item) {
                $this->tambahItem($terkunci, $item, $oleh);
            }

            $hasil = $terkunci->fresh(['resepItem.resepRacikanBahan']);

            LogAktivitas::catat($oleh, 'ubah_resep', 'erm_resep', $terkunci->id, [
                'sebelum' => $sebelum,
                'sesudah' => $this->payloadRiwayat($hasil),
            ]);

            return $hasil;
        });
    }

    public function batalkan(Resep $resep, User $oleh, string $alasan): Resep
    {
        $alasan = trim($alasan);

        if ($alasan === '') {
            throw new \InvalidArgumentException('Alasan pembatalan wajib diisi.');
        }

        return DB::transaction(function () use ($resep, $oleh, $alasan) {
            $terkunci = Resep::whereKey($resep->id)->lockForUpdate()->firstOrFail();

            if ($terkunci->status !== 'diterbitkan') {
                throw new \InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat dibatalkan.");
            }

            $terkunci->update(['status' => 'batal', 'catatan' => $alasan]);

            LogAktivitas::catat($oleh, 'batal_resep', 'erm_resep', $terkunci->id, ['alasan' => $alasan]);

            $kunjungan = $terkunci->pemeriksaan->kunjungan;
            $semuaSelesai = ! Resep::whereHas('pemeriksaan', fn ($q) => $q->where('kunjungan_id', $kunjungan->id))
                ->whereNotIn('status', ['diserahkan', 'batal'])
                ->exists();

            if ($semuaSelesai) {
                $this->statusKunjungan->sinkron($kunjungan, $oleh);
            }

            return $terkunci->refresh();
        });
    }

    public function aturanPakai(
        mixed $dosis,
        ?string $satuanDosis,
        mixed $frekuensi,
        mixed $periode,
        ?string $satuanPeriode,
        ?string $kodeRute,
        mixed $lamaHari,
        ?string $aturanTambahan,
    ): string {
        $bagian = [];
        if ($dosis !== null && $satuanDosis) {
            $bagian[] = "Dosis {$dosis} {$satuanDosis}";
        }
        if ($frekuensi && $periode && $satuanPeriode) {
            $bagian[] = "{$frekuensi}x per {$periode} {$satuanPeriode}";
        }
        if ($kodeRute) {
            $bagian[] = "rute {$kodeRute}";
        }
        if ($lamaHari) {
            $bagian[] = "selama {$lamaHari} hari";
        }
        if ($aturanTambahan) {
            $bagian[] = $aturanTambahan;
        }

        return implode(', ', $bagian);
    }

    /**
     * @param  array<int, array<string, mixed>>  $items
     */
    public function buatDenganItem(Pemeriksaan $pemeriksaan, array $items, User $oleh): Resep
    {
        return DB::transaction(function () use ($pemeriksaan, $items, $oleh) {
            $resep = $this->buatResep($pemeriksaan, $oleh);

            foreach ($items as $item) {
                $this->tambahItem($resep, $item, $oleh);
            }

            return $resep->fresh(['resepItem.resepRacikanBahan']);
        });
    }

    /**
     * Data referensi form resep (daftar obat aktif dengan stok, template racikan, satuan).
     *
     * @return array{obatList: mixed, racikanList: mixed, racikanTemplates: mixed, satuanList: mixed}
     */
    public function dataReferensiForm(): array
    {
        $stok = $this->stokTersedia();
        $obatList = Obat::with('satuan')->where('aktif', true)->orderBy('nama')->get();
        $obatList->each(fn (Obat $obat) => $obat->stok_tersedia = $stok[$obat->id] ?? 0.0);
        $racikanList = Racikan::with('racikanBahan.obat', 'racikanBahan.satuan')->where('aktif', true)->orderBy('nama_menu')->get();

        return [
            'obatList' => $obatList,
            'racikanList' => $racikanList,
            'racikanTemplates' => $racikanList->mapWithKeys(fn (Racikan $racikan) => [
                $racikan->id => [
                    'nama' => $racikan->nama_menu,
                    'bahan' => $racikan->racikanBahan->map(fn ($bahan) => [
                        'obat_id' => $bahan->obat_id,
                        'jumlah_bahan' => (float) $bahan->jumlah,
                        'satuan_id' => $bahan->satuan_id,
                    ])->values()->all(),
                ],
            ])->all(),
            'satuanList' => Satuan::orderBy('nama')->get(),
        ];
    }

    /**
     * @return array<int, float> obat_id => total stok batch belum kedaluwarsa
     */
    public function stokTersedia(): array
    {
        return StokBatch::query()
            ->whereDate('tanggal_kedaluwarsa', '>=', today())
            ->groupBy('obat_id')
            ->selectRaw('obat_id, SUM(jumlah_sisa) as total')
            ->pluck('total', 'obat_id')
            ->map(fn ($total) => (float) $total)
            ->all();
    }

    public function riwayatSebelumnya(Pemeriksaan $pemeriksaan): ?Resep
    {
        $kunjungan = $pemeriksaan->kunjungan;
        if (! $kunjungan) {
            return null;
        }

        return Resep::query()
            ->where('status', '!=', 'batal')
            ->whereHas('pemeriksaan', function ($query) use ($kunjungan) {
                $query->where('kunjungan_id', '!=', $kunjungan->id)
                    ->whereHas('kunjungan', fn ($q) => $q->where('pasien_id', $kunjungan->pasien_id));
            })
            ->with(['resepItem.obat', 'resepItem.resepRacikanBahan'])
            ->orderByDesc('id')
            ->first();
    }

    /**
     * @return array<int, array<string, mixed>> item siap pre-fill form; tanpa harga
     */
    public function payloadRiwayat(Resep $resep): array
    {
        return $resep->resepItem->map(fn (ResepItem $item) => [
            'jenis' => $item->jenis,
            'obat_id' => $item->obat_id,
            'nama_obat' => $item->jenis === 'racikan' ? $item->nama_racikan : $item->obat?->nama,
            'satuan' => $item->jenis === 'racikan' ? 'Bungkus' : ($item->obat?->satuan?->nama ?? '-'),
            'nama_racikan' => $item->nama_racikan,
            'jumlah' => (float) $item->jumlah,
            'dosis' => $item->dosis !== null ? (float) $item->dosis : null,
            'satuan_dosis' => $item->satuan_dosis,
            'frekuensi' => $item->frekuensi !== null ? (int) $item->frekuensi : null,
            'periode' => $item->periode !== null ? (int) $item->periode : null,
            'satuan_periode' => $item->satuan_periode,
            'kode_rute' => $item->kode_rute,
            'lama_hari' => $item->lama_hari !== null ? (int) $item->lama_hari : null,
            'aturan_tambahan' => $item->aturan_tambahan,
            'bahan' => $item->resepRacikanBahan->map(fn (ResepRacikanBahan $bahan) => [
                'obat_id' => $bahan->obat_id,
                'jumlah_bahan' => (float) $bahan->jumlah_bahan,
                'satuan_id' => $bahan->satuan_id,
            ])->values()->all(),
        ])->values()->all();
    }

    public function salinRacikan(Resep $resep, Racikan $template, array $data, User $oleh): ResepItem
    {
        $data['jenis'] = 'racikan';
        $data['racikan_id'] = $template->id;
        $data['nama_racikan'] = $template->nama ?? $data['nama_racikan'] ?? null;
        $data['bahan'] = $template->racikanBahan->map(fn ($b) => [
            'obat_id' => $b->obat_id,
            'jumlah_bahan' => $b->jumlah,
            'satuan_id' => $b->satuan_id,
        ])->all();

        return $this->tambahItem($resep, $data, $oleh);
    }
}
