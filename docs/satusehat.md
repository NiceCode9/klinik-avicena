# Integrasi SATUSEHAT Kemenkes (menggantikan versi sebelumnya)

> **Aturan emas**: dokumen ini menjelaskan _arsitektur & alur_ di sisi aplikasi kita. Detail API (URL, profil FHIR, elemen wajib, kode terminologi) HARUS dibaca dari dokumentasi resmi `satusehat.kemkes.go.id/platform/docs` saat mengimplementasikan tiap resource, lalu dicatat di `docs/satusehat-payload-<resource>.md` beserta sumbernya. **Jangan menebak. Jangan memakai PDF playbook lama** (mis. kode `Composition.type` berubah antar versi). Mulai dari **sandbox**.
> Analisis kebutuhan data dan celah skema: `satusehat-kebutuhan-data.md`.

## 1. Cakupan (diputuskan)

Klinik dengan ERM, e-resep, dan laboratorium. Akun SATUSEHAT klinik menampilkan beberapa resource, tetapi **cakupan yang dikirim dibatasi oleh D33 (29 Okt 2026)**: hanya Encounter, Observation (TTV dan hasil lab), Composition, ServiceRequest, dan Specimen. Condition (diagnosis, D51) dikirim; Medication* tidak dikirim sampai ada keputusan baru.

| Tahap                        | Resource                                                                      | Prasyarat/Catatan                                                                                    |
| ---------------------------- | ----------------------------------------------------------------------------- | ---------------------------------------------------------------------------------------------------- |
| **0 (prasyarat)**            | Organization, Location, Practitioner, Patient                                 | IHS di `mtr_organization`, `mtr_poli`, `mtr_lokasi`, `mtr_dokter`, `mtr_nakes`, `mtr_pasien`; Organization/Location bisa ditarik lewat Sync di Kesiapan Data (D55) |
| **A**                        | Encounter (siklus)                                                            | inti; Condition untuk diagnosis dikirim (D51)                                                              |
| **B**                        | — (di luar cakupan)                                                           | Medication, MedicationRequest, MedicationDispense tidak dikirim (D33)                                |
| **C**                        | ServiceRequest, Specimen, Observation (hasil lab), Observation (TTV)          | butuh LOINC, SNOMED spesimen, UCUM                                                                   |
| **C2**                       | — (di luar cakupan)                                                           | DiagnosticReport tidak dikirim (D33)                                                                 |
| **D**                        | Composition (resume medis rawat jalan)                                        | dikirim terakhir; mereferensikan resource yang tersedia                                              |
| **Tunda**                    | Medication*, DiagnosticReport, Procedure, AllergyIntolerance, ClinicalImpression, CarePlan | di luar cakupan sampai ada keputusan baru                                                            |
| **Tidak relevan**            | ImagingStudy, MedicationAdministration, dll.                                  | tidak ada layanan terkait                                                                            |

## 2. Prinsip

1. **Simpan lokal dulu, kirim belakangan.** Request web tidak menunggu API.
2. **Idempotent & bisa di-PUT.** Setiap resource yang berhasil menyimpan `ihs_id`; pembaruan memakai ID itu.
3. **Event, bukan panggilan langsung.** Service domain memancarkan event `afterCommit`; listener SATUSEHAT membuat baris `sts_sinkronisasi` + job. ERM/Lab/Apotek bisa selesai dan dites tanpa SATUSEHAT.
4. **Urutan ditentukan ketergantungan** (`sts_sinkronisasi_dependen`: satu baris boleh menunggu beberapa induk).
5. **Waktu dikirim UTC+00** (WIB dikurangi 7 jam); tanggal tidak boleh sebelum 3 Juni 2014 (aturan dokumentasi resmi).
6. **Pengecualian Sync master**: tombol Sync Organization/Location di Kesiapan Data boleh memanggil API SATUSEHAT langsung di request web (D55). Ini bukan pengiriman data klinis dan tidak memakai antrean.

## 3. Siklus Encounter

| Momen di aplikasi                 | Event                  | Aksi SATUSEHAT                                                           | Encounter.status |
| --------------------------------- | ---------------------- | ------------------------------------------------------------------------ | ---------------- |
| Kunjungan didaftarkan             | `KunjunganDidaftarkan` | POST Encounter                                                           | `arrived`        |
| Dokter memulai pemeriksaan        | `PemeriksaanDimulai`   | PUT Encounter                                                            | `in-progress`    |
| Pemeriksaan selesai + cara keluar | `PemeriksaanSelesai`   | PUT Encounter (cara keluar + diagnosis; menunggu Condition berhasil)                                              | `finished`       |

