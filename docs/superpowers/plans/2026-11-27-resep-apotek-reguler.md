# Validasi & Penyerahan Resep Apotek Reguler — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apoteker dapat memvalidasi ketersediaan stok resep dan menyerahkan obat reguler, dengan harga jual dihitung dari HNA batch + PPN + margin obat, snapshot per batch, tagihan farmasi, sinkron status kunjungan, dan event `ResepDiserahkan`.

**Architecture:** Logika di `App\Services\Apotek\ResepApotekService` (validasi, penyerahan, harga, tagihan, sinkron status). Controller `Apotek\ResepApotekController` hanya memuat data dan memanggil service. UI Blade mengikuti pola halaman `apotek/stok` (AdminLTE 4, filter status, tabel, badge). Semua perubahan stok lewat `StokService::kurangi`, semua baris tagihan lewat `TagihanService`.

**Tech Stack:** Laravel 13, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.4; `docs/business-rules.md` §6, §8.2, §8.5, §9.2; `docs/decisions.md` D14, D36, D47; `docs/database.md` (`apt_pengeluaran_resep`, `erm_resep_item`).

## Global Constraints

- Tanpa package baru, tanpa perubahan skema. `apt_pengeluaran_resep.harga_jual_satuan` dan `erm_resep_item.harga_satuan` sudah ada.
- Bahasa UI dan pesan validasi: Indonesia. Tanpa em dash di teks yang ditulis.
- Uang memakai bcmath; pembulatan half-up 2 desimal. Jangan memakai float untuk menjumlahkan uang, kecuali pembulatan akhir.
- Semua perubahan stok lewat `StokService`; semua baris tagihan lewat `TagihanService`.
- Penyerahan satu resep = satu `DB::transaction`. Satu item gagal berarti tidak ada stok terpotong dan tidak ada baris tagihan.
- Margin obat kosong menolak penyerahan, bukan dianggap 0%.
- Subtotal item = Σ(jumlah batch × harga jual batch). `erm_resep_item.harga_satuan` hanya untuk tampilan, tidak dipakai menghitung ulang tagihan.
- Event domain `afterCommit`; tidak boleh terpancar saat rollback.
- Tes memakai `vendor/bin/pest` (bukan `php artisan test`).
- Format akhir: `vendor/bin/pint --dirty --format agent`.

## Review Focus

1. Satu item gagal di tengah penyerahan: stok item sebelumnya harus ikut rollback, tidak ada `apt_pengeluaran_resep`, tagihan tidak berubah, status resep tetap `divalidasi`, event tidak terpancar.
2. Lintas batch dengan pembulatan: tagihan memakai subtotal Σ batch, bukan `harga_satuan` item × jumlah.
3. `mtr_obat.margin_persen` NULL: seluruh penyerahan ditolak sebelum satu batch pun terpotong.
4. Embalase dan baris `obat` tidak boleh dobel saat aksi diulang; status resep harus menjadi penjaga idempotensi.
5. Sinkron kunjungan hanya setelah semua resep kunjungan berstatus `diserahkan` atau `batal`, bukan setelah resep pertama.

## Assumptions (dikonfirmasi saat "lanjut")

- 5.4 hanya memproses resep yang seluruh itemnya `reguler`. Resep yang memuat item `racikan` ditolak saat validasi dan penyerahan dengan pesan yang menunjuk tahap 5.5. UI tetap menampilkan resep tersebut, tombol aksi dinonaktifkan.
- Satu baris tagihan `obat` per item resep: `komponen=obat`, `referensi_tipe=erm_resep_item`, `referensi_id=item id`, `jumlah=1`, `harga_satuan=subtotal item`.
- Satu baris tagihan `embalase` per item reguler: `komponen=embalase`, `referensi_tipe=erm_resep_item`, `referensi_id=item id`, `jumlah=1`, `harga_satuan=sys_pengaturan.embalase` (tetap dibuat walau nilainya 0).
- Harga jual batch = HNA batch × (1 + ppn_persen/100) × (1 + margin_persen/100), dibulatkan half-up 2 desimal. `ppn_persen` NULL berarti HNA sudah termasuk PPN.
- Subtotal item = jumlah dari (jumlah batch × harga jual batch) pada skala 6, lalu dibulatkan half-up 2 desimal.
- `erm_resep_item.harga_satuan` = subtotal item ÷ jumlah item, dibulatkan half-up 2 desimal.
- Event `ResepDiserahkan` membawa `Resep $resep` dan `array<int, PengeluaranResep> $pengeluaran`.
- Sinkron kunjungan dijalankan di dalam transaksi penyerahan setelah status resep menjadi `diserahkan`.
- Tidak ada listener SATUSEHAT di 5.4; event adalah titik integrasi Fase 7. KFA tidak dipakai.
- `apotek.resep` sudah ada di `config/menu.php` dan apoteker sudah punya `LU`; tidak ada perubahan menu/seeder.

