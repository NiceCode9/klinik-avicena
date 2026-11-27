# Rencana Fase 2.3 — KunjunganService & StatusKunjunganService

Status: **disetujui 2026-10-23** (balasan `lanjut`).
Sumber: `docs/prompts.md` 2.3, `docs/business-rules.md` §1/§4/§11, `docs/decisions.md` D14/Q5/Q7/Q8.

## 1. Cakupan

Membuat:

- `App\Services\Registrasi\KunjunganService`
  - `buatKunjunganPoli()`
  - `simpanTtv()`
- `App\Services\Registrasi\StatusKunjunganService`
  - `pindahkan()`
  - `sinkron()`
- `App\Services\Registrasi\Exceptions\StatusTidakValidException`
- event domain `KunjunganDidaftarkan` dan `TtvDisimpan`
- migration kolom `alasan` pada `reg_kunjungan_riwayat_status`
- factory dan tes yang diperlukan

Tidak termasuk:

- controller, view, menu, middleware `izin` (tugas UI ada di 2.5)
- listener SATUSEHAT, job, atau panggilan API SATUSEHAT
- pengisian `waktu_mulai`/`waktu_selesai` (milik `PemeriksaanService` 3.1)
- pengecekan pembayaran dan penguncian data medis (fase kasir)

## 2. Keputusan yang sudah disetujui

1. `pindahkan()` menerima `User $oleh` eksplisit agar `dibuat_oleh` terisi dan bisa dites. Alasan pembatalan memakai parameter opsional `?string $alasan`.
2. `sinkron()` juga menerima `User $oleh`.
3. `simpanTtv()` menerima `Poli $poli` karena `reg_kunjungan` tidak menyimpan `poli_id`; poli baru tersimpan di `reg_antrean`.
4. `batal` mewajibkan alasan. Alasan disimpan di kolom baru `reg_kunjungan_riwayat_status.alasan` lewat migration baru.
5. `lab_permintaan` berstatus `batal` tetap harus `dikunci = true` agar kunjungan bisa masuk `kasir`, sesuai bunyi prompt.
6. Riwayat awal `terdaftar` dicatat saat kunjungan dibuat.
7. `pindahkan()` memvalidasi pasangan status + jenis kunjungan. Syarat data lain (TTV ada, antrean ada, lab/resep selesai, pembayaran lunas) menjadi tanggung jawab service pemanggil dan `sinkron()`.
8. `sinkron()` hanya bergerak maju; target yang berada di belakang status sekarang diabaikan.
9. Event memakai namespace datar `App\Events\*`, mengimplementasikan `ShouldDispatchAfterCommit`, tanpa listener.

## 3. File

### Produksi

| File | Perubahan |
|---|---|
| `app/Services/Registrasi/KunjunganService.php` | baru |
| `app/Services/Registrasi/StatusKunjunganService.php` | baru |
| `app/Services/Registrasi/Exceptions/StatusTidakValidException.php` | baru |
| `app/Events/KunjunganDidaftarkan.php` | baru |
| `app/Events/TtvDisimpan.php` | baru |
| `database/migrations/2026_10_23_193806_tambah_alasan_riwayat_status_kunjungan.php` | baru |
| `app/Models/Sys/Pengaturan.php` | tambah `no_kunjungan_terakhir` ke `TERSEMBUNYI` |
| `app/Models/Registrasi/Kunjungan.php` | tambah `HasFactory` |
| `app/Models/Master/Pasien.php` | tambah `HasFactory` |
| `app/Models/Master/Poli.php` | tambah `HasFactory` |
| `app/Models/Master/Dokter.php` | tambah `HasFactory` |
| `app/Models/Erm/Pemeriksaan.php` | tambah `HasFactory` |
| `app/Models/Erm/Resep.php` | tambah `HasFactory` |
| `app/Models/Lab/Permintaan.php` | tambah `HasFactory` |

### Factory

- `database/factories/Master/PasienFactory.php`
- `database/factories/Master/PoliFactory.php`
- `database/factories/Master/DokterFactory.php`
- `database/factories/Registrasi/KunjunganFactory.php`
- `database/factories/Erm/PemeriksaanFactory.php`
- `database/factories/Erm/ResepFactory.php`
- `database/factories/Lab/PermintaanFactory.php`

