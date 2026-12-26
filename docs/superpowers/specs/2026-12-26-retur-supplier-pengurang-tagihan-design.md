# Rancangan: Retur Supplier Mengurangi Tagihan (Nota Kredit)

Tanggal: 26 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama, tanpa branch baru)

## Maksud

Tahap 1 penerimaan sudah mencatat pembayaran per faktur, tetapi retur supplier yang sudah diterima supplier belum mengurangi sisa tagihan — hutang bisa tampak lebih besar daripada yang sebenarnya setelah barang diretur. Fitur ini menutup celah itu mengikuti praktik umum: pengurangan hutang diakui saat supplier menerima kembali barangnya.

## Keputusan

- **Momen pengakuan:** saat status retur menjadi `diterima_supplier`. Status itu terminal (tidak bisa dibatalkan), jadi kreditnya permanen dan tidak perlu jalur pembalikan.
- **Besar kredit per baris retur** dihitung hidup dari snapshot faktur (tanpa migration, tanpa kolom baru):
  - `line_gross = bulat(jumlah × harga_beli)` per detail penerimaan batch terkait; `line_net = line_gross − diskon_rupiah` detail itu.
  - Porsi diretur: `portion_net = bulat(line_net × jumlah_retur ÷ jumlah_baris)`.
  - `portion_dpp = bulat(portion_net × (total_net_faktur − diskon_faktur_rupiah) ÷ total_net_faktur)` — bagian diskon faktur dialokasikan proporsional; bila total net faktur 0, `portion_dpp = portion_net`.
  - `kredit_baris = portion_dpp + (ppn_persen faktur kosong ? 0 : bulat(portion_dpp × ppn_persen/100))`.
  - Materai dan koreksi faktur tidak ikut dikreditkan.
  - Batch tanpa detail penerimaan (fallback): `portion_dpp = bulat(jumlah_retur × harga_beli batch)`.
  - Akumulasi kredit per baris penerimaan dibatasi nilai net barisnya (mencegah kredit berlebih bila stok batch bertambah lagi lewat retur pasien lalu diretur ulang).
  - Semua pembulatan half-up 2 desimal; pembagian memakai skala 6.
- **Sisa tagihan:** `sisa = total − Σ pembayaran aktif − Σ kredit retur diterima`. Boleh negatif (supplier berutang ke klinik); pembayaran baru otomatis tertolak oleh cek kelebihan bayar yang ada karena jumlah bayar positif selalu > sisa negatif.
- **Status turunan:** `lunas` bila sisa ≤ 0 dan total > 0 (termasuk lunas lewat kredit); `sebagian` bila ada pembayaran aktif atau kredit > 0 dan belum lunas; selain itu `belum_bayar`. `jatuhTempoLewat()` tidak berubah maknanya karena membaca sisa yang sama.
- **Tampilan:** kartu Tagihan Supplier di rincian Obat Masuk menambah baris "Kredit Retur Supplier"; halaman rincian Retur Supplier menampilkan total kredit retur itu (bermakna penuh saat status `diterima_supplier`).
- Pembatalan faktur, pembatalan pembayaran, dan alur retur yang ada tidak berubah. Nomor dokumen kredit memakai `no_retur` yang sudah ada; tidak ada field nomor nota kredit PBF pada tahap ini.

## Bukan tujuan

- Kredit tidak dipakai mengurangi faktur lain (kredit tetap melekat di faktur asalnya; sisa negatif hanya ditampilkan).
- Tidak ada refund/uang keluar dari retur, tidak ada perubahan pada mutasi stok retur.

## Keputusan builder

- Sisa negatif ditampilkan apa adanya (mis. −RpX) dengan label status lunas; tidak dibuatkan akun piutang supplier terpisah.
- Helper kredit tinggal di model `Penerimaan` (dan pemakaian per-retur di model `ReturSupplier`); tidak ada service baru.

## Test yang wajib ada

- Kredit parsial satu baris: sisa dan status benar setelah retur diterima; sebelum diterima (draf/dikirim) sisa belum berubah.
- Baris terdiskon (item + faktur) dan faktur ber-PPN: kredit persis membalik porsi DPP + PPN-nya.
- Kredit melunasi tagihan tanpa pembayaran; kredit melebihi sisa menghasilkan sisa negatif dan pembayaran baru ditolak.
- Retur dibatalkan dari dikirim: tidak ada kredit.
- Tampilan: kartu tagihan memuat baris Kredit Retur Supplier.
