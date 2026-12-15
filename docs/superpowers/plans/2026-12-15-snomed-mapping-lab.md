# SNOMED Specimen Mapping Lab Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Semua panel lab terpetakan ke konsep specimen SNOMED yang benar lewat command massal (dry-run dulu), dan picker/validasi field spesimen dibatasi hanya ke konsep specimen.

**Architecture:** Satu service pemetaan (`PemetaanSpesimenService`) memegang dictionary bidang→konsep specimen + override per panel dari tabel usulan di spec, diterapkan oleh command artisan tipis. Penyaringan picker dilakukan di `TerminologiService::query()` dengan sistem baru `specimen` dan rule `KodeTerminologi('specimen')`; tidak ada perubahan skema.

**Tech Stack:** Laravel 13, PHP 8.3, Pest, Blade + DataTables (modal picker existing), MySQL.

**Spec:** `docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md`

## Global Constraints

- `Specimen.type` memakai SNOMED ECL `< 123038009 |Specimen (specimen)|`; keanggotaan hierarki tidak bisa diverifikasi dari `mtr_snomed` (tidak ada relasi parent) sehingga filter praktisnya adalah term mengandung "specimen".
- Tidak ada migrasi/perubahan skema; `kode_spesimen`/`nama_spesimen` sudah ada di `mtr_pemeriksaan_lab`.
- Command wajib punya mode `--dry-run`; apply ke database nyata hanya setelah laporan dry-run direview (tabel usulan di spec menunggu koreksi analis lab).
- Kode menu, nama tabel, dan nama kolom yang sudah dipakai tidak diubah.
- Format pesan UI/error Bahasa Indonesia.

## Review Focus

- Panel dengan bidang di luar peta: dilaporkan sebagai "tanpa peta" dan tidak diubah diam-diam.
- Konsep target tidak ada di `mtr_snomed` (impor belum penuh): dilewati dan dilaporkan, tidak menulis kode ngawur.
- Override per panel (Hapusan Darah, HbA-1C) menang atas default bidang.
- Picker `specimen` hanya mengembalikan konsep berterm "specimen"; konsep non-specimen yang ada di DB tetap ditolak oleh validasi simpan panel.
- Command dijalankan ulang: idempoten (panel yang sudah sama dihitung "sama", bukan "diperbarui").

## File Structure

- Modify: `app/Services/SatuSehat/TerminologiService.php` — sistem query baru `specimen`.
- Modify: `resources/views/satusehat/terminologi/_modal.blade.php` — definisi kolom untuk sistem `specimen` memakai kolom SNOMED.
- Modify: `resources/views/master/pemeriksaan_lab/_form.blade.php` — tombol Cari `kode_spesimen` memakai `data-sistem="specimen"`.
- Modify: `app/Rules/KodeTerminologi.php` — kasus `specimen`: konsep SNOMED berterm "specimen".
- Modify: `app/Http/Requests/Master/SimpanPemeriksaanLabRequest.php` — rule `kode_spesimen` memakai `KodeTerminologi('specimen')`.
- Create: `app/Services/SatuSehat/PemetaanSpesimenService.php` — dictionary + logika petakan (dry-run/apply).
- Create: `app/Console/Commands/PetakanSpesimen.php` — command `lab:petakan-spesimen`.
- Test: `tests/Feature/TerminologiCariTest.php` (modify), `tests/Feature/PemeriksaanLabCrudTest.php` (modify), `tests/Feature/PetakanSpesimenTest.php` (create).
- Modify: `docs/uji-sandbox-satusehat.md`, `docs/satusehat-payload-lab.md` — dokumentasikan command + filter picker.

---

### Task 1: Picker dan validasi khusus specimen

**Files:**
- Modify: `app/Services/SatuSehat/TerminologiService.php`
- Modify: `resources/views/satusehat/terminologi/_modal.blade.php`
- Modify: `resources/views/master/pemeriksaan_lab/_form.blade.php` (hanya tombol `kode_spesimen`)
- Modify: `app/Rules/KodeTerminologi.php`
- Modify: `app/Http/Requests/Master/SimpanPemeriksaanLabRequest.php`
- Test: `tests/Feature/TerminologiCariTest.php`, `tests/Feature/PemeriksaanLabCrudTest.php`