### Tes

- `tests/Feature/KunjunganServiceTest.php`
- `tests/Feature/StatusKunjunganServiceTest.php`
- `tests/Feature/StatusKunjunganSinkronTest.php`
- `tests/Feature/KunjunganServiceEventTest.php`

## 4. Interface publik

```php
KunjunganService::buatKunjunganPoli(Pasien $pasien, User $oleh): Kunjungan
KunjunganService::simpanTtv(Kunjungan $kunjungan, Poli $poli, array $data, User $oleh): Ttv

StatusKunjunganService::pindahkan(
    Kunjungan $kunjungan,
    string $status,
    User $oleh,
    ?string $alasan = null
): Kunjungan

StatusKunjunganService::sinkron(Kunjungan $kunjungan, User $oleh): Kunjungan
```

`KunjunganService` memakai constructor injection:

```php
public function __construct(
    private AntreanService $antrean,
    private StatusKunjunganService $status,
) {}
```

## 5. `buatKunjunganPoli()`

Dalam satu `DB::transaction()`:

1. Ambil waktu sekarang sekali:
   - `$sekarang = now()`
   - `$tanggal = $sekarang->format('Ymd')`
2. Buat `no_kunjungan` atomik:
   - `Pengaturan::insertOrIgnore()` untuk kunci `no_kunjungan_terakhir`, nilai awal `0`.
   - `lockForUpdate()` baris tersebut.
   - Nilai disimpan sebagai `YYYYMMDD:nomor`.
   - Jika tanggal sama, increment; jika berbeda, mulai dari 1.
   - Format: `sprintf('KJ-%s-%04d', $tanggal, $nomor)`.
3. Buat `Kunjungan`:
   - `no_kunjungan`
   - `pasien_id`
   - `tanggal_kunjungan = $sekarang->toDateString()`
   - `jenis_kunjungan = 'poli'`
   - `status = 'terdaftar'`
   - `waktu_datang = $sekarang`
   - `dibuat_oleh = $oleh->id`
4. Buat baris riwayat awal:
   - `status = 'terdaftar'`
   - `waktu = $sekarang`
   - `dibuat_oleh = $oleh->id`
5. Pancarkan `new KunjunganDidaftarkan($kunjungan)` di dalam transaksi.
6. Kembalikan `Kunjungan`.

`no_kunjungan_terakhir` ditambahkan ke `Pengaturan::TERSEMBUNYI` agar tidak bisa diubah dari halaman pengaturan.

## 6. `simpanTtv()`

Validasi di luar transaksi:

- `tekanan_darah_sistolik`: `required|integer|min:1`
- `tekanan_darah_diastolik`: `required|integer|min:1`
- `nadi`: `required|integer|min:1`
- `suhu`: `required|numeric`
- `berat_badan`: `required|numeric|min:0.01`
- `tinggi_badan`: `nullable|numeric`
- `saturasi_oksigen`: `nullable|integer`

Semua pesan validasi berbahasa Indonesia. Hanya field di atas yang boleh masuk ke `Ttv`.

Dalam satu `DB::transaction()`:

1. `lockForUpdate()` kunjungan.
2. Tolak jika `jenis_kunjungan !== 'poli'`.
3. Tolak jika `status !== 'terdaftar'`.
4. Tolak jika `$kunjungan->ttv()->exists()`.
5. Buat `Ttv` dengan `kunjungan_id`, `perawat_id = $oleh->id`, dan data tervalidasi.
6. `StatusKunjunganService::pindahkan($kunjungan, 'ttv', $oleh)`.
7. `AntreanService::ambilNomor($poli, $kunjungan)`.
8. `StatusKunjunganService::pindahkan($kunjungan, 'menunggu', $oleh)`.
9. Pancarkan `new TtvDisimpan($ttv)` di dalam transaksi.
10. Kembalikan `Ttv`.

Kegagalan di langkah mana pun membatalkan TTV, riwayat, status, dan antrean sekaligus.

