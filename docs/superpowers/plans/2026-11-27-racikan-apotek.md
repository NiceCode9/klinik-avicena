# Racikan Apotek: Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apoteker dapat mengonfirmasi "selesai diracik" untuk seluruh bahan racikan dalam satu transaksi atomik, dengan harga jual per batch dan jasa racik flat disnapshot saat itu, lalu menyerahkan obat racikan tanpa embalase.

**Architecture:** `RacikanService` membungkus satu `DB::transaction`: pre-check margin seluruh bahan, panggil `StokService::kurangi` per bahan dengan jenis mutasi `racikan`, catat `apt_pengeluaran_resep` per batch, hitung subtotal dari batch, snapshot `erm_resep_item.harga_satuan` dan `biaya_jasa_racik`, lalu status resep menjadi `diracik`. `ResepApotekService` diperluas: `validasi` menerima reguler dan racikan dengan stok agregat; `serahkan` memotong item reguler, menagih racikan dari snapshot batch + jasa racik flat, dan tidak memberi embalase racikan. Rumus harga batch dipusatkan di `HargaJualService`.

**Tech Stack:** Laravel 13, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.5; `docs/business-rules.md` §6, §8.5, §9.2, §10 no.4; `docs/decisions.md` D36, D47; `docs/database.md` (`erm_resep_item`, `erm_resep_racikan_bahan`, `apt_pengeluaran_resep`).

## Global Constraints

- Tanpa package baru, tanpa migration atau perubahan skema. Kolom `apt_pengeluaran_resep.harga_jual_satuan`, `erm_resep_item.harga_satuan`, dan `erm_resep_item.biaya_jasa_racik` sudah ada.
- Bahasa UI dan pesan error: Indonesia. Tanpa em dash di teks yang ditulis.
- Uang memakai bcmath; pembulatan akhir 2 desimal. Float hanya untuk pembulatan akhir, seperti pola 5.4.
- Semua perubahan stok lewat `StokService`; jangan pernah `update jumlah_sisa` langsung.
- Seluruh bahan satu resep diproses dalam satu transaksi: satu bahan kurang, tidak ada bahan yang terpotong.
- `erm_resep_racikan_bahan.jumlah_bahan` adalah total untuk seluruh bungkus. Jangan dikalikan `erm_resep_item.jumlah`.
- Jasa racik flat per item racikan, tidak dikalikan jumlah bungkus atau kapsul.
- Item racikan tidak dikenai embalase. Item reguler tetap dikenai embalase.
- Status resep: `diterbitkan → divalidasi → diracik → diserahkan | batal`. `diracik` hanya jika resep punya item racikan. `serahkan` hanya dari `divalidasi` (tanpa racikan) atau `diracik` (dengan racikan).
- Jangan memancarkan event baru di `diracik` dan jangan menyinkronkan status kunjungan di `diracik`.
- `StokService::kurangi` mengkuantisasi jumlah ke 2 desimal. Tes memakai jumlah 2 desimal; jangan mengubah `StokService` di 5.5.
- Tes dijalankan dengan `php vendor/bin/pest`, bukan `php artisan test`.
- Pint dijalankan hanya pada file yang diubah, sesuai keputusan sesi 5.4.

## Review Focus

1. Dua item racikan, bahan item kedua kurang: stok item pertama harus ikut rollback, bukan hanya item kedua.
2. Obat yang sama dipakai di item reguler dan sebagai bahan racikan: validasi harus menjumlahkan kebutuhan keduanya, bukan memeriksa terpisah.
3. `serahkan` gagal pada item reguler setelah racikan selesai diracik: stok racikan tetap terpotong, tidak ada baris tagihan parsial, dan retry tidak menggandakan pengeluaran.
4. `biaya_jasa_racik` kosong atau 0: snapshot 0 dan baris tagihan 0, bukan error atau null.
5. Racikan tanpa bahan pada data lama: validasi dan peracikan ditolak sebelum stok berubah.

Setiap butir mendapat tes di task yang memiliki kode terkait.

## Assumptions (dikonfirmasi)

- Cakupan 5.5 lengkap sampai UI: service, validasi, penyerahan, controller, route, dan tombol.
- Method per resep: `selesaiDiracik(Resep $resep, User $oleh): Resep`.
- Resep campuran reguler + racikan didukung.
- Rumus harga batch dipusatkan di `App\Services\Apotek\HargaJualService`.
- `jumlah_bahan` adalah total seluruh bungkus.
- Baris tagihan `obat` dan `jasa_racik` racikan dibuat saat `serahkan`, bukan saat `diracik`. `diracik` hanya memotong stok dan menyimpan snapshot.
- Baris `jasa_racik` tetap dibuat walau nilainya 0, konsisten dengan `uang_kopi` dan `simpanan` di `TagihanService`.
- `serahkan` mengirim seluruh `PengeluaranResep` resep (reguler dan racikan) ke event `ResepDiserahkan`.
- Filter `menunggu` di index apotek ikut menampilkan status `diracik`.
- Tes 5.4 yang menyatakan racikan ditolak diperbarui karena premisnya sudah tidak berlaku. Tidak ada tes yang dihapus tanpa pengganti.

## File Structure

