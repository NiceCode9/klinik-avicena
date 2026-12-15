# Rancangan: Mapping SNOMED Spesimen Lab

Tanggal: 15 Desember 2026
Status: menunggu persetujuan pemilik proyek

## Maksud

Panel lab di aplikasi belum punya `kode_spesimen` SNOMED (0/47 terisi), padahal
`SpecimenPayloadBuilder` SATUSEHAT menolak spesimen tanpa kode SNOMED yang valid,
dan kode di panel adalah sumber snapshot `lab_spesimen` saat transaksi. Tujuannya:
semua panel terpetakan ke konsep specimen SNOMED yang benar menurut jenis
specimennya, dengan cara yang cepat, konsisten, dan bisa dikoreksi analis lab
sebelum diterapkan.

## Tujuan

- Setiap panel (47) punya `kode_spesimen` + `nama_spesimen` yang valid.
- Pemetaan per kelompok specimen (bukan per panel satu-satu), diterapkan massal
  lewat command dengan mode dry-run dan laporan.
- Picker field spesimen hanya menawarkan konsep specimen, bukan seluruh SNOMED.

## Di luar cakupan (dibahas nanti)

- Paritas SNOMED untuk Condition diagnosis (mapping ICD-10 → SNOMED).
- Nilai kualitatif sebagai `valueCodeableConcept` SNOMED di Observation.
- Pembuatan panel Urin Lengkap (konsepnya dicatat: Urine specimen `122575003`).

## Kendala

- Panduan resmi §10: `Specimen.type` memakai SNOMED ECL `< 123038009 |Specimen|`.
- Master `mtr_snomed` tidak punya hierarki/relasi parent, jadi keanggotaan
  ECL tidak bisa diverifikasi dari data. Penyaringan praktis yang tersedia:
  term mengandung kata "specimen" (616 konsep unik di DB).
- Builder hanya memvalidasi konsep ada di `mtr_snomed`; server SATUSEHAT adalah
  validator akhir (belum ada bukti sandbox).

## Pendekatan yang dipertimbangkan

1. **Manual per panel lewat picker** — 47 kali pemilihan. Aman dan eksplisit,
   tetapi lambat dan rawan tidak konsisten antar-panel sejenis.
2. **Dictionary massal per kelompok specimen + review UI** — tentukan ±6 jenis
   specimen sekali, terapkan ke semua panel dalam kelompoknya lewat command,
   lalu verifikasi di form panel. Cepat dan konsisten; salah tafsir jenis
   specimen akan menyebar ke satu kelompok, karena itu tabel usulan di bawah
   ini wajib dikoreksi analis lab sebelum apply.
3. **Turunan dari mapping LOINC** (kolom Spesimen di terminologi LOINC) —
   bergantung mapping LOINC panel selesai dulu, dan tetap butuh dictionary
   Indonesia → konsep SNOMED. Ditunda.

Dipilih: **2**, dengan penyaringan picker dari pendekatan yang sama.

## Rancangan

1. **Command `lab:petakan-spesimen [--dry-run]`** (service baru
   `PemetaanSpesimenService`):
   - Peta default per `bidang` panel + override per nama panel (tabel usulan).
   - Membersihkan/menulis `kode_spesimen` dan `nama_spesimen` (term konsep dari DB).
   - Dry-run mencetak tabel panel: kode lama → baru; tanpa dry-run menulis dalam
     satu transaksi. Idempoten (aman diulang).
   - Panel di luar peta dilaporkan dan tidak diubah.
2. **Picker khusus spesimen**: `TerminologiService` menerima sistem baru
   `specimen` = query `mtr_snomed` dengan term mengandung "specimen".
   Tombol Cari pada field `kode_spesimen` (form panel) memakai sistem itu.
   Rule `KodeTerminologi('specimen')` juga membatasi konsep yang sama untuk
   validasi simpan panel.
3. **Tidak ada perubahan skema** — kolom sudah ada; tidak ada migrasi.

## Tabel usulan per bidang (untuk koreksi analis lab)

| Bidang | Panel | Usulan specimen | Konsep |
|---|---|---|---|
| HEMATOLOGI | Darah Lengkap, Eosinofil, Gol. Darah ABO, HB, KPTT, PPT, Waktu Pembekuan (CT), Waktu Pendarahan (BT) | Blood specimen | `119297000` |
| HEMATOLOGI | Hapusan Darah | Peripheral blood specimen | `122551003` |
| ELEKTROLIT | Calcium, Chlorida, Kalium, Natrium | Serum specimen | `119364003` |
| FAAL GINJAL | Serum Creatinin, Ureum (BUN), Uric Acid | Serum specimen | `119364003` |
| TEST FUNGSI HATI | Albumin, Billirubin Total, Gamma GT, Globulin, Protein Total, SGOT, SGPT | Serum specimen | `119364003` |
| GULA DARAH | Glucosa 2 Jam PP, Glucosa Puasa, Sewaktu | Serum specimen | `119364003` |
| GULA DARAH | HbA-1C | Blood specimen (whole blood) | `119297000` |
| ENDOKRINOLOGI / HORMON | FT-4 (Free T-4), T3, T4, TF-3 (Free T-3), TSHS | Serum specimen | `119364003` |
| IMUNO SEROLOGI | ANA TEST, Hbs Ag, IGM SALMONELLA (Tubex TF), WIDAL | Serum specimen | `119364003` |
| LEMAK | Cholesterol HDL, Cholesterol LDL, Cholesterol Total, Lipid Total, Trigliserida | Serum specimen | `119364003` |
| PENANDA TUMOR | AFP, Ca-125, CEA, M.C.A., PSA | Serum specimen | `119364003` |
| FAECES | Faeces Lengkap | Stool specimen | `119339001` |
| (nanti) URIN | Urin Lengkap | Urine specimen | `122575003` |

Titik yang perlu konfirmasi analis: Serum vs Plasma untuk elektrolit,
Hapusan Darah (peripheral vs blood generic), HbA-1C (whole blood),
dan kelompok koagulasi KPTT/PPT (blood generic untuk saat ini).

## Verifikasi

- Tes command: dry-run tidak menulis; apply menulis peta di atas dan idempoten.
- Tes picker/validasi: sistem `specimen` hanya mengembalikan konsep specimen;
  `KodeTerminologi('specimen')` menolak konsep non-specimen.
- Setelah apply: semua panel terisi; builder Specimen lolos tahap kode
  (transaksi dummy tetap butuh LOINC dll.).
