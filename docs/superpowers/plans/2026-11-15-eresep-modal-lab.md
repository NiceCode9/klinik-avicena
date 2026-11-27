# e-Resep Tanpa Harga, Copy Riwayat, Cetak Resep & Modal Rujukan Lab — Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menyesuaikan e-Resep dokter dan rujukan lab dengan D36/D41: tanpa harga, stok hanya-baca, racikan terstruktur, copy riwayat, cetak resep dengan SIP, dan modal rujukan lab/radiologi tanpa kelas/ruangan.

**Architecture:** Logika tetap di `ResepService`/`RujukanLabService`; controller hanya memuat data, memvalidasi lewat FormRequest, dan mengembalikan view/redirect. UI e-Resep berupa satu form dinamis (reguler + racikan), copy riwayat mengisi form lewat endpoint JSON. Rujukan lab memakai dua modal Bootstrap di halaman ERM yang posting ke route `rujukan-lab.store` yang sudah ada.

**Tech Stack:** Laravel 13, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, vanilla JS, Pest.

**Spec:** `docs/prompts.md` §4B.4; `docs/business-rules.md` §6–§7; `docs/PRD.md` §3.2; `docs/decisions.md` D36/D41.

## Global Constraints

- Tanpa package baru dan tanpa migration baru; jangan mengubah migration yang sudah dijalankan.
- `harga_satuan` dan `biaya_jasa_racik` selalu 0 saat dokter meresepkan; tidak ada input, kolom, atau teks harga/subtotal di form, detail, maupun cetak.
- Stok hanya informasi baca: jumlahkan `apt_stok_batch.jumlah_sisa` yang `tanggal_kedaluwarsa >= hari ini`; jangan memotong stok.
- Racikan memakai baris bahan `erm_resep_racikan_bahan`; template `mtr_racikan` disalin, bukan direferensikan hidup.
- Copy riwayat hanya menyalin item, bukan harga; pre-fill form lewat endpoint JSON.
- Rujukan lab: dua modal terpisah (Lab dan Radiologi), masing-masing hanya menampilkan kategorinya; tanpa field kelas/ruangan.
- Validasi dan pesan UI berbahasa Indonesia; semua route memakai nama.
- Perubahan PHP diakhiri `vendor/bin/pint --dirty --format agent`; blade diverifikasi `php artisan view:cache`.
- Jangan menghapus route/tabel form khusus poli lama, odontogram, atau tindakan.

## Review Focus

1. **Obat yang sudah di-soft-delete tetapi tersimpan di riwayat** — copy riwayat tidak boleh membuat submit 500; validasi `exists` harus menolak obat terhapus dan dokter dapat menggantinya.
2. **Bahan racikan duplikat** — satu racikan dengan obat yang sama dua kali harus ditolak di validasi, bukan menghasilkan baris ganda.
3. **Harga diisi apoteker setelah validasi** — halaman detail dan cetak tetap tidak boleh menampilkan harga meskipun `harga_satuan` sudah bernilai.
4. **Stok lintas batch** — batch kedaluwarsa tidak boleh ikut dijumlahkan; stok 0 tetap boleh diresepkan tetapi angkanya terlihat.
5. **Pengguna tanpa izin rujukan lab** — tombol/modal tidak tampil, dan POST langsung tetap 403.

---

## Before You Start

- Working tree saat ini berisi perubahan 4B.3 yang belum di-commit. Commit atau stash dulu sebagai `feat: ... (fase 4B.3)` supaya commit 4B.4 terpisah; jangan mencampur.
- Baseline sebelum 4B.4: `577 passed, 2046 assertions`.
- Recon menemukan bug: `RujukanLabService::buat()` menulis `catatan`, padahal kolomnya `catatan_klinis`; Laravel 13 membuang atribut yang bukan kolom sehingga catatan dokter selama ini hilang. Task 5 memperbaikinya dan menambah tes.
- Recon mengonfirmasi: `buatResep()` sudah memancarkan `ResepDiterbitkan`; `tambahItem()` memakai `Obat::findOrFail()` (jadi tes rollback mengharapkan `ModelNotFoundException`); `routes/registrasi.php` baris 48–51 sudah berurutan `resep`, `resep/create`, POST `resep`, `resep/{resep}`; `PemeriksaanController::edit` mengembalikan array view (baris 74–82) sehingga `labList` cukup ditambahkan di sana.

---

### Task 1: Layanan e-Resep — stok, riwayat, simpan atomik

**Files:**
- Modify: `app/Services/Erm/ResepService.php`
- Test: `tests/Feature/ResepServiceTest.php`

**Interfaces:**
- Consumes: `Pemeriksaan`, `Resep`, `ResepItem`, `ResepRacikanBahan`, `StokBatch`, `Obat`, `Racikan`.
- Produces:
  - `ResepService::RUTE: array<string, string>` — `PO`=>`Oral`, `SL`=>`Sublingual`, `PR`=>`Rektal`, `TOP`=>`Topikal`, `INH`=>`Inhalasi`, `IM`=>`Intramuskular`, `IV`=>`Intravena`, `SC`=>`Subkutan`.
  - `buatDenganItem(Pemeriksaan $pemeriksaan, array $items, User $oleh): Resep` — satu transaksi untuk resep + semua item.
  - `stokTersedia(): array<int, float>` — `obat_id => total jumlah_sisa` batch belum kedaluwarsa.
  - `riwayatSebelumnya(Pemeriksaan $pemeriksaan): ?Resep` — resep terakhir pasien dari kunjungan lain, status bukan `batal`.
  - `payloadRiwayat(Resep $resep): array<int, array<string, mixed>>` — item siap dikirim ke JS form; tanpa harga.
  - `tambahItem()` mengisi `nama_rute` dari `RUTE` bila `nama_rute` tidak dikirim.

