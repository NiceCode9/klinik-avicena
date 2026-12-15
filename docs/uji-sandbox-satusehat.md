# Checklist Uji Sandbox SATUSEHAT — SIM Klinik Avicena

> Dokumen uji manual. Tidak ada kode produksi di sini.
> Setup lokal/sandbox: `docs/instalasi-percobaan.md`. Setup server: `docs/instalasi-produksi.md`.
> **Lingkungan:** sandbox SATUSEHAT saja. Jangan memakai data pasien asli tanpa izin; gunakan data dummy resmi.
> **Aturan aman:** jangan menempel NIK, payload, respons, atau token di tiket/chat/log. Bukti cukup berupa ID `sts_sinkronisasi` dan hasil halaman detail yang dibuka dengan izin `ubah`.

## 0. Informasi sesi

| Item | Isi |
|---|---|
| Tanggal uji | |
| Penguji | |
| Commit / build | |
| Lingkungan | sandbox |
| Database | |
| Catatan umum | |

Persiapan awal:

- [ ] Backup database uji sebelum mulai.
- [ ] Pastikan tidak ada data pasien produksi di database uji.
- [ ] Siapkan akun untuk peran admin, dokter, perawat, petugas lab, apoteker, dan kasir.
- [ ] Buka halaman **Monitor & Re-sync** dan **Kesiapan Data** di tab terpisah.

## 1. Konfigurasi & layanan

| Pemeriksaan | Cara | Kriteria lulus | Hasil | Catatan |
|---|---|---|---|---|
| Environment sandbox | `.env`: `SATUSEHAT_ENV=sandbox` | `php artisan config:show satusehat.fhir_base_url` menunjuk host sandbox `api-satusehat-stg...` | | |
| Kredensial | `SATUSEHAT_CLIENT_ID`, `SATUSEHAT_CLIENT_SECRET` terisi | Token berhasil diambil saat job pertama berjalan; tidak ada token di log | | |
| Organization | `SATUSEHAT_ORGANIZATION_ID` terisi | Sama dengan Organization IHS klinik di master SATUSEHAT | | |
| Service type apotek | `SATUSEHAT_SERVICE_TYPE_APOTEK=64`, `SATUSEHAT_NAMA_SERVICE_TYPE_APOTEK=Pharmacy`, `SATUSEHAT_SERVICE_TYPE_APOTEK_SYSTEM=http://terminology.hl7.org/CodeSystem/service-type` | Terisi bila apotek umum diuji; nilai resmi dari Pelayanan Kefarmasian §2; bila kosong, job apotek gagal dengan pesan jelas | | |
| Cache config | `php artisan config:clear` | Perubahan `.env` terbaca | | |
| Migrasi & seed | `php artisan migrate --seed` | Selesai tanpa galat | | |
| Menu | `php artisan menu:sinkron` | Menu SATUSEHAT muncul dan hak akses admin penuh | | |
| Queue worker | `php artisan queue:work --queue=satusehat,default` | Worker aktif; job `satusehat` diproses | | |
| Failed jobs | `php artisan queue:failed` | Kosong sebelum uji atau semua kegagalan lama sudah diketahui | | |
| Tes otomatis | `php artisan test --compact` | Semua tes lulus sebelum uji manual | | |
| Jam & zona waktu | `APP_TIMEZONE=Asia/Jakarta` | Waktu payload UTC+00; selisih WIB -7 jam | | |

### 1.1 Akun uji per peran

Jalankan sekali di database lokal/sandbox:

```bash
php artisan db:seed --class=PenggunaUjiSeeder
```

| Username | Peran | Kata sandi |
|---|---|---|
| `admin.uji` | admin | `password` |
| `resepsionis.uji` | resepsionis | `password` |
| `perawat.uji` | perawat | `password` |
| `dokter.uji` | dokter | `password` |
| `petugas_lab.uji` | petugas lab | `password` |
| `apoteker.uji` | apoteker | `password` |
| `kasir.uji` | kasir | `password` |