---

### Task 1: Validasi resep dan ketersediaan stok

**Files:**
- Create: `app/Services/Apotek/ResepApotekService.php`
- Test: `tests/Feature/ResepApotekServiceTest.php` (create)

**Interfaces:**
- Produces:
  - `App\Services\Apotek\ResepApotekService::stokPerItem(Resep $resep): array<int, string>` dengan kunci `obat_id` dan nilai total stok batch belum kedaluwarsa (2 desimal).
  - `App\Services\Apotek\ResepApotekService::validasi(Resep $resep, User $oleh): Resep`.
  - Exception domain yang sudah ada: `StokTidakCukupException`, `InvalidArgumentException`.

- [ ] **Step 1: Tulis tes gagal `tests/Feature/ResepApotekServiceTest.php`**

Helper unik (jangan bentrok dengan helper di `ResepServiceTest.php`/`ResepUiTest.php`):

```php
<?php

use App\Models\Apotek\Penerimaan;
use App\Models\Apotek\PenerimaanDetail;
use App\Models\Apotek\StokBatch;
use App\Models\Erm\Pemeriksaan;
use App\Models\Erm\Resep;
use App\Models\Erm\ResepItem;
use App\Models\Master\Dokter;
use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Registrasi\Kunjungan;
use App\Models\User;
use App\Services\Apotek\ResepApotekService;
use App\Services\Apotek\StokService;
use App\Services\Erm\PemeriksaanService;
use App\Services\Erm\ResepService;
use App\Services\Registrasi\AntreanService;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

beforeEach(function () {
    $this->withoutVite();
});

function setupResepApotekService(): array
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

    return [$pemeriksaan, $user];
}

function buatObatApotek(?string $margin = '20.00'): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => $margin,
        'aktif' => true,
    ]);
}

function buatBatchApotek(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::create(['nama' => 'Supplier Uji', 'aktif' => true]);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'ppn_persen' => $ppn,
        'total' => '0',
    ]);
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => $hna,
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function buatResepReguler(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'reguler'], $oleh);
    }

    return $resep->fresh(['resepItem.obat']);
}
```

Tes Task 1:

```php
test('stokPerItem hanya menjumlahkan batch belum kedaluwarsa', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000', null, today()->subDay()->toDateString());
    buatBatchApotek($obat, '7', '10000', null, today()->addMonth()->toDateString());

    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);

    $stok = app(ResepApotekService::class)->stokPerItem($resep);

    expect($stok[$obat->id])->toBe('7.00');
});

test('validasi mengubah status dan mencatat apoteker', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    $hasil = app(ResepApotekService::class)->validasi($resep, $user);

    expect($hasil->status)->toBe('divalidasi')
        ->and($hasil->apoteker_id)->toBe($user->id)
        ->and($hasil->divalidasi_pada)->not->toBeNull()
        ->and(StokBatch::first()->jumlah_sisa)->toBe('10.00');
});

test('validasi menolak stok kurang tanpa mengubah status', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(App\Services\Apotek\Exceptions\StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('validasi menolak resep racikan dan resep tanpa item', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');

    $kosong = buatResepReguler($pemeriksaan, $user, []);
    expect(fn () => app(ResepApotekService::class)->validasi($kosong, $user))
        ->toThrow(InvalidArgumentException::class, 'Resep tidak memiliki item.');

    $racikan = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($racikan, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    expect(fn () => app(ResepApotekService::class)->validasi($racikan, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('validasi menolak status selain diterbitkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 1],
    ]);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(InvalidArgumentException::class);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --compact`
