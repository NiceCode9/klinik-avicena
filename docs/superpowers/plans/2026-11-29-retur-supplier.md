# Retur ke Supplier (5.7) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apoteker dapat membuat retur obat ke supplier berdasarkan faktur asal, memotong stok per batch saat retur dikirim, membatalkan retur dengan mengembalikan stok, dan melacak status `draf → dikirim → diterima_supplier | batal` lewat menu `apotek.retur_supplier`.

**Architecture:** `ReturSupplierService` membungkus setiap aksi dalam satu `DB::transaction`: `simpan` membuat draf tanpa menyentuh stok, `kirim` memotong stok per batch lewat `StokService::kurangi` dengan batch tertentu (boleh kedaluwarsa), `batal` mengembalikan stok lewat `StokService::kembalikan` bila retur sudah dikirim, dan `terima` hanya mengubah status. Controller tipis memakai FormRequest dan middleware `izin:apotek.retur_supplier`. UI mengikuti pola `apotek/penerimaan` dengan pemilihan faktur asal lewat query string, tanpa JS baru.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.7; `docs/business-rules.md` §8.4, §8.1; `docs/decisions.md` D45, Q8; `docs/database.md` (`apt_retur_supplier`, `apt_retur_supplier_detail`).

## Global Constraints

- Tanpa package baru, tanpa migration atau perubahan skema. Semua tabel dan kolom sudah ada.
- Logika bisnis di `app/Services/Apotek/ReturSupplierService.php`. Controller hanya validasi, panggil service, kembalikan view/redirect.
- Stok hanya berubah lewat `StokService`: `kurangi()` saat kirim, `kembalikan()` saat batal dari `dikirim`. Jangan pernah mengubah `jumlah_sisa` langsung di kode aplikasi.
- Retur selalu menunjuk satu faktur asal (`penerimaan_id`); supplier diambil dari faktur, bukan dipilih terpisah.
- Detail retur satu baris per batch. Batch harus milik faktur asal. Batch kedaluwarsa BOLEH diretur.
- Jumlah retur tidak boleh melebihi `jumlah_sisa` batch. Draf divalidasi saat dibuat, lalu divalidasi ulang di bawah lock saat dikirim.
- Stok dipotong saat `draf → dikirim`, bukan saat draf dibuat. Batal dari `draf` tidak menyentuh stok.
- Uang tidak dipakai di fitur ini; harga/HNA hanya ditampilkan.
- Bahasa UI dan pesan error: Indonesia. Tanpa em dash di teks yang ditulis.
- Nama fungsi helper tes harus unik karena fungsi Pest bersifat global: pakai `buatObatRetur`, `buatPenerimaanRetur`, `buatBatchRetur`, `dataRetur`, `buatObatReturUi`, `buatBatchReturUi`.
- Tes dijalankan dengan `php vendor/bin/pest`, bukan `php artisan test`.
- Pint hanya pada file yang diubah.

## Review Focus

1. Stok berubah antara draf dan kirim: `kirim` harus gagal total, status tetap `draf`, tidak ada batch yang terpotong.
2. Batch kedaluwarsa: harus bisa diretur walau `tanggal_kedaluwarsa` sudah lewat.
3. Batal dari `dikirim`: stok kembali tepat sekali; batal kedua dan batal setelah `diterima_supplier` ditolak.
4. Batch dari faktur lain atau batch yang sama dua kali di satu retur: ditolak sebelum header tersimpan.
5. Dua retur di hari yang sama mendapat `RS-YYYYMMDD-0001` dan `-0002`; batal dari `draf` tidak mengubah stok.

Setiap butir mendapat tes di Task 1 atau Task 2.

## Asumsi dan keputusan