- [ ] **Step 1: Tulis tes gagal di `tests/Feature/ResepServiceTest.php`**

Tambahkan tes berikut (nama dan assertion persis):

```php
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
    ], $user))->toThrow(Illuminate\Database\Eloquent\ModelNotFoundException::class);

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
```

Tambahkan import yang diperlukan: `App\Models\Apotek\StokBatch`, `App\Models\Erm\Pemeriksaan`, `App\Models\Erm\Resep`, `App\Models\Erm\ResepItem`, `App\Models\Registrasi\Kunjungan`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepServiceTest.php --compact`
Expected: FAIL karena `buatDenganItem`, `stokTersedia`, `riwayatSebelumnya`, `payloadRiwayat`, dan fallback `nama_rute` belum ada.

- [ ] **Step 3: Implementasi di `app/Services/Erm/ResepService.php`**

Tambahkan `use App\Models\Apotek\StokBatch;` dan method berikut.

`buatDenganItem` membungkus `buatResep()` + loop `tambahItem()` dalam `DB::transaction()`; jangan menangkap exception agar rollback total.

`stokTersedia`:

```php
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
```

`riwayatSebelumnya`:

```php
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
        ->with(['resepItem.resepRacikanBahan'])
        ->orderByDesc('id')
        ->first();
}
```

`payloadRiwayat` memetakan setiap item ke array dengan kunci yang diuji di atas; cast `jumlah`, `dosis`, `frekuensi`, `periode`, `lama_hari` ke angka, dan `bahan` berisi `obat_id`, `jumlah_bahan`, `satuan_id`. Jangan sertakan `harga_satuan`/`biaya_jasa_racik`.

Di `tambahItem`, ganti baris `$namaRute = $data['nama_rute'] ?? null;` menjadi:

```php
$namaRute = $data['nama_rute'] ?? (self::RUTE[$kodeRute] ?? null);
```

- [ ] **Step 4: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepServiceTest.php --compact`
Expected: PASS (tes lama + 6 tes baru).

- [ ] **Step 5: Commit**

```bash
git add app/Services/Erm/ResepService.php tests/Feature/ResepServiceTest.php
git commit -m "feat: layanan e-resep tanpa harga dan riwayat (fase 4B.4)"
```

---

### Task 2: FormRequest, controller, dan route e-Resep

**Files:**
- Modify: `app/Http/Requests/Master/SimpanResepRequest.php`
- Modify: `app/Http/Controllers/Master/ResepController.php`
- Modify: `routes/registrasi.php`
- Test: `tests/Feature/ResepUiTest.php` (create)

**Interfaces:**
- Consumes: semua method Task 1.
- Produces:
  - Route `GET resep/riwayat` name `resep.riwayat` (JSON; query `pemeriksaan_id`).
  - Route `GET resep/{resep}/cetak` name `resep.cetak` (dipakai Task 4).
  - `ResepController::create(Request $request, ResepService $layanan): View` mengirim `$pemeriksaan`, `$obatList`, `$racikanList`, `$satuanList`, `$riwayat`.
  - `ResepController::riwayat(Request $request, ResepService $layanan): JsonResponse`.
  - `ResepController::store` memakai `buatDenganItem()`.

- [ ] **Step 1: Tulis tes gagal `tests/Feature/ResepUiTest.php`**

Buat helper unik `setupPemeriksaanUntukResepUi(): array` dengan pola `setupPemeriksaanForResep()` di `ResepServiceTest.php`, tetapi user dibuat lewat `penggunaDenganIzin(['erm.resep'], ['dokter_id' => $dokter->id])` dan `Dokter::factory()` diberi `no_sip` => `SIP-123`. Kembalikan `[$pemeriksaan, $user, $dokter, $pasien]`.

Tes:

