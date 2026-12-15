# Payload Lab — ServiceRequest & Specimen (7C.1)

Sumber resmi (dibaca 10 Desember 2026, portal SATUSEHAT v7.25):

- ServiceRequest: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/service-request/>
- Specimen: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/specimen/>
- Rawat Jalan — Pemeriksaan Penunjang Laboratorium: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/>
- Postman resmi: `docs/postman/01. Pelayanan - Rawat Jalan.postman_collection.json` (folder `10. Pemeriksaan Penunjang / Laboratorium`)

## ServiceRequest

| Elemen | Isi |
|---|---|
| `identifier` | `http://sys-ids.kemkes.go.id/servicerequest/{organization_id}`, value id `lab_permintaan_detail` |
| `status` / `intent` / `priority` | `active` / `original-order` / `routine` |
| `category` | SNOMED `108252007` / `Laboratory procedure` |
| `code.coding` | LOINC `http://loinc.org`, kode `mtr_pemeriksaan_lab.kode_loinc`, display `nama_loinc`/`nama` |
| `code.text` | nama pemeriksaan |
| `subject` | `Patient/{ihs_number}`, display nama pasien |
| `encounter` | `Encounter/{reg_kunjungan.ihs_encounter_id}`; fallback ke baris Encounter arrived berhasil |
| `occurrenceDateTime` / `authoredOn` | waktu detail dibuat, UTC+00 |
| `requester` | `Practitioner/{ihs_practitioner_id}` dokter perujuk (`rujukan`) atau dokter lab (`mandiri`) |

Satu ServiceRequest untuk satu `lab_permintaan_detail` (satu kode pemeriksaan).

## Specimen

| Elemen | Isi |
|---|---|
| `identifier` | `http://sys-ids.kemkes.go.id/specimen/{organization_id}`, value id `lab_spesimen`, assigner Organization |
| `status` | `available` untuk spesimen `diambil`/`diterima` |
| `type` | SNOMED dari `lab_spesimen.kode_spesimen`, display `nama_spesimen` |
| `subject` | `Patient/{ihs_number}`, display nama pasien |
| `request` | semua `ServiceRequest/{ihs_id}` dari `lab_permintaan_detail` yang tertaut ke spesimen dan berhasil |
| `collection.collectedDateTime` | `lab_spesimen.waktu_pengambilan`, UTC+00 |
| `collection.collector` | `Practitioner/{ihs_practitioner_id}` dari user pengambil → `mtr_nakes`, bila ada |

Dependensi:

- ServiceRequest menunggu Encounter `arrived`.
- Specimen menunggu Encounter `arrived` dan semua ServiceRequest yang tertaut.
- `kode_spesimen` kosong/`UNSPECIFIED`/tidak ada sebagai `concept_id` di `mtr_snomed` → `PrasyaratBelumLengkapException`, tanpa HTTP.
- `kode_spesimen` panel dipetakan dari bidang panel lewat `php artisan lab:petakan-spesimen` (mode `--dry-run` untuk laporan); dictionary-nya mengikuti tabel usulan di `docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md`. Picker pada field spesimen dibatasi ke konsep SNOMED berterm "specimen", dan validasi simpan panel menolak konsep di luar itu.
- Spesimen `menunggu_diambil`/`ditolak` tidak dikirim.

## TODO(verifikasi-resmi)

- Kode KPTL pada `ServiceRequest.code.coding` belum dikirim karena belum ada mapping lokal ICD-9/KPTL.
- `Specimen.receivedTime`, `Specimen.extension:transportedTime`, `collection.method/bodySite/quantity/fastingStatus`, dan `processing` belum dikirim karena data lokal belum tersedia.
- `ServiceRequest.performer` belum dikirim karena belum ada penetapan nakes lab dengan IHS.
