# Pencarian & Penyimpanan IHS (7A.2)

Sumber resmi (dibaca 9 Desember 2026, portal SATUSEHAT v7.25):

- MPI / Patient: <https://satusehat.kemkes.go.id/platform/docs/id/master-data/master-patient-index/rest-api-mpi/>
- Practitioner: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/onboardings/apis/practitioner/>
- Location: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/onboardings/apis/location/>
- Endpoint: <https://satusehat.kemkes.go.id/platform/docs/id/postman-workshop/endpoint-information/>

## Pencarian

| Tujuan | Request | Hasil yang diambil |
|---|---|---|
| `mtr_pasien.ihs_number` | `GET /Patient?identifier=https://fhir.kemkes.go.id/id/nik\|<nik>` | `Bundle.entry[0].resource.id` |
| `mtr_dokter.ihs_practitioner_id` | `GET /Practitioner?identifier=https://fhir.kemkes.go.id/id/nik\|<nik>` | `Bundle.entry[0].resource.id` |
| `mtr_nakes.ihs_practitioner_id` | `GET /Practitioner?identifier=https://fhir.kemkes.go.id/id/nik\|<nik>` | `Bundle.entry[0].resource.id` |
| Verifikasi `mtr_poli.ihs_location_id` / `mtr_lokasi.ihs_location_id` | `GET /Location/{id}` | `Location.id` harus sama dengan ID lokal |

Parameter `identifier` wajib memakai format sistem NIK di atas. Pencarian tidak diulang bila kolom IHS lokal sudah terisi.

Pencarian dijalankan lewat job `CariIhsJob` di antrean `satusehat`; controller hanya menjadwalkan dan membaca hasil dari cache. Request web tidak memanggil API SATUSEHAT secara langsung.

## Aturan implementasi

- `IhsService::pasien()`, `dokter()`, `nakes()`, `lokasi()` mengembalikan `HasilKirim`.
- NIK hanya dipakai di URL request; tidak ditulis ke log, pesan galat, atau respons aplikasi.
- NIK kosong, hasil pencarian kosong, hasil ganda, dan respons tanpa `id` → `Permanen` dengan pesan yang menyebut subjek (pasien/dokter/tenaga kesehatan), tanpa nilai NIK.
- Timeout/5xx dari client diteruskan sebagai `Sementara`.
- Penolakan `4xx` saat pencarian dikembalikan sebagai pesan umum tanpa meneruskan detail respons (detail bisa memuat NIK).
- `Location` yang tidak ditemukan (404) → pesan "IHS Location poli/lokasi <kode> tidak ditemukan di SATUSEHAT".
- `mtr_dokter.nik_hash` (HMAC-SHA256, sama seperti pasien/nakes) dipakai untuk validasi NIK duplikat; IHS Practitioner unik di `mtr_dokter` dan `mtr_nakes`, IHS Number unik di `mtr_pasien`.
- Setelah deploy untuk data lama, jalankan `php artisan dokter:hash-ulang-nik` (dan `nakes:hash-ulang-nik`) agar validasi duplikat NIK bekerja.