```php
test('endpoint riwayat mengembalikan item kunjungan sebelumnya tanpa harga', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    // buat kunjungan/pemeriksaan lama + resep + item seperti tes Task 1

    $this->actingAs($user)
        ->getJson(route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonCount(1, 'items')
        ->assertJsonPath('items.0.obat_id', $obat->id)
        ->assertJsonPath('items.0.kode_rute', 'PO')
        ->assertJsonMissingPath('items.0.harga_satuan')
        ->assertJsonMissingPath('items.0.biaya_jasa_racik');
});

test('store resep menyimpan harga nol dan aturan pakai otomatis', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatUji();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
        ]],
    ])->assertRedirect(route('resep.show', Resep::first()));

    $item = ResepItem::firstOrFail();
    expect((float) $item->harga_satuan)->toBe(0.0)
        ->and((float) $item->biaya_jasa_racik)->toBe(0.0)
        ->and($item->aturan_pakai)->toContain('1 tablet');
});

test('store resep menolak harga yang dikirim dari luar form', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatUji();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'harga_satuan' => 99999, 'biaya_jasa_racik' => 5000,
        ]],
    ])->assertSessionHasErrors(['items.0.harga_satuan', 'items.0.biaya_jasa_racik']);

    expect(Resep::count())->toBe(0);
});

test('store resep menolak racikan tanpa bahan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $this->actingAs($user)->post(route('resep.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'items' => [[
            'jenis' => 'racikan', 'nama_racikan' => 'Puyer', 'jumlah' => 1,
            'dosis' => 1, 'satuan_dosis' => 'bungkus', 'frekuensi' => 1,
            'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 1,
            'bahan' => [],
        ]],
    ])->assertSessionHasErrors('items.0.bahan');

    expect(Resep::count())->toBe(0);
});
```

Tambahkan juga tes obat soft-deleted ditolak (buat obat, `$obat->delete()`, POST item reguler, `assertSessionHasErrors('items.0.obat_id')`) dan racikan dengan bahan obat sama dua kali ditolak (`assertSessionHasErrors('items.0.bahan')`).

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php --compact`
Expected: FAIL karena route `resep.riwayat` belum ada, validasi masih `items => nullable`, dan `store` masih memakai JSON/`buatResep` terpisah.

- [ ] **Step 3: Isi `SimpanResepRequest::rules()`**

Gunakan aturan berikut (pesan Indonesia untuk field utama):

```php
'pemeriksaan_id' => ['required', 'exists:erm_pemeriksaan,id'],
'items' => ['required', 'array', 'min:1'],
'items.*.jenis' => ['required', Rule::in(['reguler', 'racikan'])],
'items.*.jumlah' => ['required', 'numeric', 'gt:0'],
'items.*.dosis' => ['required', 'numeric', 'gt:0'],
'items.*.satuan_dosis' => ['required', 'string', 'max:30'],
'items.*.frekuensi' => ['required', 'integer', 'min:1'],
'items.*.periode' => ['required', 'integer', 'min:1'],
'items.*.satuan_periode' => ['required', Rule::in(['jam', 'hari', 'minggu'])],
'items.*.kode_rute' => ['required', Rule::in(array_keys(ResepService::RUTE))],
'items.*.lama_hari' => ['required', 'integer', 'min:1'],
'items.*.aturan_tambahan' => ['nullable', 'string', 'max:255'],
'items.*.obat_id' => ['nullable', Rule::exists('mtr_obat', 'id')->whereNull('deleted_at')],
'items.*.nama_racikan' => ['nullable', 'string', 'max:150'],
'items.*.bahan' => ['nullable', 'array'],
'items.*.bahan.*.obat_id' => ['required', Rule::exists('mtr_obat', 'id')->whereNull('deleted_at')],
'items.*.bahan.*.jumlah_bahan' => ['required', 'numeric', 'gt:0'],
'items.*.bahan.*.satuan_id' => ['required', Rule::exists('mtr_satuan', 'id')->whereNull('deleted_at')],
'items.*.harga_satuan' => ['prohibited'],
'items.*.biaya_jasa_racik' => ['prohibited'],
```

Tambahkan `withValidator()` dengan pola `SimpanRacikanRequest`:
- item `reguler` tanpa `obat_id` → error `items.{index}.obat_id` "Obat wajib dipilih.";
- item `racikan` tanpa `bahan` → error `items.{index}.bahan` "Racikan wajib memiliki minimal satu bahan.";
- racikan dengan `obat_id` bahan duplikat → error `items.{index}.bahan` "Obat yang sama tidak boleh dobel dalam satu racikan."

- [ ] **Step 4: Ubah `ResepController`**

Middleware:
```php
new Middleware('izin:erm.resep,lihat', only: ['index', 'show', 'cetak']),
new Middleware('izin:erm.resep,tambah', only: ['create', 'store', 'riwayat']),
```

`create()`:
- muat `Pemeriksaan::with('kunjungan.pasien', 'poli', 'dokter')`;
- `$obatList = Obat::with('satuan')->where('aktif', true)->orderBy('nama')->get();`
- tempelkan `stok_tersedia` dari `$layanan->stokTersedia()` ke tiap obat (`$obat->stok_tersedia = $stok[$obat->id] ?? 0.0;`);
- `$racikanList = Racikan::with('racikanBahan.obat', 'racikanBahan.satuan')->where('aktif', true)->orderBy('nama_menu')->get();`
- `$satuanList = Satuan::orderBy('nama')->get();`
- `$riwayat = $pemeriksaan ? $layanan->riwayatSebelumnya($pemeriksaan) : null;`
- kirim semua ke view.

`riwayat()`:
```php
$pemeriksaan = Pemeriksaan::with('kunjungan.pasien')->findOrFail($request->query('pemeriksaan_id'));
$riwayat = $layanan->riwayatSebelumnya($pemeriksaan);

return response()->json([
    'no_resep' => $riwayat?->no_resep,
    'items' => $riwayat ? $layanan->payloadRiwayat($riwayat) : [],
]);
```

`store()`:
```php
$pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
$resep = $layanan->buatDenganItem($pemeriksaan, $request->validated('items'), $request->user());

