# Instalasi Percobaan — Lokal / Sandbox

> Untuk server produksi, lihat `docs/instalasi-produksi.md`.
> Dokumen ini hanya untuk laptop/PC uji. Jangan memakai data pasien asli tanpa izin.

## 1. Prasyarat

- **CachyOS/Linux** dengan **lerd** (bukan Laravel Herd).
- PHP **8.3+** dengan ekstensi: `pdo_mysql`, `mbstring`, `openssl`, `tokenizer`, `xml`, `ctype`, `json`, `bcmath`, `fileinfo`, `curl`.
- MySQL **8** (bukan SQLite).
- Node.js **20.19+ / 22.12+** untuk Vite 8.
- Composer 2 dan Git.

Pastikan dari terminal yang memakai PHP/MySQL lerd:

```bash
php -v
composer -V
node -v
mysql --version
```

## 2. Clone dan dependensi

```bash
git clone -b fitur/satusehat-integrasi-v1 <URL_REPO> klinik-avicena
cd klinik-avicena

composer install
npm ci
npm run build
chmod -R ug+rwx storage bootstrap/cache
```

Jika `npm ci` gagal karena lock tidak cocok, gunakan `npm install`.

## 3. Konfigurasi `.env`

```bash
cp .env.example .env
php artisan key:generate
```

Edit `.env`:

```env
APP_URL=http://localhost:8000
APP_ENV=local
APP_DEBUG=true

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=klinik
DB_USERNAME=root
DB_PASSWORD=

QUEUE_CONNECTION=database
SESSION_DRIVER=database
CACHE_STORE=database

SATUSEHAT_ENV=sandbox
SATUSEHAT_CLIENT_ID=<client-id-sandbox>
SATUSEHAT_CLIENT_SECRET=<client-secret-sandbox>
SATUSEHAT_ORGANIZATION_ID=<organization-ihs>
SATUSEHAT_SERVICE_TYPE_APOTEK_SYSTEM=http://terminology.hl7.org/CodeSystem/service-type
SATUSEHAT_SERVICE_TYPE_APOTEK=64
SATUSEHAT_NAMA_SERVICE_TYPE_APOTEK=Pharmacy
```

Buat kunci NIK (wajib untuk menyimpan pasien/dokter/nakes):

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

Salin hasilnya ke `.env`:

```env
NIK_HMAC_KEY=<hasil-random-64-hex>
```

Jangan mengganti `NIK_HMAC_KEY` setelah ada data pasien/dokter/nakes. Jika memakai database lama, gunakan kunci yang sama.

## 4. Database dan data awal

Buat database `klinik` dan `klinik_test` (MySQL 8, `utf8mb4`):

```bash
mysql -u root -p -e "CREATE DATABASE klinik CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
mysql -u root -p -e "CREATE DATABASE klinik_test CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;"
```

Jalankan:

```bash
php artisan config:clear
php artisan migrate --seed
php artisan menu:sinkron
```

Akun admin awal:

```text
admin / ganti-kata-sandi-ini
```

Segera ganti kata sandinya.

### Data uji klinis

```bash
# 10 pasien + 8 dokter + 2 nakes dummy resmi SATUSEHAT
php artisan db:seed --class=SatuSehatDummySeeder

# Akun uji untuk setiap peran
php artisan db:seed --class=PenggunaUjiSeeder
```

Akun uji:

| Username | Peran | Kata sandi |
|---|---|---|
| `admin.uji` | admin | `password` |
| `resepsionis.uji` | resepsionis | `password` |
| `perawat.uji` | perawat | `password` |
| `dokter.uji` | dokter | `password` |
| `petugas_lab.uji` | petugas lab | `password` |
| `apoteker.uji` | apoteker | `password` |
| `kasir.uji` | kasir | `password` |

Seeder ini hanya untuk lokal/testing dan diblokir di production.

## 5. Import terminologi

Jalankan setelah migrasi:

```bash
# LOINC lab -> mtr_loinc_lab, union dari file XLSX resmi (jalankan berurutan;
# duplikat per kode dilewati, sheet Answer ikut masuk ke mtr_loinc_answer)
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi LOINC Laboratorium v1.1.xlsx"
php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi Patologi Klinik Bagian 2.xlsx"

# SNOMED -> mtr_snomed, semua sinonim per concept_id — file ~50 MB
php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv

# Master radiologi (tabel saja) dari sheet Radiologi file harga
php artisan radiologi:impor "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
```

File resmi lain dari portal SATUSEHAT (mis. mikrobiologi) dapat ditambahkan dengan menjalankan command yang sama per file; hasilnya digabung (upsert per kode).

Verifikasi:

```bash
php artisan tinker --execute 'dump(App\Models\Master\LoincLab::count());'
php artisan tinker --execute 'dump(App\Models\Master\Snomed::count());'
```

Mapping master lab bersumber dari file asli klinik di `docs/csvdata/`:

- `PEMERIKSAAN LAB_RO MITRA.xlsx` (definisi layanan per sheet bidang)
- `Daftar_Harga_Laboratorium_Radiologi.xlsx` (harga lab + radiologi)

