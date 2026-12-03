# Pembatalan Tagihan & Laporan Fase 6 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Menutup tagihan yang tidak akan tertagih dan menyediakan empat laporan Fase 6: rekap shift, penjualan apotek, pendapatan lab, dan setoran dokter per shift.

**Architecture:** `TagihanService::batalkan()` menangani write-off dan dijaga di service, bukan di controller. `LaporanService` menyimpan empat query agregat; controller laporan hanya memvalidasi filter dan mengirim hasil ke Blade. Menu `laporan.*` didaftarkan di `config/menu.php` dan izinnya mengikuti sistem hak akses yang sudah ada.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Blade + Bootstrap 5/AdminLTE 4, Pest, bcmath.

**Spec:** `docs/superpowers/specs/2026-12-01-laporan-pembatalan-design.md`; `docs/prompts.md` 6.6; `docs/business-rules.md` §8.4, §9; `docs/decisions.md` D43, D44, D49.

## Global Constraints

- Tidak ada migration, package, atau kolom baru.
- Uang memakai bcmath di service; Blade hanya menampilkan `number_format`.
- Query laporan diagregasi di database. Loop PHP hanya untuk daftar shift dan pemecahan proporsional per tagihan.
- Filter tanggal `dari`/`sampai`; default awal bulan sampai hari ini.
- Pesan dan UI berbahasa Indonesia.
- Setiap controller memakai `HasMiddleware` + middleware `izin`.
- Aksi pembatalan dicatat di `sys_log_aktivitas`.
- UI mengikuti AdminLTE yang ada. Design Read: laporan internal klinik untuk pemilik/apoteker, gaya AdminLTE, dial ENERGY 1 / RHYTHM 1 / MOTION 1.
- Tidak ada indeks baru. `docs/database.md` belum mencantumkan indeks kolom tanggal laporan; join memakai FK berindeks. Tambah indeks hanya bila EXPLAIN pada data nyata menunjukkan scan mahal.

## Review Focus

1. Tagihan batal tidak bisa dibayar, tidak bisa disusun ulang, tidak muncul lagi di daftar kasir, dan tidak menjadi syarat lunas yang menahan kunjungan pada alur farmasi atau lab mandiri.
2. Pembatalan ditolak bila sudah lunas atau sudah ada pembayaran sekecil apa pun; tidak ada uang yang hilang diam-diam.
3. Total rekap shift memakai uang bersih (`jumlah_bayar - kembalian`), bukan uang yang diserahkan pasien.
4. Retur mengurangi penjualan dan HPP pada periode retur; tagihan batal keluar dari penjualan dan muncul sebagai baris tersendiri, tidak dihitung dua kali.
5. Racikan (satu baris tagihan, banyak obat) tetap terpecah ke golongan obat yang benar karena laporan membaca baris pengeluaran stok, bukan baris tagihan.

---

### Task 1: Pembatalan tagihan di TagihanService

**Files:**
- Modify: `app/Services/Billing/TagihanService.php`
- Modify: `app/Services/Apotek/ReturPasienService.php`
- Test: `tests/Feature/TagihanServiceTest.php`, `tests/Feature/ReturPasienServiceTest.php`

**Interfaces:**
- Produces: `batalkan(Tagihan $tagihan, User $oleh, string $alasan): Tagihan`

- [ ] **Step 1: Tulis tes**

Tes di `TagihanServiceTest`:
- `batalkan menandai tagihan batal dan mencatat log`
- `batalkan menolak tagihan lunas`
- `batalkan menolak tagihan berpembayaran`
- `batalkan menolak alasan kosong`
- `tagihan batal tidak dapat disusun ulang`
- `batalkan penjualan umum menandai penjualan batal`

Tes di `ReturPasienServiceTest`:
- `setujui menolak tagihan yang dibatalkan`

