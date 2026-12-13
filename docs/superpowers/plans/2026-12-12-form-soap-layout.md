# Form SOAP Satu Tabel Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Mengubah halaman form SOAP menjadi layout satu tabel lima kolom (acuan SIMRS) dengan field/modal/JS yang tidak berubah, judul nama poli, logo placeholder, klik kunjungan membuka tab baru, dan blok TTD barcode dokter setelah Simpan Final.

**Architecture:** Restrukturisasi markup `resources/views/master/pemeriksaan/edit.blade.php` menjadi satu `<table class="table table-bordered">` dalam form yang sama (semua nama field, id JS diagnosa, include modal, dan script dipindah apa adanya). Perubahan perilaku hanya dua: tautan baris di halaman detail memakai `target="_blank"`, dan `update()` pada aksi final redirect kembali ke halaman form (draf tetap ke index) sehingga blok TTD terisi tampil.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5/AdminLTE 4 (hanya kelas Bootstrap; tanpa framework CSS/package baru), Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-12-form-soap-layout-design.md`

## Global Constraints

- Styling tetap Bootstrap 5: hanya kelas Bootstrap/AdminLTE yang sudah dipakai proyek; tanpa CSS framework atau package baru.
- Layout saja: tidak ada nama field, id JS (`icd10-search`, `icd10-hasil`, `diagnosis-list`), endpoint, modal, service, model, migration, atau route yang berubah.
- Judul tengah halaman = nama poli huruf besar; kop kiri hanya nama klinik + kotak placeholder logo ber-marker `data-logo-placeholder` (belum ada logo/alamat/telepon).
- Dokumen Kontrol tidak dibuat; Penunjang lain (upload) dan UI Tindakan tidak dibuat pada tahap ini.
- Barcode TTD adalah penanda visual dokumen (SVG dari kode `PRM-{id pemeriksaan}`), bukan tanda tangan kriptografis; tampil hanya setelah pemeriksaan pernah disimpan final (penanda: `kunjungan.kode_cara_keluar` terisi).
- Hak akses dan aturan `bolehUbah` tidak berubah.

## Review Focus

- Field putus saat pindah kolom (nama `ttv[...]`, `diagnosis_icd10[]`, radio primer, tarif, cara pulang) → test simpan final end-to-end yang sudah ada di `PemeriksaanUiTest` harus tetap hijau tanpa diubah payloadnya (Task 1).
- Barcode TTD tampil sebelum final → test Task 2: sebelum final tidak ada `data-barcode`, setelah final ada + nama dokter.
- Keadaan tidak boleh diubah (terkunci/dokter lain): tombol simpan hilang dan field readonly tetap seperti sekarang → test dokter-lain dan terkunci yang sudah ada di `PemeriksaanUiTest` (Task 1 & 2).
- Modal Riwayat Lab/Radiologi dan rujuk lab/radiologi putus saat markup dipindah → test modal yang sudah ada + suite `RujukanLabUiTest` (Task 2).
- Flash sukses setelah final tidak terlihat → test Task 2 mengikuti redirect dan `assertSee` pesan suksesnya.

---

### Task 1: Layout tabel lima kolom form SOAP

**Files:**
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (struktur ulang total; field/modal/JS dipindah apa adanya)
- Test: `tests/Feature/PemeriksaanUiTest.php` (tambah satu test layout; test lain tidak berubah)

**Interfaces:**
- Consumes: variabel view existing dari `PemeriksaanController@edit` (`pemeriksaan`, `kunjungan`, `pasien`, `riwayat`, `riwayatLab`, `riwayatRadiologi`, `labList`, `bolehUbah`); pola setup `setupKunjunganUntukDokter()` di file test yang sama.
- Produces: halaman dengan marker `data-logo-placeholder`, judul `strtoupper(nama poli)`, header kolom `SUBYEKTIF DAN OBYEKTIF`/`ASESMEN`/`PLANNING`, tanpa sidebar Riwayat Kunjungan Pasien. Task 2 menaruh blok TTD di bawah tabel ini dan mengandalkan marker tersebut tidak berubah.

- [ ] **Step 1: Tulis test layout yang gagal**

Tambah ke `tests/Feature/PemeriksaanUiTest.php`:

```php
test('form SOAP menampilkan kop, judul poli, dan header kolom tabel', function () {
    [$kunjungan, , $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($kunjungan->antrean()->latest('id')->firstOrFail(), $dokter, $user);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('POLI PENYAKIT DALAM')
        ->assertSee('data-logo-placeholder', false)
        ->assertSee('SUBYEKTIF DAN OBYEKTIF')
        ->assertSee('ASESMEN')
        ->assertSee('PLANNING')
        ->assertDontSee('Riwayat Kunjungan Pasien');
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='form SOAP menampilkan kop'`
Expected: FAIL — header kolom dan judul poli huruf besar belum ada.

- [ ] **Step 3: Restrukturisasi `edit.blade.php` menjadi satu tabel**

Pertahankan persis: action form + `@method('put')` + hidden `aksi`, semua `name`/`id` field, blok `$errors`, modal riwayat lab/radiologi (loop existing), kedua `@include('master.rujukan_lab._modal', ...)`, script diagnosa di bawah, dan logika `readonly`/`disabled` dari `$bolehUbah`. Susunan baru:

1. Blok flash sukses (pola `index.blade.php`): `@if (session('sukses'))` alert hijau.
2. Kop: baris tabel/band — kiri: `<div data-logo-placeholder>` kotak kosong ber-border (mis. `border` + ukuran tetap via class `d-inline-flex` lebar ±96px) di samping nama klinik `config('app.name')`; kanan: No. Rekam Medis, Nama, dan `Tgl Lahir / Umur` pasien (umur = selisih `tanggal_lahir` ke `tanggal_kunjungan`, `@php` seperti logika halaman detail: `y >= 1 ? "{y} tahun" : "{m} bulan"`; kosong `-`).
3. Baris judul: nama poli huruf besar `strtoupper($pemeriksaan->poli?->nama ?? '-')`, tebal di tengah.
4. Baris tombol: tombol modal Riwayat Lab/Radiologi existing (tanpa Dokumen Kontrol).
5. `<div class="table-responsive"><table class="table table-bordered">` dengan `<colgroup>` (12/27/20/29/12%) dan thead `TGL/JAM | SUBYEKTIF DAN OBYEKTIF | ASESMEN | PLANNING | (kosong)`. Satu `<form>` membungkus tabel:
   - Sel TGL/JAM: teks `{{ $kunjungan?->waktu_mulai?->format('d-m-Y H:i') ?? $pemeriksaan->created_at?->format('d-m-Y H:i') }}`.
   - Sel SUBYEKTIF DAN OBYEKTIF: textarea `subjektif`; daftar TTV vertikal — baris label + `input-group` dengan satuan akhir (`kg`, `cm`, `x/menit`, `x/menit`, `°C`, `mg/dL`, `%`) untuk field yang sudah ada di array `$ttvFields`, kecuali TD yang dirender khusus satu baris: isian `ttv[tekanan_darah_sistolik]`, pemisah `/`, isian `ttv[tekanan_darah_diastolik]`, satuan `mmHg`; Skala Nyeri tetap isian angka existing; lalu textarea `riwayat_kesehatan`; lalu label Pemeriksaan Fisik + textarea `objektif`.
   - Sel ASESMEN: label Diagnosa Utama, blok pencarian dan daftar diagnosa existing apa adanya (jangan ubah id/class JS).
   - Sel PLANNING: textarea `rencana`; tombol-tombol existing (modal lab, modal radiologi, tautan e-resep) tetap dalam `@izin` yang sama, label diawali `+`.
   - Sel aksi: tombol Simpan Final ( `btn-success`, `onclick` set `aksi=final`), Simpan Draf (set `aksi=draf`), select `kode_cara_keluar`, isian `tarif_konsultasi`; bila `! $bolehUbah` tampilkan alert existing sebagai ganti tombol.
6. Hapus card sidebar Riwayat Kunjungan Pasien (kanan halaman lama).
7. Blok TTD belum dibuat pada task ini (Task 2).

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php`
Expected: PASS semua, termasuk test layout baru dan test simpan final/modal/dokter-lain yang sudah ada (payload dan assertion lama tidak diubah).

- [ ] **Step 5: Commit**

```bash
git add resources/views/master/pemeriksaan/edit.blade.php tests/Feature/PemeriksaanUiTest.php
git commit -m "layout form SOAP satu tabel lima kolom"
```

### Task 2: Tab baru, redirect final, dan barcode TTD

**Files:**
- Modify: `resources/views/master/pemeriksaan/detail.blade.php` (tautan baris: `target="_blank" rel="noopener"`)
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`update()`: redirect final ke `pemeriksaan.edit`)
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (blok TTD di bawah tabel)
- Test: `tests/Feature/DetailPemeriksaanTest.php`, `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: layout Task 1 (marker `data-logo-placeholder`, header kolom tidak berubah); `$pemeriksaan->dokter->nama`, `$kunjungan->kode_cara_keluar` sebagai penanda sudah-final; pola payload final dari test existing `simpan final dari form ERM menyimpan cara pulang, TTV, tarif, dan diagnosis`.
- Produces: SVG barcode ber-marker `data-barcode` + caption `PRM-{id}` dan nama dokter tercetak, hanya bila sudah final; pesan flash final persis `Pemeriksaan berhasil disimpan final.`

- [ ] **Step 1: Tulis test yang gagal**

Di `DetailPemeriksaanTest.php`, pada test tautan baris existing tambah assertion konten mentah: `->assertSee('target="_blank" rel="noopener"', false)`.

Di `PemeriksaanUiTest.php`: ubah assertion redirect test final existing menjadi `->assertRedirect(route('pemeriksaan.edit', $pemeriksaan))`, dan tambah test:

```php
test('blok tanda tangan dokter menampilkan barcode setelah simpan final', function () {
    [$kunjungan, $antrean, $dokter, $user] = setupKunjunganUntukDokter();
    $pemeriksaan = app(PemeriksaanService::class)->mulai($antrean, $dokter, $user);
    $icd10 = Icd10::create(['kode' => 'A00', 'nama_diagnosis' => 'Kolera']);

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('Dokter Penanggung Jawab Pelayanan,')
        ->assertDontSee('data-barcode', false);

    $this->actingAs($user)->followingRedirects()
        ->put(route('pemeriksaan.update', $pemeriksaan), [
            'aksi' => 'final',
            'kode_cara_keluar' => 'pulang',
            'diagnosis_icd10' => [$icd10->id],
            'diagnosis_primer' => '0',
        ])
        ->assertOk()
        ->assertSee('Pemeriksaan berhasil disimpan final.');

    $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))
        ->assertOk()
        ->assertSee('data-barcode', false)
        ->assertSee('PRM-'.$pemeriksaan->id)
        ->assertSee($dokter->nama);
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact tests/Feature/DetailPemeriksaanTest.php tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — tautan belum `target=_blank`, redirect final masih ke index, `data-barcode` belum ada.

- [ ] **Step 3: Implementasi**

1. `detail.blade.php`: pada tautan `pemeriksaan.edit` baris riwayat tambahkan `target="_blank" rel="noopener"`.
2. `PemeriksaanController::update()`: cabang final redirect ke `route('pemeriksaan.edit', $pemeriksaan)->with('sukses', 'Pemeriksaan berhasil disimpan final.')`; cabang draf tetap ke `pemeriksaan.index`.
3. `edit.blade.php` bawah tabel: blok kanan-tengah "Dokter Penanggung Jawab Pelayanan,"; bila `$kunjungan?->kode_cara_keluar` terisi — SVG `<svg data-barcode>` berisi batang-batang `<rect>` hitam yang lebarnya deterministik dari `md5('PRM-'.$pemeriksaan->id)` (mis. per digit hex: lebar `(hexdec % 3) + 1`, jarak 1) dengan caption `PRM-{id}`, lalu `({{ $pemeriksaan->dokter?->nama }})`; bila belum — `(.........)` seperti acuan; keduanya diakhiri tulisan kecil "Tanda tangan & nama terang".

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/DetailPemeriksaanTest.php tests/Feature/PemeriksaanUiTest.php tests/Feature/PemeriksaanServiceTest.php tests/Feature/RujukanLabUiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS. (Full suite dijalankan pada tahap finishing, seperti tahap sebelumnya.)

- [ ] **Step 6: Commit**

```bash
git add resources/views/master/pemeriksaan/detail.blade.php resources/views/master/pemeriksaan/edit.blade.php app/Http/Controllers/Master/PemeriksaanController.php tests/Feature/DetailPemeriksaanTest.php tests/Feature/PemeriksaanUiTest.php
git commit -m "tab baru dari detail, redirect final, dan barcode TTD dokter"
```
