# Kasir Apotek & Lab (6.4 lalu 6.3) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menyediakan `ShiftService` dan `SetoranDokterService`, lalu UI kasir Apotek dan Lab yang memakai `TagihanService`, `PembayaranService`, `ShiftService`, dan `SetoranDokterService`.

**Architecture:** Service billing menyimpan seluruh aturan shift, setoran, dan pembayaran. Dua controller tipis (`Apotek\KasirController`, `Master\LabKasirController`) memakai view bersama `resources/views/kasir`. Menu `apotek.kasir` dan `lab.kasir` yang sudah ada di `config/menu.php` baru muncul setelah route dibuat.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, Pest, bcmath.

**Spec:** `docs/prompts.md` 6.3 dan 6.4; `docs/business-rules.md` §9.3–9.5; `docs/decisions.md` D38, D39, D43; `docs/database.md` (`bil_shift`, `bil_setoran_dokter`, `bil_pembayaran`).

## Global Constraints

- Tidak ada migration baru. Tabel `bil_shift`, `bil_setoran_dokter`, `bil_pembayaran` sudah ada.
- Tidak ada package baru. Cetak kwitansi memakai browser print, tanpa PDF.
- Uang memakai bcmath. Perhitungan di service, bukan di Blade.
- Bahasa UI dan pesan validasi Indonesia.
- Setiap controller memakai `HasMiddleware` dengan middleware `izin`.
- Aksi penting dicatat di `sys_log_aktivitas`.
- Shift actions berada di halaman kasir, bukan menu `apotek.shift`/`lab.shift` yang terpisah.
- Menu `apotek.setoran_dokter` tetap tersembunyi. Ringkasan setoran tampil di halaman kasir Apotek.
- `paksaTutup` hanya service dan tes, tanpa UI.
- UI mengikuti AdminLTE yang ada. Design Read: dashboard kasir internal untuk apoteker/petugas lab, gaya AdminLTE, dial ENERGY 1 / RHYTHM 1 / MOTION 1.

## Review Focus

1. Pembayaran tanpa shift harus ditolak dan tidak menyisakan `Pembayaran`.
2. Transfer tanpa bank/pengirim harus ditolak; tunai/QRIS tidak wajib bank.
3. Tagihan farmasi tidak boleh muncul di kasir lab, dan tagihan lab tidak boleh muncul di kasir apotek, termasuk saat membuka kwitansi.
4. Kwitansi harus memuat nomor tagihan, pasien/pembeli, rincian, total, jumlah bayar, kembalian, metode, dan kasir yang benar.
5. Dua shift terbuka untuk akun yang sama harus ditolak; setoran dokter ganda harus ditolak; rekap setoran tidak boleh menghitung satu konsultasi dua kali.

---

### Task 1: ShiftService

**Files:**
- Create: `app/Services/Billing/ShiftService.php`
- Test: `tests/Feature/ShiftServiceTest.php`

**Interfaces:**
- `buka(User $pengguna): Shift`
- `tutup(Shift $shift, User $oleh): Shift`
- `paksaTutup(Shift $shift, User $admin, string $alasan): Shift`

- [ ] **Step 1: Tulis tes**

Tes:
- `buka membuat shift terbuka dan menolak shift kedua`
- `shift pengguna lain tidak memblokir`
- `tutup hanya pemilik atau admin`
- `paksa tutup hanya admin dan wajib alasan`
- `tutup dan paksa tutup mencatat log`

Assert utama: status `terbuka`/`tertutup`, `dibuka_pada`, `ditutup_pada`, `ditutup_oleh`, `alasan_penutupan`, dan baris `sys_log_aktivitas`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/ShiftServiceTest.php --compact`
Expected: FAIL karena `ShiftService` belum ada.

- [ ] **Step 3: Implementasi**

Semua method memakai `DB::transaction`. `buka` mengunci baris `User`, menolak jika ada shift `terbuka` milik akun itu. `tutup` mengunci shift, hanya pemilik atau admin. `paksaTutup` hanya admin dan alasan wajib. Log: `buka_shift`, `tutup_shift`, `paksa_tutup_shift`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/ShiftServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Billing/ShiftService.php tests/Feature/ShiftServiceTest.php`