```php
test('batalkan menandai tagihan batal dan mencatat log', function () {
    [$kunjungan] = buatKunjunganTagihan(50000);
    $tagihan = app(TagihanService::class)->susunFarmasi($kunjungan);
    $admin = User::factory()->create();
    $total = (string) $tagihan->total;

    $hasil = app(TagihanService::class)->batalkan($tagihan, $admin, 'Pasien tidak kembali');

    expect($hasil->status)->toBe('batal')
        ->and((string) $hasil->total)->toBe($total)
        ->and($hasil->tagihanDetail()->count())->toBeGreaterThan(0);

    $this->assertDatabaseHas('sys_log_aktivitas', [
        'pengguna_id' => $admin->id,
        'aksi' => 'batalkan_tagihan',
        'nama_tabel' => 'bil_tagihan',
        'data_id' => $tagihan->id,
    ]);
});
```

Untuk tes penolakan: set `status` menjadi `lunas` lalu harap `DataTerkunciException`; buat satu baris `Pembayaran` (metode + kasir) lalu harap `InvalidArgumentException`; kirim alasan kosong lalu harap `InvalidArgumentException`; setelah batal, `susunFarmasi($kunjungan)` harus melempar `DataTerkunciException`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/TagihanServiceTest.php --compact`
Expected: FAIL karena `batalkan` belum ada.

- [ ] **Step 3: Implementasi**

Tambahkan impor `App\Models\User`, `App\Models\Sys\LogAktivitas`, dan `DB` (sudah ada). Method:

```php
public function batalkan(Tagihan $tagihan, User $oleh, string $alasan): Tagihan
```

Urutan di dalam `DB::transaction` setelah `lockForUpdate`:
1. `lunas` → `DataTerkunciException('Tagihan sudah lunas dan tidak dapat dibatalkan.')`
2. `batal` → `InvalidArgumentException('Tagihan sudah dibatalkan.')`
3. `pembayaran()->exists()` → `InvalidArgumentException('Tagihan yang sudah memiliki pembayaran tidak dapat dibatalkan.')`
4. `trim($alasan) === ''` → `InvalidArgumentException('Alasan pembatalan wajib diisi.')`
5. `update(['status' => 'batal'])`, lalu `LogAktivitas::catat($oleh, 'batalkan_tagihan', 'bil_tagihan', $tagihan->id, ['alasan' => $alasan, 'total' => (string) $tagihan->total])`.
6. Bila `penjualan_umum_id !== null`, `PenjualanUmum::whereKey($tagihan->penjualan_umum_id)->update(['status' => 'batal'])` agar penjualan tidak tersisa sebagai `menunggu_bayar`.

Tambahan guard: `pastikanBelumLunas` melempar `DataTerkunciException('Tagihan yang sudah dibatalkan tidak dapat disusun ulang.')` bila status `batal` (taruh sebelum cek lama agar pesan lunas tidak berubah). `hapusTagihanLab` langsung `return` bila tagihan `batal`. `bersihkanDetailLab` menambahkan `batal` ke early return bersama `lunas`. Di `ReturPasienService::pastikanTagihanBelumLunas`, tambahkan `$tagihan->status === 'batal'` dengan pesan `'Tagihan sumber sudah dibatalkan. Retur pasien tidak diizinkan.'`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/TagihanServiceTest.php tests/Feature/ReturPasienServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/TagihanService.php app/Services/Apotek/ReturPasienService.php tests/Feature/TagihanServiceTest.php tests/Feature/ReturPasienServiceTest.php
git commit -m "feat: batalkan tagihan belum bayar"
```

---

### Task 2: Tagihan batal tidak menahan kunjungan

**Files:**
- Modify: `app/Services/Registrasi/StatusKunjunganService.php`
- Test: `tests/Feature/StatusKunjunganServiceTest.php`

- [ ] **Step 1: Tulis tes**

