# Mutasi & Penyesuaian Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman daftar mutasi stok lintas semua obat dengan saringan tanggal/obat/jenis/petugas dan jalan pintas resmi ke Stock Opname untuk penyesuaian, di grup menu Pembelian.

**Architecture:** Service baru `MutasiService` melakukan query SQL berpaginasi atas `apt_mutasi_stok`; perhitungan Keterangan difaktorkan dari `KartuStokService` menjadi satu helper publik `tempelKeterangan()` yang dipakai kedua halaman agar tidak ada dua rumus. Tidak ada migration dan tidak ada jalur ubah stok baru — penyesuaian tetap lewat Opname yang ada.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-27-mutasi-dan-penyesuaian-design.md`

## Global Constraints

- Kode menu baru `apotek.mutasi_penyesuaian` tidak boleh diubah setelah dipakai; jalankan `php artisan menu:sinkron` setelah `config/menu.php` berubah.
- Izin lewat middleware `izin:<kode>,<aksi>`; label UI Bahasa Indonesia.
- Stok hanya berubah lewat `StokService` — halaman ini read-only, tidak ada aksi mutasi baru.
- Buat file baru dengan `php artisan make:... --no-interaction`; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini.

## Review Focus

1. Rentang tanggal inklusif dan mutasi di luar rentang tidak masuk daftar maupun total halaman — diuji di Task 1.
2. Keterangan pada daftar global identik dengan Kartu Stock untuk dokumen sumber yang sama (penerimaan dan penjualan umum) — diuji di Task 1.
3. Saringan jenis `opname_minus` hanya menampilkan mutasi opname kurang — diuji di Task 1.
4. Tautan penyesuaian ke Stock Opname hanya tampil bagi yang berizin lihat opname — diuji di Task 2.
5. Halaman tanpa izin mutasi ditolak 403 dan tidak ada aksi ubah stok yang terekspos — diuji di Task 2.

---

### Task 1: Faktorisasi keterangan + service daftar mutasi + controller + route

**Files:**
- Modify: `app/Services/Apotek/KartuStokService.php` (ekstrak `tempelKeterangan`)
- Create: `app/Services/Apotek/MutasiService.php` (via `php artisan make:class Services/Apotek/MutasiService --no-interaction`), `app/Http/Controllers/Apotek/MutasiController.php` (via `php artisan make:controller Apotek/MutasiController --no-interaction`)
- Modify: `routes/apotek.php`
- Test: `tests/Feature/MutasiServiceTest.php` (via `php artisan make:test --pest MutasiServiceTest --no-interaction`)

**Interfaces:**
- Consumes: relasi `MutasiStok::obat()`, `stokBatch()`, `pembuat()`; pembuatan data uji lewat `StokService::tambahBatch()`/`kurangi()`/`sesuaikan()` dan record minimal PenjualanUmum/Opname mengikuti pola `KartuStokServiceTest`.
- Produces: `KartuStokService::tempelKeterangan(Collection $mutasi): Collection` — publik, menempel atribut `keterangan` per item dari peta referensi yang sudah ada; `kartu()` memakainya (hasil kartu tidak berubah, test kartu lama tetap hijau).
- Produces: `MutasiService::daftar(array $filter): \Illuminate\Pagination\LengthAwarePaginator` — kunci: `dari`/`sampai` (string `Y-m-d` wajib dari controller, inklusif pada `created_at`), `cari` (?string nama obat sebagian), `jenis_mutasi` (?string), `petugas_id` (?int). Query: eager `obat`, `stokBatch.penerimaanDetail.penerimaan.supplier`, `pembuat`; urut `created_at desc, id desc`; `paginate(20)` di SQL, lalu `setCollection()` dengan hasil `tempelKeterangan()`.
- Produces: `MutasiController@index` (middleware `izin:apotek.mutasi_penyesuaian,lihat`) — validasi inline lalu resolusi default `dari` = awal bulan ini, `sampai` = hari ini, dan tolak bila `dari > sampai` sesudah resolusi dengan `ValidationException` pada `sampai` (pola `KartuStokController`); rules: `cari` nullable string max 50, `jenis_mutasi` nullable `in:` kesembilan nilai enum, `petugas_id` nullable integer `exists:sys_pengguna,id`. Kirim `data` (`withQueryString()`), `filter`, `daftarPetugas` (semua pengguna `withTrashed` urut nama), `daftarJenis` (map nilai→label Indonesia yang sama seperti Kartu Stock) ke view `apotek.mutasi-penyesuaian.index` (view di Task 2).
- Produces: route `GET apotek/mutasi-penyesuaian` nama `mutasi-penyesuaian.index`.

- [ ] **Step 1: Tulis test gagal** service — helper lokal mengikuti pola `KartuStokServiceTest` (obat + batch via detail/`tambahBatch`), lalu kasus: default rentang bulan ini memuat mutasi hari ini dan mengecualikan mutasi yang di-backdate bulan lalu; saring `cari` nama obat; saring `jenis_mutasi=opname_minus` (dibuat via `StokService::sesuaikan()` dengan sumber record Opname minimal) hanya menyisakan baris itu; saring `petugas_id`; keterangan penerimaan = nama supplier dan keterangan penjualan umum = `{no_penjualan} | {d-m-Y} | {pembeli}` sama seperti Kartu Stock; urutan terbaru dulu.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/MutasiServiceTest.php` — FAIL (class/method belum ada).
- [ ] **Step 3: Implementasi** refactor `tempelKeterangan`, `MutasiService`, controller, route sesuai Interfaces.
- [ ] **Step 4: Jalankan** `tests/Feature/MutasiServiceTest.php tests/Feature/KartuStokServiceTest.php` — PASS (kartu tidak berubah perilaku).
- [ ] **Step 5: Commit** — pesan `feat: query daftar mutasi global dengan keterangan dokumen`.

