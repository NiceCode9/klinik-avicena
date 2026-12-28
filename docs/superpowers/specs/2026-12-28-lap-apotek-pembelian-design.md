# Rancangan: Lap. Apotek (Penjualan + Pembelian per Supplier)

Tanggal: 28 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)

## Maksud

Lap. Apotek di app lama adalah satu laporan tutup buku bulanan untuk owner yang mencakup sisi penjualan dan sisi pembelian. Aplikasi sudah punya laporan penjualan apotek di grup Laporan; yang belum ada adalah rekap pembelian per supplier. Fitur ini menyatukan keduanya dalam satu menu di grup Pembelian, tanpa menggandakan laporan yang sudah ada.

## Keputusan

- Menu `laporan.apotek` yang sudah ada **tetap di grup Laporan** (revisi atas permintaan pengguna setelah implementasi awal sempat memindahkannya ke Pembelian) dan diganti namanya menjadi "Lap. Apotek". Kode menu dan nama rute (`laporan-apotek.index`) tidak berubah; izin tetap `laporan.apotek,lihat`.
- Seksi penjualan existing (per sumber, per golongan, neto, dibatalkan, belum dibayar) tidak berubah.
- Seksi baru **Pembelian per Supplier** pada halaman yang sama, untuk rentang tanggal yang sama:
  - Faktur yang dihitung: berstatus `aktif` dengan `tanggal_faktur` dalam rentang. Faktur batal dikecualikan.
  - Kolom: Supplier, Jumlah Faktur, Total Pembelian (Σ `total` faktur), Terbayar, Kredit Retur, Sisa Hutang — plus baris total semua supplier.
  - Posisi hutang dihitung **per tanggal akhir rentang (tutup buku)**: Terbayar hanya pembayaran aktif dengan `tanggal_bayar ≤ akhir rentang`; Kredit Retur hanya dari retur berstatus `diterima_supplier` yang diterima (diperbarui statusnya) ≤ akhir rentang, dengan rumus kredit yang sama seperti kartu tagihan. Sisa per faktur = total − terbayar − kredit; sisa supplier adalah jumlahnya (bisa negatif bila over-credit, ditampilkan apa adanya).
- Perhitungan kredit memakai helper model yang sama dengan kartu tagihan; ditambah varian as-of (`kreditReturSampai`) yang berbagi badan hitung yang sama dengan `kreditRetur()`.

## Bukan tujuan

- Laporan nilai persediaan, umur hutang per faktur, dan ekspor — di luar tahap ini.
- Mengubah definisi angka penjualan existing.

## Keputusan builder

- Pengelompokan dilakukan per faktur lalu dijumlahkan per supplier di service laporan (volume bulanan kecil); tidak ada agregasi SQL kedua yang bisa meleset dari helper kredit.

## Test yang wajib ada

- Service: dua supplier dalam rentang; faktur di luar rentang dan faktur batal tidak terhitung; pembayaran setelah tanggal akhir tidak mengurangi Terbayar; kredit retur yang diterima setelah tanggal akhir tidak mengurangi Kredit Retur pada rentang itu (tetapi mengurangi pada rentang yang memuatnya).
- UI: halaman memuat seksi Pembelian per Supplier beserta baris suppliernya; menu tampil di grup Pembelian.
