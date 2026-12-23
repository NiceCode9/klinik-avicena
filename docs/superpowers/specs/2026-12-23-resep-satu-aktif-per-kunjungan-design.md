# Desain: Satu Resep Aktif per Kunjungan (Validasi Farmasi Mengunci)

Tanggal: 23 Desember 2026
Status: Disetujui pengguna (opsi A + perilaku modal terisi tabel obat)

## Maksud

Satu kunjungan hanya boleh memiliki satu resep aktif. Dokter membuka resep
kunjungan ini melalui modal e-resep di halaman SOAP: kosong bila belum ada resep,
terisi tabel obat resep yang ada bila masih `diterbitkan` (bisa diubah), dan tidak
bisa ditambah/diubah lagi begitu farmasi memvalidasinya. Tombol `+ No. Resep
Elektronik` hilang setelah divalidasi; yang tersisa hanya tombol Preview.

## Perilaku yang disepakati

| Keadaan resep kunjungan ini | Tombol di Planning SOAP | Isi modal e-resep |
|---|---|---|
| Belum ada resep aktif | `+ No. Resep Elektronik` tampil | Kosong — buat baru (perilaku sekarang) |
| Resep `diterbitkan` ada | `+ No. Resep Elektronik` tampil | Tabel obat resep itu terisi, bisa diubah/dihapus |
| Resep `divalidasi`/`diracik`/`diserahkan` | Tombol `+` **tidak tampil**; Preview tetap tampil | Tidak bisa dibuka untuk tambah/edit dari SOAP |
| Resep hanya `batal` (atau tidak ada) | `+` tampil | Kosong — buat baru (pengganti) |

"Resep aktif" = status selain `batal`. "Divalidasi" dalam desain ini mencakup
`divalidasi`, `diracik`, dan `diserahkan`.

## Tujuan

- Pembuatan resep baru ditolak di service bila pemeriksaan ini sudah punya resep aktif
  (semua jalur: modal SOAP, halaman resep penuh, AJAX maupun biasa).
- Simpan dari modal SOAP memperbarui resep `diterbitkan` yang ada (bukan membuat resep
  kedua), termasuk jalur AJAX yang sudah ada.
- UI Planning mengikuti status: tombol `+` hilang setelah divalidasi; Preview tetap ada.

## Bukan tujuan

- Mengubah alur farmasi (validasi/racik/serahkan/batalkan validasi) atau status apa pun.
- Menghapus fitur ubah resep penuh yang sudah ada (`resep.edit`) di luar gerbang baru ini —
  service yang sama sudah menolak ubah untuk status non-`diterbitkan`.
- Migration baru; riwayat lintas kunjungan pada preview/copy resep tidak berubah.

## Pendekatan yang dipertimbangkan

- **A. Gerbang di `ResepService::buatResep()` + isi modal dari resep aktif + routing simpan bersyarat** (dipilih):
  service menolak pembuatan baru bila ada resep aktif; modal SOAP diisi dari resep aktif
  `diterbitkan` pemeriksaan ini; `ResepController@store` memilih buat-baru vs perbarui
  berdasarkan keadaan itu.
- **B. Hanya sembunyikan tombol di UI**: bisa dibypass lewat request langsung; ditolak.
- **C. Satu resep per pemeriksaan di level constraint DB**: migration + mengubah banyak
  alur (termasuk resep batal/pengganti yang sah); ditolak sebagai berlebihan untuk aturan ini.

## Desain

### Gerbang service (`ResepService::buatResep()`)

Di dalam transaksi existing (setelah lock pemeriksaan), sebelum membuat nomor resep:

- Bila `Resep` milik pemeriksaan ini dengan `status != 'batal'` ada, lempar
  `InvalidArgumentException` dengan pesan:
  `Kunjungan ini sudah memiliki resep aktif (NoResep {no_resep}, status {status}). Resep baru tidak dapat dibuat.`
- Resep `batal` tidak mengunci. `buatDenganItem()` ikut tertutup karena memanggil `buatResep()`.

### Isi modal dari resep aktif

- `PemeriksaanController@edit()` sudah menghitung `adaResep` (resep non-batal). Tambahkan
  keadaan yang dipakai view: `resepAktif` (model resep non-batal terbaru pemeriksaan ini,
  dengan relasi item untuk payload) dan turunannya:
  - `bisaTambahResepBaru`: tidak ada resep aktif.
  - `resepBelumDivalidasi`: resep aktif ada dan statusnya `diterbitkan`.
  - `resepSudahDivalidasi`: resep aktif ada dan statusnya selain `diterbitkan`/`batal`.
  (Nama variabel final mengikuti pola file; kontrak view untuk Task UI di plan.)