return redirect()->route('resep.show', $resep)->with('sukses', 'Resep dibuat.');
```
Hapus cabang `is_string($items)`/`json_decode` karena textarea JSON sudah dihapus.

Tambahkan `cetak()` minimal sebagai placeholder view `master.resep.cetak` (isi lengkap di Task 4), atau kerjakan Task 4 bersamaan; route-nya harus ada agar tes Task 2 tidak error. Jika placeholder, cukup `abort(501)` sementara dan ganti di Task 4.

`show()` tambahkan eager load `dokter`, `resepItem.obat.satuan`, dan `resepItem.resepRacikanBahan.satuan`.

- [ ] **Step 5: Tambah route di `routes/registrasi.php`**

```php
Route::get('resep/riwayat', [ResepController::class, 'riwayat'])->name('resep.riwayat');
Route::get('resep/{resep}/cetak', [ResepController::class, 'cetak'])->name('resep.cetak');
```

Letakkan `resep/riwayat` sebelum `resep/{resep}` (baris 51 saat ini) agar tidak dianggap parameter; `resep/create` (baris 49) tetap sebelum keduanya. `resep/{resep}/cetak` boleh setelah `resep/{resep}`.

- [ ] **Step 6: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php tests/Feature/ResepServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Requests/Master/SimpanResepRequest.php app/Http/Controllers/Master/ResepController.php routes/registrasi.php tests/Feature/ResepUiTest.php
git commit -m "feat: validasi dan endpoint e-resep terstruktur (fase 4B.4)"
```

---

### Task 3: Form e-Resep dinamis dan halaman detail tanpa harga

**Files:**
- Modify: `resources/views/master/resep/create.blade.php`
- Modify: `resources/views/master/resep/show.blade.php`
- Test: `tests/Feature/ResepUiTest.php`

**Interfaces:**
- Consumes: data dari `ResepController::create`, route `resep.riwayat`, route `resep.store`.
- Produces: form yang mengirim `items[N][...]` sesuai aturan Task 2; tombol `#copy-riwayat`; halaman detail tanpa kolom harga.

- [ ] **Step 1: Tulis tes gagal**

```php
test('form e-resep menampilkan stok dan tanpa harga', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatUji();
    StokBatch::create([
        'obat_id' => $obat->id, 'nomor_bets' => 'VALID',
        'tanggal_kedaluwarsa' => today()->addMonth(), 'jumlah_masuk' => 7, 'jumlah_sisa' => 7,
    ]);

    $this->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertSee('Paracetamol')
        ->assertSee('stok 7')
        ->assertSee('Tambah Obat')
        ->assertSee('Tambah Racikan')
        ->assertDontSee('Harga Satuan')
        ->assertDontSee('Subtotal');
});

test('form e-resep menampilkan tombol copy riwayat jika ada resep sebelumnya', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    // buat resep lama + item seperti Task 1

    $this->actingAs($user)
        ->get(route('resep.create', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertSee('Copy Riwayat e-Resep')
        ->assertSee('name="items[0][jenis]"', false);
});
```

Tambahkan tes halaman detail:
```php
test('detail resep tidak menampilkan harga dan menampilkan bahan racikan', function () {
    // buat resep + item racikan + bahan
    $this->actingAs($user)->get(route('resep.show', $resep))
        ->assertOk()
        ->assertSee('Puyer')
        ->assertSee('Paracetamol')
        ->assertDontSee('Harga Satuan')
        ->assertDontSee('Subtotal');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php --compact`
Expected: FAIL karena form masih textarea JSON dan detail masih menampilkan "Harga Satuan".

- [ ] **Step 3: Tulis ulang `create.blade.php`**

Struktur:
- blok `$errors` di atas.
- form "Muat" ID pemeriksaan tetap.
- kartu identitas pasien: nama, no RM, poli, dokter, tanggal.
- kartu "Riwayat e-Resep" bila `$riwayat`: no resep, tanggal, daftar item (nama + jumlah + aturan pakai), tombol `<button type="button" id="copy-riwayat" data-url="{{ route('resep.riwayat', ['pemeriksaan_id' => $pemeriksaan->id]) }}">Copy Riwayat e-Resep</button>`.
- form utama `method="post" action="{{ route('resep.store') }}"`:
  - hidden `pemeriksaan_id`;
  - `<div id="item-list"></div>`;
  - tombol `type="button"` `#tambah-reguler` dan `#tambah-racikan`;
  - tombol submit "Simpan Resep".
- `<template id="tpl-reguler">`, `<template id="tpl-racikan">`, `<template id="tpl-bahan">` dengan nama field `items[__INDEX__][...]` dan `items[__INDEX__][bahan][__B__][...]`.
- Field reguler: `obat_id` (select, opsi `{{ $obat->nama }} ({{ $obat->satuan?->nama }}) - stok {{ (float) $obat->stok_tersedia }}`), `jumlah`, `dosis`, `satuan_dosis` (input + datalist `$satuanList`), `frekuensi`, `periode`, `satuan_periode` (jam/hari/minggu), `kode_rute` (select dari `ResepService::RUTE`; tampilkan `kode - nama`), `lama_hari`, `aturan_tambahan`.
- Field racikan: `nama_racikan`, select template (tanpa name) dari `$racikanList`, field dosis yang sama, `bahan-list`, tombol tambah bahan, tombol hapus.
- Field bahan: select obat, `jumlah_bahan` (step 0.001), select `satuan_id` dari `$satuanList`, tombol hapus.
- Tidak ada input/teks harga, subtotal, depo, kelas, asuransi, perusahaan, PRB, konsultan, kronis, kategori, jenis pasien, atau iter.

