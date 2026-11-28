# Penjualan Umum (5.6) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Apoteker dapat menjual obat tanpa resep ke pembeli umum, dengan stok terpotong FEFO, harga jual per batch disnapshot saat penjualan, total dihitung server-side, dan status `menunggu_bayar` tanpa membuat tagihan.

**Architecture:** `PenjualanUmumService::simpan` membungkus satu `DB::transaction`: validasi margin seluruh obat lebih dulu, buat kunjungan `apotek_umum` bila pasien dipilih, buat header penjualan, potong stok per baris lewat `StokService::kurangi` dengan jenis `penjualan_umum`, catat satu detail per batch dengan harga dari `HargaJualService::perBatch`, jumlahkan total dari subtotal baris, pindahkan kunjungan ke `farmasi`, lalu catat log. Controller tipis memakai FormRequest dan middleware `izin:apotek.penjualan`. UI mengikuti pola `apotek/penerimaan` dengan baris dinamis vanilla JS.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.6; `docs/business-rules.md` §8.6, §9; `docs/decisions.md` D47; `docs/database.md` (`apt_penjualan_umum`, `apt_penjualan_umum_detail`, `reg_kunjungan`).

## Global Constraints

- Tanpa package baru, tanpa migration atau perubahan skema. Semua kolom sudah ada.
- Seluruh logika bisnis di `app/Services/Apotek/PenjualanUmumService.php`. Controller hanya validasi, panggil service, kembalikan view/redirect.
- Stok hanya lewat `StokService::kurangi($obat, $jumlah, 'penjualan_umum', $sumber, $oleh)`. Jangan pernah mengubah `jumlah_sisa` langsung.
- Detail penjualan satu baris per batch. `harga_satuan` snapshot dari `HargaJualService::perBatch`. `subtotal = jumlah × harga_satuan` per baris, tanpa rata-rata.
- Uang memakai bcmath string; float hanya untuk pembulatan akhir 2 desimal, pola 5.4/5.5.
- Jangan memanggil `TagihanService` dan jangan membuat `bil_tagihan` di 5.6. Tagihan dibuat Fase 6.
- Satu penjualan = satu transaksi. Satu baris gagal membatalkan seluruh penjualan, termasuk kunjungan dan nomor.
- Bahasa UI dan pesan error: Indonesia. Tanpa em dash di teks yang ditulis.
- Nama fungsi helper tes harus unik karena fungsi Pest bersifat global: pakai `buatObatJual`, `buatBatchJual`, `buatObatJualUi`, `buatBatchJualUi`.
- Tes dijalankan dengan `php vendor/bin/pest`, bukan `php artisan test`.
- Pint hanya pada file yang diubah.

## Review Focus

1. Pembeli tanpa pasien: `nama_pembeli` berisi hanya spasi harus ditolak, bukan tersimpan sebagai pembeli kosong.
2. Obat yang sama muncul di dua baris input: dua kelompok detail, stok terpotong total, dan total sama dengan jumlah kedua baris.
3. Batch kedaluwarsa: tidak boleh dijual walau `jumlah_sisa` besar; penjualan harus gagal dengan `StokTidakCukupException`.
4. Margin kosong pada baris kedua: kunjungan, header, dan stok baris pertama ikut rollback.
5. Nomor penjualan: dua penjualan di hari yang sama tidak bentrok (`PJ-YYYYMMDD-0001`, `-0002`).

Setiap butir mendapat tes di Task 2.

## Asumsi dan keputusan (perlu konfirmasi sebelum eksekusi)

1. `reg_kunjungan.pasien_id` NOT NULL. Karena itu: pasien dipilih → buat kunjungan `apotek_umum`; tanpa pasien → penjualan tanpa kunjungan dengan `nama_pembeli` wajib. Ini sesuai business-rules §8.6 yang mengizinkan "penjualan tanpa kunjungan". Tidak ada perubahan skema.
2. Setelah penjualan tersimpan, kunjungan `apotek_umum` pindah `terdaftar → farmasi` lewat `StatusKunjunganService::pindahkan`. Status `selesai` terjadi di Fase 6 setelah tagihan lunas.
3. Tidak ada fitur ubah atau batal di 5.6. Stok sudah terpotong dan status `menunggu_bayar`. Pembatalan/pengembalian masuk retur (5.9) atau fase lain.
4. UI: satu form dengan baris dinamis, pola `apotek/penerimaan/create` (vanilla JS, tanpa Alpine). Harga tidak diinput; dihitung server-side.
5. Pencarian pasien memakai endpoint JSON baru `penjualan-umum.cari-pasien` (pola `cariObat`), hanya mengembalikan `id`, `no_rekam_medis`, `nama_lengkap`. NIK tidak pernah dikirim.
6. Pencarian obat memakai ulang endpoint `penerimaan.cari-obat`. Apoteker sudah punya izin `apotek.penerimaan,tambah`. Tidak membuat endpoint obat baru.
7. `KunjunganDidaftarkan` dipancarkan seperti `lab_mandiri`. Event sudah `ShouldDispatchAfterCommit`; belum ada listener.
8. Nomor `PJ-YYYYMMDD-NNNN` lewat `sys_pengaturan` kunci `no_penjualan_terakhir`, pola `KunjunganService::buatKunjunganLabMandiri`.
9. Harga: HNA batch × (1 + `ppn_persen` penerimaan / 100) × (1 + `margin_persen` obat / 100). PPN kosong berarti tanpa PPN. Margin kosong melempar `InvalidArgumentException` dengan pesan mengandung `Margin obat`.
10. `nama_pembeli` tetap boleh diisi walau pasien dipilih; bila pasien dipilih dan nama kosong, kolom dibiarkan null.