Expected: FAIL karena class `ResepApotekService` belum ada.

- [ ] **Step 3: Implementasi `app/Services/Apotek/ResepApotekService.php`**

```php
namespace App\Services\Apotek;

class ResepApotekService
{
    /**
     * @return array<int, string> obat_id => total stok batch belum kedaluwarsa
     */
    public function stokPerItem(Resep $resep): array

    public function validasi(Resep $resep, User $oleh): Resep

    private function pastikanStatus(Resep $resep, string $status): void

    private function pastikanHanyaReguler(Resep $resep): void

    private function pastikanAdaItem(Resep $resep): void
}
```

Perilaku:
- `stokPerItem`: satu query `StokBatch` dengan `whereIn('obat_id', $resep->resepItem->pluck('obat_id')->filter()->unique())`, `jumlah_sisa > 0`, `tanggal_kedaluwarsa >= today()`, `groupBy('obat_id')`, `SUM(jumlah_sisa)`; nilai dikembalikan `bcadd((string) $total, '0', 2)`.
- `validasi`: `DB::transaction`, lock `Resep` dengan `lockForUpdate`, lalu `pastikanStatus($terkunci, 'diterbitkan')`, `pastikanHanyaReguler`, `pastikanAdaItem`, cek `stokPerItem` per item dengan `bccomp($tersedia, (string) $item->jumlah, 2) < 0` lalu lempar `StokTidakCukupException("Stok {$item->obat->nama} tidak mencukupi: diminta {$item->jumlah}, tersedia {$tersedia}.")`. Setelah lolos: update `status=divalidasi`, `apoteker_id=$oleh->id`, `divalidasi_pada=now()`, `LogAktivitas::catat($oleh, 'validasi_resep', 'erm_resep', $terkunci->id)`, return `$terkunci->refresh()`.
- `pastikanStatus`: `InvalidArgumentException("Resep berstatus {$resep->status} tidak dapat diproses.")`.
- `pastikanHanyaReguler`: `loadMissing('resepItem')`; jika ada item `jenis !== 'reguler'`, lempar `InvalidArgumentException('Resep ini memuat item racikan. Validasi dan penyerahan racikan tersedia pada tahap berikutnya.')`.
- `pastikanAdaItem`: `loadMissing('resepItem')`; jika kosong, lempar `InvalidArgumentException('Resep tidak memiliki item.')`.

- [ ] **Step 4: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Apotek/ResepApotekService.php tests/Feature/ResepApotekServiceTest.php
git commit -m "feat: validasi resep apotek reguler (fase 5.4)"
```

---

### Task 2: Penyerahan resep, harga batch, tagihan, status kunjungan, event

**Files:**
- Create: `app/Events/ResepDiserahkan.php`
- Modify: `app/Services/Apotek/ResepApotekService.php`
- Test: `tests/Feature/ResepApotekServiceTest.php` (tambah tes)

**Interfaces:**
- Consumes: `StokService::kurangi(Obat $obat, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null, ?StokBatch $batchTertentu = null): array<int, string>`; `TagihanService::susunFarmasi(Kunjungan $kunjungan): Tagihan`; `TagihanService::tambahDetail(Tagihan $tagihan, array $data): TagihanDetail`; `StatusKunjunganService::sinkron(Kunjungan $kunjungan, User $oleh): Kunjungan`.
- Produces:
  - `App\Events\ResepDiserahkan::__construct(public Resep $resep, public array $pengeluaran)`.
  - `ResepApotekService::serahkan(Resep $resep, User $oleh): array<int, PengeluaranResep>`.
  - `ResepApotekService::__construct(private StokService $stok, private TagihanService $tagihan, private StatusKunjunganService $statusKunjungan)`.

- [ ] **Step 1: Tulis tes gagal**

Tambahkan import `App\Events\ResepDiserahkan`, `App\Models\Apotek\PengeluaranResep`, `App\Models\Billing\Tagihan`, `App\Models\Sys\Pengaturan`, `Illuminate\Support\Facades\Event`. Helper tambahan:

```php
function buatResepSiapSerah(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = buatResepReguler($pemeriksaan, $oleh, $items);
    app(ResepApotekService::class)->validasi($resep, $oleh);

    return $resep->fresh(['resepItem.obat']);
}

