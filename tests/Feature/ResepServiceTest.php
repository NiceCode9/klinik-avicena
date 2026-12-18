<?php

use App\Events\ResepDiterbitkan;
use App\Models\Apotek\StokBatch;
use App\Models\Billing\Shift;
use App\Models\Billing\Tagihan;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Erm\ResepRacikanBahan;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Racikan;
use App\Models\Master\RacikanBahan;
use App\Models\Master\Satuan;
use App\Models\Registrasi\Kunjungan;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Billing\PembayaranService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupPemeriksaanForResep(): array
{
    $poli = Poli::factory()->create(['kode' => 'INT', 'nama' => 'Poli Penyakit Dalam', 'aktif' => true]);
    $pasien = Pasien::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $user = User::factory()->create();
    $kunjungan = app(KunjunganService::class)->buatKunjunganPoli($pasien, $poli, $dokter, $user);
    $antrean = app(AntreanService::class)->ambilNomor($poli, $kunjungan);
    app(KunjunganService::class)->simpanTtv($kunjungan, [
        'tekanan_darah_sistolik' => 120,
        'tekanan_darah_diastolik' => 80,
        'nadi' => 80,
        'frekuensi_napas' => 18,
        'suhu' => 36.5,
        'berat_badan' => 60.5,
        'tinggi_badan' => 170,
        'saturasi_oksigen' => 98,
        'gula_darah' => 110,
        'skala_nyeri' => 3,
    ], $user);
    $kunjungan->refresh();
    $antrean->refresh();
    app(AntreanService::class)->panggil($antrean);
    $antrean->refresh();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);

    return [$pemeriksaan, $user, $poli];
}

function buatObatUji(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-001',
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

test('buatResep membuat resep status diterbitkan dan memancarkan event', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();

    Event::fake([ResepDiterbitkan::class]);

    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);

    expect($resep->status)->toBe('diterbitkan')
        ->and($resep->no_resep)->toMatch('/^RP-\d{8}-\d{4}$/');

    Event::assertDispatched(ResepDiterbitkan::class);
});

test('tambahItem reguler tanpa harga dan auto aturan_pakai', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);

    $item = app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 10,
        'dosis' => 1,
        'satuan_dosis' => 'tablet',
        'frekuensi' => 3,
        'periode' => 1,
        'satuan_periode' => 'hari',
        'kode_rute' => 'PO',
        'nama_rute' => 'Per oral',
        'lama_hari' => 5,
    ], $user);

    expect((float) $item->harga_satuan)->toBe(0.0)
        ->and($item->aturan_pakai)->toContain('1 tablet')
        ->and($item->obat_id)->toBe($obat->id);
});

test('resep tidak bisa diubah setelah divalidasi', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 1,
    ], $user))->toThrow(RuntimeException::class);
});

test('racikan salin dari template', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);
    $racikan = Racikan::create(['nama_menu' => 'Puyer', 'aktif' => true]);
    RacikanBahan::create([
        'racikan_id' => $racikan->id,
        'obat_id' => $obat->id,
        'jumlah' => 2,
        'satuan_id' => $satuan->id,
    ]);

    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);

    $item = app(ResepService::class)->salinRacikan($resep, $racikan, [
        'jumlah' => 3,
        'dosis' => 1,
        'satuan_dosis' => 'bungkus',
    ], $user);

    expect($item->jenis)->toBe('racikan')
        ->and($item->resepRacikanBahan()->count())->toBe(1);
});

test('jumlah <= 0 ditolak', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);

    expect(fn () => app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 0,
    ], $user))->toThrow(InvalidArgumentException::class);
});

test('buatDenganItem menyimpan semua item dalam satu resep', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    Event::fake([ResepDiterbitkan::class]);

    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [
        [
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
        ],
        [
            'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
            'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
            'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
        ],
    ], $user);

    expect($resep->resepItem)->toHaveCount(2)
        ->and($resep->resepItem->firstWhere('jenis', 'racikan')->resepRacikanBahan)->toHaveCount(1);
    Event::assertDispatched(ResepDiterbitkan::class);
});

test('buatDenganItem rollback total jika satu item gagal', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    Event::fake([ResepDiterbitkan::class]);

    expect(fn () => app(ResepService::class)->buatDenganItem($pemeriksaan, [
        ['jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1],
        ['jenis' => 'reguler', 'obat_id' => 999999, 'jumlah' => 1],
    ], $user))->toThrow(ModelNotFoundException::class);

    expect(Resep::count())->toBe(0)
        ->and(ResepItem::count())->toBe(0);
    Event::assertNotDispatched(ResepDiterbitkan::class);
});

