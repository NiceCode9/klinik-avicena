# Penerimaan Obat dan Tagihan Supplier Tahap 1 Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Memperbaiki celah audit penerimaan obat dan menambahkan tagihan supplier per faktur (jatuh tempo, diskon, pembayaran sebagian) di branch `fitur/penerimaan-tagihan-supplier`.

**Architecture:** Semua logika bisnis tetap di Service dengan `DB::transaction()` + `lockForUpdate()`; stok hanya berubah lewat `StokService`; controller tipis (FormRequest → Service → redirect). Total faktur dihitung server-side sekali di `PenerimaanService`; pembayaran supplier adalah tabel anak baru yang statusnya diturunkan dari sisa.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8, Pest, Blade + Bootstrap 5 + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-25-penerimaan-dan-tagihan-supplier-design.md`

## Global Constraints

- Skema hanya lewat migration baru; jangan edit migration yang sudah dijalankan.
- Nama tabel/kolom Bahasa Indonesia berprefix modul (`apt_`), pengecualian bawaan Laravel tetap.
- Logika bisnis di Service; operasi >1 tabel dibungkus `DB::transaction()`. Controller tipis, validasi di FormRequest.
- `apt_stok_batch.jumlah_sisa` tidak pernah diubah langsung; semua lewat `StokService` dan tercatat di `apt_mutasi_stok`.
- Kode menu (`config/menu.php`) tidak boleh diubah setelah dipakai; grup baru boleh ditambah, anak yang dipindah mempertahankan `kode` dan `rute`. Jalankan `php artisan menu:sinkron` bila `config/menu.php` berubah.
- Setiap controller memakai middleware `izin:<kode_menu>,<aksi>`; pesan validasi/UI Bahasa Indonesia.
- Buat file baru dengan `php artisan make:... --no-interaction` sesuai konvensi proyek; jalankan `vendor/bin/pint --dirty --format agent` sebelum commit kode PHP.
- Data lama tidak di-backfill (masih tahap develop); kolom baru harus nullable/default agar baris lama tetap valid.

## Review Focus

1. Faktur dengan diskon item (% dan Rp) + diskon faktur % + PPN + materai + koreksi sekaligus: total harus persis contoh acuan spec Rp600.827,64 — diuji di Task 4.
2. Baris duplikat `(obat, nomor_bets, ED)` dan obat/supplier yang dinonaktifkan di tengah pengisian: ditolak, nol batch tercipta — diuji di Task 3.
3. Pembatalan penerimaan saat batch sudah terpakai, diretur (termasuk draf), masuk opname, atau sudah dibayar: ditolak utuh, stok dan mutasi tidak berubah — diuji di Task 2 dan Task 5.
4. Pembayaran sebagian lalu dibatalkan, dan pembayaran melebihi sisa: sisa dan status turunan selalu benar, kelebihan bayar ditolak — diuji di Task 5.
5. ED Bulan–Tahun pada bulan berjalan dan ED kosong: tersimpan akhir bulan itu / tanggal faktur + 5 tahun, bukan tertolak — diuji di Task 3.

---

### Task 1: Migrasi skema dan model

**Files:**
- Create: migration via `php artisan make:migration tambah_tagihan_supplier_ke_penerimaan --no-interaction` di `database/migrations/`
- Modify: `app/Models/Apotek/Penerimaan.php`, `app/Models/Apotek/PenerimaanDetail.php`
- Create: `app/Models/Apotek/PembayaranSupplier.php` (via `php artisan make:model ... --no-interaction`)
- Test: `tests/Feature/PenerimaanServiceTest.php` (tetap hijau)

**Interfaces:**
- Produces: kolom `apt_penerimaan`: `tanggal_jatuh_tempo` (date, nullable), `no_po_sp` (string 50, nullable), `status` (enum `aktif|batal`, default `aktif`), `alasan_batal` (string 255, nullable), `dibatalkan_pada` (datetime, nullable), `dibatalkan_oleh` (FK `sys_pengguna`, nullable), `diskon_faktur_rupiah`/`materai`/`koreksi`/`ppn_nominal` (decimal 15,2, default 0). Unique `uk_apt_penerimaan_faktur` dihapus.
- Produces: kolom `apt_penerimaan_detail`: `diskon_persen` (decimal 5,2, nullable), `diskon_rupiah` (decimal 15,2, default 0).
- Produces: enum `apt_mutasi_stok.jenis_mutasi` ditambah nilai `batal_penerimaan` (via `DB::statement` MODIFY mengikuti pola migration existing).
- Produces: tabel `apt_pembayaran_supplier`: `penerimaan_id` FK, `tanggal_bayar` date, `jumlah_bayar` decimal(15,2), `metode_bayar_id` FK `mtr_metode_bayar`, `no_referensi` nullable, `catatan` nullable string 255, `dibayar_oleh` FK `sys_pengguna`, `status` enum(`aktif`,`batal`) default `aktif`, `alasan_batal` nullable, timestamps, index `penerimaan_id`.
- Produces: `Penerimaan::pembayaranSupplier(): HasMany`, `PenerimaanDetail::casts()` menambah diskon, `PembayaranSupplier` dengan relasi `penerimaan()`, `metodeBayar()`, `dibayarOleh(): BelongsTo(User::class, 'dibayar_oleh')`.

- [ ] **Step 1: Tulis test gagal** — tambah test di `PenerimaanServiceTest` yang menyimpan faktur dengan field baru (`tanggal_jatuh_tempo`, diskon) dan mengharapkan kolom tersimpan; jalankan, pastikan gagal karena kolom belum ada.
- [ ] **Step 2: Implementasi migration + model** persis sesuai Interfaces di atas; `down()` membalikkan semua perubahan (termasuk unique lama dan enum lama).
- [ ] **Step 3: Jalankan** `php artisan test --compact tests/Feature/PenerimaanServiceTest.php` — PASS (test lama tetap hijau karena semua kolom baru nullable/default).
- [ ] **Step 4: Commit** — `git add` file migration/model/test, pesan `feat: skema tagihan supplier pada penerimaan`.

### Task 2: Pembatalan penerimaan terbatas + guard retur supplier

**Files:**
- Modify: `app/Services/Apotek/StokService.php` (`JENIS_KELUAR` tambah `'batal_penerimaan'`)
- Modify: `app/Services/Apotek/PenerimaanService.php` (method `batalkan`)
- Modify: `app/Services/Apotek/ReturSupplierService.php` (`simpan()`/`perbarui()` menolak penerimaan berstatus `batal`)
- Test: `tests/Feature/PenerimaanServiceTest.php`

**Interfaces:**
- Consumes: `Penerimaan.status`, kolom batal dari Task 1; `StokService::kurangi(Obat $obat, string $jumlah, string $jenisMutasi, Model $sumber, ?User $oleh, ?StokBatch $batchTertentu)`.
- Produces: `PenerimaanService::batalkan(Penerimaan $penerimaan, User $oleh, string $alasan): Penerimaan` — lock penerimaan, alasan wajib; tolak bila status bukan `aktif`, ada pembayaran supplier berstatus `aktif` (diimplementasikan penuh di Task 5; di task ini cek tabelnya sudah boleh karena tabel ada dari Task 1), atau batch tidak utuh menurut definisi spec (sisa != masuk, atau ada referensi di `apt_pengeluaran_resep`, `apt_penjualan_umum_detail`, `apt_retur_pasien_detail`, `apt_opname_detail`, atau detail retur supplier berstatus selain `batal`). Bila lolos: per batch panggil `kurangi(..., 'batal_penerimaan', $detail, $oleh, $batch)`, set status `batal` + `alasan_batal`, `dibatalkan_pada = now()`, `dibatalkan_oleh`, catat `LogAktivitas`.
- Produces: faktur yang sama (supplier + no_faktur) bisa diinput ulang setelah batal — cek duplikat di `simpan()` hanya menghitung status `aktif`, tetap di dalam kunci baris supplier yang ada.

- [ ] **Step 1: Tulis test gagal** — (a) faktur utuh dibatalkan: batch habis, mutasi `batal_penerimaan` per batch, status `batal`; (b) batch sebagian terpakai → `InvalidArgumentException`, stok tidak berubah; (c) faktur yang sama bisa disimpan lagi setelah batal; (d) retur supplier baru atas faktur batal ditolak.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/PenerimaanServiceTest.php --filter=batal` — FAIL.
- [ ] **Step 3: Implementasi** sesuai Interfaces; jangan ubah method lain di `StokService`.
- [ ] **Step 4: Jalankan** test di atas + `tests/Feature/ReturSupplierServiceTest.php` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: pembatalan penerimaan terbatas sebelum batch terpakai`.

### Task 3: Validasi input penerimaan (aktif, duplikat, presisi, ED, urutan tanggal)

**Files:**
- Modify: `app/Http/Requests/Apotek/SimpanPenerimaanRequest.php`
- Modify: `app/Services/Apotek/PenerimaanService.php` (`simpan()`), `app/Http/Controllers/Apotek/PenerimaanController.php` (`create()` dropdown supplier hanya aktif)
- Test: `tests/Feature/PenerimaanServiceTest.php`, `tests/Feature/PenerimaanUiTest.php`

**Interfaces:**
- Consumes: `PenerimaanService::simpan(array $data, User $oleh): Penerimaan` (signatur tetap).
- Produces: kontrak detail baru — `ed_mode` (`spesifik|bulan_tahun|kosong`, default `spesifik` bila absen), `tanggal_kedaluwarsa` (wajib bila spesifik), `ed_bulan` (1–12), `ed_tahun` (4 digit) wajib bila bulan_tahun; service menormalisasi ke `tanggal_kedaluwarsa`: spesifik apa adanya, bulan_tahun → hari terakhir bulan itu, kosong → `tanggal_faktur + 5 tahun`. Hasil normalisasi < hari ini → tolak (termasuk bulan_tahun yang seluruhnya lampau).
- Produces: penolakan `InvalidArgumentException` bila supplier `aktif = false`, obat `aktif = false`, atau baris duplikat `(obat_id, nomor_bets, tanggal_kedaluwarsa hasil normalisasi)` dalam satu faktur. Cek aktif supplier memakai baris hasil `lockForUpdate` yang sudah diambil di `simpan()`.
- Produces: rules request — `tanggal_terima` `after_or_equal:tanggal_faktur`; `detail.*.jumlah` `decimal_places:0,3`; `detail.*.harga_beli` `decimal_places:0,2`; keduanya `numeric` dengan `max` mengikuti lebar kolom DB; `ppn_persen` tambah `decimal_places:0,2`.

- [ ] **Step 1: Tulis test gagal** — obat nonaktif ditolak, supplier nonaktif ditolak, baris duplikat ditolak, ED bulan_tahun tersimpan akhir bulan, ED kosong tersimpan tanggal faktur + 5 tahun, ED bulan_tahun lampau ditolak, tanggal terima < tanggal faktur kena error validasi form.
- [ ] **Step 2: Jalankan** test terkait — FAIL.
- [ ] **Step 3: Implementasi** request rules + normalisasi ED dan cek aktif/duplikat di service (semua di dalam transaksi `simpan()` yang ada, sebelum membuat batch apa pun untuk baris yang melanggar).
- [ ] **Step 4: Jalankan** `php artisan test --compact tests/Feature/PenerimaanServiceTest.php tests/Feature/PenerimaanUiTest.php` — PASS; perbaiki helper test lama ke kontrak baru hanya bila perlu (`ed_mode` default spesifik menjaga kompatibilitas).
- [ ] **Step 5: Commit** — pesan `feat: validasi penerimaan (aktif, duplikat, presisi, mode ED)`.

### Task 4: Hitung total baru (diskon item/faktur, materai, koreksi, PPN dari DPP)

**Files:**
- Modify: `app/Http/Requests/Apotek/SimpanPenerimaanRequest.php`, `app/Services/Apotek/PenerimaanService.php`, `app/Http/Controllers/Apotek/PenerimaanController.php` (`index()` tambah pencarian `cari`)
- Test: `tests/Feature/PenerimaanServiceTest.php` (oracle spec), `tests/Feature/PenerimaanUiTest.php` (index cari)

**Interfaces:**
- Consumes: kontrak detail Task 3, kolom snapshot Task 1.
- Produces: input baru — per baris `diskon_mode` (`persen|rupiah`, nullable) + `diskon_value`; header `diskon_faktur_mode` + `diskon_faktur_value`, `materai` (≥ 0, default 0), `koreksi` (boleh negatif, default 0), `no_po_sp` (nullable, maks 50), `tanggal_jatuh_tempo` (nullable date, tanpa batas terhadap tanggal faktur/terima; kosong berarti tanpa jatuh tempo). Nominal rupiah dihitung server-side dan disimpan ke `diskon_rupiah` per baris dan `diskon_faktur_rupiah` di header; mode persen juga disimpan ke `diskon_persen` per baris.
- Produces: rumus persis spec — `line_gross` dibulatkan per baris, `line_discount` per baris, diskon faktur % dari subtotal setelah diskon item, `ppn_nominal` (0 bila `ppn_persen` kosong), `total = DPP + ppn_nominal + materai + koreksi`. Diskon melebihi dasarnya, atau total akhir < 0 → `InvalidArgumentException`. HNA batch tetap gross.
- Produces: helper privat di `PenerimaanService` untuk hitungan (nama dan bentuk bebas, hasil akhir yang disimpan sesuai Interfaces kolom Task 1).

- [ ] **Step 1: Tulis test gagal** — oracle spec: A 100×1000 diskon item 10%; B 10×50000 diskon item Rp25000; C 2,5×13,33 tanpa diskon; diskon faktur 5%; PPN 11; materai 10000; koreksi −5000 → `total = 600827.64`, `diskon_faktur_rupiah = 28251.67`, `ppn_nominal = 59045.98`. Plus: diskon item > nilai baris ditolak, diskon faktur > sisa ditolak, total negatif ditolak, dan test lama tanpa diskon tetap menghasilkan total lama.
- [ ] **Step 2: Jalankan** — FAIL.
- [ ] **Step 3: Implementasi** rules + hitungan di service; simpan snapshot; `index()` difilter `cari` (no_faktur atau nama supplier) bila diisi.
- [ ] **Step 4: Jalankan** kedua file test penerimaan — PASS.
- [ ] **Step 5: Commit** — pesan `feat: diskon, materai, koreksi, dan total tagihan faktur`.

### Task 5: Pembayaran supplier per faktur

**Files:**
- Create: `app/Services/Apotek/PembayaranSupplierService.php`, `app/Http/Controllers/Apotek/PembayaranSupplierController.php`, `app/Http/Requests/Apotek/SimpanPembayaranSupplierRequest.php`, `app/Http/Requests/Apotek/BatalkanPembayaranSupplierRequest.php` (via `make:*`)
- Modify: `app/Models/Apotek/Penerimaan.php` (helper `sisaBayar(): string`, `statusBayar(): string`, `jatuhTempoLewat(): bool`), `routes/apotek.php`
- Test: `tests/Feature/PembayaranSupplierServiceTest.php` (baru), perluas `tests/Feature/PenerimaanUiTest.php` untuk izin

**Interfaces:**
- Consumes: `Penerimaan.total` Task 4, tabel Task 1, `LogAktivitas::catat(...)`.
- Produces: `PembayaranSupplierService::bayar(Penerimaan $penerimaan, array $data, User $oleh): PembayaranSupplier` dengan `$data = ['tanggal_bayar','jumlah_bayar','metode_bayar_id','no_referensi'?,'catatan'?]` — lock penerimaan; tolak bila faktur `batal`, jumlah ≤ 0, jumlah > sisa, tanggal > hari ini, atau tanggal < `tanggal_faktur`. `batalkan(PembayaranSupplier $pembayaran, User $oleh, string $alasan): PembayaranSupplier` — hanya status `aktif`, alasan wajib, set `batal` + `alasan_batal`, log.
- Produces: `sisaBayar()` = total − Σ pembayaran aktif (string 2 desimal); `statusBayar()` = `lunas` bila sisa 0 dan total > 0, `sebagian` bila ada pembayaran aktif, selain itu `belum_bayar`; `jatuhTempoLewat()` = jatuh tempo terisi, < hari ini, dan sisa > 0.
- Produces: route `POST obat-masuk/{penerimaan}/bayar` (`penerimaan.bayar`, izin `apotek.penerimaan,tambah`) dan `POST obat-masuk/{penerimaan}/pembayaran/{pembayaran}/batal` (`penerimaan.pembayaran.batal`, izin `apotek.penerimaan,ubah`), memakai `HasMiddleware` di controller mengikuti pola `PenerimaanController`.
- Produces: `PembayaranSupplierService::batalkan` ikut dipakai guard Task 2 — faktur dengan pembayaran aktif tidak bisa dibatalkan (test di file ini).

- [ ] **Step 1: Tulis test gagal** — bayar sebagian lalu sisa/status benar; bayar kedua melunasi; kelebihan bayar ditolak; tanggal masa depan ditolak; tanggal sebelum faktur ditolak; batalkan pembayaran mengembalikan sisa dan wajib alasan; faktur lewat jatuh tempo terdeteksi; faktur ber-pembayaran aktif tidak bisa dibatalkan penerimaan-nya (panggil Task 2).
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/PembayaranSupplierServiceTest.php` — FAIL.
- [ ] **Step 3: Implementasi** service + requests + controller + routes + helper model.
- [ ] **Step 4: Jalankan** test baru + `PenerimaanServiceTest` + `PenerimaanUiTest` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: pembayaran supplier per faktur`.

### Task 6: UI Blade obat masuk dan tagihan

**Files:**
- Modify: `resources/views/apotek/penerimaan/create.blade.php`, `resources/views/apotek/penerimaan/_baris.blade.php`, `resources/views/apotek/penerimaan/show.blade.php`, `resources/views/apotek/penerimaan/index.blade.php`
- Test: `tests/Feature/PenerimaanUiTest.php`

**Interfaces:**
- Consumes: kontrak field Task 3–5, route Task 5, route batal Task 2 (`POST obat-masuk/{penerimaan}/batal`, nama `penerimaan.batal`, izin `ubah` — route ini dibuat di task ini di `routes/apotek.php`).
- Produces: form create — field PO/SP, jatuh tempo (input tanggal + input hari yang menghitung tanggal dari `tanggal_faktur` via JS inline mengikuti pola script existing), materai, koreksi, diskon faktur (mode + nilai), per baris mode ED (spesifik/bulan_tahun/kosong) dan diskon (mode + nilai). Show: ringkasan tagihan (total, terbayar, sisa, status, jatuh tempo + tanda lewat), form bayar, daftar pembayaran dengan tombol batalkan, tombol batalkan penerimaan dengan form alasan — tombol batal pembayaran/penerimaan hanya tampil dengan izin ubah (`@izin` mengikuti pola view existing). Index: kotak cari.

- [ ] **Step 1: Tulis test gagal** — simpan faktur lewat form dengan semua field baru tersimpan; tolakan tampil sebagai session errors; pengguna hanya-lihat tidak bisa bayar dan tidak bisa batalkan (403).
- [ ] **Step 2: Jalankan** test UI — FAIL.
- [ ] **Step 3: Implementasi** Blade + JS inline minimal; jangan tambah package/asset baru.
- [ ] **Step 4: Jalankan** `PenerimaanUiTest` — PASS.
- [ ] **Step 5: Commit** — pesan `feat: UI obat masuk dengan tagihan dan pembayaran`.

### Task 7: Grup menu Pembelian mandiri

**Files:**
- Modify: `config/menu.php`
- Test: `tests/Feature/PenerimaanUiTest.php` (tetap hijau), `tests/Feature/CompositionTest.php` bila ada yang mengasumsikan struktur menu lama

**Interfaces:**
- Produces: grup baru `['kode' => 'pembelian', 'nama' => 'Pembelian', 'ikon' => <ikon bootstrap yang belum terpakai di file ini>, 'anak' => [apotek.penerimaan, apotek.retur_supplier]]`; kedua anak dihapus dari grup `apotek`. `kode` dan `rute` anak tidak berubah. Hak akses tidak berubah (apoteker sudah `LTU` untuk keduanya di `HakAksesAwalSeeder`).

- [ ] **Step 1: Jalankan** `php artisan menu:sinkron` dan pastikan sukses.
- [ ] **Step 2: Jalankan** `php artisan test --compact tests/Feature/PenerimaanUiTest.php tests/Feature/ReturSupplierUiTest.php` — PASS.
- [ ] **Step 3: Commit** — pesan `feat: grup menu Pembelian mandiri untuk obat masuk`.

### Task 8: Dokumentasi dan verifikasi akhir

**Files:**
- Modify: `docs/business-rules.md` (§8.3, §8.4, §8.6 bila tersentuh), `docs/decisions.md` (entri keputusan baru untuk diskon hanya mengurangi total + pembatalan terbatas)
- Test: seluruh test terkait

- [ ] **Step 1: Tulis dokumentasi** perubahan aturan (§ rumus total, pembayaran supplier, pembatalan, menu) ringkas mengikuti gaya dokumen existing.
- [ ] **Step 2: Jalankan** `vendor/bin/pint --dirty --format agent`.
- [ ] **Step 3: Jalankan** `php artisan test --compact tests/Feature/PenerimaanServiceTest.php tests/Feature/PenerimaanUiTest.php tests/Feature/PembayaranSupplierServiceTest.php tests/Feature/ReturSupplierServiceTest.php tests/Feature/ReturSupplierUiTest.php tests/Feature/StokServiceTest.php` (sesuaikan nama file yang ada) — PASS.
- [ ] **Step 4: Commit** — pesan `docs: aturan penerimaan dan tagihan supplier`.
- [ ] **Step 5:** Minta pengguna menjalankan seluruh suite `php artisan test --compact` sesuai aturan proyek sebelum merge.
