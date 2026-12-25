# Rancangan: Penerimaan Obat dan Tagihan Supplier (Tahap 1)

Tanggal: 25 Desember 2026
Branch kerja: `fitur/penerimaan-tagihan-supplier` (target merge: `fitur/satusehat-integrasi-v1`)

## Maksud dan alasan

Alur obat masuk saat ini sudah benar secara inti (transaksi atomik, batch + mutasi, kunci faktur ganda), tetapi hasil audit menemukan celah yang bisa membuat stok dan total faktur salah dari pemakaian normal, dan tidak ada pencatatan tagihan supplier sama sekali: tidak ada tanggal jatuh tempo, tidak ada pembayaran per faktur, dan tidak ada diskon/materai/koreksi seperti faktur supplier nyata. Client meminta kemampuan dan alur aplikasi lama ditiru di aplikasi sekarang (bukan tampilan desktop-nya), dengan varian/kemasan obat secara sadar diabaikan untuk saat ini.

## Tujuan tahap 1

1. Perbaiki celah audit penerimaan yang disetujui: obat/supplier nonaktif ditolak server, baris detail duplikat ditolak, presisi/batas nilai divalidasi, urutan tanggal masuk akal, daftar penerimaan bisa dicari.
2. Lengkapi faktur menyerupai faktur supplier nyata: diskon per item dan per faktur (% atau Rupiah), materai, koreksi nominal, ED Bulan–Tahun atau tanggal spesifik (kosong = 5 tahun dari pembelian), No. PO/SP opsional.
3. Catat tagihan per faktur: tanggal jatuh tempo sejak faktur dibuat, dan pembayaran per faktur (boleh sebagian) dengan sisa dan status turunan.
4. Sediakan pembatalan penerimaan terbatas untuk salah input (pengganti edit faktur).
5. Pisahkan grup menu Obat Masuk dari grup Apotek & Farmasi sebagai awal grup mandiri; sub-menu lain menyusul satu per satu setelah tahap 1 jalan dan sesuai.

Bukan tujuan tahap 1: varian/kemasan kecil-besar, workflow PO/pemesanan, QC/karantina, edit faktur bebas, retur supplier mengurangi tagihan, halaman monitoring Jatuh Tempo tersendiri, cetak tanda terima, halaman History Pembelian/Kartu Stock/Lap. Apotek/Mutasi & Penyesuaian sebagai menu baru (masing-masing tahap lanjutan dengan rancangan tersendiri).

## Pendekatan yang dipilih

- **A. Bertahap dalam satu rancangan (dipilih).** Tahap 1 mengerjakan poin 1–5 di atas sebagai satu paket yang teruji; menu-menu baru menyusul satu per satu. Tagihan dibangun di atas data faktur yang sudah diperbaiki, sehingga tidak dikerjakan dua kali.
- **B. Minimal dulu** (hanya jatuh tempo + penanda lunas sekali bayar): ditolak karena kebutuhan pencatatan pembayaran per faktur yang dinyatakan client tidak terpenuhi.
- **C. Serupa app lama sekaligus**: ditolak karena bertabrakan dengan keputusan D46 (faktur immutable) dan terlalu besar untuk satu putaran.

## Aturan dan keputusan yang disepakati

### Diskon dan total tagihan

