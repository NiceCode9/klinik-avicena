# Payload Encounter (7A.4)

Sumber resmi (dibaca 9 Desember 2026, portal SATUSEHAT v7.25):

- FHIR Encounter: <https://satusehat.kemkes.go.id/platform/docs/id/fhir/resources/encounter/>
- Rawat Jalan — Pendaftaran Kunjungan: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_2_pendaftaran_kunjungan_pasien>
- Rawat Jalan — Cara Keluar: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_27_pengiriman_data_cara_keluar_dari_rumah_sakit>
- Rawat Jalan — Pembaharuan Kunjungan: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/rme-rawat-jalan/#_28_pembaharuan_data_kunjungan>
- Pelayanan Kefarmasian — Pendaftaran Kunjungan Apotek: <https://satusehat.kemkes.go.id/platform/docs/id/interoperability/kefarmasian/#_2_pendaftaran_kunjungan_pasien>
- Postman resmi: `docs/postman/01. Pelayanan - Rawat Jalan.postman_collection.json` (Encounter Kunjungan Baru, Masuk Ruang, Cara Keluar)

## Elemen wajib dan sumber lokal

| Elemen | Sumber/aturan |
|---|---|
| `identifier.system` | `http://sys-ids.kemkes.go.id/encounter/{organization_id}` |
| `identifier.value` | `reg_kunjungan.no_kunjungan` |
| `status` | `arrived` / `in-progress` / `finished` sesuai tahap |
| `statusHistory` | dari `reg_kunjungan_riwayat_status`, dikelompokkan ke fase FHIR; waktu UTC+00 |
| `class` | `AMB` / `ambulatory`, system `http://terminology.hl7.org/CodeSystem/v3-ActCode` |
| `classHistory` | satu entri `class` dengan `period.start`; `period.end` saat `finished` |
| `subject` | `Patient/{mtr_pasien.ihs_number}`, display nama pasien |
| `participant.type` | `ATND` / `attender`, system `http://terminology.hl7.org/CodeSystem/v3-ParticipationType` |
| `participant.individual` | `Practitioner/{ihs_practitioner_id}` dokter/nakes |
| `period.start` | `waktu_datang` (fallback riwayat `terdaftar`/`created_at`) |
| `period.end` | `waktu_selesai` hanya saat `finished` |
| `serviceType` (poli/lab) | system `http://snomed.info/sct` dari `SATUSEHAT_SERVICE_TYPE_SYSTEM`; code `mtr_poli.kode_tipe_pelayanan`; display `nama_tipe_pelayanan` fallback kode. Terpetakan saat ini (21 Des 2026): `INT` = `419192003` Internal medicine (contoh resmi Postman Rawat Jalan; tidak ada di dump `mtr_snomed` lokal, builder tidak memvalidasi ke dump itu), `LAB` = `108252007` Laboratory procedure (ada di dump lokal). Poli lain (`UMUM`, `ANK`, `SPES`, `RAD`, `RADIO`, `SAMP`) sengaja dikosongkan: lampiran terminologi resmi tidak memuat daftar serviceType, jadi jangan mengarang kode specialty sebelum ada sumber resmi/validasi sandbox |
| `serviceType` (apotek) | system `http://terminology.hl7.org/CodeSystem/service-type`; code `64` (`Pharmacy`), dari config `service_type_apotek`/`nama_service_type_apotek` |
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
- `apotek_umum`: `serviceType` system `http://terminology.hl7.org/CodeSystem/service-type`, code `64`, display `Pharmacy` (config `service_type_apotek_system`/`service_type_apotek`/`nama_service_type_apotek`); location `mtr_lokasi` kode `APT`; praktisi dari `apt_penjualan_umum.petugas_id` → `mtr_nakes.pengguna_id`.
- Jangan memakai `SATUSEHAT_SERVICE_TYPE_SYSTEM` (SNOMED) untuk apotek; nilai apotek berasal dari Pelayanan Kefarmasian §2.
- **Siklus finished lab mandiri/apotek umum ditunda**: saat ini keduanya baru mengirim `arrived`. Belum ada kebijakan `dischargeDisposition`/diagnosis untuk kunjungan non-poli, jadi jangan mengarang payload `finished`.

## Cara keluar

- `pulang` → `home` / `Home` (Tabel 34)
- `dirujuk` → `other-hcf` / `Other healthcare facility` (Tabel 33, kondisi saat meninggalkan RS)
- `kontrol_lagi` → `home` / `Home` + teks kontrol kembali (contoh Postman "Pulang dan Kontrol Kembali"; opsi lokal)

## TODO(verifikasi-resmi)

- Extension `EncounterToFacility`, `EncounterToSpecialty`, `EncounterToEpisode`, `HealthcareService`, dan `serviceClass` belum dikirim karena data lokal belum tersedia.
- Kebijakan kunjungan `batal` belum ditetapkan.
- Idempotensi POST setelah timeout: pencarian Encounter resmi yang tersedia hanya `GET /Encounter?subject=`, belum ada pencarian berdasarkan identifier lokal. Jangan menebak; 409 masih diklasifikasikan sementara.
- Kunjungan aktif saat cutover: listener in-progress/finished membuat baris `arrived` yang hilang; `waktu_datang` kosong memakai `created_at`. Backfill khusus belum dibuat.

## Catatan integrasi 7A.5

Listener `PemeriksaanSelesai` membuat baris Encounter `finished` dan melampirkan Condition yang sudah ada. Jika Condition diagnosis belum lengkap, baris tetap `menunggu` tetapi **tidak** dijadwalkan agar tidak gagal permanen. Saat 7A.5 membuat Condition, listener tersebut harus melampirkan semua Condition dan baru menjadwalkan job:

```php
$sinkronisasi->buat('Encounter', 'PUT', $kunjungan, 'finished', $barisCondition);
SatuSehatSyncJob::dispatch($finished);
```

Encounter `finished` juga selalu menunggu `arrived` dan `in-progress` (bila ada), jadi urutan `arrived → in-progress → finished` tetap terjaga meskipun `PemeriksaanDimulai` terlewat.

