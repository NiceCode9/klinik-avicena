# Dokumentasi Integrasi SATUSEHAT v1 — SIM Klinik Avicena

Tanggal: 22 Desember 2026
Branch: `fitur/satusehat-integrasi-v1`
Status: **alur sandbox terbukti terkirim end-to-end** (Encounter, Condition,
Observation TTV, ServiceRequest, Specimen, Observation lab, Composition)
setelah perbaikan performer, UCUM `/mm3`, dan pemisahan lokasi per environment.

Dokumen ini adalah rangkuman sesi implementasi dan uji coba: alur tiap
resource, error yang ditemui beserta penanganannya, pemetaan master, dan
panduan import (manual lewat UI vs command). Dokumen pendamping:
`docs/satusehat.md`, `docs/satusehat-payload-*.md`, `docs/satusehat-gap.md`,
`docs/satusehat-pemetaan-spesimen.md`, `docs/satusehat-usulan-ucum.md`,
`docs/instalasi-percobaan.md` (sandbox), `docs/instalasi-produksi.md`
(production), `docs/uji-sandbox-satusehat.md`.

---

## 1. Arsitektur pengiriman

Pengiriman **tidak pernah** dilakukan langsung dari halaman/permintaan web.
Alurnya event-driven lewat antrean:

```text
Service domain selesai transaksi
  -> event (ShouldDispatchAfterCommit)
  -> Listener SATUSEHAT membuat baris sts_sinkronisasi (status menunggu)
     + relasi induk di sts_sinkronisasi_dependen
  -> SatuSehatSyncJob masuk antrean "satusehat"
  -> queue worker: php artisan queue:work --queue=satusehat,default
       1. cek induk: menunggu -> TungguIndukJob (tunda 1 menit, bukan gagal)
                     gagal    -> baris ini ikut gagal (kecuali Composition)
       2. susun payload lewat PayloadBuilder per jenis resource
       3. ambil token (sts_token, per environment; refresh paksa sekali bila 401)
       4. POST/PUT ke {fhir_base_url}/{Resource}
       5. berhasil -> simpan ihs_id (+ salin ke kolom domain bila relevan),
                      lepas job anaknya
          galat sementara (5xx/408/409/425/429/token) -> retry antrean
          galat permanen -> status gagal + pesan_galat (Monitor & Re-sync)
```

Konsekuensi praktisnya:

- **Tanpa worker menyala, tidak ada yang terkirim** — semua berhenti di `menunggu`.
- Baris berstatus `gagal` tidak pernah diproses ulang otomatis; harus
  **Re-sync** dari Monitor SATUSEHAT (mengembalikan ke `menunggu` +
  mendispatch ulang).
- Prasyarat lokal yang belum lengkap menggagalkan baris **sebelum HTTP**
  (pesan jelas di `pesan_galat`), bukan ditolak server.
- Pencarian IHS (pasien/dokter/nakes/lokasi) adalah jalur terpisah:
  tombol Cari IHS di Kesiapan Data → `CariIhsJob` di antrean yang sama.

### Token per environment

Token disimpan di `sts_token` dengan kolom `lingkungan`
(`sandbox`/`production`, migrasi `2026_12_21_184049`). Pergantian
`SATUSEHAT_ENV` selalu mengambil/membuat token sesuai environment aktif;
token environment lain tidak dipakai ulang walau belum kedaluwarsa.
Baris lama tanpa lingkungan diperlakukan sebagai lingkungan aktif.

> Tetap ingat: mengganti **kredensial lain** (client/org) dalam environment
> yang sama tetap mengharuskan mengosongkan baris token environment itu,
> misalnya lewat tinker: `DB::table('sts_token')->where('lingkungan', config('satusehat.env'))->delete();`

### Environment dan Organization

| | Sandbox (uji coba) | Production |
|---|---|---|
| `SATUSEHAT_ENV` | `sandbox` | `production` |
| OAuth base | `https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1` | `https://api-satusehat.kemkes.go.id/oauth2/v1` |
| FHIR base | `https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1` | `https://api-satusehat.kemkes.go.id/fhir-r4/v1` |
| Organization | ID sandbox di `.env` | ID production di `.env` |

**Location, Patient, Practitioner, dan Organization adalah per-environment.**
ID yang ditarik dari production tidak dikenal sandbox, dan sebaliknya
(error `reference_not_found`).

---

## 2. Alur tiap resource

### 2.1 Prerequisites: Organization dan Location (Sync, GET saja)