## File Structure

- Create `app/Services/Apotek/PenjualanUmumService.php`: orkestrasi penjualan.
- Modify `app/Services/Registrasi/KunjunganService.php`: ekstrak pembuat kunjungan sederhana, tambah `buatKunjunganApotekUmum`.
- Create `app/Http/Requests/Apotek/SimpanPenjualanRequest.php`: validasi form.
- Create `app/Http/Controllers/Apotek/PenjualanUmumController.php`: index, create, store, show, cariPasien.
- Modify `routes/apotek.php`: empat route penjualan + route cari pasien.
- Create `resources/views/apotek/penjualan/index.blade.php`: daftar penjualan.
- Create `resources/views/apotek/penjualan/create.blade.php`: form penjualan.
- Create `resources/views/apotek/penjualan/_baris.blade.php`: baris obat dinamis.
- Create `resources/views/apotek/penjualan/show.blade.php`: detail penjualan.
- Create `tests/Feature/KunjunganApotekUmumTest.php`: tes kunjungan.
- Create `tests/Feature/PenjualanUmumServiceTest.php`: tes inti service.
- Create `tests/Feature/PenjualanUmumUiTest.php`: tes UI, validasi, izin.
- Modify `docs/roadmap.md`: status 5.6.

---

### Task 1: Kunjungan `apotek_umum`

**Files:**
- Modify: `app/Services/Registrasi/KunjunganService.php:169-223`
- Test: `tests/Feature/KunjunganApotekUmumTest.php`

**Interfaces:**
- Consumes: `Pasien`, `User`, `Pengaturan`, `Kunjungan`, `KunjunganRiwayatStatus`, `LogAktivitas`, `KunjunganDidaftarkan`.
- Produces:
  - `KunjunganService::buatKunjunganApotekUmum(Pasien $pasien, User $oleh): Kunjungan`
  - `KunjunganService::buatKunjunganLabMandiri(Pasien $pasien, User $oleh): Kunjungan` (signature tetap)

- [ ] **Step 1: Tulis tes gagal**

```php
<?php

use App\Models\Master\Pasien;
use App\Models\Registrasi\KunjunganRiwayatStatus;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use App\Services\Registrasi\KunjunganService;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('buatKunjunganApotekUmum membuat kunjungan jenis apotek_umum', function () {
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(KunjunganService::class)->buatKunjunganApotekUmum($pasien, $user);

    expect($kunjungan->jenis_kunjungan)->toBe('apotek_umum')
        ->and($kunjungan->status)->toBe('terdaftar')
        ->and($kunjungan->pasien_id)->toBe($pasien->id)
        ->and($kunjungan->no_kunjungan)->toMatch('/^KJ-\d{8}-\d{4}$/')
        ->and(KunjunganRiwayatStatus::where('kunjungan_id', $kunjungan->id)->where('status', 'terdaftar')->exists())->toBeTrue()
        ->and(LogAktivitas::where('nama_tabel', 'reg_kunjungan')->where('data_id', $kunjungan->id)->exists())->toBeTrue();
});

test('buatKunjunganLabMandiri tetap berjenis lab_mandiri', function () {
    $pasien = Pasien::factory()->create();
    $user = User::factory()->create();

    $kunjungan = app(KunjunganService::class)->buatKunjunganLabMandiri($pasien, $user);

    expect($kunjungan->jenis_kunjungan)->toBe('lab_mandiri');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/KunjunganApotekUmumTest.php --compact`
Expected: FAIL, method `buatKunjunganApotekUmum` belum ada.

- [ ] **Step 3: Ekstrak dan tambah method**

Pindahkan isi `buatKunjunganLabMandiri` ke method privat `buatKunjunganSederhana(Pasien $pasien, string $jenis, User $oleh): Kunjungan`. Ganti literal `'lab_mandiri'` pada `jenis_kunjungan` dan pada array log menjadi `$jenis`. Dua method publik menjadi satu baris pemanggil:

