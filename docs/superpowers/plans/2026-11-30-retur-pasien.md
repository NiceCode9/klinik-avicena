# Retur dari Pasien (5.8) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apoteker dapat menerima retur obat dari pasien untuk sumber resep yang sudah diserahkan atau penjualan umum yang memiliki pasien, menyimpan draf tanpa mengubah stok, lalu mengembalikan stok ke batch asal saat retur disetujui, dengan penolakan otomatis bila tagihan sudah lunas (Q4).

**Architecture:** `ReturPasienService` menyelesaikan sumber (resep atau penjualan), menyusun baris per batch dari transaksi asal, dan menyimpan draf tanpa menyentuh stok. `setujui` memeriksa ulang setting, tagihan, dan sisa yang boleh diretur di bawah lock, lalu memanggil `StokService::kembalikan` per batch, mengisi `disetujui_oleh`, dan memancarkan `ReturPasienDisetujui` setelah commit. Controller tipis memakai FormRequest dan middleware `izin:apotek.retur_pasien`; UI memakai alur bertahap pasien → sumber → rincian batch, tanpa JS baru selain pencarian pasien.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.8; `docs/business-rules.md` §8.4; `docs/decisions.md` Q4; `docs/database.md` (`apt_retur_pasien`, `apt_retur_pasien_detail`).

## Global Constraints

- Tanpa package baru, tanpa migration atau perubahan skema. Semua kolom sudah ada.
- Logika bisnis di `app/Services/Apotek/ReturPasienService.php`. Controller hanya validasi, panggil service, kembalikan view/redirect.
- Stok hanya berubah lewat `StokService::kembalikan($batch, $jumlah, 'retur_pasien', $retur, $oleh)`, dan hanya saat `setujui`. Draf tidak menyentuh stok.
- Sumber retur hanya dua: `resep` yang berstatus `diserahkan`, atau `penjualan_umum` yang memiliki `pasien_id` dan status `menunggu_bayar` atau `lunas`.
- Setting `retur_pasien_diizinkan` harus bernilai `1`. Nilai kosong atau selain `1` berarti ditolak.
- Tagihan sumber yang sudah `lunas` atau sudah memiliki pembayaran ditolak (Q4). Bila belum ada tagihan, retur tetap boleh.
- Jumlah retur per batch tidak boleh melebihi jumlah yang dijual/diserahkan dikurangi retur yang sudah disetujui. Aturan ini dicek saat draf dibuat dan dicek ulang di bawah lock saat disetujui.
- Detail retur satu baris per batch. Batas retur dihitung per batch, bukan per item resep, karena skema detail tidak menyimpan referensi item.
- `nilai_kembali = jumlah retur × harga jual satuan snapshot sumber`; `total_pengembalian = Σ nilai_kembali`. Nilai ini hanya dicatat untuk Fase 6; jangan mengubah `bil_tagihan` di 5.8.
- Konfirmasi obat belum dibuka/rusak adalah checkbox wajib `obat_utuh` di form. Tidak ada kolom baru; konfirmasi dicatat di `sys_log_aktivitas` saat persetujuan.
- Setelah commit persetujuan, pancarkan `ReturPasienDisetujui` (`ShouldDispatchAfterCommit`). Belum ada listener; Fase 6 yang akan menyesuaikan tagihan.
- Bahasa UI dan pesan error: Indonesia. Tanpa em dash di teks yang ditulis.
- Nama fungsi helper tes harus unik karena fungsi Pest bersifat global: pakai `buatObatReturPasien`, `buatPenerimaanReturPasien`, `buatBatchReturPasien`, `buatResepReturPasien`, `buatPenjualanReturPasien`, `buatTagihanLunasReturPasien`, `buatObatReturPasienUi`, dan seterusnya.
- Tes dijalankan dengan `php vendor/bin/pest`, bukan `php artisan test`.
- Pint hanya pada file yang diubah.

## Review Focus

1. Tagihan yang sudah lunas: ditolak saat draf dibuat dan ditolak lagi saat disetujui bila status berubah di antara keduanya.
2. Dua retur untuk sumber dan batch yang sama: total yang disetujui tidak boleh melebihi jumlah yang dijual/diserahkan.
3. Persetujuan kedua kali: ditolak, stok tidak bertambah dua kali.
4. Stok kembali ke batch asal, bukan FEFO, dan hanya bertambah saat disetujui.
5. Setting nonaktif, pasien tidak cocok dengan sumber, atau batch bukan bagian dari sumber: ditolak sebelum header tersimpan.

Setiap butir mendapat tes di Task 1 atau Task 2.

## Asumsi dan keputusan

1. Sumber retur mendukung resep `diserahkan` dan penjualan umum berpasien (dikonfirmasi pemilik 30 Nov 2026). Penjualan tanpa pasien tidak dapat diretur lewat menu ini.
2. Stok kembali saat `setujui`, bukan saat draf dibuat. Draf dapat disimpan berkali-kali? Tidak; 5.8 hanya membuat draf lalu menyetujui. Tidak ada fitur ubah atau hapus draf di 5.8.
3. Persetujuan dilakukan oleh pengguna dengan izin `apotek.retur_pasien,ubah`. Tidak ada pemisahan pembuat dan penyetuju.
4. Retur resep racikan memakai baris `apt_pengeluaran_resep` per bahan. Stok bahan kembali ke batch asal. Skema tidak menyimpan referensi item, jadi batas retur dihitung per batch.
5. Harga sumber diambil dari snapshot: `apt_pengeluaran_resep.harga_jual_satuan` untuk resep, `apt_penjualan_umum_detail.harga_satuan` untuk penjualan. Bila satu batch punya beberapa baris, harga rata-rata tertimbang dipakai.
6. Nomor `RP-YYYYMMDD-NNNN` lewat `sys_pengaturan` kunci `no_retur_pasien_terakhir`, pola `PenjualanUmumService::nomorPenjualan`.
7. Izin: `lihat` untuk index/show, `tambah` untuk create/store, `ubah` untuk setujui. Apoteker sudah punya `LTU`.
8. Pencarian pasien memakai ulang endpoint `penjualan-umum.cari-pasien`. Apoteker punya izin `apotek.penjualan,tambah`; role kustom dengan hanya `retur_pasien` perlu izin tambahan atau endpoint baru di masa depan.
9. Daftar sumber per pasien dibatasi 50 dokumen terbaru per jenis. Tidak ada pencarian sumber lanjutan di 5.8.
10. Tidak ada event SATUSEHAT, job, atau perubahan status kunjungan di 5.8.

