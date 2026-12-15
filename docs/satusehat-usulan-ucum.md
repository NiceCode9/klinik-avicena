# Usulan Mapping UCUM Parameter Lab

Tanggal: 15 Desember 2026
Status: **disetujui dan diterapkan 15 Desember 2026** via `php artisan lab:petakan-ucum` (44 dari 48 parameter numerik terisi; Lekosit dan 3 parameter mikroskopis faeces dilewati sesuai catatan di bawah).

Kolom `satuan` di aplikasi adalah satuan tampil apa adanya dari XLSX klinik.
Kolom `satuan_ucum` adalah kode UCUM (case-sensitive) yang dikirim ke SATUSEHAT
pada `Observation.valueQuantity.code`. Tabel di bawah mengusulkan isi `satuan_ucum`
untuk 48 parameter numerik berdasarkan satuan tampilnya.

## Ringkasan keputusan per satuan

| Satuan di DB | Usulan UCUM | Status |
|---|---|---|
| `%` | `%` | Valid langsung |
| `/JAMII` | `mm/h` | Perlu koreksi satuan dulu (typo /JAMII) |
| `/cmm` | `/mm3` | Perlu koreksi satuan dulu (typo /cmm) |
| `/lpb` | `—` | Perlu keputusan (tidak ada UCUM setara) |
| `/lpk` | `—` | Perlu keputusan (tidak ada UCUM setara) |
| `/mm3` | `/mm3` | Valid langsung |
| `U/L` | `U/L` | Valid langsung |
| `U/ml` | `U/mL` | Normalisasi kapitalisasi |
| `UNITS` | `IU/mL?` | Perlu konfirmasi analis (tergantung kit/metode) |
| `g/dL` | `g/dL` | Valid langsung |
| `mEq/L` | `mEq/L` | Valid langsung |
| `mIU/L` | `mIU/L` | Valid langsung |
| `mMol/L` | `mmol/L` | Normalisasi kapitalisasi |
| `mg/dL` | `mg/dL` | Valid langsung |
| `mg/dl` | `mg/dL` | Normalisasi kapitalisasi |
| `mikrogram/dl` | `ug/dL` | Normalisasi kata ke simbol |
| `ng/dl` | `ng/dL` | Normalisasi kapitalisasi |
| `ng/ml` | `ng/mL` | Normalisasi kapitalisasi |

## Usulan per parameter numerik