```php
public function buatKunjunganLabMandiri(Pasien $pasien, User $oleh): Kunjungan
{
    return $this->buatKunjunganSederhana($pasien, 'lab_mandiri', $oleh);
}

public function buatKunjunganApotekUmum(Pasien $pasien, User $oleh): Kunjungan
{
    return $this->buatKunjunganSederhana($pasien, 'apotek_umum', $oleh);
}
```

Jangan mengubah `buatKunjunganPoli`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/KunjunganApotekUmumTest.php tests/Feature/LabMandiriServiceTest.php --compact`
Expected: PASS. Tes lab mandiri membuktikan refactor tidak merusak jalur lama.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Registrasi/KunjunganService.php tests/Feature/KunjunganApotekUmumTest.php`

```bash
git add app/Services/Registrasi/KunjunganService.php tests/Feature/KunjunganApotekUmumTest.php
git commit -m "feat: buat kunjungan apotek_umum"
```

---

### Task 2: `PenjualanUmumService`

**Files:**
- Create: `app/Services/Apotek/PenjualanUmumService.php`
- Create: `tests/Feature/PenjualanUmumServiceTest.php`

**Interfaces:**
- Consumes:
  - `StokService::kurangi(Obat $obat, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh = null, ?StokBatch $batchTertentu = null): array<int, string>` dengan `$jenisMutasi = 'penjualan_umum'`.
  - `HargaJualService::perBatch(StokBatch $batch, Obat $obat): string`, batch harus memuat relasi `penerimaanDetail.penerimaan`.
  - `KunjunganService::buatKunjunganApotekUmum(Pasien $pasien, User $oleh): Kunjungan`
  - `StatusKunjunganService::pindahkan(Kunjungan $kunjungan, string $status, User $oleh, ?string $alasan = null): Kunjungan`
- Produces:
  - `PenjualanUmumService::simpan(array $data, User $oleh): PenjualanUmum`
  - Bentuk `$data`: `['pasien_id' => int|null, 'nama_pembeli' => string|null, 'detail' => [['obat_id' => int, 'jumlah' => string], ...]]`
  - Nilai tetap: status header `menunggu_bayar`, jenis mutasi `penjualan_umum`, aksi log `jual_obat`.

**Import tes:** `App\Models\Apotek\MutasiStok`, `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\PenjualanUmum`, `App\Models\Apotek\PenjualanUmumDetail`, `App\Models\Apotek\StokBatch`, `App\Models\Billing\Tagihan`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Pasien`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Models\Registrasi\Kunjungan`, `App\Models\User`, `App\Services\Apotek\Exceptions\StokTidakCukupException`, `App\Services\Apotek\PenjualanUmumService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

**Helper tes (salin pola dari `tests/Feature/ResepApotekServiceTest.php`, ganti nama):**

```php
function buatObatJual(?string $margin = '20.00'): Obat
function buatBatchJual(Obat $obat, string $jumlah, string $hna, ?string $ppn = null, ?string $kedaluwarsa = null): StokBatch
```

`buatBatchJual` membuat `Supplier`, `Penerimaan`, `PenerimaanDetail`, lalu memanggil `StokService::tambahBatch`. Salin persis dari `buatBatchApotek` di file itu.

- [ ] **Step 1: Tulis tes gagal untuk FEFO, harga, dan total lintas batch**

```php
test('penjualan memotong stok FEFO dan mencatat batch per baris', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    $dekat = buatBatchJual($obat, '3', '10000', null, today()->addMonth()->toDateString());
    $jauh = buatBatchJual($obat, '10', '10000', null, today()->addYear()->toDateString());

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->orderBy('id')->get();

    expect((float) $dekat->fresh()->jumlah_sisa)->toBe(0.0)
        ->and((float) $jauh->fresh()->jumlah_sisa)->toBe(8.0)
        ->and($detail)->toHaveCount(2)
        ->and($detail[0]->stok_batch_id)->toBe($dekat->id)
        ->and((float) $detail[0]->jumlah)->toBe(3.0)
        ->and($detail[1]->stok_batch_id)->toBe($jauh->id)
        ->and((float) $detail[1]->jumlah)->toBe(2.0)
        ->and(MutasiStok::where('jenis_mutasi', 'penjualan_umum')->count())->toBe(2)
        ->and(MutasiStok::where('referensi_tipe', 'apt_penjualan_umum')->where('referensi_id', $penjualan->id)->count())->toBe(2);
});

test('harga memakai HNA + PPN + margin dan total dihitung server-side', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000', '10');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->firstOrFail();

    expect((float) $detail->harga_satuan)->toBe(13200.0)
        ->and((float) $detail->subtotal)->toBe(26400.0)
        ->and((float) $penjualan->total)->toBe(26400.0)
        ->and($penjualan->status)->toBe('menunggu_bayar');
});