Seeder ini hanya untuk lokal/testing, diblokir di production, dan membuat/menautkan data dokter/nakes pendukung. Peran `kasir` dibuka khusus untuk pengujian pembayaran; default produksi tetap mengikuti D37.

## 2. Master & IHS

### 2.1 Registrasi prasyarat (sekali, di luar aplikasi)

| # | Langkah | Kriteria lulus | Hasil | Catatan |
|---|---|---|---|---|
| P1 | Registrasi fasyankes / **Organization** di portal SATUSEHAT atau lewat Dinkes | Organization IHS diterima dan sama dengan `SATUSEHAT_ORGANIZATION_ID` | | |
| P2 | Registrasi **Location** untuk setiap poli dan apotek | IHS Location tersimpan di `mtr_poli.ihs_location_id` / `mtr_lokasi.ihs_location_id`; bisa ditarik lewat Sync Location | | |
| P3 | Pastikan **Practitioner** dokter/nakes sudah terdaftar | Pencarian NIK mengembalikan IHS Practitioner yang benar | | |
| P4 | Pastikan pasien uji punya **IHS Patient** dari MPI | `mtr_pasien.ihs_number` terisi | | |

### 2.2 Master aplikasi

| Kebutuhan | Tempat | Kriteria lulus | Hasil | Catatan |
|---|---|---|---|---|
| Organization terdaftar | Portal SATUSEHAT | Organization IHS klinik aktif | | |
| Sync Organization | Kesiapan Data → tombol Sync pada kartu Organization | `mtr_organization` berisi IHS, nama, alamat/kontak; flash sukses | | |
| Sync Location | Kesiapan Data → tombol Sync pada kartu Location | `mtr_lokasi` bertambah/tertaut; flash menyebut jumlah dibaca/baru/diperbarui; data lokal tidak dihapus | | |
| Location poli | Master Poli | `kode_tipe_pelayanan` dan `ihs_location_id` terisi; serviceType tampil benar di payload Encounter | | |
| Location apotek | Master Lokasi kode `APT` | `ihs_location_id` terisi (bila apotek umum diuji) | | |
| Practitioner dokter | Master Dokter | `ihs_practitioner_id` terisi untuk dokter yang menerima kunjungan | | |
| Practitioner nakes | Master Tenaga Kesehatan | `ihs_practitioner_id` terisi untuk perawat/lab/apoteker yang menjadi collector/performer | | |
| Pasien | Master Pasien | `ihs_number` terisi | | |
| Data dummy resmi | `php artisan db:seed --class=SatuSehatDummySeeder` | 10 pasien + 10 baris practitioner (8 dokter, 2 nakes) dummy dimuat; hanya untuk lokal/sandbox | | |
| Backfill hash dokter/nakes | `php artisan dokter:hash-ulang-nik`, `php artisan nakes:hash-ulang-nik` | Semua dokter/nakes dengan NIK punya `nik_hash`; validasi duplikat NIK bekerja | | |
| Pencarian IHS | Menu Kesiapan Data | Klik Cari IHS menjadwalkan job; setelah worker `satusehat` memproses, IHS tersimpan dan halaman menampilkan hasil | | |
| Catatan pencarian sandbox | Menu Kesiapan Data | NIK dummy bersama tidak selalu satu-ke-satu; cocokkan nama/tanggal lahir dan catat IHS yang dipakai | | |
| LOINC pemeriksaan | Master Pemeriksaan Lab | `kode_loinc` panel terisi bila dikirim | | |
| LOINC parameter | Menu Parameter Lab / Master Pemeriksaan Lab → parameter | `kode_loinc`, `satuan_ucum`, `jenis_nilai` terisi | | |
| SNOMED spesimen | Master Pemeriksaan Lab / `php artisan lab:petakan-spesimen` (dry-run dulu; peta per bidang di `docs/superpowers/specs/2026-12-15-snomed-mapping-lab-design.md`) | `kode_spesimen` panel terpetakan ke konsep specimen (`concept_id` di `mtr_snomed` berterm "specimen"); picker field spesimen hanya menawarkan konsep specimen | | |
| Impor terminologi | `php artisan satusehat:impor-terminologi loinc-lab <file XLSX resmi>` (jalankan untuk tiap file; union per kode, sheet Answer masuk `mtr_loinc_answer`) atau `snomed ...`; master radiologi: `php artisan radiologi:impor <xlsx harga>` | Kode LOINC ada di `mtr_loinc_lab` (loinc.org), kode SNOMED ada di `mtr_snomed`, radiologi ada di `mtr_radiologi` | | |
| Mapping input lab | `docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx` + `Daftar_Harga_Laboratorium_Radiologi.xlsx`, impor via `php artisan lab:impor-master ...` (mode `--dry-run` untuk laporan); untuk Navicat: `docs/csvdata/navicat_lab_import.sql` (panel+parameter+bidang+pivot). CSV turunan lama (`import_lab_*`, `layanan_pemeriksaan_lab`) sudah dihapus | Panel/parameter/harga sudah dipetakan; parameter dapat dikelola manual di menu Parameter Lab; LOINC/SNOMED/UCUM dilengkapi manual; SQL hanya untuk database uji kosong | | |
| Kode TTV | `config/satusehat.php` | Sembilan ukuran tersedia; tidak ada nilai kosong yang dikirim | | |
| Cara keluar | `config/satusehat.php` | `pulang`, `dirujuk`, `kontrol_lagi` terpetakan | | |
| Hak akses | Menu Hak Akses | Peran uji punya izin `satusehat.sinkronisasi` lihat/ubah sesuai kebutuhan | | |