CSV turunan lama (`layanan_pemeriksaan_lab.csv`, `import_lab_*.csv`) sudah dihapus karena mengandung kesalahan (mis. harga BPJS Faeces/Widal tertukar) dan tidak lengkap (sheet Radiologi hilang). SQL impor untuk database uji: `docs/csvdata/navicat_lab_import.sql`. Isi LOINC, SNOMED spesimen, dan UCUM lewat UI/picker sebelum menyimpan. Parameter dapat ditambah/diedit manual lewat menu **Master → Parameter Lab**, lalu ditempelkan ke panel dari form Pemeriksaan Lab.

Impor master lab dari XLSX klinik (panel + parameter + bidang + tarif; dry-run untuk laporan dulu):

```bash
php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx" --dry-run
php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"
```

## 5.1 Uji coba SATUSEHAT (sandbox)

Jalankan di terminal setelah master lab dan data dummy siap. Urutan ini
sudah dipakai untuk dry-run specimen (47 panel, 0 tanpa peta):

```bash
# 1) Dry-run specimen, periksa laporannya, lalu apply
php artisan lab:petakan-spesimen --dry-run
php artisan lab:petakan-spesimen

# 2) Bersihkan antrean sinkronisasi lama agar tidak ikut terkirim
php artisan tinker --execute 'DB::table("sts_sinkronisasi_dependen")->delete(); DB::table("sts_sinkronisasi")->delete(); DB::table("jobs")->where("queue", "satusehat")->delete(); DB::table("sts_token")->delete();'

# 3) Data dummy resmi SATUSEHAT (sandbox; jangan di production)
php artisan db:seed --class=SatuSehatDummySeeder

# 4) Buat DUA kunjungan baru dari awal lewat UI: satu poli INT berisi
#    dokter dummy (pemeriksaan + diagnosis ICD-10), satu lab mandiri.
#    Jangan memakai kunjungan lama.

# 5) Terminal terpisah — worker selama uji coba:
php artisan queue:work --queue=satusehat,default

# 6) Pantau hasil (berhasil + ihs_id terisi = diterima sandbox):
php artisan tinker --execute 'foreach (DB::table("sts_sinkronisasi")->orderBy("id")->get(["jenis_resource","sub_kunci","status","ihs_id"]) as $r) echo json_encode($r).PHP_EOL;'
```

Catatan uji coba: rantai yang realistis terkirim penuh sekarang adalah
Encounter + Condition + Observation TTV (poli INT). Rantai lab masih berhenti
di prasyarat lokal untuk panel ber-LOINC kosong (Faeces Lengkap, Gol. Darah
ABO, Waktu Pendarahan, Widal) dan parameter tanpa UCUM (Lekosit + 3 parameter
mikroskopis faeces) — itu memang belum terpetakan, bukan error koneksi.

## 6. Jalankan aplikasi

Terminal 1:

```bash
php artisan serve
```

Atau gunakan site/nginx dari `lerd` dan arahkan document root ke folder `public/`.

Terminal 2 — wajib untuk sinkronisasi SATUSEHAT dan pencarian IHS:

```bash
php artisan queue:work --queue=satusehat,default
```

Terminal 3 — scheduler lokal:

```bash
php artisan schedule:work
```

Pada server produksi, scheduler memakai cron, bukan `schedule:work`.

## 7. Tes

```bash
php artisan test --compact
vendor/bin/pint --test
```

Tes memakai database `klinik_test` sesuai `phpunit.xml`; pastikan database itu ada.

Checklist uji sandbox ada di `docs/uji-sandbox-satusehat.md`.

## 8. Reset database uji

Hanya untuk lokal/testing:

```bash
php artisan migrate:fresh --seed
php artisan db:seed --class=SatuSehatDummySeeder
php artisan db:seed --class=PenggunaUjiSeeder
```

Setelah reset, jalankan lagi import terminologi dan mapping lab.

## 9. Troubleshooting

| Gejala | Penyebab / solusi |
|---|---|
| `could not find driver` | Ekstensi `pdo_mysql` belum aktif di PHP lerd. |
| `Unable to locate file in Vite manifest` | Jalankan `npm run build`. |
| `NIK_HMAC_KEY belum diatur` | Isi `NIK_HMAC_KEY` di `.env`. |
| Import SNOMED kehabisan memori | Jalankan dengan `php -d memory_limit=1G`. |
| Queue tidak memproses | Pastikan `php artisan queue:work --queue=satusehat,default` berjalan. |
| Perubahan `.env` tidak terbaca | `php artisan config:clear`. |
| Halaman 403 setelah login | Peran tidak punya izin menu; cek `HakAksesAwalSeeder`/UI Hak Akses. |
| MySQL lerd tidak bisa diakses | Cek port/socket dan sesuaikan `DB_HOST`/`DB_PORT`. |

## 10. Catatan keamanan

- Jangan memakai data pasien produksi di laptop uji.
- Jangan memakai kata sandi `password`, akun `.uji`, atau data dummy di production.
- Jangan commit `.env`; kredensial SATUSEHAT hanya di `.env`.
- Jangan mengganti `APP_KEY` atau `NIK_HMAC_KEY` setelah data terenkripsi ada.
