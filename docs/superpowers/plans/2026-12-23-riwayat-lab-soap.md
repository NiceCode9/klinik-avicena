# Modal Riwayat Lab Dua Tingkat Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Modal Riwayat Lab di SOAP menjadi tabel daftar (pengirim rujukan, bukan dokter lab) dengan tombol Hasil membuka tabel parameter per permintaan (nilai rujukan + abnormal merah).

**Architecture:** Markup ulang loop modal lab di `edit.blade.php` menjadi tabel daftar + satu modal hasil tersembunyi per permintaan, semuanya server-rendered dari data `riwayatPermintaan()` existing yang eager-load-nya ditambah relasi pengirim (`rujukanLab.dokter`, `rujukanLab.pemeriksaan.dokter`) dan parameter master per pemeriksaan (`permintaanDetail.pemeriksaanLab.parameterLab`) mengikuti pola iterasi halaman cetak lab existing. Modal radiologi tidak disentuh.

**Tech Stack:** Laravel 13, Blade + Bootstrap 5, Pest (MySQL), `vendor/bin/pint`.

**Spec:** `docs/superpowers/specs/2026-12-23-riwayat-lab-soap-design.md`

## Global Constraints

- Dokter yang tampil = pengirim rujukan (`permintaan.rujukanLab.dokter`), fallback dokter pemeriksaannya; **bukan** `permintaan.dokter` (dokter lab).
- Tanpa endpoint/query riwayat baru: sumber tetap `riwayatPermintaan()` (10 terakhir, lintas kunjungan pasien).
- Abnormal merah hanya untuk `hasil.penanda` ∈ {`rendah`, `tinggi`}; nilai tanpa hasil tampil `-`.
- Modal radiologi dan seluruh perilaku lain halaman SOAP tidak berubah.

## Review Focus

- Dokter lab pengunci yang tampil menggantikan pengirim → test Task 1 membuat keduanya berbeda dan mengunci nama pengirim.
- Baris abnormal tidak merah / baris normal ikut merah → test Task 1 mengunci kelas pada baris `tinggi` dan ketiadaannya pada baris `normal` (assertion per pola baris, bukan sekadar contain global).
- Parameter tanpa hasil hilang dari tabel → test Task 1 mengunci baris `-`.
- Modal radiologi ikut berubah perilaku → test existing riwayat radiologi tetap hijau (~Task 1 menjalankan file penuh).
- N+1 dari relasi pengirim baru → eager load ditambahkan di query existing; tidak ada query di Blade.

---

### Task 1: Tabel daftar + modal hasil riwayat lab

**Files:**
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (`riwayatPermintaan()` eager load)
- Modify: `resources/views/master/pemeriksaan/edit.blade.php` (loop modal lab dua tingkat; modal radiologi dibiarkan dari loop rforeach existing — pisahkan render lab dari radiologi bila perlu)
- Test: `tests/Feature/PemeriksaanUiTest.php`

**Interfaces:**
- Consumes: pola setup riwayat lab existing di file test (`riwayat lab pasien tampil di modal ERM`); relasi `Permintaan.rujukanLab.dokter`, `RujukanLab.pemeriksaan.dokter`, `PermintaanDetail.hasil.parameterLab`, `PemeriksaanLab.parameterLab` (urutan `urutan` pivot existing); pola baris cetak `resources/views/lab/hasil/cetak.blade.php` (`$detail->hasil->firstWhere('parameter_lab_id', ...)`).
- Produces: markup halaman edit untuk kategori lab: tabel daftar dengan header persis `Tgl. Pemeriksaan | No. Lab | No. RM | Nama Pasien | Nama Dokter | Pemeriksaan | Action`; tombol per baris `<button data-bs-toggle="modal" data-bs-target="#modal-hasil-lab-{id}">Hasil</button>`; modal `#modal-hasil-lab-{id}` berisi tabel `Jenis Pemeriksaan | Hasil | Nilai Rujukan` dikelompokkan per pemeriksaan lalu per `parameterLab.bidang` (bila bidang kosong, nama pemeriksaannya), baris abnormal ber-kelas `text-danger fw-bold` pada sel hasil.

- [ ] **Step 1: Tulis test yang gagal**

Tambah/perluas di `tests/Feature/PemeriksaanUiTest.php` mengikuti pola test riwayat lab existing (setup membuat permintaan lab terkunci dengan dua parameter: satu `penanda=tinggi`, satu `normal`, dokter lab berbeda dari pengirim):

