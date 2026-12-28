# Rancangan: Export Excel & PDF Lap. Apotek

Tanggal: 28 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)
Library terpasang: `maatwebsite/excel ^4.0` (4.0.8) dan `barryvdh/laravel-dompdf ^3.1` (3.1.2)

## Maksud

Tombol Export Excel dan Export PDF pada halaman Lap. Apotek untuk tutup buku bulanan ke owner. Export berisi rincian transaksi di balik dua seksi yang sudah ada — Penjualan (per sumber dan per golongan) dan Pembelian (per faktur) — dengan angka yang selalu cocok dengan ringkasan di layar karena berasal dari query dan helper yang sama.

## Keputusan

- Hanya Lap. Apotek pada tahap ini; Rekap Shift, Pendapatan Lab, dan Setoran Dokter menyusul bila pola ini terbukti.
- Excel multi-sheet (satu workbook): sheet **Penjualan**, sheet **Per Golongan**, sheet **Pembelian**. PDF satu dokumen A4 landscape dengan seksi yang sama berurutan dan header tabel berulang. Nama berkas `lap-apotek-{dari}-{sampai}.xlsx/.pdf`.
- Rentang export memakai filter halaman yang sedang aktif (`dari`/`sampai`, default bulan berjalan seperti laporan layar), divalidasi `FilterLaporanRequest` yang sudah ada.
- **Rincian penjualan** adalah baris transaksi ternormalisasi dengan kolom: Tanggal, Sumber, Golongan, No. Dokumen, Pasien/Pembeli, Obat/Komponen, Jumlah, Harga Satuan, Pendapatan, HPP, Laba.
  - Poli & racikan: dari `apt_pengeluaran_resep` (tanggal serah, no. resep, pasien dari kunjungan, obat, harga jual per batch). Racikan masuk sumber poli seperti laporan layar.
  - Umum: dari detail penjualan umum (tanggal penjualan, no. penjualan, pasien atau nama pembeli).
  - Jasa: baris `jasa_racik`/`embalase` per item resep (harga satuan kosong, HPP 0, komponen sebagai nama).
  - Retur: baris retur pasien yang disetujui (pendapatan dan HPP negatif; harga satuan = nilai kembali ÷ jumlah).
  - Pengecualian tagihan batal mengikuti query `penjualanApotek()` existing per sumber, sehingga jumlah rincian = ringkasan layar. Urutan rincian: kelompok sumber (poli, umum, jasa, retur), lalu tanggal naik, dengan baris subtotal per kelompok.
- **Per Golongan** memakai baris transaksi yang sama (poli + umum + retur; jasa dikecualikan seperti laporan layar) ditambah kolom Golongan, terurut golongan lalu tanggal, dengan subtotal per golongan.
- **Pembelian**: ringkasan per supplier existing, ditambah rincian per faktur: Tanggal Faktur, No. Faktur, Supplier, Total, Terbayar (as-of akhir rentang), Kredit Retur (as-of), Sisa — terurut supplier lalu tanggal faktur, dengan subtotal per supplier.
- Angka di Excel ditulis sebagai angka murni (tanpa format teks) agar bisa dijumlah/diolah ulang; tanggal ditulis `Y-m-d`. Di PDF angka diformat seperti layar dan header dokumen memuat judul, rentang, dan tanggal cetak.

## Bukan tujuan

- Export untuk tiga laporan lain, kop/tanda tangan khusus, dan penjadwalan/penyimpanan berkas di server.
- Mengubah definisi angka laporan existing.

## Keputusan builder

- Struktur data rincian diproduksi satu kali di `LaporanService` (`penjualanDetail()`, `pembelianDetail()`) dan dipakai bersama oleh export Excel maupun PDF; `pembelianPerSupplier()` existing di-refaktor di atas `pembelianDetail()` agar tidak ada dua rumus.
- Styling workbook minimal (tanpa autosize kolom untuk rentang ribuan baris).

## Test yang wajib ada

- Service: jumlah Pendapatan/HPP per sumber dari rincian sama dengan ringkasan `penjualanApotek()` untuk fixture yang sama; rincian per golongan adalah himpunan baris yang sama tanpa jasa; rincian pembelian memakai as-of yang sama dengan rekap (pembayaran/kredit setelah akhir rentang tak terhitung).
- UI/export: tombol Export Excel dan Export PDF tampil di halaman; download Excel menghasilkan berkas bernama mengikuti rentang (Excel fake); respons PDF berheader PDF.