- Menu **SATUSEHAT → Kesiapan Data** menyediakan Sync Organization dan Sync
  Location yang berjalan langsung di request web (pengecualian D55,
  disetujui 12 Des 2026). Tidak ada POST/PUT pembuatan dari aplikasi.
- Organization disimpan singleton di `mtr_organization`
  (`ihs_id`, nama, alamat, telepon, email, aktif).
- Location disimpan di `mtr_lokasi` (`kode`, `nama`, `ihs_location_id`, `aktif`),
  mengikuti paging `link.next`. Pencocokan saat sync: IHS ID → identifier
  lokal → nama. Sync tidak menghapus lokasi lokal yang hilang di server.
- **Hasil sync tidak otomatis menautkan poli.** `mtr_poli.ihs_location_id`
  tetap diisi manual lewat Master → Poli → Ubah.
- Verifikasi Location di Kesiapan Data hanya melakukan `GET /Location/{id}`
  untuk ID yang sudah terisi — ia **mengecek**, bukan membuat. ID dari
  environment lain akan selalu "tidak ditemukan".

### 2.2 Encounter

Tiga fase, satu resource yang diperbarui:

| Fase | Aksi | Terpicu oleh |
|---|---|---|
| `arrived` | POST | Kunjungan didaftarkan (`KunjunganDidaftarkan`) |
| `in-progress` | PUT | Pemeriksaan dimulai (`PemeriksaanDimulai`) |
| `finished` | PUT | Pemeriksaan selesai (`PemeriksaanSelesai`, listener kedua) |

- Prasyarat payload: `ihs_number` pasien, `no_kunjungan`, poli ber-
  `ihs_location_id` + `kode_tipe_pelayanan`, dokter ber-IHS, Organization ID
  terisi, waktu datang/mulai/selesai sesuai fase.
- `finished` membawa diagnosis (`DD`, rank), cara keluar, dan `length` (menit),
  serta selalu menyertakan `id` Encounter dari SATUSEHAT.
- Hadir untuk jenis kunjungan `poli`, `lab_mandiri` (poli `LAB`),
  dan `apotek_umum` (lokasi `APT`, praktisi dari petugas).
- Kunjungan yang dibatalkan setelah POST `arrived` **tidak punya mekanisme
  penutup** saat ini — Encounter-nya menggantung di server (diketahui, belum
  dikerjakan).

**serviceType per poli (status 22 Des 2026):**

| Poli | `kode_tipe_pelayanan` | Keterangan |
|---|---|---|
| `INT` Poli Internist | `419192003` Internal medicine | Contoh resmi Postman Rawat Jalan |
| `LAB` Laboratorium | `108252007` Laboratory procedure | Kode kategori lab resmi §10, terverifikasi di `mtr_snomed` |
| `APT` Apotek | — (tidak perlu) | Memakai config HL7 `64` Pharmacy |
| `UMUM`, `ANK`, `SPES`, `RAD`, `RADIO`, `SAMP` | masih kosong | Belum ada sumber resmi; sengaja tidak dikarang |

System poli/lab dari config `satusehat.service_type_system`
(default `http://snomed.info/sct`).

### 2.3 Observation TTV

- Terpicu saat TTV disimpan (`TtvDisimpan`), satu Observation per ukuran
  terisi (tekanan darah satu panel `85354-9` dengan komponen sistolik/
  diastolik — **form panel ini terbukti diterima sandbox**), induknya
  Encounter `arrived`.
- Performer diisi dari perawat pengambil bila ber-IHS.
- LOINC/UCUM TTV di `config/satusehat.php` (`satusehat.ttv`).

### 2.4 Condition (diagnosis)

- Terpicu saat pemeriksaan selesai, **satu payload per diagnosis ICD-10**
  (`erm_diagnosis`), listener didaftarkan sebelum Encounter `finished`
  agar Encounter menunggu semua Condition berhasil.
- Prasyarat: IHS pasien + Encounter `arrived` + master ICD-10 terisi.
  Berhasil → `ihs_id` disalin ke `erm_diagnosis.ihs_condition_id`.
- Isi saat ini hanya ICD-10 (tanpa padanan SNOMED) — **terbukti diterima
  sandbox** pada uji coba; paritas SNOMED tetap catatan verifikasi bila
  validasi production lebih ketat.

### 2.5 ServiceRequest lab