- Diskon hanya mengurangi total yang dibayar ke supplier. HNA batch tetap harga gross dari faktur; harga jual ke pasien dan HPP laporan tetap berbasis HNA gross (konsekuensi yang diterima dari keputusan client).
- PPN mengikuti aturan resmi: potongan harga yang dicantumkan dalam faktur pajak mengurangi DPP (definisi harga jual UU PPN Pasal 1 angka 18; PPN = tarif × DPP Pasal 8A). PPN dihitung dari jumlah sesudah diskon.
- Rumus total, semua bulatan half-up 2 desimal di nominal yang disimpan. Titik bulat (keputusan builder, konsisten dengan pola subtotal per baris di penjualan umum): `line_gross` per baris dibulatkan dulu, `line_discount` per baris dibulatkan, `diskon_faktur_rupiah`, `ppn_nominal`, dan `total` dibulatkan. Contoh acuan hitung (dipakai sebagai oracle test; total sistem adalah sumber tagihan dan boleh selisih sen dari total cetak supplier):
  - `line_gross = jumlah × harga_beli`
  - `line_discount = diskon_persen ? line_gross × persen/100 : diskon_rupiah` (divalidasi ≤ line_gross)
  - `subtotal_gross = Σ line_gross`; `diskon_item = Σ line_discount`
  - `diskon_faktur = persen ? (subtotal_gross − diskon_item) × persen/100 : nominal` (divalidasi ≤ sisa itu) — keputusan builder: persen faktur dihitung setelah diskon item.
  - `DPP = subtotal_gross − diskon_item − diskon_faktur`
  - `ppn_nominal = ppn_persen kosong ? 0 : DPP × ppn_persen/100` (ppn kosong berarti HNA sudah termasuk PPN, aturan lama tidak berubah)
  - `total = DPP + ppn_nominal + materai + koreksi`
  - Contoh acuan: A 100 × Rp1.000 = Rp100.000, diskon item 10% = Rp10.000; B 10 × Rp50.000 = Rp500.000, diskon item Rp25.000; C 2,5 × Rp13,33 = Rp33,325 → Rp33,33, tanpa diskon. Subtotal gross Rp600.033,33; diskon item total Rp35.000; diskon faktur 5% × Rp565.033,33 = Rp28.251,67; DPP Rp536.781,66; PPN 11% = Rp59.045,98; materai Rp10.000; koreksi −Rp5.000; **total Rp600.827,64**.
- Materai: input nominal Rupiah ≥ 0, default 0. Koreksi: input bertanda (boleh negatif), default 0, hanya masuk total — tidak masuk DPP dan tidak mengubah HNA. Total hasil akhir divalidasi ≥ 0.
- Kolom snapshot disimpan di `apt_penerimaan`: `diskon_faktur_rupiah`, `materai`, `koreksi`, `ppn_nominal` (selain `total` yang sudah ada, kini berarti total tagihan). Di detail: `diskon_persen` (nullable, untuk tampilan) dan `diskon_rupiah`.

### Tanggal dan kedaluwarsa

- `tanggal_jatuh_tempo` (date, nullable untuk baris lama) diisi saat faktur dibuat. UI boleh mengisi tanggal langsung atau jumlah hari yang dihitung dari `tanggal_faktur`; yang disimpan hanya tanggal. Wajib diisi untuk faktur baru, boleh dikosongkan hanya bila diisi eksplisit lewat UI (field kosong = tanpa jatuh tempo) — builder menetapkan lewat validasi `nullable` dengan default UI terisi dari hitungan hari bila hari diisi.
- `tanggal_terima` wajib ≥ `tanggal_faktur` (perbaikan nice-to-have yang disetujui).
- ED per baris punya dua mode input: Bulan–Tahun (disimpan sebagai tanggal terakhir bulan itu di `tanggal_kedaluwarsa`) atau tanggal spesifik. Keduanya kosong berarti `tanggal_faktur + 5 tahun`. ED lampau tetap ditolak, termasuk Bulan–Tahun yang periodenya sudah lewat seluruhnya.
- Presisi divalidasi server: `jumlah` maks. 3 desimal, `harga_beli`/nominal uang maks. 2 desimal, dengan batas maksimum wajar mengikuti `DECIMAL(12,3)`/`DECIMAL(15,2)`.

### Perbaikan audit penerimaan (disetujui)

- Obat atau supplier berstatus tidak aktif ditolak di service (`InvalidArgumentException` dengan pesan jelas), termasuk yang berubah status di antara pilih dan simpan. Dropdown supplier di form hanya menampilkan yang aktif (picker obat sudah begitu).
- Baris duplikat `(obat_id, nomor_bets, tanggal_kedaluwarsa)` dalam satu faktur ditolak.
- Daftar penerimaan dapat dicari (nomor faktur/supplier).

### Pembatalan penerimaan (pengganti Koreksi Faktur)

