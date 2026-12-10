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

## 7C.3 TTV

Sumber kode: Postman Rawat Jalan TTV/Antropometri, ditambah LOINC vital signs untuk ukuran yang tidak ada di contoh.

| `sub_kunci` | LOINC | Display | UCUM |
|---|---|---|---|
| `tekanan_darah` | `85354-9` panel, komponen `8480-6`/`8462-4` | Blood pressure panel | `mm[Hg]` |
| `nadi` | `8867-4` | Heart rate | `{beats}/min` |
| `frekuensi_napas` | `9279-1` | Respiratory rate | `/min` |
| `suhu` | `8310-5` | Body temperature | `Cel` |
| `berat_badan` | `29463-7` | Body weight | `kg` |
| `tinggi_badan` | `8302-2` | Body height | `cm` |
| `saturasi_oksigen` | `59408-5` | Oxygen saturation in Arterial blood by Pulse oximetry | `%` |
| `gula_darah` | `2339-0` | Glucose [Mass/volume] in Blood | `mg/dL` |
| `skala_nyeri` | `72514-3` | Pain severity - 0-10 verbal numeric rating [Score] - Reported | `{score}` |

- Satu Observation per ukuran; tekanan darah satu panel dengan dua komponen.
- Nilai kosong dilewati; sub_kunci dipakai untuk idempotensi.
- Induk: Encounter `arrived`.
- Performer: perawat pengambil TTV (`reg_ttv.perawat_id` → `mtr_nakes`), bila IHS tersedia.

## TODO(verifikasi-resmi)

- Contoh Postman mengirim TD sistolik/diastolik sebagai dua Observation terpisah, sedangkan rancangan proyek memakai satu panel `85354-9` + komponen. Verifikasi di sandbox.
- Hasil kualitatif dikirim sebagai `valueString`; contoh resmi memakai `valueCodeableConcept` SNOMED. Belum ada mapping nilai kualitatif → SNOMED di master.
- `performer` Organization dan `dataAbsentReason` belum dikirim.