## 3. Skenario utama — kunjungan poli

Isi kolom **Hasil** dengan `Lulus`, `Gagal`, atau `Blocked`.

| # | Langkah | Bukti yang dicek | Hasil | Catatan |
|---|---|---|---|---|
| A1 | Daftarkan pasien dan kunjungan poli baru | `sts_sinkronisasi`: `Encounter` POST `arrived` = `berhasil`; `reg_kunjungan.ihs_encounter_id` terisi; respons memuat `Encounter.id` | | |
| A2 | Simpan TTV (isi beberapa ukuran, biarkan sebagian kosong) | Satu baris Observation per ukuran terisi; sub_kunci sesuai nama ukuran; ukuran kosong tidak dibuat; subject `Patient/{ihs}` | | |
| A3 | Dokter klik **Mulai Pemeriksaan** | `Encounter` PUT `in-progress` = `berhasil`; payload memuat status `in-progress` dan `statusHistory` | | |
| A4 | Dokter isi SOAP + satu diagnosis primer + cara keluar, lalu finalisasi | `Condition` POST = `berhasil`; `Encounter` PUT `finished` = `berhasil`; payload memuat `diagnosis` ke Condition, `dischargeDisposition`, `length`; `erm_diagnosis.ihs_condition_id` terisi | | |
| A5 | Buat permintaan lab dari poli | Satu `ServiceRequest` per `lab_permintaan_detail`; semuanya `berhasil`; `basedOn`/requester benar | | |
| A6 | Catat spesimen dan ubah status ke `diambil`, lalu `diterima` | `Specimen` baru dikirim setelah status `diambil`/`diterima`; `Specimen.request` memuat semua ServiceRequest tertaut; status `available` | | |
| A7 | Isi hasil lab dan klik **Kunci Hasil** | Satu `Observation` per baris `lab_hasil`; `valueQuantity` + UCUM untuk numerik; `valueString` untuk kualitatif; `interpretation` N/L/H/AA; `basedOn` ServiceRequest dan `specimen` benar | | |
| A8 | Apotek: terbitkan resep → validasi → serahkan | Alur lokal selesai; **tidak ada** baris `Medication`, `MedicationRequest`, atau `MedicationDispense` (D33) | | |
| A9 | Kasir konfirmasi pembayaran sampai kunjungan `selesai` | `Composition` POST = `berhasil`; section Anamnesis/Pemeriksaan Fisik/Penunjang/Diagnosis/Farmasi/Rencana sesuai isi; semua `entry` memakai IHS ID yang benar; `pesan_galat` kosong bila semua induk berhasil | | |
| A10 | Buka **Monitor & Re-sync** | Rasio Composition:Encounter hari ini = 1:1 (atau sesuai jumlah kunjungan uji); badge gagal tidak muncul | | |
| A11 | Buka detail Composition, lalu **Perbarui (PUT)** | Halaman detail menampilkan payload/respons; Re-sync mengubah status ke `menunggu` lalu `berhasil` dengan `ihs_id` yang sama; tidak ada baris/resource baru | | |
| A12 | Ekspor CSV kegagalan | CSV terunduh, berisi pesan galat, tidak berisi payload/NIK | | |

