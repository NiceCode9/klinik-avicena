# Detail Pasien/Kunjungan ERM Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Setelah tombol Mulai diklik, dokter mendarat di halaman detail (identitas pasien + riwayat kunjungan, diagnosa utama saja) dan masuk ke form SOAP dengan mengklik baris kunjungan.

**Architecture:** Satu route GET baru berjangkar kunjungan (`pemeriksaan.detail`) ke method `detail()` baru di `PemeriksaanController` yang sudah ada; satu view Blade baru di `master/pemeriksaan/detail`. Redirect `mulai()` dan tautan Lanjut di daftar antrean diarahkan ke route ini. Form SOAP (`pemeriksaan.edit`), service, model, dan migration tidak disentuh.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5/AdminLTE 4, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-12-detail-pasien-erm-design.md`

## Global Constraints

- Card identitas hanya lima item: nama, tanggal lahir, usia saat kunjungan, no. rekam medis, no. registrasi (= `no_kunjungan`).
- Tabel riwayat: semua kunjungan pasien tersebut, terbaru dulu, kunjungan saat ini selalu baris pertama; kolom hanya Tanggal, No. Registrasi, Diagnosa Utama.
- Diagnosa Utama = hanya diagnosis `jenis = primer`, format "KODE - Nama"; sekunder tidak pernah tampil; tidak ada primer tampil `-`.
- Izin memakai kode menu lama `erm.pemeriksaan,lihat`; tidak ada kode menu, migration, model, atau service baru.
- Penamaan mengikuti pola setempat: route di `routes/registrasi.php`, controller di `App\Http\Controllers\Master\PemeriksaanController`, view `master.pemeriksaan.detail`.
- Test memakai helper yang sudah ada di `tests/Pest.php` (`penggunaDenganIzin`, `penggunaHanyaLihat`, `buatMenu`) dan factory (`Pasien`, `Kunjungan`, `Pemeriksaan`, `Dokter`, `Poli`).

## Review Focus

- Kunjungan lain bertanggal lebih baru dari kunjungan saat ini → kunjungan saat ini tetap baris pertama di tabel (test Task 1 memakai `assertSeeInOrder`).
- Kunjungan tanpa record pemeriksaan → baris tampil polos tanpa tautan, halaman tetap 200.
- Kunjungan hanya punya diagnosa sekunder, atau pemeriksaannya banyak → tampil `-` untuk sekunder-saja; primer diambil dari pemeriksaan mana pun pada kunjungan itu, urut dibuat pertama.
- Pasien tanpa tanggal lahir, atau bayi berusia < 1 tahun saat kunjungan → tidak error; usia tampil bulan untuk < 1 tahun dan `-` bila tanggal lahir kosong.
- Pengguna tanpa izin `lihat` membuka URL detail langsung → 403; pengguna hanya-berhak-lihat (bukan dokter pemilik) tetap bisa membuka halaman detail — aturan ubah SOAP tidak berubah.

---

### Task 1: Halaman detail + route + view

**Files:**
- Create: `tests/Feature/DetailPemeriksaanTest.php` (via `php artisan make:test --pest DetailPemeriksaanTest --no-interaction`)
- Create: `resources/views/master/pemeriksaan/detail.blade.php`
- Modify: `routes/registrasi.php` (route baru setelah baris `pemeriksaan.mulai`)
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`middleware()` + method `detail()`)

**Interfaces:**
- Consumes: factory `Pasien`/`Kunjungan`/`Pemeriksaan`, `Icd10::create([...])`, `Diagnosis::create([...])`, helper `penggunaDenganIzin(['dasbor', 'erm.pemeriksaan'])` dan `penggunaHanyaLihat('erm.pemeriksaan')` dari `tests/Pest.php`; pola setup meniru `tests/Feature/RiwayatKunjunganTest.php`.
- Produces: route bernama `pemeriksaan.detail` → `PemeriksaanController@detail(Kunjungan $kunjungan): View`, memuat variabel view `kunjungan`, `pasien`, `riwayat` (Collection of `Kunjungan` dengan `pemeriksaan.diagnosis.icd10`, kunjungan saat ini pertama), dan `usia` (string). Task 2 mengandalkan nama route, nama method, dan variabel ini persis.

- [ ] **Step 1: Tulis test yang gagal**

Di `tests/Feature/DetailPemeriksaanTest.php`, buat helper lokal `setupDetailPasien(): array` yang mengembalikan `[pasien, kunjunganSaatIni, kunjunganLama, kunjunganTanpaPemeriksaan, pemeriksaanLama]`:

- `Pasien::factory()->create(['nama_lengkap' => 'Budi Santoso', 'tanggal_lahir' => '2000-01-15', 'no_rekam_medis' => 'RM-0001'])`
- Kunjungan saat ini: `Kunjungan::factory()->create([... 'pasien_id' => $pasien->id, 'no_kunjungan' => 'REG-SAAT-INI', 'tanggal_kunjungan' => '2026-12-12', 'status' => 'diperiksa'])`
- Kunjungan lama (`REG-LAMA`, `2026-11-01`, status `selesai`) + `Pemeriksaan::factory()->create(['kunjungan_id' => $lama->id, ...])` + dua `Diagnosis::create`: primer ke ICD-10 `J00`/`Nasofaringitis akut`, sekunder ke `I10`/`Hipertensi esensial` (dibuat dengan `Icd10::create` seperti pola di `PemeriksaanServiceTest`).
- Kunjungan tanpa pemeriksaan (`REG-KOSONG`, `2026-10-01`): buat via factory lalu `->pemeriksaan()->delete()` bila factory membuatkannya.
- Kunjungan bertanggal lebih baru dari saat ini (`REG-BARU`, `2026-12-20`) untuk Review Focus pertama.

Test (semua `actingAs` pengguna berizin kecuali disebut lain; `beforeEach` panggil `buatMenu('dasbor', ...)` dan `buatMenu('erm.pemeriksaan', 'pemeriksaan.index', 'Pemeriksaan (SOAP)')` seperti `RiwayatKunjunganTest`):

```php
test('halaman detail menampilkan identitas pasien dan usia saat kunjungan', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $user = penggunaHanyaLihat('erm.pemeriksaan');

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee('Budi Santoso')
        ->assertSee('15-01-2000')
        ->assertSee('26 tahun')          // 2000-01-15 -> 2026-12-12
        ->assertSee('RM-0001')
        ->assertSee('REG-SAAT-INI');
});

