# Desain: Mengubah dan Membatalkan Resep (Opsi A — Gerbang di Apoteker)

Tanggal: 17 Des 2026 · Status: disetujui pemilik 17 Des 2026 (termasuk penjaga pembayaran di bawah)

## Intent dan mengapa

Resep yang sudah terbit tidak punya jalan keluar: `ResepController` tidak punya edit/batal,
dan apotek tidak punya cara melepaskan resep yang nyangkut di antrean. Dokter yang lupa
memasukkan obat atau salah dosis terpaksa membuat resep baru atau menghubungi apotek tanpa
dukungan sistem. Perubahan ini memberi jalan keluar yang terkendali tanpa mengubah alur
utama yang berjalan.

## Keputusan yang sudah diambil

- **Opsi A (dipilih pemilik, 17 Des 2026):** gerbang tetap validasi apoteker. Dokter bebas
  mengubah/membatalkan selama resep belum divalidasi; farmasi dapat membatalkan validasi
  untuk membuka kembali edit dokter. Bukan alur SIMRS "kunci resep oleh dokter" (opsi B,
  ditolak karena menambah status `draf`, risiko resep tak terkunci dilupakan, dan perubahan
  ENUM/nomor resep yang besar).
- Golongan obat tetap hanya untuk laporan (keputusan poin 2, ditangani manual client).
  Sinkronisasi SATUSEHAT resep tetap ditunda (keputusan poin 1).
- "Kunci" dalam arti menahan stok tidak ada: stok tetap dipotong FEFO saat diracik/diserah.

## Aturan per aksi

| Aksi | Pelaku | Syarat status | Syarat lain | Efek |
|---|---|---|---|---|
| Ubah item resep | Dokter pemeriksa / admin | `diterbitkan` | `pemeriksaan->bolehDiubahOleh()` (termasuk belum dikunci) | Semua item diganti dengan isi form terbaru dalam satu transaksi |
| Batalkan resep | Dokter pemeriksa / admin | `diterbitkan` | sama seperti ubah + alasan wajib | Status → `batal` |
| Batalkan resep | Apoteker | `diterbitkan` atau `divalidasi` | alasan wajib | Status → `batal` |
| Batalkan validasi | Apoteker | `divalidasi` | pemeriksaan belum dikunci | → `diterbitkan`, `apoteker_id`/`divalidasi_pada` dibersihkan |

Batas keras: `diracik` dan `diserahkan` tidak bisa diubah/dibatalkan lewat jalur ini
(bahan racikan sudah terpotong di tahap diracik; obat diserahkan dikoreksi lewat retur
pasien). Batal oleh dokter sesudah divalidasi tetap harus lewat farmasi (batalkan validasi
dulu, atau farmasi yang membatalkan langsung).

Alasan pembatalan disimpan di `erm_resep.catatan` dan dicatat ke `sys_log_aktivitas`
(pola yang sudah dipakai retur supplier). Setelah pembatalan langsung oleh farmasi maupun
dokter, status kunjungan disinkronkan bila semua resep kunjungan sudah `diserahkan`/`batal`
(pola yang sama dengan `ResepApotekService::serahkan`).

## Interaksi dengan penguncian pemeriksaan (terverifikasi di kode 17 Des 2026)

Fakta saat ini:

1. `PembayaranService::bayar` — saat tagihan farmasi lunas, **semua** pemeriksaan pada
   kunjungan dikunci (`dikunci=true`), lalu kunjungan disinkronkan. Tidak ada pemeriksaan
   status resep.
2. `StatusKunjunganService::targetSinkron` menentukan `selesai` murni dari tagihan
   (farmasi lunas/batal dan lab beres), tanpa melihat resep.
3. Daftar kasir menampilkan semua tagihan farmasi `belum_bayar` tanpa filter status resep,
   sehingga tagihan **bisa dibayar saat resep masih tertunda** (tagihan sudah berisi
   konsultasi sejak `PemeriksaanService::simpanFinal`).
