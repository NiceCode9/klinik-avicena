# Modul Radiologi Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Modul radiologi mandiri (tanpa SATUSEHAT) meniru pola lab: rujukan ERM + mandiri → antrean RAD → expertise temuan/kesimpulan + lampiran → kunci → tagihan jenis radiologi yang dibayar di kasir lab gabungan → cetak.

**Architecture:** Namespace transaksi baru `Rad` (`rad_*`) + rujukan ERM baru (`erm_rujukan_radiologi*`), master dari `mtr_radiologi` yang sudah ada. Service meniru `LabService`/`RujukanLabService`/`LabMandiriService` yang sudah diperketat (wajib user untuk kunci, kunci hanya dari `diproses`, kelengkapan per detail, lock per baris). Tanpa event/listener/payload SATUSEHAT, tanpa langkah spesimen. Billing `TagihanService::susunRadiologi` meniru `susunLab`; kasir lab diperluas menerima jenis `radiologi`.

**Tech Stack:** Laravel 13, PHP 8.3, MySQL 8 (tes), Pest, Blade + AdminLTE 4.

**Spec:** `docs/superpowers/specs/2026-12-29-radiologi-design.md`

## Global Constraints

- Radiologi **tidak** terhubung SATUSEHAT: dilarang event/listener/job/payload Kemenkes dan tabel `sts_*` untuk modul ini.
- Skema hanya lewat migration baru; nama tabel/kolom bahasa Indonesia dengan prefix modul (`rad_`, `erm_`, `mtr_`); pengecualian bawaan Laravel tetap.
- Logika bisnis di Service; operasi >1 tabel dalam `DB::transaction()` + `lockForUpdate()`; controller tipis (FormRequest → Service → view/redirect).
- Tarif disnapshot ke `rad_permintaan_detail.tarif` dari `harga_umum` saat permintaan dibuat; perubahan master tidak mengubah transaksi lama.
- Setiap controller memakai middleware `izin:<kode_menu>,<aksi>`; kode menu baru: `rad.antrean`, `rad.hasil`, `pendaftaran.radiologi_mandiri`, `master.radiologi`, `erm.rujukan_radiologi`. Kode menu existing tidak diubah. Kasir memakai kode existing `lab.kasir`.
- Sesudah `config/menu.php` berubah: jalankan `php artisan menu:sinkron` dan atur hak awal di `HakAksesAwalSeeder`.
- Lampiran hanya di disk privat `radiologi`, format PDF/JPG/JPEG/PNG/DCM, maks 10 MB/berkas; hanya sebelum hasil dikunci.
- Pengujian MySQL/Pest; tes logika bisnis wajib; `vendor/bin/pint` bersih; satu commit per task di branch `fitur/radiologi`.
- Data medis tidak dihapus: pembatalan lewat status; setelah `dikunci=true` hasil dan lampiran tidak dapat diubah.

## Review Focus

1. Lampiran diunggah setelah hasil dikunci, bertipe tak diizinkan, atau melebihi 10 MB harus ditolak; unduhan tanpa izin `rad.hasil,lihat` harus 403 — dipegang Task 5.
2. Kunci dengan satu detail belum ada kesimpulan di antara banyak detail harus menolak seluruhnya dan tidak membentuk tagihan — dipegang Task 4.
3. Kunjungan poli dengan lab **dan** radiologi tertunda: status tidak boleh `selesai` selama tagihan radiologi belum lunas, dan membayar tagihan radiologi di kasir gabungan tidak boleh melunasi lab — dipegang Task 7.
4. Pendaftaran mandiri dengan dokter tak dipilih / pemeriksaan nonaktif harus ditolak tanpa kunjungan/antrean yatim (rollback transaksi) — dipegang Task 6.
5. Membatalkan rujukan/permintaan yang sudah diproses, sudah ada hasil, atau sudah ada lampiran harus ditolak — dipegang Task 3 dan Task 4.

## File Structure

