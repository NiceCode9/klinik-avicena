# Index Pemeriksaan Milik Dokter + Filter Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Index pemeriksaan menampilkan kunjungan milik dokter login (semua status, terbaru dulu) dengan filter tanggal (default hari ini) dan pencarian noreg/NRM/nama.

**Architecture:** Satu perubahan query di `PemeriksaanController@index()` (`whereHas` pemeriksaan dokter login untuk dokter, tanpa filter untuk admin, mustahil-true untuk dokter tanpa `dokter_id`; batas tanggal dari query `tanggal` dengan fallback hari ini; pencarian LIKE ter-escape pada noreg/NRM/nama) dan form GET filter di `index.blade.php`. Tombol Mulai/Lanjut tidak berubah.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-23-index-pemeriksaan-dokter-design.md`

## Global Constraints

- Tanpa batasan status pada daftar; urutan `tanggal_kunjungan` desc, `waktu_datang` desc, `id` desc.
- Filter tanggal default hari ini; pencarian berlaku dalam batas tanggal terpilih.
- Admin melihat semua; dokter hanya miliknya; dokter tanpa `dokter_id` melihat daftar kosong + pesan.
- Eager loading dan pagination existing dipertahankan (`paginate(20)->withQueryString()`).

## Review Focus

- Dokter lain melihat kunjungan bukan miliknya → test Task 1 (dua dokter).
- Kunjungan status akhir (`farmasi`/`selesai`) tersembunyi oleh sisa filter status lama → test Task 1 mencakup status `farmasi`.
- Pencarian menembus batas tanggal → test Task 1 (cari di luar tanggal terpilih tidak tampil).
- Admin dokter-tanpa-id tertukar perilaku → test Task 1 memisahkan admin vs dokter-tanpa-id.
- Urutan lama (terlama di atas) → test Task 1 `assertSeeInOrder` terbaru dulu.

---

### Task 1: Query index milik dokter + filter tanggal/pencarian

**Files:**
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`index()`)
- Modify: `resources/views/master/pemeriksaan/index.blade.php` (form filter + judul/pesan kosong)
- Test: `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: pola setup existing `setupKunjunganUntukDokter()`; `User::peran`/`dokter_id` existing; pola form GET index lain (mis. `master.pasien.index`).
- Produces: `index()` menerima query `tanggal` (YYYY-MM-DD, fallback hari ini) dan `cari` (string trim), mengirim variabel view existing `data` ditambah `tanggal` (string Y-m-d terpakai), `cari`, `tanpaDokter` (bool). Test Mulai/Lanjut existing tetap hijau lewat setup dokter pemilik.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/PemeriksaanUiTest.php` mengikuti pola file itu (dua dokter, kunjungan hari ini + kemarin, pencarian):

```php
test('index hanya menampilkan kunjungan milik dokter login semua status urut terbaru', function () {
    [$kunjunganA, , $dokterA, $userA] = setupKunjunganUntukDokter();
    $kunjunganA->update(['status' => 'farmasi', 'no_kunjungan' => 'KJ-AKTIF']);
    [$kunjunganB, , $dokterB, $userB] = setupKunjunganUntukDokter();
    $kunjunganB->update(['no_kunjungan' => 'KJ-MILIK-B']);

    $respons = $this->actingAs($userA)->get(route('pemeriksaan.index'))->assertOk();
    $respons->assertSee('KJ-AKTIF')->assertDontSee('KJ-MILIK-B');

    // filter tanggal kemarin: kunjungan hari ini tidak tampil
    $kemarin = today()->subDay()->toDateString();
    $this->actingAs($userA)->get(route('pemeriksaan.index', ['tanggal' => $kemarin]))
        ->assertOk()->assertDontSee('KJ-AKTIF');

    // pencarian nama pasien dalam batas tanggal
    $nama = $kunjunganA->pasien->nama_lengkap;
    $responsCari = $this->actingAs($userA)->get(route('pemeriksaan.index', ['cari' => $nama]))->assertOk();
    $responsCari->assertSee('KJ-AKTIF');
});

test('index untuk dokter tanpa dokter_id kosong dan admin melihat semua', function () {
    [$kunjungan, , $dokter, $user] = setupKunjunganUntukDokter();
    $kunjungan->update(['no_kunjungan' => 'KJ-ADMINLIHAT']);

    $peranDokterRusak = \App\Models\Sys\Peran::create(['nama' => 'dokter_rusak']);
    $userRusak = \App\Models\User::factory()->create(['peran_id' => $peranDokterRusak->id, 'dokter_id' => null]);
    \App\Models\Sys\HakAkses::create([
        'peran_id' => $peranDokterRusak->id,
        'menu_id' => buatMenu('erm.pemeriksaan')->id,
        'bisa_lihat' => true, 'bisa_tambah' => true, 'bisa_ubah' => true, 'bisa_hapus' => false,
    ]);
    $this->actingAs($userRusak)->get(route('pemeriksaan.index'))->assertOk()
        ->assertSee('tidak tertaut')
        ->assertDontSee('KJ-ADMINLIHAT');

    $admin = \App\Models\User::factory()->create();
    $admin->peran()->associate(\App\Models\Sys\Peran::firstOrCreate(['nama' => 'admin']))->save();
    $admin->refresh();
    $this->actingAs($admin)->get(route('pemeriksaan.index'))->assertOk()
        ->assertSee('KJ-ADMINLIHAT');
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='index hanya menampilkan|index untuk dokter tanpa' tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — daftar masih semua dokter berstatus menunggu/diperiksa.

- [ ] **Step 3: Implementasi query + view**

1. `index()`: parse `tanggal` (validasi format `Y-m-d` via `DateTime::createFromFormat` atau `filled` + `strtotime` guard; fallback `today()->toDateString()`), `cari` trim. Query existing ditambah: `whereDate(tanggal)`, pencarian like ter-escape (`addcslashes($cari, '%_\\\\')`) pada `no_kunjungan` OR `whereHas('pasien', ...)` untuk NRM/nama; filter dokter per Global Constraints (admin = `peran->nama === 'admin'`). Urutan desc tiga kunci. Kirim `tanggal`, `cari`, `tanpaDokter` (true hanya untuk dokter-tanpa-id).
2. `index.blade.php`: form GET di atas tabel (input `date` name=tanggal value=`$tanggal`, input teks name=cari value=`$cari`, tombol Cari); judul card `Pemeriksaan Saya`; baris kosong: bila `$tanpaDokter` pesan `Akun Anda tidak tertaut ke data dokter. Hubungi administrator.` selain itu teks kosong existing. Kolom dan tombol tidak berubah.

- [ ] **Step 4: Jalankan seluruh file test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php tests/Feature/DetailPemeriksaanTest.php`
Expected: PASS semua (termasuk test Mulai/Lanjut existing).

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Master/PemeriksaanController.php resources/views/master/pemeriksaan/index.blade.php tests/Feature/PemeriksaanUiTest.php
git commit -m "index pemeriksaan milik dokter login + filter tanggal/pencarian"
```