1. Stok dipotong saat `kirim`, bukan saat draf dibuat (dikonfirmasi pemilik 29 Nov 2026). Draf adalah dokumen kerja; barang baru keluar saat retur dikirim.
2. Satu retur hanya untuk satu faktur asal, sesuai kolom `apt_retur_supplier.penerimaan_id`. Faktur dipilih lewat halaman create; supplier mengikuti faktur.
3. Detail per batch, bukan FEFO. Apoteker memilih batch tertentu karena obat rusak/kedaluwarsa harus bisa diretur dan FEFO justru melewati batch kedaluwarsa.
4. Draf dapat diubah (alasan, tanggal, catatan, dan rincian batch) selama status masih `draf`. Setelah dikirim, retur tidak dapat diubah; koreksi dilakukan lewat batal lalu buat retur baru.
5. `diterima_supplier` dan `batal` bersifat final. Tidak ada pengembalian stok setelah `diterima_supplier`.
6. Nomor `RS-YYYYMMDD-NNNN` lewat `sys_pengaturan` kunci `no_retur_supplier_terakhir`, pola `PenjualanUmumService::nomorPenjualan`.
7. Izin: `lihat` untuk index/show, `tambah` untuk create/store, `ubah` untuk kirim/terima/batal. Apoteker sudah punya `LTU` di `HakAksesAwalSeeder`.
8. Daftar faktur pada form create menampilkan 100 penerimaan terbaru. Faktur lama dicari lewat kolom pencarian berdasarkan nomor faktur atau nama supplier.
9. Tidak ada event, job, atau integrasi SATUSEHAT di 5.7.

## File Structure

- Create `app/Services/Apotek/ReturSupplierService.php`: orkestrasi draf, kirim, terima, batal.
- Create `app/Http/Requests/Apotek/SimpanReturSupplierRequest.php`: validasi form.
- Create `app/Http/Controllers/Apotek/ReturSupplierController.php`: index, create, store, show, kirim, terima, batal.
- Modify `routes/apotek.php`: tujuh route retur supplier.
- Create `resources/views/apotek/retur-supplier/index.blade.php`: daftar retur.
- Create `resources/views/apotek/retur-supplier/create.blade.php`: pilih faktur + rincian batch.
- Create `resources/views/apotek/retur-supplier/show.blade.php`: detail + aksi status.
- Create `tests/Feature/ReturSupplierServiceTest.php`: tes inti service.
- Create `tests/Feature/ReturSupplierUiTest.php`: tes UI, validasi, izin.
- Modify `docs/roadmap.md`: status 5.7.

---

### Task 1: Draf retur dan validasi batch

**Files:**
- Create: `app/Services/Apotek/ReturSupplierService.php`
- Create: `tests/Feature/ReturSupplierServiceTest.php`

**Interfaces:**
- Consumes:
  - `StokService::kurangi(Obat $obat, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null, ?StokBatch $batchTertentu = null): array<int, string>`
  - `StokService::kembalikan(StokBatch $batch, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null): MutasiStok`
- Produces:
  - `ReturSupplierService::simpan(array $data, User $oleh): ReturSupplier`
  - Bentuk `$data`: `['penerimaan_id' => int, 'alasan' => string, 'tanggal' => string, 'catatan' => string|null, 'detail' => [['stok_batch_id' => int, 'jumlah' => string], ...]]`
  - Nilai tetap: status awal `draf`, aksi log `tambah_retur_supplier`.

**Import tes:** `App\Models\Apotek\MutasiStok`, `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\ReturSupplier`, `App\Models\Apotek\ReturSupplierDetail`, `App\Models\Apotek\StokBatch`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\Sys\LogAktivitas`, `App\Models\User`, `App\Services\Apotek\ReturSupplierService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

**Helper tes:**

```php
function buatObatRetur(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'aktif' => true,
    ]);
}

function buatPenerimaanRetur(): Penerimaan
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);

    return Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
}

function buatBatchRetur(Penerimaan $penerimaan, Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
{
    $detail = PenerimaanDetail::create([
        'penerimaan_id' => $penerimaan->id,
        'obat_id' => $obat->id,
        'nomor_bets' => 'B-'.Str::upper(Str::random(6)),
        'tanggal_kedaluwarsa' => $kedaluwarsa ?? today()->addYear()->toDateString(),
        'jumlah' => $jumlah,
        'harga_beli' => '10000',
    ]);

    return app(StokService::class)->tambahBatch($detail);
}

function dataRetur(Penerimaan $penerimaan, array $detail, array $ganti = []): array
{
    return $ganti + [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => $detail,
    ];
}
```

- [ ] **Step 1: Tulis tes gagal untuk draf**