- `tagihan farmasi batal tidak menahan kunjungan`: kunjungan `poli` status `farmasi`, tagihan farmasi `batal`, `sinkron()` → status `selesai`.
- `tagihan lab batal tidak menahan kunjungan`: kunjungan `lab_mandiri` status `lab`, tagihan lab `batal`, `sinkron()` → status `selesai`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/StatusKunjunganServiceTest.php --compact`
Expected: FAIL, status tetap `farmasi`/`lab`.

- [ ] **Step 3: Implementasi**

Di `targetSinkron`:
- Cek lab: hanya menahan bila `$lab !== null && $lab->status !== 'batal' && ! $this->tagihan->lunas($lab)`.
- Cabang `poli`: setelah `$farmasi === null` return `null`, kembalikan `'selesai'` bila `$farmasi->status === 'batal'` atau `lunas()`, selain itu `'farmasi'`.
- Cabang `apotek_umum`: sama seperti cabang `poli`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/StatusKunjunganServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Registrasi/StatusKunjunganService.php tests/Feature/StatusKunjunganServiceTest.php
git commit -m "fix: tagihan batal tidak menahan status kunjungan"
```

---

### Task 3: UI pembatalan di kasir Apotek dan Lab

**Files:**
- Create: `app/Http/Requests/Billing/BatalkanTagihanRequest.php`
- Create: `resources/views/kasir/batalkan.blade.php`
- Modify: `app/Http/Controllers/Apotek/KasirController.php`
- Modify: `app/Http/Controllers/Master/LabKasirController.php`
- Modify: `routes/apotek.php`, `routes/registrasi.php`
- Modify: `resources/views/kasir/index.blade.php`
- Test: `tests/Feature/KasirApotekUiTest.php`, `tests/Feature/KasirLabUiTest.php`

**Interfaces:**
- `KasirController::formBatalkan(Tagihan $tagihan): View`
- `KasirController::batalkan(BatalkanTagihanRequest $request, Tagihan $tagihan, StatusKunjunganService $status): RedirectResponse`
- Method yang sama di `LabKasirController`.
- Route: `apotek-kasir.batalkan.form`, `apotek-kasir.batalkan`, `lab-kasir.batalkan.form`, `lab-kasir.batalkan`.

- [ ] **Step 1: Tulis tes**

- `kasir apotek dapat membatalkan tagihan belum bayar`: POST, redirect ke indeks, `status` tagihan `batal`, status kunjungan `selesai`.
- `pembatalan tanpa izin hapus ditolak`: `penggunaHanyaLihat('apotek.kasir')` → 403.
- `pembatalan tagihan lunas ditolak`: 403, status tetap `lunas`.
- `pembatalan dengan pembayaran sebagian ditolak`: redirect dengan error `batalkan`, status tetap `belum_bayar`.
- `tagihan batal hilang dari daftar kasir dan tidak dapat dibayar`: setelah batal, nomor tagihan tidak muncul di `GET kasir` dan `POST bayar` menghasilkan 403.
- `kasir lab dapat membatalkan tagihan lab`.

```php
test('kasir apotek dapat membatalkan tagihan belum bayar', function () {
    [$tagihan, $kunjungan] = buatTagihanKasirApotek();
    $admin = penggunaDenganIzin(['dasbor', 'apotek.kasir']);

    $this->actingAs($admin)
        ->post(route('apotek-kasir.batalkan', $tagihan), ['alasan' => 'Pasien tidak kembali'])
        ->assertRedirect(route('apotek-kasir.index'));

    expect($tagihan->fresh()->status)->toBe('batal')
        ->and($kunjungan->fresh()->status)->toBe('selesai');
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/KasirApotekUiTest.php tests/Feature/KasirLabUiTest.php --compact`
Expected: FAIL karena route belum ada.

- [ ] **Step 3: Implementasi**