- Create `app/Services/Apotek/HargaJualService.php`: rumus harga jual batch dan pembagian harga tampilan.
- Create `app/Services/Apotek/RacikanService.php`: orkestrasi selesai diracik.
- Modify `app/Services/Apotek/ResepApotekService.php`: validasi campuran, penyerahan racikan, pakai `HargaJualService`.
- Modify `app/Http/Controllers/Apotek/ResepApotekController.php`: aksi `diracik`.
- Modify `routes/apotek.php`: route `apotek-resep.diracik`.
- Modify `resources/views/apotek/resep/show.blade.php`: tombol alur dan hapus peringatan lama.
- Create `tests/Feature/RacikanServiceTest.php`: tes inti racikan dan penyerahan racikan.
- Modify `tests/Feature/ResepApotekServiceTest.php`: tes validasi campuran dan pembaruan tes 5.4.
- Modify `tests/Feature/ResepApotekUiTest.php`: tes UI dan izin.
- Modify `docs/roadmap.md`: status 5.5.

---

### Task 1: HargaJualService dan refactor rumus 5.4

**Files:**
- Create: `app/Services/Apotek/HargaJualService.php`
- Modify: `app/Services/Apotek/ResepApotekService.php`
- Test: `tests/Feature/ResepApotekServiceTest.php` (tes regresi yang sudah ada)

**Interfaces:**
- Produces:
  - `HargaJualService::perBatch(StokBatch $batch, Obat $obat): string`
  - `HargaJualService::bagi(string $subtotal, string $jumlah): string`
- Consumes: `StokBatch` dengan relasi `penerimaanDetail.penerimaan` termuat.

- [ ] **Step 1: Buat `HargaJualService`**

Isi method persis seperti rumus 5.4. Margin null melempar `InvalidArgumentException` dengan pesan yang mengandung `Margin obat`.

```php
public function perBatch(StokBatch $batch, Obat $obat): string
{
    if ($obat->margin_persen === null) {
        throw new InvalidArgumentException("Margin obat {$obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum transaksi.");
    }

    $ppn = $batch->penerimaanDetail?->penerimaan?->ppn_persen;
    $faktorPpn = $ppn === null ? '1' : bcadd('1', bcdiv((string) $ppn, '100', 6), 6);
    $faktorMargin = bcadd('1', bcdiv((string) $obat->margin_persen, '100', 6), 6);
    $harga = bcmul(bcmul((string) $batch->harga_beli, $faktorPpn, 6), $faktorMargin, 6);

    return number_format(round((float) $harga, 2), 2, '.', '');
}

public function bagi(string $subtotal, string $jumlah): string
{
    if (bccomp($jumlah, '0', 2) <= 0) {
        return '0.00';
    }

    return number_format(round((float) bcdiv($subtotal, $jumlah, 6), 2), 2, '.', '');
}
```

- [ ] **Step 2: Pakai service di `ResepApotekService`**

Tambahkan `private HargaJualService $harga` ke constructor. Ganti `$this->hargaJual(...)` dengan `$this->harga->perBatch(...)`, dan `$this->bagi(...)` dengan `$this->harga->bagi(...)`. Hapus method privat `hargaJual` dan `bagi`.

- [ ] **Step 3: Jalankan tes regresi 5.4**

Run: `php vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --compact`
Expected: semua tes lulus, termasuk harga 13.200, 13.333,33, dan 12.833,33.

