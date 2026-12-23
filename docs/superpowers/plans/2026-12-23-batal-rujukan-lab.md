# Batal Rujukan Lab C1 + Gerbang Terkunci Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Dokter bisa membatalkan rujukannya sendiri selama permintaannya masih `menunggu` tanpa hasil/spesimen (C1), dan pembuatan rujukan baru ditolak bila pemeriksaan terkunci.

**Architecture:** Gerbang `dikunci` di `RujukanLabService::buat()` (lock pemeriksaan, pola `buatResep`); method baru `batalkan()` di service yang sama yang menandai `lab_permintaan.status = batal`, menutup antrean terkait, dan menyinkron status kunjungan — hanya untuk keadaan C1; endpoint `POST rujukan-lab/{rujukanLab}/batal` (izin `ubah` baru) dengan kontrak JSON/redirect mengikuti pola `ResepController`; tombol Batalkan per rujukan di modal pratinjau SOAP memakai flag `bisa_dibatalkan` baru pada JSON pratinjau existing.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5, fetch API, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-23-batal-rujukan-lab-design.md`

## Global Constraints

- Syarat batal (C1) persis: `lab_permintaan.status = 'menunggu'` AND `dikunci = false` AND tidak ada baris `lab_hasil` pada detailnya AND tidak ada spesimen tertaut (`lab_spesimen.permintaan_id` / `lab_permintaan_detail.spesimen_id`).
- Status `batal` sudah ada di enum `lab_permintaan` — tanpa migration.
- Tanpa mode ubah item rujukan; rujukan susulan tetap sah; tombol `+` tidak berubah perilakunya.
- Kontrak sukses batal AJAX: `200 {"pesan": "Rujukan dibatalkan.", "id": <id rujukan>}`; penolakan domain: `422 {"message": ...}` (AJAX) / error redirect (biasa).
- Pratinjau tidak lagi menampilkan rujukan yang permintaannya `batal`.

## Review Focus

- Batalkan rujukan yang sudah dikerjakan petugas (`diproses`/ada hasil/ada spesimen) → test Task 2 mengunci penolakan tiap keadaan itu.
- Pembatalan meninggalkan antrean LAB menggantung → test Task 2 mengunci antrean terkait selesai.
- Rujukan batal ikut tersusun ke tagihan lab → `susunLab` existing hanya mengambil `dikunci=true` dan menyaring `batal` (terverifikasi saat spec); test Task 2 memastikan permintaan batal tidak menghasilkan baris tagihan lab baru.
- Dokter lain membatalkan rujukan bukan miliknya → test Task 2 (403 via `bolehDiubahOleh` pemeriksaan).
- Rujukan baru setelah pemeriksaan terkunci lolos lewat halaman penuh → gerbang di service menutup semua jalur; test Task 1 memanggil service dan HTTP.

---

### Task 1: Gerbang pemeriksaan terkunci di `RujukanLabService::buat()`

**Files:**
- Modify: `app/Services/Erm/RujukanLabService.php` (`buat()`)
- Test: `tests/Feature/RujukanLabUiTest.php`

**Interfaces:**
- Consumes: pola setup existing `setupErmUntukRujukanUi()`; `Pemeriksaan.dikunci` (boolean existing).
- Produces: `buat()` pada pemeriksaan `dikunci=true` melempar `InvalidArgumentException` pesan `Pemeriksaan sudah dikunci karena tagihan lunas. Rujukan tidak dapat dibuat.` dan tidak membuat rujukan/permintaan/antrean baru. Task 3 mengandalkan penolakan ini (tetap 422/redirect lewat handler existing di controller store).

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/RujukanLabUiTest.php`:

```php
test('rujukan baru ditolak bila pemeriksaan sudah terkunci', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $pemeriksaan->update(['dikunci' => true, 'dikunci_pada' => now()]);
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();

    expect(fn () => app(\App\Services\Erm\RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user))
        ->toThrow(InvalidArgumentException::class, 'Pemeriksaan sudah dikunci');

    $this->actingAs($user)->postJson(route('rujukan-lab.store'), [
        'pemeriksaan_id' => $pemeriksaan->id,
        'pemeriksaan_lab_ids' => [$lab->id],
        'asal' => 'erm',
    ])->assertForbidden(); // bolehDiubahOleh menolak pemeriksaan terkunci sebelum service

    expect(\App\Models\Erm\RujukanLab::where('pemeriksaan_id', $pemeriksaan->id)->count())->toBe(0);
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='rujukan baru ditolak bila pemeriksaan sudah terkunci' tests/Feature/RujukanLabUiTest.php`
Expected: FAIL — `buat()` saat ini berhasil membuat rujukan.

- [ ] **Step 3: Implementasi gerbang**

Di awal transaksi `buat()`: kunci baris pemeriksaan (`Pemeriksaan::whereKey(...)->lockForUpdate()->firstOrFail()`) dan bila `dikunci` lempar pesan persis di Interfaces. Gunakan baris terkunci itu sebagai `$pemeriksaan` selanjutnya di dalam transaksi.

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/RujukanLabUiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Erm/RujukanLabService.php tests/Feature/RujukanLabUiTest.php
git commit -m "tolak rujukan lab baru bila pemeriksaan terkunci"
```

### Task 2: `batalkan()` di service + endpoint

**Files:**
- Modify: `app/Services/Erm/RujukanLabService.php` (method `batalkan()`)
- Modify: `app/Http/Controllers/Master/RujukanLabController.php` (`middleware()` daftar `ubah` baru + method `batalkan()`/`batal()` mengikuti penamaan file — pakai `batalkan`)
- Modify: `routes/registrasi.php` (`POST rujukan-lab/{rujukanLab}/batal`, nama `rujukan-lab.batalkan`)
- Test: `tests/Feature/RujukanLabUiTest.php`

**Interfaces:**
- Consumes: `RujukanLab::permintaan()` HasMany existing (ambil permintaan pertama terkait — satu rujukan = satu permintaan dari `buat()`); `LabService::kunci` pola penutupan antrean existing; `StatusKunjunganService::sinkron` existing.
- Produces: `batalkan(RujukanLab $rujukan, string $alasan, User $oleh): RujukanLab` — menolak dengan `InvalidArgumentException` berpesan keadaan bila syarat C1 (Global Constraints) tidak terpenuhi; sukses menandai permintaan `batal`, menutup antrean terkait, mencatat log `batal_rujukan_lab` dengan alasan, menyinkron kunjungan. Endpoint `batalkan()` controller: JWT403 bila bukan `bolehDiubahOleh` pemeriksaan; AJAX sukses `200 {"pesan": "Rujukan dibatalkan.", "id": int}`, penolakan domain `422 {"message": ...}`; non-AJAX sukses redirect `rujukan-lab.show` flash `Rujukan dibatalkan.`

- [ ] **Step 1: Tulis test yang gagal**

Tambah ke `tests/Feature/RujukanLabUiTest.php` mengikuti pola file itu (setup membuat rujukan via service seperti test pratinjau existing):

```php
test('dokter dapat membatalkan rujukan yang masih menunggu lalu membuat rujukan baru', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $rujukan = app(\App\Services\Erm\RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaan = $rujukan->permintaan()->firstOrFail();

    $this->actingAs($user)->postJson(route('rujukan-lab.batalkan', $rujukan), ['alasan' => 'Salah pilih item'])
        ->assertOk()
        ->assertJsonPath('pesan', 'Rujukan dibatalkan.')
        ->assertJsonPath('id', $rujukan->id);

    expect($permintaan->fresh()->status)->toBe('batal')
        ->and($permintaan->antrean_id === null || \App\Models\Registrasi\Antrean::find($permintaan->antrean_id)?->status === 'selesai')->toBeTrue();

    // rujukan pengganti bisa dibuat sesudahnya
    $pengganti = app(\App\Services\Erm\RujukanLabService::class)->buat($pemeriksaan, [$lab->id], null, $user);
    expect($pengganti->id)->not->toBe($rujukan->id);
});