- Faktur tersimpan tetap tidak bisa diedit (D46 dipertahankan). Field Koreksi pada input baru adalah satu-satunya penyesuaian nominal.
- Pembatalan hanya bila: semua batch faktur masih utuh — didefinisikan ketat (keputusan builder): `jumlah_sisa == jumlah_masuk` untuk setiap batch, tidak ada baris di `apt_pengeluaran_resep`, `apt_penjualan_umum_detail`, `apt_retur_pasien_detail`, maupun `apt_opname_detail` yang mereferensikan batch tersebut, tidak ada detail retur supplier berstatus selain `batal` untuk batch tersebut (retur draf belum memotong stok tetapi tetap memblokir, karena barisnya menggantung ke batch), dan tidak ada pembayaran sah ke faktur itu. Alasan wajib disimpan (`alasan_batal`, `dibatalkan_pada`, `dibatalkan_oleh`, `status` penerimaan `aktif|batal`).
- Pembalikan stok memakai jenis mutasi baru `batal_penerimaan` terhadap batch tertentu (boleh walau batch sudah lewat kedaluwarsa, seperti retur supplier), di dalam satu transaksi dengan perubahan status.
- Nomor faktur yang sama boleh diinput ulang setelah pembatalan: unique DB `(supplier_id, no_faktur)` diganti cek service di dalam kunci baris supplier (pola yang sudah ada) dengan hanya faktur berstatus aktif yang dihitung. Ini titik yang disengaja diubah dari skema lama dan wajib ada test konkurensi sekuensialnya.
- Aksi pembatalan memakai izin `apotek.penerimaan,ubah` (kode menu tidak berubah; menu tetap `apotek.penerimaan`).
- Penerimaan berstatus `batal` tidak boleh menjadi dasar retur supplier baru: `ReturSupplierService::simpan()`/`perbarui()` wajib ikut diubah menolak faktur batal (keputusan builder).

### Pembayaran per faktur

- Tabel baru `apt_pembayaran_supplier`: `penerimaan_id`, `tanggal_bayar`, `jumlah_bayar`, `metode_bayar_id` (master yang sama dengan kasir pasien), `no_referensi` nullable, `catatan` nullable, `dibayar_oleh`, `status` (`aktif|batal`), `alasan_batal` nullable, timestamps.
- Service `PembayaranSupplierService`: `bayar()` mengunci baris penerimaan, menolak faktur batal, menolak kelebihan bayar (jumlah > sisa), menolak tanggal masa depan, jumlah > 0. Batas tanggal (keputusan builder): `tanggal_bayar` tidak boleh mendahului `tanggal_faktur` faktur itu (pembayaran sebelum faktur terbit tidak masuk akal), tetapi boleh mendahului `tanggal_terima`. Sebaliknya `tanggal_jatuh_tempo` tidak dibatasi terhadap `tanggal_faktur`/`tanggal_terima` — faktur lama yang baru diterima dan sudah lewat tempo adalah kenyataan yang harus bisa dicatat dan langsung tampil Lewat Jatuh Tempo. `batalkan()` hanya untuk yang aktif, alasan wajib, tidak menghapus baris.
- Sisa = `total − Σ pembayaran aktif`. Status turunan (tidak disimpan): Belum Bayar / Sebagian / Lunas; tanda Lewat Jatuh Tempo bila `tanggal_jatuh_tempo < hari ini` dan sisa > 0.
- Pembayaran tidak bisa diedit. UI tahap 1 berada di halaman rincian Obat Masuk (form bayar + daftar pembayaran + tombol batalkan), izinnya memakai `apotek.penerimaan` (`tambah` untuk bayar, `ubah` untuk batalkan pembayaran) — belum dibuat kode menu baru.
- Retur supplier tidak mengurangi sisa pada tahap ini (batasan sadar; nota kredit adalah pekerjaan lanjutan).

### Menu

- Grup baru mandiri di `config/menu.php`, nama builder: **Pembelian**, berisi untuk tahap 1: Obat Masuk (kode `apotek.penerimaan`, rute sama) dan Retur Supplier (kode `apotek.retur_supplier`, rute sama) yang dipindah dari grup Apotek & Farmasi. Kode menu dan rute tidak berubah; hanya pengelompokan yang berubah, lalu `menu:sinkron` dijalankan.
- Sub-menu History Pembelian, Kartu Stock, Jatuh Tempo, Lap. Apotek, Mutasi & Penyesuaian dibangun satu per satu pada tahap lanjutan setelah tahap 1 jalan dan sesuai, masing-masing dengan rancangan tersendiri.

