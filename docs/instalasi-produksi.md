# Instalasi Produksi

> Untuk laptop/PC uji, lihat `docs/instalasi-percobaan.md`.
> Deploy produksi hanya dari branch `master`/tag yang sudah lulus tes dan uji sandbox. Branch fitur tidak dipakai langsung di produksi.

## 1. Prasyarat dan keputusan

Contoh di dokumen ini memakai **Ubuntu 24.04 LTS**. Sesuaikan nama paket jika memakai distro lain.

| Komponen | Rekomendasi |
|---|---|
| Web server | Nginx + PHP-FPM 8.3 |
| Database | MySQL 8, InnoDB, `utf8mb4` |
| Queue/cache/sesi | Redis (disarankan) |
| Proses | Supervisor untuk queue worker |
| Scheduler | cron `schedule:run` setiap menit |
| HTTPS | Sertifikat internal/Let's Encrypt |
| Backup | dump MySQL harian + salinan offsite terenkripsi |
| Jaringan | server LAN, hanya butuh koneksi **keluar** ke SATUSEHAT dan backup |

Sebelum mulai:

- [ ] Branch `master`/tag rilis sudah lulus `php artisan test` dan checklist sandbox.
- [ ] Kredensial SATUSEHAT **production** sudah diterima.
- [ ] `SATUSEHAT_ORGANIZATION_ID` production sudah benar.
- [ ] `NIK_HMAC_KEY` dan `APP_KEY` sudah direncanakan dan disimpan di secret manager.
- [ ] Backup dan uji restore sudah disiapkan.
- [ ] UPS, NTP, dan firewall sudah dikonfigurasi.

## 2. Paket sistem

```bash
sudo apt update
sudo apt install -y nginx mysql-server redis-server supervisor git unzip curl \
  php8.3-fpm php8.3-cli php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-bcmath php8.3-intl php8.3-zip

# Redis PHP extension: nama paket bisa php8.3-redis atau php-redis
sudo apt install -y php8.3-redis || sudo pecl install redis

php -m | grep -E 'pdo_mysql|mbstring|openssl|bcmath|intl|redis'
```

Composer:

```bash
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
composer -V
```

Node hanya dibutuhkan untuk build asset. Pasang Node 22 LTS, lalu:

```bash
node -v   # minimal 20.19 atau 22.12
npm -v
```

## 3. User dan direktori aplikasi

```bash
sudo adduser --disabled-password --gecos "" klinik
sudo usermod -aG www-data klinik
sudo mkdir -p /var/www/klinik-avicena
sudo chown klinik:www-data /var/www/klinik-avicena
```

Clone sebagai user `klinik`:

```bash
sudo -u klinik git clone -b master <URL_REPO> /var/www/klinik-avicena
cd /var/www/klinik-avicena
```

## 4. Database dan Redis

MySQL:

```sql
CREATE DATABASE klinik CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'klinik'@'127.0.0.1' IDENTIFIED BY '<kata-sandi-kuat>';
GRANT ALL PRIVILEGES ON klinik.* TO 'klinik'@'127.0.0.1';
FLUSH PRIVILEGES;
```

Redis:

```bash
sudo systemctl enable --now redis-server
redis-cli ping   # PONG
```

Redis hanya mendengarkan `127.0.0.1`; jangan buka port Redis ke LAN.

## 5. Dependensi aplikasi

```bash
cd /var/www/klinik-avicena

sudo -u klinik composer install --no-dev --optimize-autoloader
sudo -u klinik npm ci
sudo -u klinik npm run build
# opsional setelah build: rm -rf node_modules
```

## 6. `.env` produksi

```bash
sudo -u klinik cp .env.example .env
sudo -u klinik php artisan key:generate --force
sudo chmod 600 .env
```

Edit `.env`:

```env
APP_NAME="SIM Klinik Avicena"
APP_ENV=production
APP_DEBUG=false
APP_URL=https://klinik.example.local
APP_TIMEZONE=Asia/Jakarta
APP_LOCALE=id

LOG_CHANNEL=daily
LOG_LEVEL=warning

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=klinik
DB_USERNAME=klinik
DB_PASSWORD=<kata-sandi-kuat>

SESSION_DRIVER=redis
SESSION_ENCRYPT=true
SESSION_SECURE_COOKIE=true
CACHE_STORE=redis
QUEUE_CONNECTION=redis

REDIS_CLIENT=phpredis
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
REDIS_PASSWORD=null

SATUSEHAT_ENV=production
SATUSEHAT_CLIENT_ID=<client-id-production>
SATUSEHAT_CLIENT_SECRET=<client-secret-production>
SATUSEHAT_ORGANIZATION_ID=<organization-ihs>
SATUSEHAT_SERVICE_TYPE_APOTEK_SYSTEM=http://terminology.hl7.org/CodeSystem/service-type
SATUSEHAT_SERVICE_TYPE_APOTEK=64
SATUSEHAT_NAMA_SERVICE_TYPE_APOTEK=Pharmacy
```