## File Structure

- Create `app/Services/Apotek/ReturPasienService.php`: sumber, draf, persetujuan, pengembalian stok.
- Create `app/Events/ReturPasienDisetujui.php`: titik panggil Fase 6.
- Create `app/Http/Requests/Apotek/SimpanReturPasienRequest.php`: validasi form.
- Create `app/Http/Controllers/Apotek/ReturPasienController.php`: index, create, store, show, setujui.
- Modify `routes/apotek.php`: lima route retur pasien.
- Create `resources/views/apotek/retur-pasien/index.blade.php`: daftar retur.
- Create `resources/views/apotek/retur-pasien/create.blade.php`: alur pasien → sumber → rincian.
- Create `resources/views/apotek/retur-pasien/show.blade.php`: detail + tombol setujui.
- Create `tests/Feature/ReturPasienServiceTest.php`: tes inti service.
- Create `tests/Feature/ReturPasienUiTest.php`: tes UI, validasi, izin.
- Modify `docs/roadmap.md`: status 5.8.

---

### Task 1: Draf retur pasien dan pembacaan sumber

**Files:**
- Create: `app/Services/Apotek/ReturPasienService.php`
- Create: `tests/Feature/ReturPasienServiceTest.php`

**Interfaces:**
- Consumes:
  - `StokService::kembalikan(StokBatch $batch, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null): MutasiStok`
  - Model: `Resep`, `ResepItem`, `PengeluaranResep`, `PenjualanUmum`, `PenjualanUmumDetail`, `ReturPasien`, `ReturPasienDetail`, `Tagihan`.
- Produces:
  - `ReturPasienService::simpan(array $data, User $oleh): ReturPasien`
  - `ReturPasienService::sumber(Pasien $pasien, string $tipe, int $id): array{sumber: Resep|PenjualanUmum, baris: Collection}`
  - Bentuk `$data`: `['pasien_id' => int, 'sumber_tipe' => 'resep'|'penjualan', 'sumber_id' => int, 'alasan' => string, 'tanggal' => string, 'obat_utuh' => bool, 'detail' => [['stok_batch_id' => int, 'jumlah' => string], ...]]`
  - Status awal: `disetujui_oleh = null`, aksi log `tambah_retur_pasien`.

**Import tes:** `App\Models\Apotek\MutasiStok`, `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\PengeluaranResep`, `App\Models\Apotek\PenjualanUmum`, `App\Models\Apotek\ReturPasien`, `App\Models\Apotek\StokBatch`, `App\Models\Billing\Tagihan`, `App\Models\Erm\Pemeriksaan`, `App\Models\Erm\Resep`, `App\Models\Erm\ResepItem`, `App\Models\Master\Dokter`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Pasien`, `App\Models\Master\Poli`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\Registrasi\Kunjungan`, `App\Models\Sys\LogAktivitas`, `App\Models\Sys\Pengaturan`, `App\Models\User`, `App\Services\Apotek\PenjualanUmumService`, `App\Services\Apotek\ReturPasienService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

**Helper tes:** Tambahkan `uses(RefreshDatabase::class);` dan `beforeEach` yang menjalankan `Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '1']);`.

```php
function buatObatReturPasien(): Obat
{
    $kategori = KategoriObat::firstOrCreate(['nama' => 'Umum']);
    $satuan = Satuan::firstOrCreate(['nama' => 'tablet']);

    return Obat::create([
        'kode' => 'OBT-'.Str::upper(Str::random(6)),
        'nama' => 'Paracetamol',
        'kategori_obat_id' => $kategori->id,
        'satuan_id' => $satuan->id,
        'golongan' => 'bebas',
        'margin_persen' => '20.00',
        'aktif' => true,
    ]);
}

function buatBatchReturPasien(Obat $obat, string $jumlah, ?string $kedaluwarsa = null): StokBatch
{
    $supplier = Supplier::firstOrCreate(['nama' => 'Supplier Uji']);
    $penerimaan = Penerimaan::create([
        'no_faktur' => 'F-'.Str::upper(Str::random(8)),
        'supplier_id' => $supplier->id,
        'tanggal_faktur' => today(),
        'tanggal_terima' => today(),
        'total' => '0',
    ]);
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

function buatResepReturPasien(Pasien $pasien, array $baris): Resep
{
    $poli = Poli::factory()->create();
    $dokter = Dokter::factory()->create(['poli_id' => $poli->id]);
    $kunjungan = Kunjungan::create([
        'no_kunjungan' => 'KJ-'.Str::upper(Str::random(8)),
        'pasien_id' => $pasien->id,
        'tanggal_kunjungan' => today(),
        'jenis_kunjungan' => 'poli',
        'status' => 'farmasi',
        'waktu_datang' => now(),
        'dibuat_oleh' => User::factory()->create()->id,
    ]);
    $pemeriksaan = Pemeriksaan::create([
        'kunjungan_id' => $kunjungan->id,
        'poli_id' => $poli->id,
        'dokter_id' => $dokter->id,
    ]);
    $resep = Resep::create([
        'pemeriksaan_id' => $pemeriksaan->id,
        'dokter_id' => $dokter->id,
        'no_resep' => 'R-'.Str::upper(Str::random(8)),
        'status' => 'diserahkan',
    ]);

    foreach ($baris as $item) {
        $resepItem = ResepItem::create([
            'resep_id' => $resep->id,
            'jenis' => 'reguler',
            'obat_id' => $item['obat']->id,
            'jumlah' => $item['jumlah'],
        ]);
        PengeluaranResep::create([
            'resep_item_id' => $resepItem->id,
            'obat_id' => $item['obat']->id,
            'stok_batch_id' => $item['batch']->id,
            'jumlah' => $item['jumlah'],
            'harga_jual_satuan' => $item['harga'],
        ]);
    }

    return $resep->fresh(['pemeriksaan.kunjungan']);
}

function buatPenjualanReturPasien(Pasien $pasien, User $user, Obat $obat, StokBatch $batch, string $jumlah): PenjualanUmum
{
    return app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => $jumlah]],
    ], $user);
}