- Terpicu saat lab diminta (`LabDiminta`), dari dua jalur:
  - rujukan E-RM (`RujukanLabService`, requester = dokter perujuk),
  - lab mandiri (`LabMandiriService`, requester = dokter pendaftaran lab).
- Satu ServiceRequest per detail pemeriksaan (satu kode LOINC panel),
  induknya Encounter `arrived`.
- **`performer` wajib** (RuleNumber 10377): diisi dari **dokter lab pada
  permintaan** (`lab_permintaan.dokter_id`) sebagai **array**
  `[{reference, display}]` sesuai contoh resmi.
- Bila dokter lab belum dipilih/ber-IHS, job **menunda** barisnya
  (TungguIndukJob, percobaan tiap menit) — tidak digagalkan permanen.
- Bila dokter lab diubah (Antrean Lab) atau ditetapkan saat Kunci Hasil,
  aplikasi menjadwalkan **PUT pembaruan** ServiceRequest agar performer
  terbaru terkirim.

### 2.6 Specimen

- Terpicu saat spesimen diambil/diterima (`SpesimenDiambil`, dari catat
  pengambilan atau ubah status ke `diambil`/`diterima`).
- Induk: Encounter `arrived` + semua ServiceRequest terapaut yang berhasil.
- `type` diambil dari **snapshot transaksi** `lab_spesimen.kode_spesimen`
  (turunan panel saat pencatatan), divalidasi ada sebagai konsep specimen
  di `mtr_snomed`. Snapshot `UNSPECIFIED` ditolak builder sebelum HTTP.

### 2.7 Observation hasil lab

- Terpicu saat hasil lab **dikunci** (`LabDikunci`), satu Observation per
  baris `lab_hasil`.
- Induk: Encounter, ServiceRequest detail, dan Specimen bila detail tertaut.
- Prasyarat payload: LOINC parameter + UCUM untuk nilai numerik.
  Kualitatif dikirim sebagai `valueString`; interpretasi N/L/H/AA dari
  penanda hasil; `referenceRange.text` dari snapshot nilai rujukan hasil.
- Penanda otomatis dihitung dari rentang rujukan **sesuai jenis kelamin
  pasien** (kolom laki-laki vs perempuan di `mtr_parameter_lab`).

### 2.8 Composition (resume medis)

- Terpicu **hanya** saat status kunjungan menjadi `selesai`
  (`KunjunganSelesai`) dan hanya untuk jenis kunjungan `poli`.
-_isinya merujuk resource yang sudah berhasil saja_: Encounter `finished`
  (wajib ada), Condition, Observation TTV, ServiceRequest, Specimen,
  Observation lab. Induk yang gagal tidak memblokir Composition (D27) —
  yang berhasil tetap dirujuk dan alasannya dicatat di `pesan_galat`.
- Section yang dikirim hanya yang berisi, saat ini: Anamnesis (narasi),
  Pemeriksaan Fisik (TTV + head-to-toe narasi), Pemeriksaan Penunjang
  (lab), Diagnosis Akhir, Farmasi (narasi obat pulang), Rencana Tindak
  Lanjut. Terbukti terkirim pada uji coba.

### 2.9 Alur status kunjungan menuju Composition

Status kunjungan poli berubah **otomatis** (tidak ada tombol Selesai):

```text
terdaftar -> ttv -> menunggu -> diperiksa -> lab -> farmasi -> selesai
```

`StatusKunjunganService::sinkron()` dipanggil saat kunci hasil lab,
pemeriksaan selesai, resep, dan pembayaran. Target `selesai` untuk poli
hanya tercapai bila: semua permintaan lab terkunci, tagihan lab lunas,
dan tagihan farmasi lunas/batal. Kunjungan tanpa resep/tagihan farmasi
tidak akan mencapai `selesai` dengan sendirinya — catat sebagai celah alur
yang diketahui bila kasus itu dibutuhkan.

---

## 3. Alur lab operasional (di luar SATUSEHAT)

1. **Rujukan** — Dokter E-RM membuat rujukan lab → `lab_permintaan`
   (sumber `rujukan`) + detail. (*Lab mandiri*: pendaftaran lab oleh
   petugas dengan dokter perujuk dipilih saat pendaftaran.)
2. **Antrean Lab** — Petugas lab menekan Mulai Proses (status `diproses`,
   tercatat sebagai petugas) dan bila perlu menetapkan **Dokter Lab**
   di sini.
