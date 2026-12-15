# Gap SATUSEHAT: Panduan Resmi vs Implementasi Aplikasi

Tanggal: 13 Desember 2026.

> **Pembaruan 13 Des 2026:** `mtr_terminologi` sudah dipisah menjadi `mtr_loinc_lab`
> (2.149 baris dari `smis_ss_laboratory.csv`, termasuk 162 examination) dan `mtr_snomed`
> (541.157 sinonim dari `smis_ss_snomed.csv`) lewat migrasi `2026_12_13_211428`.
> Rujukan ke `mtr_terminologi` di §3–§5 dokumen ini adalah potret sebelum pemisahan.
Status: **belum ada satu pun transaksi klinis yang teruji ke sandbox/production**.
Yang sudah terbukti berjalan: penarikan Organization dan Location (di lingkungan server
pemilik); di database lokal pengembangan yang diperiksa pada tanggal ini penarikan itu
belum membekas (lihat §3). Seluruh klaim "sesuai panduan" di dokumen `satusehat-payload-*.md`
berarti *sesuai bacaan dokumen*, bukan *terbukti diterima server*.

Sumber resmi dibaca 13 Desember 2026: 46 URL unik di `docs/satusehat-referensi.md`
(daftar lengkap di Lampiran). Portal SATUSEHAT, environment yang dicontohkan: sandbox.

## 1. Inti panduan resmi (ringkasan yang wajib diingat)

### Endpoint dan autentikasi

- Sandbox: OAuth `https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1`,
  FHIR `https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1`.
  Production: `https://api-satusehat.kemkes.go.id/oauth2/v1` dan `/fhir-r4/v1`.
- Token: `POST {oauth}/accesstoken?grant_type=client_credentials`,
  header `Content-Type: application/x-www-form-urlencoded`, body `client_id` + `client_secret`.
  Respons dipakai: `access_token`, `token_type=BearerToken`, `expires_in` (detik), `issued_at`.
  Satu client_id/client_secret hanya untuk satu Organization ID. Galat 4xx berupa
  `OperationOutcome`. Header tiap request FHIR: `Authorization: Bearer <access_token>`
  (wajib), `Content-Type` wajib pada detail/write.

### Pola operasi katalog ReST API

Prerequisites (Organization, Location, Practitioner, Patient) dan interoperabilitas
(Encounter, Condition, Observation, Composition, ServiceRequest, Specimen) berpola sama:
`GET` search, `GET /:id`, `POST`, `PUT /:id`, `PATCH /:id`; respons 2xx/4xx JSON,
5xx `text/plain`. Pengecualian: **Patient tanpa PUT** (POST create + PATCH),
**Practitioner hanya GET**. Isi body dirujuk ke Postman resmi dan Panduan Interoperabilitas.

Parameter pencarian resmi:

| Resource | Parameter |
|---|---|
| Patient | `?identifier=https://fhir.kemkes.go.id/id/nik\|<nik>`; `?name+?birthdate+?nik`; `?name+?birthdate+?gender`; bayi baru lahir `?identifier=https://fhir.kemkes.go.id/id/nik-ibu\|<nik-ibu>` |
| Practitioner | `?identifier=…/id/nik\|<nik>`; `?name+?birthdate+?gender` |
| Location | `?identifier=http://sys-ids.kemkes.go.id/location/<id-induk>\|<id-lokal>`; `?name`; `?organization=<uuid>` |
| Encounter / Condition / Observation / Composition / ServiceRequest / Specimen | `?subject`, `?encounter` (sesuai resource) |

Catatan: detail Patient/Practitioner di katalog tertulis `Patient:id` (tanpa `/`) —
kemungkinan salah ketik dokumen resmi. Dua URL Observation di `satusehat-referensi.md`
tertulis `http://`, bukan `https://`.

### Validasi server

Alur: API Gateway → FHIR Processor (validasi terminologi) → FHIR Server.
Galat 4xx: `OperationOutcome` dengan `issue.severity`, `issue.code`
(`duplicate`/`format`/`value`), `issue.details`, `issue.expression`.
Daftar galat resmi: *Found duplicate resource* (payload **tidak boleh dikirim lebih dari
satu kali**), *Code not found*, *Invalid date time format*
(`YYYY-MM-DDThh:mm:ss+00:00`, waktu wajib UTC+00: WIB−7, WITA−8, WIT−9; tanggal tidak
boleh kurang dari 3 Juni 2014), *Invalid date time value*, *Reference is mandatory*,
*Invalid Coding System*, *Element not found* (elemen `*` wajib hilang), *Invalid identifier
System*, *Integer formated as a string*, *Text is empty*, PATCH Location mengikuti
Postman publik terbaru. Kamus Rule Number: dokumen unduhan; salinan lokalnya ada di
`docs/csvdata/Dokumen Kamus Rule Number (Error Code) - V2.0.csv`.