- `BatalkanTagihanRequest`: `alasan` wajib, string, maks 255.
- Middleware `hapus` untuk `formBatalkan` dan `batalkan` di kedua controller.
- Tambahkan `TagihanService` ke konstruktor `KasirController` dan `LabKasirController`.
- Kedua controller memanggil `pastikanTagihan($tagihan)` yang sudah ada, lalu `$this->tagihan->batalkan(...)`; tangkap `DataTerkunciException|InvalidArgumentException` → `back()->withErrors(['batalkan' => $e->getMessage()])`.
- Setelah batal, bila `kunjungan_id !== null`, panggil `StatusKunjunganService::sinkron($tagihan->kunjungan, $request->user())`.
- Route GET menampilkan form; POST memproses. Nama route mengikuti prefix masing-masing kasir.
- View `kasir/batalkan.blade.php` memakai variabel `tagihan`, `pasien`, `prefix`, `kodeMenu`, `judul`: ringkasan nomor/total, textarea alasan wajib, tombol "Batalkan Tagihan" dan "Kembali".
- Tombol "Batalkan" di `kasir/index.blade.php` di bawah `@izin($kodeMenu, 'hapus')`, di samping tombol Bayar.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/KasirApotekUiTest.php tests/Feature/KasirLabUiTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/Billing/BatalkanTagihanRequest.php resources/views/kasir app/Http/Controllers/Apotek/KasirController.php app/Http/Controllers/Master/LabKasirController.php routes/apotek.php routes/registrasi.php tests/Feature/KasirApotekUiTest.php tests/Feature/KasirLabUiTest.php
git commit -m "feat: pembatalan tagihan di kasir apotek dan lab"
```

---

### Task 4: Setoran dokter proporsional

**Files:**
- Modify: `app/Services/Billing/SetoranDokterService.php`
- Test: `tests/Feature/SetoranDokterServiceTest.php`

- [ ] **Step 1: Tulis tes**

`rekap memecah tunai dan transfer proporsional`: tagihan total 100000, konsultasi 30000, dua pembayaran pada shift yang sama: 60000 tunai dan 40000 transfer. Hasil: `jumlah 30000.00`, `tunai 18000.00`, `transfer 12000.00`.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/SetoranDokterServiceTest.php --compact`
Expected: FAIL, hasil lama menaruh seluruh 30000 di transfer.

- [ ] **Step 3: Implementasi**

Di `rekap`, ganti blok shortcut "metode pembayaran terakhir" dengan:
- Jangan mengubah `pembayaranPelunasan` atau syarat "pelunasan harus di shift ini"; yang berubah hanya cara memecah metode.
- Ambil pembayaran tagihan yang `shift_id`-nya sama dengan shift rekap.
- `tunai` = Σ (`jumlah_bayar - kembalian`) yang metode bukan transfer; `transfer` = sisanya.
- `$total = tunai + transfer`. Bila `total` nol, pakai metode pembayaran pelunasan seperti sebelumnya.
- `$bagianTunai = bcadd(bcdiv(bcmul($jumlah, $tunai, 6), $total, 6), '0.005', 2)` lalu `bcadd(..., '0', 2)`; `$bagianTransfer = bcsub($jumlah, $bagianTunai, 2)`.
- Hapus komentar `shortcut:` yang lama.

Tes lama `rekap memakai pembayaran yang melunasi` harus tetap hijau: shift B hanya punya pembayaran transfer 60000, sehingga seluruh 50000 menjadi transfer.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/SetoranDokterServiceTest.php --compact`
Expected: PASS, termasuk tes lama.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/SetoranDokterService.php tests/Feature/SetoranDokterServiceTest.php
git commit -m "feat: setoran dokter dipecah tunai dan transfer proporsional"
```

---

### Task 5: Laporan rekap shift

**Files:**
- Create: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- `rekapShift(CarbonInterface $dari, CarbonInterface $sampai, ?int $shiftId = null): Collection`
- Konstruktor `LaporanService` menyuntikkan `SetoranDokterService` (dipakai Task 7).

- [ ] **Step 1: Tulis tes**

`rekap shift menjumlahkan pembayaran bersih per metode`: satu shift, pembayaran 60000 tunai dengan kembalian 5000 dan 40000 transfer; hasil tunai `55000.00`, transfer `40000.00`. Pembayaran di luar rentang tanggal tidak ikut.