**Interfaces:**
- Consumes: `TerminologiService::SISTEM` (`['loinc','snomed']`), `TerminologiService::query(string $sistem): Builder`
- Produces: `query('specimen')` mengembalikan Snomed terfilter term `%specimen%`; `KodeTerminologi('specimen')` menerima hanya konsep yang sama.

- [ ] **Step 1: Write the failing tests**

Di `TerminologiCariTest` tambah tes: seed Snomed `119297000 Blood specimen` dan `162550003 Regularly eats 3 meals/day (finding)`; request `sistem=specimen` dengan search kosong/`specimen` hanya mengembalikan yang pertama, `recordsFiltered=1`.

Di `PemeriksaanLabCrudTest` tambah tes: seed Snomed konsep non-specimen (`162550003`), lalu POST panel dengan `kode_spesimen=162550003` → `assertSessionHasErrors('kode_spesimen')`. Tambahkan juga asersi render tombol spesimen memakai `data-sistem="specimen"` pada tes halaman edit yang sudah ada.

- [ ] **Step 2: Run tests to verify they fail**

Run: `php artisan test --compact tests/Feature/TerminologiCariTest.php tests/Feature/PemeriksaanLabCrudTest.php`
Expected: FAIL (sistem `specimen` tidak dikenal 422 / konsep non-specimen diterima).

- [ ] **Step 3: Implement**

- `TerminologiService::SISTEM` menjadi `['loinc', 'snomed', 'specimen']`; `query()`: `specimen` → `Snomed::query()->where('term','like','%specimen%')->orderBy('concept_id')->orderBy('term')`.
- `_modal.blade.php`: petakan sistem efektif (`specimen` memakai definisi kolom SNOMED) saat membangun kolom dan saat render checkbox (kode dari `concept_id`, display dari `term`).
- `_form.blade.php` panel: tombol pada field `kode_spesimen` memakai `'sistem' => 'specimen'`.
- `KodeTerminologi`: kasus `'specimen'` → `Snomed::where('concept_id', $value)->where('term','like','%specimen%')->exists()`, label galat `SNOMED specimen`.
- `SimpanPemeriksaanLabRequest`: rule `kode_spesimen` memakai `new KodeTerminologi('specimen')`.

- [ ] **Step 4: Run tests to verify they pass**

Run: `php artisan test --compact tests/Feature/TerminologiCariTest.php tests/Feature/PemeriksaanLabCrudTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/SatuSehat/TerminologiService.php resources/views/satusehat/terminologi/_modal.blade.php resources/views/master/pemeriksaan_lab/_form.blade.php app/Rules/KodeTerminologi.php app/Http/Requests/Master/SimpanPemeriksaanLabRequest.php tests/Feature/TerminologiCariTest.php tests/Feature/PemeriksaanLabCrudTest.php
git commit -m "feat: batasi picker dan validasi specimen ke konsep specimen"
```

---

### Task 2: Command pemetaan massal `lab:petakan-spesimen`

**Files:**
- Create: `app/Services/SatuSehat/PemetaanSpesimenService.php`
- Create: `app/Console/Commands/PetakanSpesimen.php`
- Test: `tests/Feature/PetakanSpesimenTest.php`

**Interfaces:**
- Consumes: `App\Models\Master\PemeriksaanLab` (`kode`, `nama`, `bidang`, `kode_spesimen`, `nama_spesimen`), `App\Models\Master\Snomed` (`concept_id`, `term`)
- Produces: `PemetaanSpesimenService::petakan(bool $dryRun): array` dengan kunci laporan `diperbarui`, `sama`, `tanpa_peta` (array nama panel), `konsep_hilang` (array kode konsep), `rincian` (array `[kode_panel, lama, baru]`). Command: `lab:petakan-spesimen [--dry-run]`.

- [ ] **Step 1: Write the failing test**

Buat `tests/Feature/PetakanSpesimenTest.php` (Pest, `RefreshDatabase`). Seed Snomed: `119297000` Blood specimen, `122551003` Peripheral blood specimen, `119364003` Serum specimen, `119339001` Stool specimen. Seed panel:
- `DARAH-LENGKAP` bidang HEMATOLOGI (default Blood)
- `HAPUSAN-DARAH` bidang HEMATOLOGI (override Peripheral)
- `HBA-1C` bidang GULA DARAH (override Blood, bukan Serum)
- `ALBUMIN` bidang TEST FUNGSI HATI (default Serum)
- `FAECES-LENGKAP` bidang FAECES (Stool)
- `PANEL-X` bidang TANPA_PETA (tidak berubah)

