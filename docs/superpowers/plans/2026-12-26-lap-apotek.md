# Lap. Apotek (Penjualan + Pembelian) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) structure for tracking.

**Goal:** Satu halaman Lap. Apotek di grup Pembelian untuk tutup buku bulanan: laporan penjualan existing ditambah rekap pembelian per supplier per tanggal tutup buku.

**Architecture:** `LaporanService::pembelianPerSupplier()` menghitung per faktur aktif dalam rentang (total dari snapshot, terbayar as-of dari agregat pembayaran, kredit as-of dari helper model yang sama dengan kartu tagihan), lalu menjumlahkan per supplier di PHP. Menu `laporan.apotek` hanya berpindah grup dan berganti nama — kode dan rute tidak berubah.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-28-lap-apotek-pembelian-design.md`

## Global Constraints

- Kode menu `laporan.apotek` dan rute `laporan-apotek.index` tidak berubah; hanya grup dan nama tampilannya berubah. Jalankan `php artisan menu:sinkron` setelah `config/menu.php` berubah.
- Angka penjualan existing tidak diubah definisinya.
- Kredit retur selalu lewat helper model (`kreditReturSampai`) — jangan buat rumus kedua.
- Buat file baru dengan `php artisan make:... --no-interaction` bila perlu; `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit.
- Commit hanya path milik task ini.

## Review Focus

1. Pembayaran setelah tanggal akhir rentang tidak mengurangi Terbayar pada rentang itu, tetapi mengurangi pada rentang yang memuatnya — diuji di Task 1.
2. Kredit retur yang diterima setelah tanggal akhir tidak mengurangi Kredit Retur pada rentang itu — diuji di Task 1.
3. Faktur batal dan faktur di luar rentang Tanggal Faktur tidak terhitung di kolom mana pun — diuji di Task 1.
4. Sisa per supplier = total − terbayar − kredit dan baris total adalah jumlah semua supplier — diuji di Task 1.
5. Menu Lap. Apotek tampil di grup Pembelian dan halaman menampilkan seksi Pembelian per Supplier — diuji di Task 2.

---

### Task 1: Kredit as-of + rekap pembelian per supplier di LaporanService

**Files:**
- Modify: `app/Models/Apotek/Penerimaan.php` (`hitungKredit` menerima batas sampai opsional; method baru `kreditReturSampai`)
- Modify: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- Consumes: `Penerimaan::kreditRetur()`/`hitungKredit()` existing; pembuatan faktur uji lewat `PenerimaanService::simpan()`, pembayaran lewat `PembayaranSupplierService::bayar()`, retur lewat `ReturSupplierService` (simp. simpan/kirim/terima, lalu backdate `apt_retur_supplier.updated_at` via query update untuk simulasi tanggal terima).
- Produces: `Penerimaan::kreditReturSampai(\Carbon\CarbonInterface $sampai): string` — kredit dari retur berstatus `diterima_supplier` dengan `updated_at <= $sampai`, berbagi badan `hitungKredit()` yang sama (`hitungKredit(?int $hanyaReturId, ?CarbonInterface $sampai = null)`); `kreditRetur()` existing tidak berubah perilakunya (cache per instance tetap hanya untuk jalur tanpa batas).
- Produces: `LaporanService::pembelianPerSupplier(CarbonInterface $dari, CarbonInterface $sampai): array{baris: Collection<int, array{supplier: string, jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}>, total: array{jumlah_faktur: int, total: string, terbayar: string, kredit: string, sisa: string}}` — faktur `aktif` dengan `tanggal_faktur` dalam rentang saja; terbayar per faktur dari satu query agregat `apt_pembayaran_supplier` (status aktif, `tanggal_bayar <= akhir rentang`, group by `penerimaan_id`); kredit per faktur dari `kreditReturSampai($akhir)`; pengelompokan per supplier di PHP, urut nama supplier naik.

- [ ] **Step 1: Tulis test gagal** di `LaporanServiceTest` — dengan faktur Rp10.000 per supplier: A dibayar Rp4.000 (2026-11-26) dan Rp3.000 (2026-12-05), retur 2 unit diterima lalu `updated_at` retur di-backdate/di-forward ke 2026-12-05; B satu faktur lunas. Assert rentang November: A terbayar `4000.00`, kredit `0.00`, sisa `6000.00`; rentang s/d 5 Desember: terbayar `7000.00`, kredit `2000.00`, sisa `1000.00`. Faktur Oktober dan faktur batal dalam rentang tidak terhitung. Baris total = jumlah kedua supplier.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/LaporanServiceTest.php` — FAIL (method belum ada).
- [ ] **Step 3: Implementasi** sesuai Interfaces; jangan ubah method laporan existing.
- [ ] **Step 4: Jalankan** file test ini + `tests/Feature/PembayaranSupplierServiceTest.php` (memastikan `kreditRetur()` tidak berubah) — PASS.
- [ ] **Step 5: Commit** — pesan `feat: rekap pembelian per supplier untuk Lap. Apotek`.

### Task 2: Seksi pembelian di halaman Lap. Apotek + pindah menu

**Files:**
- Modify: `app/Http/Controllers/Laporan/LaporanController.php` (`apotek()` menambah `pembelian`), `resources/views/laporan/apotek.blade.php` (judul menjadi Lap. Apotek + seksi Pembelian per Supplier), `config/menu.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Consumes: `LaporanService::pembelianPerSupplier()` dari Task 1; variabel existing halaman (`hasil`, `dari`, `sampai`).
- Produces: halaman menampilkan kartu "Pembelian per Supplier" — tabel Supplier, Faktur, Total Pembelian, Terbayar, Kredit Retur, Sisa Hutang dengan baris Total; semua nominal format 2 desimal mengikuti pola halaman. Menu: entri `laporan.apotek` dihapus dari grup Laporan dan ditambah di grup Pembelian setelah Mutasi & Penyesuaian dengan nama "Lap. Apotek".

- [ ] **Step 1: Tulis test gagal** UI di `LaporanUiTest` mengikuti pola file tersebut (helper izin existing) — pengguna berizin `laporan.apotek` membuka halaman dan melihat "Pembelian per Supplier" beserta nama supplier dari faktur uji.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/LaporanUiTest.php` — FAIL (seksi belum ada).
- [ ] **Step 3: Implementasi** controller + Blade + menu; jalankan `php artisan menu:sinkron`.
- [ ] **Step 4: Jalankan** `tests/Feature/LaporanUiTest.php tests/Feature/LaporanServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: seksi Pembelian per Supplier pada Lap. Apotek`.
