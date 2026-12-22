# Desain: Simpan Modal Lab/Radiologi/E-Resep Tanpa Reload (AJAX + Toast)

Tanggal: 22 Desember 2026
Status: Disetujui pengguna ("oke setuju") — cara A dengan toast Bootstrap

## Maksud

Di halaman form SOAP, menyimpan dari modal Laboratorium, modal Radiologi, dan modal
E-Resep tidak lagi me-reload halaman. Submit ketiga modal dicegat JavaScript dan
dikirim via `fetch`; hasilnya (berhasil/gagal) dikabarkan lewat toast Bootstrap 5.
Isian SOAP yang belum disimpan di halaman tidak ikut terkirim dan tidak hilang.

## Tujuan

- Submit tiga modal di halaman SOAP berjalan tanpa reload; halaman dan isian SOAP tetap utuh.
- Sukses: toast hijau, modal tertutup, form modal di-reset untuk pemakaian berikutnya.
- Gagal (validasi, izin, penyimpanan): toast merah berisi pesan server; modal tetap terbuka
  dan isian modal tidak hilang.
- Perilaku halaman penuh di luar SOAP tidak berubah: `rujukan-lab.store` tanpa AJAX tetap
  redirect lama, `resep.store` dari halaman `resep.create` tetap redirect ke `resep.show`.

## Bukan tujuan

- Mengubah halaman non-SOAP mana pun (index rujukan lab, halaman buat e-resep penuh).
- SweetAlert atau library notifikasi baru; validasi dilewati di sisi klien sebagai
  pengganti validasi server.
- Mengotomatisasi tombol Simpan Final SOAP itu sendiri (tetap submit form biasa).

## Pendekatan yang dipertimbangkan

- **A. Interceptor JS khusus halaman SOAP + cabang JSON di controller** (dipilih):
  satu skrip kecil di `edit.blade.php` mencegat submit `modal-rujukan-lab`,
  `modal-rujukan-radiologi`, dan `modal-resep`; controller membalas JSON hanya untuk
  request AJAX (`wantsJson()`), redirect lama untuk request biasa.
- **B. Ubah service/route menjadi API penuh**: lebih besar, menyentuh halaman non-SOAP. Ditolak.
- **Semua validasi dan izin tetap di server** seperti sekarang: FormRequest
  (`SimpanRujukanLabRequest`, `SimpanResepRequest`) dan cek `bolehDiubahOleh()` tidak berubah;
  request AJAX yang gagal validasi membalas **422 JSON** dari handler bawaan Laravel
  (`expectsJson()`), bukan redirect.

## Desain

### Alur

```
Dokter klik Simpan di modal ──▶ JS cegat submit, fetch + Accept: application/json
                                      │
                     sukses (201)     │     gagal (422/403/500)
                        │              │         │
              toast hijau, modal       │   toast merah berisi pesan server,
              ditutup, form di-reset   │   modal tetap terbuka, isian utuh
```

### Kontrak JSON

- `RujukanLabController@store` (request AJAX): `201 {"pesan": "Rujukan lab dibuat.", "id": <id rujukan>}`.
  Pesan untuk modal radiologi memakai teks yang sama (endpoint lab yang sama), cukup.
- `ResepController@store` (request AJAX): `201 {"pesan": "Resep dibuat.", "id": <id resep>}`.
- Gagal validasi request AJAX: balasan standar Laravel `422 {"message": ..., "errors": {...}}`;
  JS menampilkan `message` bila ada, selain itu gabungan pesan `errors` pertama per field,
  dan sebagai jalan terakhir teks generik "Penyimpanan gagal. Periksa kembali isian Anda."
- `403` (tidak boleh diubah) dan `500` diperlakukan sama: pesan dari `message` JSON bila ada,
  selain itu teks generik.

### JS interceptor (halaman SOAP)

- Satu blok `<script>` di bawah blok modal pada `edit.blade.php`, memakai `fetch` bawaan
  (pola yang sudah dipakai modal e-resep untuk cari obat), header
  `Accept: application/json` dan `X-Requested-With: XMLHttpRequest`, body `FormData` dari form modal
  (CSRF token ikut sebagai field `_token` yang sudah ada).
- Selama pengiriman: tombol simpan modal dinonaktifkan untuk mencegah simpan ganda;
  selesai (sukses/gagal) tombol diaktifkan lagi.
- Sukses: tampilkan toast, tutup modal lewat `bootstrap.Modal.getInstance(...).hide()`,
  lalu `form.reset()`.
- Gagal: tampilkan toast error; modal tidak ditutup; isian tidak di-reset.
- Toast: satu elemen kontainer `position-fixed bottom-0 end-0 p-3` dengan gaya
  `toast align-items-center text-bg-success`/`text-bg-danger` sesuai hasil, dibuat
  sekali di markup halaman, diisi teks pesan oleh JS, dan ditampilkan lewat
  `bootstrap.Toast`.

### Controller

- `RujukanLabController@store`: setelah `$layanan->buat(...)`, bila `$request->wantsJson()`
  kembalikan JSON di atas; cabang redirect existing tidak berubah.
- `ResepController@store`: perubahan yang sama setelah `buatDenganItem(...)`.

## Verifikasi yang direncanakan

Feature test Pest (meniru pola `tests/Feature/RujukanLabUiTest.php` dan
`tests/Feature/ResepUiTest.php`; permintaan AJAX memakai `postJson`):

- `postJson` rujukan lab valid → `201` dan JSON berisi `pesan`; perilaku non-AJAX tetap
  redirect (test lama di `RujukanLabUiTest` mengunci ini, tidak diubah).
- `postJson` rujukan lab tanpa item → `422`.
- `postJson` e-resep valid → `201`; tanpa item → `422`; `resep.create` biasa tetap redirect
  (assertion lama di `ResepUiTest` tidak diubah).
- Halaman SOAP (`pemeriksaan.edit`) memuat skrip interceptor dan kontainer toast
  (marker string), dan lulus seluruh `PemeriksaanUiTest` yang sudah ada.

Jalankan test terkait, `vendor/bin/pint`, lalu full suite sebelum finish.

## Batas yang diserahkan ke builder

- Wording toast generik untuk kegagalan tak terduga, selama dalam Bahasa Indonesia.
- Cara menyusun teks gabungan dari `errors` JSON (pertama per field cukup).
- Penempatan persis kontainer toast (kanan bawah adalah usulan).
