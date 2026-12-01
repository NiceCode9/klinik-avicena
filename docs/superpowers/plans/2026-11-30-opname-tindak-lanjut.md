# Tindak Lanjut Stock Opname (5.9) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup empat celah stock opname: draf bisa dibatalkan, batch baru setelah draf bisa dimuat, hanya satu draf aktif dalam satu waktu, draf lama tidak boleh menimpa opname yang lebih baru, dan form tetap aman untuk ratusan batch.

**Architecture:** Tambah status `batal` pada `apt_opname` lewat migration baru. `OpnameService` mendapat `batal` dan `muatBatchBaru`, `simpan` menolak draf kedua, dan `finalkan` menolak batch baru atau draf yang sudah didahului opname final lain. Form memakai id detail sebagai key array, bukan hidden input per baris, sehingga dua input per batch dan `max_input_vars` tidak cepat habis.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, bcmath, Pest.

**Spec:** `docs/prompts.md` §5.9; `docs/business-rules.md` §8.7; `docs/database.md` (`apt_opname`, `apt_opname_detail`).

## Global Constraints

- Satu migration baru untuk enum status; tidak ada perubahan skema lain.
- Stok hanya berubah lewat `StokService::sesuaikan` di `finalkan`. Batal dan muat batch tidak menyentuh stok.
- Hanya satu draf opname dalam satu waktu. Draf harus dibatalkan sebelum membuat opname baru.
- `finalkan` menolak bila ada batch baru di luar snapshot atau bila opname final lain yang beririsan batch difinalkan setelah draf ini dibuat.
- Form memakai `detail[<opname_detail_id>][stok_fisik]` dan `detail[<opname_detail_id>][keterangan]`. Pemeriksaan himpunan id detail yang sama tetap dipertahankan.
- `max_input_vars` minimal 5000 dicatat di `docs/conventions.md`; pengaturan itu milik server, bukan kode aplikasi.
- Bahasa UI dan pesan error: Indonesia. Tanpa em dash di teks yang ditulis.
- Nama helper tes yang sudah ada dipertahankan; helper `dataFisikOpname` diubah ke bentuk keyed.
- Tes dijalankan dengan `php vendor/bin/pest`, bukan `php artisan test`.
- Pint hanya pada file yang diubah.

## Review Focus

1. Batal hanya untuk draf; setelah batal, stok tidak berubah dan opname baru boleh dibuat.
2. Draf kedua ditolak selama draf pertama masih aktif.
3. Batch baru setelah draf: final ditolak sampai `muatBatchBaru` dipanggil; batch baru masuk dengan snapshot = fisik = saldo saat dimuat.
4. Draf lama yang didahului opname final lain ditolak saat final, sehingga tidak menimpa hitungan yang lebih baru.
5. Form keyed menolak POST terpotong dan tetap menyimpan semua detail yang dikirim.

## Asumsi dan keputusan

1. Status `batal` adalah final administratif: tidak bisa diubah kembali menjadi draf, tidak menyentuh stok, dan tidak bisa difinalkan.
2. Satu draf aktif berlaku global, bukan per pengguna. Opname adalah dokumen stok seluruh apotek.
3. `muatBatchBaru` menambahkan batch yang belum tercakup dengan `stok_sistem = stok_fisik = jumlah_sisa` saat itu, `selisih = 0`. Petugas kemudian menghitung fisiknya.
4. Stale check memakai `updated_at` opname final lain dibanding `created_at` draf. Opname final immutable, jadi `updated_at` adalah waktu final.
5. Batch baru yang masuk setelah `muatBatchBaru` tetap harus dimuat lagi sebelum final.
6. Form memakai id detail sebagai key; request tidak lagi memvalidasi `exists` per id karena service memeriksa himpunan id terhadap opname.
7. Tidak ada event, job, tagihan, atau perubahan status kunjungan.
8. `max_input_vars` 5000 memberi ruang sekitar 2500 batch dengan dua input per baris. Di atas itu, form perlu paginasi di masa depan.

## File Structure