function buatTagihanLunasReturPasien(Resep|PenjualanUmum $sumber): Tagihan
{
    return Tagihan::create([
        'no_tagihan' => 'TG-'.Str::upper(Str::random(8)),
        'kunjungan_id' => $sumber instanceof Resep ? $sumber->pemeriksaan->kunjungan_id : null,
        'penjualan_umum_id' => $sumber instanceof PenjualanUmum ? $sumber->id : null,
        'jenis' => 'farmasi',
        'subtotal' => '0',
        'diskon' => '0',
        'total' => '0',
        'status' => 'lunas',
    ]);
}

function dataReturPasien(Pasien $pasien, string $tipe, int $id, array $detail, array $ganti = []): array
{
    return $ganti + [
        'pasien_id' => $pasien->id,
        'sumber_tipe' => $tipe,
        'sumber_id' => $id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => $detail,
    ];
}
```

- [ ] **Step 1: Tulis tes gagal untuk draf dan sumber**

```php
test('pengaturan nonaktif menolak pembuatan retur', function () {
    Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '0']);
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '12000']]);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'tidak diizinkan');

    expect(ReturPasien::count())->toBe(0);
});

test('simpan membuat draf penjualan tanpa menambah stok dan menghitung nilai kembali', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($retur->disetujui_oleh)->toBeNull()
        ->and($retur->no_retur)->toMatch('/^RP-\d{8}-\d{4}$/')
        ->and($retur->pasien_id)->toBe($pasien->id)
        ->and($retur->penjualan_id)->toBe($penjualan->id)
        ->and($retur->resep_id)->toBeNull()
        ->and($retur->returPasienDetail()->count())->toBe(1)
        ->and((float) $retur->returPasienDetail()->firstOrFail()->nilai_kembali)->toBe(24000.0)
        ->and((float) $retur->total_pengembalian)->toBe(24000.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'tambah_retur_pasien')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('retur resep membaca batch dan harga dari pengeluaran resep', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $batch->update(['jumlah_sisa' => '0']);
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '15000']]);

    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    expect($retur->resep_id)->toBe($resep->id)
        ->and($retur->penjualan_id)->toBeNull()
        ->and((float) $retur->total_pengembalian)->toBe(45000.0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(0.0);
});

test('jumlah melebihi sumber ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'melebihi');

    expect(ReturPasien::count())->toBe(0);
});

test('pasien atau sumber yang tidak cocok ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $lain = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($lain, $user, $obat, $batch, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturPasien::count())->toBe(0);
});

test('tagihan lunas menolak pembuatan retur', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    buatTagihanLunasReturPasien($penjualan);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'lunas');

    expect(ReturPasien::count())->toBe(0);
});

test('tagihan lunas pada resep menolak pembuatan retur', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '4', 'harga' => '12000']]);
    buatTagihanLunasReturPasien($resep);

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'lunas');

    expect(ReturPasien::count())->toBe(0);
});

test('batch dari sumber lain ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obatA = buatObatReturPasien();
    $obatB = buatObatReturPasien();
    $batchA = buatBatchReturPasien($obatA, '10');
    $batchB = buatBatchReturPasien($obatB, '10');
    $penjualanA = buatPenjualanReturPasien($pasien, $user, $obatA, $batchA, '2');
    buatPenjualanReturPasien($pasien, $user, $obatB, $batchB, '2');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualanA->id, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '1'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sumber');

    expect(ReturPasien::count())->toBe(0);
});

test('batch yang sama dua kali ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user))->toThrow(InvalidArgumentException::class, 'sama');

    expect(ReturPasien::count())->toBe(0);
});

test('obat yang belum dikonfirmasi utuh ditolak', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    expect(fn () => app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ], ['obat_utuh' => false]), $user))->toThrow(InvalidArgumentException::class);

    expect(ReturPasien::count())->toBe(0);
});