Catatan urutan: Encounter `finished` menunggu Condition; Composition menunggu Encounter `finished` + Condition + Observation + ServiceRequest + Specimen. Bila salah satu masih `menunggu`, Composition juga menunggu (bukan gagal).

## 4. Skenario lab mandiri & apotek umum

| # | Langkah | Bukti yang dicek | Hasil | Catatan |
|---|---|---|---|---|
| B1 | Daftarkan lab mandiri, buat permintaan, spesimen, hasil, kunci | `Encounter` POST `arrived`, `ServiceRequest`, `Specimen`, `Observation` berhasil; location/praktisi memakai poli LAB dan dokter lab | | |
| B2 | Selesaikan kunjungan lab mandiri | Tidak ada `Encounter` PUT `finished` dan tidak ada Composition; ini keterbatasan yang diketahui (TODO) | | |
| C1 | Daftarkan apotek umum dan lakukan penjualan | `Encounter` POST `arrived` berhasil; serviceType/location apotek benar; tidak ada resource Medication* | | |
| C2 | Selesaikan kunjungan apotek umum | Tidak ada `Encounter` PUT `finished`; ini keterbatasan yang diketahui (TODO) | | |

## 5. Skenario negatif & gangguan

| # | Skenario | Cara memicu | Hasil yang diharapkan | Hasil | Catatan |
|---|---|---|---|---|---|
| N1 | Pasien tanpa IHS | Kosongkan `ihs_number` pasien uji, daftarkan kunjungan | Baris `gagal` dengan pesan IHS pasien; tidak ada HTTP | | |
| N2 | Dokter tanpa IHS | Kosongkan `ihs_practitioner_id` dokter uji | Baris Condition/Encounter `gagal` dengan pesan IHS dokter; tanpa HTTP | | |
| N3 | Poli tanpa serviceType/location | Kosongkan `kode_tipe_pelayanan`/`ihs_location_id` | Encounter `gagal` dengan pesan serviceType/location; tanpa HTTP | | |
| N4 | Parameter lab tanpa LOINC | Kosongkan `kode_loinc` parameter | Observation `gagal` dengan pesan LOINC; tanpa HTTP | | |
| N5 | Numerik tanpa UCUM | Kosongkan `satuan_ucum` | Observation `gagal` dengan pesan UCUM; tanpa HTTP | | |
| N6 | Spesimen `UNSPECIFIED`/non-SNOMED | Isi `kode_spesimen` yang tidak ada di terminologi | Specimen `gagal` dengan pesan spesimen; tanpa HTTP | | |
| N7 | Resume tanpa isi | Kunjungan tanpa SOAP/TTV/lab/diagnosis/resep | Composition `gagal` dengan pesan "belum memiliki isi"; tanpa HTTP | | |
| N8 | Timeout jaringan | Hentikan jaringan atau pakai proxy yang menahan respons melebihi `SATUSEHAT_TIMEOUT` | Job retry hingga 4 percobaan (jeda 60/300/900 detik); baris tetap `menunggu` saat retry, lalu `gagal`; setelah pulih, Re-sync berhasil | | |
| N9 | 5xx dari SATUSEHAT | Proxy lokal mengembalikan 503 | Diperlakukan sementara, retry; tidak langsung `gagal` | | |
| N10 | 4xx validasi | Kirim LOINC/IHS yang sengaja salah | `gagal` permanen tanpa retry berulang; pesan galat jelas; Re-sync setelah diperbaiki | | |
| N11 | 401 | Proxy mengembalikan 401 | Client refresh token sekali lalu ulang request; bila tetap 401 → `gagal` permanen | | |
| N12 | 409 duplikat setelah timeout | Matikan jaringan setelah request terkirim, atau proxy mengembalikan 409 | Saat ini 409 diklasifikasikan sementara; catat perilaku dan jangan klaim idempoten sebelum diverifikasi | | |
| N13 | Queue worker mati | Hentikan worker saat kunjungan berjalan | Request web tetap cepat; baris `menunggu`; setelah worker hidup, job diproses | | |
| N14 | Re-sync massal | Buat ±20 baris gagal, klik **Re-sync semua gagal** | Job dijadwalkan dengan jeda ±1 detik; antrean tidak dibanjiri; tidak ada baris ganda | | |
| N15 | Klik Re-sync berulang | Klik dua kali pada baris yang sama | Job unik tidak menggandakan; baris tetap satu; status kembali `menunggu` | | |
| N16 | Composition dengan induk gagal | Buat satu Observation lab gagal, lalu selesaikan kunjungan | Composition tetap dikirim; `pesan_galat` menyebut induk gagal; resource yang berhasil tetap dirujuk | | |
| N17 | Composition dengan induk menunggu | Tahan worker saat salah satu induk belum selesai | Composition menunggu lewat `TungguIndukJob`; tidak gagal permanen | | |
| N18 | Tidak ada panggilan SATUSEHAT di request web | Hentikan worker, lakukan pendaftaran/TTV/pemeriksaan | Halaman tetap responsif; tidak ada request jaringan ke SATUSEHAT dari web | | |

