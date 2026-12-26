# Jatuh Tempo Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman monitoring Jatuh Tempo di grup Pembelian: faktur aktif bersisa yang jatuh temponya mendesak (termasuk lewat), terurut dari yang paling mendesak, dengan ringkasan nominal per kelompok dan kolom pemberitahuan.

**Architecture:** Service baru `JatuhTempoService` menyaring kandidat di SQL (aktif, punya jatuh tempo, dalam jendela), menempelkan atribut turunan dari helper model yang sama dengan kartu tagihan (lewat `HistoryPembelianService::tempelAtribut()` yang sudah ada), lalu menyaring sisa/status di PHP dan menambah atribut pemberitahuan. Controller tipis memaginasi 20/halaman mengikuti pola History Pembelian. Tanpa migration.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-26-jatuh-tempo-design.md`

## Global Constraints

- Kode menu baru `apotek.jatuh_tempo` tidak boleh diubah setelah dipakai; jalankan `php artisan menu:sinkron` setelah `config/menu.php` berubah.
- Izin lewat middleware `izin:<kode>,<aksi>`; pesan validasi Bahasa Indonesia.
- Sisa/status selalu dari helper model (`sisaBayar()`, `statusBayar()`, `jatuhTempoLewat()`) — jangan buat rumus kedua di service/view.
- Buat file baru dengan `php artisan make:... --no-interaction`; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini.

## Review Focus

1. Batas jendela inklusif: jatuh tempo hari ini +7 masuk daftar belum lunas, +8 tidak; lewat tempo kapan pun tetap masuk — diuji di Task 1.
2. Bucket ringkasan tidak tumpang tindih dan total sisanya sama dengan isi tabel (termasuk faktur yang baru dibayar sebagian) — diuji di Task 1.
3. Teks pemberitahuan benar untuk lewat/hari ini/mendatang/lunas, termasuk selisih hari kalender — diuji di Task 1.
4. Kredit retur yang melunasi faktur memindahkannya dari daftar belum lunas ke Sudah Dilunasi — diuji di Task 1.
5. Faktur tanpa jatuh tempo dan faktur batal tidak pernah tampil di kedua tampilan — diuji di Task 1.

---

### Task 1: Service daftar Jatuh Tempo + controller + route

**Files:**
- Create: `app/Services/Apotek/JatuhTempoService.php` (via `php artisan make:class Services/Apotek/JatuhTempoService --no-interaction`)
- Create: `app/Http/Controllers/Apotek/JatuhTempoController.php` (via `php artisan make:controller Apotek/JatuhTempoController --no-interaction`)
- Modify: `routes/apotek.php`
- Test: `tests/Feature/JatuhTempoServiceTest.php` (via `php artisan make:test --pest JatuhTempoServiceTest --no-interaction`)

**Interfaces:**
- Consumes: `HistoryPembelianService::tempelAtribut(Collection): Collection` (menempel `sisa_bayar`, `status_bayar`, `lewat_jatuh_tempo`); pembuatan faktur uji lewat `PenerimaanService::simpan()`, pembayaran lewat `PembayaranSupplierService::bayar()`, retur lewat `ReturSupplierService`.
- Produces: `JatuhTempoService::daftar(string $tampilan = 'belum'): Collection` — kandidat SQL: `status = aktif`, `tanggal_jatuh_tempo` tidak null, `tanggal_jatuh_tempo <= today+7` (tampilan `lunas` tambah `>= today-30`), eager supplier `withTrashed`. Setelah tempel atribut: tampilan `belum` menyaring `sisa_bayar > 0` dan mengurutkan naik `tanggal_jatuh_tempo, id`; tampilan `lunas` menyaring `status_bayar === 'lunas'` dan mengurutkan turun. Setiap item juga membawa `pemberitahuan` (string) dan `kelas_pemberitahuan` (`danger`|`success`): lunas → "Sudah Dilunasi"/success; belum lunas lewat → "Faktur ini sudah lewat jatuh tempo {n} hari"/danger; hari ini → "Faktur ini jatuh tempo hari ini"/danger; mendatang → "Faktur ini akan jatuh tempo dalam {n} hari"/danger; {n} = selisih hari kalender absolut dari hari ini.
- Produces: `JatuhTempoService::ringkasan(Collection $belum): array` berbentuk `['lewat' => ['jumlah' => int, 'total' => string], 'hari_ini' => [...], 'tujuh_hari' => [...]]` — kelompok eksklusif menurut tanggal (bucket tujuh_hari = besok s/d +7), total = Σ `sisa_bayar` dengan bcmath.
- Produces: `JatuhTempoController@index` (middleware `izin:apotek.jatuh_tempo,lihat`) — validasi inline `tampilan` nullable `in:belum,lunas` (default `belum`); paginasikan hasil service 20/halaman sebagai `LengthAwarePaginator` ber-path URL sekarang; kirim `data` (`withQueryString()`), `tampilan`, dan `ringkasan` (hanya untuk tampilan `belum`, selain itu null) ke view `apotek.jatuh-tempo.index` (view di Task 2).
- Produces: route `GET apotek/jatuh-tempo` nama `jatuh-tempo.index` di dalam grup `auth` `routes/apotek.php`.

- [ ] **Step 1: Tulis test gagal** service — helper lokal mengikuti pola `buatFakturLengkap` di `PembayaranSupplierServiceTest` (faktur 10×1000 = Rp10.000 dengan `tanggal_jatuh_tempo` dapat diatur), lalu kasus: jendela +7 masuk/+8 keluar; lewat −30 hari tetap masuk; tanpa jatuh tempo tidak tampil; batal tidak tampil; urutan naik; ringkasan bucket lewat/hari ini/tujuh hari cocok jumlah dan total (satu faktur dibayar sebagian); teks pemberitahuan keempat keadaan; retur penuh diterima memindahkan faktur dari belum ke lunas; lunas berjatuh tempo −31 hari tidak tampil di tampilan lunas, −30 hari tampil.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/JatuhTempoServiceTest.php` — FAIL (class/method belum ada).
- [ ] **Step 3: Implementasi** service (constructor injection `HistoryPembelianService`), controller, route sesuai Interfaces.
- [ ] **Step 4: Jalankan** file test ini — PASS.
- [ ] **Step 5: Commit** — pesan `feat: query Jatuh Tempo dengan pemberitahuan tenggat`.

