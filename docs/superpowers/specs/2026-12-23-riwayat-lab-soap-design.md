# Desain: Modal Riwayat Lab Dua Tingkat di Form SOAP

Tanggal: 23 Desember 2026
Status: Disetujui pengguna (dokter = pengirim rujukan)

## Maksud

Modal Riwayat Lab di halaman SOAP menjadi dua tingkat mengikuti contoh SIMRS pengguna:
(1) tabel daftar permintaan — tanggal, nomor lab, No. RM, nama pasien, **dokter pengirim
rujukan**, daftar pemeriksaan, tombol Hasil; (2) modal hasil berisi tabel parameter
per permintaan dengan nilai rujukan dan penanda abnormal merah.

## Keputusan pengguna

- Dokter yang tampil di daftar adalah **dokter pengirim rujukan** (`permintaan.dokter_id`
  adalah dokter lab pengunci; pengirim dibaca dari rujukan terkait
  `permintaan.rujukanLab.dokter`, fallback dokter pemeriksaan), **bukan** dokter lab.
- Modal radiologi tidak diubah pada tahap ini.
- Layout saja: data, query riwayat (10 terakhir lintas kunjungan pasien), dan izin tidak berubah.

## Persepsi tampilan

```
Modal "Riwayat Lab" (daftar)
┌────────┬───────────┬─────┬────────┬───────────────┬──────────────────────────┬────────┐
│ Tgl.   │ No. Lab   │ RM  │ Nama   │ Nama Dokter   │ Pemeriksaan              │ Action │
│ 12-11… │ LP-…      │ …   │ …      │ dr. Pengirim… │ Darah Lengkap, BT, CT    │ [Hasil]│
└────────┴───────────┴─────┴────────┴───────────────┴──────────────────────────┴────────┘
                              klik Hasil ▼
Modal "Hasil Laboratorium" (satu permintaan)
┌────────────────────────┬──────────┬──────────────────┐
│ Jenis Pemeriksaan      │ Hasil    │ Nilai Rujukan    │
│ ── HEMATOLOGI ──────── │          │                  │
│ Hemoglobin             │ 13.8     │ 12 - 16 g/dL     │
│ Limfosit               │ 39 merah │ 25 - 33 %        │
└────────────────────────┴──────────┴──────────────────┘
```

## Pemetaan data

| Kolom/behaviour | Sumber data existing |
|---|---|
| Tgl. Pemeriksaan | `permintaan.created_at` (format `d-m-Y`) |
| No. Lab | `permintaan.no_permintaan` |
| No. RM / Nama Pasien | `permintaan.kunjungan.pasien` (sudah termuat via kunjungan pasien) |
| Nama Dokter | **`permintaan.rujukanLab.dokter`** (pengirim), fallback `permintaan.rujukanLab.pemeriksaan.dokter`, lalu `-` |
| Pemeriksaan (gabungan) | `permintaanDetail.pemeriksaanLab.nama` digabung `, ` (hanya kategori modal terkait) |
| Hasil per parameter | `detail.hasil` per `parameterLab`: `nama_parameter`; nilai `hasil.nilai` + `hasil.satuan`; rujukan `hasil.nilai_rujukan` fallback format min–max parameter (`Hasil`/`ParameterLab` existing, pola halaman cetak `lab-hasil.cetak`) |
| Merah bila abnormal | `hasil.penanda` ∈ {`rendah`, `tinggi`} → kelas merah tebal; `normal`/kualitatif/`null` tampil biasa |
| Baris subjudul bidang | Pengelompokan per `pemeriksaanLab`, lalu per `parameterLab.bidang` (bila kosong, nama pemeriksaannya) — baris abu-abu full-width persis pola grouping cetak existing bila ada |

## Desain

### Modal daftar (server-rendered, data existing)

- Kedua modal riwayat (lab) memakai satu loop Blade existing; badan modal lab diganti
  `<table class="table table-bordered table-hover">` dengan kolom persis pemetaan di atas dan
  header berpusat. Tombol `Hasil` (`btn-info`/cahaya mengikuti kelas existing) membawa
  `data-hasil-target="<id permintaan>"` dan hanya memicu modal hasil (di bawah).
- Eager load `riwayatPermintaan()` ditambah relasi yang dibutuhkan kolom baru tanpa N+1:
  `dokter` pada rujukan tidak perlu model baru — `permintaan.rujukanLab.dokter` dan
  `permintaan.rujukanLab.pemeriksaan.dokter` ditambahkan ke `with()` existing.

### Modal Hasil (server-rendered, satu per permintaan dalam daftar)

- Untuk tiap permintaan pada daftar lab, dirender satu modal tersembunyi
  `#modal-hasil-lab-{id}` berisi tabel parameternya: thead Jenis Pemeriksaan | Hasil |
  Nilai Rujukan; body dikelompokkan per pemeriksaan lalu per bidang parameter
  (baris subjudul `table-secondary` full-width); parameter tanpa hasil tampil `-`;
  hasil abnormal (`penanda` rendah/tinggi) memakai `text-danger fw-bold`.
- Diambil dari relasi yang sudah termuat (`permintaanDetail.hasil.parameterLab` +
  `permintaanDetail.pemeriksaanLab.parameterLab` untuk urutan parameter — ikuti pola
  halaman cetak existing yang sudah mengiterasi `parameterLab` master per pemeriksaan).
  Bila pola itu menuntut relasi baru, tambahkan ke `with()` query riwayat existing saja.

### Yang tidak berubah

- Modal radiologi, query riwayat (10 terakhir, lintas kunjungan pasien), izin menu,
  tombol Riwayat Lab/Radiologi pemicu, dan seluruh form SOAP di luar kedua modal ini.
- Permintaan yang belum dikunci tetap bisa dibuka Hasil-nya (parameter tanpa hasil `-`).

## Verifikasi yang direncanakan

Feature test Pest di `tests/Feature/PemeriksaanUiTest.php` (setup existing riwayat lab):

- Halaman SOAP memuat tabel daftar dengan kolom baru dan nama **dokter pengirim** rujukan
  (bukan dokter lab pengunci — setup membuat keduanya berbeda dan mengunci yang pengirim).
- Modal hasil untuk permintaan itu memuat `HEMATOLOGI` (atau nama bidang/pemeriksaan setup),
  nilai parameter, nilai rujukan, dan kelas merah pada baris abnormal (`penanda=tinggi`),
  serta baris normal tanpa kelas merah.
- Permintaan tanpa hasil membuka Hasil dengan `-`.
- Modal radiologi tidak berubah perilakunya (test existing tetap hijau).

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish
(catatan: 5 error setup resep lama di suite penuh adalah pekerjaan terpisah yang sudah tercatat).

## Batas yang diserahkan ke builder

- Sifat persis baris subjudul (nama bidang vs nama pemeriksaan) selama mengikuti pola gambar.
- Kelas warna tombol Hasil (info/cahaya) selama konsisten dengan halaman.
