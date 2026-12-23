# Preview per Kunjungan di SOAP Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tombol Preview kondisional di Planning halaman SOAP untuk lab/radiologi/e-resep kunjungan ini, membuka modal pratinjau read-only dari endpoint JSON per kategori tanpa reload.

**Architecture:** Endpoint baca JSON baru di dua controller existing (`rujukan-lab.pratinjau`, `resep.pratinjau`) yang hanya mengembalikan data pemeriksaan ini; tombol dirender server di `edit.blade.php` hanya bila data ada (dihitung controller `edit()`), satu modal generik `#modal-preview-kunjungan` diisi JS dari fetch; interceptor simpan AJAX existing mengaktifkan tombol kategori terkait setelah sukses.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5, fetch API, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-23-preview-kunjungan-soap-design.md`

## Global Constraints

- Preview hanya data pemeriksaan/kunjungan ini; tidak ada riwayat lintas kunjungan.
- `resep.riwayat` (copy resep, kunjungan terakhir) tidak diubah sama sekali.
- Tanpa harga di pratinjau resep (`payloadRiwayat` existing memang tanpa harga).
- Izin endpoint: lab memakai `izin:erm.rujukan_lab,lihat` (tambahkan `pratinjau` ke daftar `lihat` existing); resep memakai `izin:erm.resep,lihat` (bukan `tambah` seperti `riwayat`).
- Tanpa library/route file baru: route di `routes/registrasi.php`, method di controller existing.

## Review Focus

- Preview bocor ke kunjungan lain/pasien lain → test Task 1 & 2 membuat kunjungan lain dengan data kategori sama dan memastikan tidak ikut.
- Tombol Preview muncul untuk kategori yang belum ada datanya → test Task 3 (radiologi kosong tidak tampil saat lab ada).
- Setelah simpan AJAX berhasil tombol tetap tidak muncul sampai reload → inspeksi Task 3: elemen tombol selalu dirender (dengan `d-none` bila belum ada data) dan interceptor menghapus `d-none`.
- Resep batal ikut ter-preview → query Task 2 menyaring `status != batal`; test Task 2.
- Pengguna tanpa izin lihat membuka endpoint langsung → 403 (test Task 1 & 2).

---

### Task 1: Endpoint pratinjau rujukan lab/radiologi

**Files:**
- Modify: `app/Http/Controllers/Master/RujukanLabController.php` (`middleware()` + method `pratinjau()`)
- Modify: `routes/registrasi.php` (route `GET pemeriksaan/{pemeriksaan}/pratinjau-lab`, nama `rujukan-lab.pratinjau`, didaftarkan sebelum route `rujukan-lab/{rujukanLab}` agar tidak tertukar)
- Test: `tests/Feature/RujukanLabUiTest.php`

**Interfaces:**
- Consumes: pola setup existing `setupErmUntukRujukanUi()`; `RujukanLabService::buat(...)` untuk membuat data di test; relasi `Pemeriksaan::rujukanLab()->with('rujukanLabDetail.pemeriksaanLab')`, field `PemeriksaanLab.kategori` (`lab`|`radiologi`).
- Produces: `pratinjau(Pemeriksaan $pemeriksaan, Request $request): JsonResponse` membalas `{"data":[{"id":int,"tanggal":"d-m-Y H:i","catatan":?string,"items":[{"kode":string,"nama":string}]}]}` hanya rujukan pemeriksaan ini yang itemnya berkategori sesuai query `kategori` (divalidasi `in:lab,radiologi`, default `lab`), urut `created_at` desc. Task 3 mengandalkan kontrak ini persis.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/RujukanLabUiTest.php` mengikuti pola file itu:

```php
test('pratinjau lab hanya menampilkan rujukan kunjungan ini sesuai kategori', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rad = PemeriksaanLab::where('kategori', 'radiologi')->firstOrFail();
    app(\App\Services\Erm\RujukanLabService::class)->buat($pemeriksaan, [$lab->id], 'Puasa dulu', $user);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=lab')
        ->assertOk()
        ->assertJsonPath('data.0.items.0.kode', $lab->kode)
        ->assertJsonPath('data.0.catatan', 'Puasa dulu')
        ->assertDontSee($rad->kode);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan).'?kategori=radiologi')
        ->assertOk()
        ->assertJsonPath('data', []);
});

test('pratinjau lab tanpa izin lihat ditolak', function () {
    [$pemeriksaan] = setupErmUntukRujukanUi();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->getJson(route('rujukan-lab.pratinjau', $pemeriksaan))
        ->assertForbidden();
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='pratinjau lab' tests/Feature/RujukanLabUiTest.php`
Expected: FAIL — route `rujukan-lab.pratinjau` tidak terdefinisi.