function tagihanFarmasi(Resep $resep): Tagihan
{
    return Tagihan::where('kunjungan_id', $resep->pemeriksaan->kunjungan_id)
        ->where('jenis', 'farmasi')
        ->firstOrFail();
}
```

Tes:

```php
test('penyerahan memotong stok, mencatat batch, dan memakai HNA + PPN + margin', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    $batch = buatBatchApotek($obat, '10', '10000', '10');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    $pengeluaran = app(ResepApotekService::class)->serahkan($resep, $user);

    expect($pengeluaran)->toHaveCount(1)
        ->and($pengeluaran[0]->stok_batch_id)->toBe($batch->id)
        ->and((float) $pengeluaran[0]->jumlah)->toBe(10.0)
        ->and((float) $pengeluaran[0]->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(0.0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(13200.0)
        ->and($resep->fresh()->status)->toBe('diserahkan')
        ->and($resep->fresh()->diserahkan_pada)->not->toBeNull();

    $detail = tagihanFarmasi($resep)->tagihanDetail;
    $obatLine = $detail->firstWhere('komponen', 'obat');
    $embalaseLine = $detail->firstWhere('komponen', 'embalase');

    expect((float) $obatLine->jumlah)->toBe(1.0)
        ->and((float) $obatLine->harga_satuan)->toBe(132000.0)
        ->and((float) $obatLine->subtotal)->toBe(132000.0)
        ->and((float) $embalaseLine->harga_satuan)->toBe(500.0);
});

test('stok kurang pada item kedua membatalkan seluruh penyerahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obatA = buatObatApotek();
    $obatB = buatObatApotek();
    $batchA = buatBatchApotek($obatA, '10', '10000');
    buatBatchApotek($obatB, '5', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 10],
        ['obat_id' => $obatB->id, 'jumlah' => 10],
    ]);
    Event::fake([ResepDiserahkan::class]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(App\Services\Apotek\Exceptions\StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(Tagihan::count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');

    Event::assertNotDispatched(ResepDiserahkan::class);
});

test('margin obat kosong menolak penyerahan sebelum stok terpotong', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek(null);
    $batch = buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(Tagihan::count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('penyerahan menolak resep yang belum divalidasi', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepReguler($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan')
        ->and(PengeluaranResep::count())->toBe(0);
});

test('penyerahan kedua ditolak dan tidak menggandakan baris tagihan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '20', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    app(ResepApotekService::class)->serahkan($resep, $user);
    $jumlahBaris = tagihanFarmasi($resep)->tagihanDetail()->count();

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(tagihanFarmasi($resep)->tagihanDetail()->count())->toBe($jumlahBaris)
        ->and(PengeluaranResep::count())->toBe(1);
});

test('lintas batch beda harga memakai subtotal Σ batch, bukan harga_satuan × jumlah', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    $batchA = buatBatchApotek($obat, '3', '10000', null, today()->addMonth()->toDateString());
    $batchB = buatBatchApotek($obat, '5', '11111.11', null, today()->addMonths(2)->toDateString());
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 8],
    ]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    $baris = PengeluaranResep::orderBy('id')->get();
    expect($baris)->toHaveCount(2)
        ->and($baris[0]->stok_batch_id)->toBe($batchA->id)
        ->and((float) $baris[0]->harga_jual_satuan)->toBe(12000.0)
        ->and($baris[1]->stok_batch_id)->toBe($batchB->id)
        ->and((float) $baris[1]->harga_jual_satuan)->toBe(13333.33);

    $item = $resep->fresh()->resepItem->first();
    expect((float) $item->harga_satuan)->toBe(12833.33);

    $obatLine = tagihanFarmasi($resep)->tagihanDetail->firstWhere('komponen', 'obat');
    expect((float) $obatLine->subtotal)->toBe(102666.65)
        ->and((float) $obatLine->harga_satuan)->toBe(102666.65)
        ->and((float) $obatLine->jumlah)->toBe(1.0);
});

