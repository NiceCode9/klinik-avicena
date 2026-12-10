# Payload Observation — Hasil Lab (7C.2)

Sumber resmi (dibaca 10 Desember 2026, portal SATUSEHAT v7.25):

- Observation: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/observation/>
- Rawat Jalan — Pemeriksaan Penunjang Laboratorium: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/>
- Postman resmi: `docs/postman/01. Pelayanan - Rawat Jalan.postman_collection.json` (folder `10. Pemeriksaan Penunjang / Laboratorium`)

## Elemen hasil lab

| Elemen | Isi |
|---|---|
| `identifier` | `http://sys-ids.kemkes.go.id/observation/{organization_id}`, value id `lab_hasil` |
| `status` | `final` |
| `category` | `laboratory` / `Laboratory`, system `http://terminology.hl7.org/CodeSystem/observation-category` |
| `code.coding` | LOINC dari `mtr_parameter_lab.kode_loinc`, display `nama_loinc`/`nama_parameter` |
| `subject` | `Patient/{ihs_number}`, display nama pasien |
| `encounter` | `Encounter/{reg_kunjungan.ihs_encounter_id}` |
| `effectiveDateTime` / `issued` | `lab_permintaan.dikunci_pada` atau waktu hasil, UTC+00 |
| `performer` | `Practitioner/{ihs_practitioner_id}` dokter lab, bila ada |
| `basedOn` | `ServiceRequest/{ihs_id}` untuk `lab_permintaan_detail` |
| `specimen` | `Specimen/{ihs_id}` bila detail tertaut spesimen |
| `valueQuantity` | hasil numerik: `value`, `unit`, UCUM `code` dari `mtr_parameter_lab.satuan_ucum` |
| `valueString` | hasil kualitatif (belum ada mapping SNOMED lokal) |
| `interpretation` | `normal → N/Normal`, `rendah → L/Low`, `tinggi → H/High`, `kritis → AA/Critical abnormal` |
| `referenceRange.text` | snapshot `lab_hasil.nilai_rujukan` |

Satu Observation per baris `lab_hasil`. `sub_kunci` = id `lab_hasil`.

## Dependensi

- Encounter harus berhasil.
- ServiceRequest detail harus berhasil.
- Specimen harus berhasil bila detail punya `spesimen_id`.
- Parameter tanpa LOINC/UCUM (numerik) atau nilai kosong → gagal permanen, tanpa HTTP.

## TODO(verifikasi-resmi)

- Hasil kualitatif dikirim sebagai `valueString`; contoh resmi memakai `valueCodeableConcept` SNOMED. Belum ada mapping nilai kualitatif → SNOMED di master.
- `performer` Organization dan `dataAbsentReason` belum dikirim.
- 7C.3 TTV akan memakai builder Observation terpisah dengan kategori `vital-signs` dan konstanta LOINC/UCUM di `config/satusehat.php`.