test('dua draf di hari yang sama mendapat nomor berurutan', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    $pertama = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '1'],
    ]), $user);
    $kedua = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    expect($pertama->no_retur)->toMatch('/^RP-\d{8}-0001$/')
        ->and($kedua->no_retur)->toMatch('/^RP-\d{8}-0002$/');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturPasienServiceTest.php --compact`
Expected: FAIL, class `ReturPasienService` belum ada.

- [ ] **Step 3: Implementasi `simpan`, `sumber`, dan `nomorRetur`**

`simpan` di dalam `DB::transaction`:

1. `pastikanDiizinkan()`: `Pengaturan::where('kunci', 'retur_pasien_diizinkan')->value('nilai') === '1'`; jika tidak, lempar `InvalidArgumentException('Retur obat dari pasien tidak diizinkan.')`.
2. Bila `empty($data['obat_utuh'])`, lempar `InvalidArgumentException('Retur hanya untuk obat yang belum dibuka atau tidak rusak.')`.
3. `$pasien = Pasien::findOrFail($data['pasien_id'])`.
4. `$hasil = $this->sumber($pasien, $data['sumber_tipe'], (int) $data['sumber_id'])`; `$sumber = $hasil['sumber']`; `$barisSumber = $hasil['baris']->keyBy('stok_batch_id')`.
5. `$this->pastikanTagihanBelumLunas($sumber)`.
6. Saring detail: `jumlah` tidak kosong dan `bccomp > 0`. Bila kosong, lempar `InvalidArgumentException('Pilih minimal satu batch dengan jumlah lebih dari nol.')`. Bila `stok_batch_id` muncul lebih dari sekali, lempar `InvalidArgumentException('Batch yang sama tidak boleh muncul lebih dari sekali dalam satu retur.')`.
7. Untuk tiap baris: ambil `$barisSumber->get($stok_batch_id)`; bila tidak ada, lempar `InvalidArgumentException('Batch bukan bagian dari sumber retur.')`; bila `bccomp($jumlah, (string) $baris['tersedia'], 2) > 0`, lempar `InvalidArgumentException("Jumlah retur {$baris['obat']->nama} melebihi jumlah yang dapat diretur.")`.
8. Buat header: `no_retur` dari `nomorRetur()`, `pasien_id`, `resep_id` = sumber resep?->id, `penjualan_id` = sumber penjualan?->id, `alasan`, `tanggal`, `total_pengembalian` = `'0'`, `disetujui_oleh` = null.
9. Per baris: `nilai_kembali = number_format(round((float) bcmul($jumlah, (string) $baris['harga_satuan'], 6), 2), 2, '.', '')`; buat `ReturPasienDetail` dengan `obat_id` = `$baris['obat']->id`, `stok_batch_id`, `jumlah`, `nilai_kembali`; akumulasi total dengan `bcadd`.
10. `$retur->update(['total_pengembalian' => $total])`.
11. `LogAktivitas::catat($oleh, 'tambah_retur_pasien', 'apt_retur_pasien', $retur->id, ['no_retur' => $retur->no_retur, 'total_pengembalian' => $total])`.
12. `return $retur->refresh()`.

`sumber(Pasien $pasien, string $tipe, int $id): array`:

- `resep`: `Resep::with('pemeriksaan.kunjungan')->whereKey($id)->where('status', 'diserahkan')->whereHas('pemeriksaan.kunjungan', fn ($q) => $q->where('pasien_id', $pasien->id))->first()`; bila null, lempar `InvalidArgumentException('Resep tidak ditemukan untuk pasien ini atau belum diserahkan.')`.
- `penjualan`: `PenjualanUmum::whereKey($id)->where('pasien_id', $pasien->id)->whereIn('status', ['menunggu_bayar', 'lunas'])->first()`; bila null, lempar `InvalidArgumentException('Penjualan tidak ditemukan untuk pasien ini.')`.
- Selain dua nilai, lempar `InvalidArgumentException('Jenis sumber retur tidak dikenal.')`.
- `baris`: panggil `barisSumber($sumber)` yang mengembalikan `Collection` baris per batch dengan bentuk `['stok_batch_id','obat','batch','jumlah_sumber','sudah_retur','tersedia','harga_satuan']`.
  - Resep: ambil `PengeluaranResep::whereHas('resepItem', fn ($q) => $q->where('resep_id', $resep->id))->with(['obat', 'stokBatch'])->get()`, group by `stok_batch_id`; `jumlah_sumber` = Σ jumlah; `nilai_sumber` = Σ (jumlah × harga_jual_satuan); `harga_satuan` = `nilai_sumber ÷ jumlah_sumber` (2 desimal, bcmath).
  - Penjualan: ambil `PenjualanUmumDetail::where('penjualan_id', $penjualan->id)->with(['obat', 'stokBatch'])->get()`, group by `stok_batch_id`; `jumlah_sumber` = Σ jumlah; `harga_satuan` = harga_satuan baris (bila >1 baris, rata-rata tertimbang).
  - `sudah_retur` = Σ `ReturPasienDetail.jumlah` untuk detail yang header-nya memiliki `resep_id`/`penjualan_id` yang sama dan `disetujui_oleh` tidak null, dengan `stok_batch_id` yang sama.
  - `tersedia` = `jumlah_sumber - sudah_retur`, minimal `0` (bcsub, lalu `bccomp`).

`pastikanTagihanBelumLunas(Resep|PenjualanUmum $sumber): void`:

- Resep: `Tagihan::where('kunjungan_id', $sumber->pemeriksaan->kunjungan_id)->where('jenis', 'farmasi')->first()`.
- Penjualan: `Tagihan::where('penjualan_umum_id', $sumber->id)->first()`.
- Bila tagihan ada dan (`status === 'lunas'` atau `pembayaran()->exists()`), lempar `InvalidArgumentException('Tagihan sumber sudah lunas. Retur pasien tidak diizinkan (Q4).')`.

`nomorRetur(): string` menyalin pola `PenjualanUmumService::nomorPenjualan` dengan kunci `no_retur_pasien_terakhir` dan format `RP-%s-%04d`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturPasienServiceTest.php --compact`
Expected: PASS untuk seluruh tes draf.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturPasienService.php tests/Feature/ReturPasienServiceTest.php`

```bash
git add app/Services/Apotek/ReturPasienService.php tests/Feature/ReturPasienServiceTest.php
git commit -m "feat: draf retur pasien dari resep dan penjualan"
```

---

### Task 2: Persetujuan, pengembalian stok, dan event

**Files:**
- Modify: `app/Services/Apotek/ReturPasienService.php`
- Create: `app/Events/ReturPasienDisetujui.php`
- Modify: `tests/Feature/ReturPasienServiceTest.php`

**Interfaces:**
- Produces:
  - `ReturPasienService::setujui(ReturPasien $retur, User $oleh): ReturPasien`
  - `ReturPasienDisetujui` dengan properti publik `ReturPasien $retur`, `implements ShouldDispatchAfterCommit`.
  - Aksi log `setujui_retur_pasien`.

- [ ] **Step 1: Tulis tes gagal untuk persetujuan**

```php
test('setujui menambah stok ke batch asal dan mengisi penyetuju', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    $retur = app(ReturPasienService::class)->setujui($retur, $user);

    expect($retur->disetujui_oleh)->toBe($user->id)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->where('referensi_tipe', 'apt_retur_pasien')->where('referensi_id', $retur->id)->exists())->toBeTrue()
        ->and(LogAktivitas::where('aksi', 'setujui_retur_pasien')->where('data_id', $retur->id)->exists())->toBeTrue();
});

