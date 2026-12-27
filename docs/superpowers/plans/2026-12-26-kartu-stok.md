# Kartu Stock Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman Kartu Stock per obat: buku besar mutasi kronologis dengan saldo berjalan total obat, rentang tanggal, dan siap cetak.

**Architecture:** Service baru `KartuStokService` membaca `apt_mutasi_stok` yang sudah ada (satu query periode + satu agregat saldo awal) dan menghitung saldo berjalan di PHP; controller tipis menangani pilihan obat dan rentang; view hanya menampilkan. Tanpa migration, tanpa perubahan service stok.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-27-kartu-stok-design.md`

## Global Constraints

- Kode menu baru `apotek.kartu_stok` tidak boleh diubah setelah dipakai; jalankan `php artisan menu:sinkron` setelah `config/menu.php` berubah.
- Izin lewat middleware `izin:<kode>,<aksi>`; label UI Bahasa Indonesia.
- Saldo kartu = Σ semua mutasi obat (termasuk batch kedaluwarsa); jangan pakai `StokService::saldo()` yang hanya menghitung yang belum kedaluwarsa.
- Buat file baru dengan `php artisan make:... --no-interaction`; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini.

## Review Focus

1. Saldo awal periode benar saat ada mutasi sebelum `dari`, dan mutasi setelah `sampai` tidak masuk baris/total mana pun — diuji di Task 1.
2. Saldo berjalan mengikuti urutan kronologis lintas batch, bukan saldo per batch dari kolom `saldo_setelah` — diuji di Task 1.
3. Mutasi bertanda negatif dan positif terpisah rapi ke total keluar/masuk, saldo akhir = awal + masuk − keluar — diuji di Task 1.
4. Obat nonaktif tetap bisa dipilih dan kartunya dibuka — diuji di Task 2.
5. Tanpa obat terpilih halaman tidak menampilkan tabel yang salah (hanya pemilih) — diuji di Task 2.

---

### Task 1: Service kartu + controller + route

**Files:**
- Create: `app/Services/Apotek/KartuStokService.php` (via `php artisan make:class Services/Apotek/KartuStokService --no-interaction`)
- Create: `app/Http/Controllers/Apotek/KartuStokController.php` (via `php artisan make:controller Apotek/KartuStokController --no-interaction`)
- Modify: `routes/apotek.php`
- Test: `tests/Feature/KartuStokServiceTest.php` (via `php artisan make:test --pest KartuStokServiceTest --no-interaction`)

**Interfaces:**
- Consumes: `MutasiStok` (`obat_id`, `stok_batch_id`, `jenis_mutasi`, `jumlah` bertanda, `created_at`), relasi `stokBatch` dan `pembuat`; pembuatan data uji lewat `StokService::tambahBatch()`/`kurangi()`/`kembalikan()` (backdate baris mutasi via query update `created_at` di test setup diperbolehkan).
- Produces: `KartuStokService::kartu(Obat $obat, string $dari, string $sampai): array{saldo_awal: string, mutasi: \Illuminate\Support\Collection, total_masuk: string, total_keluar: string, saldo_akhir: string}` — `saldo_awal` = Σ `jumlah` mutasi obat dengan `created_at < {dari} 00:00:00` (skala 3); `mutasi` = baris dalam rentang inklusif urut `created_at asc, id asc`, eager `stokBatch` + `pembuat`, masing-masing ber-atribut tambahan `saldo_berjalan` (string skala 3, kumulatif dari saldo awal); `total_masuk`/`total_keluar` hanya periode (keluar sebagai nilai positif); `saldo_akhir` = saldo awal + masuk − keluar.
- Produces: `KartuStokController@index` (middleware `izin:apotek.kartu_stok,lihat`) — validasi inline `obat_id` nullable integer `exists:mtr_obat,id`, `dari` nullable date, `sampai` nullable date `after_or_equal:dari`; default `dari` = awal bulan ini, `sampai` = hari ini; tanpa `obat_id` view menerima `kartu = null`. Kirim `daftarObat` (semua obat belum terhapus urut nama), `obat` terpilih (nullable), `dari`, `sampai`, `kartu` ke view `apotek.kartu-stok.index` (view di Task 2).
- Produces: route `GET apotek/kartu-stok` nama `kartu-stok.index` di dalam grup `auth` `routes/apotek.php`.

- [ ] **Step 1: Tulis test gagal** service — helper lokal mengikuti pola `buatBatchRetur` di `ReturSupplierServiceTest` (detail + `tambahBatch`), lalu kasus: (a) masuk 100, keluar 30, kembali 5 dalam satu periode → saldo berjalan `100.000/70.000/75.000`, total masuk `105.000`, keluar `30.000`, akhir `75.000`, saldo awal `0.000`; (b) mutasi masuk di-backdate kemarin via update `created_at` → kartu periode hari ini: saldo awal `100.000`, baris hanya mutasi hari ini, saldo akhir benar.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/KartuStokServiceTest.php` — FAIL (class/method belum ada).
- [ ] **Step 3: Implementasi** service, controller, route sesuai Interfaces.
- [ ] **Step 4: Jalankan** file test ini — PASS.
- [ ] **Step 5: Commit** — pesan `feat: query kartu stok per obat dengan saldo berjalan`.