test('stokTersedia hanya menjumlahkan batch belum kedaluwarsa', function () {
    $obat = buatObatUji();
    StokBatch::create([
        'obat_id' => $obat->id, 'nomor_bets' => 'EXPIRED',
        'tanggal_kedaluwarsa' => today()->subDay(), 'jumlah_masuk' => 10, 'jumlah_sisa' => 10,
    ]);
    StokBatch::create([
        'obat_id' => $obat->id, 'nomor_bets' => 'VALID',
        'tanggal_kedaluwarsa' => today()->addMonth(), 'jumlah_masuk' => 7, 'jumlah_sisa' => 7,
    ]);

    expect(app(ResepService::class)->stokTersedia()[$obat->id])->toBe(7.0);
});

test('riwayatSebelumnya mengambil resep terakhir pasien dari kunjungan lain', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $pasien = $pemeriksaan->kunjungan->pasien;
    $obat = buatObatUji();

    $kunjunganLama = Kunjungan::factory()->create(['pasien_id' => $pasien->id]);
    $pemeriksaanLama = Pemeriksaan::factory()->create([
        'kunjungan_id' => $kunjunganLama->id,
        'poli_id' => $pemeriksaan->poli_id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    $resepLama = Resep::factory()->create([
        'pemeriksaan_id' => $pemeriksaanLama->id,
        'dokter_id' => $pemeriksaan->dokter_id,
    ]);
    app(ResepService::class)->tambahItem($resepLama, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);

    $riwayat = app(ResepService::class)->riwayatSebelumnya($pemeriksaan);

    expect($riwayat?->id)->toBe($resepLama->id);
});

test('payloadRiwayat memuat dosis dan bahan tanpa harga', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);

    $payload = app(ResepService::class)->payloadRiwayat($resep->fresh(['resepItem.resepRacikanBahan']));

    expect($payload[0])->toHaveKeys([
        'jenis', 'obat_id', 'jumlah', 'dosis', 'satuan_dosis', 'frekuensi', 'periode',
        'satuan_periode', 'kode_rute', 'lama_hari', 'aturan_tambahan', 'nama_racikan', 'bahan',
    ])->not->toHaveKey('harga_satuan')
        ->not->toHaveKey('biaya_jasa_racik')
        ->and($payload[0]['jumlah'])->toBe(10.0)
        ->and($payload[0]['kode_rute'])->toBe('PO');
});

test('nama rute diisi otomatis dari kode rute', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);

    $item = app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
        'kode_rute' => 'PO',
    ], $user);

    expect($item->nama_rute)->toBe('Oral');
});

function payloadItemResepUji(Obat $obat, int $jumlah = 10): array
{
    return [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => $jumlah,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ];
}

function buatObatKeduaUji(Obat $acuan): Obat
{
    return Obat::create([
        'kode' => 'OBT-002',
        'nama' => 'Ibuprofen',
        'kategori_obat_id' => $acuan->kategori_obat_id,
        'satuan_id' => $acuan->satuan_id,
        'golongan' => 'bebas_terbatas',
        'aktif' => true,
    ]);
}

test('ubah resep mengganti seluruh item selama diterbitkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $obatBaru = buatObatKeduaUji($obat);
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);

    $hasil = app(ResepService::class)->perbaruiDenganItem($resep, [payloadItemResepUji($obatBaru, 5)], $user);

    expect($hasil->fresh()->resepItem)->toHaveCount(1)
        ->and($hasil->fresh()->resepItem->first()->obat_id)->toBe($obatBaru->id)
        ->and(ResepItem::where('resep_id', $resep->id)->count())->toBe(1);
});

test('ubah resep mencatat snapshot sebelum dan sesudah ke log aktivitas', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $obatBaru = buatObatKeduaUji($obat);
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);

    app(ResepService::class)->perbaruiDenganItem($resep, [payloadItemResepUji($obatBaru, 5)], $user);

    $log = LogAktivitas::where('aksi', 'ubah_resep')->where('data_id', $resep->id)->latest('id')->first();

    expect($log?->nilai_baru['sebelum'][0]['obat_id'])->toBe($obat->id)
        ->and($log->nilai_baru['sesudah'][0]['obat_id'])->toBe($obatBaru->id);
});

test('ubah resep ditolak setelah divalidasi', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepService::class)->perbaruiDenganItem($resep, [payloadItemResepUji($obat, 3)], $user))
        ->toThrow(InvalidArgumentException::class, 'Resep berstatus divalidasi tidak dapat diubah.')
        ->and($resep->fresh()->resepItem)->toHaveCount(1);
});