### Tanda `*` dan `?`

`*elemen` = wajib selalu ada; `?elemen` = wajib bila kondisi tertentu terpenuhi.
Di halaman FHIR Resources, `*` adalah level profil dan dinyatakan disesuaikan lagi per
Panduan Interoperabilitas per use case. Yang otoritatif untuk rawat jalan adalah daftar
`*` per seksi di Panduan Resume Medis Rawat Jalan (§2–29), bukan `*` di halaman FHIR.
Halaman FHIR Resources tetap berguna sebagai katalog elemen per resource:
Organization 32 elemen, Location 39, Practitioner 28, Patient 54, Encounter 58,
Condition 44, Observation 79, Composition 45, ServiceRequest 51, Specimen 48.

### Panduan RME Rawat Jalan (§1–29) — poin yang relevan dengan cakupan kita

- **§1 Pendaftaran Pasien**: `patient-ihs-number` dari Master Patient Index (MPI) via GET.
- **§2 Encounter**: `identifier.system=http://sys-ids.kemkes.go.id/encounter/{organization_id}`;
  status awal `arrived`/`in-progress`; kelas `AMB`; `serviceType` dari Lampiran Standar
  Terminologi; `location` → Location; diagnosis baru di PUT `finished` (§28).
  Extension `Location.extension.serviceClass` bersistem
  `http://terminology.kemkes.go.id/CodeSystem/locationServiceClass-Outpatient`.
- **§3 Anamnesis** (di luar cakupan kita): Condition keluhan utama
  (kategori Kemkes `chief-complaint`, SNOMED ECL `<404684003`, `Encounter.diagnosis.use=CC`
  saat PUT finished), keluhan penyerta (`problem-list-item`), riwayat penyakit pribadi
  (`previous-condition`, clinicalStatus active/inactive), FamilyMemberHistory,
  AllergyIntolerance, MedicationStatement.
- **§4 Pemeriksaan Fisik**: TTV kategori `vital-signs` — denyut jantung LOINC `8867-4`
  (unit `beats/min`, UCUM code `/min`), pernapasan `9279-1`, **tekanan darah dua
  Observation terpisah** `8480-6`/`8462-4` (`mm[Hg]`), suhu `8310-5` (`Cel`).
  Tingkat kesadaran `67775-7` kategori `exam` dengan nilai SNOMED AVPU.
  Head-to-toe kategori `exam`, LOINC narasi per organ (kepala `10199-8`, mata `10197-2`, dst).
  LOINC BB/TB/SpO2/gula darah/skala nyeri kita **tidak ada** di Tabel 5 resmi §4.
- **§10 Laboratorium**: skema resmi 5 resource per pemeriksaan tunggal —
  ServiceRequest + Specimen + **Substance** + Observation + **DiagnosticReport**.
  SR: kategori SNOMED `108252007`, `code` LOINC **dan** coding KPTL
  (`http://terminology.kemkes.go.id/CodeSystem/kptl`), priority `stat`/`routine`
  (= CITO/non-CITO), `*performer` wajib, `*requester` Practitioner.
  Specimen: type SNOMED ECL `<123038009 |Specimen|`, status puasa
  `collection.fastingStatusCodeableConcept` (v2-0916: `F`/`NF`) + Procedure pendukung.
  Observation: `*performer` dan `*value[x]` wajib; hasil kualitatif memakai
  `valueCodeableConcept` SNOMED pada contoh resmi.
- **§13 Diagnosis**: satu payload Condition = satu diagnosis; kode dilaporkan dengan
  **ICD-10 dan padanan SNOMED-CT** (dua coding). Wajib §13 hanya
  `*Condition.code`, `*Condition.subject`, `*Condition.encounter`.
- **§24–25 Rencana tindak lanjut & instruksi rujuk**: ServiceRequest
  (`code/encounter/intent/status/subject` wajib; rujuk memakai `locationCode`).