Baru (prod):
- `app/Models/Rad/{Permintaan,PermintaanDetail,Hasil,Lampiran}.php`
- `app/Models/Erm/{RujukanRadiologi,RujukanRadiologiDetail}.php`
- `app/Services/Rad/{RadiologiService,RadiologiMandiriService,NomorRadiologiService}.php`
- `app/Services/Erm/RujukanRadiologiService.php`
- `app/Http/Requests/Master/SimpanRadiologiRequest.php`, `SimpanRujukanRadiologiRequest.php`, `SimpanRadiologiMandiriRequest.php`, `SimpanLampiranRadiologiRequest.php`
- `app/Http/Controllers/Master/{RadiologiController,RujukanRadiologiController,RadiologiAntreanController,RadiologiHasilController,RadiologiMandiriController}.php`
- `database/migrations/<timestamp>_buat_tabel_rad_dan_rujukan_radiologi.php`
- `database/factories/Rad/PermintaanFactory.php`
- Views: `resources/views/master/radiologi/*`, `resources/views/rad/{antrean,hasil}/*`, `resources/views/pendaftaran/radiologi-mandiri/*`

Diubah: `app/Models/Master/Radiologi.php` (relasi), `app/Models/Registrasi/Kunjungan.php` (relasi `permintaanRadiologi`), `app/Models/Erm/Pemeriksaan.php` (relasi `rujukanRadiologi`), `app/Services/Registrasi/KunjunganService.php`, `app/Services/Registrasi/StatusKunjunganService.php`, `app/Services/Billing/TagihanService.php` (`susunRadiologi`), `app/Http/Controllers/Master/LabKasirController.php`, `app/Http/Controllers/Master/PemeriksaanController.php` (riwayat radiologi), `app/Services/Billing/LaporanService.php` + `LaporanController.php` + view laporan, `resources/views/master/pemeriksaan/edit.blade.php` (modal radiologi), `config/menu.php`, `config/filesystems.php` (disk `radiologi`), `routes/registrasi.php`, `database/seeders/{DataAwalSeeder,HakAksesAwalSeeder}.php` (poli RAD + hak awal).

---

### Task 1: Master Radiologi

**Files:**
- Create: `app/Http/Requests/Master/SimpanRadiologiRequest.php`, `app/Http/Controllers/Master/RadiologiController.php`, `resources/views/master/radiologi/{index,create,edit,_form}.blade.php`, `database/factories/Master/RadiologiFactory.php` (hanya bila belum ada — cek dulu)
- Modify: `routes/registrasi.php` (atau file route master existing untuk pemeriksaan-lab — ikuti file yang sama), `config/menu.php` (`master.radiologi` → rute `radiologi.index`), `database/seeders/HakAksesAwalSeeder.php`, `database/seeders/DataAwalSeeder.php` (tambah poli `RAD`)

**Interfaces:**
- Consumes: model `App\Models\Master\Radiologi` existing (`mtr_radiologi`, SoftDeletes).
- Produces: rute resource `radiologi.*` (index/create/store/edit/update/destroy), menu `master.radiologi`, poli berkode `RAD`, factory `Radiologi::factory()`.

- [ ] **Step 1: Write the failing test**

`tests/Feature/RadiologiCrudTest.php`: admin dengan izin `master.radiologi` dapat membuat (`kode=RADX, nama=Thorax PA, bidang=XRAY, harga_umum=85000, aktif=true`) dan mengubah harga; tanpa izin `tambah` → 403; kode kembar → error validasi. Jalankan:

```bash
php artisan make:test --pest RadiologiCrudTest --no-interaction
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/RadiologiCrudTest.php`
Expected: FAIL (route/model factory belum ada).

- [ ] **Step 3: Implement**