Definisikan helper lokal di `LaporanServiceTest.php` (`buatShiftLaporan`, `buatTagihanLaporan`, `buatPembayaranLaporan`), meniru pola `SetoranDokterServiceTest.php`. Jangan bergantung pada fungsi dari file tes lain.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --compact`
Expected: FAIL karena `LaporanService` belum ada.

- [ ] **Step 3: Implementasi**

Query `bil_pembayaran as p` join `bil_shift as s`, left join `sys_pengguna as u on u.id = p.kasir_id`, left join `mtr_metode_bayar as m`; filter `p.dibayar_pada` antara awal `dari` dan akhir `sampai`; opsional `p.shift_id`; select `p.shift_id`, `COALESCE(u.nama, '-') as kasir`, `COALESCE(m.nama, '-') as metode`, `s.dibuka_pada`, `s.ditutup_pada`, dan `SUM(p.jumlah_bayar - p.kembalian) as jumlah`; group by kolom non-agregat; urut `s.dibuka_pada` lalu metode. Shift tanpa pembayaran memang tidak muncul.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/LaporanService.php tests/Feature/LaporanServiceTest.php
git commit -m "feat: laporan rekap shift"
```

---

### Task 6: Laporan penjualan apotek

**Files:**
- Modify: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- `penjualanApotek(CarbonInterface $dari, CarbonInterface $sampai): array`
- Bentuk hasil: `['sumber' => Collection keyed poli/umum/retur/jasa, 'golongan' => Collection, 'neto' => array{pendapatan,hpp,laba}, 'dibatalkan' => string, 'belum_dibayar' => string]`. Tiap baris `sumber`/`golongan`: `pendapatan`, `hpp`, `laba`.

- [ ] **Step 1: Tulis tes**

Siapkan batch: HNA `10000`, PPN `10`, margin obat `20` → harga jual `13200`, HPP `11000` per unit. Golongan obat `keras`.

- `penjualan apotek memisahkan poli dan umum serta menghitung hpp`: resep 2 unit, penjualan umum 1 unit. `poli.pendapatan 26400.00`, `umum.pendapatan 13200.00`, `neto.hpp 33000.00`, `neto.laba 6600.00`.
- `penjualan apotek mengurangi retur disetujui`: tambah retur 1 unit `nilai_kembali 13200` yang disetujui. `poli.pendapatan 26400.00`, `umum.pendapatan 13200.00`, `retur.pendapatan -13200.00`, `neto.pendapatan 26400.00`, `neto.hpp 22000.00`, `neto.laba 4400.00`.
- `penjualan apotek mengeluarkan tagihan batal`: set tagihan resep `batal`. `poli.pendapatan 0.00`, `dibatalkan` = total tagihan.
- `penjualan apotek memecah racikan ke golongan bahan`: satu item racikan dengan dua bahan bergolongan `keras` dan `bebas`. Keduanya muncul sebagai baris golongan sendiri dengan pendapatan dan HPP masing-masing.
- `penjualan apotek menghitung jasa racik dan embalase tanpa hpp`: detail tagihan `jasa_racik` 5000 dan `embalase` 2000. `jasa.pendapatan 7000.00`, `jasa.hpp 0.00`, `neto.laba` ikut naik 7000.
- `penjualan apotek menghitung sisa tagihan belum dibayar`: tagihan 13200 dengan pembayaran 5000. `belum_dibayar 8200.00`.

