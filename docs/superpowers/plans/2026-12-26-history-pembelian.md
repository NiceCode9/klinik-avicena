# History Pembelian Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Halaman riwayat pembelian supplier (menu baru di grup Pembelian) dengan saringan nomor faktur, supplier, rentang Tanggal Faktur, dan status pembayaran, read-only menuju rincian faktur yang sudah ada.

**Architecture:** Satu service query `HistoryPembelianService` yang menyaring kandidat faktur di SQL lalu menghitung status/sisa dari helper model yang sama dengan kartu tagihan (satu kebenaran), menempelkannya sebagai atribut hasil; controller tipis memaginasi koleksi itu. Tidak ada perubahan skema, service stok, atau helper tagihan.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-26-history-pembelian-design.md`

## Global Constraints

- Kode menu baru `apotek.history_pembelian` tidak boleh diubah setelah dipakai; jalankan `php artisan menu:sinkron` setelah `config/menu.php` berubah.
- Izin lewat middleware `izin:<kode>,<aksi>`; pesan validasi Bahasa Indonesia.
- Query daftar memakai eager loading dan paginasi; jangan panggil helper sisa/status per baris di Blade — service menempelkan atributnya.
- Buat file baru dengan `php artisan make:... --no-interaction` sesuai konvensi proyek; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini (working tree membawa perubahan lama yang bukan milik pekerjaan ini).

## Review Focus

1. Rentang Tanggal Faktur inklusif di kedua ujung (`dari` dan `sampai` sama-sama masuk) — diuji di Task 1.
2. Status `lewat`: faktur lewat jatuh tempo masuk saringan lewat dan tidak dihitung lunas/sebagian dari label yang sama — diuji di Task 1.
3. Faktur `batal` hanya muncul pada saringan `semua`, dikecualikan dari semua status pembayaran spesifik — diuji di Task 1.
4. Kredit retur mengubah sisa/status di history sama seperti di kartu tagihan — diuji di Task 1.
5. Supplier nonaktif/terhapus tetap bisa disaring dan faktur lamanya tetap tampil — diuji di Task 1 (filter id) dan Task 2 (dropdown memuatnya).

---

### Task 1: Service daftar history + controller + route

**Files:**
- Create: `app/Services/Apotek/HistoryPembelianService.php` (via `php artisan make:class Services/Apotek/HistoryPembelianService --no-interaction`)
- Create: `app/Http/Controllers/Apotek/HistoryPembelianController.php`, `app/Http/Requests/Apotek/FilterHistoryPembelianRequest.php` (via `make:controller`/`make:request`)
- Modify: `routes/apotek.php`
- Test: `tests/Feature/HistoryPembelianServiceTest.php` (via `php artisan make:test --pest HistoryPembelianServiceTest --no-interaction`)

**Interfaces:**
- Consumes: `Penerimaan::sisaBayar()`, `statusBayar()`, `jatuhTempoLewat()`; pembuatan faktur uji lewat `PenerimaanService::simpan()`, pembayaran lewat `PembayaranSupplierService::bayar()`, retur lewat `ReturSupplierService`.
- Produces: `HistoryPembelianService::daftar(array $filter): \Illuminate\Support\Collection` — kunci filter: `cari` (?string, substring `no_faktur`), `supplier_id` (?int), `dari`/`sampai` (?string `Y-m-d`, inklusif pada `tanggal_faktur`), `status_pembayaran` (string: `semua` default, `belum_bayar`, `sebagian`, `lunas`, `lewat`). Hasil terurut `tanggal_faktur desc, id desc`, eager `supplier`, dan setiap item membawa atribut `sisa_bayar` (string), `status_bayar` (string), `lewat_jatuh_tempo` (bool) yang di-set dari helper model. Faktur `batal` hanya lolos bila status `semua`.
- Produces: `FilterHistoryPembelianRequest` rules — `cari` nullable string max 50; `supplier_id` nullable integer `exists:mtr_supplier,id`; `dari` nullable date; `sampai` nullable date `after_or_equal:dari`; `status_pembayaran` nullable `in:semua,belum_bayar,sebagian,lunas,lewat`.
- Produces: `HistoryPembelianController@index` (middleware `izin:apotek.history_pembelian,lihat`) — memanggil service, memaginasi koleksi 20/halaman sebagai `LengthAwarePaginator` ber-path URL sekarang, dan mengirim `data`, `filter`, `daftarSupplier` (semua supplier `withTrashed`, urut nama) ke view `apotek.history-pembelian.index` (view dibuat di Task 2; task ini cukup controller menyelesaikan request bila view ada — test Task 1 adalah service-level).
- Produces: route `GET apotek/history-pembelian` nama `history-pembelian.index`.

- [ ] **Step 1: Tulis test gagal** service — helper lokal membuat faktur lewat `PenerimaanService` (pola `buatFakturLengkap` di `PembayaranSupplierServiceTest`), lalu kasus: saring `cari`; saring `supplier_id`; saring supplier yang sudah terhapus (soft delete) tetap menemukan fakturnya; rentang inklusif; status `belum_bayar`, `sebagian` (bayar sebagian), `lunas` (bayar penuh), `lewat` (jatuh tempo kemarin, belum bayar); sebagian lewat kredit retur diterima; faktur batal hanya di `semua`; atribut `sisa_bayar`/`status_bayar`/`lewat_jatuh_tempo` terpasang benar; urutan terbaru dulu.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/HistoryPembelianServiceTest.php` — FAIL (class belum ada).
- [ ] **Step 3: Implementasi** service (query kandidat → tempel atribut dari helper → saring status di PHP → `values()`), request, controller, route.
- [ ] **Step 4: Jalankan** file test ini — PASS.
- [ ] **Step 5: Commit** — pesan `feat: query History Pembelian dengan saringan faktur dan status bayar`.