## 7. Matriks transisi

```text
poli:
  terdaftar → ttv | batal
  ttv       → menunggu | batal
  menunggu  → diperiksa | batal
  diperiksa → lab | farmasi | kasir | batal
  lab       → farmasi | kasir | batal
  farmasi   → kasir | batal
  kasir     → selesai
  selesai   → terminal
  batal     → terminal

lab_mandiri:
  terdaftar → lab | batal
  lab       → kasir | batal
  kasir     → selesai
  selesai   → terminal
  batal     → terminal

apotek_umum:
  terdaftar → kasir | batal
  kasir     → selesai
  selesai   → terminal
  batal     → terminal
```

`pindahkan()`:

1. `DB::transaction()`.
2. `lockForUpdate()` kunjungan.
3. Cek pasangan `jenis_kunjungan + status asal + status tujuan`.
4. Jika tidak sah: `StatusTidakValidException` dengan pesan Indonesia; tidak ada perubahan.
5. Jika tujuan `batal`: `alasan` wajib, setelah `trim()` tidak kosong; jika kosong, `StatusTidakValidException`.
6. Update `status`.
7. Buat `KunjunganRiwayatStatus`:
   - `kunjungan_id`
   - `status`
   - `waktu = now()`
   - `dibuat_oleh = $oleh->id`
   - `alasan` (hanya diisi untuk `batal`)
8. Kembalikan kunjungan yang sudah di-refresh.

## 8. `sinkron()`

Dalam satu `DB::transaction()`:

1. `lockForUpdate()` kunjungan.
2. Tentukan target:
   - `poli` dengan status `diperiksa`, `lab`, atau `farmasi`:
     - ada `lab_permintaan.dikunci = false` → `lab`
     - tidak ada lab tertunda, ada `erm_resep` yang statusnya bukan `diserahkan`/`batal` → `farmasi`
     - selain itu → `kasir`
   - `lab_mandiri` dengan status `lab`:
     - ada lab belum terkunci → `lab`
     - semua terkunci → `kasir`
   - status/jenis lain → tidak ada target.
3. Jika tidak ada target, target sama dengan status sekarang, atau target tidak bisa dicapai dari status sekarang (mis. `farmasi → lab`), kembalikan kunjungan tanpa perubahan.
4. Jika target bisa dicapai, panggil `pindahkan()`.

Data kosong pada `poli` status `diperiksa` menghasilkan target `kasir`.

Query:

```php
$labBelumSelesai = $kunjungan->permintaan()
    ->where('dikunci', false)
    ->exists();

$resepBelumSelesai = Resep::whereHas('pemeriksaan', function ($query) use ($kunjungan) {
    $query->where('kunjungan_id', $kunjungan->id);
})->whereNotIn('status', ['diserahkan', 'batal'])->exists();
```

## 9. Event

### `KunjunganDidaftarkan`

- namespace `App\Events`
- properti publik `Kunjungan $kunjungan`
- `implements ShouldDispatchAfterCommit`
- memakai `Dispatchable`, `SerializesModels`
- tanpa listener

### `TtvDisimpan`

- namespace `App\Events`
- properti publik `Ttv $ttv`
- `implements ShouldDispatchAfterCommit`
- memakai `Dispatchable`, `SerializesModels`
- tanpa listener

Event dipancarkan di dalam transaksi bisnis; framework menundanya sampai commit.

## 10. Migration alasan

File baru:

`database/migrations/2026_10_23_193806_tambah_alasan_riwayat_status_kunjungan.php`

```php
Schema::table('reg_kunjungan_riwayat_status', function (Blueprint $table) {
    $table->text('alasan')->nullable()->after('status');
});
```

`down()` menghapus kolom.

## 11. Tes

### `KunjunganServiceTest`

- nomor kunjungan berurutan pada hari yang sama;
- nomor mulai dari 1 lagi pada hari berikutnya;
- `waktu_datang` terisi sesuai waktu pembuatan;
- riwayat awal `terdaftar` terisi;
- TTV lengkap:
  - `reg_ttv` dibuat;
  - status akhir `menunggu`;
  - antrean `INT-001` terbit;
  - riwayat berisi `ttv` dan `menunggu`;
  - `waktu_mulai`/`waktu_selesai` tetap null;
