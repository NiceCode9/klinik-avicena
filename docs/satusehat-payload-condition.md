# Payload Condition — Diagnosis (7A.5)

Sumber resmi (dibaca 10 Desember 2026, portal SATUSEHAT v7.25):

- FHIR Condition: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/condition/>
- Rawat Jalan — Diagnosis: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/>
- Postman resmi: `docs/postman/00. FHIR Resource - Contoh Penggunaan.postman_collection.json` (Condition — Diagnosis)

## Elemen

| Elemen | Isi |
|---|---|
| `resourceType` | `Condition` |
| `identifier` | sistem `http://sys-ids.kemkes.go.id/condition/{organization_id}`, value id `erm_diagnosis` (identifier lokal) |
| `clinicalStatus` | `active` / `Active`, system `http://terminology.hl7.org/CodeSystem/condition-clinical` |
| `category` | `encounter-diagnosis` / `Encounter Diagnosis`, system `http://terminology.hl7.org/CodeSystem/condition-category` |
| `code.coding` | ICD-10: `http://hl7.org/fhir/sid/icd-10`, kode dan nama dari `mtr_icd10` |
| `subject` | `Patient/{mtr_pasien.ihs_number}`, display nama pasien |
| `encounter` | `Encounter/{reg_kunjungan.ihs_encounter_id}` |

Satu payload Condition hanya untuk satu kode ICD-10. Dua diagnosis = dua payload dengan `sub_kunci` berbeda (`diag-{id}`), keduanya menunggu Encounter `arrived` berhasil.

## Prasyarat

- `erm_diagnosis` dan `mtr_icd10.kode`/`nama_diagnosis` tersedia.
- Pasien punya IHS Number.
- Encounter `arrived` sudah berhasil dan `reg_kunjungan.ihs_encounter_id` terisi.
- Jika salah satu kosong → `PrasyaratBelumLengkapException`, tanpa HTTP.

## Setelah berhasil

- Simpan `ihs_id` di `sts_sinkronisasi` dan `erm_diagnosis.ihs_condition_id`.
- Condition menjadi induk Encounter `finished`; listener Condition harus terdaftar sebelum listener Encounter finished agar Encounter menunggu semua diagnosis.

## TODO(verifikasi-resmi)

- `recorder`, `recordedDate`, dan `verificationStatus` tidak dikirim karena tidak ada di contoh Postman diagnosis dan belum ada data lokal yang jelas.
- `Condition.code` untuk kondisi saat meninggalkan faskes memakai SNOMED/clinical-term; di luar diagnosis kunjungan (7A.5).