4. Sesudah ada pembayaran pertama, `TagihanService::pastikanBelumLunas` menolak
   `susunFarmasi`/`tambahDetail` — artinya `serahkan` resep yang sah ikut tertolak
   (`DataTerkunciException`). Ini jebakan lama di luar perubahan ini.
5. `Pemeriksaan::bolehDiubahOleh()` mengembalikan false bila sudah dikunci, jadi
   penguncian karena lunas otomatis menutup jendela edit dokter — konsisten dengan Q6
   ("tidak ada koreksi setelah terkunci").

Konsekuensi untuk desain ini:

- Edit/batal oleh dokter memakai gerbang `bolehDiubahOleh()` yang ada, sehingga tertutup
  otomatis saat tagihan lunas. Tidak ada mekanisme buka kunci pemeriksaan.
- Batalkan validasi oleh farmasi **ditolak bila pemeriksaan sudah dikunci**, karena
  tujuannya membuka edit dokter yang sudah tidak mungkin. Pembatalan langsung oleh farmasi
  tetap boleh (membersihkan antrean resep tertunda; tidak ada efek stok/tagihan karena
  rincian obat baru masuk tagihan saat serah).
- **Penjaga pembayaran (diputuskan pemilik 17 Des 2026, dikerjakan sekarang):**
  `PembayaranService::bayar` menolak pembayaran tagihan farmasi kunjungan poli bila masih
  ada resep berstatus di luar `diserahkan`/`batal` — meniru pola
  `adaPermintaanBelumTerkunci` untuk lab. Ini menutup jebakan nomor 4 di atas. Penjualan
  umum (tanpa resep) dan tagihan lab tidak terpengaruh.

## Bagian kode yang disentuh

- `app/Services/Erm/ResepService.php` — `perbaruiDenganItem()` (ganti seluruh item,
  reuse validasi item yang ada), `batalkan()`; injeksi `StatusKunjunganService` untuk
  sinkronisasi sesudah batal.
- `app/Services/Apotek/ResepApotekService.php` — `batalkanValidasi()`, `batalkan()`.
- `app/Http/Controllers/Master/ResepController.php` — `edit`, `update`, `batalkan`;
  izin baru `izin:erm.resep,ubah` (menu/kode tidak berubah; hak awal di
  `HakAksesAwalSeeder` mengikuti peran yang kini punya `erm.resep,tambah`).
- `app/Http/Controllers/Apotek/ResepApotekController.php` — `batalkanValidasi`,
  `batalkan` memakai izin `apotek.resep,ubah` yang sudah ada.
- `routes/registrasi.php` (resep dokter), `routes/apotek.php` (resep farmasi).
- Blade: halaman edit resep dokter (memakai ulang struktur form create), tombol-tombol
  di halaman detail resep kedua sisi. Alasan batal memakai form sederhana.
- `app/Services/Billing/PembayaranService.php` — penjaga resep aktif sebelum pembayaran.

Tidak perlu migration: ENUM status sudah mengenal `batal`, alasan memakai kolom `catatan`.

## Tes

- Service: ubah item hanya dari `diterbitkan`; batal dokter ditolak sesudah divalidasi;
  batalkan validasi mengembalikan status dan membersihkan apoteker; batal farmasi dari
  `diterbitkan`/`divalidasi` dengan alasan; semua aksi ditolak dari `diracik`/`diserahkan`;
  edit/batal dokter ditolak untuk dokter lain dan untuk pemeriksaan terkunci; batalkan
  validasi ditolak bila pemeriksaan terkunci.
- Penjaga pembayaran: pembayaran farmasi ditolak selama resep aktif, diterima sesudah
  semua resep `diserahkan`/`batal`; pembayaran lab dan penjualan umum tetap jalan.
- UI: tombol tampil sesuai status dan izin.

## Di luar cakupan

- Presisi desimal stok 2 vs 3 (poin 4, dibahas terpisah sesudah ini).
- Sinkronisasi SATUSEHAT resep (poin 1, sengaja ditunda pemilik).
- Edit parsial per item dari sisi farmasi; farmasi tidak mengedit isi resep, hanya
  membatalkan validasi atau membatalkan resep.
