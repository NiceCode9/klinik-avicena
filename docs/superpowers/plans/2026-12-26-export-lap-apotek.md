# Export Excel & PDF Lap. Apotek Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Tombol Export Excel (multi-sheet) dan Export PDF pada Lap. Apotek berisi ringkasan existing plus rincian transaksi penjualan (per sumber dan per golongan) dan rincian pembelian per faktur.

**Architecture:** Satu sumber data baru di `LaporanService` (`penjualanDetail()`, `pembelianDetail()`) yang query-nya mencerminkan cabang-cabang `penjualanApotek()`/`pembelianPerSupplier()` existing; `pembelianPerSupplier()` di-refaktor di atas `pembelianDetail()`. Excel memakai `LapApotekExport` multi-sheet (FromArray), PDF memakai Blade cetak khusus via Dompdf. Tanpa migration.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, maatwebsite/excel 4.0.8, barryvdh/laravel-dompdf 3.1.2, Blade.

**Spec:** `docs/superpowers/specs/2026-12-28-export-lap-apotek-design.md`

## Global Constraints

- Definisi angka laporan existing tidak berubah; export adalah tampilan lain dari data yang sama.
- Branch `fitur/penerimaan-tagihan-supplier` yang sama; commit hanya path milik task ini.
- Permission export = `izin:laporan.apotek,lihat` (sama dengan halaman).
- Buat file baru dengan `php artisan make:... --no-interaction`; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Angka Excel ditulis numerik (cast float dari string bcmath); tanggal ditulis string `Y-m-d`.

## Review Focus

1. Jumlah Pendapatan/HPP per sumber dari rincian sama dengan ringkasan `penjualanApotek()` untuk fixture yang sama — diuji di Task 1.
2. Baris jasa ber-HPP 0 dan baris retur berpendapatan/HPP negatif di rincian — diuji di Task 1.
3. Rincian pembelian memakai as-of yang sama dengan rekap (pembayaran/kredit setelah akhir rentang tak terhitung) — diuji di Task 1.
4. Workbook Excel tiga sheet berisi angka numerik dan baris subtotal per kelompok — diuji di Task 2.
5. PDF ter-generate dari view cetak dengan isi yang sama dan tombolnya tampil di halaman — diuji di Task 3.

---

### Task 1: Rincian transaksi di LaporanService

**Files:**
- Modify: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- Consumes: cabang-cabang query existing di `penjualanApotek()` (join dan pengecualian `whereNotExists` batal per sumber dipertahankan persis); `Penerimaan::kreditReturSampai()`.
- Produces: `LaporanService::penjualanDetail(CarbonInterface $dari, CarbonInterface $sampai): Collection` — item berbentuk `array{tanggal: string, sumber: string, golongan: ?string, no_dokumen: string, pasien_pembeli: string, obat: string, jumlah: string, harga_satuan: ?string, pendapatan: string, hpp: string, laba: string}`. Cabang poli dari `apt_pengeluaran_resep` (tanggal = `DATE(diserahkan_pada)`, pasien via kunjungan, harga = `harga_jual_satuan`); umum dari detail penjualan umum (harga = `harga_satuan`, pasien = pasien ?? nama_pembeli); jasa dari `bil_tagihan_detail` komponen `jasa_racik`/`embalase` (obat = label komponen, jumlah `1`, harga null, hpp `0.00`, golongan null); retur dari retur pasien disetujui (pendapatan/hpp negatif, harga = `bcdiv(nilai_kembali, jumlah, 2)`). Urutan hasil: kelompok sumber poli, umum, jasa, retur, lalu tanggal naik.
- Produces: `LaporanService::pembelianDetail(CarbonInterface $dari, CarbonInterface $sampai): Collection` — item `array{supplier: string, tanggal_faktur: string, no_faktur: string, total: string, terbayar: string, kredit: string, sisa: string}` untuk faktur aktif dalam rentang `tanggal_faktur`, terbayar/kredit as-of akhir rentang; urut supplier naik, tanggal faktur naik, id naik. `pembelianPerSupplier()` di-refaktor menjadi agregasi dari method ini (perilaku lama dipertahankan, test lama tetap hijau).

