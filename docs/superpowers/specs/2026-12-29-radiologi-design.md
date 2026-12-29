# Desain: Modul Radiologi

Tanggal: 29 Desember 2026
Status: Disetujui pengguna

## Maksud

Menambahkan modul radiologi yang berdiri sendiri meniru pola laboratorium
(rujukan → antrean → proses → hasil → kunci → tagihan → cetak), dengan
perbedaan mendasar: **radiologi tidak masuk SATUSEHAT** — tanpa event
Kemenkes, listener, payload FHIR, LOINC/SNOMED, atau `sts_sinkronisasi`.

Keadaan awal yang ditemukan saat audit:

- `mtr_radiologi` sudah ada (kode, nama, bidang, harga_umum, harga_bpjs,
  aktif) dan hanya diisi command `radiologi:impor`; tidak ada UI/transaksi.
- Modal rujukan radiologi di ERM hari ini memesan `PemeriksaanLab`
  berkategori `radiologi`, yang masuk ke `lab_permintaan` yang sama dan
  dipaksa melewati langkah spesimen + parameter lab. Untuk transaksi baru
  jalur ini ditinggalkan; data lama tidak dimigrasi.

## Keputusan pengguna

- Master pemeriksaan radiologi memakai **`mtr_radiologi` khusus**,
  bukan `PemeriksaanLab` kategori radiologi.
- Asal permintaan fase pertama: **rujukan ERM dan mandiri sekaligus**.
- Hasil radiologi berisi **temuan + kesimpulan + lampiran berkas**.
- Alur mirip lab penuh, tetapi **kasir tetap satu dengan laboratorium**
  (tidak ada kasir radiologi terpisah).

## Alur

```
Rujukan dokter (ERM) ─┐
Mandiri (pendaftaran) ─┴→ rad_permintaan (RD-YYYYMMDD-####, tarif snapshot)
    → antrean poli RAD (RAD-001, reset harian)
    → mulai proses (status diproses, petugas tercatat, antrean dilayani)
    → dokter radiologi mengisi hasil per detail: temuan + kesimpulan (+ lampiran)
    → kunci (wajib pengguna; hanya dari diproses; dokter radiologi terisi;
      semua detail punya temuan+kesimpulan) → selesai, terkunci permanen
    → tagihan jenis radiologi terbentuk → dibayar di kasir lab gabungan
    → cetak hasil (hanya setelah kunci, tercatat di log aktivitas)
```

Pembatalan memakai status, bukan hapus: rujukan/permintaan hanya bisa

dibatalkan saat status `menunggu` dan belum ada hasil/lampiran.

## Skema baru (satu migration per kelompok tabel, prefix `rad_`/`erm_`)

| Tabel | Isi kunci |
|---|---|
| `erm_rujukan_radiologi` | pemeriksaan_id, dokter_id (pengirim), catatan_klinis |
| `erm_rujukan_radiologi_detail` | rujukan_id, radiologi_id (`mtr_radiologi`) |
| `rad_permintaan` | no_permintaan `RD-…`, kunjungan_id, antrean_id, sumber (`rujukan`/`mandiri`), rujukan_radiologi_id nullable, dokter_id (radiolog), petugas_id, status (`menunggu`/`diproses`/`selesai`/`batal`), dikunci, dikunci_pada |
| `rad_permintaan_detail` | permintaan_id, radiologi_id, tarif (snapshot `harga_umum`) |
| `rad_hasil` | permintaan_detail_id unik, temuan (text), kesimpulan (text), diinput_oleh |
| `rad_lampiran` | permintaan_detail_id, path (disk privat), nama_asli, mime, ukuran, diunggah_oleh |

Poli baru berkode `RAD` ditambahkan ke seed awal.

## Komponen

Namespace transaksi baru `App\Models\Rad`, `App\Services\Rad`
(model + relasi, service mengikuti pola lab):

- `RadiologiService` — `mulaiProses`, `simpanHasil` (temuan+kesimpulan),
  `ubahDokter`, `kunci`, `tambahLampiran`/`hapusLampiran`. Semua mutasi
  `DB::transaction` + lock; kunci juga menyusun tagihan dan menyinkronkan
  status kunjungan seperti lab. Tanpa event SATUSEHAT.
