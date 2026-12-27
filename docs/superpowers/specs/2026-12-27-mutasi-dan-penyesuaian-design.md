# Rancangan: Mutasi & Penyesuaian

Tanggal: 27 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)

## Maksud

Buku besar mutasi (`apt_mutasi_stok`) saat ini hanya bisa dilihat per obat (Stok Obat dan Kartu Stock). Halaman ini menyediakan daftar mutasi lintas semua obat untuk kebutuhan audit dan penelusuran ("mutasi minggu ini", "mutasi oleh petugas X", "semua opname minus bulan ini"). Sisi penyesuaian stok saat ini tetap lewat Stock Opname yang sudah ada dan terkontrol; halaman ini hanya menyediakan jalan pintas resmi ke sana, tanpa jalur ubah stok baru.

## Keputusan

- Menu baru di grup Pembelian: kode `apotek.mutasi_penyesuaian`, nama "Mutasi & Penyesuaian", rute `mutasi-penyesuaian.index` (`apotek/mutasi-penyesuaian`), izin `lihat` saja (apoteker diberi `L` di seeder).
- Daftar semua mutasi terurut terbaru dulu (`created_at desc, id desc`), 25 per halaman dari SQL.
- Saringan: rentang tanggal pada `created_at` (`dari`/`sampai` inklusif; default bulan berjalan s/d hari ini), nama obat (teks sebagian), jenis mutasi (dropdown kesembilan jenis dengan label Indonesia yang sama seperti Kartu Stock), petugas (dropdown semua pengguna termasuk yang terhapus).
- Kolom: Tanggal, Obat, Batch (nomor bets + ED), Jenis, Keterangan, Petugas, Masuk, Keluar. Keterangan dihitung dari dokumen sumber dengan helper yang sama persis seperti kolom Keterangan Kartu Stock — perhitungan itu difaktorkan menjadi satu method publik di `KartuStokService` yang dipakai kedua halaman, agar tidak ada dua rumus yang bisa berbeda.
- Kartu/tautan "Penyesuaian stok via Stock Opname" menuju daftar opname yang sudah ada, hanya tampil bagi yang punya izin lihat opname. Tidak ada form penyesuaian manual pada tahap ini.
- Read-only: tidak ada aksi mutasi dari halaman ini.

## Bukan tujuan

- Penyesuaian stok manual per batch di luar opname (menunggu info alur dari client; bila datang, dirancang sebagai fitur tersendiri dengan izin dan aturan alasannya sendiri).
- Saldo berjalan global (hanya bermakna per obat, sudah ada di Kartu Stock), ekspor, dan audit log untuk GET.

## Test yang wajib ada

- Service: saringan tanggal inklusif dan default rentang tidak termasuk mutasi di luar periode; saringan nama obat, jenis, petugas; keterangan untuk penerimaan dan penjualan umum sama dengan Kartu Stock; urutan terbaru dulu dan paginasi SQL 25.
- UI: berizin lihat bisa membuka dan menyaring; tanpa izin 403; tautan opname hanya tampil bagi yang berizin lihat opname.