test('batal resep dokter hanya dari diterbitkan dan menyimpan alasan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);

    $hasil = app(ResepService::class)->batalkan($resep, $user, 'Salah dosis, diganti resep baru');

    expect($hasil->status)->toBe('batal')
        ->and($hasil->catatan)->toBe('Salah dosis, diganti resep baru');
});

test('batal resep dokter ditolak setelah divalidasi dan tanpa alasan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);

    expect(fn () => app(ResepService::class)->batalkan($resep, $user, '   '))
        ->toThrow(InvalidArgumentException::class, 'Alasan pembatalan wajib diisi.')
        ->and($resep->fresh()->status)->toBe('diterbitkan');

    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepService::class)->batalkan($resep, $user, 'Salah dosis'))
        ->toThrow(InvalidArgumentException::class, 'Resep berstatus divalidasi tidak dapat dibatalkan.')
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('ubah resep racikan mengganti bahan dan mencatatnya di snapshot sesudah', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();
    $obatBaru = buatObatKeduaUji($obat);
    $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [[
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 3,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ]], $user);

    $hasil = app(ResepService::class)->perbaruiDenganItem($resep, [[
        'jenis' => 'racikan', 'nama_racikan' => 'Puyer Baru', 'jumlah' => 2,
        'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 2,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 3,
        'bahan' => [['obat_id' => $obatBaru->id, 'jumlah_bahan' => 0.125, 'satuan_id' => $obatBaru->satuan_id]],
    ]], $user);

    $item = $hasil->resepItem->first();

    expect($item->nama_racikan)->toBe('Puyer Baru')
        ->and($item->resepRacikanBahan)->toHaveCount(1)
        ->and($item->resepRacikanBahan->first()->obat_id)->toBe($obatBaru->id)
        ->and($item->resepRacikanBahan->first()->jumlah_bahan)->toBe('0.125')
        ->and(ResepRacikanBahan::whereHas('resepItem', fn ($q) => $q->where('resep_id', $resep->id))->count())->toBe(1);

    $log = LogAktivitas::where('aksi', 'ubah_resep')->where('data_id', $resep->id)->latest('id')->first();

    expect($log->nilai_baru['sebelum'][0]['bahan'][0]['obat_id'])->toBe($obat->id)
        ->and($log->nilai_baru['sesudah'][0]['bahan'][0]['obat_id'])->toBe($obatBaru->id);
});

test('buatResep ditolak bila pemeriksaan sudah dikunci', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $pemeriksaan->update(['dikunci' => true]);

    expect(fn () => app(ResepService::class)->buatResep($pemeriksaan, $user))
        ->toThrow(InvalidArgumentException::class, 'Pemeriksaan sudah dikunci karena tagihan lunas. Resep tidak dapat dibuat.')
        ->and(Resep::count())->toBe(0);
});

test('buatResep ditolak bila tagihan farmasi sudah dibayar sebagian', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    Shift::create([
        'pengguna_id' => $user->id,
        'status' => 'terbuka',
        'dibuka_pada' => now(),
    ]);
    $metode = MetodeBayar::create(['nama' => 'Tunai', 'aktif' => true]);
    $tagihan = Tagihan::create([
        'kunjungan_id' => $pemeriksaan->kunjungan_id,
        'no_tagihan' => 'TG-UJI-001',
        'jenis' => 'farmasi',
        'subtotal' => '100000',
        'diskon' => '0',
        'total' => '100000',
        'status' => 'belum_bayar',
    ]);

    app(PembayaranService::class)->bayar($tagihan, $metode, '40000', $user);

    expect(fn () => app(ResepService::class)->buatResep($pemeriksaan, $user))
        ->toThrow(InvalidArgumentException::class, 'Tagihan farmasi sudah dibayar sebagian. Resep tidak dapat dibuat sebelum pembayaran diselesaikan.')
        ->and(Resep::count())->toBe(0);
});

test('ubah dan batal resep ditolak dari diracik dan diserahkan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForResep();
    $obat = buatObatUji();

    foreach (['diracik', 'diserahkan'] as $status) {
        $resep = app(ResepService::class)->buatDenganItem($pemeriksaan, [payloadItemResepUji($obat)], $user);
        $resep->update(['status' => $status]);

        expect(fn () => app(ResepService::class)->perbaruiDenganItem($resep, [payloadItemResepUji($obat, 3)], $user))
            ->toThrow(InvalidArgumentException::class, "Resep berstatus {$status} tidak dapat diubah.")
            ->and(fn () => app(ResepService::class)->batalkan($resep, $user, 'Salah dosis'))
            ->toThrow(InvalidArgumentException::class, "Resep berstatus {$status} tidak dapat dibatalkan.")
            ->and($resep->fresh()->status)->toBe($status);
    }
});