test('lintas batch beda harga memakai subtotal per baris, bukan rata-rata', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    $batchA = buatBatchJual($obat, '3', '10000', null, today()->addMonth()->toDateString());
    $batchB = buatBatchJual($obat, '5', '11111.11', null, today()->addMonths(2)->toDateString());

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '8']],
    ], $user);

    $detail = $penjualan->penjualanUmumDetail()->orderBy('id')->get();

    expect((float) $detail[0]->harga_satuan)->toBe(12000.0)
        ->and((float) $detail[0]->subtotal)->toBe(36000.0)
        ->and((float) $detail[1]->harga_satuan)->toBe(13333.33)
        ->and((float) $detail[1]->subtotal)->toBe(66666.65)
        ->and((float) $penjualan->total)->toBe(102666.65)
        ->and((float) $penjualan->total)->toBe((float) $detail->sum(fn ($baris) => (float) $baris->subtotal));
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumServiceTest.php --compact`
Expected: FAIL, class `PenjualanUmumService` belum ada.

- [ ] **Step 3: Implementasi `PenjualanUmumService::simpan`**

Urutan di dalam `DB::transaction`:

1. Kumpulkan `$obatPerBaris` dengan `Obat::findOrFail`. Lempar `InvalidArgumentException("Margin obat {$obat->nama} belum diisi. Lengkapi margin di Master Obat sebelum menjual.")` bila `margin_persen === null`. Ini pre-check seluruh baris sebelum stok tersentuh.
2. Bila `pasien_id` terisi: `$pasien = Pasien::findOrFail(...)`, lalu `$kunjungan = $this->kunjungan->buatKunjunganApotekUmum($pasien, $oleh)`. Bila kosong: `$kunjungan = null` dan `trim(nama_pembeli)` wajib tidak kosong, jika kosong lempar `InvalidArgumentException('Nama pembeli wajib diisi bila pasien tidak dipilih.')`.
3. `PenjualanUmum::create([...])`: `no_penjualan` dari `nomorPenjualan()`, `kunjungan_id`, `pasien_id`, `nama_pembeli` (null bila pasien dipilih dan nama kosong), `tanggal` = `today()->toDateString()`, `total` = `'0'`, `status` = `'menunggu_bayar'`, `petugas_id` = `$oleh->id`.
4. Per baris detail: `$dipakai = $this->stok->kurangi($obat, (string) $baris['jumlah'], 'penjualan_umum', $penjualan, $oleh)`. Muat batch dengan `StokBatch::with('penerimaanDetail.penerimaan')->whereIn('id', array_keys($dipakai))->get()->keyBy('id')`. Per batch buat `PenjualanUmumDetail` dengan `jumlah` = jumlah dari `$dipakai`, `harga_satuan` = `$this->harga->perBatch($batch, $obat)`, `subtotal` = `number_format(round((float) bcmul($jumlahBatch, $harga, 6), 2), 2, '.', '')`.
5. `$total = bcadd($total, $subtotal, 2)` per baris, lalu `$penjualan->update(['total' => $total])`.
6. Bila `$kunjungan !== null`: `$this->status->pindahkan($kunjungan, 'farmasi', $oleh)`.
7. `LogAktivitas::catat($oleh, 'jual_obat', 'apt_penjualan_umum', $penjualan->id, ['no_penjualan' => $penjualan->no_penjualan, 'total' => $total])`.
8. `return $penjualan->refresh()`.

`nomorPenjualan(): string` privat menyalin pola counter `KunjunganService`: `Pengaturan::insertOrIgnore` kunci `no_penjualan_terakhir`, `lockForUpdate`, format `PJ-%s-%04d` dengan `now()->format('Ymd')`.

- [ ] **Step 4: Jalankan tes FEFO, harga, dan lintas batch**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumServiceTest.php --compact`
Expected: PASS untuk tiga tes.

- [ ] **Step 5: Tulis tes gagal untuk rollback, margin, kedaluwarsa, pembeli, nomor, tagihan, dan snapshot**

