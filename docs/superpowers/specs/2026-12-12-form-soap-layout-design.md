# Desain: Layout Form SOAP Satu Tabel

Tanggal: 12 Desember 2026
Status: Disetujui pengguna ("oke setuju"), dengan catatan styling tetap Bootstrap 5

## Maksud

Mendesain ulang halaman form SOAP (`pemeriksaan.edit`) menjadi layout satu tabel mengikuti
layout acuan (screenshot SIMRS Rumah Sakit Islam Jombang yang diberikan pengguna):
kop di atas, lalu tabel lima kolom — TGL/JAM, SUBYEKTIF DAN OBYEKTIF, ASESMEN, PLANNING,
dan kolom aksi (Simpan + Cara Pulang). Semua field, nama isian, modal, dan JS diagnosa
yang sudah ada **tidak berubah**; hanya susunan tampilannya yang dipindah.

## Keputusan pengguna

- Layout saja dulu: field dan fitur tetap yang sudah ada sekarang.
- Baris judul tengah pada acuan ("Shofa") diganti **nama poli** (`pemeriksaan.poli.nama`).
- **Dokumen Kontrol tidak dipakai** (tidak dibuat tombolnya).
- Klik kunjungan pada halaman detail ERM membuka form SOAP di **tab baru**.
- Saat simpan, **TTD dokter muncul dalam bentuk barcode** — opsi A yang disetujui:
  blok TTD di bawah tabel pada halaman form, terisi nama dokter + barcode SVG setelah
  Simpan Final. Barcode adalah penanda visual dokumen (dari nomor pemeriksaan),
  bukan tanda tangan elektronik kriptografis.
- Logo klinik belum ada dari client: kop hanya **diberikan tempatnya** (kotak placeholder).
- Styling tetap **Bootstrap 5** (kelas Bootstrap/AdminLTE yang ada; tanpa framework CSS lain).

## Bukan tujuan

- Upload berkas Penunjang lain, UI Tindakan (endpoint ada, UI belum pernah ada), Dokumen Kontrol.
- Picker tanggal/jam yang bisa diedit (tidak ada fieldnya; TGL/JAM tampil readonly).
- Halaman cetak SOAP baru, logo asli, alamat/telepon klinik (belum ada sumber datanya).
- Perubahan service, model, migration, route, atau logika validasi/izin.

## Pendekatan yang dipertimbangkan

- **Satu elemen `<table>`** dengan satu `<td>` per kolom, dibungkus satu `<form>` yang sama:
  paling dekat dengan acuan (border kolom), nama field dan JS tidak berubah sama sekali.
- Grid `row`/`col` Bootstrap yang menyerupai tabel: lebih banyak markup, border tepi
  tidak menyatu seperti acuan. **Ditolak.**
- **Dipilih: satu tabel HTML** dengan `table table-bordered`, lebar kolom via `<colgroup>`,
  dibungkus `table-responsive` untuk layar sempit.

## Struktur halaman

1. **Kop** (tabel/band di atas form):
   - Kiri: kotak placeholder logo (border, ukuran tetap) + nama klinik dari `config('app.name')`.
     Alamat/telepon tidak ditampilkan karena belum ada sumber datanya.
   - Kanan: identitas pasien — No. Rekam Medis, Nama, Tanggal Lahir / Umur
     (umur saat kunjungan, format sama dengan halaman detail: tahun, atau bulan bila < 1 tahun).
   - Baris tengah: nama poli, huruf besar, tebal.
2. **Baris tombol**: Riwayat Lab dan Riwayat Radiologi (modal yang sudah ada) di kiri;
   kanan dikosongkan (Dokumen Kontrol tidak dibuat).
