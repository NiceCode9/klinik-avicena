# Desain: Index Pemeriksaan Milik Dokter Login + Filter Tanggal/Pencarian

Tanggal: 23 Desember 2026
Status: Disetujui pengguna

## Maksud

Halaman index pemeriksaan (`pemeriksaan.index`) menampilkan kunjungan yang
ditugaskan ke dokter yang login (pemeriksaannya milik dokter itu, sejak pendaftaran),
semua status, urut terbaru dulu — dengan filter tanggal (default hari ini) dan
pencarian noreg/NRM/nama pasien dalam batas tanggal terpilih.

## Tujuan

- Query index: kunjungan yang pemeriksaannya `dokter_id` = dokter user login,
  tanpa batasan status apa pun, urut `tanggal_kunjungan` desc lalu `waktu_datang` desc.
- Filter tanggal: input tanggal, default hari ini; nilai selain itu mengganti batas hari.
- Pencarian satu field: cocok sebagian (LIKE, di-escape) pada `no_kunjungan` (noreg),
  `pasien.no_rekam_medis` (NRM), atau `pasien.nama_lengkap` — dalam batas tanggal terpilih.
- Tombol per baris tidak berubah: Mulai bila belum dimulai, Lanjut bila sudah.
- Admin (peran `admin` atau tanpa `dokter_id` yang bukan dokter) melihat semua
  kunjungan sesuai tanggal terpilih, seperti perilaku sekarang untuk admin.
- Akun dokter tanpa `dokter_id` tertaut: daftar kosong dengan pesan penjelasan,
  bukan daftar semua orang.

## Bukan tujuan

- Mengubah alur Mulai/Lanjut/detail/SOAP mana pun.
- Riwayat lintas hari di luar filter tanggal, sortir kolom lain, atau pagination baru
  (tetap 20/halaman dengan `withQueryString()`).
- Menyaring berdasarkan poli terpilih dari UI (penugasan dokter sudah mengimplikasikannya).

## Pendekatan yang dipertimbangkan

- **A. Filter di query `PemeriksaanController@index` lewat relasi pemeriksaan** (dipilih):
  `whereHas('pemeriksaan', dokter_id = user.dokter_id)` untuk dokter; admin tanpa filter itu.
  Satu query, eager loading existing tidak berubah.
- **B. Halaman antrean terpisah**: memecah index jadi dua halaman — ditolak, pengguna
  meminta satu halaman daftar pasiennya.
- Penugasan dokter terverifikasi sejak pendaftaran: `KunjunganService::buatKunjunganPoli()`
  membuat baris `Pemeriksaan` dengan `dokter_id` terpilih, jadi batas "milik dokter login"
  dan tombol Mulai untuk antrean yang ditugaskan kepadanya adalah himpunan yang sama.

## Desain

### Query (`PemeriksaanController@index`)

- Basis: `Kunjungan` dengan eager load existing (`pasien`, `antrean`, `pemeriksaan.poli`).
- Tanggal: query `tanggal` (YYYY-MM-DD); tidak valid/kosong → `today()`.
  `whereDate('tanggal_kunjungan', $tanggal)`.
- Pencarian: query `cari`; bila terisi, `where` like ter-escape pada
  `no_kunjungan`, atau `whereHas('pasien', no_rekam_medis like OR nama_lengkap like)`.
- Dokter: bila user punya `dokter_id` → `whereHas('pemeriksaan', dokter_id = user.dokter_id)`.
  Bila user adalah admin → tanpa filter dokter. Bila user punya peran dokter
  tetapi `dokter_id` kosong → query mustahil-true (`whereRaw('1 = 0')`) sehingga daftar kosong;
  view menampilkan pesan khusus (di bawah).
- Urutan: `orderByDesc('tanggal_kunjungan')->orderByDesc('waktu_datang')->orderByDesc('id')`,
  `paginate(20)->withQueryString()`.
- Variabel view tambahan: `tanggal` (terpakai), `cari`, dan `tanpaDokter` (bool untuk pesan).

### View (`master.pemeriksaan.index`)

- Judul card menjadi sesuai cakupan (mis. `Pemeriksaan Saya` untuk dokter;
  admin tetap dapat memakai judul yang sama — teks tidak dikunci di spec).
- Baris filter di atas tabel: form GET ke route yang sama dengan input
  `date` bernama `tanggal` (value = tanggal terpakai) dan input teks `cari`
  (placeholder menyebut noreg/NRM/nama), tombol Cari. Pola form GET mengikuti
  index lain yang sudah ada (mis. master pasien/icd10).
- Kolom tabel dan tombol Mulai/Lanjut tidak berubah. Baris kosong: bila `tanpaDokter`
  tampilkan pesan akun tidak tertaut dokter; selain itu pesan kosong existing yang disesuaikan.

## Verifikasi yang direncanakan

Feature test Pest di `tests/Feature/PemeriksaanUiTest.php`:

- Setup dua dokter dengan kunjungan masing-masing hari ini (status berbeda:
  satu `menunggu` belum mulai, satu `farmasi` selesai farmasi): halaman dokter A
  hanya memuat kunjungannya sendiri (kedua status), urut terbaru dulu.
- Filter tanggal: kunjungan kemarin tidak tampil pada default hari ini; dengan
  `?tanggal=<kemarin>` tampil.
- Pencarian: `?cari=<potongan noreg>` / NRM / nama masing-masing menyaring dalam batas tanggal.
- Admin melihat semua dokter pada tanggal terpilih.
- Akun dokter tanpa `dokter_id`: daftar kosong + pesan tertaut; test Mulai/Lanjut
  existing disesuaikan ke cakupan baru (setup dokter pemilik tetap lulus tanpa diubah perilakunya).

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish
(catatan: 5 setup test resep dari gerbang resep masih merah di suite penuh — pekerjaan terpisah).

## Batas yang diserahkan ke builder

- Wording judul card dan pesan kosong, selama informatif dan Bahasa Indonesia.
- Penempatan form filter (baris di atas tabel adalah usulan).
