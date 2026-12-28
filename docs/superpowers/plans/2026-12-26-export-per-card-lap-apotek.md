# Export per Card Lap. Apotek Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Export Excel & PDF per card (Ringkasan Penjualan, Penjualan per Golongan, Pembelian per Supplier) dengan rincian transaksi, menggantikan export gabungan satu workbook/satu PDF.

**Architecture:** Data rincian dari method service yang sama dengan laporan layar (`penjualanDetail()` ditambah kunci `asal` untuk retur, method baru `penjualanJasaPerResep()`, `pembelianDetail()` existing). Excel memakai tiga class export multi-sheet dengan sheet FromArray bergaya trait bersama yang diperluas (merge baris judul/label, border semua sel, auto-size terbatas lebar maksimum, freeze). PDF memakai tiga view cetak mandiri. Route dan class export gabungan lama dihapus.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, maatwebsite/excel 4.0.8, barryvdh/laravel-dompdf 3.1.2, Blade.

**Spec:** `docs/superpowers/specs/2026-12-28-export-per-card-lap-apotek-design.md`

## Global Constraints

- Definisi angka laporan existing tidak berubah; export adalah tampilan lain dari data yang sama.
- Permission export = `izin:laporan.apotek,lihat`; nama berkas `lap-apotek-{card}-{dari}-{sampai}.xlsx/.pdf`.
- Angka Excel numerik (float), tanggal string `Y-m-d`; uang PDF format 0 desimal seperti halaman.
- Buat file baru dengan `php artisan make:... --no-interaction`; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini.

## Review Focus

1. Agregasi Jasa per Resep menjumlahkan komponen per resep dengan benar (1 jasa racik + 2 embalase menjadi satu baris) — diuji di Task 1.
2. Baris retur terbawa kunci `asal` yang benar (resep → poli, penjualan umum → umum) dan tetap cocok dengan ringkasan — diuji di Task 1.
3. Ketiga route Excel menghasilkan workbook dengan sheet dan judul yang benar lewat Excel fake — diuji di Task 2.
4. Route export lama sudah tidak ada dan ketiga route PDF menghasilkan dokumen PDF — diuji di Task 2/3.
5. Setiap card memiliki tombol Export Excel dan Export PDF — diuji di Task 3.

---

### Task 1: Agregasi jasa per resep + kunci asal retur

**Files:**
- Modify: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- Consumes: cabang retur existing di `penjualanDetail()`; fixture jasa existing (tagihanDetail komponen `jasa_racik`/`embalase` pada resep yang sama).
- Produces: setiap baris `penjualanDetail()` membawa kunci tambahan `asal` — untuk baris retur: `poli` bila `rt.resep_id` terisi, selain itu `umum`; untuk baris lain sama dengan `sumber`-nya. (Kolom bantu `asal_resep_id` ditambahkan ke semua cabang union dengan nilai NULL selain retur agar urutan kolom tidak bergeser.)
- Produces: `LaporanService::penjualanJasaPerResep(CarbonInterface $dari, CarbonInterface $sampai): Collection` — item `array{tanggal: string, no_resep: string, pasien: string, jasa_racik: string, embalase: string, total: string}`; sumber `bil_tagihan_detail` komponen `jasa_racik`/`embalase` pada tagihan farmasi tidak batal, tergrup per resep, tanggal dari `diserahkan_pada`, urut tanggal naik lalu id resep; filter pengecualian batal mengikuti cabang jasa existing.

