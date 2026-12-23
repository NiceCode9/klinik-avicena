# Desain: Tombol Preview per Kunjungan di Form SOAP

Tanggal: 23 Desember 2026
Status: Disetujui pengguna

## Maksud

Di halaman form SOAP, di samping tombol `+ Laboratorium`, `+ Radiologi`, dan
`+ No. Resep Elektronik`, tampil tombol **Preview** — hanya bila kunjungan ini
sudah punya data kategori tersebut. Klik Preview membuka modal pratinjau read-only
berisi data **kunjungan ini saja** (tanpa reload). Copy Riwayat e-Resep di dalam
modal resep tidak berubah: tetap mengambil resep kunjungan terakhir pasien.

## Tujuan

- Tiga tombol preview kondisional di Planning halaman SOAP (lab, radiologi, e-resep).
- Preview menampilkan hanya data milik pemeriksaan/kunjungan saat ini, dibaca via JSON.
- Setelah simpan AJAX berhasil, tombol preview kategori itu langsung muncul tanpa reload
  (JS mengaktifkan elemen yang sudah dirender server; tidak perlu request ulang untuk kemunculannya).

## Bukan tujuan

- Riwayat lintas kunjungan di preview (tetap milik halaman detail/riwayat yang sudah ada).
- Mengubah `riwayatSebelumnya`/`payloadRiwayat`/endpoint copy resep, modal simpan,
  service simpan, atau halaman penuh mana pun.
- Harga pada pratinjau resep (tetap tidak ditampilkan ke dokter, mengikuti aturan existing).

## Pendekatan yang dipertimbangkan

- **A. Tombol server-rendered kondisional + satu modal pratinjau generik + endpoint baca per kategori** (dipilih):
  tombol dirender hanya bila data kunjungan ini ada; modal pratinjau tunggal di halaman
  SOAP yang isinya diisi JS dari JSON.
- **B. Semua tombol selalu tampil, isi ditentukan JS**: lebih banyak keadaan kosong untuk
  dijelaskan; ditolak sesuai syarat pengguna "tombol muncul jika sudah ada data".
- Sumber data pratinjau:
  - Lab/radiologi: rujukan milik pemeriksaan ini, difilter kategori `lab`/`radiologi`
    (struktur `RujukanLab` + `RujukanLabDetail.pemeriksaanLab` yang sudah ada).
  - E-resep: resep milik pemeriksaan ini (`status != batal`, terbaru bila lebih dari satu),
    diberi bentuk baca-only dari `payloadRiwayat` yang sudah ada (tanpa harga).

## Desain

### Tombol di Planning (server-rendered)

- Di samping tiap tombol `+`, tombol `Preview` (`btn-outline-secondary btn-sm`) dengan penanda
  `data-preview="<kategori>"` (`lab`, `radiologi`, `resep`), hanya dirender bila data
  kunjungan ini ada untuk kategori itu: rujukan lab/radiologi milik pemeriksaan ini,
  resep (non-batal) milik pemeriksaan ini. Evaluasi EXISTS di controller `edit()` yang
  sudah ada — tanpa query tambahan per baris di Blade.
- Ketiga tombol tetap di dalam `@izin` yang sama seperti tombol `+`-nya
  (`erm.rujukan_lab,tambah` untuk lab/radiologi, `erm.resep,tambah` untuk resep),
  dan di dalam `@if ($bolehUbah)` yang sama. Penanda `data-preview` ini juga yang dipakai
  JS untuk mengaktifkan tombol setelah simpan AJAX berhasil (elemen sudah ada di DOM
  tetapi tersembunyi bila belum ada data — lihat catatan builder).

### Modal pratinjau

- Satu modal Bootstrap generik `#modal-preview-kunjungan` di halaman SOAP: judul dinamis
  ("Pratinjau Laboratorium" / "Pratinjau Radiologi" / "Pratinjau E-Resep"), body diisi JS,
  footer hanya tombol Tutup. Seluruhnya read-only (tanpa form).
- Klik tombol Preview → `fetch` JSON kategori tersebut → isi body → tampilkan modal.
  Gagal fetch → toast merah (helper toast yang sudah ada di halaman SOAP).

### Endpoint baca (JSON, izin lihat mengikuti middleware existing)

- `GET pendaftaran/pemeriksaan/{pemeriksaan}/pratinjau-lab?kategori=lab|radiologi`
  di `RujukanLabController` (route di `routes/registrasi.php`, nama `rujukan-lab.pratinjau`):
  middleware `izin:erm.rujukan_lab,lihat`; wajib `bolehDiubahOleh`-equivalent lihat:
  pemeriksaan harus bisa dilihat pemanggil mengikuti aturan existing halaman edit
  (izin lihat + bukan terkunci-tidak-relevan: baca mengikuti `PemeriksaanController@edit`
  yang hanya mensyaratkan izin lihat menu). Membalas daftar rujukan kunjungan ini untuk
  kategori itu: `[{id, tanggal, catatan, items: [{kode, nama}]}]` urut terbaru dulu.
- `GET pendaftaran/resep/pratinjau?pemeriksaan_id=...` di `ResepController`
  (nama `resep.pratinjau`, middleware `izin:erm.resep,lihat` seperti `riwayat`):
  membalas resep non-batal **milik pemeriksaan ini** (terbaru bila lebih dari satu) dalam
  bentuk `payloadRiwayat` yang sudah ada ditambah `no_resep` dan `status`;
  `null` bila belum ada. Endpoint `riwayat` (copy resep, kunjungan terakhir) tidak diubah.

### JS

- Klik `[data-preview]` → fetch endpoint kategorinya dengan header JSON → render baris
  item ke body modal → tampilkan modal. Resep kosong (`null`) → teks "Belum ada resep
  pada kunjungan ini." (seharusnya tak tercapai karena tombol kondisional).
- Pada sukses simpan AJAX ketiga modal (interceptor existing), tombol preview kategori
  terkait diaktifkan/ditampilkan tanpa reload.

## Verifikasi yang direncanakan

Feature test Pest (meniru pola suite masing-masing):

- Halaman SOAP kunjungan tanpa data: ketiga tombol preview tidak tampil.
- Kunjungan yang sudah punya rujukan lab + resep: halaman SOAP menampilkan tombol
  preview lab dan resep, **tidak** menampilkan preview radiologi (bila tidak ada
  rujukan radiologi kunjungan ini).
- Endpoint pratinjau lab: JSON hanya berisi rujukan pemeriksaan ini untuk kategori
  diminta; rujukan kunjungan lain/pasien lain tidak ikut; tanpa izin lihat → 403.
- Endpoint pratinjau resep: hanya resep pemeriksaan ini (resep kunjungan terakhir
  pasien yang berbeda tidak ikut); belum ada resep → JSON kosong/`null`.
- Copy resep tidak berubah: `resep.riwayat` tetap mengembalikan resep kunjungan
  terakhir non-kunjungan-ini (test existing tetap hijau tanpa diubah).

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish.

## Batas yang diserahkan ke builder

- Wording persis baris pratinjau di modal, selama hanya data kunjungan ini dan tanpa harga resep.
- Apakah tombol preview yang belum aktif di-render `hidden`/tidak dirender sama sekali,
  selama setelah simpan AJAX tombolnya muncul tanpa reload.
- Gruping item lab per rujukan (satu rujukan per blok) vs datar — keduanya diterima.