- Partial `master.resep._modal` menerima sumber item awal: bila ada resep aktif
  `diterbitkan`, tabel item dirender dari `payloadRiwayat($resepAktif)` dengan
  hidden input `items[...]` yang sama seperti render `old()` existing — input gagal
  validasi (`old('items')`) tetap menang bila ada.
- Bila resep sudah divalidasi, tombol `+` tidak dirender (lihat bawah) sehingga modal
  tidak terjangkau dari SOAP; partial tidak perlu mode read-only.

### Routing simpan (`ResepController@store`)

- Sebelumnya selalu `buatDenganItem(...)`. Sekarang:
  - Bila tidak ada resep aktif pada pemeriksaan → `buatDenganItem(...)` (baru, perilaku sekarang).
  - Bila ada resep aktif `diterbitkan` → `perbaruiDenganItem($resepAktif, validated items, user)`
    (service existing sudah menolak status non-`diterbitkan` dan item kosong).
  - Bila ada resep aktif sudah divalidasi (`divalidasi`/`diracik`/`diserahkan`) →
    `buatDenganItem` akan ditolak gerbang service di atas; untuk pesan yang jelas,
    controller membalas dengan pesan penolakan yang sama lewat jalur error existing
    (redirect dengan error untuk request biasa; toast merah untuk AJAX), bukan diam-diam.
- Kontrak AJAX tidak berubah: sukses tetap `201 {"pesan": "Resep dibuat.", "id": <id resep>}`
  — untuk mode perbarui, pesannya tetap `Resep dibuat.` agar tidak ada perubahan kontrak
  yang diandalkan JS; `id` adalah id resep yang diperbarui.

### UI Planning (`edit.blade.php`)

- Tombol `+ No. Resep Elektronik`: dirender hanya bila belum divalidasi
  (belum ada resep aktif, atau resep aktif masih `diterbitkan`). Bila sudah
  divalidasi, tombol tidak dirender sama sekali.
- Tombol Preview resep: tetap seperti sekarang (tampil bila ada resep non-batal,
  termasuk yang sudah divalidasi), memakai `adaResep` existing.

## Verifikasi yang direncanakan

Feature test Pest (meniru pola `ResepUiTest`/`PemeriksaanUiTest`):

- `buatDenganItem` kedua pada pemeriksaan dengan resep `diterbitkan` aktif → ditolak
  (`InvalidArgumentException`) dan jumlah resep tidak bertambah.
- Resep aktif `divalidasi` → pembuatan baru ditolak; resep hanya `batal` → pembuatan
  baru berhasil.
- `POST resep.store` (biasa dan `postJson`) saat resep `diterbitkan` ada → resep yang
  sama diperbarui (jumlah resep tetap 1, item berubah); saat sudah `divalidasi` →
  ditolak dan jumlah resep tetap 1.
- Halaman SOAP: resep `diterbitkan` ada → tombol `+` tampil dan modal memuat nama obat
  resep itu; resep `divalidasi` ada → tombol `+` tidak tampil, Preview tampil;
  belum ada resep → tombol `+` tampil dan modal kosong.
- Test existing terkait (copy resep, validasi farmasi, modal SOAP) tetap hijau.

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish.

## Batas yang diserahkan ke builder

- Nama variabel view persis untuk keadaan resep, selama kontrak perilaku di atas terpenuhi.
- Apakah pencarian resep aktif dilakukan di controller atau service helper kecil,
  selama gerbang penolakan berada di `buatResep()`.
- Wording baris tabel modal untuk resep existing mengikuti pola `old()` existing.

## Catatan regresi test (setelah implementasi)

Full suite setelah gerbang aktif menemukan **5 setup test existing** yang membuat dua resep
aktif dalam satu pemeriksaan lewat jalur service — keadaan yang kini memang ilegal:

- `RacikanServiceTest` — satu test membuat resep reguler divalidasi lalu resep racikan dalam pemeriksaan sama.
- `ResepApotekServiceTest` — dua test membuat dua resep siap-serah dalam satu pemeriksaan untuk menguji sinkronisasi status kunjungan.
- `ResepApotekUiTest` — satu test membuat dua resep untuk daftar index.
- `ResepServiceTest` — satu test membuat resep kedua dari status diracik/diserahkan.

Kelimanya harus disesuaikan ke keadaan yang sah (preseden penyesuaian terpisah yang sudah
disetujui pengguna: buat resep batal langsung via factory, atau pecah pemeriksaan) — perilaku
yang diuji oleh masing-masing test tidak berubah. Suite tidak hijau sampai ini dibereskan.