JS minimal (vanilla, pola seperti `pemeriksaan/edit.blade.php`):
- `itemIndex` monoton; `data-bahan-index` per kartu racikan monoton agar indeks tidak bentrok setelah hapus baris.
- `tambahItem(jenis, data)` meng-clone template, mengganti `__INDEX__`/`__B__`, mengisi nilai dari `data` bila ada.
- `tambahBahan(card, index, data)` meng-clone `tpl-bahan`, memakai counter `data-bahan-index`, mengisi nilai, memasang hapus.
- select template racikan: ambil `window.racikanTemplates[this.value]`, isi `nama_racikan` bila kosong, kosongkan `bahan-list`, tambah bahan sesuai template.
- `window.racikanTemplates = @json(...)` berisi `nama` dan `bahan` (`obat_id`, `jumlah_bahan`, `satuan_id`) dari `$racikanList`.
- `oldItems = @json(old('items', []))`; jika array dan tidak kosong, render ulang item lama; jika kosong, mulai dengan satu baris reguler.
- `#copy-riwayat`: konfirmasi bila sudah ada item, `fetch(this.dataset.url, {headers: {Accept: 'application/json'}})`, kosongkan `#item-list`, render tiap item.
- submit listener: jika `#item-list` kosong, `alert('Tambahkan minimal satu item.')` dan cegah submit.
- Tombol tambah/hapus selalu `type="button"`.

- [ ] **Step 4: Ubah `show.blade.php`**

- Hapus kolom "Harga Satuan" dan sel `number_format`.
- Tampilkan bahan racikan di bawah nama racikan: `{{ $bahan->obat?->nama }} {{ $bahan->jumlah_bahan }} {{ $bahan->satuan?->nama }}`.
- Tampilkan dokter + SIP di ringkasan (opsional, membantu pratinjau): `{{ $resep->dokter?->nama }}` dan `SIP: {{ $resep->dokter?->no_sip ?? '-' }}`.
- Tambahkan tombol "Cetak Resep" ke `route('resep.cetak', $resep)`.
- Jika `$resep->status !== 'diterbitkan'`, tampilkan alert "Resep sudah {{ $resep->status }} dan tidak dapat diubah."

- [ ] **Step 5: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php --compact`
Expected: PASS.

- [ ] **Step 6: Verifikasi Blade**

Run: `php artisan view:cache`
Expected: tidak ada error kompilasi.

- [ ] **Step 7: Commit**

```bash
git add resources/views/master/resep/create.blade.php resources/views/master/resep/show.blade.php tests/Feature/ResepUiTest.php
git commit -m "feat: form e-resep terstruktur dan copy riwayat (fase 4B.4)"
```

---

### Task 4: Cetak/pratinjau resep A4

**Files:**
- Create: `resources/views/master/resep/cetak.blade.php`
- Modify: `app/Http/Controllers/Master/ResepController.php` (method `cetak`)
- Test: `tests/Feature/ResepUiTest.php`

**Interfaces:**
- Consumes: route `resep.cetak` dari Task 2, relasi `resep.dokter`, `resep.pemeriksaan.kunjungan.pasien`, `resep.resepItem.*`.
- Produces: halaman cetak standalone dengan kop, `R/`, identitas pasien, dokter + SIP, aturan pakai, tanpa harga.

- [ ] **Step 1: Tulis tes gagal**

```php
test('cetak resep memuat kop, R/, SIP dokter dan tanpa harga', function () {
    [$pemeriksaan, $user, $dokter, $pasien] = setupPemeriksaanUntukResepUi();
    $obat = buatObatUji();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, $user);
    $item = app(ResepService::class)->tambahItem($resep, [
        'jenis' => 'reguler', 'obat_id' => $obat->id, 'jumlah' => 10,
        'dosis' => 1, 'satuan_dosis' => 'tablet', 'frekuensi' => 3,
        'periode' => 1, 'satuan_periode' => 'hari', 'kode_rute' => 'PO', 'lama_hari' => 5,
    ], $user);
    $item->update(['harga_satuan' => 5000]); // simulasikan harga diisi apoteker

    $this->actingAs($user)
        ->get(route('resep.cetak', $resep))
        ->assertOk()
        ->assertSee('KLINIK AVICENA')
        ->assertSee('R/')
        ->assertSee($pasien->nama_lengkap)
        ->assertSee($dokter->nama)
        ->assertSee('SIP-123')
        ->assertSee($item->aturan_pakai)
        ->assertDontSee('Harga')
        ->assertDontSee('Subtotal')
        ->assertDontSee('5.000');

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'aksi' => 'cetak_resep',
        'nama_tabel' => 'erm_resep',
        'data_id' => $resep->id,
    ]);
});