## Bentuk perubahan teknis (garis besar untuk bahan rencana)

- Migration baru: kolom di `apt_penerimaan` (`tanggal_jatuh_tempo`, `no_po_sp`, `status`, `alasan_batal`, `dibatalkan_pada`, `dibatalkan_oleh`, `diskon_faktur_rupiah`, `materai`, `koreksi`, `ppn_nominal`), kolom di `apt_penerimaan_detail` (`diskon_persen`, `diskon_rupiah`), tabel `apt_pembayaran_supplier`, penggantian unique faktur, jenis mutasi `batal_penerimaan` pada whitelist `StokService` (enum DB `apt_mutasi_stok.jenis_mutasi` diperiksa saat implementasi via migration alter bila perlu).
- Service: `PenerimaanService` diperluas (validasi aktif/duplikat/presisi via FormRequest, hitung total baru, `batalkan()`), `PembayaranSupplierService` baru; `StokService` hanya menambah jenis mutasi batal.
- Controller tipis baru `PembayaranSupplierController` untuk bayar/batalkan dari halaman rincian; `PenerimaanController` menyesuaikan create (dropdown supplier aktif, mode ED, diskon, materai/koreksi, jatuh tempo) dan index (cari).
- Blade penerimaan: form create (mode ED, diskon per baris, diskon faktur, materai, koreksi, PO/SP, jatuh tempo hari/tanggal), show (ringkasan tagihan + pembayaran), index (pencarian). View tetap server-rendered sesuai aplikasi.
- Model `Penerimaan` mendapat helper turunan sisa/status bayar; `PenerimaanDetail` cast diskon.
- Hak akses: peran yang sudah punya `apotek.penerimaan` tambah perlu juga `ubah` untuk batal — diatur di `HakAksesAwalSeeder` untuk peran apoteker/admin sesuai pola existing (dicek saat implementasi).
- Test: perluasan `PenerimaanServiceTest` + `PenerimaanUiTest`, test pembayaran supplier (sebagian, kelebihan ditolak, batal, lewat tempo), test pembatalan (utuh boleh, terpakai ditolak, sudah dibayar ditolak, faktur bisa diinput ulang), dan rumus total termasuk contoh diskon+PPN di dokumen ini.

## Keputusan builder yang masih terbuka (ditetapkan saat rencana/implementasi, disebut di sini agar sadar)

- Nilai persen diskon faktur dihitung setelah diskon item (dipilih di atas).
- ED kosong dihitung dari `tanggal_faktur`, bukan `tanggal_terima`.
- Nama grup menu baru "Pembelian".
- Batas maksimum nominal mengikuti lebar kolom DB; pesan validasi bahasa Indonesia mengalir dari FormRequest.

## Data lama dan go-live

Aplikasi masih dalam tahap pengembangan dan belum production; tahap 1 tidak menyentuh data lama. Baris `apt_penerimaan` lama tidak di-backfill: `tanggal_jatuh_tempo` kosong berarti tanpa jatuh tempo, dan tanpa baris pembayaran berarti tampil Belum Bayar — perilaku maju ini diterima apa adanya. Tidak ada tugas input pembayaran awal dalam tahap 1.

## Risiko yang diketahui

- Menghapus unique DB faktur mengandalkan kunci baris supplier di service; bila jalur input faktur lain ditambahkan kelak tanpa kunci yang sama, perlindungan ganda hilang.
- Diskon tidak masuk HNA berarti HPP dan harga jual berbasis harga gross; selisih laba terhadap uang riil yang dibayar ke supplier adalah konsekuensi keputusan client, bukan bug hitung.
- Retur supplier tidak mengurangi tagihan pada tahap 1: sisa bisa tampak lebih besar setelah retur sampai pekerjaan nota kredit dikerjakan.
- Batas Bulan–Tahun yang disimpan sebagai akhir bulan: obat yang kedaluwarsa "12/2026" di kemasan diperlakukan habis 31 Desember 2026 untuk FEFO dan peringatan.