```php
test('simpan membuat draf tanpa memotong stok dan mencatat nomor serta detail', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect($retur->status)->toBe('draf')
        ->and($retur->penerimaan_id)->toBe($penerimaan->id)
        ->and($retur->supplier_id)->toBe($penerimaan->supplier_id)
        ->and($retur->no_retur)->toMatch('/^RS-\d{8}-\d{4}$/')
        ->and($retur->returSupplierDetail()->count())->toBe(1)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'tambah_retur_supplier')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('draf menolak jumlah melebihi sisa batch', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '6'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'melebihi sisa');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch dari faktur lain ditolak', function () {
    $user = User::factory()->create();
    $fakturA = buatPenerimaanRetur();
    $fakturB = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchB = buatBatchRetur($fakturB, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($fakturA, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'faktur');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch yang sama dua kali di satu retur ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sama');

    expect(ReturSupplier::count())->toBe(0);
});

test('detail kosong atau jumlah nol ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    expect(fn () => app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '0'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturSupplier::count())->toBe(0);
});

test('dua draf di hari yang sama mendapat nomor berurutan', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');

    $pertama = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $kedua = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($pertama->no_retur)->toMatch('/^RS-\d{8}-0001$/')
        ->and($kedua->no_retur)->toMatch('/^RS-\d{8}-0002$/');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierServiceTest.php --compact`
Expected: FAIL, class `ReturSupplierService` belum ada.

- [ ] **Step 3: Implementasi `simpan` dan `nomorRetur`**

Urutan di dalam `DB::transaction`:

1. `$penerimaan = Penerimaan::findOrFail($data['penerimaan_id'])`.
2. Saring baris detail: hanya yang `jumlah` tidak null, tidak string kosong, dan `bccomp((string) $jumlah, '0', 2) > 0`. Bila hasil saring kosong, lempar `InvalidArgumentException('Pilih minimal satu batch dengan jumlah lebih dari nol.')`.
3. Kumpulkan `stok_batch_id`; bila ada duplikat, lempar `InvalidArgumentException('Batch yang sama tidak boleh muncul lebih dari sekali dalam satu retur.')`.
4. Untuk tiap baris: `StokBatch::with('obat')->findOrFail($batchId)`; bila `penerimaanDetail` batch tidak ada atau `penerimaan_id`-nya berbeda dengan `$penerimaan->id`, lempar `InvalidArgumentException('Batch bukan bagian dari faktur yang dipilih.')`; bila `bccomp($jumlah, (string) $batch->jumlah_sisa, 2) > 0`, lempar `InvalidArgumentException("Jumlah retur {$batch->obat->nama} melebihi sisa batch.")`.
5. `ReturSupplier::create([...])`: `no_retur` dari `nomorRetur()`, `supplier_id` = `$penerimaan->supplier_id`, `penerimaan_id`, `alasan` = `$data['alasan']`, `tanggal` = `$data['tanggal']`, `status` = `'draf'`, `catatan` = `$data['catatan'] ?? null`, `petugas_id` = `$oleh->id`.
6. Per baris: `ReturSupplierDetail::create(['retur_id' => $retur->id, 'stok_batch_id' => $batchId, 'jumlah' => $jumlah])`.
7. `LogAktivitas::catat($oleh, 'tambah_retur_supplier', 'apt_retur_supplier', $retur->id, ['no_retur' => $retur->no_retur])`.
8. `return $retur->refresh()`.

`nomorRetur(): string` privat menyalin pola `PenjualanUmumService::nomorPenjualan`: `Pengaturan::insertOrIgnore` kunci `no_retur_supplier_terakhir`, `lockForUpdate`, format `RS-%s-%04d` dengan `now()->format('Ymd')`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierServiceTest.php --compact`
Expected: PASS untuk enam tes draf.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturSupplierService.php tests/Feature/ReturSupplierServiceTest.php`

```bash
git add app/Services/Apotek/ReturSupplierService.php tests/Feature/ReturSupplierServiceTest.php
git commit -m "feat: draf retur supplier dengan validasi batch"
```

---

### Task 2: Kirim, terima, batal, dan pemulihan stok

**Files:**
- Modify: `app/Services/Apotek/ReturSupplierService.php`
- Modify: `tests/Feature/ReturSupplierServiceTest.php`

**Interfaces:**
- Produces:
  - `ReturSupplierService::kirim(ReturSupplier $retur, User $oleh): ReturSupplier`
  - `ReturSupplierService::terima(ReturSupplier $retur, User $oleh): ReturSupplier`
  - `ReturSupplierService::batal(ReturSupplier $retur, User $oleh): ReturSupplier`
  - Nilai tetap: aksi log `kirim_retur_supplier`, `terima_retur_supplier`, `batal_retur_supplier`.