- [ ] **Step 4: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/HargaJualService.php app/Services/Apotek/ResepApotekService.php`

```bash
git add app/Services/Apotek/HargaJualService.php app/Services/Apotek/ResepApotekService.php
git commit -m "refactor: pusatkan rumus harga jual batch di HargaJualService"
```

---

### Task 2: RacikanService inti

**Files:**
- Create: `app/Services/Apotek/RacikanService.php`
- Create: `tests/Feature/RacikanServiceTest.php`

**Interfaces:**
- Consumes:
  - `HargaJualService::perBatch(StokBatch $batch, Obat $obat): string`
  - `HargaJualService::bagi(string $subtotal, string $jumlah): string`
  - `StokService::kurangi(Obat $obat, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null, ?StokBatch $batchTertentu = null): array<int, string>`
- Produces:
  - `RacikanService::selesaiDiracik(Resep $resep, User $oleh): Resep`

**Helper tes (nama harus unik, jangan bentrok dengan helper global di file lain):**

Import yang dibutuhkan di `tests/Feature/RacikanServiceTest.php`: `App\Events\ResepDiserahkan`, `App\Models\Apotek\MutasiStok`, `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\PengeluaranResep`, `App\Models\Apotek\StokBatch`, `App\Models\Billing\Tagihan`, `App\Models\Erm\Pemeriksaan`, `App\Models\Erm\Resep`, `App\Models\Erm\ResepItem`, `App\Models\Master\Dokter`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Pasien`, `App\Models\Master\Poli`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\Sys\Pengaturan`, `App\Models\User`, `App\Services\Apotek\Exceptions\StokTidakCukupException`, `App\Services\Apotek\HargaJualService`, `App\Services\Apotek\RacikanService`, `App\Services\Apotek\ResepApotekService`, `App\Services\Apotek\StokService`, `App\Services\Billing\TagihanService`, `App\Services\Erm\PemeriksaanService`, `App\Services\Erm\ResepService`, `App\Services\Registrasi\AntreanService`, `App\Services\Registrasi\KunjunganService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Facades\Event`, `Illuminate\Support\Str`.

Salin pola dari `tests/Feature/ResepApotekServiceTest.php`, lalu ganti nama:

- `setupRacikanApotek(): array` mengembalikan `[Pemeriksaan $pemeriksaan, User $apoteker]`.
- `buatObatRacikan(string $nama, ?string $margin = '20.00'): Obat`.
- `buatBatchRacikan(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch`.
- `buatResepRacikan(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep` membuat item racikan lewat `ResepService::tambahItem`, lalu `$resep->update(['status' => 'divalidasi'])` agar tes service terisolasi dari validasi.
- `buatResepCampuran(Pemeriksaan $pemeriksaan, User $oleh, array $reguler, array $racikan): Resep` membuat kedua jenis item, lalu set status `divalidasi`.
- `tagihanFarmasiRacikan(Resep $resep): Tagihan`.

- [ ] **Step 1: Tulis tes gagal untuk potong stok, batch, harga, dan fee**

```php
test('selesai diracik memotong semua bahan dan mencatat batch', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol', '20.00');
    $obatB = buatObatRacikan('CTM', '25.00');
    $batchA = buatBatchRacikan($obatA, '10', '10000', '10');
    $batchB = buatBatchRacikan($obatB, '10', '8000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);
    $item = $resep->resepItem->first();

    $hasil = app(RacikanService::class)->selesaiDiracik($resep, $user);

    expect($hasil->status)->toBe('diracik')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(PengeluaranResep::count())->toBe(2)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(2);

    $keluar = PengeluaranResep::orderBy('id')->get();
    $mutasi = MutasiStok::where('jenis_mutasi', 'racikan')->first();

    expect((float) $keluar[0]->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $keluar[1]->harga_jual_satuan)->toBe(10000.0)
        ->and($keluar[0]->resep_item_id)->toBe($item->id)
        ->and($mutasi->referensi_tipe)->toBe('erm_resep_item')
        ->and($mutasi->referensi_id)->toBe($item->id);

    expect((float) $item->fresh()->harga_satuan)->toBe(5960.0)
        ->and((float) $item->fresh()->biaya_jasa_racik)->toBe(5000.0);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php --compact`
Expected: FAIL, `RacikanService` belum ada.

- [ ] **Step 3: Implementasikan `RacikanService::selesaiDiracik`**

Algoritma:

1. `DB::transaction(..., 3)`.
2. Kunci `Resep` dengan `lockForUpdate()`.
3. Tolak jika status bukan `divalidasi`.
4. Ambil item `jenis = racikan` dengan relasi `resepRacikanBahan.obat`.
5. Tolak jika tidak ada item racikan.
6. Pre-check semua item: setiap item wajib punya minimal satu bahan; setiap bahan wajib punya `obat`; setiap `obat.margin_persen` tidak null. Semua pre-check dilakukan sebelum satu batch pun dipotong.
7. Baca `biaya_jasa_racik` dari `sys_pengaturan`, default `'0'`, normalisasi dengan `bcadd($nilai, '0', 2)`.
8. Untuk setiap item, untuk setiap bahan: panggil `StokService::kurangi($bahan->obat, (string) $bahan->jumlah_bahan, 'racikan', $item, $oleh)`. Muat batch yang terpakai dengan `penerimaanDetail.penerimaan`, lalu untuk setiap batch buat `PengeluaranResep` dan tambahkan `bcmul($jumlahBatch, $hargaBatch, 6)` ke subtotal.
9. Setelah semua bahan item: bulatkan subtotal ke 2 desimal, update item `harga_satuan = HargaJualService::bagi($subtotal, (string) $item->jumlah)` dan `biaya_jasa_racik = $jasaRacik`.
10. Update status resep menjadi `diracik`.
11. Catat `LogAktivitas::catat($oleh, 'diracik_resep', 'erm_resep', $terkunci->id)`.
12. Return `$terkunci->refresh()`.

Jangan memancarkan event dan jangan memanggil `StatusKunjunganService` di method ini.

- [ ] **Step 4: Jalankan tes, pastikan lulus**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Tambah tes atomik dan margin kosong**

```php
test('satu bahan kurang membatalkan seluruh peracikan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '1', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi')
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(0.0);
});

test('margin kosong menolak peracikan sebelum stok terpotong', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM', null);
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '10', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});
```

Tambahkan juga:

```php
test('dua item racikan rollback total saat bahan item kedua kurang', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchB = buatBatchRacikan($obatB, '1', '8000');
    $resep = buatResepRacikan($pemeriksaan, $user, [
        [
            'nama_racikan' => 'Puyer A',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatA->satuan_id]],
        ],
        [
            'nama_racikan' => 'Puyer B',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id]],
        ],
    ]);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(PengeluaranResep::count())->toBe(0)
        ->and(MutasiStok::where('jenis_mutasi', 'racikan')->count())->toBe(0)
        ->and($resep->fresh()->status)->toBe('divalidasi');
});

test('selesai diracik menolak resep tanpa racikan dan status salah', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    $batch = buatBatchRacikan($obat, '10', '10000');

    $reguler = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($reguler, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 1,
    ], $user);
    $reguler->update(['status' => 'divalidasi']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($reguler, $user))
        ->toThrow(InvalidArgumentException::class, 'tidak memiliki item racikan');

    $racikan = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 1,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
    ]]);
    $racikan->update(['status' => 'diterbitkan']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($racikan, $user))
        ->toThrow(InvalidArgumentException::class);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});