- [ ] **Step 1: Tulis test gagal** — (a) satu resep dengan TagihanDetail jasa_racik Rp5.000 dan dua embalase Rp1.000 + Rp2.000 menghasilkan satu baris: jasa_racik `5000.00`, embalase `3000.00`, total `8000.00`, no_resep dan pasien dari resep fixture; (b) baris retur dari resep ber-`asal = poli` dan dari penjualan umum ber-`asal = umum` pada hasil `penjualanDetail()`.
- [ ] **Step 2: Jalankan** test tersebut — FAIL (method/kunci belum ada).
- [ ] **Step 3: Implementasi** kedua perubahan di `LaporanService` sesuai Interfaces; jangan ubah ringkasan existing.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: agregasi jasa per resep dan asal retur untuk export`.

### Task 2: Class export Excel per card + route + controller

**Files:**
- Create: `app/Exports/RingkasanPenjualanExport.php`, `app/Exports/GolonganExport.php`, `app/Exports/PembelianExport.php`, `app/Exports/Sheets/RingkasanSheet.php`, `app/Exports/Sheets/PoliSheet.php`, `app/Exports/Sheets/UmumSheet.php`, `app/Exports/Sheets/JasaSheet.php`, `app/Exports/Sheets/RingkasanGolonganSheet.php`, `app/Exports/Sheets/RincianGolonganSheet.php`, `app/Exports/Sheets/RingkasanPembelianSheet.php`, `app/Exports/Sheets/RincianPembelianSheet.php` (via `php artisan make:class ...`)
- Delete: `app/Exports/LapApotekExport.php`, `app/Exports/Sheets/PenjualanSheet.php`, `app/Exports/Sheets/PerGolonganSheet.php`, `app/Exports/Sheets/PembelianSheet.php`
- Modify: `app/Exports/Sheets/Concerns/MenataSheet.php`, `app/Http/Controllers/Laporan/LaporanController.php`, `routes/laporan.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Consumes: `penjualanApotek()`, `penjualanDetail()`, `penjualanJasaPerResep()`, `pembelianPerSupplier()`, `pembelianDetail()`.
- Produces: trait `MenataSheet` diperluas: implements `WithEvents` dengan `registerEvents()` mendaftarkan `AfterSheet` yang (1) me-merge baris-baris dari `barisGabung(): array<int,int>` (abstrak baru per sheet) dari kolom A s/d `kolomTerakhir()`, (2) menerapkan border tipis ke seluruh rentang terpakai `A1:{kolomTerakhir}{highestRow}`, (3) membatasi lebar tiap kolom hasil auto-size (`ShouldAutoSize`) ke nilai `columnWidths()` sebagai maksimum. Sheet berhenti mengimplementasikan `WithColumnWidths` sebagai lebar tetap dan sebagai gantinya `ShouldAutoSize`; `columnWidths()` yang sudah ada menjadi batas maksimum.
- Produces: `RingkasanPenjualanExport` (4 sheet: Ringkasan, Poli, Umum, Jasa) — Poli memuat baris sumber poli lalu subtotalnya, baris retur ber-`asal poli` lalu subtotalnya (label jelas per kelompok); Umum analog; Jasa dari `penjualanJasaPerResep()`. `GolonganExport` (2 sheet: Ringkasan Golongan, Rincian per Golongan). `PembelianExport` (2 sheet: Ringkasan Pembelian, Rincian Pembelian).
- Produces: method controller `exportRingkasanExcel`, `exportGolonganExcel`, `exportPembelianExcel` (middleware lihat ditambah ketiganya) dan route `apotek/export/ringkasan/excel`, `.../golongan/excel`, `.../pembelian/excel` dengan nama `laporan-apotek.ringkasan.excel` dst. Route lama `apotek/export/excel` dihapus.

- [ ] **Step 1: Tulis test gagal** UI — dengan `Excel::fake()`: GET ketiga route excel menghasilkan `assertDownloaded` dengan nama berkas `lap-apotek-{card}-{dari}-{sampai}.xlsx` dan callback memeriksa judul sheet; tanpa izin 403 pada salah satu route.
- [ ] **Step 2: Jalankan** test tersebut — FAIL (route/class belum ada, route lama masih ada).
- [ ] **Step 3: Implementasi** trait, kesebelas class export/sheet, method controller, route (hapus route lama).
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanUiTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: export Excel per card Lap. Apotek`.

### Task 3: PDF per card + tombol per card

**Files:**
- Create: `resources/views/laporan/partials/print-style.blade.php`, `resources/views/laporan/ringkasan-print.blade.php`, `resources/views/laporan/golongan-print.blade.php`, `resources/views/laporan/pembelian-print.blade.php`
- Delete: `resources/views/laporan/apotek-print.blade.php`
- Modify: `app/Http/Controllers/Laporan/LaporanController.php`, `resources/views/laporan/apotek.blade.php`, `routes/laporan.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Consumes: method service Task 1 dan pola route/method Task 2.
- Produces: `exportRingkasanPdf`, `exportGolonganPdf`, `exportPembelianPdf` — masing-masing memuat view cetak card-nya (A4 landscape, nama berkas `lap-apotek-{card}-{dari}-{sampai}.pdf`) dengan seksi yang sama seperti sheet Excel card tersebut termasuk subtotal kelompok. Route lama `apotek/export/pdf` dihapus.
- Produces: tombol Export Excel dan Export PDF di header tiap card (Ringkasan Penjualan, Penjualan per Golongan, Pembelian per Supplier) membawa parameter `dari`/`sampai` berjalan; dua tombol global di atas halaman dihapus.

- [ ] **Step 1: Tulis test gagal** UI — halaman memuat tiga pasang tombol (hitung kemunculan teks), ketiga route PDF menghasilkan `application/pdf` berawal `%PDF`, route PDF lama 404.
- [ ] **Step 2: Jalankan** test tersebut — FAIL.
- [ ] **Step 3: Implementasi** view cetak per card (style bersama via partial), method+route PDF, tombol per card; hapus view dan route lama.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanUiTest.php tests/Feature/LaporanServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: export PDF per card Lap. Apotek dan tombol per card`.