```php
test('stok kurang pada baris kedua membatalkan seluruh penjualan', function () {
    $user = User::factory()->create();
    $obatA = buatObatJual();
    $obatB = buatObatJual();
    $batchA = buatBatchJual($obatA, '10', '10000');
    buatBatchJual($obatB, '1', '10000');
    $pasien = Pasien::factory()->create();

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [
            ['obat_id' => $obatA->id, 'jumlah' => '2'],
            ['obat_id' => $obatB->id, 'jumlah' => '99'],
        ],
    ], $user))->toThrow(StokTidakCukupException::class);

    expect(PenjualanUmum::count())->toBe(0)
        ->and(PenjualanUmumDetail::count())->toBe(0)
        ->and(MutasiStok::count())->toBe(0)
        ->and(Kunjungan::count())->toBe(0)
        ->and((float) $batchA->fresh()->jumlah_sisa)->toBe(10.0);
});

test('margin kosong menolak transaksi sebelum stok terpotong', function () {
    $user = User::factory()->create();
    $obat = buatObatJual(null);
    $batch = buatBatchJual($obat, '10', '10000');
    $pasien = Pasien::factory()->create();

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user))->toThrow(InvalidArgumentException::class, 'Margin obat');

    expect(PenjualanUmum::count())->toBe(0)
        ->and(PenjualanUmumDetail::count())->toBe(0)
        ->and(MutasiStok::count())->toBe(0)
        ->and(Kunjungan::count())->toBe(0)
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0);
});

test('batch kedaluwarsa tidak dijual', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '100', '10000', null, today()->subDay()->toDateString());
    buatBatchJual($obat, '1', '10000');

    expect(fn () => app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user))->toThrow(StokTidakCukupException::class);
});

test('pasien dipilih membuat kunjungan apotek_umum berstatus farmasi', function () {
    $user = User::factory()->create();
    $pasien = Pasien::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'pasien_id' => $pasien->id,
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    $kunjungan = $penjualan->kunjungan;

    expect($kunjungan)->not->toBeNull()
        ->and($kunjungan->jenis_kunjungan)->toBe('apotek_umum')
        ->and($kunjungan->status)->toBe('farmasi')
        ->and($penjualan->pasien_id)->toBe($pasien->id);
});

test('tanpa pasien memakai nama pembeli dan nomor berurutan', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    buatBatchJual($obat, '10', '10000');

    $pertama = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);
    $kedua = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Siti',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    expect($pertama->kunjungan_id)->toBeNull()
        ->and($pertama->pasien_id)->toBeNull()
        ->and($pertama->nama_pembeli)->toBe('Budi')
        ->and($pertama->no_penjualan)->toMatch('/^PJ-\d{8}-0001$/')
        ->and($kedua->no_penjualan)->toMatch('/^PJ-\d{8}-0002$/');
});

test('penjualan tidak membuat tagihan dan hanya berisi komponen obat', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000', '10');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $user);

    expect(Tagihan::count())->toBe(0)
        ->and((float) $penjualan->total)->toBe(26400.0)
        ->and((float) $penjualan->total)->toBe((float) $penjualan->penjualanUmumDetail()->sum('subtotal'));
});

test('obat sama di dua baris input dijumlahkan tanpa menggandakan harga', function () {
    $user = User::factory()->create();
    $obat = buatObatJual();
    $batch = buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [
            ['obat_id' => $obat->id, 'jumlah' => '1'],
            ['obat_id' => $obat->id, 'jumlah' => '2'],
        ],
    ], $user);

    expect((float) $batch->fresh()->jumlah_sisa)->toBe(7.0)
        ->and($penjualan->penjualanUmumDetail()->count())->toBe(2)
        ->and((float) $penjualan->total)->toBe(36000.0);
});

test('perubahan margin tidak mengubah snapshot penjualan lama', function () {
    $user = User::factory()->create();
    $obat = buatObatJual('20.00');
    buatBatchJual($obat, '10', '10000');

    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
    ], $user);

    $obat->update(['margin_persen' => '50.00']);

    expect((float) $penjualan->penjualanUmumDetail()->firstOrFail()->harga_satuan)->toBe(12000.0)
        ->and((float) $penjualan->fresh()->total)->toBe(12000.0);
});
```

- [ ] **Step 6: Jalankan tes, pastikan lulus**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumServiceTest.php --compact`
Expected: PASS seluruh tes. Bila `Kunjungan::count()` gagal karena observer mencatat hal lain, periksa ulang bahwa kunjungan dibuat setelah pre-check margin dan di dalam transaksi yang sama.

- [ ] **Step 7: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/PenjualanUmumService.php tests/Feature/PenjualanUmumServiceTest.php`

```bash
git add app/Services/Apotek/PenjualanUmumService.php tests/Feature/PenjualanUmumServiceTest.php
git commit -m "feat: penjualan umum dengan FEFO dan snapshot harga batch"
```

---

### Task 3: FormRequest, controller, route, index, dan form

**Files:**
- Create: `app/Http/Requests/Apotek/SimpanPenjualanRequest.php`
- Create: `app/Http/Controllers/Apotek/PenjualanUmumController.php`
- Modify: `routes/apotek.php`
- Create: `resources/views/apotek/penjualan/index.blade.php`
- Create: `resources/views/apotek/penjualan/create.blade.php`
- Create: `resources/views/apotek/penjualan/_baris.blade.php`
- Test: `tests/Feature/PenjualanUmumUiTest.php`