test('selesai diracik menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    $batch = buatBatchRacikan($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'racikan',
        'nama_racikan' => 'Tanpa Bahan',
        'jumlah' => 1,
        'harga_satuan' => 0,
        'biaya_jasa_racik' => 0,
    ]);
    $resep->update(['status' => 'divalidasi']);

    expect(fn () => app(RacikanService::class)->selesaiDiracik($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'minimal satu bahan');

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});
```

- [ ] **Step 6: Jalankan tes, format, commit**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php --compact`
Expected: PASS.

Run: `vendor/bin/pint --format agent app/Services/Apotek/RacikanService.php tests/Feature/RacikanServiceTest.php`

```bash
git add app/Services/Apotek/RacikanService.php tests/Feature/RacikanServiceTest.php
git commit -m "feat: potong stok bahan racikan atomik dan snapshot harga"
```

---

### Task 3: Penyerahan racikan dan resep campuran

**Files:**
- Modify: `app/Services/Apotek/ResepApotekService.php`
- Modify: `tests/Feature/RacikanServiceTest.php`
- Test: `tests/Feature/ResepApotekServiceTest.php` (regresi 5.4)

**Interfaces:**
- Consumes:
  - `RacikanService::selesaiDiracik(Resep $resep, User $oleh): Resep`
  - `TagihanService::susunFarmasi(Kunjungan|PenjualanUmum $sumber): Tagihan`
  - `TagihanService::tambahDetail(Tagihan $tagihan, array $data): TagihanDetail`
- Produces: `ResepApotekService::serahkan(Resep $resep, User $oleh): array<int, PengeluaranResep>` yang menerima status `divalidasi` (tanpa racikan) atau `diracik` (dengan racikan).

- [ ] **Step 1: Tulis tes gagal penyerahan racikan**

```php
test('penyerahan racikan menagih subtotal batch dan jasa racik flat tanpa embalase', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol', '20.00');
    $obatB = buatObatRacikan('CTM', '25.00');
    buatBatchRacikan($obatA, '2', '10000', '10', today()->addMonth()->toDateString());
    buatBatchRacikan($obatA, '5', '11111.11', null, today()->addMonths(2)->toDateString());
    buatBatchRacikan($obatB, '10', '8000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [
            ['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id],
            ['obat_id' => $obatB->id, 'jumlah_bahan' => 2, 'satuan_id' => $obatB->satuan_id],
        ],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);

    Event::fake([ResepDiserahkan::class]);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;
    $obatLine = $detail->firstWhere('komponen', 'obat');
    $jasaLine = $detail->firstWhere('komponen', 'jasa_racik');

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and((float) $obatLine->subtotal)->toBe(59733.33)
        ->and((float) $obatLine->jumlah)->toBe(1.0)
        ->and((float) $jasaLine->harga_satuan)->toBe(5000.0)
        ->and((float) $jasaLine->jumlah)->toBe(1.0)
        ->and($detail->where('komponen', 'embalase'))->toHaveCount(0)
        ->and((float) $resep->fresh()->resepItem->first()->harga_satuan)->toBe(5973.33);

    Event::assertDispatchedTimes(ResepDiserahkan::class, 1);
    Event::assertDispatched(ResepDiserahkan::class, fn ($event) => count($event->pengeluaran) === 3);
});
```

Tes ini membuktikan `harga_satuan × jumlah` (5.973,33 × 10 = 59.733,30) berbeda dari subtotal batch (59.733,33).

- [ ] **Step 2: Tulis tes gagal resep campuran dan retry**

```php
test('resep campuran memotong racikan saat diracik dan reguler saat diserahkan', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatC = buatObatRacikan('Amoxicillin');
    $batchA = buatBatchRacikan($obatA, '10', '10000');
    $batchC = buatBatchRacikan($obatC, '10', '12000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatC->id, 'jumlah' => 2],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);

    expect((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchC->fresh()->jumlah_sisa)->toBe(10.0)
        ->and($resep->fresh()->status)->toBe('diracik');

    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    expect((float) $batchC->fresh()->jumlah_sisa)->toBe(8.0)
        ->and($resep->fresh()->status)->toBe('diserahkan')
        ->and($detail->where('komponen', 'obat'))->toHaveCount(2)
        ->and($detail->where('komponen', 'jasa_racik'))->toHaveCount(1)
        ->and($detail->where('komponen', 'embalase'))->toHaveCount(1);
});

test('serahkan gagal pada reguler tidak menggandakan pengeluaran racikan saat retry', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatC = buatObatRacikan('Amoxicillin');
    buatBatchRacikan($obatA, '10', '10000');
    $batchC = buatBatchRacikan($obatC, '1', '12000');
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatC->id, 'jumlah' => 2],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatA->id, 'jumlah_bahan' => 3, 'satuan_id' => $obatA->satuan_id]],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);
    $itemRacikan = $resep->fresh()->resepItem->firstWhere('jenis', 'racikan');
    $jumlahPengeluaranRacikan = $itemRacikan->pengeluaranResep()->count();

    expect(fn () => app(ResepApotekService::class)->serahkan($resep->fresh(), $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diracik')
        ->and($itemRacikan->pengeluaranResep()->count())->toBe($jumlahPengeluaranRacikan)
        ->and(Tagihan::count())->toBe(0);

    buatBatchRacikan($obatC, '5', '12000');
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    expect($resep->fresh()->status)->toBe('diserahkan')
        ->and($itemRacikan->pengeluaranResep()->count())->toBe($jumlahPengeluaranRacikan);
});

test('serahkan menolak racikan yang belum selesai diracik', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '10', '10000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(fn () => app(ResepApotekService::class)->serahkan($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'Racikan belum dikonfirmasi selesai diracik.');

    expect((float) StokBatch::first()->jumlah_sisa)->toBe(10.0)
        ->and(PengeluaranResep::count())->toBe(0);
});
```

