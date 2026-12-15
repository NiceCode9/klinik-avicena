# Serah Terima: Mapping SNOMED Spesimen Lab

Tanggal: 15 Desember 2026
Spec: `docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md`
Plan: `docs/superpowers/plans/2026-12-15-snomed-mapping-lab.md`

## Yang sudah selesai di aplikasi

1. **Picker specimen terfilter** — field Kode Spesimen SNOMED di form
   Pemeriksaan Lab hanya menawarkan konsep SNOMED berterm "specimen"
   (616 konsep), bukan seluruh SNOMED.
2. **Validasi simpan panel** menolak kode bukan specimen, kecuali nilai lama
   yang tidak berubah (panel lama tetap bisa disimpan untuk perubahan lain).
3. **Command pemetaan massal** `lab:petakan-spesimen [--dry-run]`:
   dictionary per bidang + override panel (Hapusan Darah, HbA-1C),
   dry-run mencetak rincian lama → baru per panel, apply menulis
   `kode_spesimen` + `nama_spesimen` dan idempoten.
4. **Dry-run terakhir di database lokal**: 47 panel akan terpetakan,
   0 tanpa peta, 0 konsep hilang. **Apply belum dijalankan** — database
   lokal masih 0 panel ber-kode specimen, menunggu langkah 1 di bawah.

## Langkah Anda berikutnya (berurutan)

### 1. Review tabel usulan bersama analis lab/klien

Buka tabel "Usulan per bidang" di spec (path di atas). Yang perlu dipastikan
analis: Serum vs Plasma untuk elektrolit, Hapusan Darah (peripheral vs blood
generic), HbA-1C (whole blood), kelompok koagulasi (blood generic).
Tidak ada kode yang berubah sebelum langkah 3.

### 2. Dry-run dan periksa laporan

```bash
php artisan lab:petakan-spesimen --dry-run
```

Periksa daftar `KODE-PANEL: lama -> baru` dan baris "tanpa peta" / "konsep
hilang" bila ada. Konsep hilang artinya impor SNOMED belum jalan — jalankan
dulu:

```bash
php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv
```

### 3. Apply

```bash
php artisan lab:petakan-spesimen
```

Lalu verifikasi di UI: Master → Pemeriksaan Lab, cek beberapa panel
(kode specimen terisi, tombol Cari hanya menampilkan konsep specimen).

### 4. Mapping berikutnya (belum dikerjakan)

- **LOINC panel dan parameter**: selesai dipetakan otomatis 15 Desember 2026
  via `php artisan lab:petakan-loinc` — 43/47 panel dan 64/78 parameter
  terisi (hanya kandidat yakin yang diterapkan). Manual lewat picker di form
  Pemeriksaan Lab / menu Parameter Lab untuk sisanya: panel Faeces Lengkap,
  Gol. Darah ABO, Waktu Pendarahan (BT), Widal; dan 14 parameter ambigu
  (mikroskopis/sisa makanan faeces, Widal Typi/Paratypi, Eritrosit faeces,
  Lipid Total, Waktu Pendarahan). Panel pilih baris berlabel Permintaan atau
  Permintaan & Hasil; parameter pilih Hasil atau Permintaan & Hasil.
- **UCUM parameter numerik**: selesai dipetakan massal 15 Desember 2026 via
  `php artisan lab:petakan-ucum` (44/48 terisi; Lekosit dan 3 parameter
  mikroskopis faeces dilewati — lihat `docs/satusehat-usulan-ucum.md`).
  Parameter baru dari menu Parameter Lab tetap perlu diisi UCUM-nya manual.
- **Satuan salah di XLSX klinik**: sampaikan ke klien (terutama Lekosit
  `mg/dL`). Sebagian sudah dikoreksi di database saat pemetaan UCUM
  (Globulin/Protein Total → `g/dL`, LED → `mm/jam`, Eosinofil → `/mm3`).
  Setelah XLSX diperbaiki, jalankan ulang
  `php artisan lab:impor-master ...` (mode `--dry-run` tersedia) untuk
  memperbarui master, lalu ulangi langkah 2–3 bila specimen berubah.
- **Panel Urin Lengkap**: belum ada. Buat parameternya lewat menu
  Parameter Lab, lalu panelnya lewat Pemeriksaan Lab; specimen-nya Urine
  specimen `122575003` (tambah bidang URIN ke peta di
  `PemetaanSpesimenService` bila ingin dipetakan massal).
- **Radiologi**: tabel master sudah ada dan terisi 38 item harga
  (`radiologi:impor`); definisi hasil radiologi belum ada dan di luar fokus.

### 5. Uji SATUSEHAT setelah mapping lengkap

Baru setelah LOINC + UCUM + specimen terisi, alur lab bisa dikirim:
Encounter → ServiceRequest → Specimen → Observation → Composition.
Jalankan di sandbox dengan data dummy dan periksa kegagalan di menu
SATUSEHAT → Monitor & Re-sync. Ingat: spawn queue worker SATUSEHAT hanya
setelah master siap, supaya baris antrean tidak gagal permanen di builder.

## Urutan setup di server baru

```bash
php artisan migrate:fresh --seed
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi LOINC Laboratorium v1.1.xlsx"
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi Patologi Klinik Bagian 2.xlsx"
php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv
php artisan radiologi:impor "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
php artisan lab:petakan-spesimen
```

## Bila ada panel baru

- Bidang baru: tambahkan ke `PETA_BIDANG` di
  `app/Services/SatuSehat/PemetaanSpesimenService.php`, atau isi manual
  lewat picker (sekarang sudah terfilter specimen).
- Panel khusus: tambahkan override per nama panel di konstanta yang sama,
  lalu jalankan `lab:petakan-spesimen` lagi (aman diulang).