**Interfaces:**
- Consumes:
  - `PenjualanUmumService::simpan(array $data, User $oleh): PenjualanUmum`
  - `StokTidakCukupException`, `InvalidArgumentException`
- Produces route names: `penjualan-umum.index`, `penjualan-umum.create`, `penjualan-umum.store`, `penjualan-umum.show`, `penjualan-umum.cari-pasien`.

- [ ] **Step 1: Tulis tes UI gagal**

**Import tes:** `App\Models\Apotek\Penerimaan`, `App\Models\Apotek\PenerimaanDetail`, `App\Models\Apotek\PenjualanUmum`, `App\Models\Apotek\StokBatch`, `App\Models\Master\KategoriObat`, `App\Models\Master\Obat`, `App\Models\Master\Pasien`, `App\Models\Master\Satuan`, `App\Models\Master\Supplier`, `App\Services\Apotek\PenjualanUmumService`, `App\Services\Apotek\StokService`, `Illuminate\Foundation\Testing\RefreshDatabase`, `Illuminate\Support\Str`.

Helper khusus file ini: `buatObatJualUi()` dan `buatBatchJualUi()` dengan isi sama seperti helper Task 2. Tambahkan `beforeEach(fn () => $this->withoutVite());`.

```php
test('apoteker dapat membuka daftar dan form penjualan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);

    $this->actingAs($apoteker)->get(route('penjualan-umum.index'))->assertOk();
    $this->actingAs($apoteker)->get(route('penjualan-umum.create'))->assertOk();
});

test('pengguna tanpa izin penjualan ditolak', function () {
    $user = penggunaDenganIzin(['dasbor']);

    $this->actingAs($user)->get(route('penjualan-umum.index'))->assertForbidden();
    $this->actingAs($user)->post(route('penjualan-umum.store'), [])->assertForbidden();
});

test('pengguna hanya lihat tidak dapat membuka form', function () {
    $user = penggunaHanyaLihat('apotek.penjualan');

    $this->actingAs($user)->get(route('penjualan-umum.index'))->assertOk();
    $this->actingAs($user)->get(route('penjualan-umum.create'))->assertForbidden();
});

test('store menyimpan penjualan dan mengarahkan ke detail', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $response = $this->actingAs($apoteker)->post(route('penjualan-umum.store'), [
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ]);

    $penjualan = PenjualanUmum::firstOrFail();

    $response->assertRedirect(route('penjualan-umum.show', $penjualan));
    expect((float) $penjualan->total)->toBe(24000.0);
});

test('nama pembeli wajib bila pasien tidak dipilih', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '10', '10000');

    $this->actingAs($apoteker)
        ->from(route('penjualan-umum.create'))
        ->post(route('penjualan-umum.store'), [
            'nama_pembeli' => '   ',
            'detail' => [['obat_id' => $obat->id, 'jumlah' => '1']],
        ])
        ->assertRedirect(route('penjualan-umum.create'))
        ->assertSessionHasErrors('nama_pembeli');

    expect(PenjualanUmum::count())->toBe(0);
});

test('stok kurang menampilkan pesan error dan tidak menyimpan', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi();
    buatBatchJualUi($obat, '1', '10000');

    $this->actingAs($apoteker)
        ->from(route('penjualan-umum.create'))
        ->post(route('penjualan-umum.store'), [
            'nama_pembeli' => 'Budi',
            'detail' => [['obat_id' => $obat->id, 'jumlah' => '5']],
        ])
        ->assertRedirect(route('penjualan-umum.create'))
        ->assertSessionHasErrors('penjualan');

    expect(PenjualanUmum::count())->toBe(0);
});

test('pencarian pasien mengembalikan nama dan nomor rekam medis', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $pasien = Pasien::factory()->create(['nama_lengkap' => 'Siti Aminah']);

    $this->actingAs($apoteker)
        ->getJson(route('penjualan-umum.cari-pasien', ['q' => 'Siti']))
        ->assertOk()
        ->assertJsonFragment([
            'id' => $pasien->id,
            'no_rekam_medis' => $pasien->no_rekam_medis,
            'nama_lengkap' => 'Siti Aminah',
        ]);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumUiTest.php --compact`
Expected: FAIL, route `penjualan-umum.index` belum terdaftar.

- [ ] **Step 3: Buat `SimpanPenjualanRequest`**

```php
public function authorize(): bool
{
    return true;
}

public function rules(): array
{
    return [
        'pasien_id' => ['nullable', 'integer', 'exists:mtr_pasien,id'],
        'nama_pembeli' => ['nullable', 'string', 'max:150', 'required_without:pasien_id'],
        'detail' => ['required', 'array', 'min:1'],
        'detail.*.obat_id' => ['required', 'integer', 'exists:mtr_obat,id'],
        'detail.*.jumlah' => ['required', 'numeric', 'gt:0'],
    ];
}
```