test('embalase dibuat per item reguler dan tidak dibuat untuk racikan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obatA = buatObatApotek();
    $obatB = buatObatApotek();
    buatBatchApotek($obatA, '10', '10000');
    buatBatchApotek($obatB, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 1],
        ['obat_id' => $obatB->id, 'jumlah' => 1],
    ]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    expect(tagihanFarmasi($resep)->tagihanDetail->where('komponen', 'embalase'))->toHaveCount(2);

    $racikan = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($racikan, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 1, 'satuan_id' => $obatA->satuan_id]],
    ], $user);
    $racikan->update(['status' => 'divalidasi']);

    expect(fn () => app(ResepApotekService::class)->serahkan($racikan, $user))
        ->toThrow(InvalidArgumentException::class);
    expect(tagihanFarmasi($resep)->tagihanDetail->where('komponen', 'embalase'))->toHaveCount(2);
});

test('event ResepDiserahkan terpancar sekali dengan baris batch', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    Event::fake([ResepDiserahkan::class]);

    app(ResepApotekService::class)->serahkan($resep, $user);

    Event::assertDispatchedTimes(ResepDiserahkan::class, 1);
    Event::assertDispatched(ResepDiserahkan::class, function (ResepDiserahkan $event) use ($resep) {
        return $event->resep->id === $resep->id
            && count($event->pengeluaran) === 1
            && $event->pengeluaran[0] instanceof PengeluaranResep;
    });
});

test('perubahan margin tidak mengubah snapshot resep lama', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek('20.00');
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    app(ResepApotekService::class)->serahkan($resep, $user);

    $obat->update(['margin_persen' => '50.00']);

    expect((float) PengeluaranResep::first()->harga_jual_satuan)->toBe(12000.0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(12000.0);
});

test('kunjungan disinkronkan hanya setelah semua resep diserahkan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '20', '10000');
    $resepA = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $resepB = buatResepSiapSerah($pemeriksaan, $user, [
        ['obat_id' => $obat->id, 'jumlah' => 10],
    ]);
    $kunjungan = $pemeriksaan->kunjungan;

    app(ResepApotekService::class)->serahkan($resepA, $user);
    expect($kunjungan->fresh()->status)->toBe('diperiksa');

    app(ResepApotekService::class)->serahkan($resepB, $user);
    expect($kunjungan->fresh()->status)->toBe('farmasi');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --compact`
Expected: FAIL karena `ResepDiserahkan` dan `serahkan()` belum ada.

- [ ] **Step 3: Implementasi event dan `serahkan()`**

`app/Events/ResepDiserahkan.php`:

```php
namespace App\Events;

class ResepDiserahkan implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    /** @param array<int, PengeluaranResep> $pengeluaran */
    public function __construct(public Resep $resep, public array $pengeluaran) {}
}
```

Tambahkan constructor dan method di `ResepApotekService`:

```php
public function __construct(
    private StokService $stok,
    private TagihanService $tagihan,
    private StatusKunjunganService $statusKunjungan,
) {}

/** @return array<int, PengeluaranResep> */
public function serahkan(Resep $resep, User $oleh): array

private function hargaJual(StokBatch $batch, Obat $obat): string

private function bagi(string $subtotal, string $jumlah): string

