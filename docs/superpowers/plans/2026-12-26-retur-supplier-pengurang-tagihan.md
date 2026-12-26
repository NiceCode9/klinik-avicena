# Retur Supplier Pengurang Tagihan Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Retur supplier yang sudah diterima supplier mengurangi sisa tagihan faktur asal secara otomatis sebagai kredit (nota kredit), dihitung dari snapshot faktur.

**Architecture:** Tidak ada migration dan tidak ada service baru. Perhitungan kredit tinggal sebagai helper turunan di model `Penerimaan` (dan delegasi di `ReturSupplier`), memakai snapshot detail/diskon/PPN faktur yang immutable; `sisaBayar()` dan `statusBayar()` yang sudah ada berubah memasukkannya, sehingga pembayaran, tampilan tagihan, dan penanda lewat tempo otomatis konsisten.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5.

**Spec:** `docs/superpowers/specs/2026-12-26-retur-supplier-pengurang-tagihan-design.md`

## Global Constraints

- Semua perubahan stok tetap lewat `StokService`; fitur ini tidak mengubah mutasi stok sama sekali.
- Faktur dan pembayaran supplier tidak diedit; perhitungan kredit membaca snapshot yang sudah tersimpan (`apt_penerimaan_detail.diskon_rupiah`, `apt_penerimaan.diskon_faktur_rupiah`, `ppn_persen`, `total`).
- Uang memakai bcmath 2 desimal half-up; pembagian skala 6. Pesan error Bahasa Indonesia.
- Jalankan `vendor/bin/pint --format agent` pada file PHP yang diubah sebelum commit; commit hanya path milik task ini.

## Review Focus

1. Retur berdiskon item + diskon faktur + PPN: kredit parsial harus persis Rp9.490,50 untuk contoh di Task 1 — diuji di Task 1.
2. Retur masih draf/dikirim atau dibatalkan dari dikirim: sisa tagihan tidak berubah sama sekali — diuji di Task 1.
3. Kredit melebihi sisa (sudah dibayar penuh lalu diretur semua): sisa negatif, status lunas, pembayaran baru ditolak — diuji di Task 1.
4. Kredit sebagian tanpa pembayaran: status menjadi `sebagian`, bukan `belum_bayar` — diuji di Task 1.
5. Halaman rincian faktur menampilkan kredit dengan angka yang sama dengan helper model — diuji di Task 2.

---

### Task 1: Helper kredit retur dan sisa/status tagihan

**Files:**
- Modify: `app/Models/Apotek/Penerimaan.php`, `app/Models/Apotek/ReturSupplier.php`
- Test: `tests/Feature/PembayaranSupplierServiceTest.php`

**Interfaces:**
- Consumes: `Penerimaan.sisaBayar(): string`, `statusBayar(): string` (sudah ada); `ReturSupplier.returSupplierDetail`, `StokBatch.penerimaanDetail`; snapshot `PenerimaanDetail.diskon_rupiah`, `Penerimaan.diskon_faktur_rupiah`, `ppn_persen`.
- Produces: `Penerimaan::kreditRetur(): string` — Σ kredit semua retur berstatus `diterima_supplier` milik faktur ini, dengan akumulasi `portion_net` per id detail penerimaan dibatasi `line_net` baris itu. `Penerimaan::kreditBaris(ReturSupplierDetail $detail): string` — kredit satu baris tanpa cap agregat (untuk tampilan per retur). `ReturSupplier::totalKredit(): string` — `0.00` bila status bukan `diterima_supplier`, selain itu Σ `penerimaan->kreditBaris()` untuk detailnya.
- Produces: `sisaBayar()` menjadi `total − Σ pembayaran aktif − kreditRetur()`; `statusBayar()` menjadi `lunas` bila sisa ≤ 0 dan total > 0, `sebagian` bila ada pembayaran aktif atau `kreditRetur() > 0`, selain itu `belum_bayar`.
- Produces: rumus per baris persis spec — `line_net = bulat(jumlah×harga_beli) − diskon_rupiah`; `portion_net = bulat(line_net × jumlah_retur/jumlah_baris)` (fallback batch tanpa detail: `bulat(jumlah_retur × harga_beli batch)` sebagai portion_dpp langsung); `portion_dpp = bulat(portion_net × (total_net − diskon_faktur) / total_net)` (total_net = Σ line_net semua detail faktur; bila 0 pakai portion_net); kredit = portion_dpp + PPN-nya (`ppn_persen` kosong = 0). Helper privat pembulatan half-up di model mengikuti pola `bcadd($x, '0.005', 2)` yang sudah ada di service.