3. **Pengambilan Spesimen** — klik Catat Pengambilan pada baris permintaan:
   kode/nama specimen otomatis dari panel, status awal `diambil`.
   Ubah status ke `diterima` lewat Ubah Status. Hasil **hanya bisa diisi
   setelah specimen detail itu `diterima` dan tertaut**.
4. **Hasil Lab** — isi nilai per parameter; penanda otomatis. Simpan
   (belum terkunci, masih bisa diubah).
5. **Kunci Hasil** — wajib memilih Dokter Lab. Semua detail wajib punya
   hasil. Mengunci memicu tagihan lab + sinkron status kunjungan +
   pengiriman Observation hasil lab ke SATUSEHAT.
6. **Kasir** — lunaskan tagihan lab (dan farmasi bila ada). Saat lunas
   terakhir, status kunjungan menjadi `selesai` → Composition terbentuk.

Peran yang dibutuhkan: dokter E-RM (rujukan), petugas lab
(`lab.antrean`, `lab.spesimen`, `lab.hasil`), kasir. **Dokter lab bukan
akun login** — cukup record dokter ber-IHS yang dipilih pada langkah 2/5.

---

## 4. Pemetaan master (yang sudah diterapkan)

### 4.1 SNOMED specimen — command massal

- Command: `php artisan lab:petakan-spesimen [--dry-run]`
- Dictionary per `bidang` panel + override (Hapusan Darah → Peripheral
  blood `122551003`; HbA-1C → Blood `119297000`). Tabel lengkap dan
  alasannya: `docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md`.
- **Sudah di-apply di database lokal: 47/47 panel ber-kode specimen.**
- Picker field spesimen dibatasi ke konsep berterm "specimen" (616 konsep
  di `mtr_snomed`); validasi simpan panel menolak konsep non-specimen,
  kecuali nilai lama yang tidak berubah (grandfather untuk panel lama).
- Snapshot `lab_spesimen` lama yang sudah telanjur `UNSPECIFIED` **tidak**
  ikut berubah oleh command ini — perbaiki snapshot-nya langsung bila
  transaksi lama ingin di-re-sync.

### 4.2 UCUM parameter — command massal

- Command: `php artisan lab:petakan-ucum [--dry-run]`
- Dictionary satuan tampil → kode UCUM + override per parameter,
  disetujui 15 Desember 2026: `docs/satusehat-usulan-ucum.md`.
- **Sudah di-apply di database lokal: 44/48 parameter numerik ber-UCUM.**
- Koreksi satuan tampil yang ikut diterapkan: Globulin & Protein Total →
  `g/dL`, LED → `mm/jam` (UCUM `mm/h`), Eosinofil absolut → `10*3/uL`.
- Dilewati dengan sengaja: **Lekosit** (satuan ED sumbernya salah —
  menunggu koreksi klien ke `/uL`, lalu UCUM `10*3/uL`) dan 3 parameter
  mikroskopis faeces (`/lpk`, `/lpb` — belum ada padanan UCUM, menunggu
  keputusan analis).
- Parameter kualitatif (30) tidak butuh UCUM.

### 4.3 LOINC panel & parameter — matcher otomatis konservatif

- Command: `php artisan lab:petakan-loinc [--dry-run]`
- Mencocokkan nama/display/component + bonus satuan, difilter kesesuaian
  label **Permintaan** (panel) / **Hasil** (parameter), plus dictionary
  sinonim terverifikasi (SGOT→`1920-8`, SGPT→`1742-6`, Darah Lengkap→
  `57021-8`, LED→`30341-2`, HbA1c→`4548-4`, dst.).
- Hanya kandidat yakin (skor tinggi, margin jelas) yang ditulis;
  ambigu/tanpa kandidat dilaporkan, tidak ditebak.
- **Sudah di-apply di database lokal: 43/47 panel, 64/78 parameter.**
- Belum terpetakan (isi manual lewat picker):
  - Panel: Faeces Lengkap, Gol. Darah ABO, Waktu Pendarahan (BT), Widal
  - Parameter ambigu: Eritrosit (faeces), Lipid Total, Makroskopis Bau,
    Mikroskopis Epithel, Sisa Makanan (Amorph/Kista/Kristal/Telur
    + Sisa Serat Otot Polos), Widal Typi O/H & Paratypi A/B,
    Waktu Pendarahan (BT)
- Asumsi dictionary yang perlu sekilas diperiksa analis: varian
  *automated count* untuk komponen CBC/diff/HCT/Trombosit, dan TSHS →
  `11579-0` (sensitive ≤0,05).