test('setujui menolak tagihan yang menjadi lunas setelah draf', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);
    buatTagihanLunasReturPasien($penjualan);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'lunas');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(0);
});

test('stok kembali ke batch asal untuk sumber resep', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $batch->update(['jumlah_sisa' => '0']);
    $resep = buatResepReturPasien($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '10', 'harga' => '15000']]);
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'resep', $resep->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(3.0)
        ->and((float) MutasiStok::where('stok_batch_id', $batch->id)->where('jenis_mutasi', 'retur_pasien')->sole()->jumlah)->toBe(3.0);
});

test('setujui menolak bila jumlah retur melebihi sisa setelah retur lain disetujui', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');

    // Dua draf dibuat sebelum ada yang disetujui.
    $pertama = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '3'],
    ]), $user);
    $kedua = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($pertama, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($kedua, $user))
        ->toThrow(InvalidArgumentException::class, 'melebihi');

    expect($kedua->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(9.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1);
});

test('setujui kedua kali ditolak dan stok tidak bertambah dua kali', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);
    app(ReturPasienService::class)->setujui($retur, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->count())->toBe(1);
});

test('persetujuan gagal pada baris kedua tidak menambah stok baris pertama', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obatA = buatObatReturPasien();
    $obatB = buatObatReturPasien();
    $batchA = buatBatchReturPasien($obatA, '10');
    $batchB = buatBatchReturPasien($obatB, '10');
    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [
            ['obat_id' => $obatA->id, 'jumlah' => '2'],
            ['obat_id' => $obatB->id, 'jumlah' => '2'],
        ],
    ], $user);
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batchA->id, 'jumlah' => '1'],
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);

    // Retur lain menghabiskan jatah batch B setelah draf dibuat.
    $pesaing = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batchB->id, 'jumlah' => '2'],
    ]), $user);
    app(ReturPasienService::class)->setujui($pesaing, $user);

    expect(fn () => app(ReturPasienService::class)->setujui($retur, $user))
        ->toThrow(InvalidArgumentException::class, 'melebihi');

    expect($retur->fresh()->disetujui_oleh)->toBeNull()
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(8.0)
        ->and((float) $batchB->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::where('jenis_mutasi', 'retur_pasien')->where('referensi_id', $retur->id)->count())->toBe(0);
});

