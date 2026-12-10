# Payload & Alur Autentikasi SATUSEHAT (7A.1)

Sumber resmi (dibaca 9 Desember 2026, portal SATUSEHAT v7.25):

- Autentikasi: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/authentication/>
- Akses Token: <https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/authentication/apis/token/>
- Endpoint Information: <https://satusehat.kemkes.go.id/platform/docs/id/postman-workshop/endpoint-information/>

## Base URL

| Lingkungan | OAuth | FHIR |
|---|---|---|
| Sandbox | `https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1` | `https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1` |
| Production | `https://api-satusehat.kemkes.go.id/oauth2/v1` | `https://api-satusehat.kemkes.go.id/fhir-r4/v1` |

## Permintaan token

- **Method:** `POST`
- **URL sandbox:** `https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1/accesstoken`
- **Query:** `grant_type=client_credentials`
- **Header:** `Content-Type: application/x-www-form-urlencoded`
- **Body:** `client_id`, `client_secret`
- **Kredensial:** hanya dari `.env`, tidak ditulis di kode/log.

## Respons token

Properti yang dipakai:

- `access_token` — dipakai sebagai `Authorization: Bearer <access_token>`.
- `expires_in` — durasi token dalam detik (contoh `3599`).
- `token_type` — `BearerToken`.

Token disimpan di `sts_token` dengan cast `encrypted`; kedaluwarsa disimpan di `kedaluwarsa_pada`. Token diperbarui sebelum kedaluwarsa (buffer 60 detik). Setelah respons **401**, client memaksa satu kali refresh token lalu mengulang request sekali. Refresh paksa mengirim token yang gagal; jika proses lain sudah mengganti token di database, token baru itu dipakai tanpa memanggil endpoint lagi.

## Rate limit dan galat

- Setelah gagal autentikasi, hanya **1 request token per menit** per client; jangan refresh paralel. Refresh dilindungi cache lock.
- `4xx` autentikasi → `Permanen` (kredensial/parameter salah).
- `5xx`/timeout → `Sementara` (boleh retry).
- Respons galat resource berupa `OperationOutcome`; pesan diambil dari `issue[0].details.text`.

## Implementasi

| Komponen | Catatan |
|---|---|
| `config/satusehat.php` | `SATUSEHAT_ENV`, `SATUSEHAT_CLIENT_ID`, `SATUSEHAT_CLIENT_SECRET`, `SATUSEHAT_ORGANIZATION_ID`, timeout, buffer refresh |
| `TokenSatuSehatService` | Ambil/refresh token, lock, simpan ke `sts_token` |
| `HttpSatuSehatClient` | `get/post/put`, Bearer token, 401 refresh sekali, klasifikasi `HasilKirim` |
| `FakeSatuSehatClient` | Rekaman panggilan + respons siap pakai untuk tes |
| `HasilKirim` | `berhasil`, `ihsId`, `statusHttp`, `body`, `pesan`, `klasifikasi` |

`SATUSEHAT_ORGANIZATION_ID` **bukan** bagian dari request token; dipakai untuk payload Organization dan `Encounter.identifier.system`.

Catatan: contoh `curl` resmi memakai `--insecure`; client aplikasi **tidak** menonaktifkan verifikasi TLS.

## TODO

- Tidak ada TODO implementasi tersisa untuk autentikasi. Kode LOINC/UCUM TTV yang sempat dicatat di sini sudah diisi pada 7C.3 dan didokumentasikan di `satusehat-payload-observation.md`.
