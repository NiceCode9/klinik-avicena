# Usulan Pemetaan UCUM Parameter Lab

Tanggal: 15 Desember 2026
Status: **menunggu persetujuan** — belum ada nilai yang ditulis ke database.

Sumber: 48 parameter numerik di `mtr_parameter_lab` (turunan XLSX klinik).
UCUM adalah kode satuan standar yang dikirim ke SATUSEHAT pada
`Observation.valueQuantity.code` (system `http://unitsofmeasure.org`).
Kolom `satuan` di aplikasi tetap satuan tampil apa adanya; usulan ini hanya mengisi `satuan_ucum`.

## Pemetaan per satuan sumber

| Satuan sumber | Usulan UCUM | Status |
|---|---|---|
| `%` | `%` | Langsung |
| `/JAMII` | `mm/h` | Koreksi typo/format |
| `/cmm` | `/mm3` | Koreksi singkatan |
| `/lpb` | `/{hpf}` | Perlu konfirmasi analis |
| `/lpk` | `/{lpf}` | Perlu konfirmasi analis |
| `/mm3` | `/mm3` | Langsung |
| `U/L` | `U/L` | Langsung |
| `U/ml` | `U/mL` | Koreksi huruf |
| `UNITS` | `IU/mL (usulan)` | Perlu konfirmasi analis |
| `g/dL` | `g/dL` | Langsung |
| `mEq/L` | `meq/L` | Koreksi huruf |
| `mIU/L` | `mIU/L` | Langsung |
| `mMol/L` | `mmol/L` | Koreksi huruf |
| `mg/dL` | `mg/dL` | Langsung |
| `mg/dl` | `mg/dL` | Koreksi huruf |
| `mikrogram/dl` | `ug/dL` | Koreksi kata/simbol |
| `ng/dl` | `ng/dL` | Koreksi huruf |
| `ng/ml` | `ng/mL` | Koreksi huruf |
| `mg/dL` pada Lekosit | TBD `/uL` | Salah makna di sumber — nilai 4700–10300 itu hitung sel per µL, bukan mg/dL |
| `mg/dL` pada Globulin | TBD `g/dL` | Salah makna di sumber — nilai 0.3–3.6 itu g/dL |
| `U/L` pada Protein Total | TBD `g/dL` | Salah makna di sumber — nilai 6.6–8.7 itu g/dL |

## Usulan per parameter numerik