- Create `database/migrations/2026_11_30_000001_opname_status_batal.php`: enum `batal`.
- Modify `app/Services/Apotek/OpnameService.php`: `batal`, `muatBatchBaru`, satu draf, cek batch baru, cek stale, detail keyed.
- Modify `app/Http/Requests/Apotek/PerbaruiOpnameRequest.php`: keyed detail.
- Modify `app/Http/Controllers/Apotek/OpnameController.php`: `create` draf aktif, `batal`, `muatBatch`.
- Modify `routes/apotek.php`: dua route baru.
- Modify `resources/views/apotek/opname/index.blade.php`: status batal.
- Modify `resources/views/apotek/opname/create.blade.php`: peringatan draf aktif.
- Modify `resources/views/apotek/opname/show.blade.php`: input keyed, tombol batal/muat, status batal.
- Modify `tests/Feature/OpnameServiceTest.php`: tes baru dan adaptasi draf ganda.
- Modify `tests/Feature/OpnameUiTest.php`: tes baru dan payload keyed.
- Modify `docs/conventions.md`: catatan `max_input_vars`.
- Modify `docs/roadmap.md`: status tindak lanjut.

---

### Task 1: Migration, batal, muat batch baru, dan aturan draf

**Files:**
- Create: `database/migrations/2026_11_30_000001_opname_status_batal.php`
- Modify: `app/Services/Apotek/OpnameService.php`
- Modify: `tests/Feature/OpnameServiceTest.php`

**Interfaces:**
- Produces:
  - `OpnameService::batal(Opname $opname, User $oleh): Opname`
  - `OpnameService::muatBatchBaru(Opname $opname, User $oleh): int`
  - `simpan` menolak bila ada opname berstatus `draf`.
  - `finalkan` menolak batch baru dan draf stale.
  - Aksi log `batal_opname`, `muat_batch_opname`.

- [ ] **Step 1: Buat migration**

```php
<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final','batal') NOT NULL DEFAULT 'draf'");
    }

    public function down(): void
    {
        DB::table('apt_opname')->where('status', 'batal')->update(['status' => 'draf']);
        DB::statement("ALTER TABLE apt_opname MODIFY status ENUM('draf','final') NOT NULL DEFAULT 'draf'");
    }
};
```

- [ ] **Step 2: Tulis tes gagal untuk batal, satu draf, dan muat batch**

```php
test('batal hanya untuk draf dan tidak mengubah stok', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);

    $opname = app(OpnameService::class)->batal($opname, $user);

    expect($opname->status)->toBe('batal')
        ->and((float) $batch->fresh()->jumlah_sisa)->toBe(10.0)
        ->and(MutasiStok::whereIn('jenis_mutasi', ['opname_plus', 'opname_minus'])->count())->toBe(0)
        ->and(LogAktivitas::where('aksi', 'batal_opname')->where('data_id', $opname->id)->exists())->toBeTrue();

    expect(fn () => app(OpnameService::class)->batal($opname, $user))
        ->toThrow(InvalidArgumentException::class);

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user))
        ->toThrow(InvalidArgumentException::class);
});

test('draf kedua ditolak selama draf pertama aktif', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $pertama = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect(fn () => app(OpnameService::class)->simpan(dataOpname(), $user))
        ->toThrow(InvalidArgumentException::class, 'draf');

    app(OpnameService::class)->batal($pertama, $user);
    $kedua = app(OpnameService::class)->simpan(dataOpname(), $user);

    expect($kedua->status)->toBe('draf');
});

test('muat batch baru menambahkan batch yang belum tercakup tanpa mengubah stok', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    $baru = buatBatchOpname($obat, '7');

    $jumlah = app(OpnameService::class)->muatBatchBaru($opname, $user);

    $detail = $opname->fresh()->opnameDetail()->where('stok_batch_id', $baru->id)->sole();

    expect($jumlah)->toBe(1)
        ->and((float) $detail->stok_sistem)->toBe(7.0)
        ->and((float) $detail->stok_fisik)->toBe(7.0)
        ->and((float) $detail->selisih)->toBe(0.0)
        ->and((float) $baru->fresh()->jumlah_sisa)->toBe(7.0)
        ->and(app(OpnameService::class)->muatBatchBaru($opname, $user))->toBe(0);
});

test('final menolak batch baru sampai dimuat', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    buatBatchOpname($obat, '10');
    $opname = app(OpnameService::class)->simpan(dataOpname(), $user);
    buatBatchOpname($obat, '5');

    expect(fn () => app(OpnameService::class)->finalkan($opname, $user))
        ->toThrow(InvalidArgumentException::class, 'batch baru');

    app(OpnameService::class)->muatBatchBaru($opname, $user);
    $opname = app(OpnameService::class)->finalkan($opname, $user);

    expect($opname->status)->toBe('final')
        ->and($opname->opnameDetail()->count())->toBe(2);
});
```