- [ ] **Step 3: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php --filter="penyerahan racikan|resep campuran|retry|belum selesai" --compact`
Expected: FAIL.

- [ ] **Step 4: Implementasikan `serahkan` untuk dua jalur**

Ubah `ResepApotekService::serahkan`:

1. Kunci resep, lalu muat item dengan `obat`, `racikan`, dan `pengeluaranResep`.
2. Tentukan `$adaRacikan`.
3. Hapus panggilan `pastikanHanyaReguler` dari `serahkan`.
4. Jika `$adaRacikan` dan status `divalidasi`, lempar `InvalidArgumentException('Racikan belum dikonfirmasi selesai diracik.')`.
5. Gunakan `pastikanStatus` dengan `diracik` jika ada racikan, `divalidasi` jika tidak.
6. Pre-check: item reguler wajib punya obat dan margin; item racikan wajib punya `pengeluaranResep`.
7. Buat tagihan lewat `susunFarmasi`, lalu loop item:
   - Reguler: potong stok lewat `StokService::kurangi` dengan jenis `resep`, catat `PengeluaranResep`, hitung subtotal, update `harga_satuan`, tambah detail `obat` dan `embalase`.
   - Racikan: hitung subtotal dari `pengeluaranResep` yang sudah ada (`Σ jumlah × harga_jual_satuan`), tambah detail `obat` dengan `jumlah = 1` dan `harga_satuan = subtotal`, tambah detail `jasa_racik` dengan `jumlah = 1` dan `harga_satuan = item.biaya_jasa_racik`. Jangan update `harga_satuan` dan jangan tambah embalase.
8. Set status `diserahkan`, `diserahkan_pada`, dan `apoteker_id` bila null.
9. Catat `LogAktivitas`.
10. Ambil seluruh `PengeluaranResep` milik item resep untuk payload event, lalu dispatch `ResepDiserahkan`.
11. Sinkron kunjungan seperti 5.4.
12. Return array pengeluaran.

- [ ] **Step 5: Tambah tes snapshot tidak berubah dan fee flat per item**

```php
test('jasa racik flat per item tidak berubah oleh jumlah bungkus', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '100', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepRacikan($pemeriksaan, $user, [
        [
            'nama_racikan' => 'Puyer Kecil',
            'jumlah' => 5,
            'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
        ],
        [
            'nama_racikan' => 'Puyer Besar',
            'jumlah' => 20,
            'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 1, 'satuan_id' => $obat->satuan_id]],
        ],
    ]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $jasa = tagihanFarmasiRacikan($resep)->tagihanDetail->where('komponen', 'jasa_racik');

    expect($jasa)->toHaveCount(2)
        ->and((float) $jasa->sum('subtotal'))->toBe(10000.0)
        ->and($jasa->every(fn ($baris) => (float) $baris->jumlah === 1.0 && (float) $baris->harga_satuan === 5000.0))->toBeTrue()
        ->and($resep->fresh()->resepItem->every(fn ($item) => (float) $item->biaya_jasa_racik === 5000.0))->toBeTrue();
});

test('perubahan pengaturan dan margin tidak mengubah resep racikan lama', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol', '20.00');
    buatBatchRacikan($obat, '10', '10000', '10');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);
    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);
    $item = $resep->fresh()->resepItem->first();
    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    $obat->update(['margin_persen' => '50.00']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '9999']);
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '9999']);

    expect((float) PengeluaranResep::first()->harga_jual_satuan)->toBe(13200.0)
        ->and((float) $item->fresh()->harga_satuan)->toBe(3960.0)
        ->and((float) $item->fresh()->biaya_jasa_racik)->toBe(5000.0)
        ->and((float) $detail->firstWhere('komponen', 'obat')->subtotal)->toBe(39600.0)
        ->and((float) $detail->firstWhere('komponen', 'jasa_racik')->subtotal)->toBe(5000.0);
});