```bash
git add app/Services/Billing/ShiftService.php tests/Feature/ShiftServiceTest.php
git commit -m "feat: layanan shift kasir"
```

---

### Task 2: SetoranDokterService

**Files:**
- Create: `app/Services/Billing/SetoranDokterService.php`
- Test: `tests/Feature/SetoranDokterServiceTest.php`

**Interfaces:**
- `rekap(Shift $shift): Collection` mengembalikan baris `dokter_id`, `nama`, `jumlah`, `tunai`, `transfer`.
- `catat(Shift $shift, Dokter $dokter, User $oleh, string $metode, ?string $noReferensi = null): SetoranDokter`

- [ ] **Step 1: Tulis tes**

Tes:
- `rekap menjumlahkan konsultasi tagihan farmasi lunas pada shift`
- `rekap memakai pembayaran yang melunasi dan memisahkan tunai transfer`
- `rekap tidak terpengaruh metode bayar pasien` (total konsultasi sama, porsi berbeda)
- `setoran ganda ditolak`
- `transfer wajib referensi`
- `catat setoran menyimpan jumlah dan mencatat log`

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/SetoranDokterServiceTest.php --compact`
Expected: FAIL karena `SetoranDokterService` belum ada.

- [ ] **Step 3: Implementasi**

`rekap` mengambil tagihan `jenis=farmasi`, `status=lunas`, yang punya pembayaran pada shift. Untuk tiap tagihan, cari pembayaran yang melunasi (akumulasi `jumlah_bayar` pertama yang mencapai `total`). Hanya pembayaran pelunasan itu yang menentukan shift dan metode. Jumlahkan detail `konsultasi` per dokter. Porsi tunai/transfer mengikuti metode pembayaran pelunasan. `catat` mengunci shift, menolak duplikat `(shift_id, dokter_id)`, mewajibkan referensi untuk transfer, mengisi `jumlah`/`jumlah_tunai`/`jumlah_transfer` dari rekap, dan mencatat `catat_setoran_dokter`.

Tambahkan komentar `shortcut:` untuk kasus satu tagihan dilunasi beberapa pembayaran dengan metode berbeda: porsi mengikuti pembayaran terakhir yang melunasi, bukan proporsional.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/SetoranDokterServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Services/Billing/SetoranDokterService.php tests/Feature/SetoranDokterServiceTest.php`

```bash
git add app/Services/Billing/SetoranDokterService.php tests/Feature/SetoranDokterServiceTest.php
git commit -m "feat: rekap dan catat setoran dokter"
```

---

### Task 3: Kasir Apotek

**Files:**
- Create: `app/Http/Controllers/Apotek/KasirController.php`
- Create: `app/Http/Requests/Billing/BayarTagihanRequest.php`
- Modify: `routes/apotek.php`
- Create: `resources/views/kasir/index.blade.php`
- Create: `resources/views/kasir/bayar.blade.php`
- Create: `resources/views/kasir/kwitansi.blade.php`
- Create: `tests/Feature/KasirApotekUiTest.php`

**Interfaces:**
- `index`, `formBayar`, `bayar`, `kwitansi`, `bukaShift`, `tutupShift`
- `BayarTagihanRequest`: `metode_bayar_id` wajib exists; `jumlah` wajib numeric min 0,01 decimal 0,2; `nama_bank`, `nama_pengirim`, `no_referensi` nullable string max 100.

- [ ] **Step 1: Tulis tes UI Apotek**

Tes:
- `apoteker dapat membuka kasir apotek dan hanya melihat tagihan farmasi`
- `pembayaran tanpa shift ditolak`
- `transfer tanpa bank atau pengirim ditolak`
- `pembayaran tunai membuat kwitansi dengan data benar`
- `kasir hanya lihat tidak dapat membayar`
- `buka dan tutup shift mengubah status`
- `ringkasan setoran dokter tampil di halaman kasir`
- `kwitansi lab tidak dapat dibuka dari kasir apotek`