test('riwayat menampilkan kunjungan saat ini paling atas dan hanya diagnosa primer', function () {
    [$pasien, $saatIni] = setupDetailPasien();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSeeInOrder(['REG-SAAT-INI', 'REG-BARU', 'REG-LAMA', 'REG-KOSONG'])
        ->assertSee('J00 - Nasofaringitis akut')
        ->assertDontSee('Hipertensi esensial');   // sekunder tidak tampil
});

test('baris dengan pemeriksaan menautkan ke form SOAP, baris tanpa pemeriksaan tidak', function () {
    [$pasien, $saatIni, $lama, $kosong, $pemeriksaanLama] = setupDetailPasien();
    $user = penggunaDenganIzin(['dasbor', 'erm.pemeriksaan']);

    $this->actingAs($user)->get(route('pemeriksaan.detail', $saatIni))
        ->assertOk()
        ->assertSee(route('pemeriksaan.edit', $pemeriksaanLama))
        ->assertDontSee('REG-KOSONG</a>');        // no. registrasi kosong bukan tautan
});
```

Plus dua test pendek: pengguna berizin hanya `dasbor` → `assertForbidden()`; dan kunjungan yang pemeriksaannya hanya berdiagnosa sekunder (dapat memakai `REG-KOSONG` setelah diberi pemeriksaan sekunder-saja di helper, atau buat tersendiri) → `assertSee('-')` di barisnya dan nama sekunder tidak tampil. Untuk Review Focus bayi/tanggal lahir kosong, dua test pendek: pasien `tanggal_lahir = null` → halaman 200 dan tidak ada usia tahunan yang salah tampil (cukup `assertOk()` + `assertSee('Budi Santoso')`); serta pasien bayi dengan `tanggal_lahir = '2026-01-12'` pada kunjungan `2026-12-12` → `assertSee('11 bulan')`.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter=DetailPemeriksaanTest`
Expected: FAIL — route `pemeriksaan.detail` tidak terdefinisi.

- [ ] **Step 3: Tambah route dan method controller**

Di `routes/registrasi.php` setelah route `pemeriksaan.mulai`:

```php
Route::get('kunjungan/{kunjungan}/detail', [PemeriksaanController::class, 'detail'])->name('pemeriksaan.detail');
```

Di `PemeriksaanController::middleware()`, tambahkan `'detail'` ke daftar `only` pada `izin:erm.pemeriksaan,lihat`. Implementasikan:

```php
public function detail(Kunjungan $kunjungan): View
```

Isi: load `pasien` pada kunjungan; ambil `$pasien->kunjungan()->with('pemeriksaan.diagnosis.icd10')->orderByDesc('tanggal_kunjungan')->orderByDesc('id')->get()`; pastikan kunjungan saat ini pertama dengan mempartisi koleksi berdasarkan `is($kunjungan)` lalu menggabungkan (`partition` → `concat` → `values`); hitung `usia` dari `tanggal_lahir` ke `tanggal_kunjungan` (≥ 1 tahun: `"{n} tahun"`, < 1 tahun: `"{n} bulan"`, tanggal lahir kosong: `'-'`). Kembalikan view `master.pemeriksaan.detail` dengan variabel sesuai Interfaces.