Buat `NIK_HMAC_KEY` untuk instalasi baru:

```bash
php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
```

```env
NIK_HMAC_KEY=<64-hex-acak>
```

Jika memakai database lama, **gunakan kunci yang sama** dengan database tersebut. Mengganti `APP_KEY` atau `NIK_HMAC_KEY` setelah ada data terenkripsi akan membuat data tidak bisa dibaca.

Jika Redis tidak tersedia, gunakan:

```env
SESSION_DRIVER=database
CACHE_STORE=database
QUEUE_CONNECTION=database
```

Tetap jalankan queue worker; Redis lebih disarankan untuk produksi.

## 7. Instalasi pertama

```bash
cd /var/www/klinik-avicena

# skema
sudo -u klinik php artisan migrate --force

# role, admin, poli, metode bayar, pengaturan, hak akses
sudo -u klinik php artisan db:seed --class=DataAwalSeeder --force
sudo -u klinik php artisan menu:sinkron

# terminologi — jalankan sekali, aman diulang (union file XLSX resmi; sheet Answer ikut terimpor)
sudo -u klinik php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi LOINC Laboratorium v1.1.xlsx"
sudo -u klinik php artisan satusehat:impor-terminologi loinc-lab "docs/csvdata/Terminologi Patologi Klinik Bagian 2.xlsx"

sudo -u klinik php -d memory_limit=1G artisan satusehat:impor-terminologi snomed docs/csvdata/smis_ss_snomed.csv

# master radiologi dari sheet Radiologi file harga
sudo -u klinik php artisan radiologi:impor "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"

# master lab (panel + parameter + tarif) dari XLSX klinik; dry-run dulu untuk laporan
sudo -u klinik php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx" --dry-run
sudo -u klinik php artisan lab:impor-master "docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx" "docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx"

# pemetaan massal (dry-run -> apply; hanya yang yakin diterapkan, sisanya dilaporkan)
sudo -u klinik php artisan lab:petakan-ucum --dry-run
sudo -u klinik php artisan lab:petakan-ucum
sudo -u klinik php artisan lab:petakan-loinc --dry-run
sudo -u klinik php artisan lab:petakan-loinc
sudo -u klinik php artisan lab:petakan-spesimen --dry-run
sudo -u klinik php artisan lab:petakan-spesimen

# cache konfigurasi dan view
sudo -u klinik php artisan config:cache
sudo -u klinik php artisan view:cache

# izin file
sudo chown -R klinik:www-data /var/www/klinik-avicena
sudo find /var/www/klinik-avicena -type d -exec chmod 750 {} \;
sudo find /var/www/klinik-avicena -type f -exec chmod 640 {} \;
sudo chmod -R ug+rwx storage bootstrap/cache
sudo chmod 600 .env
```

Jangan menjalankan `PenggunaUjiSeeder` — hanya untuk lokal/testing; seeder itu membuat akun `*.uji` dan kata sandi `password`.

`SatuSehatDummySeeder` hanya memuat pasien dummy resmi (RM-DUMMY-*). Boleh dijalankan di server production untuk testing klinik dengan `--force`, tetapi pasien dummy tersebut **wajib dihapus sebelum sinkronisasi SATUSEHAT production diaktifkan** agar tidak terkirim sebagai pasien sungguhan.

Akun admin awal dari `DataAwalSeeder`:

```text
admin / ganti-kata-sandi-ini
```

Segera login dan ganti kata sandi.

Catatan: **jangan** memakai `php artisan route:cache` atau `php artisan optimize` selama masih ada route closure (`/`). `config:cache` dan `view:cache` aman.

## 8. Nginx dan PHP-FPM

Contoh `/etc/nginx/sites-available/klinik`:

```nginx
server {
    listen 80;
    server_name klinik.example.local;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name klinik.example.local;

    root /var/www/klinik-avicena/public;
    index index.php;

    ssl_certificate     /etc/ssl/klinik/klinik.crt;
    ssl_certificate_key /etc/ssl/klinik/klinik.key;

    client_max_body_size 20m;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php8.3-fpm.sock;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/klinik /etc/nginx/sites-enabled/klinik
sudo nginx -t
sudo systemctl reload nginx
```