- `statusHistory` dibentuk dari `reg_kunjungan_riwayat_status`; `period.start/end` dari `waktu_mulai/waktu_selesai`; `serviceType` dari `mtr_poli.kode_tipe_pelayanan`; `location` dari `mtr_poli.ihs_location_id`; `class` rawat jalan = AMB (kode resmi: verifikasi).
- **Kunjungan non-poli**: `lab_mandiri` memakai poli `LAB` untuk `serviceType` dan `location`; `apotek_umum` memakai `config('satusehat.service_type_apotek_system')` = `http://terminology.hl7.org/CodeSystem/service-type`, `service_type_apotek` = `64`, `nama_service_type_apotek` = `Pharmacy`, dan `mtr_lokasi` kode `APT`. Nilai apotek ini berasal dari modul Pelayanan Kefarmasian §2, bukan SNOMED. Jangan mengganti tanpa sumber resmi; jika config dikosongkan, job gagal permanen.
- `cara keluar` diambil dari `reg_kunjungan.kode_cara_keluar`. Kolom itu berisi **kunci internal** `pulang|dirujuk|kontrol_lagi`, bukan kode terminologi; builder memetakan lewat `config('satusehat.cara_keluar')`. Peta kosong → gagal permanen (verifikasi kode resmi dulu). Encounter `finished` dikirim saat `PemeriksaanSelesai`, bukan saat kunjungan `selesai`; pembayaran farmasi/lab (D37–D43) tidak memengaruhi kiriman SATUSEHAT.
- Lab mandiri & apotek umum membuat Encounter sendiri; praktisi = dokter lab (`lab_permintaan.dokter_id`) / apoteker lewat `apt_penjualan_umum.petugas_id` → `mtr_nakes.pengguna_id`; tanpa IHS → gagal permanen.

## 4. Event & ketergantungan (graf)

```
Encounter(arrived) ─► Encounter(in-progress) ─► Encounter(finished)
     │
     ├─► Observation TTV                              (induk: Encounter)
     ├─► ServiceRequest ─► Specimen ─► Observation(hasil)   (induk: Encounter)
     ├─► Condition (diagnosis)                         (induk: Encounter arrived; dipakai PUT finished)
     └─► Composition  ◄── Encounter(finished) + Condition + Observation + ServiceRequest + Specimen (dipicu KunjunganSelesai, dikirim TERAKHIR)
```

Event: `KunjunganDidaftarkan`, `TtvDisimpan`, `PemeriksaanDimulai`, `PemeriksaanSelesai`, `KunjunganSelesai`, `LabDiminta`, `SpesimenDiambil`, `LabDikunci`. `KunjunganSelesai` (status kunjungan menjadi `selesai`) adalah pemicu Composition. `ResepDiterbitkan` dan `ResepDiserahkan` tetap event domain, tetapi tidak punya listener SATUSEHAT selama Medication* di luar cakupan.

## 5. `sts_sinkronisasi` (satu baris = satu kiriman)

Kolom kunci: `jenis_resource`, `aksi` (POST/PUT), `referensi_tabel`+`referensi_id`+`sub_kunci` (mis. satu `reg_ttv` → beberapa Observation: sub_kunci `tekanan_darah`, `nadi`, `frekuensi_napas`, `suhu`, `berat_badan`, `tinggi_badan`, `saturasi_oksigen`, `gula_darah`, `skala_nyeri`), `status` (`menunggu|berhasil|gagal`), `ihs_id`, `jumlah_percobaan`, `payload`, `respons`, `pesan_galat`. Unik per `(jenis_resource, aksi, referensi_tabel, referensi_id, sub_kunci)`. Satu baris boleh menunggu **lebih dari satu induk** lewat `sts_sinkronisasi_dependen`; kolom `bergantung_pada_id` sudah dihapus.

Untuk Encounter, `sub_kunci` = tahap (`arrived`, `in-progress`, `finished`) supaya dua PUT tidak saling menimpa. `ihs_id` resource baru (ServiceRequest, Specimen, Observation, Composition) disimpan **di tabel ini**, bukan kolom baru di tabel domain. Encounter tetap juga di `reg_kunjungan.ihs_encounter_id`. Condition menyimpan `erm_diagnosis.ihs_condition_id` (D51).

## 6. Pemetaan data lokal → resource