test('pembatalan ditolak bila permintaan sudah diproses, ada hasil, ada spesimen, atau sudah batal', function () {
    [$pemeriksaan, $user] = setupErmUntukRujukanUi();
    $lab = PemeriksaanLab::where('kategori', 'lab')->firstOrFail();
    $layanan = app(\App\Services\Erm\RujukanLabService::class);

    $diproses = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $diproses->permintaan()->firstOrFail()->update(['status' => 'diproses']);
    $this->actingAs($user)->postJson(route('rujukan-lab.batalkan', $diproses), ['alasan' => 'x'])->assertStatus(422);

    $sudahBatal = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $layanan->batalkan($sudahBatal, 'Uji batal', $user);
    expect(fn () => $layanan->batalkan($sudahBatal, 'Lagi', $user))->toThrow(InvalidArgumentException::class);

    // permintaan dengan hasil tertaut menolak (detail + hasil dibuat langsung)
    $denganHasil = $layanan->buat($pemeriksaan, [$lab->id], null, $user);
    $permintaan = $denganHasil->permintaan()->firstOrFail();
    $detail = $permintaan->permintaanDetail()->firstOrFail();
    \App\Models\Lab\Hasil::create(['permintaan_detail_id' => $detail->id, 'nilai' => '1']);
    expect(fn () => $layanan->batalkan($denganHasil, 'Uji', $user))->toThrow(InvalidArgumentException::class);
});
```

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='membatalkan rujukan|pembatalan ditolak bila' tests/Feature/RujukanLabUiTest.php`
Expected: FAIL — route `rujukan-lab.batalkan` tidak terdefinisi.

- [ ] **Step 3: Implementasi service + endpoint**

1. `RujukanLabService::batalkan()`: transaksi; kunci rujukan + permintaan terkait; validasi alasan trim tidak kosong; cek syarat C1 persis (Global Constraints) — permintaan tidak ada/`batal`/`diproses`/`selesai`/terkunci, hasil ada, spesimen ada → masing-masing `InvalidArgumentException` menyebut keadaannya. Sukses: permintaan `status=batal`; antrean terkait (bila ada dan belum selesai) → `selesai` + `waktu_selesai` mengikuti pola `LabService::kunci`; log aktivitas `batal_rujukan_lab` dengan alasan; `statusKunjungan->sinkron`.
2. Controller: middleware `izin:erm.rujukan_lab,ubah` only `batalkan`; method `batalkan(RujukanLab $rujukan, Request $request)`: validasi `alasan` required string max 255 (pola file); `bolehDiubahOleh($rujukan->pemeriksaan)` else 403; panggil service dalam try/catch `InvalidArgumentException` → JSON 422 / redirect back error; sukses JSON 200 / redirect `rujukan-lab.show` flash.
3. Route `POST rujukan-lab/{rujukanLab}/batal` nama `rujukan-lab.batalkan` di `routes/registrasi.php` kelompok rujukan-lab (sebelum route show berparameter tidak masalah untuk POST, tetap daftarkan berdekatan).

- [ ] **Step 4: Jalankan seluruh file test**

Run: `php artisan test --compact tests/Feature/RujukanLabUiTest.php`
Expected: PASS semua.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Erm/RujukanLabService.php app/Http/Controllers/Master/RujukanLabController.php routes/registrasi.php tests/Feature/RujukanLabUiTest.php
git commit -m "batalkan rujukan lab yang masih menunggu"
```

### Task 3: Flag `bisa_dibatalkan` + filter batal di pratinjau, tombol di modal SOAP

**Files:**
- Modify: `app/Http/Controllers/Master/RujukanLabController.php` (`pratinjau()`: field `bisa_dibatalkan` + `status`, filter permintaan batal)
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (tombol Batalkan per rujukan di render pratinjau + handler POST AJAX + muat ulang pratinjau)
- Test: `tests/Feature/RujukanLabUiTest.php`, `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: kontrak pratinjau existing Task Sebelumnya (`data[].id/tanggal/catatan/items[]`) + endpoint Task 2 (`rujukan-lab.batalkan`, kontrak sukses `200 {pesan,id}`); render pratinjau existing di handler `[data-preview]` halaman SOAP; helper toast existing.
- Produces: setiap baris `data[]` pratinjau kini berisi `status` (status permintaan terkait, `null` bila tidak ada) dan `bisa_dibatalkan` (bool syarat C1 persis seperti service); rujukan yang permintaannya `batal` tidak muncul di `data`. Modal pratinjau menampilkan tombol `Batalkan Rujukan` hanya bila `bisa_dibatalkan=true`.