- [ ] **Step 4: Buat controller**

`PenjualanUmumController extends Controller implements HasMiddleware`:

- `middleware()`: `izin:apotek.penjualan,lihat` untuk `index` dan `show`; `izin:apotek.penjualan,tambah` untuk `create`, `store`, `cariPasien`.
- `index()`: `PenjualanUmum::with(['pasien', 'petugas'])->latest('tanggal')->latest('id')->paginate(20)`.
- `create()`: `view('apotek.penjualan.create')` dengan `obatTerpilih` (map `id => nama` dari `old('detail')`) dan `pasienTerpilih` (dari `old('pasien_id')`) agar baris lama terisi ulang setelah validasi gagal.
- `store(SimpanPenjualanRequest $request, PenjualanUmumService $layanan)`: panggil `simpan($request->validated(), $request->user())`; tangkap `InvalidArgumentException|StokTidakCukupException`, kembalikan `back()->withErrors(['penjualan' => $e->getMessage()])->withInput()`; sukses `redirect()->route('penjualan-umum.show', $penjualan)->with('sukses', 'Penjualan berhasil disimpan.')`.
- `show(PenjualanUmum $penjualan)`: load `pasien`, `petugas`, `kunjungan`, `penjualanUmumDetail.obat.satuan`, `penjualanUmumDetail.stokBatch`.
- `cariPasien(Request $request): JsonResponse`: `q` minimal 2 karakter; cari `nama_lengkap` atau `no_rekam_medis` di dalam closure `where(function ($b) use ($q) {...})` agar scope soft delete tidak bocor; `limit(20)`; pilih `id`, `no_rekam_medis`, `nama_lengkap`.

- [ ] **Step 5: Daftarkan route**

Di `routes/apotek.php`, sebelum route `obat/cari`:

```php
Route::get('penjualan-umum', [PenjualanUmumController::class, 'index'])->name('penjualan-umum.index');
Route::get('penjualan-umum/create', [PenjualanUmumController::class, 'create'])->name('penjualan-umum.create');
Route::post('penjualan-umum', [PenjualanUmumController::class, 'store'])->name('penjualan-umum.store');
Route::get('penjualan-umum/pasien/cari', [PenjualanUmumController::class, 'cariPasien'])->name('penjualan-umum.cari-pasien');
Route::get('penjualan-umum/{penjualan}', [PenjualanUmumController::class, 'show'])->name('penjualan-umum.show');
```

- [ ] **Step 6: Buat index dan create**

`index.blade.php` meniru `apotek/penerimaan/index.blade.php`: kartu dengan tombol `Penjualan Baru` dibungkus `@izin('apotek.penjualan', 'tambah')`, tabel kolom No. Penjualan, Tanggal, Pembeli, Total, Status, aksi Lihat. Pembeli = `$penjualan->pasien?->nama_lengkap ?? $penjualan->nama_pembeli ?? '-'`. Total `number_format($penjualan->total, 0, ',', '.')`. Status badge: `menunggu_bayar` warning "Menunggu Bayar", `lunas` success "Lunas", `batal` secondary "Batal", `draf` secondary "Draf". Empty state "Belum ada penjualan umum."

`create.blade.php` meniru `apotek/penerimaan/create.blade.php`:

- Card "Data Pembeli": input pencarian pasien dengan hidden `pasien_id` (nilai `old('pasien_id')`, teks `$pasienTerpilih?->no_rekam_medis.' - '.$pasienTerpilih?->nama_lengkap`), input `nama_pembeli`, teks bantuan "Kosongkan pasien bila pembeli umum."
- Card "Rincian Obat": tabel dengan partial `_baris`, tombol `Tambah Baris`, template `__INDEX__`.
- Tombol Simpan dan Batal.
- Satu blok `@push('scripts')` berisi satu fungsi pencarian generik yang dipakai dua input: obat memakai `route('penerimaan.cari-obat')`, pasien memakai `route('penjualan-umum.cari-pasien')`. Format label obat `kode - nama (satuan)`, pasien `no_rekam_medis - nama_lengkap`. Klik hasil mengisi hidden input dan teks input.
- `_baris.blade.php` berisi `<tr>` dengan kolom obat (input teks `.cari-obat` dengan nilai `$obatTerpilih[$idObat] ?? ''`, hidden `.obat-id`, daftar hasil), jumlah (`number`, `step="0.01"`, `min="0.01"`), dan tombol hapus `.hapus-detail`.