| Parameter | Bidang | Panel | Satuan DB | Usulan UCUM | Status |
|---|---|---|---|---|---|
| Eosinofiil | HEMATOLOGI | Eosinofil | `/cmm` | `/mm3` | Perlu koreksi satuan dulu (typo /cmm) |
| LED | HEMATOLOGI | Darah Lengkap | `/JAMII` | `mm/h` | Perlu koreksi satuan dulu (typo /JAMII) |
| Mikroskopis - Eritrosit | FAECES | Faeces Lengkap | `/lpb` | `—` | Perlu keputusan (tidak ada UCUM setara) |
| Mikroskopis - Leukosit | FAECES | Faeces Lengkap | `/lpb` | `—` | Perlu keputusan (tidak ada UCUM setara) |
| Mikroskopis - Epithel | FAECES | Faeces Lengkap | `/lpk` | `—` | Perlu keputusan (tidak ada UCUM setara) |
| Trombosit | HEMATOLOGI | Darah Lengkap | `/mm3` | `/mm3` | Valid langsung |
| HbA-1C | GULA DARAH | HbA-1C | `%` | `%` | Valid langsung |
| HCT | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| HITUNG JENIS - Basofil | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| HITUNG JENIS - Eosinofil | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| HITUNG JENIS - Limfosit | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| HITUNG JENIS - Monosit | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| HITUNG JENIS - Neutrofil | HEMATOLOGI | Darah Lengkap | `%` | `%` | Valid langsung |
| Albumin | TEST FUNGSI HATI | Albumin | `g/dL` | `g/dL` | Valid langsung |
| Hemoglobin | HEMATOLOGI | HB | `g/dL` | `g/dL` | Valid langsung |
| Hemoglobin | HEMATOLOGI | Darah Lengkap | `g/dL` | `g/dL` | Valid langsung |
| Kalium | ELEKTROLIT | Kalium | `mEq/L` | `mEq/L` | Valid langsung |
| Billirubin Direct | TEST FUNGSI HATI | Billirubin Total | `mg/dL` | `mg/dL` | Valid langsung |
| Billirubin Indirect | TEST FUNGSI HATI | Billirubin Total | `mg/dL` | `mg/dL` | Valid langsung |
| Billirubin Total | TEST FUNGSI HATI | Billirubin Total | `mg/dL` | `mg/dL` | Valid langsung |
| Calcium | ELEKTROLIT | Calcium | `mg/dl` | `mg/dL` | Normalisasi kapitalisasi |
| Cholesterol Total | LEMAK | Cholesterol Total | `mg/dL` | `mg/dL` | Valid langsung |
| Globulin | TEST FUNGSI HATI | Globulin | `mg/dL` | `g/dL` | Koreksi satuan bersamaan (sekarang tertulis mg/dL, nilai skala g/dL) |
| Glucosa 2 Jam PP | GULA DARAH | Glucosa 2 Jam PP | `mg/dL` | `mg/dL` | Valid langsung |
| Glucosa Puasa | GULA DARAH | Glucosa Puasa | `mg/dL` | `mg/dL` | Valid langsung |
| HDL Cholesterol | LEMAK | Cholesterol HDL | `mg/dL` | `mg/dL` | Valid langsung |
| LDL Cholesterol | LEMAK | Cholesterol LDL | `mg/dL` | `mg/dL` | Valid langsung |
| Lekosit | HEMATOLOGI | Darah Lengkap | `mg/dL` | `— (tunda)` | Satuan salah: nilai 4700–10300 berlabel mg/dL; perbaiki ke /uL dulu |
| Lipid Total | LEMAK | Lipid Total | `mg/dL` | `mg/dL` | Valid langsung |
| Serum Creatinin | FAAL GINJAL | Serum Creatinin | `mg/dL` | `mg/dL` | Valid langsung |
| Sewaktu | GULA DARAH | Sewaktu | `mg/dL` | `mg/dL` | Valid langsung |
| Trigliserida | LEMAK | Trigliserida | `mg/dL` | `mg/dL` | Valid langsung |
| Ureum | FAAL GINJAL | Ureum (BUN) | `mg/dL` | `mg/dL` | Valid langsung |
| Uric Acid | FAAL GINJAL | Uric Acid | `mg/dL` | `mg/dL` | Valid langsung |
| T4 | ENDOKRINOLOGI / HORMON | T4 | `mikrogram/dl` | `ug/dL` | Normalisasi kata ke simbol |
| TSHS | ENDOKRINOLOGI / HORMON | TSHS | `mIU/L` | `mIU/L` | Valid langsung |
| Chlorida | ELEKTROLIT | Chlorida | `mMol/L` | `mmol/L` | Normalisasi kapitalisasi |
| Natrium | ELEKTROLIT | Natrium | `mMol/L` | `mmol/L` | Normalisasi kapitalisasi |
| AFP | PENANDA TUMOR | AFP | `ng/dl` | `ng/dL` | Normalisasi kapitalisasi |
| FT-4 ( Free T - 4 ) | ENDOKRINOLOGI / HORMON | FT-4 (Free T-4 ) | `ng/dl` | `ng/dL` | Normalisasi kapitalisasi |
| PSA | PENANDA TUMOR | PSA | `ng/dl` | `ng/dL` | Normalisasi kapitalisasi |
| T3 | ENDOKRINOLOGI / HORMON | T3 | `ng/ml` | `ng/mL` | Normalisasi kapitalisasi |
| Gamma GT | TEST FUNGSI HATI | Gamma GT | `U/L` | `U/L` | Valid langsung |
| Protein Total | TEST FUNGSI HATI | Protein Total | `U/L` | `g/dL` | Koreksi satuan bersamaan (sekarang tertulis U/L, nilai skala g/dL) |
| SGOT | TEST FUNGSI HATI | SGOT | `U/L` | `U/L` | Valid langsung |
| SGPT | TEST FUNGSI HATI | SGPT | `U/L` | `U/L` | Valid langsung |
| Ca-125 | PENANDA TUMOR | Ca-125 | `U/ml` | `U/mL` | Normalisasi kapitalisasi |
| ANA TEST | IMUNO SEROLOGI | ANA TEST | `UNITS` | `IU/mL?` | Perlu konfirmasi analis (tergantung kit/metode) |

## Catatan khusus

- Lekosit, Globulin, Protein Total: UCUM mengikuti satuan yang benar secara klinis, bukan yang tertulis — satuan tampilnya perlu diperbaiki di XLSX klinik dulu, lalu master diregenerasi.
- Faeces Lengkap (Epithel `/lpk`, Eritrosit/Leukosit `/lpb`): tidak ada UCUM setara untuk hitung per lapang pandang. Pilihan: biarkan tanpa UCUM (Observation numeriknya akan gagal prasyarat di builder), ubah parameter menjadi kualitatif, atau gunakan kode anotasi — keputusan analis.
- ANA TEST (`UNITS`): nilai UCUM bergantung kit/metode assay; jangan ditebak.
- LED (`/JAMII`) dan Eosinofil absolut (`/cmm`): typo di sumber; usulan mengikuti koreksi satuannya.

## Penerapan

Diterapkan massal ke `satuan_ucum` lewat `php artisan lab:petakan-ucum`
(mode `--dry-run` untuk laporan) — 44 parameter diperbarui, termasuk koreksi
satuan tampil LED (`mm/jam`), Globulin dan Protein Total (`g/dL`), dan
Eosinofil absolut (`/mm3`). Dilewati: Lekosit (satuan salah di sumber) dan
3 parameter mikroskopis faeces (`/lpk`, `/lpb`). `docs/csvdata/navicat_lab_import.sql`
sudah dibangun ulang dari hasil ini. Parameter kualitatif (30) tidak butuh UCUM
dan tidak ada di tabel ini.