test('cetak resep ditolak tanpa izin lihat', function () {
    [$pemeriksaan, , , ] = setupPemeriksaanUntukResepUi();
    $resep = app(ResepService::class)->buatResep($pemeriksaan, User::factory()->create());

    $this->actingAs(penggunaHanyaLihat('dasbor'))
        ->get(route('resep.cetak', $resep))
        ->assertForbidden();
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php --filter="cetak resep" --compact`
Expected: FAIL karena route masih placeholder/501 atau view belum ada.

- [ ] **Step 3: Implementasi `ResepController::cetak()`**

```php
public function cetak(Resep $resep): View
{
    $resep->load([
        'pemeriksaan.kunjungan.pasien', 'dokter',
        'resepItem.obat.satuan', 'resepItem.resepRacikanBahan.obat',
        'resepItem.resepRacikanBahan.satuan',
    ]);

    LogAktivitas::catat(request()->user(), 'cetak_resep', 'erm_resep', $resep->id);

    return view('master.resep.cetak', ['resep' => $resep]);
}
```

Tambahkan `use App\Models\Sys\LogAktivitas;`.

- [ ] **Step 4: Buat `cetak.blade.php`**

Ikuti pola `resources/views/lab/hasil/cetak.blade.php`:
- `<!DOCTYPE html>`, `@page { size: A4; margin: 15mm; }`, font serif, `.kop` dengan `KLINIK AVICENA` dan baris alamat yang sama seperti cetak lab.
- Judul "RESEP".
- Meta: No. Resep, Tanggal (`$resep->created_at->format('d-m-Y')`), Nama Pasien, No. RM, TTL/JK, Dokter, SIP.
- Daftar item: setiap item diawali `<strong>R/</strong>`.
  - Reguler: nama obat, jumlah + `$item->obat?->satuan?->nama`, lalu `S: {{ $item->aturan_pakai }}`.
  - Racikan: nama racikan, jumlah bungkus, daftar bahan (`$bahan->obat?->nama`, `$bahan->jumlah_bahan`, `$bahan->satuan?->nama`), lalu `S: {{ $item->aturan_pakai }}`.
- Tanda tangan dokter: nama + `SIP: {{ $resep->dokter?->no_sip ?? '-' }}`.
- `.no-print` dengan tombol `window.print()` dan link kembali ke `route('resep.show', $resep)`.
- Tidak ada teks/kolom harga, subtotal, atau `number_format` uang.

- [ ] **Step 5: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/ResepUiTest.php --filter="cetak resep" --compact`
Expected: PASS.

- [ ] **Step 6: Verifikasi Blade**

Run: `php artisan view:cache`
Expected: tidak ada error.

- [ ] **Step 7: Commit**

```bash
git add app/Http/Controllers/Master/ResepController.php resources/views/master/resep/cetak.blade.php tests/Feature/ResepUiTest.php
git commit -m "feat: cetak resep dengan SIP dokter (fase 4B.4)"
```

---

### Task 5: Perbaiki catatan rujukan dan tambah modal Lab/Radiologi di ERM

**Files:**
- Modify: `app/Services/Erm/RujukanLabService.php`
- Modify: `app/Http/Requests/Master/SimpanRujukanLabRequest.php`
- Modify: `app/Http/Controllers/Master/RujukanLabController.php`
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php`
- Create: `resources/views/master/rujukan_lab/_modal.blade.php`
- Modify: `resources/views/master/pemeriksaan/edit.blade.php`
- Modify: `resources/views/master/rujukan_lab/show.blade.php`
- Modify: `resources/views/master/rujukan_lab/create.blade.php` (blok error)
- Test: `tests/Feature/RujukanLabServiceTest.php`
- Test: `tests/Feature/RujukanLabUiTest.php` (create)

**Interfaces:**
- Consumes: `PemeriksaanLab.kategori` (`lab`/`radiologi`), route `rujukan-lab.store`.
- Produces:
  - `RujukanLabService::buat()` menyimpan `catatan_klinis`.
  - `PemeriksaanController::edit` mengirim `$labList` terkelompok per kategori.
  - Partial `master.rujukan_lab._modal` dengan parameter `$idModal`, `$judul`, `$label`, `$daftar`, `$pemeriksaan`.
  - `RujukanLabController::store` redirect ke `pemeriksaan.edit` bila `asal = erm`, selain itu ke `rujukan-lab.index`.

- [ ] **Step 1: Tulis tes gagal**

Di `tests/Feature/RujukanLabServiceTest.php` tambahkan:

```php
test('catatan klinis rujukan tersimpan', function () {
    [$pemeriksaan, $user] = setupPemeriksaanForRujukan();
    $lab = PemeriksaanLab::create(['kode' => 'LAB01', 'nama' => 'Darah Lengkap', 'tarif' => 25000, 'aktif' => true]);

    $rujukan = app(RujukanLabService::class)->buat($pemeriksaan, [$lab->id], 'Cek fungsi hati', $user);

    expect($rujukan->fresh()->catatan_klinis)->toBe('Cek fungsi hati');
});
```

Buat `tests/Feature/RujukanLabUiTest.php` dengan helper `setupErmUntukRujukanUi()`:
- poli INT + poli LAB, pasien, dokter dengan nama `Dr. Uji`;
- user `penggunaDenganIzin(['erm.pemeriksaan', 'erm.rujukan_lab'], ['dokter_id' => $dokter->id])`;
- kunjungan + TTV + antrean + panggil + `PemeriksaanService::mulai`;
- buat `PemeriksaanLab` kategori `lab` (`Darah Lengkap`) dan `radiologi` (`Rontgen Thorax`).

Tes:

```php
test('ERM menampilkan dua modal rujukan tanpa kelas dan ruangan', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('id="modal-rujukan-lab"', false)
        ->assertSee('id="modal-rujukan-radiologi"', false)
        ->assertSeeInOrder(['id="modal-rujukan-lab"', 'Darah Lengkap', 'id="modal-rujukan-radiologi"', 'Rontgen Thorax'], false)
        ->assertSee($pemeriksaan->kunjungan->pasien->nama_lengkap)
        ->assertSee($pemeriksaan->dokter->nama)
        ->assertDontSee('Kelas')
        ->assertDontSee('Ruangan');
});

test('store rujukan dari modal menyimpan catatan dan kembali ke ERM', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();

    $this->actingAs($user)->post(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'catatan' => 'Cek fungsi hati',
        'asal' => 'erm',
    ])->assertRedirect(route('pemeriksaan.edit', $pemeriksaan));

    expect(RujukanLab::firstOrFail()->catatan_klinis)->toBe('Cek fungsi hati');
});