- **§26 Kondisi saat meninggalkan RS**: Condition SNOMED (mis. stabil/tidak stabil).
- **§27 Cara keluar (Tabel 34)**: `home`/Home (pulang atas persetujuan dokter),
  `aadvice`/Left against advice (pulang atas permintaan sendiri),
  `oth`/Other + `text` (lain-lain). Sistem:
  `http://terminology.hl7.org/CodeSystem/discharge-disposition`.
- **§28 Pembaharuan kunjungan**: PUT finished **wajib menyertakan `Encounter.id`**
  balikan SATUSEHAT, sambil melengkapi diagnosis, periode selesai, lama perawatan
  (menit), kondisi meninggalkan RS, rencana tindak lanjut, cara keluar.
- **§29 Resume medis (Composition)**: type LOINC `88645-7`, category `LP173421-1`;
  13 section resmi — 1 Anamnesis `TK000003` (sub: keluhan utama `10154-3`, keluhan
  penyerta `11450-4`, alergi `48765-2`, riwayat pribadi sekarang `10164-2`/terdahulu
  `11348-0`, riwayat keluarga `10157-6`, riwayat pengobatan `10160-0`),
  2 Pemeriksaan Fisik `TK000007` (TTV `8716-3`, head-to-toe `10187-3`),
  3 Pemeriksaan Fungsional `47420-5`, 4 Perencanaan Perawatan `18776-5`,
  5 Penunjang `TK000009` (lab `11502-2`, radiologi `18782-3`),
  6 Diagnosis `TK000004` (awal `42347-5`, akhir `78375-3`),
  7 Tindakan `TK000005`, 8 Farmasi `TK000013` (obat saat kunjungan `42346-7`,
  obat pulang `75311-1`), 9 Diet `42344-2`/`61144-2`, 10 Edukasi `34895-3`,
  11 Kondisi Meninggalkan RS `10184-0`, 12 Rencana Tindak Lanjut `8653-8`,
  13 Perjalanan Kunjungan `8648-8`. Pada daftar pemetaan §29,
  `*Composition.relatesTo[i].code` bertanda wajib.
- Seksi lain (resource + elemen wajibnya sudah terpetakan, tabel terminologi belum
  diitemisasi): §5 fungsional (Observation), §6 perjalanan penyakit & §12 rasional
  klinis & §23 prognosis (ClinicalImpression), §7 Goal, §8–9 CarePlan,
  §11 radiologi (DICOM → NIDR, ImagingStudy + DiagnosticReport), §14 RiskAssessment,
  §15 Procedure, §16 Medication+MedicationRequest (kode KFA), §17 QuestionnaireResponse,
  §18 MedicationDispense, §19 MedicationAdministration, §20 NutritionOrder,
  §21 edukasi (Procedure), §22 Device family.

### Master Data

- **MPI**: API Dukcapil tidak lagi bisa autofill; IHS Number adalah identifier nasional.
  Pasien ber-NIK — data minimum: `*identifier` (NIK), `*name`, `*birthDate`, `*gender`,
  `*address` + `*address-extension` kode wilayah Kemendagri (province/city/district/
  village/rt/rw). Alur: GET by NIK/IHS → bila tidak ditemukan **POST create Patient**
  (diverifikasi Dukcapil: NIK+nama+tgl lahir+gender+kode wilayah; beda = error per elemen)
  → PATCH memakai data existing untuk validasi. Pasien **tanpa NIK**: hanya GET —
  search nama (similar-case, minimal 3 karakter) + `birthDate` exact + `gender`;
  alamat di respons ter-masking; `multipleBirthInteger` untuk kembar.
- **Master Wilayah**: API terpisah di `/masterdata/v1|v2` (bukan fhir-r4):
  v1 berbasis `codes` (`provinces?codes`, `cities?province_codes&codes`,
  `districts?city_codes&codes`, `sub-districts?district_codes&codes`);
  v2 ter-pagination (`current_page`, `next`, `prev`, `*_codes`, `codes`).
  Kode wilayah acuan Kemendagri.

## 2. Status implementasi di aplikasi

Cakupan berjalan (D33 + D51): Encounter, Condition diagnosis, Observation TTV,
Observation lab, ServiceRequest lab, Specimen lab, Composition (parsial), pencarian IHS
Patient/Practitioner/Location, sync Organization/Location (GET only, D55).

Komponen utama:

| Komponen | Lokasi |
|---|---|
| Konfigurasi, endpoint, mapping cara keluar & TTV | `config/satusehat.php` |
| Token (cache lock, buffer 60 dtk, refresh-satu-kali setelah 401) | `app/Services/SatuSehat/TokenSatuSehatService.php` |
| HTTP client (get/post/put, klasifikasi `HasilKirim`) | `app/Services/SatuSehat/HttpSatuSehatClient.php` |
| Pencarian IHS (Patient/Practitioner/verifikasi Location) | `app/Services/SatuSehat/IhsService.php`, `app/Jobs/SatuSehat/CariIhsJob.php` |
| Sync Organization/Location (paging `link.next`) | `app/Services/SatuSehat/OrganizationLocationService.php` |
| Builder payload | `app/Services/SatuSehat/Payload/*PayloadBuilder.php` (6 resource) |
| Listener domain → baris `sts_sinkronisasi` | `app/Listeners/SatuSehat/*` (9 listener, urutan Condition sebelum Encounter finished) |
| Job kirim + retry + penunggu induk | `app/Jobs/SatuSehat/SatuSehatSyncJob.php`, `TungguIndukJob.php` |

Tes: ±22 file Feature SATUSEHAT (token, client, IHS, org/location sync, builder dan
listener Encounter/Condition/Composition/TTV/lab, sync job, monitor, pemetaan,
dummy seeder) — **semua memakai `Http::fake`/`FakeSatuSehatClient`**, tidak ada yang
menyentuh jaringan sungguhan.

Hal yang sudah sesuai panduan resmi di kode: `Encounter.id` ikut di payload PUT
finished/in-progress; `statusHistory` tumbuh arrived → in-progress → finished;
identifier system `http://sys-ids.kemkes.go.id/<resource>/{organization_id}` di semua
builder; waktu UTC+00 format `YYYY-MM-DDTHH:mm:ss+00:00`; klasifikasi galat
5xx/408/409/425/429 = `Sementara` (retry queue), 4xx lain = `Permanen`.

Risiko transport yang disadari: job me-retry POST yang sama sampai 4× untuk galat
`Sementara`, padahal panduan validasi melarang payload dikirim lebih dari satu kali dan
idempotensi POST pasca-timeout belum terpecahkan (pencarian resmi Encounter hanya
`GET /Encounter?subject=`, belum ada pencarian berdasar identifier lokal).

## 3. Bukti kondisi database lokal (13 Desember 2026, read-only)

Database pengembangan lokal yang diperiksa; keadaan di server pemilik bisa berbeda.

| Ukuran | Hasil |
|---|---|
| `SATUSEHAT_ENV` / kredensial / organization_id | `sandbox` / terisi / terisi |
| `sts_token`, `mtr_organization`, `mtr_lokasi` | 0 / 0 / 0 baris |
| `mtr_pasien` ber-`ihs_number` | 10 dari 11 (data dummy sandbox dari `SatuSehatDummySeeder`) |
| `mtr_dokter` / `mtr_nakes` ber-IHS Practitioner | 8/8 (dummy resmi katalog), 2/3 |
| `mtr_poli` ber-`ihs_location_id` / ber-`kode_tipe_pelayanan` | **0/4, 0/4** |
| `mtr_pemeriksaan_lab` / `mtr_parameter_lab` ber-LOINC, ber-UCUM | **0/47, 0/78, 0/78** |
| Kolom SNOMED di `mtr_icd10` | tidak ada (`Schema::hasColumn` negatif) |
| `mtr_terminologi` SNOMED aktif | 325.856 baris (sudah terimpor) |
| `sts_sinkronisasi` | 16 baris semua `menunggu` (Encounter 3, Condition 4, Observation 9); `jobs` 16, `failed_jobs` 0 |

Artinya: **queue worker SATUSEHAT belum pernah dijalankan di database ini**. Bila
dijalankan sekarang, baris-baris itu gagal permanen di builder (serviceType poli dan
LOINC lab kosong) sebelum HTTP apa pun terjadi. Jangan jalankan
`queue:work --queue=satusehat` di database ini sebelum master poli dan master lab diisi.

Catatan pemilik (13 Desember 2026): ada **kode yang tidak berjalan dengan semestinya
sehingga master lokal belum termapping**, termasuk LOINC/SNOMED pemeriksaan lab.
Penyelidikan sebabnya adalah langkah berikutnya setelah dokumen ini disimpan. Sumber
data yang sudah tersedia untuk mapping itu, per `docs/satusehat-sesi-2026-12-03.md`:
`docs/csvdata/smis_ss_laboratory.csv` (LOINC resmi, 1.987 kode unik) dan
`docs/csvdata/smis_ss_snomed.csv` (325.856 concept unik, sudah terimpor ke
`mtr_terminologi`); keputusan sesi 3 Des: mapping spesimen SIMRS (`id_jenis_sample`)
tidak dipakai karena berisi konsep non-spesimen — perlu allowlist kode spesimen
terverifikasi; master lab klinik bersumber file Excel klinik, bukan master rumah sakit.