```php
test('riwayat lab menampilkan daftar dan hasil dengan dokter pengirim dan penanda abnormal', function () {
    // setup mengikuti pola test riwayat existing; kunci $permintaanLab, $pengirim, $dokterLab
    $respons = $this->actingAs($user)->get(route('pemeriksaan.edit', $pemeriksaan))->assertOk();

    $respons->assertSee('Tgl. Pemeriksaan')
        ->assertSee($pengirim->nama)
        ->assertDontSee($dokterLab->nama); // nama dokter lab pengunci tidak tampil sebagai pengirim

    // modal hasil: subjudul bidang ada, baris abnormal merah, baris normal biasa
    $respons->assertSee('HEMATOLOGI'); // atau nama bidang/pemeriksaan dari setup
    $konten = $respons->getContent();
    expect($konten)->toMatch('/text-danger[^>]*>\s*39/')
        ->and($konten)->toContain('id="modal-hasil-lab-'.$permintaanLab->id.'"');
});
```

Sesuaikan nilai setup (nama param, nilai abnormal 39, bidang) dengan fixture yang benar-benar dibuat test.

- [ ] **Step 2: Jalankan test, pastikan gagal**

Run: `php artisan test --compact --filter='riwayat lab menampilkan daftar dan hasil' tests/Feature/PemeriksaanUiTest.php`
Expected: FAIL — header tabel daftar dan modal hasil belum ada.

- [ ] **Step 3: Implementasi**

1. `riwayatPermintaan()`: tambah ke `with()` existing: `rujukanLab.dokter`, `rujukanLab.pemeriksaan.dokter`, `permintaanDetail.pemeriksaanLab.parameterLab`. (Untuk kategori radiologi penambahan ini tidak berdampak perilaku.)
2. Pisahkan render modal lab dari loop bersama existing: modal radiologi tetap markup lama; modal lab menjadi:
   - Tabel daftar: header persis Interfaces; sel tanggal `created_at d-m-Y`; No. Lab `no_permintaan`; RM/nama dari `pasien` permintaan (via kunjungan — pasien yang sama dengan `$pasien` halaman, tetap render per baris dari relasi yang termuat tanpa query baru di Blade; bila relasi kunjungan belum termuat, tambahkan `kunjungan.pasien` ke `with()`); Nama Dokter = `rujukanLab.dokter ?? rujukanLab.pemeriksaan.dokter` fallback `-`; Pemeriksaan = nama `pemeriksaanLab` kategori lab digabung `, `; Action = tombol Hasil seperti Interfaces.
   - Modal hasil per permintaan (`#modal-hasil-lab-{id}`, `modal-dialog-lg modal-dialog-scrollable`): judul `Hasil Laboratorium`; tabel tiga kolom; iterasi per detail kategori lab → per parameter master (`parameterLab` order pivot existing) dikelompokkan per `bidang` parameter (fallback nama pemeriksaan) sebagai baris subjudul `table-secondary` colspan 3; sel Jenis = nama parameter; sel Hasil = `hasil.nilai + satuan` atau `-` (kelas merah tebal bila `penanda` rendah/tinggi); sel Nilai Rujukan = `hasil.nilai_rujukan` fallback pola cetak existing (`min - max satuan` dari parameter bila keduanya ada, selain itu `-`).
3. Jangan ubah query riwayat (10 terakhir), izin, atau pemicu modal.

- [ ] **Step 4: Jalankan seluruh file test terkait**

Run: `php artisan test --compact tests/Feature/PemeriksaanUiTest.php tests/Feature/DetailPemeriksaanTest.php`
Expected: PASS semua (termasuk test riwayat lab/radiologi existing — assertion lama soal isi modal harus tetap terpenuhi oleh markup baru; bila ada assertion teks lama yang memang diganti tampilan baru, sesuaikan seperlunya dan catat di ledger).

- [ ] **Step 5: Format dan verifikasi akhir**

Run: `vendor/bin/pint --dirty --format agent`, lalu ulangi Step 4.
Expected: pint bersih, semua PASS.

- [ ] **Step 6: Commit**

```bash
git add app/Http/Controllers/Master/PemeriksaanController.php resources/views/master/pemeriksaan/edit.blade.php tests/Feature/PemeriksaanUiTest.php
git commit -m "modal riwayat lab dua tingkat di form SOAP"
```