Fixture minimal yang harus dibuat: obat + penerimaan + penerimaan detail + batch; kunjungan poli + pemeriksaan + resep `diserahkan_pada` hari ini + resep item + `PengeluaranResep` (`harga_jual_satuan`) + tagihan farmasi; penjualan umum + detail + tagihan; retur pasien (`disetujui_oleh`, `tanggal`) + detail.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --filter="penjualan apotek" --compact`
Expected: FAIL karena `penjualanApotek` belum ada.

- [ ] **Step 3: Implementasi**

Satu union empat cabang, lalu agregasi di atas subquery:
1. Resep: `apt_pengeluaran_resep` join `erm_resep_item`, `erm_resep`, `erm_pemeriksaan`, `reg_kunjungan`, `apt_stok_batch`, `mtr_obat`, left join `apt_penerimaan_detail`/`apt_penerimaan`. Filter `DATE(erm_resep.diserahkan_pada)`. `sumber = 'poli'`, `golongan = mtr_obat.golongan`, pendapatan `jumlah * harga_jual_satuan`, HPP `jumlah * harga_beli * (1 + COALESCE(ppn_persen,0)/100)`. Kecualikan bila tagihan farmasi kunjungan berstatus `batal` (`whereNotExists`).
2. Penjualan umum: `apt_penjualan_umum_detail` join `apt_penjualan_umum` dan tabel batch/obat/penerimaan. Filter `DATE(apt_penjualan_umum.tanggal)`. `sumber = 'umum'`, pendapatan `subtotal`. Kecualikan bila tagihan penjualan `batal`.
3. Retur: `apt_retur_pasien_detail` join `apt_retur_pasien` dan batch/obat/penerimaan. Hanya `disetujui_oleh` tidak null; filter `DATE(apt_retur_pasien.tanggal)`. `sumber = 'retur'`, pendapatan `-nilai_kembali`, HPP `-jumlah * harga`. Kecualikan bila tagihan sumber `batal`.
4. Jasa: `bil_tagihan_detail` join `bil_tagihan`, `erm_resep_item` (pada `referensi_tipe = 'erm_resep_item'`, `referensi_id`), dan `erm_resep`. `komponen in ('jasa_racik','embalase')`, tagihan tidak `batal`, filter `DATE(erm_resep.diserahkan_pada)`. `sumber = 'jasa'`, `golongan = 'jasa'`, pendapatan `subtotal`, HPP `0`.

Agregasi: `DB::query()->fromSub($union, 'baris')`; satu query group by `sumber`, satu query group by `golongan` (kecuali `jasa`). Hitung `laba = pendapatan - hpp`. `neto` = jumlah keempat sumber memakai bcmath. Pastikan keempat kunci `sumber` (`poli`, `umum`, `retur`, `jasa`) selalu ada; isi `0.00` bila tidak ada baris, supaya view dan tes tidak perlu menebak. `dibatalkan` = `SUM(total)` tagihan `jenis='farmasi'` berstatus `batal` dengan `updated_at` dalam rentang (beri komentar `// shortcut: tanggal batal memakai updated_at, tambah kolom bila butuh tanggal pasti`). `belum_dibayar` = `SUM(t.total - COALESCE(p.dibayar, 0))` dari `bil_tagihan t` left join subquery `SUM(jumlah_bayar) per tagihan_id`, dengan `jenis='farmasi'`, `status='belum_bayar'`, dan `created_at` dalam rentang; ini sisa tagihan setelah pembayaran sebagian, termasuk komponen konsultasi.

Join mentah sengaja tidak memfilter `deleted_at`: baris historis dari obat/lab yang sudah dinonaktifkan tetap dihitung. Beri satu komentar singkat di method.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --filter="penjualan apotek" --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/LaporanService.php tests/Feature/LaporanServiceTest.php
git commit -m "feat: laporan penjualan apotek dan laba kotor"
```

---

### Task 7: Laporan lab dan setoran dokter

**Files:**
- Modify: `app/Services/Billing/LaporanService.php`
- Test: `tests/Feature/LaporanServiceTest.php`

**Interfaces:**
- `pendapatanLab(CarbonInterface $dari, CarbonInterface $sampai): Collection` (keyed `lab`/`radiologi`)
- `setoranDokter(CarbonInterface $dari, CarbonInterface $sampai, ?int $shiftId = null): Collection`

- [ ] **Step 1: Tulis tes**

- `laporan lab memisahkan kategori lab dan radiologi`: dua pemeriksaan, tarif 50000 (`lab`) dan 100000 (`radiologi`), satu tagihan lab. Hasil `lab.jumlah 50000.00`, `radiologi.jumlah 100000.00`. Tagihan lab `batal` tidak ikut.
- `laporan setoran dokter mengelompokkan per shift`: dua shift dengan satu tagihan lunas masing-masing; hasil dua baris dengan `shift_id`, nama kasir, dan dokter yang benar.

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --filter="laporan lab|laporan setoran" --compact`
Expected: FAIL.