### Task 2: Blade Jatuh Tempo, menu, hak akses

**Files:**
- Create: `resources/views/apotek/jatuh-tempo/index.blade.php`
- Modify: `config/menu.php`, `database/seeders/HakAksesAwalSeeder.php`
- Test: `tests/Feature/JatuhTempoUiTest.php` (via `php artisan make:test --pest JatuhTempoUiTest --no-interaction`)

**Interfaces:**
- Consumes: `JatuhTempoController@index` dari Task 1 dengan variabel `data` (paginator berisi atribut `sisa_bayar`, `status_bayar`, `lewat_jatuh_tempo`, `pemberitahuan`, `kelas_pemberitahuan`), `tampilan`, `ringkasan`; rute rincian `penerimaan.show`.
- Produces: form tampilan (select Belum Lunas/Sudah Dilunasi, GET); tiga kartu ringkasan hanya bila `ringkasan` terisi ("Lewat Tempo", "Hari Ini", "7 Hari ke Depan" — jumlah faktur dan total Rp); tabel kolom Jatuh Tempo, No. Faktur, Supplier, Sisa, Status Bayar (badge existing + badge Lewat Jatuh Tempo bila atributnya true), Pemberitahuan (badge `text-bg-{kelas_pemberitahuan}` berisi teksnya), tombol Lihat; footer pagination.
- Produces: anak menu baru di grup `pembelian` setelah History Pembelian: `['kode' => 'apotek.jatuh_tempo', 'nama' => 'Jatuh Tempo', 'rute' => 'jatuh-tempo.index']`; seeder apoteker menambah `'apotek.jatuh_tempo' => 'L'`. Jalankan `php artisan menu:sinkron`.

- [ ] **Step 1: Tulis test gagal** UI — pengguna berizin `apotek.jatuh_tempo` dapat membuka halaman dan melihat faktur beserta teks pemberitahuannya; `?tampilan=lunas` menampilkan "Sudah Dilunasi" dan menyembunyikan yang belum lunas; tanpa izin 403. Ikuti pola helper menu di `PenerimaanUiTest` (`buatMenu('apotek.jatuh_tempo', 'jatuh-tempo.index', 'Jatuh Tempo')` di `beforeEach`).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/JatuhTempoUiTest.php` — FAIL (view belum ada).
- [ ] **Step 3: Implementasi** Blade mengikuti pola `resources/views/apotek/history-pembelian/index.blade.php`; tambah menu + seeder; jalankan `php artisan menu:sinkron`.
- [ ] **Step 4: Jalankan** `tests/Feature/JatuhTempoUiTest.php tests/Feature/JatuhTempoServiceTest.php tests/Feature/PenerimaanUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: halaman Jatuh Tempo di menu Pembelian`.