Gunakan `penggunaDenganIzin(['dasbor', 'apotek.kasir'])`, `penggunaHanyaLihat('apotek.kasir')`, `buatMenu('apotek.kasir', 'apotek-kasir.index', 'Kasir Apotek')`, dan `withoutVite()`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/KasirApotekUiTest.php --compact`
Expected: FAIL karena route/controller/view belum ada.

- [ ] **Step 3: Implementasi controller dan route**

Route di `routes/apotek.php`:

```php
Route::get('kasir', [KasirController::class, 'index'])->name('apotek-kasir.index');
Route::get('kasir/kwitansi/{pembayaran}', [KasirController::class, 'kwitansi'])->name('apotek-kasir.kwitansi');
Route::get('kasir/{tagihan}/bayar', [KasirController::class, 'formBayar'])->name('apotek-kasir.bayar.form');
Route::post('kasir/{tagihan}/bayar', [KasirController::class, 'bayar'])->name('apotek-kasir.bayar');
Route::post('kasir/buka-shift', [KasirController::class, 'bukaShift'])->name('apotek-kasir.buka-shift');
Route::post('kasir/tutup-shift', [KasirController::class, 'tutupShift'])->name('apotek-kasir.tutup-shift');
```

Middleware:
- `izin:apotek.kasir,lihat` untuk `index`, `formBayar`, `kwitansi`.
- `izin:apotek.kasir,tambah` untuk `bayar`, `bukaShift`.
- `izin:apotek.kasir,ubah` untuk `tutupShift`.

Controller:
- `index`: tagihan `jenis=farmasi`, `status=belum_bayar`, eager load `kunjungan.pasien`, `penjualanUmum.pasien`, `withSum('pembayaran','jumlah_bayar')`, paginate 20. Kirim shift terbuka milik user dan `rekap` setoran jika shift ada.
- `formBayar`: pastikan `jenis=farmasi` dan `belum_bayar`; kirim detail, sisa, metode aktif.
- `bayar`: panggil `PembayaranService::bayar`; tangkap `DataTerkunciException|InvalidArgumentException`; redirect ke kwitansi.
- `kwitansi`: pastikan tagihan milik pembayaran berjenis `farmasi`; muat relasi; tampilkan view cetak.
- `bukaShift`/`tutupShift`: panggil `ShiftService`; tangkap `InvalidArgumentException`; redirect dengan sukses/error.

- [ ] **Step 4: Implementasi view**

`kasir/index.blade.php`:
- Kartu shift: status, waktu buka, tombol Buka/Tutup Shift.
- Kartu ringkasan setoran dokter (hanya Apotek): nama dokter, total, tunai, transfer; empty state.
- Tabel tagihan: nomor, tanggal, pasien/pembeli, total, sisa, tombol Bayar.
- Empty state bila tidak ada tagihan.

`kasir/bayar.blade.php`:
- Identitas tagihan dan pasien/pembeli.
- Tabel detail komponen.
- Ringkasan total, sudah dibayar, sisa.
- Form metode, jumlah, nama bank, nama pengirim, no referensi. Tampilkan error validasi. Tombol Bayar.

`kasir/kwitansi.blade.php`:
- Layout cetak mandiri seperti `resources/views/lab/hasil/cetak.blade.php`.
- Kop klinik, nomor tagihan, tanggal bayar, kasir, pasien/pembeli, rincian, total, jumlah bayar, kembalian, metode, bank/pengirim/referensi.
- Tombol Cetak dengan `window.print()`, disembunyikan saat print.

- [ ] **Step 5: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/KasirApotekUiTest.php tests/Feature/PembayaranServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 6: Format dan commit**

Run: `vendor/bin/pint --format agent app/Http/Controllers/Apotek/KasirController.php app/Http/Requests/Billing/BayarTagihanRequest.php routes/apotek.php tests/Feature/KasirApotekUiTest.php`

```bash
git add app/Http/Controllers/Apotek/KasirController.php app/Http/Requests/Billing/BayarTagihanRequest.php routes/apotek.php resources/views/kasir tests/Feature/KasirApotekUiTest.php
git commit -m "feat: kasir apotek"
```

---

### Task 4: Kasir Lab

**Files:**
- Create: `app/Http/Controllers/Master/LabKasirController.php`
- Modify: `routes/registrasi.php`
- Create: `tests/Feature/KasirLabUiTest.php`

**Interfaces:**
- Method sama dengan `KasirController`, tanpa ringkasan setoran.
- Memakai view `kasir.*` yang sama dengan `$jenis = 'lab'`, `$prefix = 'lab-kasir'`.

- [ ] **Step 1: Tulis tes UI Lab**

Tes:
- `petugas lab dapat membuka kasir lab dan hanya melihat tagihan lab`
- `pembayaran lab tanpa shift ditolak`
- `pembayaran transfer lab menyimpan bank dan pengirim`
- `kwitansi lab memuat data pasien dan total`
- `kasir lab hanya lihat tidak dapat membayar`
- `kwitansi farmasi tidak dapat dibuka dari kasir lab`

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/KasirLabUiTest.php --compact`
Expected: FAIL karena route/controller belum ada.