- [ ] **Step 3: Implementasi**

- `pendapatanLab`: `bil_tagihan_detail` join `bil_tagihan`, `lab_permintaan_detail`, `mtr_pemeriksaan_lab`; `t.jenis = 'lab'`, `t.status != 'batal'`, `d.komponen = 'lab'`, `DATE(t.created_at)` dalam rentang; group by `kategori`; `SUM(d.subtotal)` dan `COUNT(*)`.
- `setoranDokter`: ambil `Shift` yang punya `pembayaran` dengan `dibayar_pada` dalam rentang (`whereHas`), opsional `id`, `with('pengguna')`, urut `dibuka_pada`. Shift tanpa pembayaran tidak muncul. Untuk tiap shift panggil `SetoranDokterService::rekap($shift)`, tempel `shift_id`, `kasir`, `dibuka`. Kembalikan collection datar.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/LaporanServiceTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/Billing/LaporanService.php tests/Feature/LaporanServiceTest.php
git commit -m "feat: laporan lab dan setoran dokter per shift"
```

---

### Task 8: Menu, route, controller, dan halaman laporan

**Files:**
- Modify: `config/menu.php`
- Create: `routes/laporan.php`
- Modify: `routes/web.php`
- Create: `app/Http/Requests/Laporan/FilterLaporanRequest.php`
- Create: `app/Http/Controllers/Laporan/LaporanController.php`
- Create: `resources/views/laporan/_filter.blade.php`
- Create: `resources/views/laporan/shift.blade.php`
- Create: `resources/views/laporan/apotek.blade.php`
- Create: `resources/views/laporan/lab.blade.php`
- Create: `resources/views/laporan/setoran-dokter.blade.php`
- Test: `tests/Feature/LaporanUiTest.php`

**Interfaces:**
- Route: `laporan-shift.index`, `laporan-apotek.index`, `laporan-lab.index`, `laporan-setoran-dokter.index`
- Menu: `laporan.shift`, `laporan.apotek`, `laporan.lab`, `laporan.setoran_dokter`
- `FilterLaporanRequest`: `dari` nullable date, `sampai` nullable date `after_or_equal:dari`, `shift_id` nullable exists `bil_shift,id`.

- [ ] **Step 1: Tulis tes**

- `admin dapat membuka empat halaman laporan`: keempat route → 200.
- `pengguna tanpa izin laporan ditolak`: `penggunaHanyaLihat('dasbor')` → 403.
- `izin laporan dapat diberikan lewat hak akses`: `penggunaDenganIzin(['laporan.shift'])` → 200.
- `filter tanggal menyaring data`: pembayaran bulan lalu tidak muncul di halaman shift dengan rentang hari ini.
- `menu laporan terdaftar di config`: empat kode ada di `config('menu')`.

Panggil `$this->withoutVite()` di `beforeEach`, seperti tes UI lain.

```php
test('admin dapat membuka empat halaman laporan', function () {
    $admin = penggunaDenganIzin([
        'dasbor', 'laporan.shift', 'laporan.apotek', 'laporan.lab', 'laporan.setoran_dokter',
    ]);

    foreach (['laporan-shift.index', 'laporan-apotek.index', 'laporan-lab.index', 'laporan-setoran-dokter.index'] as $rute) {
        $this->actingAs($admin)->get(route($rute))->assertOk();
    }
});
```

- [ ] **Step 2: Jalankan tes, pastikan gagal**

Run: `php vendor/bin/pest tests/Feature/LaporanUiTest.php --compact`
Expected: FAIL karena route belum ada.

- [ ] **Step 3: Implementasi**

- `config/menu.php`: grup `laporan` (ikon `bi-clipboard-data`) setelah grup `apotek`, berisi empat anak dengan kode dan rute di atas.
- `routes/laporan.php`: prefix `laporan`, nama `laporan-*`, middleware `auth`; daftarkan di `routes/web.php`.
- Controller `Laporan\LaporanController` memakai `HasMiddleware` dengan `izin:<kode>,lihat` per method dan `LaporanService` disuntikkan di konstruktor. Helper privat `rentang(FilterLaporanRequest $request): array` mengembalikan `[$request->date('dari') ?? today()->startOfMonth(), $request->date('sampai') ?? today()]`. Untuk halaman shift dan setoran, kirim `$shiftList` berisi 50 shift terakhir ke view.
- `_filter.blade.php`: input tanggal `dari`/`sampai` dan tombol "Tampilkan"; terima `$shiftList` opsional untuk halaman shift/setoran.
- Halaman: kartu AdminLTE, tabel responsif, `number_format(..., 0, ',', '.')`, empty state "Belum ada data pada rentang ini." Halaman apotek menampilkan ringkasan sumber (poli, umum, jasa, retur), tabel per golongan, baris informasi `dibatalkan`, dan `belum_dibayar` dengan label "Tagihan farmasi belum dibayar (termasuk konsultasi)".
- Jalankan `php artisan menu:sinkron --no-interaction`.

- [ ] **Step 4: Jalankan tes**

Run: `php vendor/bin/pest tests/Feature/LaporanUiTest.php --compact`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add config/menu.php routes/laporan.php routes/web.php app/Http/Requests/Laporan app/Http/Controllers/Laporan resources/views/laporan tests/Feature/LaporanUiTest.php
git commit -m "feat: halaman laporan shift, apotek, lab, dan setoran dokter"
```