Contoh pool PHP-FPM `/etc/php/8.3/fpm/pool.d/klinik.conf`:

```ini
[klinik]
user = klinik
group = www-data
listen = /run/php/php8.3-fpm.sock
listen.owner = www-data
listen.group = www-data
listen.mode = 0660

pm = dynamic
pm.max_children = 10
pm.start_servers = 2
pm.min_spare_servers = 1
pm.max_spare_servers = 3

php_admin_value[memory_limit] = 256M
php_admin_value[max_execution_time] = 60
php_admin_value[upload_max_filesize] = 20M
php_admin_value[post_max_size] = 20M
```

```bash
sudo systemctl restart php8.3-fpm
sudo systemctl status nginx php8.3-fpm mysql redis-server
```

## 9. Queue worker dan scheduler

Supervisor `/etc/supervisor/conf.d/klinik-satusehat.conf`:

```ini
[program:klinik-satusehat]
command=php /var/www/klinik-avicena/artisan queue:work --queue=satusehat,default --sleep=3 --timeout=120
directory=/var/www/klinik-avicena
user=klinik
autostart=true
autorestart=true
stopasgroup=true
killasgroup=true
numprocs=1
redirect_stderr=true
stdout_logfile=/var/log/klinik-satusehat.log
stopwaitsecs=3600
```

```bash
sudo supervisorctl reread
sudo supervisorctl update
sudo supervisorctl status
```

Scheduler sebagai user `klinik`:

```bash
sudo crontab -u klinik -e
```

```cron
* * * * * cd /var/www/klinik-avicena && php artisan schedule:run >> /dev/null 2>&1
```

Jadwal saat ini: `apotek:peringatan-stok` setiap hari pukul 07:00.

## 10. SATUSEHAT production

Lakukan hanya setelah sandbox lulus:

- [ ] `docs/uji-sandbox-satusehat.md` selesai dan tidak ada blocker.
- [ ] `SATUSEHAT_ENV=production`.
- [ ] Client ID/secret production dan Organization IHS production terisi.
- [ ] `SATUSEHAT_SERVICE_TYPE_APOTEK` terisi bila apotek umum dikirim.
- [ ] Worker `satusehat` berjalan dan bisa koneksi keluar ke SATUSEHAT.
- [ ] Monitor `satusehat.sinkronisasi` dibuka admin.
- [ ] Rasio Composition:Encounter dan daftar gagal dipantau.

Jangan mengirim data pasien produksi ke sandbox atau sebaliknya.

Setelah mengubah `.env`:

```bash
php artisan config:cache
php artisan queue:restart
```

Data master yang perlu dilengkapi sebelum go-live:

- IHS pasien, dokter, nakes, poli, dan lokasi apotek.
- Dokter klinik diisi manual lewat UI Master → Dokter (karena memakai NIK terenkripsi dan `nik_hash`): tentukan poli dan IHS Practitioner ID. **Tidak dibuatkan seeder khusus** — `SatuSehatDummySeeder` hanya memuat pasien dummy untuk testing dan tidak membuat practitioner.
- LOINC panel/parameter, SNOMED spesimen, UCUM (perintah massalnya ada di langkah instalasi di atas; sisanya lewat UI/picker).
- Mapping lab dari file asli klinik `docs/csvdata/PEMERIKSAAN LAB_RO MITRA.xlsx` dan `docs/csvdata/Daftar_Harga_Laboratorium_Radiologi.xlsx`; CSV turunan lama sudah dihapus. SQL impor database uji: `docs/csvdata/navicat_lab_import.sql`. Parameter dapat dikelola manual lewat menu **Master → Parameter Lab**.
- Kode service type tiap poli dan cara keluar kunjungan.
- Data obat, stok awal, dan harga.

## 11. Backup dan restore

Jangan menaruh kata sandi MySQL di argumen perintah. Buat `/home/klinik/.my.cnf` dengan permission `600`:

```ini
[client]
user=klinik
password=<kata-sandi-kuat>
```

Jalankan backup sebagai user `klinik` (cron/script), bukan root:

```bash
sudo mkdir -p /var/backups/klinik
sudo chown klinik:klinik /var/backups/klinik

sudo -u klinik bash -c '
  mysqldump --single-transaction --quick --routines --triggers --events \
    --default-character-set=utf8mb4 klinik | gzip \
    > /var/backups/klinik/klinik-$(date +%F).sql.gz

  tar -czf /var/backups/klinik/storage-$(date +%F).tar.gz \
    -C /var/www/klinik-avicena storage/app
'
```