- [ ] **Step 3: Implementasi endpoint**

Di `RujukanLabController::middleware()`, tambahkan `'pratinjau'` ke daftar `only` pada `izin:erm.rujukan_lab,lihat`. Implementasikan `pratinjau(Pemeriksaan $pemeriksaan, Request $request): JsonResponse`: validasi query `kategori` in `lab,radiologi` (default `lab`); ambil `$pemeriksaan->rujukanLab()->with('rujukanLabDetail.pemeriksaanLab')->orderByDesc('created_at')->get()`, filter item per kategori, buang rujukan yang itemnya kosong setelah filter; format per kontrak Interfaces. Daftarkan route di `routes/registrasi.php` pada kelompok rujukan-lab, **sebelum** `Route::get('rujukan-lab/{rujukanLab}', ...)` agar segmen `pratinjau-lab` tidak tertelan parameter.

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/RujukanLabUiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Master/RujukanLabController.php routes/registrasi.php tests/Feature/RujukanLabUiTest.php
git commit -m "endpoint pratinjau rujukan lab/radiologi per kunjungan"
```

### Task 2: Endpoint pratinjau e-resep kunjungan ini

**Files:**
- Modify: `app/Http/Controllers/Master/ResepController.php` (`middleware()` + method `pratinjau()` + `use` bila perlu)
- Modify: `routes/registrasi.php` (route `GET resep/pratinjau`, nama `resep.pratinjau`, di grup resep existing)
- Test: `tests/Feature/ResepUiTest.php`

**Interfaces:**
- Consumes: pola setup existing `setupPemeriksaanUntukResepUi()` + `buatObatResepUi()` + `payloadUjiResepUi()`; `ResepService::payloadRiwayat(Resep): array`; query `Resep::where('pemeriksaan_id', ...)->where('status', '!=', 'batal')->latest('id')->first()`.
- Produces: `pratinjau(Request $request): JsonResponse` membalas `{"no_resep":?string,"status":?string,"items":[payloadRiwayat...]}` untuk resep pemeriksaan ini (terbaru non-batal), atau `{"no_resep":null,"status":null,"items":[]}` bila belum ada. Endpoint `riwayat` tidak berubah. Task 3 mengandalkan kontrak ini persis.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/ResepUiTest.php`:

```php
test('pratinjau resep hanya menampilkan resep pemeriksaan ini', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();
    $obat = buatObatResepUi();
    $resep = buatResepTerbitUntukUi($pemeriksaan, $obat, $user);

    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', $resep->no_resep)
        ->assertJsonPath('items.0.nama_obat', 'Paracetamol');
});

test('pratinjau resep kosong dan tanpa izin lihat', function () {
    [$pemeriksaan, $user] = setupPemeriksaanUntukResepUi();

    $this->actingAs($user)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertOk()
        ->assertJsonPath('no_resep', null)
        ->assertJsonPath('items', []);

    $userTanpaIzin = penggunaDenganIzin(['dasbor']);
    $this->actingAs($userTanpaIzin)->getJson(route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]))
        ->assertForbidden();
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='pratinjau resep' tests/Feature/ResepUiTest.php`
Expected: FAIL — route `resep.pratinjau` tidak terdefinisi.

- [ ] **Step 3: Implementasi endpoint**

Di `ResepController::middleware()`, tambahkan `'pratinjau'` ke daftar `only` pada `izin:erm.resep,lihat`. Implementasikan `pratinjau(Request $request, ResepService $layanan): JsonResponse`: cari `Pemeriksaan` dari query `pemeriksaan_id` (404 bila tidak ada, tanpa cek `bolehDiubahOleh` — gerbangnya izin lihat menu, sama seperti halaman edit SOAP); ambil resep non-batal terbaru pemeriksaan itu dengan relasi `resepItem.obat.satuan` dan `resepItem.resepRacikanBahan` (samakan eager load dengan `payloadRiwayat`); balas kontrak Interfaces, `items` dari `payloadRiwayat` bila ada resep. Daftarkan route `GET resep/pratinjau` di grup resep.

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/ResepUiTest.php`
Expected: PASS semua (termasuk test copy resep/riwayat existing tanpa diubah).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Master/ResepController.php routes/registrasi.php tests/Feature/ResepUiTest.php
git commit -m "endpoint pratinjau e-resep kunjungan ini"
```

### Task 3: Tombol preview + modal generik di form SOAP