`SimpanRadiologiRequest`: `kode` required string max:20 unique `mtr_radiologi.kode` ignore route; `nama` required max:150; `bidang` nullable max:50; `harga_umum` required numeric min:0; `harga_bpjs` nullable numeric min:0; `aktif` boolean.
`RadiologiController implements HasMiddleware` dengan `izin:master.radiologi,lihat/tambah/ubah/hapus` (pola `ParameterLabController`); store/update lewat validasi request, destroy soft-delete hanya bila belum pernah dipakai transaksi (cek `permintaanDetail` relasi dari Task 2 — pada task ini cukup soft-delete; pengetatan di Task 2 tidak wajib).
Views meniru `master/pemeriksaan_lab/*` (tabel + form). Daftarkan menu + hak awal (peran admin semua aksi; peran lain ikuti pola hak lab existing), lalu `php artisan menu:sinkron`.
Tambah `['kode' => 'RAD', 'nama' => 'Radiologi', …]` ke daftar poli di `DataAwalSeeder` (pertahankan perubahan dirty pengguna pada file yang sama — edit aditif saja).

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/RadiologiCrudTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Http/Requests/Master/SimpanRadiologiRequest.php app/Http/Controllers/Master/RadiologiController.php resources/views/master/radiologi database/factories routes config/menu.php database/seeders tests/Feature/RadiologiCrudTest.php
git commit -m "feat: CRUD master radiologi dan poli RAD"
```

### Task 2: Skema Transaksi + Model + Nomor

**Files:**
- Create: migration `buat_tabel_rad_dan_rujukan_radiologi`, `app/Models/Rad/*` (4), `app/Models/Erm/{RujukanRadiologi,RujukanRadiologiDetail}.php`, `app/Services/Rad/NomorRadiologiService.php`, `database/factories/Rad/PermintaanFactory.php`
- Modify: `app/Models/Registrasi/Kunjungan.php` (`permintaanRadiologi()`), `app/Models/Erm/Pemeriksaan.php` (`rujukanRadiologi()`), `app/Models/Master/Radiologi.php` (`permintaanDetail()`)

**Interfaces:**
- Produces: tabel `erm_rujukan_radiologi(_detail)`, `rad_permintaan`, `rad_permintaan_detail` (`tarif` decimal:2), `rad_hasil` (`permintaan_detail_id` unik, `temuan`/`kesimpulan` text nullable, `diinput_oleh`), `rad_lampiran` (`path`, `nama_asli`, `mime`, `ukuran`, `diunggah_oleh`); `NomorRadiologiService::berikut(): string` mengembalikan `RD-YYYYMMDD-####` reset harian (kunci `sys_pengaturan`: `no_permintaan_rad_terakhir`), meniru `NomorLabService` persis.

- [ ] **Step 1: Write the failing test**

`tests/Feature/NomorRadiologiServiceTest.php`: dua panggilan berurutan → `…-0001`, `…-0002`; set penghitung kemarin `…:0042` → berikutnya kembali `…-0001`.

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/NomorRadiologiServiceTest.php`
Expected: FAIL (tabel/service belum ada).

- [ ] **Step 3: Implement**

Migration mengikuti pola `2026_10_18_000005_buat_tabel_lab.php` (FK `constrained` + `cascadeOnDelete` detail→permintaan; `rad_hasil` unik per detail). Model semua `extends ModelDasar` dengan relasi cermin lab: `Permintaan` (casts `dikunci` bool, `dikunci_pada` datetime; belongsTo kunjungan/antrean/rujukanRadiologi/dokter/petugas; hasMany detail+lampiran via detail), `PermintaanDetail` (belongsTo permintaan/radiologi; hasOne hasil; hasMany lampiran), `Hasil` (belongsTo detail/detail.radiologi via relasi, penginput), `Lampiran` (belongsTo detail, pengunggah). `NomorRadiologiService` salin pola `NomorLabService::berikut()` dengan kunci/prefix radiologi.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/NomorRadiologiServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add database/migrations app/Models/Rad app/Models/Erm/RujukanRadiologi.php app/Models/Erm/RujukanRadiologiDetail.php app/Models/Registrasi/Kunjungan.php app/Models/Erm/Pemeriksaan.php app/Models/Master/Radiologi.php app/Services/Rad/NomorRadiologiService.php database/factories/Rad tests/Feature/NomorRadiologiServiceTest.php
git commit -m "feat: skema dan model transaksi radiologi"
```

### Task 3: Rujukan Radiologi dari ERM

**Files:**
- Create: `app/Services/Erm/RujukanRadiologiService.php`, `app/Http/Controllers/Master/RujukanRadiologiController.php`, `app/Http/Requests/Master/SimpanRujukanRadiologiRequest.php`
- Modify: `app/Http/Controllers/Master/PemeriksaanController.php` (riwayat radiologi membaca `rad_permintaan`), `resources/views/master/pemeriksaan/edit.blade.php` (modal + pratinjau radiologi), `routes/registrasi.php`, `config/menu.php` (`erm.rujukan_radiologi`), `database/seeders/HakAksesAwalSeeder.php`

**Interfaces:**
- Consumes: `NomorRadiologiService::berikut()` (Task 2), `AntreanService::ambilNomor(Poli $poliRad, Kunjungan)` existing, `Poli` kode `RAD` (Task 1).
- Produces: `RujukanRadiologiService::buat(Pemeriksaan $pemeriksaan, array $radiologiIds, ?string $catatan, User $oleh): RujukanRadiologi` dan `batalkan(RujukanRadiologi $rujukan, string $alasan, User $oleh): RujukanRadiologi`; rute `rujukan-radiologi.store` (JSON 201 / redirect), `.pratinjau`, `.batalkan`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/RujukanRadiologiServiceTest.php`:

```php
test('buat rujukan radiologi membuat permintaan, antrean RAD, dan snapshot tarif', ...)
    // assert rujukan+detail tersimpan; rad_permintaan sumber=rujukan, no RD-…, detail tarif = harga_umum master;
    // antrean poli RAD nomor RAD-001; status permintaan menunggu.
test('rujukan tidak dapat dibuat bila pemeriksaan terkunci', ...)  // InvalidArgumentException
test('batalkan ditolak bila sudah ada hasil atau lampiran atau status bukan menunggu', ...)
test('batalkan sukses membatalkan permintaan dan menyinkronkan status kunjungan', ...)
```

`tests/Feature/RujukanRadiologiUiTest.php`: halaman SOAP memuat daftar `mtr_radiologi` aktif pada modal radiologi (bukan `PemeriksaanLab`); POST JSON ke `rujukan-radiologi.store` → 201; `pratinjau` kategori radiologi mengembalikan rujukan radiologi baru.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/RujukanRadiologiServiceTest.php tests/Feature/RujukanRadiologiUiTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

`RujukanRadiologiService::buat` meniru `RujukanLabService::buat` tanpa spesimen/lab: lock pemeriksaan (tolak bila `dikunci`), buat rujukan+detail, nomor via `NomorRadiologiService`, `rad_permintaan` (sumber `rujukan`, dokter radiologi null, petugas null), detail dengan tarif snapshot, antrean poli `RAD`, `StatusKunjunganService::sinkron`, log `rujukan_radiologi`. Tanpa dispatch event apa pun.
`batalkan` meniru versi lab dengan syarat: alasan wajib, permintaan ada, pemeriksaan tidak terkunci, status `menunggu`, belum dikunci, belum ada `rad_hasil`, belum ada `rad_lampiran`; lalu status `batal`, antrean `selesai`, sinkron, log `batal_rujukan_radiologi`.
Controller meniru `RujukanLabController` (izin lihat/tambah/ubah pada `erm.`) termasuk `bolehDiubahOleh` dan balasan JSON untuk modal. `pratinjau` membaca rujukan radiologi milik pemeriksaan ini (items = radiologi kode+nama; `bisa_dibatalkan` dengan syarat sama).
Edit Blade SOAP: form modal radiologi mengarah ke endpoint baru dengan daftar `mtr_radiologi` aktif (pertahankan `id="modal-rujukan-radiologi"` dan perilaku AJAX existing); tombol pratinjau radiologi memakai endpoint baru. `PemeriksaanController::riwayatRadiologi` beralih ke query `rad_permintaan` milik pasien (10 terakhir, eager load detail.radiologi + hasil + hitungan lampiran).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/RujukanRadiologiServiceTest.php tests/Feature/RujukanRadiologiUiTest.php tests/Feature/RujukanLabUiTest.php`
Expected: PASS (kemungkinan penyesuaian kecil pada tes lama yang menyentuh modal radiologi diperbolehkan bila kontraknya memang berubah ke sumber baru — catat di commit).

- [ ] **Step 5: Commit**

```bash
git commit -m "feat: rujukan radiologi dari ERM"
```

### Task 4: Inti Hasil, Kunci, Tagihan, Cetak + Antrean

**Files:**
- Create: `app/Services/Rad/RadiologiService.php`, `app/Http/Controllers/Master/RadiologiAntreanController.php`, `app/Http/Controllers/Master/RadiologiHasilController.php`, `resources/views/rad/{antrean/index,hasil/index,hasil/edit,hasil/cetak}.blade.php`
- Modify: `app/Services/Billing/TagihanService.php` (`susunRadiologi`), `routes/registrasi.php`, `config/menu.php` (`rad.antrean`, `rad.hasil`), `database/seeders/HakAksesAwalSeeder.php`

**Interfaces:**
- Consumes: model Task 2, `AntreanService`, `StatusKunjunganService::sinkron`, `TagihanService::susunRadiologi` (task ini).
- Produces:
  - `RadiologiService::mulaiProses(Permintaan $permintaan, ?User $oleh = null): Permintaan` — hanya dari `menunggu`/`diproses`, antrean `dilayani` (+`waktu_panggil` bila dari `menunggu`), log `mulai_proses_radiologi`.
  - `simpanHasil(PermintaanDetail $detail, array $data, ?User $oleh = null): Hasil` — upsert per detail, tolak bila permintaan dikunci; `temuan`/`kesimpulan` string (boleh kosong saat simpan parsial, wajib saat kunci).
  - `ubahDokter(Permintaan $permintaan, Dokter $dokter, ?User $oleh = null): Permintaan` — lock, tolak terkunci, log `ubah_dokter_radiologi`.
  - `kunci(Permintaan $permintaan, User $oleh, ?Dokter $dokter = null): Permintaan` — wajib user (non-nullable), hanya `diproses`, dokter radiologi terisi, **semua** detail punya hasil dengan temuan+kesimpulan non-kosong; dalam transaksi: kunci, antrean selesai, `susunRadiologi`, `sinkron`, log `kunci_hasil_radiologi`. Setelah commit tidak ada dispatch SATUSEHAT.
  - `TagihanService::susunRadiologi(Kunjungan $kunjungan): ?Tagihan` — cermin `susunLab`: hanya bila semua permintaan radiologi non-batal terkunci; jenis `radiologi`, komponen `radiologi`, referensi `rad_permintaan_detail`, harga dari tarif snapshot; idempoten.
  - Rute: `radiologi-antrean.index/mulai/ubah-dokter`, `radiologi-hasil.index/edit/update/kunci/cetak`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/RadiologiServiceTest.php` (setup meniru `setupPermintaanLabSmoke` tetapi lewat `RujukanRadiologiService`):

```php
test('mulaiProses hanya dari menunggu/diproses dan antrean dilayani', ...)
test('simpanHasil upsert temuan kesimpulan dan ditolak setelah kunci', ...)
test('kunci ditolak bila status bukan diproses', ...)
test('kunci ditolak bila satu detail belum ada kesimpulan dan tidak ada tagihan', ...)
test('kunci sukses membuat tagihan radiologi dari tarif snapshot', ...)
    // assert bil_tagihan jenis=radiologi; detail komponen=radiologi, harga_satuan = tarif snapshot
test('cetak sebelum kunci 403 dan sesudah kunci 200 berisi kesimpulan', ...)
```

`tests/Feature/RadiologiAntreanIndexTest.php`: antrean hari ini tampil; pencarian nomor/RM; filter tanggal.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/RadiologiServiceTest.php tests/Feature/RadiologiAntreanIndexTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

`RadiologiService` meniru `LabService` yang sudah diperketat (bukan versi lama): lock per baris, `DataTerkunciException`, pesan Indonesia. `simpanHasil` memakai `Hasil::updateOrCreate` per detail. Kelengkapan kunci: `trim(temuan) !== '' && trim(kesimpulan) !== ''` untuk setiap detail.
`susunRadiologi` di `TagihanService`: salin struktur `susunLab`/`hapusTagihanLab`/`bersihkanDetailLab` dengan tabel relasi radiologi (`rad_permintaan_detail`, relasi `Kunjungan::permintaanRadiologi`, jenis/komponen `radiologi`) — helper privat terpisah, jangan generalisasi paksa.
Controllers meniru `LabAntreanController`/`LabHasilController` (izin `rad.antrean`/`rad.hasil`, eager load, paginate 20, redirect flash `sukses`/`galat`). `update` hasil menginput per detail sekaligus lewat service dalam satu panggilan per detail yang sudah divalidasi kepemilikannya terhadap permintaan route. Cetak: 403 bila belum dikunci + log `cetak_hasil_radiologi`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/RadiologiServiceTest.php tests/Feature/RadiologiAntreanIndexTest.php tests/Feature/TagihanServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git commit -m "feat: hasil, kunci, tagihan, dan antrean radiologi"
```

### Task 5: Lampiran Berkas

**Files:**
- Create: `app/Http/Requests/Master/SimpanLampiranRadiologiRequest.php`
- Modify: `app/Services/Rad/RadiologiService.php` (`tambahLampiran`, `hapusLampiran`), `app/Http/Controllers/Master/RadiologiHasilController.php` (store/download/destroy lampiran), `config/filesystems.php` (disk `radiologi`), `routes/registrasi.php`, views hasil edit/cetak

**Interfaces:**
- Consumes: `PermintaanDetail` Task 2/4, izin `rad.hasil` Task 4.
- Produces: `tambahLampiran(PermintaanDetail $detail, UploadedFile $berkas, User $oleh): Lampiran` (tolak bila dikunci; simpan ke disk `radiologi` path `radiologi/{detail_id}/{uuid}.{ext}`; baris `rad_lampiran`), `hapusLampiran(Lampiran $lampiran, User $oleh): void`, rute `radiologi-hasil.lampiran.store/download/destroy`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/RadiologiLampiranTest.php`:

```php
test('unggah pdf tersimpan privat dan dapat diunduh berizin', ...)   // Storage::fake('radiologi'); assert file ada; GET download 200; log unduh tercatat
test('format exe dan berkas >10MB ditolak', ...)                        // assertSessionHasErrors('berkas')
test('lampiran tidak dapat ditambah atau dihapus setelah kunci', ...)  // service throw + UI galat
test('unduh tanpa izin rad.hasil lihat ditolak', ...)                    // 403
```

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/RadiologiLampiranTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

Request: `'berkas' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,dcm', 'max:10240']` dengan pesan Indonesia.
`tambahLampiran`: transaksi — lock detail+permintaan, tolak terkunci; simpan berkas (`storeAs` dengan nama uuid + ekstensi asli), buat baris; bila pembuatan baris gagal, hapus berkas (try/catch kompensasi). `hapusLampiran`: lock, tolak terkunci, hapus baris lalu berkas.
Unduhan: controller memuat lampiran, cek izin lewat middleware route (`rad.hasil,lihat`), `LogAktivitas::catat(..., 'unduh_lampiran_radiologi', 'rad_lampiran', $id)`, kembalikan `Storage::disk('radiologi')->download($path, $namaAsli)`.
View edit: seksi lampiran per detail (form unggah hanya bila belum dikunci, daftar dengan unduh/hapus). Cetak: daftar `nama_asli` per detail.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/RadiologiLampiranTest.php tests/Feature/RadiologiServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git commit -m "feat: lampiran berkas hasil radiologi"
```

### Task 6: Radiologi Mandiri

**Files:**
- Create: `app/Services/Rad/RadiologiMandiriService.php`, `app/Http/Controllers/Master/RadiologiMandiriController.php`, `app/Http/Requests/Master/SimpanRadiologiMandiriRequest.php`, `resources/views/pendaftaran/radiologi-mandiri/{index,create}.blade.php`
- Modify: `app/Services/Registrasi/KunjunganService.php` (`buatKunjunganRadiologiMandiri`), `app/Services/Registrasi/StatusKunjunganService.php` (transisi `radiologi_mandiri` + cabang sinkron mandiri), `routes/registrasi.php`, `config/menu.php` (`pendaftaran.radiologi_mandiri`), `database/seeders/HakAksesAwalSeeder.php`

**Interfaces:**
- Consumes: `NomorRadiologiService` (Task 2), `KunjunganService::buatKunjunganLabMandiri` pattern, poli `RAD`.
- Produces: `RadiologiMandiriService::daftarkan(User $oleh, array $data): Permintaan` — dokter radiologi wajib, minimal 1 radiologi aktif, pasien via `pasien_id` | NIK (`cariByNik`) | pasien baru; kunjungan `radiologi_mandiri` → status `radiologi`; permintaan sumber `mandiri`; rute `radiologi-mandiri.index/create/store/dokter`.

- [ ] **Step 1: Write the failing tests**

`tests/Feature/RadiologiMandiriServiceTest.php` (cermin `LabMandiriServiceTest`):

```php
test('daftarkan mandiri membuat kunjungan radiologi_mandiri, antrean RAD, dan permintaan', ...)
test('daftarkan tanpa dokter atau radiologi nonaktif ditolak tanpa kunjungan yatim', ...)
    // assertDatabaseMissing reg_kunjungan jenis radiologi_mandiri untuk pasien tsb; antrean RAD kosong
test('pasien baru terdaftar lewat NIK pada alur mandiri', ...)
```

`tests/Feature/RadiologiMandiriFlowTest.php`: alur UI create → store → redirect sukses berisi nomor `RD-…`.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/RadiologiMandiriServiceTest.php tests/Feature/RadiologiMandiriFlowTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

`RadiologiMandiriService` menyalin struktur `LabMandiriService::daftarkan` (validasi awal di luar transaksi: dokter ada, ids tidak kosong; dalam transaksi: resolve pasien → kunjungan → antrean → pindahkan status `radiologi` → validasi tiap radiologi `aktif` → nomor → permintaan+detail snapshot → log `pendaftaran_radiologi_mandiri`). Perbedaan sadar vs lab: radiologi nonaktif **ditolak** di service.
`KunjunganService::buatKunjunganRadiologiMandiri` = `buatKunjunganSederhana($pasien, 'radiologi_mandiri', $oleh)`.
`StatusKunjunganService`: tambah jenis `radiologi_mandiri` (`terdaftar → radiologi|batal`, `radiologi → selesai|batal`) dan cabang `targetSinkron` mandiri meniru `lab_mandiri` memakai permintaan radiologi + tagihan `radiologi`.
Controller meniru `LabMandiriController` (namespace Master; menu `pendaftaran.radiologi_mandiri`; endpoint `dokter` JSON mengurutkan dokter poli RAD di depan).

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/RadiologiMandiriServiceTest.php tests/Feature/RadiologiMandiriFlowTest.php tests/Feature/StatusKunjunganServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git commit -m "feat: pendaftaran radiologi mandiri"
```

### Task 7: Status Poli Radiologi, Kasir Gabungan, Laporan

**Files:**
- Modify: `app/Services/Registrasi/StatusKunjunganService.php`, `app/Http/Controllers/Master/LabKasirController.php`, `app/Services/Billing/LaporanService.php`, `app/Http/Controllers/Laporan/LaporanController.php`, `resources/views/laporan/lab.blade.php`

**Interfaces:**
- Consumes: `susunRadiologi` + tagihan jenis `radiologi` (Task 4), `LabKasirController` existing.
- Produces: transisi poli status `radiologi`; `pendapatanRadiologi(CarbonInterface $dari, CarbonInterface $sampai): Collection` tergrup `mtr_radiologi.bidang`; kasir lab(=gabungan) menerima tagihan `lab|radiologi` pada index/bayar/kwitansi.

- [ ] **Step 1: Write the failing tests**

Di `tests/Feature/StatusKunjunganServiceTest.php` (atau file baru `StatusKunjunganRadiologiTest.php` bila file lama khusus lab):

```php
test('kunjungan poli tertahan di radiologi selama permintaan radiologi belum terkunci', ...)
test('kunjungan selesai hanya setelah tagihan radiologi lunas', ...)
```

Di `tests/Feature/KasirLabUiTest.php` tambah:

```php
test('kasir lab menampilkan dan membayar tagihan radiologi', ...)
    // index memuat tagihan radiologi; bayar via route lab-kasir mengurangi sisa; kwitansi 200
test('kasir menolak tagihan di luar lab dan radiologi', ...)  // jenis farmasi → 404
```

Laporan: tambah/temukan tes laporan lab existing yang memakai `pendapatanLab` dan assert seksi radiologi (jumlah dari tagihan `radiologi`, grup bidang, tagihan batal tidak ikut).

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/StatusKunjunganRadiologiTest.php tests/Feature/KasirLabUiTest.php`
Expected: FAIL.

- [ ] **Step 3: Implement**

`StatusKunjunganService`:
- TRANSISI poli: `diperiksa → [lab, radiologi, farmasi, batal]`; `lab → [radiologi, farmasi, selesai, batal]`; tambah `radiologi → [lab, farmasi, selesai, batal]`; `farmasi → [lab, radiologi, selesai, batal]`.
- `targetSinkron` poli: periksa radiologi dulu — permintaan radiologi belum terkunci → `radiologi`; tagihan radiologi ada & belum lunas → `radiologi`; lalu cabang lab existing; lalu farmasi existing. Tambah helper `adaPermintaanRadiologiBelumTerkunci` cermin lab. Status yang diperiksa untuk sinkron poli ditambah `radiologi`.
`LabKasirController`: query index `whereIn('jenis', ['lab', 'radiologi'])` (+ label jenis pada tampilan bila view belum punya), `pastikanTagihan` dan `kwitansi` menerima kedua jenis (`abort_unless(in_array($tagihan->jenis, ['lab','radiologi'])))`), judul form bayar memakai jenis tagihan. Route dan menu tidak berubah.
Laporan: `pendapatanRadiologi` meniru `pendapatanLab` (join `bil_tagihan_detail → rad_permintaan_detail → mtr_radiologi`, `t.jenis='radiologi'`, `d.komponen='radiologi'`, grup `bidang`); `LaporanController::lab` menambah `radiologi` ke data view; view menambah tabel seksi radiologi.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/StatusKunjunganRadiologiTest.php tests/Feature/KasirLabUiTest.php tests/Feature/KasirApotekUiTest.php tests/Feature/PembayaranServiceTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git commit -m "feat: status radiologi, kasir gabungan lab-radiologi, dan laporan radiologi"
```

## Verifikasi Akhir

- [ ] Jalankan seluruh tes lab + radiologi yang relevan (`*Lab*Test`, `*Radiologi*Test`, `SpesimenFormTest`, `KasirLabUiTest`, `StatusKunjungan*Test`) — semua lulus kecuali kegagalan pra-ada yang terdokumentasi (mis. `LabHasilCetakTest` bergantung seeder admin).
- [ ] `vendor/bin/pint --dirty` bersih.
- [ ] `php artisan menu:sinkron` sudah dijalankan setelah perubahan menu terakhir; branch ter-push.
