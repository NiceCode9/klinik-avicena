# Simpan Modal Lab/Radiologi/E-Resep Tanpa Reload Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Submit ketiga modal (lab, radiologi, e-resep) dari halaman SOAP berjalan via fetch tanpa reload, dengan toast sukses/gagal; halaman penuh di luar SOAP tetap berperilaku lama.

**Architecture:** Interceptor JS kecil di `edit.blade.php` mencegat submit `modal-rujukan-lab`, `modal-rujukan-radiologi`, dan `modal-resep`, mengirim `FormData` via `fetch` dengan header JSON. Kedua controller (`RujukanLabController@store`, `ResepController@store`) membalas JSON 201 hanya untuk request AJAX (`wantsJson()`); validasi dan izin server tidak berubah, gagal validasi AJAX dibalas 422 JSON bawaan Laravel.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5 (toast bawaan), fetch API, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-22-simpan-modal-ajax-design.md`

## Global Constraints

- Tanpa library baru: toast Bootstrap 5 dari layout mandiri SOAP yang sudah ada; tanpa SweetAlert.
- Kontrak JSON sukses persis: `{"pesan": "...", "id": <int>}` dengan status 201; pesan rujukan lab = `Rujukan lab dibuat.`, pesan resep = `Resep dibuat.`
- Gagal validasi/simpan pada request AJAX menampilkan pesan server (field `message`, atau pesan pertama tiap field di `errors`, atau teks generik `Penyimpanan gagal. Periksa kembali isian Anda.`).
- Perilaku non-AJAX tidak berubah: redirect existing dan assertion lama tidak diubah.
- Validasi dan izin (`bolehDiubahOleh`, FormRequest) tetap menjadi satu-satunya gerbang simpan.

## Review Focus

- Cabang JSON bocor ke halaman penuh (index lab / resep.show ikut JSON) → test lama redirect di kedua suite harus tetap hijau (Task 1 & 2).
- Simpan ganda saat dokter klik dua kali / jaringan lambat → JS menonaktifkan tombol selama pengiriman (Task 2, inspeksi markup).
- Modal tertutup tapi form tidak di-reset sehingga ceklis lama masih terpilih → test Task 2 mengunci `form.reset()` mengikuti hide; perilaku ditentukan inspeksi karena JS tidak dieksekusi Pest.
- Request AJAX tanpa izin tampilnya modal (tanpa `erm.rujukan_lab,tambah`) tetap ditolak server → middleware existing tidak diubah; test 403 existing di kedua suite (Task 1 & 2).
- Session/CSRF kedaluwarsa di tengah pengisian → fetch gagal tanpa JSON; toast generik tampil dan modal tetap terbuka (Task 2).

---

### Task 1: Cabang JSON di RujukanLabController@store

**Files:**
- Modify: `app/Http/Controllers/Master/RujukanLabController.php` (`store()`)
- Test: `tests/Feature/RujukanLabUiTest.php` (tambah dua test; assertion lama tidak berubah)

**Interfaces:**
- Consumes: pola setup existing di file test (`setupErmUntukRujukanUi` atau setaranya — baca kepala file dulu dan ikuti persis); return type `store()` saat ini `RedirectResponse` menjadi `RedirectResponse|JsonResponse`.
- Produces: untuk request `postJson(route('rujukan-lab.store'), ...)`: valid → 201 `{"pesan": "Rujukan lab dibuat.", "id": int}`; tanpa item → 422. Task 2 mengandalkan kontrak ini persis.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/RujukanLabUiTest.php` mengikuti pola setup file itu (user berizin `erm.rujukan_lab` tambah + dokter pemilik pemeriksaan):