test('biaya jasa racik kosong menghasilkan snapshot dan baris tagihan nol', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obat = buatObatRacikan('Paracetamol');
    buatBatchRacikan($obat, '10', '10000');
    $resep = buatResepRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $jasa = tagihanFarmasiRacikan($resep)->tagihanDetail->firstWhere('komponen', 'jasa_racik');

    expect((float) $resep->fresh()->resepItem->first()->biaya_jasa_racik)->toBe(0.0)
        ->and($jasa)->not->toBeNull()
        ->and((float) $jasa->harga_satuan)->toBe(0.0)
        ->and((float) $jasa->subtotal)->toBe(0.0);
});
```

- [ ] **Step 6: Perbarui tes 5.4 yang premisnya berubah**

Di `tests/Feature/ResepApotekServiceTest.php`, tes `embalase dibuat per item reguler dan tidak dibuat untuk racikan` diubah menjadi tes embalase reguler saja: dua item reguler menghasilkan dua baris embalase. Bagian racikan dipindahkan ke `tests/Feature/RacikanServiceTest.php` karena racikan sekarang memerlukan `diracik`. Jangan hapus cakupan; pindahkan ke file yang memiliki alur racikan.

Tambahkan di `tests/Feature/RacikanServiceTest.php`:

```php
test('resep campuran hanya memberi embalase pada item reguler', function () {
    [$pemeriksaan, $user] = setupRacikanApotek();
    $obatA = buatObatRacikan('Paracetamol');
    $obatB = buatObatRacikan('CTM');
    buatBatchRacikan($obatA, '10', '10000');
    buatBatchRacikan($obatB, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'embalase'], ['nilai' => '500']);
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
    $resep = buatResepCampuran($pemeriksaan, $user, [
        ['obat_id' => $obatA->id, 'jumlah' => 1],
    ], [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obatB->id, 'jumlah_bahan' => 1, 'satuan_id' => $obatB->satuan_id]],
    ]]);

    app(RacikanService::class)->selesaiDiracik($resep, $user);
    app(ResepApotekService::class)->serahkan($resep->fresh(), $user);

    $detail = tagihanFarmasiRacikan($resep)->tagihanDetail;

    expect($detail->where('komponen', 'embalase'))->toHaveCount(1)
        ->and($detail->where('komponen', 'jasa_racik'))->toHaveCount(1)
        ->and($detail->where('komponen', 'obat'))->toHaveCount(2);
});
```

- [ ] **Step 7: Jalankan tes, format, commit**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php tests/Feature/ResepApotekServiceTest.php --compact`
Expected: PASS, termasuk seluruh tes 5.4.

Run: `vendor/bin/pint --format agent app/Services/Apotek/ResepApotekService.php tests/Feature/RacikanServiceTest.php tests/Feature/ResepApotekServiceTest.php`

```bash
git add app/Services/Apotek/ResepApotekService.php tests/Feature/RacikanServiceTest.php tests/Feature/ResepApotekServiceTest.php
git commit -m "feat: serahkan resep racikan dan campuran tanpa embalase"
```

---

### Task 4: Validasi racikan dan resep campuran

**Files:**
- Modify: `app/Services/Apotek/ResepApotekService.php`
- Modify: `app/Http/Controllers/Apotek/ResepApotekController.php`
- Modify: `resources/views/apotek/resep/show.blade.php`
- Modify: `tests/Feature/ResepApotekServiceTest.php`
- Modify: `tests/Feature/ResepApotekUiTest.php`

**Interfaces:**
- Modifies: `ResepApotekService::stokPerItem(Resep $resep): array<int, string>` agar menyertakan obat bahan racikan.
- Modifies: `ResepApotekService::validasi(Resep $resep, User $oleh): Resep` agar menerima reguler dan racikan.
- Removes: `pastikanHanyaReguler` karena tidak lagi dipakai.

- [ ] **Step 1: Tulis tes gagal validasi racikan**

Tambah import `App\Models\Erm\ResepItem` di `tests/Feature/ResepApotekServiceTest.php`.

```php
test('validasi menerima racikan dan memeriksa stok bahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    $hasil = app(ResepApotekService::class)->validasi($resep, $user);

    expect($hasil->status)->toBe('divalidasi')
        ->and((float) StokBatch::first()->jumlah_sisa)->toBe(10.0);
});

test('validasi menolak bahan racikan yang kurang tanpa mengubah status', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '5', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 10, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan')
        ->and((float) StokBatch::first()->jumlah_sisa)->toBe(5.0);
});

test('validasi menjumlahkan kebutuhan reguler dan bahan racikan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '10', '10000');
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler',
        'obat_id' => $obat->id,
        'jumlah' => 5,
    ], $user);
    app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'racikan',
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 6, 'satuan_id' => $obat->satuan_id]],
    ], $user);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($resep->fresh()->status)->toBe('diterbitkan');
});

test('stokPerItem menyertakan obat bahan racikan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $obat = buatObatApotek();
    buatBatchApotek($obat, '7', '10000');
    $resep = buatResepApotekRacikan($pemeriksaan, $user, [[
        'nama_racikan' => 'Puyer',
        'jumlah' => 10,
        'bahan' => [['obat_id' => $obat->id, 'jumlah_bahan' => 3, 'satuan_id' => $obat->satuan_id]],
    ]]);

    expect(app(ResepApotekService::class)->stokPerItem($resep)[$obat->id])->toBe('7.00');
});

test('validasi menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupResepApotekService();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    ResepItem::create([
        'resep_id' => $resep->id,
        'jenis' => 'racikan',
        'nama_racikan' => 'Tanpa Bahan',
        'jumlah' => 1,
        'harga_satuan' => 0,
        'biaya_jasa_racik' => 0,
    ]);

    expect(fn () => app(ResepApotekService::class)->validasi($resep, $user))
        ->toThrow(InvalidArgumentException::class, 'minimal satu bahan');

    expect($resep->fresh()->status)->toBe('diterbitkan');
});
```

Helper `buatResepApotekRacikan` di file ini:

```php
function buatResepApotekRacikan(Pemeriksaan $pemeriksaan, User $oleh, array $items): Resep
{
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $oleh);

    foreach ($items as $item) {
        app(ResepService::class)->tambahItem($resep, $item + ['jenis' => 'racikan'], $oleh);
    }

    return $resep->fresh(['resepItem.resepRacikanBahan.obat']);
}
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ResepApotekServiceTest.php --filter="validasi menerima racikan|bahan racikan|stokPerItem menyertakan|tanpa bahan" --compact`
Expected: FAIL.