- [ ] **Step 1: Tulis tes gagal untuk transisi dan stok**

```php
test('kirim memotong stok per batch dan mencatat mutasi negatif', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($penerimaan, $obat, '10');
    $batchB = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '3'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);

    $retur = app(ReturSupplierService::class)->kirim($retur, $user);

    expect($retur->status)->toBe('dikirim')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(7.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(3.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(2)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->where('referensi_tipe', 'apt_retur_supplier')->where('referensi_id', $retur->id)->count())->toBe(2)
        ->and((float) MutasiStok::where('stok_batch_id', $batchA->id)->where('jenis_mutasi', 'retur_supplier')->sole()->jumlah)->toBe(-3.0);
});

test('batch kedaluwarsa boleh diretur', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10', today()->subDay()->toDateString());
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '4'],
    ], ['alasan' => 'kedaluwarsa']), $user);

    app(ReturSupplierService::class)->kirim($retur, $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_supplier')->exists())->toBeTrue();
});

test('kirim menolak bila sisa batch berubah sejak draf', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '5'],
    ]), $user);

    $batch->update(['jumlah_sisa' => '2']);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($retur->fresh()->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(2.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('kirim gagal pada baris kedua membatalkan semua potongan', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batchA = buatBatchRetur($penerimaan, $obat, '10');
    $batchB = buatBatchRetur($penerimaan, $obat, '5');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '2'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '5'],
    ]), $user);

    $batchB->update(['jumlah_sisa' => '1']);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(StokTidakCukupException::class);

    expect($retur->fresh()->status)->toBe('draf')
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(1.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('batal dari draf tidak mengubah stok', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    $retur = app(ReturSupplierService::class)->batal($retur, $user);

    expect($retur->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(0);
});

test('batal dari dikirim mengembalikan stok tepat sekali', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);
    app(ReturSupplierService::class)->kirim($retur, $user);

    $retur = app(ReturSupplierService::class)->batal($retur, $user);

    expect($retur->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_supplier')->count())->toBe(2)
        ->and((float) MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_supplier')->sum('jumlah'))->toBe(0.0);

    expect(fn () => app(ReturSupplierService::class)->batal($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('terima hanya dari dikirim dan tidak mengubah stok', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect(fn () => app(ReturSupplierService::class)->terima($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    app(ReturSupplierService::class)->kirim($retur, $user);
    $retur = app(ReturSupplierService::class)->terima($retur, $user);

    expect($retur->status)->toBe('diterima_supplier')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(7.0);

    expect(fn () => app(ReturSupplierService::class)->batal($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('kirim dua kali dan kirim setelah terima ditolak', function () {
    $user = User::factory()->create();
    $penerimaan = buatPenerimaanRetur();
    $obat = buatObatRetur();
    $batch = buatBatchRetur($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan(dataRetur($penerimaan, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $retur = app(ReturSupplierService::class)->kirim($retur, $user);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    $retur = app(ReturSupplierService::class)->terima($retur, $user);

    expect(fn () => app(ReturSupplierService::class)->kirim($retur, $user))
        ->toThrow(InvalidArgumentException::class);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierServiceTest.php --compact`
Expected: FAIL, method `kirim` belum ada.

- [ ] **Step 3: Implementasi `kirim`, `terima`, `batal`**

`kirim`:
1. `DB::transaction`: `ReturSupplier::whereKey($retur->id)->lockForUpdate()->firstOrFail()`.
2. Bila status bukan `draf`, lempar `InvalidArgumentException("Retur berstatus {$terkunci->status} tidak dapat dikirim.")`.
3. Muat detail dengan `stokBatch.obat`; bila kosong, lempar `InvalidArgumentException('Retur tidak memiliki rincian batch.')`.
4. Per detail: `$this->stok->kurangi($detail->stokBatch->obat, (string) $detail->jumlah, 'retur_supplier', $terkunci, $oleh, $detail->stokBatch)`.
5. `$terkunci->update(['status' => 'dikirim'])`.
6. `LogAktivitas::catat($oleh, 'kirim_retur_supplier', 'apt_retur_supplier', $terkunci->id, ['no_retur' => $terkunci->no_retur])`.
7. `return $terkunci->refresh()`.