```php
test('rujukan lab via AJAX membalas JSON 201 dan tanpa item membalas 422', function () {
    // setup sesuai pola file: [$user, $pemeriksaan, $lab] dengan $lab aktif kategori lab
    $this->actingAs($user)
        ->postJson(route('rujukan-lab.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'pemeriksaan_lab_ids' => [$lab->id],
            'asal' => 'erm',
        ])
        ->assertCreated()
        ->assertJsonPath('pesan', 'Rujukan lab dibuat.')
        ->assertJsonStructure(['pesan', 'id']);

    $this->actingAs($user)
        ->postJson(route('rujukan-lab.store'), [
            'pemeriksaan_id' => $pemeriksaan->id,
            'pemeriksaan_lab_ids' => [],
            'asal' => 'erm',
        ])
        ->assertUnprocessable();
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='rujukan lab via AJAX' tests/Feature/RujukanLabUiTest.php`
Expected: FAIL — `postJson` valid saat ini membalas redirect 302 (bukan 201), dan `assertJsonPath('pesan', ...)` gagal.

- [ ] **Step 3: Tambah cabang JSON di `store()`**

Setelah `$layanan->buat(...)` dan sebelum cabang redirect existing:

```php
if ($request->wantsJson()) {
    return response()->json(['pesan' => 'Rujukan lab dibuat.', 'id' => $rujukan->id], 201);
}
```

`$layanan->buat(...)` saat ini tidak ditangkap return value-nya — tangkap sebagai `$rujukan`. Ubah return type method menjadi `RedirectResponse|JsonResponse` dan tambahkan `use Illuminate\Http\JsonResponse;` bila belum ada. Cabang redirect tidak diubah.

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/RujukanLabUiTest.php`
Expected: PASS semua (termasuk test redirect lama dan test 403 yang sudah ada).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Master/RujukanLabController.php tests/Feature/RujukanLabUiTest.php
git commit -m "rujukan lab: balas JSON untuk request AJAX"
```

### Task 2: Cabang JSON di ResepController@store

**Files:**
- Modify: `app/Http/Controllers/Master/ResepController.php` (`store()`)
- Test: `tests/Feature/ResepUiTest.php` (tambah satu test; assertion lama tidak berubah)