- [ ] **Step 3: Implementasikan validasi campuran**

Ubah `stokPerItem` agar mengumpulkan `obat_id` dari item reguler dan `resepRacikanBahan` item racikan. Pertahankan guard `$obatIds === []` yang sudah ada. Ubah `validasi`:

1. Tetap kunci resep dan cek status `diterbitkan`.
2. Hapus panggilan `pastikanHanyaReguler`.
3. Muat item dengan `obat` dan `resepRacikanBahan.obat`.
4. Untuk item reguler: tambahkan `jumlah` ke kebutuhan per `obat_id`.
5. Untuk item racikan: tolak jika bahan kosong; untuk setiap bahan, tambahkan `jumlah_bahan` ke kebutuhan per `obat_id`.
6. Bandingkan kebutuhan agregat dengan `stokPerItem` seperti 5.4.
7. Update status seperti 5.4.
8. Hapus method `pastikanHanyaReguler`.

Di `ResepApotekController::show`, tambahkan `'resepItem.resepRacikanBahan'` ke eager load `$resep->load([...])` agar `stokPerItem` tidak melakukan N+1 saat menghitung bahan racikan.

- [ ] **Step 4: Perbarui tes 5.4 yang menolak racikan**

Ganti isi tes `validasi menolak resep racikan dan resep tanpa item` menjadi `validasi menerima racikan dan menolak resep tanpa item`: bagian resep kosong tetap dipertahankan, bagian racikan sekarang mengharapkan status `divalidasi`. Jangan hapus cakupan resep kosong.

Di `tests/Feature/ResepApotekUiTest.php`, tes `resep racikan menampilkan peringatan dan tidak bisa diserahkan` akan gagal karena `validasi` sekarang menerima racikan. Ubah tes itu menjadi:

```php
test('resep racikan dapat divalidasi dari halaman apotek', function () {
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
        ->assertSee('Validasi Resep')
        ->assertDontSee('tahap berikutnya');

    $this->actingAs($apoteker)
        ->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep));

    expect($resep->fresh()->status)->toBe('divalidasi');

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertOk()
        ->assertDontSee('Serahkan Obat');
});
```

Ubah view `resources/views/apotek/resep/show.blade.php` seminimal mungkin agar tes ini lulus:

- Hapus blok peringatan `$adaRacikan` yang berbunyi "tahap berikutnya".
- Tombol `Validasi Resep` ditampilkan untuk `diterbitkan`, termasuk racikan.
- Untuk `divalidasi` dengan racikan, jangan tampilkan `Serahkan Obat` (tombol `Selesai Diracik` ditambahkan di Task 5).
- Badge `divalidasi` menjadi `Siap diracik` jika ada racikan.

- [ ] **Step 5: Jalankan tes, format, commit**

Run: `php vendor/bin/pest tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php --compact`
Expected: PASS.

Run: `vendor/bin/pint --format agent app/Services/Apotek/ResepApotekService.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php`

```bash
git add app/Services/Apotek/ResepApotekService.php app/Http/Controllers/Apotek/ResepApotekController.php resources/views/apotek/resep/show.blade.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php
git commit -m "feat: validasi stok resep racikan dan campuran"
```

---

### Task 5: UI dan controller selesai diracik

**Files:**
- Modify: `app/Http/Controllers/Apotek/ResepApotekController.php`
- Modify: `routes/apotek.php`
- Modify: `resources/views/apotek/resep/show.blade.php`
- Modify: `tests/Feature/ResepApotekUiTest.php`

**Interfaces:**
- Consumes: `RacikanService::selesaiDiracik(Resep $resep, User $oleh): Resep`
- Produces: route `POST /apotek/resep/{resep}/diracik` dengan nama `apotek-resep.diracik`.

- [ ] **Step 1: Tulis tes UI gagal**

Tambah import `App\Models\Sys\Pengaturan` di `tests/Feature/ResepApotekUiTest.php` bila belum ada.

Ganti tes `resep racikan dapat divalidasi dari halaman apotek` (hasil Task 4) dengan tes alur lengkap:

```php
test('resep racikan divalidasi, diracik, lalu diserahkan dari UI', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    Pengaturan::updateOrCreate(['kunci' => 'biaya_jasa_racik'], ['nilai' => '5000']);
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
        ->assertSee('Validasi Resep')
        ->assertDontSee('tahap berikutnya');

    $this->actingAs($apoteker)->post(route('apotek-resep.validasi', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep));

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertSee('Selesai Diracik')
        ->assertDontSee('Serahkan Obat');

    $this->actingAs($apoteker)->post(route('apotek-resep.diracik', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep))
        ->assertSessionHas('sukses');

    expect($resep->fresh()->status)->toBe('diracik');

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.show', $resep))
        ->assertSee('Serahkan Obat')
        ->assertDontSee('Selesai Diracik');

    $this->actingAs($apoteker)->post(route('apotek-resep.serahkan', $resep))
        ->assertRedirect(route('apotek-resep.show', $resep));

    expect($resep->fresh()->status)->toBe('diserahkan');
});
```

Tambahkan juga:

```php
test('index menampilkan resep berstatus diracik di filter menunggu', function () {
    [$pemeriksaan, $apoteker, $dokterUser] = setupResepApotekUi();
    $obat = buatObatApotekUi();
    buatBatchApotekUi($obat, '10', '10000');
    $resep = buatResepApotekUi($pemeriksaan, $dokterUser, [['obat_id' => $obat->id, 'jumlah' => 1]]);
    $resep->update(['status' => 'diracik']);

    $this->actingAs($apoteker)
        ->get(route('apotek-resep.index'))
        ->assertOk()
        ->assertSee($resep->no_resep);
});

test('pengguna hanya lihat tidak bisa konfirmasi selesai diracik', function () {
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
    app(ResepApotekService::class)->validasi($resep, $apoteker);
    $hanyaLihat = penggunaHanyaLihat('apotek.resep');

    $this->actingAs($hanyaLihat)
        ->post(route('apotek-resep.diracik', $resep))
        ->assertForbidden();
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ResepApotekUiTest.php --filter="diracik|racikan" --compact`
Expected: FAIL, route `apotek-resep.diracik` belum ada.

- [ ] **Step 3: Tambah route dan controller**

Di `routes/apotek.php`:

```php
Route::post('resep/{resep}/diracik', [ResepApotekController::class, 'diracik'])->name('apotek-resep.diracik');
```

Di `ResepApotekController`:

- Tambah `RacikanService` ke import.
- Tambah `diracik` ke middleware `izin:apotek.resep,ubah`.
- Tambah method:

```php
public function diracik(Resep $resep, Request $request, RacikanService $layanan): RedirectResponse
{
    try {
        $layanan->selesaiDiracik($resep, $request->user());
    } catch (InvalidArgumentException|StokTidakCukupException $e) {
        return back()->withErrors(['resep' => $e->getMessage()]);
    }

    return redirect()
        ->route('apotek-resep.show', $resep)
        ->with('sukses', 'Racikan selesai diracik. Stok bahan sudah dipotong.');
}
```

Ubah filter `menunggu` di `index` menjadi `['diterbitkan', 'divalidasi', 'diracik']`.

- [ ] **Step 4: Ubah view show**

Task 4 sudah menghapus peringatan, menampilkan `Validasi Resep` untuk racikan, dan menyembunyikan `Serahkan Obat` saat `divalidasi` racikan. Di Task 5:

1. Tambah tombol `Selesai Diracik` ke route `apotek-resep.diracik` untuk status `divalidasi` dengan racikan.
2. Untuk `diracik`, tampilkan tombol `Serahkan Obat`.
3. Tetap bungkus dengan `@izin('apotek.resep', 'ubah')`.

- [ ] **Step 5: Jalankan tes, format, commit**

Run: `php vendor/bin/pest tests/Feature/ResepApotekUiTest.php --compact`
Expected: PASS.

Run: `vendor/bin/pint --format agent app/Http/Controllers/Apotek/ResepApotekController.php routes/apotek.php tests/Feature/ResepApotekUiTest.php`

```bash
git add app/Http/Controllers/Apotek/ResepApotekController.php routes/apotek.php resources/views/apotek/resep/show.blade.php tests/Feature/ResepApotekUiTest.php
git commit -m "feat: tombol dan aksi selesai diracik di halaman apotek"
```

---

### Task 6: Dokumentasi, format, dan verifikasi penuh

**Files:**
- Modify: `docs/roadmap.md`

- [ ] **Step 1: Update status roadmap**

Tambahkan satu baris setelah status 27 Nov 2026 yang sudah ada:

```markdown
**Status 27 Nov 2026**: 5.5 racikan selesai: potong stok bahan atomik, harga batch dan jasa racik flat disnapshot, validasi/serahkan/UI resep racikan dan campuran.
```

- [ ] **Step 2: Format semua file PHP yang diubah**

Run:

```bash
vendor/bin/pint --format agent app/Services/Apotek/HargaJualService.php app/Services/Apotek/RacikanService.php app/Services/Apotek/ResepApotekService.php app/Http/Controllers/Apotek/ResepApotekController.php routes/apotek.php tests/Feature/RacikanServiceTest.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php
```

- [ ] **Step 3: Jalankan tes target**

Run: `php vendor/bin/pest tests/Feature/RacikanServiceTest.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php --compact`
Expected: PASS.

- [ ] **Step 4: Jalankan seluruh suite**

Run: `php vendor/bin/pest --compact`
Expected: seluruh tes lulus, tanpa kegagalan.

- [ ] **Step 5: Commit dokumentasi**

```bash
git add docs/roadmap.md docs/superpowers/plans/2026-11-27-racikan-apotek.md
git commit -m "docs: status fase 5.5 racikan"
```

## Catatan Eksekusi

- Jangan menjalankan `php artisan test`; shell ini menggantung. Gunakan `php vendor/bin/pest`.
- Jangan memakai `vendor/bin/pint --dirty`; jalankan pada file yang diubah saja.
- Jika tes 5.4 gagal karena premis racikan berubah, perbarui tes ke perilaku baru, jangan mengembalikan penolakan racikan.
- Jika `StokTidakCukupException` muncul saat tes, periksa FEFO: batch dengan kedaluwarsa paling dekat harus terpakai lebih dulu.
- Jangan menambah event atau sinkronisasi kunjungan di `diracik`; event hanya di `serahkan`.