### 4.4 Master lab dari XLSX klinik

- Command: `php artisan lab:impor-master <xlsx-layanan> <xlsx-harga> [--dry-run]`
- Panel dari grup `Nama Pemeriksaan`, parameter dari baris daun
  (sub-header grup menjadi awalan nama, mis. `HITUNG JENIS - Eosinofil`),
  `bidang` dari kolom Bidang/sheet, tarif dari daftar harga dengan peta
  alias. Baris yatim/kosong/`0` dan grup tanpa header dilewati + dilaporkan.
- Importer **tidak** mengisi LOINC/SNOMED/UCUM — itu tugas command
  pemetaan di atas dan picker manual.
- Hasil dry-run sumber asli: 47 panel, 78 parameter, 13 harga cocok;
  harga tanpa panel: Urin, Fungsi liver, Fungsi ginjal, Lemak lengkap
  (paket — keputusannya belum diambil, komponennya bertarif 0).

### 4.5 Terminologi LOINC & SNOMED (referensi)

- Command: `php artisan satusehat:impor-terminologi loinc-lab <berkas>`
  menerima CSV lama **dan** XLSX resmi (union per kode antar-file;
  sheet Answer masuk `mtr_loinc_answer` sebagai referensi, tanpa UI).
  File resmi yang dipakai: `Terminologi LOINC Laboratorium v1.1.xlsx`
  dan `Terminologi Patologi Klinik Bagian 2.xlsx` → total 2.408 kode.
  File resmi tambahan (mikrobiologi dsb.) tinggal ditambahkan per file.
- SNOMED: `php artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv`
  → 541.157 baris sinonim (325.856 konsep unik). **Tidak ada master UCUM
  resmi untuk diimpor** — UCUM dipetakan manual (seksi 4.2).
- Bedakan dengan tegas: `mtr_loinc_lab` (LOINC + examination Kemkes,
  picker LOINC hanya `code_of_system = loinc.org`), `mtr_snomed`
  (konsep+sinonim), `mtr_loinc_answer` (referensi jawaban kualitatif).

### 4.6 Master radiologi

- Tabel `mtr_radiologi` + command `php artisan radiologi:impor <xlsx-harga>`
  (38 item harga dari sheet Radiologi). Baru tabel + harga — belum ada
  alur klinis/transaksi radiologi, dan bukan fokus saat ini.

---

## 5. Import manual (lewat UI) vs command

| Data | Cara | Catatan |
|---|---|---|
| Terminologi LOINC (XLSX resmi) | **Command** `lab:petakan-*` bukan; `satusehat:impor-terminologi loinc-lab` per file | Union per kode, aman diulang |
| SNOMED | **Command** `satusehat:impor-terminologi snomed` | File ~51 MB, naikkan `memory_limit` |
| Answer List LOINC | Ikut command LOINC di atas | Referensi saja, tanpa menu |
| Master lab (panel+parameter+tarif) | **Command** `lab:impor-master` dari XLSX klinik | Dry-run dulu |
| UCUM / LOINC / specimen massal | **Command** `lab:petakan-*` | Hanya kandidat yakin; sisanya manual |
| Radiologi (harga) | **Command** `radiologi:impor` | Tabel saja |
| Organization & Location | **UI** Kesiapan Data → Sync | GET saja; production & sandbox terpisah |
| Location sandbox baru | Postman (resmi) atau script `buat-location-sandbox.php` | Lihat seksi 7.3 |
| Dokter | **Manual UI** Master → Dokter | Mengandung NIK terenkripsi + `nik_hash`; tidak dibuat seeder karena itu. Tentukan poli + IHS Practitioner ID |
| Pasien | Manual UI / seeder dummy (sandbox saja) | `SatuSehatDummySeeder`PRODUCTION DILARANG |
| Poli baru | Manual UI Master → Poli | Isi `ihs_location_id` dari sync + `kode_tipe_pelayanan` bila sudah resmi |
| Panel Urin Lengkap | Manual UI (Parameter Lab → Pemeriksaan Lab) | Belum dibuatkan data awalnya; specimen `122575003` |
| Obat | File `docs/csvdata/master obat.csv` sudah disimpan | **Belum ada importer-nya** — pekerjaan lanjutan |
| ICD-10 | Dump `docs/csvdata/mtr_icd10.sql` | Sudah ter-commit; impor manual ke DB bila perlu |

---

## 6. Error yang ditemui dan penanganannya

