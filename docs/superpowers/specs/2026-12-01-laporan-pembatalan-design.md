# Desain: Pembatalan Tagihan & Laporan Fase 6

**Tanggal:** 1 Desember 2026
**Status:** disetujui pemilik proyek (percakapan 1 Des 2026)
**Tugas asal:** `docs/prompts.md` 6.6

## Kenapa

Fase 6 sudah punya kasir, shift, pembayaran, retur, dan setoran dokter, tetapi belum punya laporan dan belum bisa menutup tagihan yang tidak akan tertagih. Tanpa laporan, pemilik tidak bisa mencocokkan uang shift, melihat penjualan apotek, laba kotor, atau pendapatan lab. Tanpa pembatalan, tagihan macet menumpuk di daftar kasir dan menahan status kunjungan.

## Ruang lingkup

1. Pembatalan tagihan (write-off).
2. Empat laporan: rekap shift, penjualan apotek, pendapatan lab, setoran dokter per shift.

## Keputusan yang mengikat

- Penjualan apotek dicatat saat barang diserahkan, bukan saat dibayar. Lab dicatat saat tagihan lab dibuat (hasil selesai). Rekap shift yang menjawab uang masuk.
- Laba kotor = penjualan neto − HPP. HPP per baris = `jumlah × harga_beli batch × (1 + ppn_persen/100)`, dengan `ppn_persen` kosong berarti tanpa PPN.
- Retur pasien yang disetujui mengurangi penjualan dan HPP pada tanggal retur, sebagai baris negatif. Barangnya kembali ke stok, jadi biayanya ikut batal. Baris retur tampil terpisah: angka poli dan umum tetap bruto, sedangkan penjualan neto = poli + umum + jasa + retur.
- Tagihan batal keluar dari penjualan neto dan ditampilkan sebagai baris "dibatalkan" (informasi, tidak menambah pendapatan). Baris ini hanya menghitung tagihan `jenis='farmasi'`.
- Pembatalan tagihan penjualan umum ikut menandai `apt_penjualan_umum.status = 'batal'`. Retur pasien ditolak untuk tagihan batal, bukan gagal dengan pesan yang membingungkan.
- Baris "belum dibayar" = sisa tagihan farmasi setelah pembayaran (`total − Σ pembayaran`), seluruh komponen termasuk konsultasi. Labelnya menyebut hal itu.
- Rekap shift memakai uang bersih `jumlah_bayar − kembalian`, dikelompokkan per shift, kasir, dan metode bayar. Kasir = `bil_pembayaran.kasir_id` (yang menerima uang), bukan pemilik shift.
- Shift tanpa pembayaran tidak muncul di rekap shift maupun laporan setoran.
- Rentang tanggal laporan setoran memilih shift yang punya pembayaran pada rentang itu, sama seperti rekap shift.
- Rekap shift memakai uang bersih `jumlah_bayar − kembalian`, dikelompokkan per shift, kasir, dan metode bayar.
- Setoran dokter = Σ konsultasi tagihan yang lunas di shift itu, dipecah tunai/transfer proporsional menurut pembayaran **pada shift itu**. Ini menggantikan shortcut "metode pembayaran terakhir".
- Pembatalan memakai izin `hapus` per menu kasir. Default hanya admin; bisa dibuka lewat UI Hak Akses tanpa ubah kode.
- Pembatalan final, alasan wajib, dicatat di `sys_log_aktivitas`. Stok tidak kembali. Kalau obat fisik kembali, jalurnya retur pasien dulu.
- Tagihan batal tidak bisa dibayar, tidak bisa disusun ulang, dan tidak menahan status kunjungan.
- Tanggal pembatalan memakai `updated_at` tagihan karena status batal bersifat final. Tidak ada kolom baru.
- Tidak ada migration dan tidak ada package baru. Tidak ada indeks baru: `docs/database.md` belum mencantumkan indeks kolom tanggal laporan dan join memakai FK yang sudah berindeks. Tambah indeks hanya bila EXPLAIN pada data nyata menunjukkan scan mahal.

## Bukan lingkup

- Refund neto proporsional (D49).
- Ekspor CSV/PDF atau cetak khusus. Bila perlu, pakai print browser.
- Membuka kembali tagihan batal.
- Batas "hanya tagihan shift sendiri".
- Laporan per dokter atau per poli di luar yang disebut 6.6.

## Risiko yang diketahui

- Penjualan apotek memakai tanggal serah barang. Tagihan yang dibatalkan bulan berikutnya menghilangkan penjualan dari periode asal dan memunculkan baris "dibatalkan" di periode pembatalan. Ini konsekuensi write-off dan terlihat di laporan.
- Setoran dokter mengabaikan pembayaran dari shift sebelumnya. Porsi tunai/transfer mengikuti metode pembayaran pada shift pelunasan.
- Laporan lab memakai tanggal tagihan dibuat, bukan tanggal hasil diverifikasi. Keduanya berdekatan pada alur sekarang.