`terima`: transaksi, lock header, status harus `dikirim` (pesan `"Retur berstatus {$status} tidak dapat diterima supplier."`), update `diterima_supplier`, log `terima_retur_supplier`.

`batal`:
1. Transaksi, lock header.
2. Bila status `draf`: update `batal`, log `batal_retur_supplier`, return.
3. Bila status `dikirim`: muat detail dengan `stokBatch`; per detail `$this->stok->kembalikan($detail->stokBatch, (string) $detail->jumlah, 'retur_supplier', $terkunci, $oleh)`; update `batal`, log, return.
4. Selain itu lempar `InvalidArgumentException("Retur berstatus {$status} tidak dapat dibatalkan.")`.

Gunakan satu method privat `pastikanStatus(ReturSupplier $retur, string $diharapkan, string $pesan): void` bila membantu, tetapi jangan menambah abstraksi yang tidak dipakai.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierServiceTest.php --compact`
Expected: PASS seluruh tes.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturSupplierService.php tests/Feature/ReturSupplierServiceTest.php`

```bash
git add app/Services/Apotek/ReturSupplierService.php tests/Feature/ReturSupplierServiceTest.php
git commit -m "feat: kirim, terima, dan batal retur supplier"
```

---

### Task 3: FormRequest, controller, route, index, dan form create

**Files:**
- Create: `app/Http/Requests/Apotek/SimpanReturSupplierRequest.php`
- Create: `app/Http/Controllers/Apotek/ReturSupplierController.php`
- Modify: `routes/apotek.php`
- Create: `resources/views/apotek/retur-supplier/index.blade.php`
- Create: `resources/views/apotek/retur-supplier/create.blade.php`
- Test: `tests/Feature/ReturSupplierUiTest.php`

**Interfaces:**
- Consumes: `ReturSupplierService::simpan(array, User): ReturSupplier`, `StokTidakCukupException`, `InvalidArgumentException`.
- Produces route names: `retur-supplier.index`, `retur-supplier.create`, `retur-supplier.store`, `retur-supplier.show`, `retur-supplier.kirim`, `retur-supplier.terima`, `retur-supplier.batal`.

- [ ] **Step 1: Tulis tes UI gagal**

**Import tes:** `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\ReturSupplier`, `App\Models\Apotek\StokBatch`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\User`, `App\Services\Apotek\ReturSupplierService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

Helper khusus file ini: `buatObatReturUi()`, `buatPenerimaanReturUi()`, `buatBatchReturUi()`, dengan isi sama seperti helper Task 1. Tambahkan `beforeEach(fn () => $this->withoutVite());`.

```php
test('apoteker dapat membuka daftar, form, dan memilih faktur', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    buatBatchReturUi($penerimaan, $obat, '10');

    $this->actingAs($apoteker)->get(route('retur-supplier.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('retur-supplier.create'))->assertOk();

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertOk()
        ->assertSee($penerimaan->no_faktur)
        ->assertSee('Paracetamol');
});

test('pengguna tanpa izin retur ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('retur-supplier.index'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-supplier.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuat atau mengirim retur', function () {
    $user = penggunaHanyaLihat('apotek.retur_supplier');
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '1']],
    ], User::factory()->create());

    $this->actingAs($user)->get(route('retur-supplier.index'))->assertOk();
    $this->actingAs($user)->get(route('retur-supplier.create'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-supplier.kirim', $retur))->assertForbidden();
});

test('store menyimpan draf tanpa memotong stok dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');

    $response = $this->actingAs($apoteker)->post(route('retur-supplier.store'), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ]);

    $retur = ReturSupplier::firstOrFail();

    $response->assertRedirect(route('retur-supplier.show', $retur));
    expect($retur->status)->toBe('draf')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('jumlah melebihi sisa menampilkan error dan tidak menyimpan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '2');

    $this->actingAs($apoteker)
        ->from(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->post(route('retur-supplier.store'), [
            'penerimaan_id' => $penerimaan->id,
            'alasan' => 'rusak',
            'tanggal' => today()->toDateString(),
            'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
        ])
        ->assertRedirect(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertSessionHasErrors('retur');

    expect(ReturSupplier::count())->toBe(0);
});

test('batch kedaluwarsa tampil di form dan boleh dikirim', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10', today()->subDay()->toDateString());

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.create', ['penerimaan_id' => $penerimaan->id]))
        ->assertOk()
        ->assertSee($batch->nomor_bets);

    $this->actingAs($apoteker)->post(route('retur-supplier.store'), [
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'kedaluwarsa',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ]);

    $retur = ReturSupplier::firstOrFail();
    $this->actingAs($apoteker)->post(route('retur-supplier.kirim', $retur));

    expect($retur->fresh()->status)->toBe('dikirim')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierUiTest.php --compact`
