# Pembatalan dan Perubahan Resep Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dokter dapat mengubah/membatalkan resep sebelum divalidasi, apoteker dapat membatalkan validasi dan membatalkan resep sebelum diracik, dan pembayaran tagihan farmasi ditolak selama masih ada resep aktif.

**Architecture:** Semua aturan status di Service (`Erm/ResepService`, `Apotek/ResepApotekService`, `Billing/PembayaranService`); controller tetap tipis dan hanya meneruskan. Alasan pembatalan memakai kolom `erm_resep.catatan` + `LogAktivitas` — tanpa migration. Penjaga pembayaran memeriksa resep aktif di dalam transaksi `bayar` yang sudah mengunci baris tagihan (jalur `serahkan` mengunci baris yang sama lewat `TagihanService`, jadi keduanya terserialisasi oleh lock yang ada).

**Tech Stack:** Laravel 13 / PHP 8.3, Pest, MySQL (InnoDB), Blade + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-17-pembatalan-perubahan-resep-design.md`

## Global Constraints

- Bahasa Indonesia untuk semua pesan validasi dan UI.
- Logika bisnis hanya di Service; controller hanya validasi → service → redirect/view.
- Setiap perubahan multi-tabel dalam `DB::transaction()`; baris yang berubah statusnya dikunci `lockForUpdate()`.
- Hak akses lewat middleware `izin:<kode_menu>,<aksi>`; kode menu tidak berubah (`erm.resep` dokter sudah `LTU`, `apotek.resep` apoteker sudah `LU` di `HakAksesAwalSeeder` — tidak ada perubahan seeder).
- Tanpa migration baru. Stok tidak disentuh oleh pekerjaan ini (validasi belum memotong stok; diracik/diserahkan adalah batas keras).
- `vendor/bin/pint --dirty --format agent` bersih dan tes terkait lulus sebelum commit tiap task.

## Review Focus

- Batalkan validasi sesudah pemeriksaan dikunci (tagihan lunas) harus ditolak — membuka kembali edit dokter yang mustahil adalah jebakan utama.
- Batal oleh dokter sesudah `divalidasi` harus ditolak di service, bukan hanya disembunyikan di UI.
- Ubah item tidak boleh menyentuh resep yang sudah punya pengeluaran stok — dijaga gerbang status `diterbitkan` (pengeluaran baru lahir di `diracik`).
- Pembayaran pertama (termasuk cicilan) saat resep masih aktif adalah pemicu jebakan lama; penjaga harus menolak pembayaran berapa pun jumlahnya, bukan hanya pelunasan.
- Kunjungan poli tanpa resep, semua resep `batal`, penjualan umum, dan tagihan lab harus tetap bisa dibayar.

---

### Task 1: Penjaga pembayaran — tolak bayar selama resep aktif

**Files:**
- Modify: `app/Services/Billing/PembayaranService.php` (`bayar`, setelah tagihan terkunci dan lolos cek status)
- Test: `tests/Feature/PembayaranServiceTest.php`

**Interfaces:**
- Consumes: pola yang ada — `Resep::whereHas('pemeriksaan', ...)` seperti `ResepApotekService::semuaResepDiserahkan`.
- Produces: perilaku baru `bayar()`; Task 4 mengandalkan bahwa sesudah pembayaran pertama tidak ada resep tertunda yang bisa dibatalkan farmasi dalam keadaan terkunci-setengah (batal farmasi tetap boleh, lihat Task 4).

- [ ] **Step 1: Write the failing test**

Tambahkan tes dengan pola fixture yang sudah ada di file itu (kunjungan poli + pemeriksaan + tagihan farmasi), dengan resep berstatus `diterbitkan` pada pemeriksaan tersebut:

```php
test('pembayaran farmasi ditolak selama resep masih aktif', function () {
    // fixture: tagihan farmasi belum_bayar milik kunjungan poli yang punya resep diterbitkan
    expect(fn () => app(PembayaranService::class)->bayar($tagihan, $metode, '10000', $kasir))
        ->toThrow(InvalidArgumentException::class);
});

test('pembayaran farmasi diterima setelah semua resep diserahkan atau batal', function () {
    // fixture sama, lalu set status semua resep menjadi diserahkan
    $pembayaran = app(PembayaranService::class)->bayar($tagihan, $metode, $tagihan->total, $kasir);
    expect($pembayaran->fresh()->tagihan->status)->toBe('lunas');
});