**Files:**
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`edit()`: variabel `adaRujukanLab`, `adaRujukanRadiologi`, `adaResep` boolean untuk pemeriksaan ini)
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (tiga tombol `data-preview`, modal `#modal-preview-kunjungan`, JS fetch + aktivasi pasca-simpan)
- Test: `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: kontrak JSON Task 1 (`data[].items[].kode/nama`, `catatan`, `tanggal`) dan Task 2 (`no_resep`, `status`, `items[].nama_obat/nama_racikan/jenis/jumlah/satuan`); helper toast existing di halaman (`tampilkanToast`); interceptor simpan existing di blok modal yang sama.
- Produces: tombol `type="button" data-preview="lab|radiologi|resep"` (URL endpoint dirender server sebagai `data-url`), modal `#modal-preview-kunjungan` dengan `[data-preview-judul]`/`[data-preview-body]`, dan aktivasi tombol pada sukses simpan AJAX (menghapus kelas `d-none` pada tombol kategori terkait; tombol selalu dirender server dengan `d-none` bila data belum ada).

- [ ] **Step 1: Tulis assertion halaman yang gagal**

Pada test layout existing (`form SOAP menampilkan kop, judul poli, dan header kolom tabel`) tambah:

```php
->assertSee('data-preview="lab"', false)
->assertSee('data-preview="resep"', false)
->assertSee('id="modal-preview-kunjungan"', false)
```

Dan test baru untuk kondisionalitas (buat rujukan lab untuk pemeriksaan itu lewat `RujukanLabService` seperti pola `RujukanLabUiTest`, lalu GET edit):

```php
test('tombol preview lab tampil bila kunjungan sudah punya rujukan lab', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    $lab = \App\Models\Master\PemeriksaanLab::create(['kode' => 'PRV01', 'nama' => 'Darah Lengkap', 'kategori' => 'lab', 'tarif' => 25000, 'aktif' => true]);
    app(\App\Services\Erm\RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);

    $respons = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk();
    expect($respons->getContent())->toContain('data-preview="lab"')
        ->and($respons->getContent())->not->toContain('d-none" data-preview="lab"');
    // radiologi belum ada rujukan pada kunjungan ini
    $respons->assertDontSee('data-preview="radiologi"', false);
});
```

Sesuaikan marker persis dengan implementasi Step 3 bila detail atribut berbeda — keduanya harus muncul.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='tombol preview|form SOAP menampilkan kop' tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — belum ada tombol/modal preview.

- [ ] **Step 3: Implementasi**

1. `PemeriksaanController@edit()`: hitung `$adaRujukanLab`/`$adaRujukanRadiologi` via EXISTS rujukan pemeriksaan ini yang detailnya berkategori terkait, dan `$adaResep` via EXISTS resep non-batal pemeriksaan ini; tambahkan ke array view. (Query EXISTS, bukan eager load daftar.)
2. `edit.blade.php` Planning: di samping tiap tombol `+`, tombol `<button type="button" class="btn btn-sm btn-outline-secondary" data-preview="lab" data-url="{{ route('rujukan-lab.pratinjau', $pemeriksaan) }}?kategori=lab">Preview</button>` (radiologi analog; resep: `data-url="{{ route('resep.pratinjau', ['pemeriksaan_id' => $pemeriksaan->id]) }}"`). Selalu dirender, dengan kelas `d-none` bila variabel terkait false. Tetap di dalam `@izin`/`@if ($bolehUbah)` yang sama dengan tombol `+`-nya.
3. Modal generik setelah blok modal existing (di dalam `@if ($bolehUbah)` yang sama): markup Bootstrap standar dengan `[data-preview-judul]` dan `[data-preview-body]`, footer hanya Tutup.
4. JS dalam blok interceptor existing: klik `[data-preview]` → set judul per kategori → `fetch(data-url, {headers: Accept JSON})` → render: lab/radiologi per rujukan (tanggal, catatan bila ada, daftar item `kode - nama`); resep (`no_resep`, `status`, daftar item dari `nama_obat`/`nama_racikan` + jumlah + satuan) atau teks kosong bila `no_resep` null → tampilkan modal. Gagal fetch → `tampilkanToast(..., false)`.
5. Pada sukses interceptor simpan: hapus `d-none` dari `[data-preview="<kategori>"]` yang sesuai (form `#modal-rujukan-lab` → `lab`, radiologi → `radiologi`, `#form-resep-modal` → `resep`).

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php tests/Feature/RujukanLabUiTest.php tests/Feature/ResepUiTest.php tests/Feature/DetailPemeriksaanTest.php`
Expected: PASS semua.

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS. (Full suite pada tahap finishing.)

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Master/PemeriksaanController.php resources/views/master/pemeriksaan/edit.blade.php tests/Feature/PemeriksaanUiTest.php
git commit -m "tombol preview per kunjungan di form SOAP"
```