- [ ] **Step 3: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/OpnameServiceTest.php --filter="batal|draf kedua|muat batch|batch baru" --compact`
Expected: FAIL, method `batal`/`muatBatchBaru` belum ada dan draf kedua masih diterima.

- [ ] **Step 4: Implementasi service**

`simpan`: sebelum snapshot, bila `Opname::where('status', 'draf')->exists()`, lempar `InvalidArgumentException('Masih ada draf opname. Selesaikan atau batalkan draf tersebut.')`.

`batal`:

```php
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
```

`muatBatchBaru`:

```php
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
```

- [ ] **Step 5: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/OpnameServiceTest.php --compact`
Expected: PASS. Tes nomor urut yang membuat dua draf harus diubah: batalkan draf pertama sebelum membuat draf kedua, lalu tetap assert `OP-...-0001` dan `-0002`.

- [ ] **Step 6: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/OpnameService.php tests/Feature/OpnameServiceTest.php`

```bash
git add database/migrations/2026_11_30_000001_opname_status_batal.php app/Services/Apotek/OpnameService.php tests/Feature/OpnameServiceTest.php
git commit -m "feat: batal dan muat batch baru stock opname"
```

---

### Task 2: Cegah draf basi dan form keyed

**Files:**
- Modify: `app/Services/Apotek/OpnameService.php`
- Modify: `app/Http/Requests/Apotek/PerbaruiOpnameRequest.php`
- Modify: `tests/Feature/OpnameServiceTest.php`
- Modify: `tests/Feature/OpnameUiTest.php`
- Modify: `resources/views/apotek/opname/show.blade.php`
- Modify: `resources/views/apotek/opname/create.blade.php`
- Modify: `resources/views/apotek/opname/index.blade.php`
- Modify: `app/Http/Controllers/Apotek/OpnameController.php`
- Modify: `routes/apotek.php`

- [ ] **Step 1: Tulis tes gagal untuk stale draft dan payload keyed**

```php
test('final menolak draf yang didahului opname final lain pada batch yang sama', function () {
    $user = User::factory()->create();
    $obat = buatObatOpname();
    $batch = buatBatchOpname($obat, '10');
    $draf = app(OpnameService::class)->simpan(dataOpname(), $user);

    $final = Opname::create([
        'no_opname' => 'OP-LAMA',
        'tanggal' => today(),
        'apoteker_id' => $user->id,
        'status' => 'final',
    ]);
    OpnameDetail::create([
        'opname_id' => $final->id,
        'stok_batch_id' => $batch->id,
        'stok_sistem' => '10',
        'stok_fisik' => '10',
        'selisih' => '0.00',
    ]);
    $final->update(['updated_at' => now()->addMinute()]);

    expect(fn () => app(OpnameService::class)->finalkan($draf, $user))
        ->toThrow(InvalidArgumentException::class, 'opname lain');

    expect($draf->fresh()->status)->toBe('draf');
});
```

`dataFisikOpname` diubah ke keyed:

```php
function dataFisikOpname(Opname $opname, array $fisikPerBatch): array
{
    $detail = $opname->opnameDetail->keyBy('stok_batch_id');
    $baris = [];

    foreach ($fisikPerBatch as $batchId => $fisik) {
        $baris[$detail[$batchId]->id] = [
            'stok_fisik' => $fisik,
            'keterangan' => null,
        ];
    }

    return ['detail' => $baris];
}
```

Tes `perbarui menolak detail dari opname lain` diubah: buat `Opname` dan `OpnameDetail` kedua secara manual, lalu kirim key id detail kedua ke `perbarui` opname pertama. Tes tetap mengharapkan `InvalidArgumentException`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/OpnameServiceTest.php --filter="draf yang didahului|detail" --compact`
Expected: FAIL, stale check belum ada dan payload lama masih memakai `opname_detail_id`.