private function semuaResepDiserahkan(Kunjungan $kunjungan): bool
```

Perilaku `serahkan`:
1. `DB::transaction`; lock `Resep`; `pastikanStatus($terkunci, 'divalidasi')`, `pastikanHanyaReguler`, `pastikanAdaItem`.
2. Ambil item dengan `$terkunci->resepItem()->with('obat')->get()`. Pass pertama: jika `$item->obat === null` lempar `InvalidArgumentException('Obat pada resep tidak ditemukan.')`; jika `$item->obat->margin_persen === null` lempar `InvalidArgumentException("Margin obat {$item->obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum menyerahkan resep.")`. Tidak ada stok yang dipotong di pass ini.
3. `$kunjungan = $terkunci->pemeriksaan->kunjungan`; `$tagihan = $this->tagihan->susunFarmasi($kunjungan)`; `$embalase = (string) (Pengaturan::where('kunci', 'embalase')->value('nilai') ?? '0')`.
4. Per item: `$dipakai = $this->stok->kurangi($obat, (string) $item->jumlah, 'resep', $item, $oleh)`. Ambil batch dengan `StokBatch::with('penerimaanDetail.penerimaan')->whereIn('id', array_keys($dipakai))->get()->keyBy('id')`. Untuk setiap batch: `$harga = $this->hargaJual($batch, $obat)`; `PengeluaranResep::create([... 'jumlah' => $jumlahBatch, 'harga_jual_satuan' => $harga])`; `$subtotal = bcadd($subtotal, bcmul($jumlahBatch, $harga, 6), 6)`. Setelah loop batch: `$subtotal = number_format(round((float) $subtotal, 2), 2, '.', '')`; `$item->update(['harga_satuan' => $this->bagi($subtotal, (string) $item->jumlah)])`.
5. `$this->tagihan->tambahDetail($tagihan, ['komponen' => 'obat', 'referensi_tipe' => 'erm_resep_item', 'referensi_id' => $item->id, 'deskripsi' => $obat->nama, 'jumlah' => '1', 'harga_satuan' => $subtotal])`; lalu baris `embalase` dengan `'deskripsi' => 'Embalase'` dan `'harga_satuan' => $embalase`.
6. Update resep: `status=diserahkan`, `apoteker_id=$terkunci->apoteker_id ?? $oleh->id`, `diserahkan_pada=now()`; `LogAktivitas::catat($oleh, 'serahkan_resep', 'erm_resep', $terkunci->id)`.
7. `ResepDiserahkan::dispatch($terkunci->refresh(), $pengeluaran)`.
8. Jika `semuaResepDiserahkan($kunjungan)` maka `$this->statusKunjungan->sinkron($kunjungan, $oleh)`.
9. Return `$pengeluaran`.

`hargaJual`: `$ppn = $batch->penerimaanDetail?->penerimaan?->ppn_persen;` `$faktorPpn = $ppn === null ? '1' : bcadd('1', bcdiv((string) $ppn, '100', 6), 6);` `$faktorMargin = bcadd('1', bcdiv((string) $obat->margin_persen, '100', 6), 6);` `$harga = bcmul(bcmul((string) $batch->harga_beli, $faktorPpn, 6), $faktorMargin, 6);` return `number_format(round((float) $harga, 2), 2, '.', '')`.

`bagi`: jika `bccomp($jumlah, '0', 2) <= 0` return `'0.00'`; selain itu `number_format(round((float) bcdiv($subtotal, $jumlah, 6), 2), 2, '.', '')`.

`semuaResepDiserahkan`: `! Resep::whereHas('pemeriksaan', fn ($q) => $q->where('kunjungan_id', $kunjungan->id))->whereNotIn('status', ['diserahkan', 'batal'])->exists()`.

- [ ] **Step 4: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --compact`
Expected: PASS (semua tes Task 1 + Task 2).

- [ ] **Step 5: Commit**

```bash
git add app/Events/ResepDiserahkan.php app/Services/Apotek/ResepApotekService.php tests/Feature/ResepApotekServiceTest.php
git commit -m "feat: penyerahan resep apotek reguler (fase 5.4)"
```

---

### Task 3: Route, controller, dan UI Validasi & Racik Resep

**Files:**
- Create: `app/Http/Controllers/Apotek/ResepApotekController.php`
- Modify: `routes/apotek.php`
- Create: `resources/views/apotek/resep/index.blade.php`
- Create: `resources/views/apotek/resep/show.blade.php`
- Test: `tests/Feature/ResepApotekUiTest.php` (create)

**Interfaces:**
- Consumes: `ResepApotekService::stokPerItem`, `validasi`, `serahkan`.
- Produces:
  - Route `GET apotek/resep` name `apotek-resep.index`.
  - Route `GET apotek/resep/{resep}` name `apotek-resep.show`.
  - Route `POST apotek/resep/{resep}/validasi` name `apotek-resep.validasi`.
  - Route `POST apotek/resep/{resep}/serahkan` name `apotek-resep.serahkan`.
  - `ResepApotekController::index(Request $request): View`, `show(Resep $resep, ResepApotekService $layanan): View`, `validasi(Resep $resep, Request $request, ResepApotekService $layanan): RedirectResponse`, `serahkan(...): RedirectResponse`.