- [ ] **Step 1: Tulis test gagal** di `LaporanServiceTest` memakai fixture existing bila ada (penjualan poli/umum/jasa/retur) — assert: Σ pendapatan rincian per sumber sama dengan `penjualanApotek()['sumber']`, baris jasa HPP `0.00`, baris retur negatif kedua nilai; dan untuk pembelian: rincian faktur dengan pembayaran/kredit sesudah rentang menampilkan as-of yang sama seperti rekap (`terbayar`/`kredit` per faktur individual).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/LaporanServiceTest.php` — FAIL (method belum ada).
- [ ] **Step 3: Implementasi** kedua method + refactor `pembelianPerSupplier()` sesuai Interfaces.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanServiceTest.php tests/Feature/PembayaranSupplierServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: rincian transaksi penjualan dan pembelian untuk export`.

### Task 2: Export Excel multi-sheet + route

**Files:**
- Create: `app/Exports/LapApotekExport.php`, `app/Exports/Sheets/PenjualanSheet.php`, `app/Exports/Sheets/PerGolonganSheet.php`, `app/Exports/Sheets/PembelianSheet.php` (via `php artisan make:class Exports/... --no-interaction` sesuai path)
- Modify: `app/Http/Controllers/Laporan/LaporanController.php`, `routes/laporan.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Consumes: `LaporanService::penjualanApotek()`, `penjualanDetail()`, `pembelianPerSupplier()`, `pembelianDetail()` dari Task 1.
- Produces: `LapApotekExport implements WithMultipleSheets` — constructor `(CarbonInterface $dari, CarbonInterface $sampai)`; `sheets()` memanggil service sekali dan membagikan hasilnya ke tiga sheet berjudul `Penjualan`, `Per Golongan`, `Pembelian`, masing-masing `FromArray` + `WithTitle` dengan tata letak baris persis spec: judul, baris Periode, ringkasan, lalu rincian tergrup dengan baris subtotal per kelompok (label subtotal di kolom pertama/teks tanggal). Sel uang dan jumlah bertipe float.
- Produces: `LaporanController@exportExcel(FilterLaporanRequest $request)` — memakai rentang yang sama dengan `apotek()` (default bulan berjalan), mengembalikan `Excel::download(new LapApotekExport(...), 'lap-apotek-{dari}-{sampai}.xlsx')`; middleware `izin:laporan.apotek,lihat` ditambah untuk method ini. Route `GET laporan/apotek/export/excel` nama `laporan-apotek.export-excel`.

- [ ] **Step 1: Tulis test gagal** UI — GET route export excel sebagai pengguna berizin `laporan.apotek` menghasilkan respons unduhan spreadsheet (assert download biner/content-type xlsx dan nama berkas mengikuti rentang default); tanpa izin 403.
- [ ] **Step 2: Jalankan** test tersebut — FAIL (route/class belum ada).
- [ ] **Step 3: Implementasi** keempat class export, method controller, route, middleware.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: export Excel Lap. Apotek multi-sheet`.

### Task 3: Export PDF + tombol di halaman

**Files:**
- Create: `resources/views/laporan/apotek-print.blade.php`
- Modify: `app/Http/Controllers/Laporan/LaporanController.php`, `resources/views/laporan/apotek.blade.php`, `routes/laporan.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Consumes: method Task 1 dan pola route Task 2 (`exportExcel` sebagai acuan rentang/izin).
- Produces: `LaporanController@exportPdf(FilterLaporanRequest $request)` — `Pdf::loadView('laporan.apotek-print', [...data yang sama dengan halaman + rincian...])->setPaper('a4', 'landscape')->download('lap-apotek-{dari}-{sampai}.pdf')`; route `GET laporan/apotek/export/pdf` nama `laporan-apotek.export-pdf`, izin lihat.
- Produces: view cetak mandiri (tanpa layout aplikasi) berisi judul, periode, tanggal cetak, lalu seksi yang sama dengan Excel: Ringkasan Penjualan (+baris Neto dan dua catatan), Rincian Penjualan tergrup sumber, Penjualan per Golongan (ringkasan + rincian tergrup golongan), Pembelian per Supplier (ringkasan + rincian per faktur tergrup supplier) — angka format 0 desimal seperti halaman, tabel dengan `thead` yang berulang antarhalaman (CSS print dasar).
- Produces: dua tombol **Export Excel** dan **Export PDF** di halaman Lap. Apotek yang membawa parameter `dari`/`sampai` dari filter berjalan.

- [ ] **Step 1: Tulis test gagal** UI — halaman memuat kedua tombol; GET route PDF menghasilkan respons `application/pdf` yang diawali `%PDF`.
- [ ] **Step 2: Jalankan** test tersebut — FAIL.
- [ ] **Step 3: Implementasi** view cetak, method controller, route, tombol.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanUiTest.php tests/Feature/LaporanServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: export PDF Lap. Apotek dan tombol export`.
