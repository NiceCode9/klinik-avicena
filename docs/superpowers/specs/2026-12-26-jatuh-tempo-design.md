# Rancangan: Jatuh Tempo (Monitoring Tagihan Supplier)

Tanggal: 26 Desember 2026
Branch: `fitur/penerimaan-tagihan-supplier` (dikerjakan di branch yang sama)

## Maksud

Halaman ini dibuka tiap pagi dan menjelang hari bayar supplier untuk menjawab: faktur apa saja yang harus dibayar segera, berapa sisanya, dan mana yang sudah lewat tempo. Ini berbeda dari History Pembelian (penelusuran semua faktur): Jatuh Tempo fokus pada tenggat dan sisa yang belum beres, terurut dari yang paling mendesak.

## Keputusan

- Menu baru di grup Pembelian: kode `apotek.jatuh_tempo`, nama "Jatuh Tempo", rute `jatuh-tempo.index` (`apotek/jatuh-tempo`), izin `lihat` saja (apoteker diberi `L` di seeder).
- Isi daftar dibatasi pada faktur berstatus `aktif` yang punya `tanggal_jatuh_tempo`:
  - Tampilan default **Belum Lunas**: sisa > 0 (setelah pembayaran aktif dan kredit retur diterima) dan jatuh tempo ≤ hari ini + 7 hari — semua keterlambatan di masa lalu ikut masuk. Urut jatuh tempo naik, lalu id naik.
  - Saringan **Sudah Dilunasi**: status bayar `lunas` dan jatuh tempo antara hari ini − 30 hari s/d hari ini + 7 hari. Urut jatuh tempo turun (paling baru dulu).
  - Faktur tanpa tanggal jatuh tempo tidak masuk halaman ini sama sekali (tetap ada di History Pembelian).
- Ringkasan hanya pada tampilan Belum Lunas, dihitung dari himpunan yang sama dengan tabel: tiga kelompok saling eksklusif menurut tanggal — **Lewat Tempo** (< hari ini), **Hari Ini** (= hari ini), **7 Hari ke Depan** (besok s/d +7) — masing-masing jumlah faktur dan total sisa.
- Kolom: Jatuh Tempo, No. Faktur, Supplier, Sisa, Status Bayar (badge existing), **Pemberitahuan**, dan tautan Lihat ke rincian faktur. Teks pemberitahuan dihitung di server dari selisih hari kalender:
  - belum lunas & lewat: "Faktur ini sudah lewat jatuh tempo {n} hari" (badge merah)
  - belum lunas & hari ini: "Faktur ini jatuh tempo hari ini" (badge merah)
  - belum lunas & mendatang: "Faktur ini akan jatuh tempo dalam {n} hari" (badge merah)
  - sudah lunas: "Sudah Dilunasi" (badge hijau)
- Sisa, status, dan tanda lewat memakai helper model yang sama dengan kartu tagihan dan History Pembelian (`sisaBayar()`, `statusBayar()`, `jatuhTempoLewat()`); service menempelkannya sebagai atribut (`sisa_bayar`, `status_bayar`, `lewat_jatuh_tempo`, plus `pemberitahuan` dan `kelas_pemberitahuan`) agar view tidak menghitung ulang. Kandidat disaring di SQL oleh status aktif dan rentang jatuh tempo, lalu sisa/status dihitung per kandidat di PHP.
- Paginasi 20 per halaman seperti pola History Pembelian.

## Bukan tujuan

- Pengingat otomatis/dashboard dan pembayaran langsung dari daftar (pembayaran tetap dari rincian faktur).
- Faktur tanpa jatuh tempo, rekap ekspor, dan pengelompokan per supplier.

## Keputusan builder

- Jendela Sudah Dilunasi dibatasi 30 hari ke belakang agar daftar ritul pagi tidak membanjir riwayat lama.
- Lunas berarti `statusBayar() === 'lunas'` sesuai definisi existing (sisa ≤ 0 dan total > 0); faktur total Rp0 tidak masuk kedua tampilan.

## Test yang wajib ada

- Service: batas jendela inklusif (+7 hari masuk, +8 tidak; lewat kapan pun masuk), bucket ringkasan benar dan cocok dengan isi daftar, teks pemberitahuan untuk lewat/hari ini/mendatang/lunas, kredit retur membuat faktur keluar dari daftar belum lunas, faktur tanpa jatuh tempo dan faktur batal tidak pernah tampil.
- UI: pengguna berizin lihat bisa membuka, ringkasan tampil, saringan Sudah Dilunasi menampilkan tulisan “Sudah Dilunasi”; tanpa izin 403.