- Enkripsi sebelum dikirim offsite, misalnya `age` atau `gpg`.
- Simpan `APP_KEY` dan `NIK_HMAC_KEY` di secret manager terpisah; tanpa keduanya, data terenkripsi tidak bisa dipulihkan.
- Retensi minimal 30 hari; uji restore berkala.
- Restore:
  ```bash
  sudo -u klinik bash -c 'gunzip -c /var/backups/klinik/klinik-YYYY-MM-DD.sql.gz | mysql klinik'
  ```

## 12. Keamanan operasional

- `APP_ENV=production`, `APP_DEBUG=false`.
- HTTPS wajib; cookie `Secure` dan `SESSION_ENCRYPT=true`.
- `.env` permission `600`; jangan commit.
- Firewall: hanya 80/443 dari LAN; SSH dibatasi; MySQL/Redis hanya localhost.
- SSH key + `fail2ban`; jangan login root.
- Admin default wajib ganti kata sandi; hapus/nonaktifkan akun uji.
- Jangan menjalankan `PenggunaUjiSeeder`. Pasien dummy dari `SatuSehatDummySeeder` (RM-DUMMY-*) wajib dihapus sebelum sinkronisasi SATUSEHAT production diaktifkan.
- `satusehat.sinkronisasi` sebaiknya hanya admin.
- Log tidak boleh memuat NIK, hasil lab, SOAP, atau token.
- Rotasi client secret SATUSEHAT lewat prosedur; simpan hanya di `.env`.
- Backup terenkripsi, uji restore, dan monitor kapasitas disk.
- `logrotate` untuk `storage/logs` dan log Supervisor.

## 13. Upgrade dan rollback

Urutan upgrade:

```bash
cd /var/www/klinik-avicena
sudo -u klinik php artisan down --retry=60

sudo -u klinik git fetch --tags
sudo -u klinik git checkout <tag-rilis>

sudo -u klinik composer install --no-dev --optimize-autoloader
sudo -u klinik npm ci
sudo -u klinik npm run build

sudo -u klinik php artisan migrate --force
sudo -u klinik php artisan menu:sinkron
sudo -u klinik php artisan config:cache
sudo -u klinik php artisan view:cache
sudo -u klinik php artisan queue:restart
sudo -u klinik php artisan up
```

Setelah upgrade:

- Cek login, dashboard, satu alur pendaftaran, dan Monitor SATUSEHAT.
- Cek `supervisorctl status`, `php artisan queue:failed`, dan log.
- Rollback kode dengan tag sebelumnya. Rollback database hanya dari backup bila migration tidak kompatibel; migration tidak dibalik sembarangan.

## 14. Health check dan go-live

Harian:

```bash
curl -kI https://klinik.example.local/login
sudo supervisorctl status
sudo systemctl status nginx php8.3-fpm mysql redis-server
php artisan schedule:list
php artisan queue:failed
```

Buka juga:

- Dashboard admin.
- Menu **Monitor & Re-sync** (gagal, rasio Composition:Encounter).
- `storage/logs/laravel.log`.
- Kapasitas disk dan status backup.

Go-live checklist:

- [ ] Admin password sudah diganti.
- [ ] Akun uji/dummy tidak ada.
- [ ] IHS dan mapping lab lengkap.
- [ ] SATUSEHAT production credentials benar.
- [ ] Queue worker berjalan.
- [ ] Scheduler berjalan.
- [ ] Backup harian berjalan dan restore sudah diuji.
- [ ] HTTPS dan firewall benar.
- [ ] Uji satu alur poli end-to-end di production setelah jam layanan.
- [ ] Nomor kontak PIC dan prosedur gangguan tersedia.

## 15. Troubleshooting

| Gejala | Cek |
|---|---|
| 502 Bad Gateway | Status `php8.3-fpm`, socket `fastcgi_pass`, permission direktori. |
| 500 setelah deploy | `storage/logs/laravel.log`, `APP_KEY`, permission `storage`/`bootstrap/cache`. |
| Asset tidak muncul | `npm run build`, permission `public/build`. |
| Queue tidak jalan | `supervisorctl status`, `php artisan queue:failed`, Redis/DB. |
| SATUSEHAT 401 berulang | Client secret, token endpoint, jam server (NTP). |
| SATUSEHAT gagal permanen | Monitor detail payload/respons, master IHS/LOINC/SNOMED/UCUM. |
| Database terkunci/lambat | Koneksi MySQL, index, proses backup yang berjalan. |
| Perubahan `.env` tidak efek | `php artisan config:cache`/`config:clear`; restart queue. |