| # | Gejala | Akar masalah | Penanganan |
|---|---|---|---|
| 1 | Encounter `arrived` gagal: *"IHS Number pasien belum diisi."* lalu semua anak *"Induk gagal"* | Pasien uji belum punya IHS (Ami Pudjiastuti) | Cari IHS di Kesiapan Data (butuh NIK), atau pakai pasien ber-IHS. Gagal permanen untuk baris berantai itu — re-sync setelah prasyarat lengkap |
| 2 | `reference_not_found: Location/...` | Location production dipakai di sandbox (atau sebaliknya) | Environment harus sama: sync Location dari environment aktif, tautkan ulang poli. Token per-environment sudah diperbaiki (seksi 7.1) |
| 3 | Sync Location sandbox menghasilkan 0 lokasi | Organization sandbox memang belum punya Location (terverifikasi: Bundle `total: 0`) | Buat Location di sandbox dulu (Postman/script seksi 7.3), baru Sync |
| 4 | `ServiceRequest.performer` mandatory (Rule 10377) | Payload tidak mengirim performer | Kirim performer = dokter lab permintaan, sebagai **array** |
| 5 | Performer sudah terkirim tetapi tetap ditolak Rule 10377 | Format objek-tunggal, contoh resmi memakai array — validator membaca kosong | Ubah ke `[{reference, display}]` (commit `ceeebd9`) |
| 6 | Specimen: *"Kode spesimen SNOMED belum diisi (UNSPECIFIED)."* | Panel belum termapping saat spesimen dicatat; snapshot jatuh ke `UNSPECIFIED` | Apply `lab:petakan-spesimen`, perbaiki snapshot transaksi lama, re-sync. Specimen yatim (tidak tertaut detail) memang tidak akan lolos |
| 7 | Observation: *"Code not found: '/mm3' ... RuleNumber: 10012"* | `/mm3` bukan kode UCUM; benarnya `10*3/uL` | Betulkan dictionary UCUM (commit `9492e67`), apply ulang, re-sync baris itu. Composition tidak ikut gagal — ia memang belum terbentuk sebelum kunjungan `selesai` |
| 8 | Field hasil lab disabled semua | Spesimen detail belum `diterima` (aturan D22), atau permintaan sudah dikunci | Ubah status spesimen ke Diterima dulu, baru hasil bisa diisi |
| 9 | Composition tidak muncul setelah lab | Kunjungan belum `selesai` (tagihan lab/farmasi belum lunas) | Lunaskan tagihan di Kasir; kunjungan tanpa tagihan farmasi tidak akan selesai otomatis (celah diketahui, seksi 2.9) |
| 10 | Baris PUT *"Detail pemeriksaan lab tidak ditemukan."* / *"IHS ID belum tersedia untuk PUT."* | Baris sinkronisasi yatim dari percobaan lama (detail sudah tidak ada / POST induknya gagal) | Abaikan/hapus baris yatim itu; jangan re-sync massal membabi buta |
| 11 | Token environment tertukar setelah ganti `.env` | `sts_token` lama dipakai walau environment berubah | Sudah diperbaiki per-environment (seksi 1). Untuk ganti kredensial se-environment, kosongkan baris tokennya |
| 12 | Modal picker terminologi tidak terbuka sama sekali | Bundle Vite (ESM) tidak memasang `window.bootstrap`; DataTables v3 tidak mendaftarkan plugin jQuery bila jQuery belum ada saat core dimuat | `window.bootstrap` diekspos dari bundle; modal memakai konstruktor vanilla `new DataTable` (tanpa jQuery) |

Pelajaran umum dari kejadian di atas:

- **Pesan galat yang tidak berubah setelah perbaikan data** biasanya berarti
  barisnya berstatus `gagal` dan belum benar-benar di-re-sync — cek
  `jumlah_percobaan` dan `updated_at`, bukan hanya teks pesannya.
- **Payload** adalah bukti terbaik: selalu bandingkan payload tersimpan di
  baris dengan contoh resmi Postman sebelum menyimpulkan soal server.
- Re-sync massal ikut menjadwalkan baris yatim lama; lebih aman re-sync
  **per baris berurutan** (induk dulu, anak menyusul lewat `lepasAnak`).

---

## 7. Runbook

### 7.1 Uji coba sandbox

