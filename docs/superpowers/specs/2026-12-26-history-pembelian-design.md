# Rancangan: History Pembelian

Tanggal: 26 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)

## Maksud

Menu Obat Masuk saat ini adalah daftar faktur untuk pekerjaan input harian dengan pencarian teks sederhana. History Pembelian adalah halaman riwayat tersendiri untuk menelusuri faktur lama dengan saringan lengkap — nomor faktur, supplier, rentang tanggal, dan status pembayaran — tanpa menduplikasi daftar input tersebut.

## Keputusan

- Halaman read-only di grup menu **Pembelian**, kode baru `apotek.history_pembelian`, nama rute `history-pembelian.index`, URL `apotek/history-pembelian`. Izin: `lihat` saja (apoteker diberi `L` di `HakAksesAwalSeeder`).
- Saringan: nomor faktur (teks, sebagian), supplier (dropdown id; semua supplier termasuk yang sudah nonaktif/terhapus agar faktur lama tetap ketemu), rentang **Tanggal Faktur** (`dari` s/d `sampai`, inklusif), status pembayaran (`semua`/`belum_bayar`/`sebagian`/`lunas`/`lewat`).
- Faktur berstatus `batal` ikut tampil pada saringan `semua` dengan tanda Batal; bila status pembayaran dipilih spesifik, faktur batal dikecualikan.
- Urutan: Tanggal Faktur terbaru dulu (`tanggal_faktur desc, id desc`), 20 per halaman.
- Kolom: Tanggal Faktur, No. Faktur (+ tanda Batal bila batal), Supplier, Total, Jatuh Tempo, Sisa, Status Bayar (+ tanda Lewat Jatuh Tempo). Klik baris/ tombol Lihat masuk ke rincian faktur yang sudah ada.
- Status dan sisa dihitung di server dari helper model yang sama dengan kartu tagihan (`sisaBayar()`, `statusBayar()`, `jatuhTempoLewat()` — termasuk kredit retur supplier), ditempel sebagai atribut hasil query (`sisa_bayar`, `status_bayar`, `lewat_jatuh_tempo`) agar view tidak menghitung ulang dan tidak ada rumus kedua yang bisa meleset. Penyaringan status pembayaran memakai nilai yang sama ini atas kandidat yang sudah disaring faktur/supplier/tanggal di query.
- Tanpa rekap total hasil saringan, tanpa ekspor, tanpa input baru pada tahap ini.

## Bukan tujuan

- Riwayat per obat dan perubahan harga beli (itu ranah Kartu Stock nanti).
- Menggabungkan atau menghapus daftar di menu Obat Masuk — daftar itu tetap untuk pekerjaan input harian.

## Test yang wajib ada

- Service: masing-masing saringan (no faktur, supplier, rentang tanggal inklusif, tiap status pembayaran termasuk lewat tempo; batal hanya pada `semua`), urutan terbaru dulu.
- UI: pengguna berizin lihat bisa membuka dan menyaring; tanpa izin 403; label status dan angka sisa tampil sama dengan helper model.