Expected: FAIL, route `retur-supplier.index` belum terdaftar.

- [ ] **Step 3: Buat `SimpanReturSupplierRequest`**

```php
public function authorize(): bool
{
    return true;
}

public function rules(): array
{
    return [
        'penerimaan_id' => ['required', 'integer', 'exists:apt_penerimaan,id'],
        'alasan' => ['required', 'in:rusak,cacat,mendekati_kedaluwarsa,kedaluwarsa,lainnya'],
        'tanggal' => ['required', 'date'],
        'catatan' => ['nullable', 'string', 'max:255'],
        'detail' => ['required', 'array', 'min:1'],
        'detail.*.stok_batch_id' => ['required', 'integer', 'exists:apt_stok_batch,id'],
        'detail.*.jumlah' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
    ];
}
```

- [ ] **Step 4: Buat controller**

`ReturSupplierController extends Controller implements HasMiddleware`:

- `middleware()`: `izin:apotek.retur_supplier,lihat` untuk `index` dan `show`; `izin:apotek.retur_supplier,tambah` untuk `create` dan `store`; `izin:apotek.retur_supplier,ubah` untuk `kirim`, `terima`, `batal`.
- `index()`: `ReturSupplier::with(['supplier', 'penerimaan', 'petugas'])->latest('tanggal')->latest('id')->paginate(20)`.
- `create(Request $request)`: `$penerimaan = null; $batch = collect();` bila `$request->filled('penerimaan_id')`: `$penerimaan = Penerimaan::with('supplier')->findOrFail($request->integer('penerimaan_id'))`; `$batch = StokBatch::with(['obat', 'penerimaanDetail'])->whereHas('penerimaanDetail', fn ($q) => $q->where('penerimaan_id', $penerimaan->id))->where('jumlah_sisa', '>', 0)->orderBy('tanggal_kedaluwarsa')->orderBy('id')->get();` Kirim juga `daftarPenerimaan` = `Penerimaan::with('supplier')->latest('tanggal_terima')->latest('id')->limit(100)->get()`.
- `store(SimpanReturSupplierRequest $request, ReturSupplierService $layanan)`: panggil `simpan($request->validated(), $request->user())`; tangkap `InvalidArgumentException|StokTidakCukupException`, kembali ke create dengan query `penerimaan_id` + `withErrors(['retur' => $e->getMessage()])->withInput()`; sukses redirect show + `sukses`.
- `show(ReturSupplier $retur)`: load `supplier`, `penerimaan`, `petugas`, `returSupplierDetail.stokBatch.obat`.
- `kirim/terima/batal(ReturSupplier $retur, ReturSupplierService $layanan)`: panggil method service; tangkap `InvalidArgumentException|StokTidakCukupException`, redirect show dengan error `retur`; sukses redirect show + `sukses` sesuai aksi.

- [ ] **Step 5: Daftarkan route**

Di `routes/apotek.php`, sebelum route `obat/cari`:

```php
Route::get('retur-supplier', [ReturSupplierController::class, 'index'])->name('retur-supplier.index');
Route::get('retur-supplier/create', [ReturSupplierController::class, 'create'])->name('retur-supplier.create');
Route::post('retur-supplier', [ReturSupplierController::class, 'store'])->name('retur-supplier.store');
Route::post('retur-supplier/{retur}/kirim', [ReturSupplierController::class, 'kirim'])->name('retur-supplier.kirim');
Route::post('retur-supplier/{retur}/terima', [ReturSupplierController::class, 'terima'])->name('retur-supplier.terima');
Route::post('retur-supplier/{retur}/batal', [ReturSupplierController::class, 'batal'])->name('retur-supplier.batal');
Route::get('retur-supplier/{retur}', [ReturSupplierController::class, 'show'])->name('retur-supplier.show');
```

