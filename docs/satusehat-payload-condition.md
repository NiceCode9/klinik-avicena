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
| `code.coding` | ICD-10: `http://hl7.org/fhir/sid/icd-10`, kode dan nama dari `mtr_icd10`; `code.text` memakai nama diagnosis |
| `subject` | `Patient/{mtr_pasien.ihs_number}`, display nama pasien |
| `encounter` | `Encounter/{reg_kunjungan.ihs_encounter_id}`; fallback ke baris `Encounter arrived` yang berhasil |

Satu payload Condition hanya untuk satu kode ICD-10. Dua diagnosis = dua payload dengan `sub_kunci` berbeda (`diag-{id}`), keduanya menunggu Encounter `arrived` berhasil.

## Prasyarat

- `erm_diagnosis` dan `mtr_icd10.kode`/`nama_diagnosis` tersedia.
- Pasien punya IHS Number.
- Encounter `arrived` sudah berhasil dan `reg_kunjungan.ihs_encounter_id` terisi; jika kolom domain kosong, builder memakai baris `Encounter arrived` berhasil sebagai fallback.
- Jika salah satu kosong → `PrasyaratBelumLengkapException`, tanpa HTTP.

## Setelah berhasil

- Simpan `ihs_id` di `sts_sinkronisasi` dan `erm_diagnosis.ihs_condition_id`.
- Condition menjadi induk Encounter `finished`; listener Condition harus terdaftar sebelum listener Encounter finished agar Encounter menunggu semua diagnosis.

## TODO(verifikasi-resmi)

- **SNOMED parity diagnosis.** Contoh resmi Rawat Jalan bagian Diagnosis (Postman `12. Diagnosis`) memuat dua coding: ICD-10 **dan** SNOMED-CT (mis. A91 + `20927009`). `mtr_icd10` belum punya kolom pemetaan SNOMED, jadi implementasi ini hanya mengirim ICD-10. Jangan mengarang kode SNOMED. Verifikasi di sandbox apakah Condition ICD-10 saja diterima; jika wajib, tambahkan sumber mapping ICD-10→SNOMED ke master.
- `recorder`, `recordedDate`, `onsetDateTime`, `verificationStatus`, dan `stage.assessment` belum dikirim. Datanya sebagian tersedia (`erm_diagnosis.created_at`, dokter pemeriksa), tetapi sumber/aturan resmi untuk diagnosis kunjungan belum diverifikasi; jangan menebak.
- `Condition.code` untuk kondisi saat meninggalkan faskes memakai SNOMED/clinical-term; di luar diagnosis kunjungan (7A.5).