### Task 2: Blade history, menu Pembelian, hak akses

**Files:**
- Create: `resources/views/apotek/history-pembelian/index.blade.php`
- Modify: `config/menu.php`, `database/seeders/HakAksesAwalSeeder.php`, `routes/apotek.php` (hanya bila route ditaruh di Task 1 — tidak perlu bila sudah)
- Test: `tests/Feature/HistoryPembelianUiTest.php` (via `php artisan make:test --pest HistoryPembelianUiTest --no-interaction`)

**Interfaces:**
- Consumes: `HistoryPembelianController@index` dari Task 1 dengan variabel `data` (paginator berisi atribut `sisa_bayar`, `status_bayar`, `lewat_jatuh_tempo`), `filter`, `daftarSupplier`; rute rincian `penerimaan.show`.
- Produces: form saringan GET (cari, supplier, dari, sampai, status) menempel nilai filter berjalan; tabel kolom Tanggal Faktur, No. Faktur (+badge Batal bila batal), Supplier, Total, Jatuh Tempo, Sisa, Status Bayar (badge Belum Bayar/Sebagian/Lunas + badge Lewat Jatuh Tempo bila atributnya true), tombol Lihat; footer pagination.
- Produces: anak menu baru di grup `pembelian`: `['kode' => 'apotek.history_pembelian', 'nama' => 'History Pembelian', 'rute' => 'history-pembelian.index']` setelah Obat Masuk; `apoteker` diberi `'apotek.history_pembelian' => 'L'` di seeder. Jalankan `php artisan menu:sinkron`.

- [ ] **Step 1: Tulis test gagal** UI — pengguna berizin `apotek.history_pembelian` dapat membuka halaman dan melihat faktur beserta label statusnya; saringan `?status_pembayaran=lunas` menyembunyikan faktur belum bayar; pengguna tanpa izin mendapat 403. Ikuti pola helper menu di `PenerimaanUiTest` (`buatMenu('apotek.history_pembelian', 'history-pembelian.index', 'History Pembelian')` di `beforeEach`).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/HistoryPembelianUiTest.php` — FAIL (view/menu belum ada).
- [ ] **Step 3: Implementasi** Blade mengikuti pola `resources/views/apotek/penerimaan/index.blade.php`; tambah menu + seeder; jalankan `php artisan menu:sinkron`.
- [ ] **Step 4: Jalankan** kedua file test history + `tests/Feature/PenerimaanUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: halaman History Pembelian di menu Pembelian`.