- [ ] **Step 3: Implementasi route dan controller**

Tambahkan grup di `routes/registrasi.php`:

```php
Route::middleware('auth')->prefix('lab')->group(function () {
    Route::get('kasir', [LabKasirController::class, 'index'])->name('lab-kasir.index');
    Route::get('kasir/kwitansi/{pembayaran}', [LabKasirController::class, 'kwitansi'])->name('lab-kasir.kwitansi');
    Route::get('kasir/{tagihan}/bayar', [LabKasirController::class, 'formBayar'])->name('lab-kasir.bayar.form');
    Route::post('kasir/{tagihan}/bayar', [LabKasirController::class, 'bayar'])->name('lab-kasir.bayar');
    Route::post('kasir/buka-shift', [LabKasirController::class, 'bukaShift'])->name('lab-kasir.buka-shift');
    Route::post('kasir/tutup-shift', [LabKasirController::class, 'tutupShift'])->name('lab-kasir.tutup-shift');
});
```

Middleware `izin:lab.kasir,...`. `index` memakai `jenis=lab` dan tidak mengirim rekap setoran.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/KasirLabUiTest.php tests/Feature/PembayaranServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Format dan commit**

Run: `vendor/bin/pint --format agent app/Http/Controllers/Master/LabKasirController.php routes/registrasi.php tests/Feature/KasirLabUiTest.php`

```bash
git add app/Http/Controllers/Master/LabKasirController.php routes/registrasi.php tests/Feature/KasirLabUiTest.php
git commit -m "feat: kasir lab"
```

---

### Task 5: Verifikasi akhir dan dokumentasi

**Files:**
- Modify: `docs/roadmap.md`

- [ ] **Step 1: Jalankan suite dan format**

Run:
- `php vendor/bin/pest --compact`
- `php vendor/bin/pest --group=concurrency --compact`
- `vendor/bin/pint --dirty --format agent`

Expected: semua lulus.

- [ ] **Step 2: Perbarui roadmap**

Tambahkan status 6.4 dan 6.3: `ShiftService`/`SetoranDokterService` selesai; kasir Apotek dan Lab tersedia; menu `apotek.kasir`/`lab.kasir` muncul; kwitansi cetak; setoran summary; jumlah tes.

- [ ] **Step 3: Delivery Gate antislop**

Tulis laporan PASS/FAIL untuk UI:
- R-02 tidak ada em dash.
- R-03 responsif, tidak overflow.
- R-24 menu tujuan nyata.
- R-25 kontras teks.
- R-26 semua tombol/tautan berfungsi.
- R-27 empty/error/success state ada.
- R-32 keyboard dan focus.
- R-35 build dan klik alur utama.
- R-31 alasan tiap keputusan visual.

- [ ] **Step 4: Commit**

```bash
git add docs/roadmap.md
git commit -m "docs: status kasir apotek dan lab"
```

---

## Asumsi

- Shift actions ada di halaman kasir. Menu `apotek.shift`, `lab.shift`, dan `apotek.setoran_dokter` tetap tersembunyi sampai ada halaman khusus.
- `rekap` menghitung konsultasi pada shift pembayaran yang melunasi tagihan. Ini mencegah satu konsultasi dihitung di dua shift. Porsi tunai/transfer mengikuti metode pembayaran pelunasan.
- `catat` setoran hanya service, belum ada UI. UI hanya menampilkan ringkasan.
- Kwitansi memakai browser print, bukan PDF.
- `paksaTutup` hanya service dan tes, belum ada UI.
- Tidak ada perubahan skema, package, atau menu code.

## Pertanyaan

Apakah rencana ini sesuai? Jawab **lanjut** untuk saya kerjakan Task 1 sampai Task 5.