test('pengguna tanpa izin rujukan lab tidak melihat tombol modal', function () {
    [$pemeriksaan, , $dokter] = setupErmUntukRujukanUi();
    $user = penggunaDenganIzin(['erm.pemeriksaan'], ['dokter_id' => $dokter->id]);

    $this->actingAs($user)
        ->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertDontSee('id="modal-rujukan-lab"', false)
        ->assertDontSee('id="modal-rujukan-radiologi"', false);
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `vendor/bin/pest tests/Feature/RujukanLabServiceTest.php tests/Feature/RujukanLabUiTest.php --compact`
Expected: FAIL karena catatan tidak tersimpan, modal belum ada, dan `asal` belum ditangani.

- [ ] **Step 3: Perbaiki service dan request**

Di `RujukanLabService::buat()`, ganti `'catatan' => $catatan` menjadi `'catatan_klinis' => $catatan`.

Di `SimpanRujukanLabRequest::rules()`:
- `pemeriksaan_lab_ids.*` tambahkan `distinct`;
- `catatan` menjadi `nullable|string|max:1000`;
- tambahkan `'asal' => ['nullable', Rule::in(['erm'])]`.

- [ ] **Step 4: Ubah redirect `RujukanLabController::store`**

```php
$pemeriksaan = Pemeriksaan::findOrFail($request->input('pemeriksaan_id'));
$layanan->buat($pemeriksaan, $request->input('pemeriksaan_lab_ids'), $request->input('catatan'), $request->user());

if ($request->input('asal') === 'erm') {
    return redirect()->route('pemeriksaan.edit', $pemeriksaan)->with('sukses', 'Rujukan lab dibuat.');
}

return redirect()->route('rujukan-lab.index')->with('sukses', 'Rujukan lab dibuat.');
```

- [ ] **Step 5: Kirim data modal dari `PemeriksaanController::edit`**

Tambahkan `use App\Models\Master\PemeriksaanLab;` dan:

```php
'labList' => PemeriksaanLab::where('aktif', true)->orderBy('nama')->get()->groupBy('kategori'),
```

- [ ] **Step 6: Buat partial `_modal.blade.php`**

Struktur:
- `.modal.fade` id `{{ $idModal }}`;
- form `method="post" action="{{ route('rujukan-lab.store') }}"`;
- hidden `pemeriksaan_id`, hidden `asal` = `erm`;
- header judul `{{ $judul }}`;
- body: pasien (`$pemeriksaan->kunjungan?->pasien?->nama_lengkap`), dokter (`$pemeriksaan->dokter?->nama`), tanggal (`now()->format('d-m-Y H:i')`);
- checkbox `name="pemeriksaan_lab_ids[]"` untuk setiap `$daftar`, label `{{ $lab->nama }} ({{ $lab->kode }})`, id unik `{{ $idModal }}-{{ $lab->id }}`;
- jika `$daftar` kosong: "Belum ada pemeriksaan {{ strtolower($label) }}.";
- textarea `catatan` maxlength 1000, label "Catatan Dokter";
- footer tombol Batal (`data-bs-dismiss="modal"`) dan "Kirim Rujukan".
- Tidak ada field/teks kelas atau ruangan.

- [ ] **Step 7: Integrasikan di `pemeriksaan/edit.blade.php`**

Ganti dua link `rujukan-lab.create` di blok planning dengan:

```blade
@izin('erm.rujukan_lab', 'tambah')
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-rujukan-lab">Rujuk Lab</button>
    <button type="button" class="btn btn-sm btn-outline-primary" data-bs-toggle="modal" data-bs-target="#modal-rujukan-radiologi">Rujuk Radiologi</button>
@endizin
```

Setelah blok modal riwayat lab/radiologi, tambahkan (hanya bila `$bolehUbah`):

```blade
@if ($bolehUbah)
    @izin('erm.rujukan_lab', 'tambah')
        @include('master.rujukan_lab._modal', [
            'idModal' => 'modal-rujukan-lab',
            'judul' => 'Rujuk Laboratorium',
            'label' => 'Laboratorium',
            'daftar' => $labList->get('lab', collect()),
            'pemeriksaan' => $pemeriksaan,
        ])
        @include('master.rujukan_lab._modal', [
            'idModal' => 'modal-rujukan-radiologi',
            'judul' => 'Rujuk Radiologi',
            'label' => 'Radiologi',
            'daftar' => $labList->get('radiologi', collect()),
            'pemeriksaan' => $pemeriksaan,
        ])
    @endizin
@endif
```

Tambahkan blok `$errors` yang sudah ada di atas; tidak perlu duplikasi.

- [ ] **Step 8: Tampilkan catatan dan blok error di halaman rujukan**

- `resources/views/master/rujukan_lab/show.blade.php`: tampilkan `@if ($rujukanLab->catatan_klinis) <p>Catatan: {{ $rujukanLab->catatan_klinis }}</p> @endif`.
- `resources/views/master/rujukan_lab/create.blade.php`: tambahkan blok `$errors` di atas form agar validasi halaman mandiri terlihat.

- [ ] **Step 9: Jalankan tes, pastikan lulus**

Run: `vendor/bin/pest tests/Feature/RujukanLabServiceTest.php tests/Feature/RujukanLabUiTest.php --compact`
Expected: PASS.

- [ ] **Step 10: Verifikasi Blade**

Run: `php artisan view:cache`
Expected: tidak ada error.

- [ ] **Step 11: Commit**

```bash
git add app/Services/Erm/RujukanLabService.php app/Http/Requests/Master/SimpanRujukanLabRequest.php app/Http/Controllers/Master/RujukanLabController.php app/Http/Controllers/Master/PemeriksaanController.php resources/views/master/rujukan_lab/_modal.blade.php resources/views/master/rujukan_lab/show.blade.php resources/views/master/rujukan_lab/create.blade.php resources/views/master/pemeriksaan/edit.blade.php tests/Feature/RujukanLabServiceTest.php tests/Feature/RujukanLabUiTest.php
git commit -m "feat: modal rujukan lab dan radiologi di ERM (fase 4B.4)"
```

---

### Task 6: Dokumentasi dan verifikasi penuh

**Files:**
- Modify: `docs/business-rules.md`
- Modify: `docs/roadmap.md`

**Interfaces:**
- Consumes: seluruh hasil Task 1–5.
- Produces: dokumen sesuai perilaku baru; suite hijau.

- [ ] **Step 1: Perbarui `docs/business-rules.md`**

§6 tambahkan satu baris setelah aturan harga:
- "Stok tersedia ditampilkan hanya-baca di form dokter (jumlah batch belum kedaluwarsa); stok tidak dipotong sampai apoteker menyerahkan."

§7 tambahkan satu baris:
- "Rujukan dari dokter dibuat lewat modal di form ERM: identitas pasien/dokter/tanggal, catatan dokter, pilihan dikelompokkan Lab/Radiologi; tidak ada kelas/ruangan."

- [ ] **Step 2: Perbarui `docs/roadmap.md`**

Tandai 4B.4 selesai dengan tanggal 15 Nov 2026, mengikuti format baris 4B.3.

- [ ] **Step 3: Jalankan seluruh tes**

Run: `php artisan test --compact`
Expected: PASS; jumlah tes = baseline 577 + tes baru (minimal 6 service + 8 UI + 3 rujukan UI + 1 rujukan service). Tidak boleh ada failure.

- [ ] **Step 4: Format PHP**

Run: `vendor/bin/pint --dirty --format agent`
Expected: tidak ada file yang perlu diubah setelah format.

- [ ] **Step 5: Verifikasi route dan Blade**

```bash
php artisan route:list --name=resep
php artisan route:list --name=rujukan-lab
php artisan view:cache
```

Expected: route `resep.riwayat` dan `resep.cetak` ada; tidak ada error Blade.

- [ ] **Step 6: Commit**

```bash
git add docs/business-rules.md docs/roadmap.md
git commit -m "docs: perbarui aturan e-resep dan rujukan lab (fase 4B.4)"
```

---

## Self-Review

- **Spec coverage:** tanpa harga (Task 1–4), stok (Task 1/3), racikan bahan (Task 1/2/3), copy riwayat (Task 1/2/3), hapus field terlarang (Task 3/5), cetak + SIP (Task 4), modal lab tanpa kelas/ruangan (Task 5), resep terkunci (Task 3).
- **Type consistency:** `buatDenganItem`, `stokTersedia`, `riwayatSebelumnya`, `payloadRiwayat`, `RUTE`, route `resep.riwayat`/`resep.cetak`, parameter `$idModal`/`$judul`/`$label`/`$daftar`/`$pemeriksaan` dipakai konsisten di task berikutnya.
- **Review Focus tests:** soft-delete (Task 2), bahan duplikat (Task 2), harga apoteker di cetak (Task 4), stok kedaluwarsa (Task 1), izin rujukan (Task 5).
- **Tidak ada migration/package baru.**