test('event ReturPasienDisetujui terpancar setelah commit', function () {
    Event::fake([ReturPasienDisetujui::class]);
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasien();
    $batch = buatBatchReturPasien($obat, '10');
    $penjualan = buatPenjualanReturPasien($pasien, $user, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan(dataReturPasien($pasien, 'penjualan', $penjualan->id, [
        ['stok_batch_id' => $batch->id, 'jumlah' => '2'],
    ]), $user);

    app(ReturPasienService::class)->setujui($retur, $user);

    Event::assertDispatched(ReturPasienDisetujui::class, fn ($event) => $event->retur->id === $retur->id);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturPasienServiceTest.php --compact`
Expected: FAIL, method `setujui` belum ada.

- [ ] **Step 3: Implementasi `setujui` dan event**

`setujui` di dalam `DB::transaction`:

1. `$terkunci = ReturPasien::whereKey($retur->id)->lockForUpdate()->firstOrFail()`.
2. Bila `$terkunci->disetujui_oleh !== null`, lempar `InvalidArgumentException('Retur pasien sudah disetujui.')`.
3. `pastikanDiizinkan()`.
4. Tentukan sumber dari header: `resep_id` → `Resep::with('pemeriksaan.kunjungan')->findOrFail`; `penjualan_id` → `PenjualanUmum::findOrFail`; bila keduanya null, lempar. Untuk resep, tolak bila status bukan `diserahkan`; untuk penjualan, tolak bila status bukan `menunggu_bayar` atau `lunas`.
5. `pastikanTagihanBelumLunas($sumber)`.
6. `$barisSumber = $this->barisSumber($sumber)->keyBy('stok_batch_id')`.
7. Muat detail retur; untuk tiap detail: cari baris sumber; bila tidak ada, lempar; bila `bccomp((string) $detail->jumlah, (string) $baris['tersedia'], 2) > 0`, lempar `InvalidArgumentException("Jumlah retur {$baris['obat']->nama} melebihi jumlah yang dapat diretur.")`.
8. Per detail: `$this->stok->kembalikan($baris['batch'], (string) $detail->jumlah, 'retur_pasien', $terkunci, $oleh)`.
9. `$terkunci->update(['disetujui_oleh' => $oleh->id])`.
10. `LogAktivitas::catat($oleh, 'setujui_retur_pasien', 'apt_retur_pasien', $terkunci->id, ['no_retur' => $terkunci->no_retur])`.
11. `ReturPasienDisetujui::dispatch($terkunci->refresh())`.
12. `return $terkunci->refresh()`.

Catatan: `barisSumber` menghitung `sudah_retur` hanya dari retur yang `disetujui_oleh` tidak null. Saat persetujuan retur ini, retur tersebut belum dihitung, sehingga `tersedia` masih benar. Setelah stok dikembalikan, status disetujui disimpan; retur berikutnya akan melihatnya.

Event:

```php
<?php

namespace App\Events;

use App\Models\Apotek\ReturPasien;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ReturPasienDisetujui implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(public ReturPasien $retur) {}
}
```

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturPasienServiceTest.php --compact`
Expected: PASS seluruh tes.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturPasienService.php app/Events/ReturPasienDisetujui.php tests/Feature/ReturPasienServiceTest.php`

```bash
git add app/Services/Apotek/ReturPasienService.php app/Events/ReturPasienDisetujui.php tests/Feature/ReturPasienServiceTest.php
git commit -m "feat: setujui retur pasien dan kembalikan stok batch asal"
```

---

### Task 3: FormRequest, controller, route, index, dan alur create

**Files:**
- Create: `app/Http/Requests/Apotek/SimpanReturPasienRequest.php`
- Create: `app/Http/Controllers/Apotek/ReturPasienController.php`
- Modify: `routes/apotek.php`
- Create: `resources/views/apotek/retur-pasien/index.blade.php`
- Create: `resources/views/apotek/retur-pasien/create.blade.php`
- Test: `tests/Feature/ReturPasienUiTest.php`

**Interfaces:**
- Consumes: `ReturPasienService::simpan(array, User): ReturPasien`, `ReturPasienService::sumber(Pasien, string, int): array`.
- Produces route names: `retur-pasien.index`, `retur-pasien.create`, `retur-pasien.store`, `retur-pasien.show`, `retur-pasien.setujui`.

- [ ] **Step 1: Tulis tes UI gagal**

**Import tes:** `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\PengeluaranResep`, `App\Models\Apotek\PenjualanUmum`, `App\Models\Apotek\ReturPasien`, `App\Models\Apotek\StokBatch`, `App\Models\Billing\Tagihan`, `App\Models\Erm\Pemeriksaan`, `App\Models\Erm\Resep`, `App\Models\Erm\ResepItem`, `App\Models\Master\Dokter`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Pasien`, `App\Models\Master\Poli`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\Registrasi\Kunjungan`, `App\Models\Sys\Pengaturan`, `App\Models\User`, `App\Services\Apotek\PenjualanUmumService`, `App\Services\Apotek\ReturPasienService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

Helper khusus file ini: `buatObatReturPasienUi()`, `buatBatchReturPasienUi()`, `buatResepReturPasienUi()`, `buatPenjualanReturPasienUi()`, dengan isi sama seperti Task 1. Tambahkan `beforeEach` yang menjalankan `$this->withoutVite()` dan `Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '1']);` agar setiap tes dimulai dengan retur aktif.

```php
test('apoteker dapat membuka daftar dan form retur pasien', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Aminah']);

    $this->actingAs($apoteker)->get(route('retur-pasien.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('retur-pasien.create'))->assertOk();

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id]))
        ->assertOk()
        ->assertSee('Siti Aminah');
});

test('form menampilkan sumber resep dan penjualan milik pasien', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $resep = buatResepReturPasienUi($pasien, [['obat' => $obat, 'batch' => $batch, 'jumlah' => '4', 'harga' => '12000']]);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id, 'sumber_tipe' => 'resep']))
        ->assertOk()
        ->assertSee($resep->no_resep);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.create', ['pasien_id' => $pasien->id, 'sumber_tipe' => 'penjualan']))
        ->assertOk()
        ->assertSee($penjualan->no_penjualan);
});

test('store menyimpan draf tanpa menambah stok dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');

    $response = $this->actingAs($apoteker)->post(route('retur-pasien.store'), [
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => '1',
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ]);

    $retur = ReturPasien::firstOrFail();

    $response->assertRedirect(route('retur-pasien.show', $retur));
    expect($retur->disetujui_oleh)->toBeNull()
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(6.0);
});

test('pengaturan nonaktif menampilkan error dan tidak menyimpan', function () {
    Pengaturan::updateOrCreate(['kunci' => 'retur_pasien_diizinkan'], ['nilai' => '0']);
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');

    $this->actingAs($apoteker)
        ->from(route('retur-pasien.create', ['pasien_id' => $pasien->id]))
        ->post(route('retur-pasien.store'), [
            'pasien_id' => $pasien->id,
            'sumber_tipe' => 'penjualan',
            'sumber_id' => $penjualan->id,
            'alasan' => 'Obat tidak cocok',
            'tanggal' => today()->toDateString(),
            'obat_utuh' => '1',
            'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
        ])
        ->assertSessionHasErrors('retur');

    expect(ReturPasien::count())->toBe(0);
});

test('pengguna tanpa izin retur pasien ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('retur-pasien.index'))->assertForbidden();
    $this->actingAs($user)->post(route('retur-pasien.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuat retur', function () {
    $user = penggunaHanyaLihat('apotek.retur_pasien');

    $this->actingAs($user)->get(route('retur-pasien.index'))->assertOk();
    $this->actingAs($user)->get(route('retur-pasien.create'))->assertForbidden();
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturPasienUiTest.php --compact`
Expected: FAIL, route `retur-pasien.index` belum terdaftar.

- [ ] **Step 3: Buat `SimpanReturPasienRequest`**

```php
public function authorize(): bool
{
    return true;
}

public function rules(): array
{
    return [
        'pasien_id' => ['required', 'integer', 'exists:mtr_pasien,id'],
        'sumber_tipe' => ['required', 'in:resep,penjualan'],
        'sumber_id' => ['required', 'integer'],
        'alasan' => ['required', 'string', 'max:255'],
        'tanggal' => ['required', 'date'],
        'obat_utuh' => ['accepted'],
        'detail' => ['required', 'array', 'min:1'],
        'detail.*.stok_batch_id' => ['required', 'integer', 'exists:apt_stok_batch,id'],
        'detail.*.jumlah' => ['nullable', 'numeric', 'gt:0', 'decimal:0,2'],
    ];
}
```

- [ ] **Step 4: Buat controller**

`ReturPasienController extends Controller implements HasMiddleware`:

- `middleware()`: `izin:apotek.retur_pasien,lihat` untuk `index` dan `show`; `izin:apotek.retur_pasien,tambah` untuk `create` dan `store`; `izin:apotek.retur_pasien,ubah` untuk `setujui`.
- `index()`: `ReturPasien::with(['pasien', 'resep', 'penjualan'])->latest('tanggal')->latest('id')->paginate(20)`.
- `create(Request $request)`: 
  - `$pasien = $request->filled('pasien_id') ? Pasien::findOrFail($request->integer('pasien_id')) : null;`
  - `$sumberTipe = in_array($request->query('sumber_tipe'), ['resep', 'penjualan'], true) ? $request->query('sumber_tipe') : 'resep';`
  - Bila `$pasien`: `$daftarSumber = $this->daftarSumber($pasien, $sumberTipe)` (private controller method): untuk resep, `Resep::with('pemeriksaan.kunjungan')->where('status', 'diserahkan')->whereHas('pemeriksaan.kunjungan', fn ($q) => $q->where('pasien_id', $pasien->id))->latest('id')->limit(50)->get()`; untuk penjualan, `PenjualanUmum::where('pasien_id', $pasien->id)->whereIn('status', ['menunggu_bayar', 'lunas'])->latest('id')->limit(50)->get()`.
  - Bila `$request->filled('sumber_id')` dan `$pasien`: `$hasil = app(ReturPasienService::class)->sumber($pasien, $sumberTipe, $request->integer('sumber_id'));` `$sumber = $hasil['sumber'];` `$baris = $hasil['baris']->filter(fn ($baris) => bccomp((string) $baris['tersedia'], '0', 2) > 0)->values();`. Bila `sumber()` melempar `InvalidArgumentException`, redirect ke `retur-pasien.create` dengan `pasien_id` dan `sumber_tipe`, plus `withErrors(['retur' => $e->getMessage()])`.
  - Kirim ke view: `pasien`, `sumberTipe`, `daftarSumber`, `sumber`, `baris`.
- `store(SimpanReturPasienRequest $request, ReturPasienService $layanan)`: panggil `simpan($request->validated(), $request->user())`; tangkap `InvalidArgumentException|StokTidakCukupException`, kembali ke create dengan `pasien_id`/`sumber_tipe`/`sumber_id` + `withErrors(['retur' => $e->getMessage()])->withInput()`; sukses redirect show + `sukses`.
- `show(ReturPasien $retur)`: load `pasien`, `resep`, `penjualan`, `penyetuju`, `returPasienDetail.obat`, `returPasienDetail.stokBatch`.
- `setujui(ReturPasien $retur, ReturPasienService $layanan, Request $request)`: `abort_unless($retur->disetujui_oleh === null, 403, 'Retur sudah disetujui.')`; panggil `setujui`; tangkap; redirect show + `sukses`.

- [ ] **Step 5: Daftarkan route**

Di `routes/apotek.php`, sebelum route `obat/cari`:

```php
Route::get('retur-pasien', [ReturPasienController::class, 'index'])->name('retur-pasien.index');
Route::get('retur-pasien/create', [ReturPasienController::class, 'create'])->name('retur-pasien.create');
Route::post('retur-pasien', [ReturPasienController::class, 'store'])->name('retur-pasien.store');
Route::post('retur-pasien/{retur}/setujui', [ReturPasienController::class, 'setujui'])->name('retur-pasien.setujui');
Route::get('retur-pasien/{retur}', [ReturPasienController::class, 'show'])->name('retur-pasien.show');
```

- [ ] **Step 6: Buat index dan create**

`index.blade.php` meniru `apotek/retur-supplier/index.blade.php`: tombol `Retur Baru` dibungkus `@izin('apotek.retur_pasien', 'tambah')`, tabel kolom No. Retur, Tanggal, Pasien, Sumber, Total Pengembalian, Status, aksi Lihat. Sumber = `resep?->no_resep ?? penjualan?->no_penjualan ?? '-'`. Status = `disetujui_oleh ? 'Disetujui' : 'Draf'`. Empty state "Belum ada retur pasien."

`create.blade.php` alur tiga tahap:

1. Kartu "Pasien": input pencarian pasien dengan hidden `pasien_id` (pola `apotek/penjualan/create`), tombol "Tampilkan Sumber" (GET `retur-pasien.create`). Bila `$pasien` ada, tampilkan nama dan No. RM.
2. Bila `$pasien`: kartu "Sumber Retur": form GET dengan select `sumber_tipe` (Resep / Penjualan Umum) dan select `sumber_id` dari `$daftarSumber`, tombol "Pilih Sumber". Label resep `no_resep - diserahkan_pada`; label penjualan `no_penjualan - tanggal - total`.
3. Bila `$sumber`: form POST ke `retur-pasien.store` dengan hidden `pasien_id`, `sumber_tipe`, `sumber_id`; input `alasan` (textarea/teks max 255), `tanggal` default hari ini, checkbox `obat_utuh` wajib; tabel baris batch: Obat, No. Bets, Kedaluwarsa, Jumlah Sumber, Sudah Diretur, Sisa Dapat Diretur, Jumlah Retur. Tiap baris hidden `stok_batch_id`, input number `detail[index][jumlah]`. Tampilkan `nilai_kembali` dihitung di server? Tidak perlu di form; total dihitung saat simpan. Tombol `Simpan Draf` dan `Batal`.
- Pencarian pasien memakai `route('penjualan-umum.cari-pasien')` dan format label `no_rekam_medis - nama_lengkap`.

- [ ] **Step 7: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturPasienUiTest.php --compact`
Expected: PASS. Tes `store` belum mengikuti redirect, jadi view `show` belum diperlukan.

- [ ] **Step 8: Format dan commit**

Run: `vendor/bin/pint --format agent app/Http/Requests/Apotek/SimpanReturPasienRequest.php app/Http/Controllers/Apotek/ReturPasienController.php routes/apotek.php tests/Feature/ReturPasienUiTest.php`

```bash
git add app/Http/Requests/Apotek/SimpanReturPasienRequest.php app/Http/Controllers/Apotek/ReturPasienController.php routes/apotek.php resources/views/apotek/retur-pasien tests/Feature/ReturPasienUiTest.php
git commit -m "feat: UI alur retur pasien"
```

---

### Task 4: Halaman detail dan aksi setujui

**Files:**
- Create: `resources/views/apotek/retur-pasien/show.blade.php`
- Modify: `tests/Feature/ReturPasienUiTest.php`

**Interfaces:**
- Consumes: route `retur-pasien.show`, relasi `returPasienDetail.obat` dan `returPasienDetail.stokBatch`.

- [ ] **Step 1: Tambah tes gagal**

```php
test('halaman detail menampilkan nomor, sumber, batch, dan tombol setujui', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('retur-pasien.show', $retur))
        ->assertOk()
        ->assertSee($retur->no_retur)
        ->assertSee($penjualan->no_penjualan)
        ->assertSee($batch->nomor_bets)
        ->assertSee('Setujui');
});