---

### Task 9: Dokumen, pint, dan verifikasi penuh

**Files:**
- Modify: `docs/decisions.md`, `docs/business-rules.md`, `docs/permissions.md`, `docs/roadmap.md`

- [ ] **Step 1: Catat keputusan**

- `docs/decisions.md` D50: pembatalan tagihan write-off, final, alasan wajib, tanpa pengembalian stok, memakai izin `hapus`, default admin, tanggal memakai `updated_at`.
- `docs/business-rules.md` §9.6 "Pembatalan tagihan": syarat, efek ke stok/kunjungan, larangan bayar ulang, dan perlakuan di laporan.
- `docs/permissions.md`: tambah empat kode `laporan.*` dan catatan aksi `hapus` pada kasir.
- `docs/roadmap.md`: status 6.6 dan pembatalan tagihan.

- [ ] **Step 2: Format dan tes**

Run: `vendor/bin/pint --dirty --format agent`
Expected: PASS.

Run: `php vendor/bin/pest tests/Feature/TagihanServiceTest.php tests/Feature/StatusKunjunganServiceTest.php tests/Feature/SetoranDokterServiceTest.php tests/Feature/KasirApotekUiTest.php tests/Feature/KasirLabUiTest.php tests/Feature/LaporanServiceTest.php tests/Feature/LaporanUiTest.php --compact`
Expected: PASS.

Run: `php vendor/bin/pest --compact`
Expected: seluruh suite PASS.

Run: `php vendor/bin/pest --group=concurrency --compact`
Expected: PASS.

- [ ] **Step 3: Commit**

```bash
git add docs
git commit -m "docs: pembatalan tagihan dan laporan fase 6"
```

---

## Catatan eksekusi

- Kerjakan berurutan; Task 4 mengubah perilaku yang dipakai Task 7.
- Jangan menjalankan `php artisan test`; di lingkungan ini menggantung. Pakai `php vendor/bin/pest`.
- Setelah Task 8, jalankan `php artisan menu:sinkron` agar menu muncul di sidebar.
- Bila tes laporan gagal karena pembulatan, periksa `ROUND(..., 2)` di agregat, bukan membulatkan per baris.
