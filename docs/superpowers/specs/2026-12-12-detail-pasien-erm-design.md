# Desain: Halaman Detail Pasien/Kunjungan ERM Sebelum Form SOAP

Tanggal: 12 Desember 2026
Status: Disetujui pengguna ("lanjut")

## Maksud

Saat tombol **Mulai** diklik di daftar antrean pemeriksaan, dokter tidak lagi langsung masuk ke form SOAP.
Dokter mendarat dulu di halaman detail berisi identitas pasien dan riwayat kunjungannya,
lalu masuk ke form SOAP dengan mengklik baris kunjungan. Form SOAP sendiri tidak diubah pada tahap ini.

## Tujuan

- Setelah Mulai, tampilkan halaman detail: card identitas pasien di atas, tabel riwayat kunjungan di bawahnya.
- Baris teratas tabel adalah kunjungan saat ini; baris di bawahnya kunjungan sebelumnya, terbaru dulu.
- Semua baris yang punya pemeriksaan dapat diklik dan membuka form SOAP kunjungan tersebut.

## Bukan tujuan

- Mendesain ulang form SOAP (pekerjaan lanjutan terpisah, setelah halaman detail selesai).
- Mengubah service, model, migration, menu, atau kode izin yang sudah ada.

## Pendekatan yang dipertimbangkan

- **A. Halaman detail berjangkar pemeriksaan** (`pemeriksaan/{id}`): Mulai sudah membuat pemeriksaan, jadi halaman dibuka dari record itu. Paling ringkas, tetapi halaman tidak bisa dibuka untuk kunjungan yang belum punya pemeriksaan.
- **B. Halaman detail berjangkar kunjungan** (`kunjungan/{id}/detail`): halaman dibuka dari kunjungan yang sedang diklik; dari sana pasien dan riwayatnya dibaca. Hasil di layar identik dengan A, dan kunjungan tanpa pemeriksaan tetap bisa menampilkan halaman.
- **Dipilih: B**, atas pilihan pengguna. Tampilan identik dengan A, jadi tidak ada manfaat A pada alur ini.

## Desain

### Alur

```
Daftar antrean ──Mulai──▶ Detail kunjungan (baru) ──klik baris──▶ Form SOAP kunjungan itu
Daftar antrean ──Lanjut─▶ Detail kunjungan (baru)
```

### Route dan controller

- Route baru mengikuti konvensi `routes/registrasi.php`: `GET kunjungan/{kunjungan}/detail`, nama `pemeriksaan.detail`, ditangani method baru `detail()` di `app/Http/Controllers/Master/PemeriksaanController.php` (namespace Master mengikuti controller ERM yang ada).
- Method `detail` ditambahkan ke middleware `izin:erm.pemeriksaan,lihat` yang sudah ada (bersama `index`, `edit`, `icd10`). Tidak ada kode menu baru.
- `mulai()` mengalihkan redirect dari `pemeriksaan.edit` ke `pemeriksaan.detail` milik kunjungan yang diklik. Tombol **Lanjut** di `resources/views/master/pemeriksaan/index.blade.php` menautkan ke route yang sama (bukan lagi langsung ke edit).

### View baru

`resources/views/master/pemeriksaan/detail.blade.php`, mengikuti pola Blade/AdminLTE yang ada (`master.pemeriksaan.index`/`edit`).

Card 1 — Identitas pasien, hanya lima item berikut:

- Nama pasien (`nama_lengkap`)
- Tanggal lahir (`tanggal_lahir`, format `d-m-Y` seperti di edit yang ada)
- Usia saat kunjungan: selisih tanggal lahir ke `tanggal_kunjungan` (tahun; bulan bila kurang dari satu tahun)
- No. rekam medis (`no_rekam_medis`)
- No. registrasi = `no_kunjungan` kunjungan saat ini

Card 2 — Tabel riwayat kunjungan, semua kunjungan pasien tersebut, terbaru dulu, dengan kunjungan saat ini selalu baris teratas (ditandai badge "Saat ini"). Kolom:

- Tanggal (`tanggal_kunjungan`)
- No. Registrasi (`no_kunjungan`)
- Diagnosa Utama: **hanya** diagnosis berjenis `primer` dari pemeriksaan kunjungan itu, tampil sebagai "KODE - Nama"; diagnosa sekunder tidak ditampilkan sama sekali. Bila tidak ada primer, tampil `-`.

### Klik baris

- Baris yang kunjungannya punya pemeriksaan menautkan ke `pemeriksaan.edit` pemeriksaan pertama kunjungan itu (konvensi `first()` yang sudah dipakai di daftar antrean dan TTV).
- Baris kunjungan tanpa pemeriksaan tampil sebagai teks biasa, tidak bisa diklik.
- Perilaku form SOAP kunjungan lama tidak berubah: read-only bila `dikunci`, bisa diubah bila `bolehDiubahOleh()` terpenuhi — semua logika itu sudah ada di halaman edit.

### Data yang dimuat controller

- `kunjungan.pasien` untuk card identitas.
- Riwayat: `$pasien->kunjungan()` dengan `pemeriksaan.diagnosis.icd10`, urut `tanggal_kunjungan` desc lalu `id` desc; kunjungan saat ini dipastikan baris pertama apa pun hasil urutan tanggal.

## Verifikasi yang direncanakan

Feature test Pest baru (mengikuti pola `tests/Feature/PemeriksaanServiceTest.php` dan `DetailPoliTest.php`):

- Mulai mengalihkan ke halaman detail, bukan ke form SOAP.
- Halaman detail menampilkan kelima identitas, dengan usia dihitung ke tanggal kunjungan.
- Tabel riwayat: kunjungan saat ini baris pertama, urutan menurun, hanya diagnosa primer yang tampil (sekunder tidak muncul), kosong tampil `-`.
- Baris dengan pemeriksaan menautkan ke form SOAP kunjungan itu; baris tanpa pemeriksaan tidak menautkan.
- Tanpa izin `erm.pemeriksaan,lihat` halaman menolak (403).

Jalankan test terkait dan `vendor/bin/pint` sebelum selesai.

## Batas yang diserahkan ke builder

- Nama route/method final mengikuti konvensi file setempat bila ternyata ada pola yang lebih pas.
- Format persis usia dalam tahun/bulan dan penanda visual baris "Saat ini", selama informasinya sama.