### Task 2: Blade Mutasi & Penyesuaian, menu, hak akses

**Files:**
- Create: `resources/views/apotek/mutasi-penyesuaian/index.blade.php`
- Modify: `config/menu.php`, `database/seeders/HakAksesAwalSeeder.php`
- Test: `tests/Feature/MutasiUiTest.php` (via `php artisan make:test --pest MutasiUiTest --no-interaction`)

**Interfaces:**
- Consumes: variabel controller Task 1 (`data`, `filter`, `daftarPetugas`, `daftarJenis`); rute `opname.index` yang sudah ada.
- Produces: form saringan GET (dari, sampai, cari, jenis_mutasi dari `daftarJenis`, petugas_id dari `daftarPetugas`, tombol Saring + Reset); tautan/kartu "Penyesuaian stok via Stock Opname" ke `opname.index` hanya dalam `@izin('apotek.opname', 'lihat')`; tabel kolom Tanggal (d-m-Y H:i), Obat, Batch (nomor + ED kecil), Jenis (label dari `daftarJenis`), Keterangan, Petugas, Masuk, Keluar (format 3 desimal dipangkas seperti pola Kartu Stock); footer pagination.

- [ ] **Step 1: Tulis test gagal** UI — pengguna berizin `apotek.mutasi_penyesuaian` dapat membuka halaman dan melihat baris mutasi; tautan Stock Opname tampil hanya bila juga berizin lihat opname; tanpa izin mutasi 403. Ikuti pola helper menu di `PenerimaanUiTest` (`buatMenu('apotek.mutasi_penyesuaian', 'mutasi-penyesuaian.index', 'Mutasi & Penyesuaian')` di `beforeEach`).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/MutasiUiTest.php` — FAIL (view belum ada).
- [ ] **Step 3: Implementasi** Blade mengikuti pola `resources/views/apotek/history-pembelian/index.blade.php`; tambah menu + seeder; jalankan `php artisan menu:sinkron`.
- [ ] **Step 4: Jalankan** `tests/Feature/MutasiUiTest.php tests/Feature/MutasiServiceTest.php tests/Feature/KartuStokUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: halaman Mutasi dan Penyesuaian di menu Pembelian`.