**Interfaces:**
- Consumes: pola setup existing di file test (setup resep valid dengan item reguler — baca test simpan sukses yang sudah ada dan tiru payloadnya persis); kontrak JSON Task 1.
- Produces: `postJson(route('resep.store'), payloadValid)` → 201 `{"pesan": "Resep dibuat.", "id": int}`; tanpa item → 422. Task 3 mengandalkan kontrak ini persis.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/ResepUiTest.php` mengikuti pola setup file itu:

```php
test('e-resep via AJAX membalas JSON 201 dan tanpa item membalas 422', function () {
    // setup sesuai pola file: [$user, $pemeriksaan, $payloadValid] dari test simpan sukses existing
    $this->actingAs($user)
        ->postJson(route('resep.store'), $payloadValid)
        ->assertCreated()
        ->assertJsonPath('pesan', 'Resep dibuat.')
        ->assertJsonStructure(['pesan', 'id']);

    $payloadKosong = $payloadValid;
    $payloadKosong['items'] = [];
    $this->actingAs($user)
        ->postJson(route('resep.store'), $payloadKosong)
        ->assertUnprocessable();
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='e-resep via AJAX' tests/Feature/ResepUiTest.php`
Expected: FAIL — saat ini redirect 302 ke `resep.show`.

- [ ] **Step 3: Tambah cabang JSON di `store()`**

Setelah `$resep = $layanan->buatDenganItem(...)` dan sebelum redirect existing:

```php
if ($request->wantsJson()) {
    return response()->json(['pesan' => 'Resep dibuat.', 'id' => $resep->id], 201);
}
```

Ubah return type menjadi `RedirectResponse|JsonResponse`; `JsonResponse` sudah dipakai di file ini (`riwayat()`), jadi tidak ada import baru. Redirect existing tidak diubah.

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/ResepUiTest.php`
Expected: PASS semua (termasuk test redirect lama dan test tanpa izin).

- [ ] **Step 5: Commit**

```bash
git add app/Http/Controllers/Master/ResepController.php tests/Feature/ResepUiTest.php
git commit -m "e-resep: balas JSON untuk request AJAX"
```

### Task 3: Interceptor JS + toast di halaman SOAP

**Files:**
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (kontainer toast + satu blok script interceptor di bawah include modal)
- Test: `tests/Feature/PemeriksaanUiTest.php` (tambah assertion marker pada halaman edit existing)

**Interfaces:**
- Consumes: kontrak JSON Task 1 & 2 (`pesan`/`id`, 201); id form modal existing `modal-rujukan-lab`, `modal-rujukan-radiologi`, `modal-resep` (dari partial `_modal` masing-masing — verifikasi sebelum menulis interceptor); pola halaman SOAP lulus test layout Task sebelumnya (marker `data-logo-placeholder` dst. tidak berubah).
- Produces: submit ketiga modal di halaman SOAP tanpa reload; JS helper bernama `tampilkanToast(pesan, berhasil)` yang hanya dipakai blok ini.

- [ ] **Step 1: Tulis assertion halaman yang gagal**

Pada test halaman edit yang sudah ada (`form ERM memuat TTV, planning, cara pulang, dan tarif tanpa form khusus` atau test layout), tambah marker mentah:

```php
->assertSee('id="toast-simpan"', false)
->assertSee('data-toast-hasil', false)   // penanda tombol simpan modal yang dicegat interceptor
```

(Ambil marker persis dari implementasi Step 3 — keduanya harus muncul.)

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='form SOAP menampilkan kop|form ERM memuat TTV' tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — marker belum ada.

- [ ] **Step 3: Implementasi di `edit.blade.php`**

1. Kontainer toast sekali di markup (di bawah tabel, sebelum modal): `<div id="toast-simpan-wrap" class="toast-container position-fixed bottom-0 end-0 p-3">` berisi satu elemen `<div id="toast-simpan" class="toast align-items-center" role="status" aria-live="polite"><div class="d-flex"><div class="toast-body" data-toast-pesan></div><button type="button" class="btn-close btn-close-white me-2 m-auto" data-bs-dismiss="toast" aria-label="Tutup"></button></div></div>`.
2. Blok script setelah include ketiga modal (tetap di dalam `@if ($bolehUbah)` existing):
   - Daftar form target: `#modal-rujukan-lab form, #modal-rujukan-radiologi form, #modal-resep form`.
   - Pada submit: `e.preventDefault()`; nonaktifkan tombol submit (`type="submit"`) di form itu; `fetch(form.action, { method: 'POST', headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, body: new FormData(form) })`.
   - Sukses (res.ok): parse JSON → `tampilkanToast(data.pesan ?? 'Berhasil disimpan.', true)`; tutup modal induk via `bootstrap.Modal.getInstance(modalEl)?.hide()`; `form.reset()`; bangun kembali state JS modal resep bila ada (cukup `form.reset()` untuk tahap ini — handler existing modal resep membaca DOM saat dibuka).
   - Gagal: ambil `data.message`, atau pesan pertama tiap field dari `data.errors` digabung spasi, atau `Penyimpanan gagal. Periksa kembali isian Anda.` → `tampilkanToast(pesan, false)`; modal dibiarkan terbuka.
   - `finally`: aktifkan lagi tombol submit.
   - `tampilkanToast(pesan, berhasil)`: set teks `[data-toast-pesan]`, set kelas `text-bg-success`/`text-bg-danger` pada `#toast-simpan` (hapus keduanya dulu), lalu `bootstrap.Toast.getOrCreateInstance(el).show()`.

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php tests/Feature/RujukanLabUiTest.php tests/Feature/ResepUiTest.php tests/Feature/DetailPemeriksaanTest.php`
Expected: PASS semua.

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS.

- [ ] **Step 6: Commit**

```bash
git add resources/views/master/pemeriksaan/edit.blade.php tests/Feature/PemeriksaanUiTest.php
git commit -m "simpan modal lab/radiologi/e-resep tanpa reload via toast"
```