test('setujui dari halaman detail menambah stok batch asal', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->post(route('retur-pasien.setujui', $retur))
        ->assertRedirect(route('retur-pasien.show', $retur));

    expect($retur->fresh()->disetujui_oleh)->toBe($apoteker->id)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});

test('retur yang sudah disetujui tidak dapat disetujui lagi', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.retur_pasien']);
    $pasien = Pasien::factory()->create();
    $obat = buatObatReturPasienUi();
    $batch = buatBatchReturPasienUi($obat, '10');
    $penjualan = buatPenjualanReturPasienUi($pasien, $apoteker, $obat, $batch, '4');
    $retur = app(ReturPasienService::class)->simpan([
        'pasien_id' => $pasien->id,
        'sumber_tipe' => 'penjualan',
        'sumber_id' => $penjualan->id,
        'alasan' => 'Obat tidak cocok',
        'tanggal' => today()->toDateString(),
        'obat_utuh' => true,
        'detail' => [['stok_batch_id' => $batch->id, 'jumlah' => '2']],
    ], $apoteker);
    app(ReturPasienService::class)->setujui($retur, $apoteker);

    $this->actingAs($apoteker)->post(route('retur-pasien.setujui', $retur))->assertForbidden();

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(8.0);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ReturPasienUiTest.php --filter="halaman detail" --compact`
Expected: FAIL, view `apotek.retur-pasien.show` tidak ditemukan.

- [ ] **Step 3: Buat view detail**

Kartu ringkasan: No. Retur, Tanggal, Pasien (No. RM + nama), Sumber (resep/penjualan + nomor), Alasan, Total Pengembalian, Status (Draf/Disetujui), Penyetuju bila ada. Kartu rincian: Obat, No. Bets, Kedaluwarsa, Jumlah, Nilai Kembali. Footer total `number_format($retur->total_pengembalian, 0, ',', '.')`. Bila `disetujui_oleh === null`, tampilkan form POST `retur-pasien.setujui` dengan tombol `Setujui` dan konfirmasi `Stok akan dikembalikan ke batch asal. Lanjutkan?`. Bila sudah disetujui, tampilkan nama penyetuju dan tidak ada tombol aksi. Tombol kembali ke index. Tidak ada tombol bayar atau tagihan.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ReturPasienUiTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/views/apotek/retur-pasien/show.blade.php tests/Feature/ReturPasienUiTest.php
git commit -m "feat: halaman detail dan persetujuan retur pasien"
```

---

### Task 5: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `docs/roadmap.md`

- [ ] **Step 1: Tambah status roadmap**

Tambahkan satu baris setelah status 5.7:

```markdown
**Status 30 Nov 2026**: 5.8 retur dari pasien selesai: `ReturPasienService` (sumber resep/penjualan, draf tanpa stok, setujui mengembalikan batch asal, tolak tagihan lunas sesuai Q4, event `ReturPasienDisetujui`), UI daftar/form/detail, izin `apotek.retur_pasien`.
```

- [ ] **Step 2: Jalankan seluruh tes**

Run: `php vendor/bin/pest --compact`
Expected: seluruh tes lulus, termasuk 758 tes lama.

- [ ] **Step 3: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/ReturPasienService.php app/Events/ReturPasienDisetujui.php app/Http/Requests/Apotek/SimpanReturPasienRequest.php app/Http/Controllers/Apotek/ReturPasienController.php routes/apotek.php tests/Feature/ReturPasienServiceTest.php tests/Feature/ReturPasienUiTest.php`

```bash
git add docs/roadmap.md
git commit -m "docs: tandai fase 5.8 retur pasien selesai"
```

---

## Tindak lanjut review (30 Nov 2026)

Review akhir menemukan satu race dan satu celah tes:

- **Persetujuan paralel**: `setujui` sekarang mengunci baris sumber (`resep`/`penjualan`) sebelum menghitung sisa, dan membaca retur yang sudah disetujui dengan locking read. Dua persetujuan untuk sumber yang sama diserialisasi; yang kedua melihat sisa terbaru dan ditolak bila melebihi. Tes konkurensi `ReturPasienConcurrencyTest` menjalankan dua proses dan membuktikan hanya satu yang berhasil.
- **Setting nonaktif saat setujui**: tes baru mematikan setting setelah draf dibuat dan memastikan persetujuan ditolak tanpa perubahan stok.
- **N+1**: total retur per batch diambil dengan satu query terkelompok, bukan satu query per batch.
- **Audit**: konfirmasi `obat_utuh` dicatat di log tambah dan setujui.

---

## Self-Review

- Cakupan spec: setting, dua sumber, konfirmasi obat utuh, stok batch asal, persetujuan, Q4 lunas, titik panggil Fase 6, izin.
- Tidak ada perubahan skema, package baru, atau penulisan tagihan.
- Tipe dan nama konsisten: `simpan`, `setujui`, `sumber(Pasien, string, int): array`.
- Review Focus 1 sampai 5 masing-masing punya tes di Task 1 atau Task 2.
- Stok hanya berubah di `setujui`, bukan di `simpan`.
