# Payload Composition — Resume Medis Rawat Jalan (7D.1)

Sumber resmi (dibaca 10 Desember 2026, portal SATUSEHAT v7.25):

- Composition: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/composition/>
- Pengiriman Data Resume Medis — Rawat Jalan: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/>
- Postman resmi: `docs/postman/01. Pelayanan - Rawat Jalan.postman_collection.json` (folder `21. Resume Medis`)
- Keputusan cakupan: `docs/decisions.md` D27, D33, D51

## Elemen utama

| Elemen | Isi |
|---|---|
| `identifier` | `http://sys-ids.kemkes.go.id/composition/{organization_id}`, value id `reg_kunjungan` |
| `status` | `final` |
| `type` | LOINC `88645-7` — Outpatient hospital Discharge summary |
| `category` | LOINC `LP173421-1` — Report |
| `subject` | `Patient/{ihs_number}` |
| `encounter` | `Encounter/{reg_kunjungan.ihs_encounter_id}` |
| `date` | `reg_kunjungan.waktu_selesai` (UTC+00) |
| `title` | `Resume Medis Pasien Rawat Jalan {nama} pada tanggal {tanggal}` |
| `author` | `Practitioner/{ihs_practitioner_id}` dokter pemeriksa |
| `attester` | mode `legal`, waktu dan `party` dokter yang sama |
| `custodian` | `Organization/{organization_id}` |

`Composition.relatesTo` tidak dikirim karena hanya wajib bila dipakai; tidak ada dokumen pendahulu.

## Section

Hanya section yang punya isi yang dikirim. Tanpa isi sama sekali → gagal permanen sebelum HTTP.

| Section | Kode | Isi |
|---|---|---|
| Anamnesis | Kemkes `TK000003` | narasi `erm_pemeriksaan.subjektif` |
| Pemeriksaan Fisik | Kemkes `TK000007` | sub Tanda Vital LOINC `8716-3` dengan `entry` Observation TTV; sub Head to Toe LOINC `10187-3` narasi `objektif` |
| Pemeriksaan Penunjang | Kemkes `TK000009` | sub Hasil Pemeriksaan Laboratorium LOINC `11502-2` dengan `entry` ServiceRequest, Specimen, Observation hasil lab |
| Diagnosis | Kemkes `TK000004` | sub Diagnosis Akhir LOINC `78375-3`; narasi asesmen + daftar ICD-10; `entry` Condition |
| Farmasi | Kemkes `TK000013` | sub Obat Pulang LOINC `75311-1`; narasi item resep (D33: Medication* di luar cakupan) |
| Rencana Tindak Lanjut | LOINC `8653-8` | narasi `erm_pemeriksaan.rencana` |

Referensi section hanya memakai baris `sts_sinkronisasi` berstatus `berhasil` dan punya `ihs_id`.

## Dependensi

- Listener `KunjunganSelesai` hanya membuat Composition bila `Encounter` PUT `finished` sudah ada; tanpa itu tidak ada baris Composition.
- Induk: Encounter `finished`, seluruh Condition, Observation TTV, ServiceRequest, Specimen, dan Observation lab kunjungan.
- Induk `menunggu` → Composition menunggu lewat `TungguIndukJob`.
- Induk `gagal` tidak memblokir; resource yang berhasil tetap dirujuk dan alasan dicatat di `pesan_galat` (D27).
- Hanya kunjungan `poli` (resume medis rawat jalan).

## TODO(verifikasi-resmi)

- Narasi XHTML memakai `<div>` sederhana dengan teks ter-escape; belum memakai format tebal/daftar.
- Section lain di modul resmi (Pemeriksaan Fungsional, Perencanaan Perawatan, Diet, Edukasi, Kondisi Saat Meninggalkan RS, Perjalanan Kunjungan) belum diisi karena datanya belum tersedia atau di luar cakupan D33.
- Obat dikirim sebagai narasi; `MedicationRequest`/`MedicationDispense` tetap di luar cakupan sampai keputusan berikutnya.
- POST idempotency setelah timeout masih ditunda.