- [ ] **Step 4: Buat view `master/pemeriksaan/detail.blade.php`**

Mengikuti pola `master/pemeriksaan/index.blade.php` (`@extends('layouts.app')`, card Bootstrap). Dua card:

1. Header `Identitas Pasien` — lima label/nilai sesuai Global Constraints, nilai kosong tampil `-`.
2. Header `Riwayat Kunjungan` — tabel `table-hover` dengan kolom Tanggal (`d-m-Y`), No. Registrasi, Diagnosa Utama. Baris kunjungan saat ini diberi badge `Saat ini`. Diagnosa utama per baris: diagnosis pertama ber-`jenis = primer` dari seluruh pemeriksaan baris itu (`flatMap` diagnosis lalu `firstWhere('jenis', 'primer')`), tampil `"{kode} - {nama_diagnosis}"` atau `-`. Bila baris punya pemeriksaan, teks No. Registrasi-nya tautan ke `route('pemeriksaan.edit', $baris->pemeriksaan->first())`; bila tidak, teks biasa.

- [ ] **Step 5: Jalankan test, pastikan lulus**

Run: `php artisan test --compact --filter=DetailPemeriksaanTest`
Expected: PASS semua test di file itu.

- [ ] **Step 6: Commit**

```bash
git add tests/Feature/DetailPemeriksaanTest.php resources/views/master/pemeriksaan/detail.blade.php routes/registrasi.php app/Http/Controllers/Master/PemeriksaanController.php
git commit -m "tambah halaman detail pasien sebelum form SOAP"
```

### Task 2: Arahkan Mulai dan Lanjut ke halaman detail

**Files:**
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`mulai()`, baris redirect)
- Modify: `resources/views/master/pemeriksaan/index.blade.php` (tautan Lanjut)
- Test: `tests/Feature/DetailPemeriksaanTest.php` (tambah dua test), regresi `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: route `pemeriksaan.detail` dari Task 1; `KunjunganService::buatKunjunganPoli($pasien, $poli, $dokter, $user)` seperti pola `setupKunjunganUntukDokter()` di `PemeriksaanUiTest`; helper `penggunaDenganIzin(['dasbor', 'erm.pemeriksaan'], ['dokter_id' => $dokter->id])`.
- Produces: tidak ada simbol baru — perilaku redirect/tautan berubah, yang diandalkan pengguna akhir dan test regresi.

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `DetailPemeriksaanTest.php` (setup: poli INT, dokter di poli itu, pasien, kunjungan via `buatKunjunganPoli`, user dokter berizin penuh `erm.pemeriksaan` dengan `dokter_id` dokter tersebut):

```php
test('mulai mengalihkan ke halaman detail kunjungan bukan form SOAP', function () {
    // setup sesuai Interfaces
    $this->actingAs($user)->post(route('pemeriksaan.mulai', $kunjungan))
        ->assertRedirect(route('pemeriksaan.detail', $kunjungan));
});

test('daftar antrean menautkan Lanjut ke halaman detail setelah dimulai', function () {
    // setup sama; mulai pemeriksaan lewat service seperti pola PemeriksaanUiTest baris Lanjut
    $this->actingAs($user)->get(route('pemeriksaan.index'))
        ->assertOk()
        ->assertSee(route('pemeriksaan.detail', $kunjungan));
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter=DetailPemeriksaanTest`
Expected: FAIL — Mulai masih redirect ke `pemeriksaan.edit`, Lanjut masih menaut ke edit.

- [ ] **Step 3: Ubah redirect dan tautan**

Di `PemeriksaanController::mulai()` ganti tujuan redirect menjadi `route('pemeriksaan.detail', $kunjungan)` (variabel `$kunjungan` sudah menjadi parameter method). Di `index.blade.php` ganti href tombol Lanjut dari `route('pemeriksaan.edit', $kunjungan->pemeriksaan->first())` menjadi `route('pemeriksaan.detail', $kunjungan)`. Teks tombol dan syarat tampilnya tidak berubah.

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/DetailPemeriksaanTest.php tests/Feature/PemeriksaanUiTest.php tests/Feature/PemeriksaanServiceTest.php`
Expected: PASS semua. (`PemeriksaanUiTest` mengunci teks Mulai/Lanjut dan larangan dokter lain — tidak ada assert redirect ke edit, jadi seharusnya tidak perlu diubah; bila ada yang gagal karena alasan lain, berhenti dan lapor, jangan ubah test lama tanpa sebab.)

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent` lalu ulangi Step 4.
Expected: pint bersih, semua test terkait PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Master/PemeriksaanController.php resources/views/master/pemeriksaan/index.blade.php tests/Feature/DetailPemeriksaanTest.php
git commit -m "alihkan Mulai dan Lanjut ke halaman detail pasien"
```