- [ ] **Step 1: Tulis assertion yang gagal**

Di test pratinjau existing (`RujukanLabUiTest.php`) perluas: buat rujukan menunggu lalu `assertJsonPath('data.0.bisa_dibatalkan', true)` dan `assertJsonPath('data.0.status', 'menunggu')`; buat rujukan kedua lalu set permintaannya `diproses` → barisnya `bisa_dibatalkan=false`. Buat rujukan ketiga lalu batalkan lewat service Task 2 → pratinjau tidak memuat id-nya.

Di `PemeriksaanUiTest.php` pada test layout existing tambah marker mentah `data-batal-pratinjau` (tombol dirender JS, marker ada di template JS halaman).

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='pratinjau lab|form SOAP menampilkan kop' tests/Feature/RujukanLabUiTest.php tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — field belum ada.

- [ ] **Step 3: Implementasi**

1. `pratinjau()`: eager load juga `permintaan` per rujukan; hitung `bisa_dibatalkan` dengan kriteria C1 persis (status menunggu, tidak terkunci, tanpa hasil, tanpa spesimen — pakai relasi `permintaan.permintaanDetail.hasil` dan `permintaan.spesimen` yang sudah ada, tanpa N+1 baru); saring keluar rujukan yang permintaannya `batal`.
2. Render JS pratinjau di `edit.blade.php`: per rujukan dengan `bisa_dibatalkan`, tambahkan tombol `Batalkan Rujukan` (`btn-outline-danger btn-sm`, atribut `data-batal-pratinjau="<id>"`, endpoint dari `data-url` pola yang sama — tambahkan `data-batal-url` pada tombol Preview terkait atau bangun dari route yang dirender server; pilih satu dan kunci di test marker).
3. Handler klik tombol batal: `prompt('Alasan pembatalan:')` — batalkan bila kosong/dibatalkan user; POST `fetch` JSON `{alasan}` berdampingan CSRF dari form modal yang ada (ambil `_token` dari form mana pun di halaman — pola existing interceptor memakai FormData form; di sini buat `FormData` baru dengan `_token` dari meta/input existing di DOM); sukses → toast sukses + tutup modal pratinjau + setelah toast, perbarui tombol Preview menggunakan respons tombol Preview yang sudah ada (klik ulang tidak dilakukan otomatis — dokter membuka Preview lagi untuk melihat keadaan terbaru; lebih aman daripada fetch diam-diam yang memicu modal lain); gagal → toast merah pesan server, modal pratinjau tetap terbuka. Tombol Preview per kategori tetap dikelola interceptor existing (muncul setelah simpan baru); setelah batal, bila tidak ada rujukan aktif tersisa, dokter menutup modal — tombol Preview yang mungkin masih tampil akan membalas kosong saat diklik berikutnya, yang diterima untuk tahap ini.

- [ ] **Step 4: Jalankan test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php tests/Feature/RujukanLabUiTest.php tests/Feature/ResepUiTest.php tests/Feature/DetailPemeriksaanTest.php`
Expected: PASS semua.

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS. (Full suite pada tahap finishing — termasuk 5 setup test resep dari spec resep yang tercatat sebagai regresi; bila masih merah, itu pekerjaan terpisah yang sudah dilaporkan, bukan bagian task ini.)

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Master/RujukanLabController.php resources/views/master/pemeriksaan/edit.blade.php tests/Feature/RujukanLabUiTest.php tests/Feature/PemeriksaanUiTest.php
git commit -m "tombol batalkan rujukan di pratinjau SOAP"
```