- [ ] **Step 1: Tulis test gagal** di `PembayaranSupplierServiceTest` memakai helper faktur yang ada, ditambah faktur berdiskon sesuai Review Focus 1 (A: 100×1000 diskon item 10%; B: 10×50000 diskon item Rp25000; diskon faktur 5%; PPN 11; total Rp595.792,50): retur A sebanyak 10 diterima → `kreditRetur() = 9490.50`, sisa berkurang sebesar itu; retur yang sama saat dikirim belum mengurangi; retur dibatalkan dari dikirim tidak mengurangi; retur semua A+B diterima tanpa pembayaran → sisa `0.00`, status `lunas`; bayar penuh lalu retur semua diterima → sisa negatif dan `bayar()` baru ditolak.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/PembayaranSupplierServiceTest.php` — FAIL (method belum ada).
- [ ] **Step 3: Implementasi** helper di kedua model sesuai Interfaces; ubah `sisaBayar()`/`statusBayar()`; jangan ubah service mana pun.
- [ ] **Step 4: Jalankan** file test ini + `tests/Feature/PenerimaanServiceTest.php` + `tests/Feature/ReturSupplierServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: kredit retur supplier mengurangi sisa tagihan`.

### Task 2: Tampilan kredit di rincian faktur dan retur

**Files:**
- Modify: `resources/views/apotek/penerimaan/show.blade.php`, `resources/views/apotek/retur-supplier/show.blade.php`, `docs/business-rules.md` (§8.3 paragraf tagihan supplier + §8.4), `docs/decisions.md` (catatan revisi pada D59)
- Test: `tests/Feature/PenerimaanUiTest.php`, `tests/Feature/ReturSupplierUiTest.php`

**Interfaces:**
- Consumes: `Penerimaan::kreditRetur(): string`, `ReturSupplier::totalKredit(): string` dari Task 1; variabel `$sisaBayar` yang sudah dihitung di view faktur.
- Produces: kartu Tagihan Supplier menambah kolom/baris "Kredit Retur Supplier" sebesar `kreditRetur()`; nilai Terbayar dihitung dari Σ pembayaran aktif (bukan lagi `total − sisaBayar`, yang kini ikut memuat kredit). Halaman rincian retur menampilkan total kredit retur itu bila statusnya `diterima_supplier`.

- [ ] **Step 1: Tulis test gagal** — buat faktur + retur diterima lewat service di test UI, buka rincian faktur: tampil "Kredit Retur Supplier" dan angka kreditnya; buka rincian retur: tampil angka kredit yang sama.
- [ ] **Step 2: Jalankan** kedua file test UI dengan filter test baru — FAIL (label belum ada).
- [ ] **Step 3: Implementasi** Blade sesuai Interfaces; tampilkan semua nominal dengan format 2 desimal yang sama seperti kartu tagihan. Perbarui `docs/business-rules.md` (paragraf tagihan supplier §8.3 dan catatan §8.4: retur diterima mengurangi sisa) dan tambahkan catatan revisi pada D59 di `docs/decisions.md`.
- [ ] **Step 4: Jalankan** `tests/Feature/PenerimaanUiTest.php tests/Feature/ReturSupplierUiTest.php tests/Feature/PembayaranSupplierServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: tampilkan kredit retur supplier di rincian tagihan`.