- [ ] **Step 1: Tulis tes gagal `tests/Feature/ResepApotekUiTest.php`**

Helper unik `setupResepApotekUi(): array` (salin pola `setupPemeriksaanUntukResepUi` di `ResepUiTest.php`, tetapi kembalikan `[$pemeriksaan, $apoteker, $dokterUser]`; `$apoteker = penggunaDenganIzin(['dasbor', 'apotek.resep'])`; `$dokterUser = User::factory()->create()`). Helper `buatObatApotekUi()` dan `buatBatchApotekUi()` sama seperti Task 1 dengan nama berbeda. Helper `buatResepApotekUi(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep`.

Tes:

```php
test('index menampilkan resep menunggu dan menyembunyikan yang sudah diserahkan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    $menunggu = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $selesai = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $selesai->update(['status' => 'diserahkan']);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.index'))
        ->assertOk()
        ->assertSee($menunggu->no_resep)
        ->assertDontSee($selesai->no_resep);
});

test('show menampilkan tombol validasi dan status stok', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '5', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertSee('Validasi Resep')
        ->assertSee('Kurang');
});

test('validasi lewat HTTP mengubah status', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('divalidasi')
        ->and($resep->fresh()->apoteker_id)->toBe($apoteker->id);
});

test('serahkan lewat HTTP membuat tagihan dan mengubah status', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);
    app(ResepApotekService::class)->validasi($resep, $apoteker);

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.serahkan', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and(Tagihan::where('kunjungan_id', $pemeriksaan->kunjungan_id)->where('jenis', 'farmasi')->exists())->toBeTrue();
});

test('pengguna hanya lihat tidak bisa memvalidasi', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);
    $hanyaLihat = penggunaHanyaLihat('apotek.resep');

    $this->actingAs($hanyaLihat)->get(route('apotek-resep.show', $resep))->assertOk();
    $this->actingAs($hanyaLihat)->post(route('apotek-resep.validasi', $resep))->assertForbidden();
});

test('validasi stok kurang menampilkan pesan kesalahan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '5', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 10]]);

    $this->actingAs($apoteker)
        ->from(route('apotek-resep.show', $resep))
        ->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHasErrors('resep');

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('resep racikan menampilkan peringatan dan tidak bisa diserahkan', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $dokterUser);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ], $dokterUser);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertSee('racikan')
        ->assertDontSee('Validasi Resep');

    $this->actingAs($apoteker)
        ->from(route('apotek-resep.show', $resep))
        ->post(route('apotek-resep.validasi', $resep))
        ->assertSessionHasErrors('resep');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepApotekUiTest.php --compact`
Expected: FAIL karena route/controller/view belum ada.

- [ ] **Step 3: Implementasi route dan controller**

`routes/apotek.php`: tambahkan import `ResepApotekController` dan route di dalam group `auth`:

```php
Route::get('resep', [ResepApotekController::class, 'index'])->name('apotek-resep.index');
Route::get('resep/{resep}', [ResepApotekController::class, 'show'])->name('apotek-resep.show');
Route::post('resep/{resep}/validasi', [ResepApotekController::class, 'validasi'])->name('apotek-resep.validasi');
Route::post('resep/{resep}/serahkan', [ResepApotekController::class, 'serahkan'])->name('apotek-resep.serahkan');
```

Controller mengimplementasikan `HasMiddleware`:

```php
new Middleware('izin:apotek.resep,lihat', only: ['index', 'show']),
new Middleware('izin:apotek.resep,ubah', only: ['validasi', 'serahkan']),
```

`index`: `$status = (string) $request->query('status', 'menunggu')`, `$cari = trim((string) $request->query('cari', ''))`. Query `Resep::with(['pemeriksaan.kunjungan.pasien', 'dokter', 'resepItem'])->orderByDesc('id')`; `menunggu` → `whereIn('status', ['diterbitkan', 'divalidasi'])`; status valid lain → `where('status', $status)`; `cari` → `where('no_resep', 'like', ...)` atau `orWhereHas('pemeriksaan.kunjungan.pasien', fn ($q) => $q->where('nama_lengkap', 'like', ...))`; `paginate(25)->withQueryString()`.