- `RadiologiMandiriService` — meniru `LabMandiriService`: pasien lama/baru
  via NIK, kunjungan `radiologi_mandiri`, dokter radiologi wajib, antrean RAD.
- `NomorRadiologiService` — penghitung `RD-…` pada `sys_pengaturan`
  (kunci `no_permintaan_rad_terakhir`), meniru `NomorLabService`.
- `RujukanRadiologiService` (namespace Erm) — `buat`/`batalkan` meniru
  `RujukanLabService` tanpa langkah spesimen.
- `TagihanService::susunRadiologi` — meniru `susunLab`: tagihan jenis
  `radiologi` hanya terbentuk bila semua permintaan radiologi kunjungan
  terkunci; idempoten via referensi detail.

Controller (namespace `Master`, mengikuti controller lab existing):
`RadiologiAntreanController` (index/mulai/ubahDokter),
`RadiologiHasilController` (index/edit/update/kunci/cetak + lampiran
store/download/destroy), `RadiologiMandiriController`,
`RujukanRadiologiController` (store/batalkan/pratinjau), CRUD master
`RadiologiController` untuk `mtr_radiologi`.
`LabKasirController` diperluas menerima tagihan jenis `lab` **dan**
`radiologi` (menu/kode `lab.kasir` tidak berubah).

Endpoint/route mengikuti pola lab: `radiologi-antrean.*`,
`radiologi-hasil.*`, `radiologi-mandiri.*`, `rujukan-radiologi.*`,
`radiologi.*` (master), lampiran di bawah hasil.

## Status kunjungan

Status baru `radiologi` sejajar `lab`:

- Transisi poli: `diperiksa → lab | radiologi | farmasi`,
  `lab ↔ radiologi`, keduanya ke `farmasi`/`selesai`.
- `radiologi_mandiri`: `terdaftar → radiologi → selesai`.
- `targetSinkron`: permintaan radiologi belum terkunci atau tagihan
  radiologi belum lunas menahan kunjungan di status `radiologi`
  (dengan prioritas radiologi di atas lab bila keduanya tertunda).

## Lampiran

- Format: PDF, JPG, JPEG, PNG, DICOM (`.dcm`); maks 10 MB per berkas.
- Disimpan di disk privat (`radiologi`); unduhan hanya lewat route berizin
  (`rad.hasil,lihat`) dan tercatat `LogAktivitas`.
- Hanya boleh ditambah/dihapus sebelum hasil dikunci.
- Di halaman cetak lampiran tampil sebagai daftar nama berkas (tidak
  ditanam), karena DICOM/gambar besar tidak layak cetak.

## Menu dan hak akses

Baru: `rad.antrean`, `rad.hasil`, `pendaftaran.radiologi_mandiri`,
`master.radiologi`, `erm.rujukan_radiologi`. Kasir memakai kode existing
`lab.kasir`. Setelah `config/menu.php` berubah wajib `menu:sinkron` dan
hak awal diatur di `HakAksesAwalSeeder`.

## Bukan tujuan (di luar lingkup)

- Integrasi SATUSEHAT dalam bentuk apa pun (ImagingStudy/DiagnosticReport).
- Pemakaian `harga_bpjs` (BPJS/asuransi di luar lingkup, D43).
- Penampil DICOM, PACS, atau unggahan otomatis dari perangkat.
- Migrasi data transaksi radiologi lama berbasis kategori lab.
- Menggabungkan modul lab dan radiologi menjadi satu tabel permintaan.

## Fase pengerjaan

1. Master `mtr_radiologi`: CRUD + seed poli RAD + factory.
2. Migrasi/model transaksi + `NomorRadiologiService`.
3. Rujukan ERM radiologi (service, controller, modal SOAP, pratinjau, riwayat).
4. Inti hasil: mulai proses, simpan temuan+kesimpulan, kunci, tagihan, cetak.
5. Lampiran berkas.
6. Mandiri radiologi.
7. Status kunjungan radiologi + kasir gabungan + laporan radiologi.

Setiap fase: tes Pest (MySQL) untuk logika bisnisnya, Pint bersih,
satu commit di branch `fitur/radiologi`.