## 4. Tabel gap (resmi vs diterapkan)

| Resource | Resmi | Kita | Gap / pertanyaan sandbox |
|---|---|---|---|
| Encounter §2/§28 | Tabel 34: `home`, `aadvice`, `oth`+text | `pulang→home`, `dirujuk→other-hcf`, `kontrol_lagi→home`+text | `other-hcf` tidak ada di Tabel 34 yang dibaca; sumber "Tabel 33" di payload doc belum terkonfirmasi. **Q1: diterima atau ditolak?** |
| Encounter §3 | Keluhan utama di `Encounter.diagnosis` use `CC` saat PUT finished | Dilewati (D51/Q26) | Kunjungan lokal `batal` yang sudah POST arrived tidak punya penutup — menggantung di server |
| Encounter | `serviceClass`, `EncounterToFacility/Specialty/Episode`, `HealthcareService` ada di katalog FHIR | Tidak dikirim (data lokal belum ada) | Sesuai TODO payload-encounter; bukan pemblokir yang diketahui |
| Condition §13 | ICD-10 **dan** SNOMED-CT dua coding | ICD-10 saja | **Q2: ICD-10-only diterima?** Bila ditolak: butuh kolom+mapping ICD-10→SNOMED baru |
| Condition §3/§26 | Keluhan/riwayat (kategori Kemkes) + kondisi meninggalkan RS (SNOMED) | Tidak dikirim | Di luar D51; model data alergi/riwayat terstruktur belum ada |
| Observation TTV §4 | TD dua Observation terpisah; `*performer`; kesadaran & head-to-toe Observation | TD panel `85354-9`+komponen; performer opsional; +BB/TB/SpO2/gula/nyeri; nadi UCUM `{beats}/min` (resmi: unit `beats/min`, code `/min`) | **Q3: panel diterima?** Deviasi bentuk paling berisiko setelah SNOMED Condition |
| Lab §10 | SR+Specimen+**Substance**+Observation+**DiagnosticReport**; SR `*performer`, coding KPTL, puasa | SR+Specimen+Observation (D33); tanpa performer SR, KPTL, puasa; `priority` selalu `routine`; `reasonCode` hanya text | Cakupan sadar D33 untuk DiagnosticReport; Substance belum pernah diputuskan eksplisit |
| Observation lab | `*performer` pelaksana, `*value[x]`, kualitatif `valueCodeableConcept` SNOMED | Performer = dokter peminta; kualitatif `valueString`; `referenceRange` hanya text | Semantik performer rawan salah target; mapping kualitatif→SNOMED belum ada di master |
| Specimen | `receivedTime`, `collection.method/bodySite/quantity/fastingStatus`, `processing` | status/type/subject/request/collectedDateTime/collector opsional | Elemen wajib §10 terpenuhi; sisanya menunggu data lokal (antara lain status puasa) |
| Composition §29 | 13 section; `*relatesTo[i].code` di daftar pemetaan | 6 section; tanpa `relatesTo`; tanpa Diagnosis Awal `42347-5` | **Q4: composition parsial tanpa relatesTo diterima?** Partial adalah keputusan D27 kita |
| Patient/MPI | Search NIK, search nama/ttgl/gender, `nik-ibu`, POST create + PATCH | Search NIK saja, tanpa create | Pasien baru di luar MPI tidak punya jalan masuk; pasien tanpa NIK selalu gagal prasyarat di semua builder |
| Practitioner | Search NIK atau nama/ttgl/gender | Search NIK saja | Nakes tanpa NIK tidak bisa dicari |
| Organization/Location | Bisa POST/PUT/PATCH (registrasi) | GET-only sync (D55); Location hanya kode/nama/id/aktif | Hasil sync tidak menautkan `mtr_poli` otomatis — penautan `ihs_location_id` poli manual dan belum terjadi |

## 5. Blokir data (bukan kode) sebelum sandbox pertama