| Panel | Parameter | Satuan sumber | Usulan UCUM | Status |
|---|---|---|---|---|
| Calcium | Calcium | `mg/dl` | `mg/dL` | Koreksi huruf |
| Chlorida | Chlorida | `mMol/L` | `mmol/L` | Koreksi huruf |
| Kalium | Kalium | `mEq/L` | `meq/L` | Koreksi huruf |
| Natrium | Natrium | `mMol/L` | `mmol/L` | Koreksi huruf |
| FT-4 (Free T-4 ) | FT-4 ( Free T - 4 ) | `ng/dl` | `ng/dL` | Koreksi huruf |
| T3 | T3 | `ng/ml` | `ng/mL` | Koreksi huruf |
| T4 | T4 | `mikrogram/dl` | `ug/dL` | Koreksi kata/simbol |
| TSHS | TSHS | `mIU/L` | `mIU/L` | Langsung |
| Serum Creatinin | Serum Creatinin | `mg/dL` | `mg/dL` | Langsung |
| Ureum (BUN) | Ureum | `mg/dL` | `mg/dL` | Langsung |
| Uric Acid | Uric Acid | `mg/dL` | `mg/dL` | Langsung |
| Faeces Lengkap | Mikroskopis - Epithel | `/lpk` | `/{lpf}` | Perlu konfirmasi analis |
| Faeces Lengkap | Mikroskopis - Eritrosit | `/lpb` | `/{hpf}` | Perlu konfirmasi analis |
| Faeces Lengkap | Mikroskopis - Leukosit | `/lpb` | `/{hpf}` | Perlu konfirmasi analis |
| Glucosa 2 Jam PP | Glucosa 2 Jam PP | `mg/dL` | `mg/dL` | Langsung |
| Glucosa Puasa | Glucosa Puasa | `mg/dL` | `mg/dL` | Langsung |
| HbA-1C | HbA-1C | `%` | `%` | Langsung |
| Sewaktu | Sewaktu | `mg/dL` | `mg/dL` | Langsung |
| Darah Lengkap | Hemoglobin | `g/dL` | `g/dL` | Langsung |
| Darah Lengkap | Lekosit | `mg/dL` | `TBD: /uL setelah satuan sumber dikoreksi` | Salah makna di sumber (mg/dL tidak mungkin) |
| Darah Lengkap | Trombosit | `/mm3` | `/mm3` | Langsung |
| Darah Lengkap | HCT | `%` | `%` | Langsung |
| Darah Lengkap | LED | `/JAMII` | `mm/h` | Koreksi typo/format |
| Darah Lengkap | HITUNG JENIS - Eosinofil | `%` | `%` | Langsung |
| Darah Lengkap | HITUNG JENIS - Basofil | `%` | `%` | Langsung |
| Darah Lengkap | HITUNG JENIS - Neutrofil | `%` | `%` | Langsung |
| Darah Lengkap | HITUNG JENIS - Limfosit | `%` | `%` | Langsung |
| Darah Lengkap | HITUNG JENIS - Monosit | `%` | `%` | Langsung |
| Eosinofil | Eosinofiil | `/cmm` | `/mm3` | Koreksi singkatan |
| HB | Hemoglobin | `g/dL` | `g/dL` | Langsung |
| ANA TEST | ANA TEST | `UNITS` | `IU/mL (usulan)` | Perlu konfirmasi analis |
| Cholesterol HDL | HDL Cholesterol | `mg/dL` | `mg/dL` | Langsung |
| Cholesterol LDL | LDL Cholesterol | `mg/dL` | `mg/dL` | Langsung |
| Cholesterol Total | Cholesterol Total | `mg/dL` | `mg/dL` | Langsung |
| Lipid Total | Lipid Total | `mg/dL` | `mg/dL` | Langsung |
| Trigliserida | Trigliserida | `mg/dL` | `mg/dL` | Langsung |
| AFP | AFP | `ng/dl` | `ng/dL` | Koreksi huruf |
| Ca-125 | Ca-125 | `U/ml` | `U/mL` | Koreksi huruf |
| PSA | PSA | `ng/dl` | `ng/dL` | Koreksi huruf |
| Albumin | Albumin | `g/dL` | `g/dL` | Langsung |
| Billirubin Total | Billirubin Total | `mg/dL` | `mg/dL` | Langsung |
| Billirubin Total | Billirubin Direct | `mg/dL` | `mg/dL` | Langsung |
| Billirubin Total | Billirubin Indirect | `mg/dL` | `mg/dL` | Langsung |
| Gamma GT | Gamma GT | `U/L` | `U/L` | Langsung |
| Globulin | Globulin | `mg/dL` | `TBD: g/dL setelah satuan sumber dikoreksi` | Salah makna di sumber (mg/dL tidak mungkin) |
| Protein Total | Protein Total | `U/L` | `TBD: g/dL setelah satuan sumber dikoreksi` | Salah makna di sumber (U/L tidak mungkin) |
| SGOT | SGOT | `U/L` | `U/L` | Langsung |
| SGPT | SGPT | `U/L` | `U/L` | Langsung |

## Langkah setelah disetujui

1. Tandai baris berstatus "Perlu konfirmasi analis" dan "Salah makna di sumber" —
   tiga satuan salah makna harus diperbaiki klien di XLSX sumber terlebih dahulu,
   `/lpk`//`/lpb` dan `UNITS` menunggu jawaban analis.
2. Terapkan usulan yang disetujui ke `mtr_parameter_lab.satuan_ucum`
   (massal via script/command atau satu per satu di menu Parameter Lab).
3. Bangun ulang `docs/csvdata/navicat_lab_import.sql` agar memuat UCUM terisi.
4. Builder SATUSEHAT mensyaratkan UCUM untuk semua parameter numerik —
   alur lab belum bisa dikirim sebelum langkah 2 selesai untuk parameter terkait.