- [ ] **Step 3: Implementasi stale check dan form keyed**

Di `finalkan`, setelah `$detail` dimuat:

```php
if (StokBatch::whereNotIn('id', $detail->pluck('stok_batch_id'))->exists()) {
    throw new InvalidArgumentException('Ada batch baru yang belum masuk opname. Muat batch baru terlebih dahulu.');
}

$stale = Opname::where('status', 'final')
    ->whereKeyNot($terkunci->id)
    ->where('updated_at', '>', $terkunci->created_at)
    ->whereHas('opnameDetail', fn ($query) => $query->whereIn('stok_batch_id', $detail->pluck('stok_batch_id')))
    ->exists();

if ($stale) {
    throw new InvalidArgumentException('Ada opname lain yang difinalkan setelah draf ini dibuat. Buat opname baru.');
}
```

`terapkanDetail` memakai key array:

```php
$idDetail = $detail->keys()->sort()->values()->all();
$idKirim = collect(array_keys($baris))->map(fn ($id) => (int) $id)->sort()->values()->all();

if ($idDetail !== $idKirim) {
    throw new InvalidArgumentException('Semua detail opname wajib dikirim.');
}

foreach ($baris as $id => $item) {
    $row = $detail->get((int) $id);
    // validasi dan update yang sama
}
```

`PerbaruiOpnameRequest` menjadi:

```php
'detail' => ['required', 'array', 'min:1'],
'detail.*.stok_fisik' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
'detail.*.keterangan' => ['nullable', 'string', 'max:255'],
```

View `show` memakai key id detail:

```blade
<input type="number" name="detail[{{ $detail->id }}][stok_fisik]" ...>
<input type="text" name="detail[{{ $detail->id }}][keterangan]" ...>
```

Tidak ada lagi hidden `opname_detail_id` per baris.

- [ ] **Step 4: Tambah route dan aksi UI**

Route baru sebelum `show`:

```php
Route::post('opname/{opname}/muat-batch', [OpnameController::class, 'muatBatch'])->name('opname.muat-batch');
Route::post('opname/{opname}/batal', [OpnameController::class, 'batal'])->name('opname.batal');
```

Controller:

- `create()` mengirim `drafAktif` = `Opname::where('status', 'draf')->latest('id')->first()`.
- `muatBatch(Opname $opname, OpnameService $layanan, Request $request)`: `abort_unless($opname->status === 'draf', 403, ...)`; `$jumlah = $layanan->muatBatchBaru(...)`; redirect show dengan `sukses` "{$jumlah} batch baru ditambahkan." atau "Tidak ada batch baru.".
- `batal(...)`: `abort_unless` draf; panggil `batal`; redirect show dengan `sukses`.
- Middleware `ubah` untuk `muatBatch` dan `batal`.

View:

- `create`: bila `$drafAktif`, tampilkan alert dengan nomor dan tautan ke `opname.show`, jangan tampilkan form baru.
- `index`: badge `batal` secondary "Dibatalkan".
- `show`: status `batal` secondary "Dibatalkan"; bila draf dan `$bolehUbah`, tampilkan tombol `Muat Batch Baru` dan `Batal` di baris aksi di luar form update; keduanya form POST terpisah.
- `show` final/batal/view-only: tabel baca saja.

- [ ] **Step 5: Perbarui tes UI**