test('pembayaran farmasi diterima bila semua resep batal dan kunjungan tanpa resep tetap bisa dibayar', function () {
    // dua kasus: (a) semua resep berstatus batal -> bayar lolos;
    // (b) kunjungan poli tanpa resep sama sekali -> bayar lolos.
    // Keduanya membuktikan penjaga hanya menolak resep yang benar-benar aktif.
});
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact --filter="pembayaran farmasi ditolak selama resep masih aktif"`
Expected: FAIL — pembayaran berhasil dibuat, tidak ada exception.

- [ ] **Step 3: Implement guard in `PembayaranService::bayar`**

Sesudah `$terkunci` lolos cek status lunas/batal dan sebelum `Pembayaran::create`, tambahkan:

```php
if ($terkunci->jenis === 'farmasi' && $terkunci->kunjungan_id !== null) {
    $resepAktif = Resep::whereHas('pemeriksaan',
            fn ($q) => $q->where('kunjungan_id', $terkunci->kunjungan_id))
        ->whereNotIn('status', ['diserahkan', 'batal'])
        ->exists();

    if ($resepAktif) {
        throw new InvalidArgumentException(
            'Masih ada resep yang belum diserahkan atau dibatalkan. Selesaikan proses farmasi sebelum pembayaran.'
        );
    }
}
```

Import `App\Models\Erm\Resep`. Jangan sentuh tagihan `lab` atau penjualan umum (penjualan umum tidak punya resep pada pemeriksaannya; query di atas memang hanya menemukan kunjungan poli).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/PembayaranServiceTest.php`
Expected: PASS, termasuk tes lama penguncian pemeriksaan saat lunas.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/PembayaranService.php tests/Feature/PembayaranServiceTest.php
git commit -m "tolak pembayaran farmasi selama resep masih aktif"
```

### Task 2: Service dokter — ubah item dan batalkan resep

**Files:**
- Modify: `app/Services/Erm/ResepService.php` (tambah konstruktor + `perbaruiDenganItem`, `batalkan`)
- Test: `tests/Feature/ResepServiceTest.php`

**Interfaces:**
- Consumes: `tambahItem(Resep $resep, array $data, User $oleh): ResepItem` yang ada (sudah menolak status selain `diterbitkan`).
- Produces: `perbaruiDenganItem(Resep $resep, array $items, User $oleh): Resep` dan `batalkan(Resep $resep, User $oleh, string $alasan): Resep` — dipakai Task 3 persis dengan nama dan tanda tangan ini.

- [ ] **Step 1: Write the failing tests**

```php
test('ubah resep mengganti seluruh item selama diterbitkan', function () {
    // buat resep reguler via ResepService::buatDenganItem, lalu perbaruiDenganItem
    // dengan satu item obat lain
    expect($resep->fresh()->resepItem)->toHaveCount(1)
        ->and($resep->fresh()->resepItem->first()->obat_id)->toBe($obatBaru->id);
});

test('ubah resep ditolak setelah divalidasi', function () {
    // set status divalidasi
    expect(fn () => $layanan->perbaruiDenganItem(...))
        ->toThrow(InvalidArgumentException::class, 'Resep tidak dapat diubah setelah divalidasi.');
});

test('batal resep dokter hanya dari diterbitkan dan menyimpan alasan', function () {
    $hasil = $layanan->batalkan($resep, $dokterUser, 'Salah dosis, diganti resep baru');
    expect($hasil->status)->toBe('batal')->and($hasil->catatan)->toBe('Salah dosis, diganti resep baru');
});