```bash
# 1) Specimen + master siap (sekali, aman diulang)
php artisan lab:petakan-spesimen --dry-run
php artisan lab:petakan-spesimen

# 2) Bersihkan antrean lama bila baru mulai (opsional, destruktif untuk antrean)
#    DB::table('sts_sinkronisasi_dependen')->delete(); DB::table('sts_sinkronisasi')->delete();

# 3) Data dummy resmi sandbox (dilarang di production)
php artisan db:seed --class=SatuSehatDummySeeder

# 4) Buat DUA kunjungan baru lewat UI: poli INT (dokter ber-IHS) dan lab mandiri.
#    TTV -> periksa (+ ICD-10) -> rujukan lab -> spesimen diterima ->
#    hasil -> kunci -> lunaskan tagihan di Kasir.

# 5) Worker di terminal terpisah selama uji coba
php artisan queue:work --queue=satusehat,default

# 6) Pantau
php artisan tinker --execute 'foreach (DB::table("sts_sinkronisasi")->orderBy("id")->get(["jenis_resource","sub_kunci","status","ihs_id","pesan_galat"]) as $r) echo json_encode($r).PHP_EOL;'
```

### 7.1a Location sandbox (bila Sync menghasilkan 0)

Buat lewat Postman (langkah di `docs/satusehat-pemetaan-spesimen.md`) atau
script PHP mandiri berikut bila tersedia di mesin Bapak:
`buat-location-sandbox.php` (mengambil token sandbox dari `.env`, membuat
Location `INT` dan `LAB`, memverifikasi dengan GET; menolak berjalan bila
`SATUSEHAT_ENV=production`). UUID sandbox hasil pembuatan 21 Des 2026
(contoh, bukan keharusan memakai yang sama):

- INT: `6d0feb5f-0be0-4a0f-a440-038ae1383bb3`
- LAB: `c2246d3a-65b6-45dd-8916-26108164194b`

Setelah dibuat: **Sync Location** di Kesiapan Data, lalu tautkan UUID-nya
ke poli `INT`/`LAB` di Master → Poli.

### 7.2 Production (server baru / fresh)

`migrate:fresh --seed` hanya untuk database baru — ia menghapus seluruh isi
termasuk hasil sync lokasi production dan pemetaan lokal; seed awalnya
hanya peran, poli dummy lama, metode bayar, pengaturan, admin, menu.
Urutan lengkapnya:

```bash
php artisan migrate:fresh --seed
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi LOINC Laboratorium v1.1.xlsx"
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi Patologi Klinik Bagian 2.xlsx"
php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv
php artisan radiologi:impor "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
php artisan lab:petakan-ucum
php artisan lab:petakan-loinc
php artisan lab:petakan-spesimen
```

Lalu manual lewat UI: Sync Organization/Location (production) → tautkan
poli ke lokasi → isi dokter (manual, ber-NIK) → lengkapi mapping sisa
(serviceType poli selain INT/LAB, LOINC ambigu, UCUM Lekosit/faeces,
panel Urin, keputusan paket & harga BPJS lab).

Di database yang sudah berjalan, jangan `migrate:fresh` — cukup `migrate`
untuk migrasi baru, lalu command pemetaan di atas.

### 7.3 Harian / troubleshooting

- Pantau menu **SATUSEHAT → Monitor & Re-sync**; ekspor CSV gagal tersedia
  di sana (tanpa payload/respons).
- Re-sync **per baris** mengikuti urutan induk → anak. Re-sync massal
  menjadwalkan semua yang gagal termasuk baris yatim lama.
- Gagal permanen yang sama berulang setelah data diperbaiki hampir selalu
  berarti barisnya belum di-re-sync (`jumlah_percobaan` tidak berubah).
- Membersihkan antrean uji coba lama: kosongkan `sts_sinkronisasi_dependen`
  lalu `sts_sinkronisasi`, dan `jobs`/`failed_jobs` antrean `satusehat` —
  hanya untuk database uji, jangan di production tanpa backup.

---

## 8. Yang belum selesai / perlu keputusan

1. **Lekosit**: satuan tampil `mg/dL` salah (nilai 4700–10300). Sampai klien
   memperbaikinya ke `/uL`, UCUM-nya dikosongkan dan Observation lab-nya
   tertahan prasyarat. Setelah diperbaiki: impor ulang master lab →
   `lab:petakan-ucum` (tambah override Lekosit) → re-sync.
2. **Mikroskopis faeces** (`/lpk`, `/lpb`): tidak ada padanan UCUM —
   keputusan analis (kualitatif vs anotasi vs lainnya).