3. **Tabel form** (satu `<form method="post" action="{{ route('pemeriksaan.update', $pemeriksaan) }}">`
   membungkus tabel; hidden `aksi` tetap):
   - **TGL/JAM**: teks readonly `waktu_mulai` kunjungan (fallback `created_at` pemeriksaan), format `d-m-Y H:i`.
   - **SUBYEKTIF DAN OBYEKTIF**: textarea `subjektif`; daftar TTV vertikal (label + `input-group`
     berlabel satuan per field, nama isian `ttv[...]` tidak berubah; TD = isian sistolik dan
     diastolik berdampingan dipisah `/` dengan satuan `mmHg`); Skala Nyeri tetap isian angka yang ada;
     textarea `riwayat_kesehatan`; textarea `objektif` berlabel Pemeriksaan Fisik.
   - **ASESMEN**: label Diagnosa Utama, lalu blok pencarian ICD-10 + daftar diagnosa yang sudah ada
     persis (id `icd10-search`/`icd10-hasil`/`diagnosis-list`, radio primer, JS tidak berubah).
   - **PLANNING**: textarea `rencana`; tombol `+ Laboratorium` (modal rujuk lab yang sudah ada),
     `+ Radiologi` (modal rujuk radiologi), `+ No. Resep Elektronik` (tautan `resep.create` yang sudah ada),
     semua tetap di dalam `@izin` yang sama seperti sekarang.
   - **Kolom aksi**: tombol Simpan Final (hijau) dan Simpan Draf, select `kode_cara_keluar`,
     isian `tarif_konsultasi` — semua nama field dan kunci submit tidak berubah.
     Bila tidak boleh diubah, kolom ini menampilkan peringatan yang sudah ada.
4. **Blok TTD di bawah tabel**: "Dokter Penanggung Jawab Pelayanan," lalu:
   - Bila pemeriksaan sudah pernah disimpan final (penanda: `kunjungan.kode_cara_keluar` terisi):
     barcode SVG hitam dari kode `PRM-{id pemeriksaan}` + nama dokter tercetak dalam kurung
     + keterangan "Tanda tangan & nama terang".
   - Bila belum: placeholder titik-titik `(.........)` + keterangan yang sama (seperti acuan).
5. Modal riwayat lab/radiologi, modal rujuk lab/radiologi, script diagnosa, dan blok error
   tetap di bawah tabel persis seperti sekarang. Sidebar Riwayat Kunjungan pada halaman
   edit **dihapus dari tampilan** (riwayat sudah ada di halaman detail, tab sebelumnya).

## Perubahan alur

- `resources/views/master/pemeriksaan/detail.blade.php`: tautan baris kunjungan ke
  `pemeriksaan.edit` ditambah `target="_blank" rel="noopener"`.
- `PemeriksaanController::update()`: bila `aksi=final`, redirect kembali ke
  `pemeriksaan.edit` dengan flash sukses (tab form tetap terbuka dan blok TTD terisi);
  bila draf, redirect ke `pemeriksaan.index` seperti sekarang.
- Halaman edit mulai merender flash `sukses` (blok alert standar seperti di index),
  yang sebelumnya hilang setelah redirect.

## Verifikasi yang direncanakan

- `tests/Feature/PemeriksaanUiTest.php`: assertion redirect test final diubah ke
  `pemeriksaan.edit`; sisanya tidak berubah.
- `tests/Feature/DetailPemeriksaanTest.php`: tautan baris kunjungan memiliki `target="_blank"`.
- Test baru/penyesuaian di `PemeriksaanUiTest.php`: halaman edit menampilkan nama poli,
  placeholder logo, header kolom SUBYEKTIF DAN OBYEKTIF/ASESMEN/PLANNING; sebelum final
  blok TTD masih placeholder titik; setelah simpan final blok TTD menampilkan nama dokter
  dan SVG barcode (`data-barcode`) pada kunjungan yang sama.
- Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish.

## Batas yang diserahkan ke builder

- Persentase lebar tiap kolom dan tinggi textarea.
- Algoritma persis pola batang barcode SVG (deterministik dari kode pemeriksaan), selama
  terbaca sebagai barcode dan menyertakan nomornya sebagai caption.
- Format umur mengikuti pola halaman detail yang sudah dibuat (tahun/bulan).