1. `mtr_poli`: isi `kode_tipe_pelayanan` + `nama_tipe_pelayanan` (SNOMED, dari Lampiran
   Terminologi/Postman resmi — **kodenya belum diverifikasi per poli**) dan tautkan
   `ihs_location_id` ke `mtr_lokasi` hasil sync (termasuk poli `LAB`; lokasi `APT`
   untuk apotek umum). Tanpa ini Encounter POST selalu gagal permanen di builder.
2. `mtr_pemeriksaan_lab.kode_loinc` (0/47) dan `mtr_parameter_lab.kode_loinc` +
   `satuan_ucum` (0/78): tanpa ini ServiceRequest/Observation lab selalu gagal permanen.
   Lihat catatan pemilik di §3 — penyebab kode yang tidak berjalan sedang diselidiki.
3. Mapping ICD-10→SNOMED untuk Condition: bergantung jawaban Q2 di sandbox.
4. Allowlist kode SNOMED spesimen terverifikasi (keputusan sesi 3 Des 2026) —
   `mtr_terminologi` sudah memuat kandidatnya.

## 6. Urutan uji sandbox yang diusulkan

1. Beresi master lokal (§5 nomor 1–2) di database sandbox.
2. Buktikan rantai murah: `Cari IHS` untuk satu pasien dummy ber-NIK
   (`docs/csvdata/satusehat-dummy-patient.csv`) lewat Kesiapan Data.
3. Satu kunjungan dummy end-to-end petugas: Encounter POST `arrived` → PUT
   `in-progress` → Condition → PUT `finished`. Q1–Q4 terjawab dari `OperationOutcome`
   dan Rule Number (`docs/csvdata/Dokumen Kamus Rule Number (Error Code) - V2.0.csv`).
4. Observation TTV: kirim satu panel TD dulu, baru putuskan pindah ke dua Observation.
5. Lab: setelah LOINC/UCUM terisi, uji SR → Specimen → Observation satu pemeriksaan.
6. Composition: uji terakhir dengan campuran resource berhasil/gagal (perilaku D27).

## 7. Keputusan terbuka untuk pemilik

1. **Create Patient**: implementasikan POST `/Patient` (terverifikasi Dukcapil) di
   aplikasi, atau tetap mengandalkan MPI/manual? Menentukan pasien walk-in baru.
2. **Cakupan §3/§10**: anamnesis terstruktur (Condition keluhan/Allergy/
   FamilyMemberHistory) dan lab DiagnosticReport/Substance tetap di luar scope, atau
   dibuka (konsekuensi: model data baru)?
3. **Cara keluar**: setelah bukti sandbox, ubah `dirujuk` ke `oth`+text resmi, atau
   pertahankan `other-hcf` bila server menerimanya?

## Lampiran: 46 URL resmi yang dibuka 13 Desember 2026 (semua HTTP 200)

Postman: `postman-workshop/`, `postman-workshop/endpoint-information/`.
Katalog API: `api-catalogue/authentication/`, `…/authentication/apis/token/`,
`api-catalogue/onboardings/`, `…/onboardings/apis/{organization,location,practitioner,patient}/`,
`api-catalogue/integrations/`, `…/integrations/apis/{encounter,condition,observation,composition,service-request,specimen}/`,
`api-catalogue/validasi/`, `…/validasi/list-response/`, `…/validasi/kamus-validasi/`.
Interoperabilitas: `interoperability/`, `interoperability/rme-rawat-jalan/`.
FHIR: `fhir/`, `fhir/data-type/{primitive,general,metadata,special}/`,
`fhir/prerequisites/`, `fhir/resources/`, `fhir/resources/{organization,location,practitioner,patient,encounter,condition,observation,composition,service-request,specimen}/`,
`fhir/framework/`.
Master Data: `master-data/`, `master-data/master-patient-index/{preliminary,pasien-nik,pasien-no-nik,rest-api-mpi}/`,
`master-data/master-wilayah/{preliminary,rest-api-wilayah}/`.
Basis: `https://satusehat.kemkes.go.id/platform/docs/id/`.
Teks hasil ekstraksi sesi ini tersimpan di `/tmp/opencode/satusehat-docs/` (tidak
ter-commit); dokumen ini adalah ringkasan permanennya di repo.

Belum dilakukan: unduh Postman collection dari workspace Postman resmi, verifikasi
sandbox mana pun, dan itemisasi baris tabel terminologi seksi RME §5–9, §11–12,
§14–23, §25–26 (sudah terpetakan di level resource dan elemen wajibnya saja).