test('batal resep dokter ditolak setelah divalidasi dan tanpa alasan', function () {
    // dua kasus: status divalidasi -> throw; alasan '  ' -> throw
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/ResepServiceTest.php`
Expected: FAIL — method belum ada.

- [ ] **Step 3: Implement in `ResepService`**

Tambahkan konstruktor promosi `public function __construct(private StatusKunjunganService $statusKunjungan) {}` (sekarang class ini tanpa konstruktor).

`perbaruiDenganItem`: dalam `DB::transaction`, kunci resep `lockForUpdate`, lempar pesan `tambahItem` yang sama bila status bukan `diterbitkan`, lempar `InvalidArgumentException('Resep wajib memiliki minimal satu item.')` bila `$items` kosong, hapus `$terkunci->resepItem()` lama (bahan ikut terhapus cascade), lalu `tambahItem` per item, catat `LogAktivitas::catat($oleh, 'ubah_resep', 'erm_resep', $terkunci->id)`, kembalikan `fresh(['resepItem.resepRacikanBahan'])`.

`batalkan`: alasan di-trim, kosong → `InvalidArgumentException('Alasan pembatalan wajib diisi.')`. Dalam transaksi + lock: status bukan `diterbitkan` → `InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat dibatalkan.")` (pola `ResepApotekService::pastikanStatus`). Update `status=batal, catatan=$alasan`. Catat `LogAktivitas::catat($oleh, 'batal_resep', 'erm_resep', $terkunci->id, ['alasan' => $alasan])`. Sesudah update, bila tidak ada lagi resep kunjungan berstatus di luar `diserahkan`/`batal`, panggil `$this->statusKunjungan->sinkron($kunjungan, $oleh)` — pola yang sama dengan akhir `ResepApotekService::serahkan`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/ResepServiceTest.php tests/Feature/RacikanServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Erm/ResepService.php tests/Feature/ResepServiceTest.php
git commit -m "layanan ubah dan batal resep untuk dokter"
```

### Task 3: UI dokter — halaman edit, update, dan tombol batal

**Files:**
- Create: `app/Http/Requests/Master/BatalkanResepRequest.php`
- Create: `resources/views/master/resep/edit.blade.php`
- Modify: `app/Http/Controllers/Master/ResepController.php`, `routes/registrasi.php`, `resources/views/master/resep/show.blade.php`
- Test: `tests/Feature/ResepUiTest.php`

**Interfaces:**
- Consumes: `perbaruiDenganItem` dan `batalkan` dari Task 2; `SimpanResepRequest` yang ada dipakai ulang untuk update (form edit mengirim `pemeriksaan_id` yang sama + `items`, controller memakai `validated('items')` seperti `store`).
- Produces: route bernama `resep.edit`, `resep.update`, `resep.batalkan`.

- [ ] **Step 1: Write the failing tests**

```php
test('dokter pemilik dapat membuka form ubah resep diterbitkan', function () {
    $this->actingAs($dokterUser)->get(route('resep.edit', $resep))->assertOk();
});

test('dokter lain tidak dapat mengubah resep', function () {
    $this->actingAs($dokterLain)->get(route('resep.edit', $resep))->assertForbidden();
});

test('update resep meneruskan item baru ke layanan', function () {
    $this->actingAs($dokterUser)->put(route('resep.update', $resep), $payloadItemsValid)
        ->assertRedirect(route('resep.show', $resep));
});

test('batalkan resep dokter menyimpan alasan dan kembali ke daftar', function () {
    $this->actingAs($dokterUser)->post(route('resep.batalkan', $resep), ['alasan' => 'Salah dosis'])
        ->assertRedirect(route('resep.index'));
    expect($resep->fresh()->status)->toBe('batal');
});
```

Payload valid mengikuti aturan `SimpanResepRequest` (dosis/satuan/frekuensi/periode/satuan_periode/kode_rute/lama_hari wajib) — salin dari tes create yang sudah ada di file yang sama.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact --filter="form ubah resep"`
Expected: FAIL — route belum ada (404).

- [ ] **Step 3: Implement**

1. `BatalkanResepRequest`: `alasan` required string max 255, pesan Indonesia (`'Alasan pembatalan wajib diisi.'`).
2. `ResepController`: middleware tambah `new Middleware('izin:erm.resep,ubah', only: ['edit', 'update', 'batalkan'])`. Ekstrak pembuatan data referensi `create()` yang berulang (obatList+stok, racikanList, racikanTemplates, satuanList) ke method privat yang dipakai `create` dan `edit` — perilaku `create` tidak berubah.
3. `edit(Resep $resep)`: abort 403 bila `! $resep->pemeriksaan->bolehDiubahOleh(request()->user())` (pola sama dengan `create`/`store`); muat `resepItem.resepRacikanBahan`; tampilkan `master.resep.edit` dengan data referensi + `resep`.
4. `update(SimpanResepRequest $request, Resep $resep)`: gerbang yang sama; panggil `perbaruiDenganItem($resep, $request->validated('items'), $request->user())`; tangkap `InvalidArgumentException` → `back()->withErrors(['resep' => ...])->withInput()`; sukses redirect `resep.show` dengan `'Resep diperbarui.'`.
5. `batalkan(BatalkanResepRequest $request, Resep $resep)`: gerbang yang sama; panggil `batalkan(...)`; redirect `resep.index` dengan `'Resep dibatalkan.'`.
6. Routes di `routes/registrasi.php` setelah blok resep yang ada:
   `GET resep/{resep}/edit` (`resep.edit`), `PUT resep/{resep}` (`resep.update`), `POST resep/{resep}/batalkan` (`resep.batalkan`).
7. `edit.blade.php`: tiru `create.blade.php` (form `id="form-resep"`, partial `_reguler`/`_racikan`/`_dosis`/`_bahan`, mekanisme JS tambah/hapus baris yang sama) dengan method `PUT`, action `resep.update`, hidden `pemeriksaan_id` dari resep, dan nilai awal setiap baris diisi dari item tersimpan (`$resep->resepItem` termasuk `resepRacikanBahan`).
8. `show.blade.php`: bila `$bolehUbah` (kirim dari controller seperti pola `PemeriksaanController`) dan status `diterbitkan`, tampilkan tombol Ubah (tautan `resep.edit`) dan form Batalkan berisi input `alasan` + tombol konfirmasi.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/ResepUiTest.php tests/Feature/ResepServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/Master/BatalkanResepRequest.php app/Http/Controllers/Master/ResepController.php routes/registrasi.php resources/views/master/resep/edit.blade.php resources/views/master/resep/show.blade.php tests/Feature/ResepUiTest.php
git commit -m "halaman ubah dan batal resep untuk dokter"
```

### Task 4: Farmasi — batalkan validasi dan batalkan resep

**Files:**
- Create: `app/Http/Requests/Apotek/BatalkanResepRequest.php`
- Modify: `app/Services/Apotek/ResepApotekService.php`, `app/Http/Controllers/Apotek/ResepApotekController.php`, `routes/apotek.php`, `resources/views/apotek/resep/show.blade.php`
- Test: `tests/Feature/ResepApotekServiceTest.php`, `tests/Feature/ResepApotekUiTest.php`

**Interfaces:**
- Consumes: helper privat yang ada di `ResepApotekService` — `pastikanStatus`, `semuaResepDiserahkan`, dan `StatusKunjunganService` yang sudah di-inject.
- Produces: `batalkanValidasi(Resep $resep, User $oleh): Resep` dan `batalkan(Resep $resep, User $oleh, string $alasan): Resep`; route `apotek-resep.batalkan-validasi` dan `apotek-resep.batalkan`.

- [ ] **Step 1: Write the failing tests**

```php
test('batalkan validasi mengembalikan resep ke diterbitkan dan membersihkan apoteker', function () {
    $hasil = $layanan->batalkanValidasi($resepDivalidasi, $apoteker);
    expect($hasil->status)->toBe('diterbitkan')
        ->and($hasil->apoteker_id)->toBeNull()
        ->and($hasil->divalidasi_pada)->toBeNull();
});

test('batalkan validasi ditolak bila pemeriksaan sudah dikunci', function () {
    $resep->pemeriksaan->update(['dikunci' => true]);
    expect(fn () => $layanan->batalkanValidasi($resep, $apoteker))
        ->toThrow(InvalidArgumentException::class);
});

test('batal farmasi dari divalidasi menyimpan alasan', function () {
    $hasil = $layanan->batalkan($resepDivalidasi, $apoteker, 'Stok habis, resep diganti');
    expect($hasil->status)->toBe('batal')->and($hasil->catatan)->toBe('Stok habis, resep diganti');
});

test('batal farmasi ditolak dari diracik dan diserahkan', function () {
    // dua kasus status -> throw dengan pesan berisi status berjalan
});

test('halaman detail resep farmasi menampilkan tombol batalkan validasi pada resep divalidasi', function () {
    $this->actingAs($apotekerUser)
        ->get(route('apotek-resep.show', $resepDivalidasi))
        ->assertOk()
        ->assertSee('Batalkan Validasi');
});
```

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/ResepApotekServiceTest.php`
Expected: FAIL — method belum ada.

- [ ] **Step 3: Implement service methods**

`batalkanValidasi`: `DB::transaction` + lock resep; `pastikanStatus($terkunci, 'divalidasi')`; kunci pemeriksaan `Pemeriksaan::whereKey($terkunci->pemeriksaan_id)->lockForUpdate()->firstOrFail()`; bila `dikunci` lempar `InvalidArgumentException('Pemeriksaan sudah dikunci karena tagihan lunas. Validasi tidak dapat dibatalkan.')`; update `status=diterbitkan, apoteker_id=null, divalidasi_pada=null`; `LogAktivitas::catat($oleh, 'batal_validasi_resep', 'erm_resep', $terkunci->id)`.

`batalkan`: alasan trim wajib (pesan sama dengan Task 2). Dalam transaksi + lock: status harus `diterbitkan` atau `divalidasi`, selain itu lempar `InvalidArgumentException("Resep berstatus {$terkunci->status} tidak dapat dibatalkan.")`. Update `status=batal, catatan=$alasan` (biarkan `apoteker_id`/`divalidasi_pada` sebagai jejak). Catat `batal_resep` dengan metadata `alasan`. Sesudah update panggil sinkron pola `serahkan`: bila `$this->semuaResepDiserahkan($kunjungan)` maka `$this->statusKunjungan->sinkron($kunjungan, $oleh)`.

- [ ] **Step 4: Implement controller, routes, request, blade**

1. `BatalkanResepRequest` (namespace Apotek): aturan + pesan sama persis dengan Task 3.
2. `ResepApotekController`: tambahkan `'batalkanValidasi'` dan `'batalkan'` ke daftar `only` middleware `izin:apotek.resep,ubah` yang sudah ada. Kedua aksi mengikuti pola `validasi` yang berlaku: tangkap `InvalidArgumentException|StokTidakCukupException|DataTerkunciException` → `back()->withErrors(['resep' => $e->getMessage()])`; sukses redirect `apotek-resep.show` dengan pesan `'Validasi resep dibatalkan. Dokter dapat mengubah resep.'` / `'Resep dibatalkan.'`.
3. Routes di `routes/apotek.php` sesudah `serahkan`: `POST resep/{resep}/batalkan-validasi`, `POST resep/{resep}/batalkan`.
4. Blade `apotek/resep/show.blade.php`: tampilkan form Batalkan Validasi bila status `divalidasi`; form Pembatalan Resep (input `alasan` + tombol) bila status `diterbitkan` atau `divalidasi`. Ikuti gaya form tombol yang sudah ada di halaman itu. Tampilkan alasan dari `catatan` bila status `batal`.

- [ ] **Step 5: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php tests/Feature/ResepServiceTest.php`
Expected: PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Requests/Apotek/BatalkanResepRequest.php app/Services/Apotek/ResepApotekService.php app/Http/Controllers/Apotek/ResepApotekController.php routes/apotek.php resources/views/apotek/resep/show.blade.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php
git commit -m "batalkan validasi dan batalkan resep dari sisi farmasi"
```

### Task 5: Dokumentasi aturan dan verifikasi penuh

**Files:**
- Modify: `docs/business-rules.md` (bagian resep/alur apotek dan §9.3)
- Modify: `docs/decisions.md` (tambah baris keputusan D56)

**Interfaces:**
- Consumes: perilaku final Task 1–4. Produces: dokumen yang cocok dengan kode.

- [ ] **Step 1: Update docs**

Di `docs/business-rules.md`: pada uraian alur resep tambahkan transisi `divalidasi → diterbitkan (batalkan validasi, pemeriksaan belum dikunci)`, `diterbitkan|divalidasi → batal (dengan alasan)`, dan batas keras `diracik`. Di §9.3 tambahkan: pembayaran tagihan farmasi ditolak selama masih ada resep kunjungan berstatus di luar `diserahkan`/`batal`. Di `docs/decisions.md` tambah `D56` satu baris: opsi A + penjaga pembayaran, tanggal 17 Des 2026, alasan ringkas pemilik.

- [ ] **Step 2: Format dan tes terarah**

Run: `vendor/bin/pint --dirty --format agent` lalu `php artisan test --compact tests/Feature/PembayaranServiceTest.php tests/Feature/ResepServiceTest.php tests/Feature/ResepUiTest.php tests/Feature/ResepApotekServiceTest.php tests/Feature/ResepApotekUiTest.php tests/Feature/StatusKunjunganServiceTest.php`
Expected: semua PASS, pint bersih.

- [ ] **Step 3: Commit**

```bash
git add docs/business-rules.md docs/decisions.md
git commit -m "dokumentasikan pembatalan resep dan penjaga pembayaran"
```

- [ ] **Step 4: Full suite**

Run: `php artisan test --compact`
Expected: PASS semua. Bila ada kegagalan di luar file yang disentuh task ini, berhenti dan laporkan — jangan perbaiki diam-diam di luar cakupan.
