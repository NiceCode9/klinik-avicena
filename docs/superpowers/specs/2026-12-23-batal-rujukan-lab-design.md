# Desain: Batalkan Rujukan Lab/Radiologi yang Salah Pilih (C1) + Gerbang Terkunci

Tanggal: 23 Desember 2026
Status: Disetujui pengguna (opsi C1)

## Maksud

Dokter yang salah memilih item pemeriksaan dapat **membatalkan** rujukannya sendiri
selama permintaan lab-nya belum dikerjakan petugas, lalu membuat rujukan baru yang
benar. Rujukan baru juga ditolak bila pemeriksaan sudah terkunci (setara gerbang resep).

## Keputusan pengguna

- **C1:** pembatalan hanya bila permintaan lab terkait masih berstatus `menunggu`
  **dan** belum ada hasil/spesimen tertaut. Setelah petugas mulai memproses, dokter
  tidak bisa membatalkan (menghubungi lab secara manual).
- Gerbang pemeriksaan-terkunci di `RujukanLabService::buat()` (padanan gerbang resep).
- Tanpa mode ubah item rujukan.

## Bukan tujuan

- Mode ubah item/catatan rujukan yang sudah dibuat.
- Pembatalan oleh petugas lab/administrasi, retur hasil, atau perubahan alur hasil lab mana pun.
- Menyembunyikan tombol `+` berdasarkan status rujukan (rujukan susulan tetap sah).

## Pendekatan yang dipertimbangkan

- **A. Batalkan lalu buat baru (terpilih, digabung gerbang terkunci = opsi C1 pengguna):**
  satu method service baru `batalkan()` + satu endpoint + satu tombol di modal pratinjau.
- **B. Mode ubah penuh sebelum diproses:** mengganti item permintaan lab di bawah petugas;
  lebih rumit dan rapuh. Ditolak.
- **Status `batal` untuk `lab_permintaan` sudah ada di skema**
  (`2026_10_18_000005_buat_tabel_lab.php:23` — enum `menunggu|diproses|selesai|batal`);
  pekerjaan ini mengisinya dari jalur dokter, tanpa migration status.

## Desain

### Gerbang terkunci di `RujukanLabService::buat()`

- Di dalam transaksi existing, kunci baris pemeriksaan (`lockForUpdate`, pola sama seperti
  `buatResep`) dan bila `dikunci` → `InvalidArgumentException`:
  `Pemeriksaan sudah dikunci karena tagihan lunas. Rujukan tidak dapat dibuat.`
- Berlaku untuk semua jalur pembuatan (modal SOAP dan halaman rujukan penuh).

### Pembatalan (`RujukanLabService::batalkan(RujukanLab $rujukan, User $oleh)`)

- Transaksi + kunci baris rujukan dan permintaan terkait.
- Syarat (semua harus terpenuhi, selain itu `InvalidArgumentException` dengan pesan jelas):
  - Permintaan terkait (`rujukan_lab_id`) ada, `status = menunggu`, dan `dikunci = false`.
  - Belum ada hasil tertaut pada detail permintaan mana pun, dan belum ada spesimen
    (`lab_permintaan.spesimen` / `lab_permintaan_detail.spesimen_id`).
- Efek bila lolos:
  - `lab_permintaan.status = batal` (antrean lab terkait ditandai selesai bila masih aktif,
    mengikuti pola `LabService::kunci` untuk antrean).
  - Catatan pembatalan + alasan wajib (parameter `alasan`, divalidasi tidak kosong) disimpan
    pada rujukan (`catatan_klinis` tidak ditimpa — alasan dicatat di log aktivitas dan,
    bila kolom tersedia, di permintaan; lihat batas builder).
  - `StatusKunjunganService::sinkron()` dipanggil (status kunjungan mengikuti permintaan aktif).
  - `TagihanService` tidak disentuh pada tahap ini selain memastikan permintaan batal tidak
    ikut tersusun: susunan tagihan lab hanya mengambil permintaan terkunci
    (`TagihanService` existing menyaring `dikunci=true`), jadi permintaan batal secara alami
    tidak pernah tertagih. Bila ternyata menyaring selain itu, sesuaikan di sini (lihat verifikasi).
  - `LogAktivitas::catat(..., 'batal_rujukan_lab', 'erm_rujukan_lab', id, ['alasan' => ...])`.
- Rujukan yang sudah batal tidak bisa dibatalkan lagi; permintaan yang sudah `diproses`/
  `selesai`/terkunci ditolak dengan pesan yang menyebut statusnya.

### Endpoint + UI

- `POST pendaftaran/rujukan-lab/{rujukanLab}/batal` (`rujukan-lab.batal`,
  `RujukanLabController@batalkan`, middleware baru `izin:erm.rujukan_lab,ubah` khusus method
  ini — controller ini saat ini belum punya daftar `ubah` sama sekali) menerima `alasan`;
  membalas JSON setara-sukses untuk AJAX
  (`{"pesan": "Rujukan dibatalkan.", "id": <id rujukan>}` status 200) atau redirect
  `rujukan-lab.show` dengan flash untuk request biasa. Penolakan domain dibalas 422 JSON /
  error redirect mengikuti pola `ResepController@store`.
- UI: di modal pratinjau kunjungan (lab/radiologi) tambahkan tombol **Batalkan Rujukan**
  per rujukan yang memenuhi syarat C1 (ditentukan server lewat field `bisa_dibatalkan`
  pada JSON pratinjau existing), dengan prompt alasan sederhana (`prompt()` browser cukup
  untuk tahap ini — atau input kecil di modal). Setelah sukses: toast sukses, modal
  pratinjau dimuat ulang isinya, dan tombol Preview kategori disembunyikan bila sudah
  tidak ada rujukan aktif tersisa pada kategori itu (JS membaca ulang JSON pratinjau).

### JSON pratinjau (perubahan aditif)

- Setiap baris `data[]` pratinjau lab/radiologi existing ditambah:
  `bisa_dibatalkan` (bool, syarat C1 terpenuhi) dan `status` permintaan terkait.
  Rujukan yang permintaannya sudah `batal` **tidak lagi tampil** di pratinjau
  (filter `permintaan.status != batal`) — preview hanya menampilkan rujukan aktif.

## Verifikasi yang direncanakan

Feature test Pest (meniru pola `RujukanLabUiTest`/`RujukanLabServiceTest`):

- `buat()` pada pemeriksaan terkunci → ditolak; tidak ada rujukan/permintaan baru.
- `batalkan()` pada rujukan `menunggu` tanpa hasil/spesimen → permintaan `batal`,
  antrean terkait selesai, kunjungan tersinkron; rujukan kedua yang benar bisa dibuat sesudahnya.
- Batalkan ditolak bila: permintaan sudah `diproses`, sudah ada hasil, sudah ada spesimen,
  sudah terkunci/selesai, atau sudah batal.
- Tanpa izin ubah → 403; dokter lain (bukan pemilik) membatalkan rujukan orang lain → ditolak.
- Pratinjau: rujukan batal tidak tampil; rujukan yang bisa dibatalkan menandai
  `bisa_dibatalkan=true`, yang sudah diproses menandai `false`.
- Test existing terkait tetap hijau (termasuk gerbang resep kemarin tidak terpengaruh).

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish.

## Batas yang diserahkan ke builder

- Wording pesan penolakan per keadaan, selama menyebut penyebabnya.
- Mekanisme isian alasan di UI pratinjau (prompt/input kecil), selama wajib terisi.
- Penyimpanan alasan: log aktivitas wajib; kolom tambahan hanya bila sudah tersedia tanpa migration.
