# Rancangan: Export Excel & PDF per Card Lap. Apotek

Tanggal: 28 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)
Menggantikan export gabungan satu workbook/satu PDF pada fitur sebelumnya.

## Maksud

Workbook gabungan terasa sempit dan sulit dipindai ketika rincian transaksi mencapai ratusan baris sebulan. Export dipecah per card sesuai struktur halaman: setiap card (Ringkasan Penjualan, Penjualan per Golongan, Pembelian per Supplier) mendapat tombol Export Excel dan Export PDF sendiri yang hanya berisi data card itu, dengan tampilan spreadsheet yang rapi — label digabung selebar tabel, semua sel tabel bergaris, dan lebar kolom mengikuti isi.

## Keputusan

- Enam route baru di bawah `laporan/apotek/export/`: `ringkasan/excel|pdf`, `golongan/excel|pdf`, `pembelian/excel|pdf` (nama rute `laporan-apotek.{card}.excel/pdf` mengikuti pola yang disederhanakan di implementasi), izin `laporan.apotek,lihat`. Route export gabungan lama (`export-excel`/`export-pdf`) dihapus.
- **Ringkasan Penjualan** (Excel 4 sheet, PDF satu dokumen berurutan):
  1. Ringkasan: tabel per sumber existing + Neto + dua baris catatan (dibatalkan, belum dibayar).
  2. Poli: rincian resep (reguler + racikan) lalu baris retur yang berasal dari resep, masing-masing dengan subtotal kelompoknya sendiri.
  3. Umum: rincian penjualan umum lalu baris retur yang berasal dari penjualan umum, dengan subtotal kelompoknya.
  4. Jasa & Embalase: satu baris per nomor resep — Tanggal, No. Resep, Pasien, Total Jasa Racik, Total Embalase, Total — dari tagihan farmasi (resep mana pun asalnya bila ada komponennya).
- **Penjualan per Golongan**: sheet 1 ringkasan per golongan, sheet 2 rincian baris transaksi yang sama tergrup golongan dengan subtotal per golongan (jasa tetap dikecualikan).
- **Pembelian per Supplier**: sheet 1 rekap per supplier existing, sheet 2 rincian per faktur tergrup supplier dengan subtotal per supplier.
- Kolom rincian penjualan sama seperti sebelumnya (Tanggal, Sumber, Golongan, No. Dokumen, Pasien/Pembeli, Obat/Komponen, Jumlah, Harga Satuan, Pendapatan, HPP, Laba); baris retur pada `penjualanDetail()` membawa kunci asal (`poli` bila dari resep, `umum` bila dari penjualan umum) untuk penempatan sheet.
- Tampilan Excel di semua sheet: judul dan baris periode/label seksi di-merge selebar tabel, header tabel tebal berisian biru muda, semua sel dalam area tabel bergaris tipis, baris subtotal tebal, lebar kolom auto-size dari isi dengan batas atas per kolom, angka format `#,##0`, freeze pane di bawah baris periode. PDF memakai style cetak yang setara (tabel bergaris, header berulang) A4 landscape.
- Nama berkas mengikuti card dan rentang: `lap-apotek-{card}-{dari}-{sampai}.xlsx/.pdf`.

## Bukan tujuan

- Export gabungan lama dipertahankan berdampingan — ia digantikan penuh oleh export per card.
- Export untuk laporan lain (Shift/Lab/Setoran), kop/tanda tangan, dan styling di luar keterbacaan dasar.

## Keputusan builder

- Method baru `LaporanService::penjualanJasaPerResep()` untuk agregasi jasa per resep.
- Trait styling sheet yang sudah ada diperluas dengan merge baris judul/label, border semua sel, dan auto-size terbatas — dipakai semua sheet baru.

## Test yang wajib ada

- Service: agregasi jasa per resep (satu resep dengan 1 jasa racik + 2 embalase menjadi satu baris bertotal benar); asal retur pada baris rincian (resep → poli, penjualan umum → umum).
- Export: ketiga route Excel mengunduh workbook dengan nama berkas mengikuti rentang (Excel fake) dan jumlah sheet yang benar; ketiga route PDF menghasilkan dokumen PDF; tombol per card tampil di halaman; route export gabungan lama tidak ada lagi (404).
