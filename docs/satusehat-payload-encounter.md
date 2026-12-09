# Payload Encounter (7A.4)

Sumber resmi (dibaca 9 Desember 2026, portal SATUSEHAT v7.25):

- FHIR Encounter: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/encounter/>
- Rawat Jalan — Pendaftaran Kunjungan: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_2_pendaftaran_kunjungan_pasien>
- Rawat Jalan — Cara Keluar: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_27_pengiriman_data_cara_keluar_dari_rumah_sakit>
- Rawat Jalan — Pembaharuan Kunjungan: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_28_pembaharuan_data_kunjungan>
- Postman resmi: `docs/postman/01. Pelayanan - Rawat Jalan.postman_collection.json` (Encounter Kunjungan Baru, Masuk Ruang, Cara Keluar)

## Elemen wajib dan sumber lokal

| Elemen | Sumber/aturan |
|---|---|
| `identifier.system` | `http://sys-ids.kemkes.go.id/encounter/{organization_id}` |
| `identifier.value` | `reg_kunjungan.no_kunjungan` |
| `status` | `arrived` / `in-progress` / `finished` sesuai tahap |
| `statusHistory` | dari `reg_kunjungan_riwayat_status`, dikelompokkan ke fase FHIR; waktu UTC+00 |
| `class` | `AMB` / `ambulatory`, system `http://terminology.hl7.org/CodeSystem/v3-ActCode` |
| `subject` | `Patient/{mtr_pasien.ihs_number}`, display nama pasien |
| `participant.type` | `ATND` / `attender`, system `http://terminology.hl7.org/CodeSystem/v3-ParticipationType` |
| `participant.individual` | `Practitioner/{ihs_practitioner_id}` dokter/nakes |
| `period.start` | `waktu_datang` (UTC) |
| `period.end` | `waktu_selesai` hanya saat `finished` |
| `serviceType` | `mtr_poli.kode_tipe_pelayanan`/`nama_tipe_pelayanan`; system `http://snomed.info/sct` (contoh resmi Rawat Jalan) |
| `location.location` | `Location/{mtr_poli.ihs_location_id}` atau `mtr_lokasi.ihs_location_id` untuk apotek |
| `serviceProvider` | `Organization/{SATUSEHAT_ORGANIZATION_ID}` |
| `diagnosis` | hanya `finished`; referensi `Condition/{ihs_id}` dari `erm_diagnosis`, primary rank 1, sekunder berikutnya, `use` `DD` |
| `diagnosis.use` | `DD` / `Discharge diagnosis`, system `http://terminology.hl7.org/CodeSystem/diagnosis-role` |
| `hospitalization.dischargeDisposition` | hanya `finished`; peta `config('satusehat.cara_keluar')` |
| `length` | hanya `finished`; selisih menit `waktu_datang`–`waktu_selesai`, UCUM `min` |

## Pemetaan status lokal → fase FHIR

- `terdaftar`, `ttv`, `menunggu` → `arrived`
- `diperiksa`, `lab`, `farmasi` → `in-progress`
- `selesai` → `finished`
- `batal` belum dikirim (kebijakan kunjungan batal masih TODO)

`statusHistory` dibentuk dari waktu riwayat:
- `arrived` mulai saat datang, berakhir saat `waktu_mulai`/status `diperiksa`.
- `in-progress` mulai saat `waktu_mulai`, berakhir saat `waktu_selesai` (hanya untuk payload `finished`).
- `finished` memakai start=end=`waktu_selesai`.

## Kunjungan non-poli

- `lab_mandiri`: poli `LAB` untuk `serviceType`/`location`; praktisi dari `lab_permintaan.dokter_id`.
- `apotek_umum`: `config('satusehat.service_type_apotek')` + `nama_service_type_apotek`; location `mtr_lokasi` kode `APT`; praktisi dari `apt_penjualan_umum.petugas_id` → `mtr_nakes.pengguna_id`.
- Kode apotek kosong → gagal permanen, jangan menebak.

## Cara keluar (Tabel 33/34 resmi)

- `pulang` → `home` / `Home`
- `dirujuk` → `other-hcf` / `Other healthcare facility`
- `kontrol_lagi` → `home` / `Home` + teks kontrol kembali

## TODO(verifikasi-resmi)

- `Encounter.classHistory` tercantum wajib di tabel pemetaan, tetapi tidak ada di contoh Postman; belum dikirim sampai diverifikasi di sandbox.
- Extension `EncounterToFacility`, `EncounterToSpecialty`, `EncounterToEpisode`, `HealthcareService`, dan `serviceClass` belum dikirim karena data lokal belum tersedia.
- Kebijakan kunjungan `batal` dan kode `serviceType` apotek belum ditetapkan.

## Catatan integrasi 7A.5

Listener `PemeriksaanSelesai` sudah melampirkan Condition yang **sudah ada** sebagai induk Encounter `finished`. Saat 7A.5 membuat baris Condition, listener tersebut harus dijalankan lebih dulu atau memanggil ulang:

```php
$sinkronisasi->buat('Encounter', 'PUT', $kunjungan, 'finished', $barisCondition);
```

agar Encounter `finished` menunggu semua Condition diagnosis sebelum dikirim.

