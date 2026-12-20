<?php

namespace Database\Seeders;

use App\Models\Apotek\Penerimaan;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Services\Apotek\PenerimaanService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Seeder;

/**
 * Stok awal contoh untuk pengujian (termasuk alur SATUSEHAT): satu faktur
 * penerimaan berisi obat-obat dari katalog yang sudah ada, atau obat contoh
 * bila katalog masih kosong. Jalankan manual:
 * php artisan db:seed --class=ObatMasukContohSeeder
 * Tidak dijalankan oleh DatabaseSeeder agar tidak mengisi stok di instalasi produksi.
 */
class ObatMasukContohSeeder extends Seeder
{
    private const NO_FAKTUR = 'SEEDER-OBAT-MASUK';

    private const JUMLAH_CONTOH = [10, 20, 5, 50, 100, 15, 30];

    public function run(): void
    {
        $supplier = Supplier::firstOrCreate(
            ['nama' => 'Supplier Seeder'],
            ['aktif' => true],
        );

        if (Penerimaan::where('supplier_id', $supplier->id)->where('no_faktur', self::NO_FAKTUR)->exists()) {
            $this->command?->warn('Penerimaan seeder sudah ada, dilewati.');

            return;
        }

        $obatList = Obat::where('aktif', true)->orderBy('nama')->take(15)->get();

        if ($obatList->isEmpty()) {
            $obatList = $this->obatContoh();
        }

        foreach ($obatList as $obat) {
            if ($obat->margin_persen === null) {
                $obat->update(['margin_persen' => 20]);
            }
        }

        $oleh = User::orderBy('id')->first() ?? User::create([
            'nama' => 'Seeder Obat Masuk',
            'username' => 'seeder',
            'email' => 'seeder@klinik.test',
            'password' => 'password',
            'peran_id' => Peran::firstOrCreate(['nama' => 'admin'])->id,
            'aktif' => true,
        ]);

        $detail = $obatList->map(function (Obat $obat, int $i) {
            return [
                'obat_id' => $obat->id,
                'nomor_bets' => 'BSEED-'.str_pad((string) ($i + 1), 3, '0', STR_PAD_LEFT),
                'tanggal_kedaluwarsa' => today()->addMonths(6 + ($i % 12))->endOfMonth()->toDateString(),
                'jumlah' => (string) self::JUMLAH_CONTOH[$i % count(self::JUMLAH_CONTOH)],
                'harga_beli' => (string) (2500 + (($i + 1) * 373 % 20000)),
            ];
        })->all();

        app(PenerimaanService::class)->simpan([
            'supplier_id' => $supplier->id,
            'no_faktur' => self::NO_FAKTUR,
            'tanggal_faktur' => today()->subWeek()->toDateString(),
            'tanggal_terima' => today()->subWeek()->toDateString(),
            'ppn_persen' => '11',
            'catatan' => 'Stok awal seeder untuk pengujian.',
            'detail' => $detail,
        ], $oleh);

        $this->command?->info('Penerimaan seeder dibuat untuk '.count($detail).' obat.');
    }

    /**
     * Obat contoh bila katalog masih kosong, agar seeder tetap bisa dipakai
     * pada database baru untuk pengujian alur resep sampai SATUSEHAT.
     *
     * @return Collection<int, Obat>
     */
    private function obatContoh(): Collection
    {
        $satuan = Satuan::firstOrCreate(['nama' => 'Tablet']);
        $kategori = KategoriObat::firstOrCreate(['nama' => 'Obat']);

        $contoh = [
            ['SEED-001', 'Paracetamol 500 mg'],
            ['SEED-002', 'Ibuprofen 400 mg'],
            ['SEED-003', 'Amoxicilin 500 mg'],
            ['SEED-004', 'Cetirizin 10 mg'],
            ['SEED-005', 'Omeprazole 20 mg'],
        ];

        foreach ($contoh as [$kode, $nama]) {
            Obat::firstOrCreate(['kode' => $kode], [
                'nama' => $nama,
                'kategori_obat_id' => $kategori->id,
                'satuan_id' => $satuan->id,
                'golongan' => 'bebas',
                'margin_persen' => 20,
                'stok_minimum' => 0,
                'aktif' => true,
            ]);
        }

        return Obat::whereIn('kode', array_column($contoh, 0))->orderBy('kode')->get();
    }
}