| Resource                       | Sumber lokal                                       | Terminologi                                       |
| ------------------------------ | -------------------------------------------------- | ------------------------------------------------- |
| Patient (prasyarat)            | `mtr_pasien.ihs_number` (cari via NIK)             | —                                                 |
| Practitioner                   | `mtr_dokter`, `mtr_nakes` `ihs_practitioner_id`    | —                                                 |
| Location                       | `mtr_poli`, `mtr_lokasi` `ihs_location_id`         | —                                                 |
| Encounter                      | `reg_kunjungan` + riwayat status                   | AMB, serviceType, cara keluar                     |
| Condition (diagnosis)          | `erm_diagnosis` (ICD-10)                           | ICD-10                                            |
| Observation TTV                | `reg_ttv` (TD, nadi, frekuensi napas, suhu, BB, TB, SpO2, gula darah, skala nyeri) | LOINC (konstanta di `config/satusehat.php`), UCUM |
| ServiceRequest                 | `lab_permintaan_detail` — **satu per kode**        | LOINC `mtr_pemeriksaan_lab.kode_loinc`            |
| Specimen                       | `lab_spesimen` (induk = Encounter)                 | SNOMED CT `kode_spesimen`                         |
| Observation hasil              | `lab_hasil` ← `mtr_parameter_lab`                  | LOINC parameter, UCUM, interpretasi               |
| Composition                    | Encounter + Observation + ServiceRequest + Specimen + SOAP | LOINC (`Composition.type`, section)     |

Dipetakan (D51): Condition dari `erm_diagnosis` (ICD-10, tanpa keluhan utama, Q26). Tidak dipetakan selama D33 berlaku: Medication/MedicationRequest (`erm_resep_item`), MedicationDispense (`apt_pengeluaran_resep`). Diagnosis dan obat tetap tersimpan lokal; diagnosis masuk Condition **dan** narasi SOAP/Composition, obat masuk narasi.

Catatan Specimen: `lab_spesimen` milik `lab_permintaan`, dan satu spesimen bisa ditautkan ke beberapa `lab_permintaan_detail`. Karena itu **induk sinkronisasi Specimen = Encounter**, bukan satu ServiceRequest; referensi `Specimen.request` diisi dari semua detail yang tertaut saat kirim. Spesimen dengan `kode_spesimen = 'UNSPECIFIED'` atau bukan kode SNOMED → gagal permanen berpesan jelas (jangan mengirim kode palsu).

### 6.1 Referensi terminologi, impor, dan picker

- Tabel dipisah per sumber CSV (13 Des 2026, migrasi `2026_12_13_211428`):
  `mtr_loinc_lab` mengikuti kolom `smis_ss_laboratory.csv` (unik `code`; LOINC dibedakan
  lewat `code_of_system`) dan `mtr_snomed` mengikuti `smis_ss_snomed.csv`
  (`concept_id`, `term`, `prop`; unik `(concept_id, term)`). `mtr_terminologi` dihapus.
- Impor dari file lokal di `docs/csvdata/`:
  ```bash
  # LOINC lab: union file XLSX resmi (deduplikasi per kode; sheet Answer masuk mtr_loinc_answer)
  php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi LOINC Laboratorium v1.1.xlsx"
  php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi Patologi Klinik Bagian 2.xlsx"

  # SNOMED: semua sinonim per concept_id (541.157 baris)
  php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv
  ```
  Command juga tetap menerima CSV lama (`smis_ss_laboratory.csv`). Master radiologi diimpor terpisah: `php artisan radiologi:impor docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx`.
- Menu **Master → Parameter Lab** mengelola katalog parameter bersama (termasuk bidang dan mapping LOINC/UCUM) secara manual; panel menempelkannya lewat pivot di form Pemeriksaan Lab.
- Picker di Master Pemeriksaan Lab:
  - Panel: **LOINC panel** (`kode_loinc`, boleh kosong) + **SNOMED spesimen** (`kode_spesimen`).
  - Baris parameter: **LOINC parameter** (`parameter.*.kode_loinc`).
  - Tidak ada SNOMED di parameter; spesimen adalah properti order/sampel.
- Validasi: kode nullable; jika diisi harus ada di `mtr_loinc_lab` (LOINC: `code_of_system` = loinc.org) atau `mtr_snomed` (`concept_id`). Impor referensi harus dijalankan sebelum menyimpan kode.
- Kode SNOMED pada data hasil SIMRS lama adalah kode tes/prosedur, **bukan** `Specimen.type`. Jangan dipakai untuk `kode_spesimen`.

## 7. Composition (resume medis)