- [ ] **Step 7: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumUiTest.php --compact`
Expected: PASS. Tes `store` belum mengikuti redirect, jadi view `show` belum diperlukan.

- [ ] **Step 8: Format dan commit**

Run: `vendor/bin/pint --format agent app/Http/Requests/Apotek/SimpanPenjualanRequest.php app/Http/Controllers/Apotek/PenjualanUmumController.php routes/apotek.php tests/Feature/PenjualanUmumUiTest.php`

```bash
git add app/Http/Requests/Apotek/SimpanPenjualanRequest.php app/Http/Controllers/Apotek/PenjualanUmumController.php routes/apotek.php resources/views/apotek/penjualan tests/Feature/PenjualanUmumUiTest.php
git commit -m "feat: UI penjualan umum"
```

---

### Task 4: Halaman detail penjualan

**Files:**
- Create: `resources/views/apotek/penjualan/show.blade.php`
- Test: `tests/Feature/PenjualanUmumUiTest.php`

**Interfaces:**
- Consumes: route `penjualan-umum.show`, relasi `penjualanUmumDetail.obat.satuan` dan `penjualanUmumDetail.stokBatch`.

- [ ] **Step 1: Tambah tes gagal**

```php
test('halaman detail menampilkan nomor, batch, dan total', function () {
    $apoteker = penggunaDenganIzin(['dasbor', 'apotek.penjualan']);
    $obat = buatObatJualUi('20.00');
    $batch = buatBatchJualUi($obat, '10', '10000', '10');
    $penjualan = app(PenjualanUmumService::class)->simpan([
        'nama_pembeli' => 'Budi',
        'detail' => [['obat_id' => $obat->id, 'jumlah' => '2']],
    ], $apoteker);

    $this->actingAs($apoteker)
        ->get(route('penjualan-umum.show', $penjualan))
        ->assertOk()
        ->assertSee($penjualan->no_penjualan)
        ->assertSee($batch->nomor_bets)
        ->assertSee('26.400');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumUiTest.php --filter="halaman detail" --compact`
Expected: FAIL, view `apotek.penjualan.show` tidak ditemukan.

- [ ] **Step 3: Buat view detail**

Kartu ringkasan: No. Penjualan, Tanggal, Pembeli (pasien atau nama pembeli), Pasien (bila ada), Petugas, Status badge. Kartu rincian: tabel Obat, No. Bets, Kedaluwarsa, Jumlah, Harga Satuan, Subtotal. Footer total `number_format($penjualan->total, 0, ',', '.')`. Tombol kembali ke index. Tidak ada tombol bayar atau tagihan.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/PenjualanUmumUiTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add resources/views/apotek/penjualan/show.blade.php tests/Feature/PenjualanUmumUiTest.php
git commit -m "feat: halaman detail penjualan umum"
```

---

### Task 5: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `docs/roadmap.md:129`

- [ ] **Step 1: Tambah status roadmap**

Tambahkan satu baris setelah status 5.5:

```markdown
**Status 28 Nov 2026**: 5.6 penjualan umum selesai: `PenjualanUmumService` (FEFO, detail per batch, harga HNA + PPN + margin disnapshot, total server-side), UI daftar/form/detail, izin `apotek.penjualan`; tagihan tetap dibuat di Fase 6.
```

- [ ] **Step 2: Jalankan seluruh tes**

Run: `php vendor/bin/pest --compact`
Expected: seluruh tes lulus, termasuk 702 tes lama. Bila ada tes lama gagal karena refactor `KunjunganService`, perbaiki refactor, bukan tesnya.

- [ ] **Step 3: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/PenjualanUmumService.php app/Services/Registrasi/KunjunganService.php app/Http/Requests/Apotek/SimpanPenjualanRequest.php app/Http/Controllers/Apotek/PenjualanUmumController.php routes/apotek.php tests/Feature/KunjunganApotekUmumTest.php tests/Feature/PenjualanUmumServiceTest.php tests/Feature/PenjualanUmumUiTest.php`

```bash
git add docs/roadmap.md
git commit -m "docs: tandai fase 5.6 penjualan umum selesai"
```

---

## Self-Review

- Cakupan spec: kunjungan `apotek_umum` (Task 1), FEFO + mutasi + batch di detail (Task 2), harga HNA + PPN + margin snapshot dan perubahan margin tidak mengubah transaksi lama (Task 2), margin kosong ditolak (Task 2), total server-side dan Σ subtotal (Task 2), tanpa komponen tambahan dan tanpa tagihan (Task 2), izin apoteker (Task 3), UI (Task 3 dan 4).
- Tidak ada task yang memanggil `TagihanService` atau membuat `bil_tagihan`.
- Tipe dan nama konsisten: `simpan(array $data, User $oleh): PenjualanUmum`, `buatKunjunganApotekUmum(Pasien $pasien, User $oleh): Kunjungan`.
- Butir Review Focus 1 sampai 5 masing-masing punya tes di Task 2 atau Task 3.