`show`: `$resep->load(['pemeriksaan.kunjungan.pasien', 'dokter', 'apoteker', 'resepItem.obat', 'resepItem.resepRacikanBahan.obat', 'resepItem.pengeluaranResep.stokBatch'])`; kirim `$ketersediaan = $layanan->stokPerItem($resep)`.

`validasi`: `try { $layanan->validasi($resep, $request->user()); } catch (InvalidArgumentException|StokTidakCukupException $e) { return back()->withErrors(['resep' => $e->getMessage()]); }` lalu redirect ke `apotek-resep.show` dengan `sukses` = `'Resep divalidasi. Stok tersedia untuk seluruh item.'`.

`serahkan`: sama, tangkap juga `DataTerkunciException`; pesan sukses `'Obat berhasil diserahkan.'`.

- [ ] **Step 4: Implementasi view**

`resources/views/apotek/resep/index.blade.php`: extends `layouts.app`, judul `Validasi & Racik Resep`; tampilkan `session('sukses')`; form filter `cari` + `status` (Menunggu default, Diterbitkan, Divalidasi, Diserahkan, Batal, Semua); tabel kolom No, No. Resep (`<code>`), Tanggal (`created_at->format('d-m-Y H:i')`), Pasien, Dokter, Item (count), Status, Aksi (`Detail`). Badge status: `diterbitkan` = warning "Menunggu validasi"; `divalidasi` = info "Siap diserahkan"; `diracik` = info "Diracik"; `diserahkan` = success "Diserahkan"; `batal` = secondary "Batal". Empty state: "Tidak ada resep yang menunggu diproses." Pagination di card footer.

`resources/views/apotek/resep/show.blade.php`: extends `layouts.app`, judul `Detail Resep`; tampilkan `session('sukses')` dan `$errors->any()` (alert danger, daftar pesan). Kartu header: No. Resep, badge status, Pasien, Dokter, Apoteker (jika ada), tanggal validasi/serah. Jika ada item `racikan`: alert warning "Resep ini memuat item racikan. Validasi dan penyerahan racikan tersedia pada tahap berikutnya." Tombol aksi hanya jika tidak ada racikan dan status `diterbitkan` (form POST `apotek-resep.validasi`, tombol `Validasi Resep`, btn-primary) atau `divalidasi` (form POST `apotek-resep.serahkan`, tombol `Serahkan Obat`, btn-success). Tabel item: Jenis (Reguler/Racikan), Obat/Racikan + kode, Jumlah, Aturan Pakai, Stok (hanya untuk status `diterbitkan`/`divalidasi` dan item reguler: angka + badge `Cukup`/`Kurang` dari `bccomp($ketersediaan[$item->obat_id] ?? '0', (string) $item->jumlah, 2)`), Harga Satuan (tampil `Rp ...` jika > 0, selain itu `-`). Di bawah tiap item yang punya `pengeluaranResep`, tampilkan baris kecil "Batch terpakai" berisi nomor bets, tanggal kedaluwarsa, jumlah, dan harga jual satuan.

- [ ] **Step 5: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepApotekUiTest.php tests/Feature/ResepApotekServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 6: Format dan commit**

```bash
vendor/bin/pint --dirty --format agent
git add app/Http/Controllers/Apotek/ResepApotekController.php routes/apotek.php resources/views/apotek/resep tests/Feature/ResepApotekUiTest.php
git commit -m "feat: ui validasi dan penyerahan resep (fase 5.4)"
```

---

## Verification

- [ ] `vendor/bin/pest tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php --compact` lulus.
- [ ] `vendor/bin/pint --dirty --format agent` tidak mengubah file.
- [ ] Cek manual di browser (setelah `npm run dev`/`npm run build`): buka menu Apotek & Farmasi > Validasi & Racik Resep, validasi resep dengan stok cukup, serahkan, lihat baris batch dan harga di halaman detail, lalu cek tagihan farmasi berisi baris `obat` dan `embalase`.
- [ ] Minta pengguna menjalankan seluruh suite dengan `vendor/bin/pest` setelah tes fitur lulus.