Tes: (a) `--dry-run` tidak mengubah DB; (b) apply menetapkan kode+nama tepat sesuai tabel spec termasuk dua override; (c) apply kedua idempoten (`sama` bertambah, kode tidak berubah); (d) panel TANPA_PETA tidak berubah dan muncul di laporan, serta panel bidang LEMAK yang konsep Serum-nya sengaja tidak di-seed muncul di `konsep_hilang` dan tidak diubah.

Generate file tes dengan: `php artisan make:test --pest PetakanSpesimenTest --no-interaction` lalu isi isinya (jangan sertakan direktori di nama).

- [ ] **Step 2: Run test to verify it fails**

Run: `php artisan test --compact tests/Feature/PetakanSpesimenTest.php`
Expected: FAIL (command/service belum ada).

- [ ] **Step 3: Implement**

`PemetaanSpesimenService`:
- Konstanta peta bidang→[concept_id, term acuan]: HEMATOLOGI→119297000 Blood specimen; ELEKTROLIT→119364003 Serum specimen; FAAL GINJAL→119364003; TEST FUNGSI HATI→119364003; GULA DARAH→119364003; ENDOKRINOLOGI / HORMON→119364003; IMUNO SEROLOGI→119364003; LEMAK→119364003; PENANDA TUMOR→119364003; FAECES→119339001 Stool specimen.
- Override per nama panel ternormalisasi: `hapusan darah`→122551003 Peripheral blood specimen; `hba1c`→119297000 Blood specimen. Normalisasi: huruf kecil, hanya alfanumerik.
- `petakan(bool $dryRun)`: iterasi panel aktif urut bidang,nama; target = override ?? peta bidang ?? null. Bila null → `tanpa_peta[]`. Bila konsep tidak ada di `mtr_snomed` → `konsep_hilang[]`, lewati. `nama_spesimen` = term konsep dari DB (utamakan term yang sama persis dengan term acuan, fallback term pertama urut id). Bandingkan dengan nilai sekarang: sama → `sama++`; beda → catat rincian dan (bukan dry-run) update dalam satu `DB::transaction`.
- Command tipis: panggil service, cetak ringkasan + daftar tanpa peta/konsep hilang (Bahasa Indonesia), return SUCCESS.

- [ ] **Step 4: Run test to verify it passes**

Run: `php artisan test --compact tests/Feature/PetakanSpesimenTest.php tests/Feature/TerminologiCariTest.php`
Expected: PASS.

- [ ] **Step 5: Commit**

```bash
git add app/Services/SatuSehat/PemetaanSpesimenService.php app/Console/Commands/PetakanSpesimen.php tests/Feature/PetakanSpesimenTest.php
git commit -m "feat: command pemetaan massal SNOMED specimen lab"
```

---

### Task 3: Dokumentasi dan dry-run di database lokal

**Files:**
- Modify: `docs/uji-sandbox-satusehat.md`
- Modify: `docs/satusehat-payload-lab.md`

**Interfaces:**
- Consumes: command dari Task 2 (`lab:petakan-spesimen [--dry-run]`).
- Produces: instruksi operasional yang bisa dijalankan admin di instalasi baru.

- [ ] **Step 1: Perbarui dokumen**

- `uji-sandbox-satusehat.md`: baris "SNOMED spesimen" menyebut command baru sebagai cara mengisi massal (dry-run dulu, apply setelah tabel usulan di spec disetujui analis).
- `satusehat-payload-lab.md`: seksi prasyarat Specimen menyebut `kode_spesimen` panel dipetakan via `lab:petakan-spesimen`, picker dibatasi konsep specimen, dan konsep acuan per bidang sesuai spec.

- [ ] **Step 2: Jalankan dry-run lokal dan laporkan hasilnya ke pemilik**

Run: `php artisan lab:petakan-spesimen --dry-run`
Expected: laporan 47 panel terpetakan (0 tanpa peta untuk 47 panel saat ini; konsep hilang kosong). Apply ke database nyata hanya setelah pemilik/analis menyetujui tabel usulan — langkah ini di luar rencana otomatis.

- [ ] **Step 3: Commit**

```bash
git add docs/uji-sandbox-satusehat.md docs/satusehat-payload-lab.md
git commit -m "docs: dokumentasikan pemetaan SNOMED specimen lab"
```