3. **ANA TEST `UNITS` → `IU/mL`**: paling tentatif di tabel UCUM, konfirmasi
   ke analis sesuai kit yang dipakai.
4. **LOINC manual tersisa**: 4 panel (Faeces Lengkap, Gol. Darah ABO,
   Waktu Pendarahan, Widal) dan 14 parameter ambigu (seksi 4.3).
5. **serviceType poli** selain INT/LAB/APT: tunggu lampiran resmi /
   verifikasi sandbox; jangan mengarang.
6. **Panel Urin Lengkap**: dibuat dari nol di aplikasi (belum ada datanya).
7. **Paket Fungsi Liver/Ginjal/Lemak**: keputusan harga per paket vs per
   komponen belum diambil; komponennya kini bertarif 0.
8. **Harga BPJS lab**: sebagian besar belum dikirim klinik (catatan di
   file harga) dan belum dimodelkan selain radiologi.
9. **SNOMED Condition**: saat ini ICD-10 saja dan terbukti diterima sandbox;
   paritas SNOMED ditunda sampai ada bukti penolakan/mapping resmi.
10. **Kunjungan tanpa farmasi tidak mencapai `selesai`** (seksi 2.9) —
    perlu tombol/keputusan alur bila kasus itu dibutuhkan.
11. **Master obat**: file `docs/csvdata/master obat.csv` sudah disimpan,
    importer-nya belum dibuat.
12. **Composition lanjutan**: section resmi yang belum diisi (Diagnosis Awal,
    Tindakan, Diet, Edukasi, Kondisi Meninggalkan RS, dll.) menyusul bila
    datanya tersedia; Medication*/DiagnosticReport tetap di luar cakupan
    keputusan D33.

---

## 9. Inventaris data di `docs/csvdata/`

| File | Peran |
|---|---|
| `PEMERIKSAAN LAB_RO MITRA.xlsx` | Sumber kebenaran definisi layanan klinik (impor via `lab:impor-master`) |
| `Daftar_Harga_Laboratorium_Radiologi.xlsx` | Harga lab (17) + radiologi (38) |
| `Terminologi LOINC Laboratorium v1.1.xlsx` | Terminologi LOINC resmi v1.1 (termasuk Mikrobiologi/Molekuler) |
| `Terminologi Patologi Klinik Bagian 2.xlsx` | Terminologi LOINC resmi v1.2 (tambahan + Answer List) |
| `smis_ss_laboratory.csv` | CSV lama sumber `mtr_loinc_lab` awal (tetap diterima command) |
| `smis_ss_snomed.csv` | Sumber `mtr_snomed` (541.157 sinonim) |
| `mtr_icd10.sql` | Dump master ICD-10 (18.542 kode) |
| `master obat.csv` | Master obat klinik — **belum ada importernya** |
| `navicat_lab_import.sql` | Snapshot impor master lab untuk DB uji (dibangun dari DB; bukan sumber) |
| `satusehat-dummy-*.csv` | Data dummy sandbox resmi (seeder) |
| `Dokumen Kamus Rule Number (Error Code) - V2.0.csv` | Kamus galat validasi server |
| `Variabel Resource Rawat Jalan.xlsx` | Referensi variabel panduan rawat jalan |

File turunan lama (`layanan_pemeriksaan_lab.csv`, `import_lab_*.csv`,
`navicat_lab_pivot.sql`, `smis_lab_layanan.csv`, `smis_lab_hasil.csv`)
sudah dihapus dari repo karena salah/tidak lengkap; isinya masih bisa
dilihat dari histori git bila diperlukan.

---

## 10. Keputusan penting (ringkas)

- **D33/D51**: cakupan kirim = Encounter, Condition (diagnosis), Observation
  (TTV + lab), ServiceRequest, Specimen, Composition. Medication*/
  DiagnosticReport/Procedure di luar cakupan.
- **D27**: Composition menunggu induk yang masih menunggu; induk yang gagal
  tidak memblokir, yang berhasil tetap dirujuk + alasannya dicatat.
- **D55**: Sync Organization/Location boleh langsung di request web;
  selain itu semua lewat queue/event.
- **Token per environment** (21 Des 2026): token tidak lagi tertukar antar
  sandbox/production.
- **Pemetaan massal hanya untuk yang yakin**: UCUM, LOINC, dan specimen
  semuanya konservatif — yang ambigu dilaporkan untuk keputusan manual,
  bukan ditebak.