- [ ] **Step 6: Buat index dan create**

`index.blade.php` meniru `apotek/penerimaan/index.blade.php`: kartu dengan tombol `Retur Baru` dibungkus `@izin('apotek.retur_supplier', 'tambah')`, tabel kolom No. Retur, Tanggal, Supplier, No. Faktur, Status, aksi Lihat. Status badge: `draf` secondary "Draf", `dikirim` warning "Dikirim", `diterima_supplier` success "Diterima Supplier", `batal` secondary "Batal". Empty state "Belum ada retur supplier."

`create.blade.php`:

- Kartu "Faktur Asal" berisi form GET ke `retur-supplier.create` dengan select `penerimaan_id` (opsi `no_faktur - supplier->nama (tanggal_terima d-m-Y)`) dan tombol `Pilih Faktur`. Bila `$penerimaan` null, form POST tidak ditampilkan.
- Bila faktur dipilih: kartu ringkasan faktur (supplier, no faktur, tanggal terima), lalu form POST ke `retur-supplier.store` dengan hidden `penerimaan_id`, select `alasan` (lima nilai, label Indonesia), input `tanggal` default hari ini, input `catatan`.
- Kartu "Rincian Batch": tabel kolom Obat, No. Bets, Kedaluwarsa, Sisa, Jumlah Retur. Tiap baris berisi hidden `detail[index][stok_batch_id]` dan input number `detail[index][jumlah]` (`step="0.01" min="0.01"`), kosong secara default. Batch kedaluwarsa tetap tampil dan diberi badge `Kedaluwarsa`.
- Tombol `Simpan Draf` dan `Batal`.
- Tidak ada JS baru.

- [ ] **Step 7: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierUiTest.php --compact`
Expected: PASS. Tes `store` belum mengikuti redirect, jadi view `show` belum diperlukan.

- [ ] **Step 8: Format dan commit**

Run: `vendor/bin/pint --format agent app/Http/Requests/Apotek/SimpanReturSupplierRequest.php app/Http/Controllers/Apotek/ReturSupplierController.php routes/apotek.php tests/Feature/ReturSupplierUiTest.php`

```bash
git add app/Http/Requests/Apotek/SimpanReturSupplierRequest.php app/Http/Controllers/Apotek/ReturSupplierController.php routes/apotek.php resources/views/apotek/retur-supplier tests/Feature/ReturSupplierUiTest.php
git commit -m "feat: UI daftar dan form retur supplier"
```

---

### Task 4: Halaman detail dan aksi status

**Files:**
- Create: `resources/views/apotek/retur-supplier/show.blade.php`
- Modify: `tests/Feature/ReturSupplierUiTest.php`

**Interfaces:**
- Consumes: route `retur-supplier.show`, relasi `returSupplierDetail.stokBatch.obat`.

- [ ] **Step 1: Tambah tes gagal**

```php
test('halaman detail menampilkan nomor, batch, dan tombol sesuai status', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.show', $retur))
        ->assertOk()
        ->assertSee($retur->no_retur)
        ->assertSee($batch->nomor_bets)
        ->assertSee('Kirim');

    $this->actingAs($apoteker)->post(route('retur-supplier.kirim', $retur));

    $this->actingAs($apoteker)
        ->get(route('retur-supplier.show', $retur))
        ->assertOk()
        ->assertSee('Terima')
        ->assertSee('Batal');
});

