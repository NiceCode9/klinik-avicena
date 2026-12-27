# Rancangan: Kartu Stock

Tanggal: 27 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)

## Maksud

Kartu Stock adalah buku besar kronologis satu obat: semua mutasinya urut waktu naik dengan saldo berjalan total obat, bisa dibatasi rentang tanggal, untuk menelusuri selisih dan riwayat keluar-masuk. Berbeda dari halaman rincian Stok Obat yang fokus per batch untuk pekerjaan sehari-hari.

## Keputusan

- Menu baru di grup Pembelian: kode `apotek.kartu_stok`, nama "Kartu Stock", rute `kartu-stok.index` (`apotek/kartu-stok`), izin `lihat` saja (apoteker diberi `L` di seeder).
- Obat dipilih lewat dropdown semua obat yang belum terhapus (termasuk yang nonaktif); tanpa obat terpilih halaman hanya menampilkan pemilih dan petunjuk.
- Rentang tanggal default bulan berjalan sampai hari ini, bisa diubah (`dari`/`sampai` inklusif pada `created_at` mutasi).
- Saldo kartu adalah total fisik semua batch obat digabung — termasuk batch kedaluwarsa — berbeda dari "stok tersedia" di Stok Obat. Invariannya sama dengan buku besar: saldo berjalan = jumlah kumulatif semua mutasi sampai titik itu.
- Tabel periode: Tanggal (waktu mutasi), Batch (nomor bets + tanggal kedaluwarsa), Mutasi (label Indonesia dari `jenis_mutasi`), Petugas, Masuk, Keluar, Saldo. Saldo awal periode = Σ mutasi sebelum `dari`; setiap baris menampilkan saldo berjalan sesudah mutasi itu; kaki tabel menampilkan total masuk, total keluar, dan saldo akhir periode.
- Seluruh mutasi dalam periode ditampilkan sekaligus tanpa paginasi (satu obat dalam satu periode), agar siap cetak; volume satu obat tetap kecil.
- Print memakai print bawaan browser dengan CSS cetak minimal (navigasi, form, dan tombol disembunyikan); tidak ada PDF/Excel server-side pada tahap ini.
- Read-only: tidak ada aksi mutasi dari halaman ini.

## Keputusan builder

- Obat yang sudah terhapus (soft delete) tidak ditawarkan di dropdown dan tidak bisa dibuka kartunya (konsisten dengan binding model existing); mutasinya tetap utuh di database.
- Batas atas jumlah baris tidak dipasang; bila periode dipilih sangat panjang, tabel bisa panjang — diterima untuk lingkup klinik.

## Test yang wajib ada

- Service: saldo awal dari mutasi sebelum periode, saldo berjalan menaik lintas batch (masuk, keluar, kembali), total masuk/keluar dan saldo akhir periode, mutasi di luar rentang tidak masuk baris maupun total periode (tetapi masuk saldo awal bila sebelum `dari`).
- UI: berizin lihat dapat membuka dan memilih obat; tanpa izin 403; obat nonaktif tetap dapat dipilih.