### Task 2: Blade Kartu Stock, menu, hak akses

**Files:**
- Create: `resources/views/apotek/kartu-stok/index.blade.php`
- Modify: `config/menu.php`, `database/seeders/HakAksesAwalSeeder.php`
- Test: `tests/Feature/KartuStokUiTest.php` (via `php artisan make:test --pest KartuStokUiTest --no-interaction`)

**Interfaces:**
- Consumes: variabel controller Task 1 (`daftarObat`, `obat`, `dari`, `sampai`, `kartu`) dan bentuk hasil `KartuStokService::kartu()`.
- Produces: form GET (select obat submit otomatis saat berubah, input `dari`/`sampai`, tombol Saring) ber-class `no-print`; bila obat terpilih: baris Saldo Awal Periode, tabel Tanggal (format d-m-Y H:i), Batch (`nomor_bets` + kedaluwarsa d-m-Y), Mutasi (label Indonesia: penerimaan→Obat Masuk, resep→Pengeluaran Resep, racikan→Pengeluaran Racikan, penjualan_umum→Penjualan Umum, retur_supplier→Retur Supplier, retur_pasien→Retur Pasien, opname_plus→Opname Tambah, opname_minus→Opname Kurang, batal_penerimaan→Pembatalan Penerimaan), Petugas (`pembuat?.nama`), Masuk/Keluar (format 3 desimal dipangkas seperti pola existing), Saldo; kaki tabel total masuk/keluar dan saldo akhir; tombol Print (`window.print()`) ber-class `no-print`; blok `@media print` menyembunyikan header/sidebar/filter/tombol. Bila tidak ada obat: teks petunjuk memilih obat.
- Produces: anak menu baru di grup `pembelian` setelah Jatuh Tempo: `['kode' => 'apotek.kartu_stok', 'nama' => 'Kartu Stock', 'rute' => 'kartu-stok.index']`; seeder apoteker menambah `'apotek.kartu_stok' => 'L'`. Jalankan `php artisan menu:sinkron`.

- [ ] **Step 1: Tulis test gagal** UI — pengguna berizin lihat membuka halaman dan melihat dropdown berisi obat (termasuk yang nonaktif); membuka `?obat_id={id}` menampilkan Saldo Awal Periode dan baris mutasinya; tanpa izin 403. Ikuti pola helper menu di `PenerimaanUiTest` (`buatMenu('apotek.kartu_stok', 'kartu-stok.index', 'Kartu Stock')` di `beforeEach`).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/KartuStokUiTest.php` — FAIL (view belum ada).
- [ ] **Step 3: Implementasi** Blade mengikuti pola `resources/views/apotek/history-pembelian/index.blade.php`; tambah menu + seeder; jalankan `php artisan menu:sinkron`.
- [ ] **Step 4: Jalankan** `tests/Feature/KartuStokUiTest.php tests/Feature/KartuStokServiceTest.php tests/Feature/PenerimaanUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: halaman Kartu Stock di menu Pembelian`.