test('kirim dan batal dari halaman detail mengubah stok', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_supplier']);
    $penerimaan = buatPenerimaanReturUi();
    $obat = buatObatReturUi();
    $batch = buatBatchReturUi($penerimaan, $obat, '10');
    $retur = app(ReturSupplierService::class)->simpan([
        'penerimaan_id' => $penerimaan->id,
        'alasan' => 'rusak',
        'tanggal' => today()->toDateString(),
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '3']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->post(route('retur-supplier.kirim', $retur))
        ->assertRedirect(route('retur-supplier.show', $retur));

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(7.0);

    $this->actingAs($apoteker)
        ->post(route('retur-supplier.batal', $retur))
        ->assertRedirect(route('retur-supplier.show', $retur));

    expect($retur->fresh()->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierUiTest.php --filter="halaman detail" --compact`
Expected: FAIL, view `apotek.retur-supplier.show` tidak ditemukan.

- [ ] **Step 3: Buat view detail**

Kartu ringkasan: No. Retur, Tanggal, Supplier, No. Faktur, Alasan (label Indonesia), Petugas, Status badge, Catatan. Kartu rincian: tabel Obat, No. Bets, Kedaluwarsa, Jumlah, Harga Beli (HNA), Subtotal HNA (`jumlah x harga_beli`, hanya informasi). Tombol aksi:

- Status `draf`: form POST `retur-supplier.kirim` dengan teks tombol `Kirim` dan konfirmasi `onclick="return confirm('Stok akan dipotong sekarang. Lanjutkan?')"`; form POST `retur-supplier.batal` dengan konfirmasi.
- Status `dikirim`: form POST `retur-supplier.terima`; form POST `retur-supplier.batal` dengan konfirmasi `Stok akan dikembalikan. Lanjutkan?`.
- Status `diterima_supplier` atau `batal`: tidak ada tombol aksi.
- Tombol kembali ke index.

Tidak ada tombol bayar, tagihan, atau cetak.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturSupplierUiTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/views/apotek/retur-supplier/show.blade.php tests/Feature/ReturSupplierUiTest.php
git commit -m "feat: halaman detail dan aksi retur supplier"
```

---

### Task 5: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `docs/roadmap.md`

- [ ] **Step 1: Tambah status roadmap**

Tambahkan satu baris setelah status 5.6:

```markdown
**Status 29 Nov 2026**: 5.7 retur ke supplier selesai: `ReturSupplierService` (draf tanpa potong stok, kirim memotong batch termasuk kedaluwarsa, batal mengembalikan stok, status draf/dikirim/diterima_supplier/batal), UI daftar/form/detail, izin `apotek.retur_supplier`.
```

- [ ] **Step 2: Jalankan seluruh tes**

Run: `php vendor/bin/pest --compact`
Expected: seluruh tes lulus, termasuk 724 tes lama.

- [ ] **Step 3: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturSupplierService.php app/Http/Requests/Apotek/SimpanReturSupplierRequest.php app/Http/Controllers/Apotek/ReturSupplierController.php routes/apotek.php tests/Feature/ReturSupplierServiceTest.php tests/Feature/ReturSupplierUiTest.php`

```bash
git add docs/roadmap.md
git commit -m "docs: tandai fase 5.7 retur supplier selesai"
```

---

## Tindak lanjut (29 Nov 2026)

Dua kebutuhan yang tidak tercakup task di atas ditambahkan setelah implementasi awal:

- **Ubah draf**: `ReturSupplierService::perbarui(ReturSupplier, array, User)` hanya untuk status `draf`; faktur asal tidak boleh berubah; rincian diganti dalam satu transaksi tanpa memotong stok. Route `retur-supplier.edit` dan `retur-supplier.update`; view create dipakai ulang dalam mode edit.
- **Pencarian faktur lama**: form create menerima query `q`, mencari `apt_penerimaan.no_faktur` atau nama supplier, tetap dibatasi 100 hasil.
- Tes tambahan: 6 tes service `perbarui` dan 6 tes UI (ubah draf, retur terkirim tidak bisa diubah, izin, pencarian faktur ke-101, batch draf bersisa 0, supplier nonaktif).
- Perbaikan review: batch yang sudah ada di draf tetap tampil walau `jumlah_sisa` 0, dengan peringatan agar petugas mengosongkan jumlah untuk menghapusnya; pencarian dan tampilan supplier memakai `withTrashed()` agar faktur dari supplier nonaktif tetap ditemukan.

---

## Self-Review

- Cakupan spec: alasan lima nilai, faktur asal, jumlah ≤ sisa, stok lewat `StokService` dengan mutasi `retur_supplier`, transisi draf/dikirim/diterima_supplier/batal, pembatalan mengembalikan stok, batch kedaluwarsa boleh, izin.
- Tidak ada perubahan skema, package baru, tagihan, atau event.
- Tipe dan nama konsisten: `ReturSupplierService::simpan/kirim/terima/batal(ReturSupplier, User): ReturSupplier`.
- Review Focus 1 sampai 5 masing-masing punya tes di Task 1 atau Task 2.
- Stok hanya berubah di `kirim` dan `batal` dari `dikirim`, bukan di `simpan`.