## 6. Monitoring, keamanan, dan bukti

| Pemeriksaan | Kriteria lulus | Hasil | Catatan |
|---|---|---|---|
| Badge dashboard | Jumlah `gagal` tampil di dashboard admin dan mengarah ke Monitor | | |
| Izin lihat | Pengguna tanpa izin `satusehat.sinkronisasi` tidak melihat menu dan mendapat 403 pada URL langsung | | |
| Izin detail | Pengguna hanya `lihat` tidak bisa membuka detail payload/Re-sync; pengguna `ubah` bisa | | |
| Ekspor CSV | CSV mengikuti filter tanggal/jenis, memuat pesan galat, tidak memuat payload | | |
| Log bersih | `storage/logs/laravel.log` tidak memuat NIK, payload, respons, atau token | | |
| `failed_jobs` | Kegagalan yang sudah ditangani muncul di Monitor dan `failed_jobs` | | |
| Rasio | Composition:Encounter hari ini masuk akal dengan jumlah kunjungan uji | | |
| Bukti | Simpan ID `sts_sinkronisasi` + screenshot halaman detail (bukan isi payload) | | |

## 7. TODO(verifikasi-resmi) yang tersisa

| Area | TODO | Dokumen sumber | Dampak bila salah |
|---|---|---|---|
| Encounter | Extension `EncounterToFacility`, `EncounterToSpecialty`, `EncounterToEpisode`, `HealthcareService`, `serviceClass` belum dikirim | `satusehat-payload-encounter.md` | Data layanan belum lengkap; verifikasi apakah wajib di sandbox |
| Encounter | Kebijakan kunjungan `batal` belum ditetapkan | `satusehat-payload-encounter.md` | Kunjungan batal tidak dikirim |
| Encounter | POST idempotency setelah timeout; 409 masih sementara | `satusehat-payload-encounter.md`, `satusehat-fondasi.md` | Potensi duplikat bila server sudah membuat resource |
| Encounter | Backfill kunjungan aktif saat cutover | `satusehat-payload-encounter.md` | Kunjungan lama bisa tanpa `arrived` |
| Condition | ICD-10 saja; belum ada SNOMED parity | `satusehat-payload-condition.md` | Condition bisa ditolak bila SNOMED wajib |
| Condition | `recorder`, `recordedDate`, `onsetDateTime`, `verificationStatus` belum dikirim | `satusehat-payload-condition.md` | Data diagnosis belum lengkap |
| Lab | Kode KPTL pada ServiceRequest belum dikirim | `satusehat-payload-lab.md` | Kode permintaan bisa kurang lengkap |
| Lab | `Specimen.receivedTime`, `transportedTime`, `collection.method/bodySite/quantity/fastingStatus`, `processing` belum dikirim | `satusehat-payload-lab.md` | Data pra-analitik belum lengkap |
| Lab | `ServiceRequest.performer` belum dikirim | `satusehat-payload-lab.md` | Penanggung jawab lab tidak tercatat |
| Observation lab | Kualitatif memakai `valueString`, bukan `valueCodeableConcept` SNOMED | `satusehat-payload-observation.md` | Nilai kualitatif bisa tidak sesuai profil |
| Observation lab | `performer` Organization dan `dataAbsentReason` belum dikirim | `satusehat-payload-observation.md` | Data pelaksana/alasan kosong belum lengkap |
| Observation TTV | Tekanan darah satu panel `85354-9`; contoh Postman memakai dua Observation terpisah | `satusehat-payload-observation.md` | Bisa ditolak/dianggap berbeda oleh SATUSEHAT |
| Observation TTV | Kode SpO2 `59408-5`, gula `2339-0`, nyeri `72514-3` belum ada di contoh Postman TTV | `satusehat-payload-observation.md` | Kode bisa tidak sesuai konteks |
| Observation TTV | `performer` Organization dan `dataAbsentReason` belum dikirim | `satusehat-payload-observation.md` | Sama seperti lab |
| Composition | Narasi XHTML sederhana; section Fungsional/Perencanaan/Diet/Edukasi/Kondisi Pulang/Perjalanan belum diisi | `satusehat-payload-composition.md` | Resume belum selengkap contoh resmi |
| Composition | Obat hanya narasi; Medication* di luar cakupan D33 | `satusehat-payload-composition.md` | Bila Medication* diwajibkan, perlu keputusan baru |
| Composition | POST idempotency setelah timeout | `satusehat-payload-composition.md` | Potensi duplikat |
| Autentikasi | Tidak ada TODO implementasi; kode TTV sudah diisi di 7C.3 | `satusehat-payload-auth.md` | — |

