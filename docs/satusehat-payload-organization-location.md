# Sync Organization & Location (Prerequisites)

Sumber resmi (dibaca 12 Desember 2026, portal SATUSEHAT v7.25):

- Organization API: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/onboardings/apis/organization/>
- Location API: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/onboardings/apis/location/>
- FHIR Organization: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/organization/>
- FHIR Location: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/location/>

## Endpoint yang dipakai

| Aksi | Request | Catatan |
|---|---|---|
| Sync Organization | `GET /Organization/{organization_id}` | `organization_id` dari `SATUSEHAT_ORGANIZATION_ID` |
| Sync Location | `GET /Location?organization={organization_id}` | Ikuti `link.relation=next` bila respons Bundle berhalaman |

Tidak ada POST/PUT ke SATUSEHAT. Sync hanya membaca dan menyalin ke database lokal.

## Penyimpanan lokal

- `mtr_organization` (singleton): `ihs_id`, `nama`, `alamat`, `telepon`, `email`, `aktif`.
- `mtr_lokasi`: `kode`, `nama`, `ihs_location_id`, `aktif`.

Pencocokan Location, berurutan:

1. `ihs_location_id` yang sama;
2. nilai `identifier` lokal (system `http://sys-ids.kemkes.go.id/location/{organization_id}`) sama dengan `mtr_lokasi.kode`;
3. `nama` sama.

Jika tidak ada yang cocok, buat baris `mtr_lokasi` baru. Kode dibuat dari identifier lokal/nama, maksimal 10 karakter dan unik. Sync tidak menghapus lokasi lokal yang tidak ada di SATUSEHAT.

## Pengecualian aturan

Berdasarkan **D55 (12 Des 2026)**, panggilan API untuk Sync Organization/Location diizinkan langsung di request web. Aksi lain tetap memakai queue dan event `afterCommit`.

## Batasan

- Location yang tidak punya identifier/nama dilewati.
- Address Location belum disimpan; `mtr_lokasi` hanya menyimpan kode, nama, IHS ID, dan status aktif.
- Perubahan Organization/Location di SATUSEHAT tidak otomatis tercermin sampai tombol Sync dijalankan lagi.
- Location untuk poli tetap perlu dipilih/diisi di Master Poli; Sync hanya mengisi `mtr_lokasi`.