- setiap field TTV wajib yang kosong ditolak;
- TTV kedua ditolak;
- kunjungan non-poli ditolak;
- kunjungan yang statusnya bukan `terdaftar` ditolak.

### `StatusKunjunganServiceTest`

- seluruh matriks 3 jenis × 9 status × 9 target;
- transisi sah mengubah status dan menulis riwayat;
- transisi tidak sah melempar `StatusTidakValidException` dan tidak mengubah status/riwayat;
- `batal` tanpa alasan ditolak;
- `batal` dengan alasan menyimpan alasan;
- status tak dikenal ditolak.

### `StatusKunjunganSinkronTest`

- `poli` `diperiksa` tanpa lab/resep → `kasir`;
- lab belum terkunci → `lab`;
- semua lab terkunci → `kasir`;
- beberapa lab, satu belum terkunci → `lab`;
- resep `diterbitkan` → `farmasi`;
- resep `diserahkan` → `kasir`;
- resep `batal` → `kasir`;
- lab belum terkunci + resep `diserahkan` → tetap `lab`;
- lab terkunci + resep `diterbitkan` → `farmasi`;
- lab terkunci + resep `diserahkan` → `kasir`;
- `farmasi` + lab belum terkunci → tidak mundur;
- `menunggu` → tidak berubah;
- `kasir` → idempoten, tidak menambah riwayat;
- `lab_mandiri` `lab`: belum terkunci → `lab`, semua terkunci → `kasir`.

### `KunjunganServiceEventTest`

Memakai `Illuminate\Foundation\Testing\DatabaseMigrations` agar tidak dibungkus transaksi tes.

- `KunjunganDidaftarkan` terpancar setelah service commit;
- `KunjunganDidaftarkan` tidak terpancar jika transaksi luar di-rollback;
- `TtvDisimpan` terpancar setelah service commit;
- `TtvDisimpan` tidak terpancar jika transaksi luar di-rollback.

## 12. Urutan pengerjaan (TDD)

1. Tambah factory dan trait `HasFactory` pada model yang diperlukan. Ini test support, belum implementasi service.
2. Tulis tes `KunjunganServiceTest`, `StatusKunjunganServiceTest`, `StatusKunjunganSinkronTest`, dan `KunjunganServiceEventTest`.
3. Jalankan tes terarah; pastikan gagal karena service/exception/event belum ada.
4. Buat `StatusTidakValidException`, migration `alasan`, dan event.
5. Implementasi `StatusKunjunganService` sampai tes matriks/histori lulus.
6. Implementasi `KunjunganService` sampai tes TTV/antrean/nomor lulus.
7. Implementasi `sinkron()` sampai semua kombinasi lulus.
8. Perbaiki event afterCommit sampai tes event lulus.
9. Jalankan seluruh tes terarah.
10. Jalankan `php artisan test --compact` penuh.
11. Jalankan `vendor/bin/pint --dirty --format agent`.
12. Jalankan grep verifikasi:

```bash
grep -rn -- "->status =" app/
grep -rn "update(\['status'" app/
grep -rn "reg_kunjungan" app/
```

Hasil yang diharapkan: tidak ada update status `Kunjungan` di luar `StatusKunjunganService`; `KunjunganService` hanya membuat status awal saat `create()`.

## 13. Definition of Done

- [ ] migration `alasan` + model/relasi yang diperlukan
- [ ] `KunjunganService` dan `StatusKunjunganService` sesuai interface
- [ ] exception domain tersedia
- [ ] event `afterCommit` tanpa listener SATUSEHAT
- [ ] seluruh tes baru lulus
- [ ] `php artisan test --compact` penuh lulus
- [ ] `vendor/bin/pint --dirty --format agent` lulus
- [ ] grep tidak menemukan update status kunjungan di luar `StatusKunjunganService`
- [ ] laporan akhir berisi checklist kepatuhan, file berubah, asumsi, dan usulan update roadmap