## 8. Checklist konfirmasi regulasi (Dinkes/Kemenkes)

Jawab bersama PIC klinik; jangan menganggap dokumen ini sebagai dasar hukum.

| # | Pertanyaan | Jawaban (isi manual) | PIC / tanggal |
|---|---|---|---|
| R1 | Apa kewajiban SATUSEHAT untuk klinik kami (jenis, jumlah poli, jam layanan)? | | |
| R2 | Resource minimum apa yang dinilai dan tenggatnya? | | |
| R3 | Apakah Condition wajib memakai SNOMED, atau ICD-10 saja diterima? | | |
| R4 | Apakah Medication/MedicationRequest/MedicationDispense wajib untuk klinik dengan e-resep? | | |
| R5 | Apakah DiagnosticReport laboratorium wajib? | | |
| R6 | Apakah data TTV dan hasil lab wajib dikirim seluruhnya? | | |
| R7 | Bagaimana penggunaan NIK/IHS, consent pasien, dan retensi data? | | |
| R8 | Bagaimana mekanisme pelaporan gangguan/kegagalan kirim? | | |
| R9 | Siapa kontak onboarding sandbox → production dan rotasi client secret? | | |
| R10 | Apakah data dummy resmi boleh dipakai di sandbox dan data apa yang dilarang di production? | | |
| R11 | Bukti/berita acara apa yang perlu disimpan untuk audit? | | |

## 9. Ringkasan hasil

| Skenario | Hasil | Bukti (ID `sts_sinkronisasi`/screenshot) | Catatan |
|---|---|---|---|
| A. Kunjungan poli end-to-end | | | |
| B. Lab mandiri | | | |
| C. Apotek umum | | | |
| N. Skenario negatif & gangguan | | | |

| Kesimpulan | Isi |
|---|---|
| Tanggal selesai | |
| Penguji | |
| Jumlah lulus/gagal/blocked | |
| Risiko yang diterima | |
| Tindak lanjut | |