- Dikirim **terakhir** per kunjungan, **satu payload** yang memuat section berisi referensi ke resource yang sudah punya ID (Encounter, Condition, Observation, ServiceRequest, Specimen) dan/atau narasi.
- Pemicu: event `KunjunganSelesai` (status kunjungan menjadi `selesai`). Saat itu semua permintaan lab sudah terkunci dan tagihan sudah beres, jadi hasil lab sudah tersedia. Composition tidak dibuat untuk kunjungan `batal`.
- Dependensi: menunggu Encounter `finished`, semua Condition, Observation TTV, ServiceRequest, Specimen, dan Observation hasil yang terkait. Induk yang masih `menunggu` menahan; induk `gagal` **tidak** menahan (D27) — alasan dicatat di `pesan_galat`.
- Diagnosis (ICD-10) merujuk **Condition** yang sudah berhasil (D51). Obat (e-resep) tetap masuk sebagai **narasi** section selama D33 berlaku.
- `Composition.type` memakai LOINC `88645-7` (Outpatient hospital Discharge summary) sesuai halaman resmi terbaru; sumber dan TODO dicatat di `satusehat-payload-composition.md`.
- Section wajib dan format narasi: lihat `satusehat-payload-composition.md`.
- Hanya dibuat bila ada isi; narasi bisa diambil dari SOAP (S, O, A, P) sehingga SOAP berbasis teks tetap berguna.
- **[SEKUNDER]** dashboard memantau rasio Composition terhadap Encounter (idealnya mendekati 1:1) — pantau di monitor kita.

## 8. Job, retry, error

- Antrean `satusehat`; `tries = 4` (3 retry), `backoff = [60, 300, 900]` detik; `ShouldBeUnique` per baris `sts_sinkronisasi`; sebelum dikirim, job memeriksa **semua** baris di `sts_sinkronisasi_dependen` — ada yang `menunggu` → `release()` dengan jeda (tidak menghitung percobaan gagal); ada yang `gagal` → anak ditandai `gagal` dengan pesan "induk gagal", **kecuali Composition** (D27) yang tetap dikirim dengan resource yang tersedia.
- Gagal setelah 3 retry (4 percobaan) → `failed_jobs` + status `gagal` + pesan galat + notifikasi admin; **Manual Re-sync** mengembalikan ke `menunggu` (satuan/massal) tanpa menggandakan resource yang sudah berhasil. Re-sync baris berhasil mengirim **PUT** dengan `id` resource di body.
- Kegagalan listener (bukan job) dicatat ke `sys_log_aktivitas` sebagai `gagal_listener_satusehat` dan ditampilkan sebagai peringatan di Monitor.
- **[USULAN]** 5xx/timeout/401 → retry; 4xx validasi → langsung `gagal` (simpan pesan agar bisa diperbaiki lalu Re-sync).
- **Prasyarat tidak lengkap** (pemeriksaan lab tanpa LOINC/spesimen, nakes tanpa IHS) → status `gagal` dengan pesan jelas, bukan error umum. Laporan "master belum terpetakan" (menu `satusehat.pemetaan`) membantu staf melengkapi.
- Payload/respons = data pribadi: tidak di-log, akses terbatas.

## 9. Monitor

Menu `satusehat.sinkronisasi`: ringkasan per jenis resource (menunggu/berhasil/gagal), tabel gagal + pesan, filter tanggal/jenis, ekspor CSV kegagalan, halaman detail payload/respons (hanya pengguna dengan izin `ubah`), Re-sync satuan & massal, dan rasio Composition:Encounter hari ini. Re-sync baris yang sudah `berhasil` mempertahankan `ihs_id`; job mengirim **PUT** ke resource tersebut, bukan POST ulang, sehingga tidak ada duplikasi. Re-sync massal menyebar job dengan jeda 1 detik agar antrean tidak dibanjiri sekaligus. Payload/respons tidak di-log. Menu `satusehat.pemetaan`: master belum terpetakan (pemeriksaan/parameter lab→LOINC & spesimen, nakes→IHS). Pemetaan obat→KFA tidak lagi menjadi prasyarat selama D33.

## 10. Pengujian

`SatuSehatClient` (interface) + `FakeSatuSehatClient`. Tes: tiap siklus Encounter; urutan & ketergantungan; retry/gagal permanen; satu ServiceRequest per kode; banyak Observation per TTV (sub_kunci); idempotensi PUT; prasyarat belum terpetakan; Composition hanya setelah Encounter finished; tidak ada baris sinkronisasi untuk Condition/Medication* saat resep diterbitkan atau diserahkan; simpan data medis tetap sukses saat SATUSEHAT mati. Uji end-to-end hanya di sandbox.