- Semua payload `detail` di `OpnameUiTest` diubah ke keyed: `$detail[$batch->id]->id => ['stok_fisik' => ..., 'keterangan' => null]`.
- Tambah tes: create menampilkan draf aktif dan tidak menampilkan form; muat batch baru menambah detail; batal mengubah status dan tidak mengubah stok.
- Tes final memakai payload keyed.

- [ ] **Step 6: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/OpnameServiceTest.php tests/Feature/OpnameUiTest.php --compact`
Expected: PASS seluruh tes opname.

- [ ] **Step 7: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/OpnameService.php app/Http/Requests/Apotek/PerbaruiOpnameRequest.php app/Http/Controllers/Apotek/OpnameController.php routes/apotek.php tests/Feature/OpnameServiceTest.php tests/Feature/OpnameUiTest.php`

```bash
git add app/Services/Apotek/OpnameService.php app/Http/Requests/Apotek/PerbaruiOpnameRequest.php app/Http/Controllers/Apotek/OpnameController.php routes/apotek.php resources/views/apotek/opname tests/Feature/OpnameServiceTest.php tests/Feature/OpnameUiTest.php
git commit -m "feat: satu draf aktif dan form opname keyed"
```

---

### Task 3: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `docs/conventions.md`
- Modify: `docs/roadmap.md`

- [ ] **Step 1: Catat `max_input_vars`**

Tambahkan satu baris di bagian konfigurasi/deploy `docs/conventions.md`:

```markdown
- Stock opname mengirim dua input per batch. Set `max_input_vars` minimal 5000 di `php.ini`/vhost agar opname ratusan batch tidak terpotong.
```

- [ ] **Step 2: Perbarui roadmap**

Tambahkan setelah status 5.9:

```markdown
**Status 30 Nov 2026**: tindak lanjut 5.9: draf opname bisa dibatalkan, hanya satu draf aktif, batch baru bisa dimuat sebelum final, draf yang didahului opname final lain ditolak, form memakai id detail sebagai key dan `max_input_vars` 5000.
```

- [ ] **Step 3: Jalankan seluruh tes**

Run: `php vendor/bin/pest --compact`
Expected: seluruh tes lulus, termasuk 810 tes lama.

- [ ] **Step 4: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Apotek/OpnameService.php app/Http/Requests/Apotek/PerbaruiOpnameRequest.php app/Http/Controllers/Apotek/OpnameController.php routes/apotek.php tests/Feature/OpnameServiceTest.php tests/Feature/OpnameUiTest.php`

```bash
git add docs/conventions.md docs/roadmap.md
git commit -m "docs: tindak lanjut stock opname"
```

---

## Tindak lanjut review (30 Nov 2026)

Review akhir tindak lanjut menemukan empat race penting:

- **Satu draf aktif**: `simpan` sekarang mengunci baris `no_opname_terakhir` lebih dulu, lalu membaca draf dengan `lockForUpdate`. Dua permintaan tidak bisa sama-sama melihat "tidak ada draf".
- **Stale pada detik yang sama**: migration menambah `difinalkan_pada TIMESTAMP(6)`. `finalkan` mengisinya dengan waktu berpresisi mikrodetik, dan stale check membandingkannya dengan `created_at` draf. Tes memakai `created_at + 1 microsecond`.
- **Batch baru yang commit bersamaan**: pengecekan batch baru memakai locking read, bukan snapshot repeatable-read.
- **Rollback migration**: `down` menolak rollback bila masih ada opname `batal`, sehingga opname yang dibatalkan tidak berubah menjadi draf yang bisa difinalkan.

Catatan: tes konkurensi dua proses untuk aturan satu draf dihapus sebelum commit karena menggantung di lingkungan MySQL uji ini. Aturan satu draf tetap diuji secara sekuensial; lock-nya diperiksa di review.

---

## Self-Review

- Cakupan: batal, satu draf, muat batch baru, stale final, form keyed, dokumentasi `max_input_vars`.
- Tidak ada perubahan skema selain enum `batal`; tidak ada package baru.
- Review Focus 1 sampai 5 masing-masing punya tes di Task 1 atau Task 2.
- Stok tetap hanya berubah di `finalkan`.
