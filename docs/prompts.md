# Kumpulan Prompt per Fase — SIM Klinik Avicena

Simpan sebagai `docs/prompts.md`. Fase 0 dan 1 sudah selesai, jadi dokumen ini mulai dari Fase 2.

## Cara memakai
1. **Awal setiap sesi AI baru**: tempel blok **PEMBUKA** (di bawah) sekali. Ia berisi protokol kerja dan penutup yang berlaku untuk semua tugas dalam sesi itu.
2. Tempel **satu prompt tugas** per giliran, berurutan (2.1 → 2.2 → …). Jangan menggabungkan tugas.
3. Setelah semua tugas satu fase selesai, jalankan **P-AUDIT** untuk fase itu.
4. Jika AI melenceng, pakai **P-KOREKSI**. Jika sesi baru/konteks hilang, pakai **P-LANJUT**.
5. Setiap prompt tugas menyebut dokumen dan bagian yang relevan. Jangan dihapus: itulah yang menjaga AI tetap pada aturan.
6. Seluruh prompt Fase 7 ada di `docs/prompts-fase7.md`; tambahan Fase 2–5 sudah disisipkan ke prompt di bawah.

Catatan: keputusan event ada di `docs/decisions.md` D14; seluruh Fase 7 ada di `docs/prompts-fase7.md`.

---

## PEMBUKA (tempel di awal setiap sesi)

```
Kamu mengembangkan SIM Klinik Avicena (Laravel 13, MySQL 8, AdminLTE 4 via Vite).

SEBELUM melakukan apa pun, baca SELURUH file ini dan jadikan hukum proyek:
AGENTS.md, docs/architecture.md, docs/database.md, docs/business-rules.md,
docs/permissions.md, docs/conventions.md, docs/satusehat.md, docs/satusehat-fondasi.md, docs/satusehat-kebutuhan-data.md,
docs/decisions.md, docs/roadmap.md.
Saat mengubah data/skema, baca juga docs/pembaruan-dokumen.md (paket awal; lihat banner status).
Jika ada konflik antara instruksiku di chat dan dokumen-dokumen itu, BERHENTI dan tanyakan,
jangan memilih sendiri.

PROTOKOL KERJA (berlaku untuk setiap tugas dalam sesi ini):
1. RENCANA DULU. Sebelum menulis kode, tulis: file yang akan dibuat/diubah, langkah, asumsi,
   dan pertanyaan. Tunggu persetujuanku. Jangan menulis kode sebelum aku menjawab "lanjut".
2. TES DULU untuk logika kritis (antrean, stok, tagihan, kunci data, status, izin):
   tulis tes yang gagal, lalu implementasi sampai lulus.
3. SATU TUGAS = satu cakupan. Jangan mengerjakan hal di luar tugas ("sekalian" dilarang),
   jangan refactor file lain, jangan menambah fitur yang tidak diminta.
4. Jangan menambah package/dependency, jangan mengubah migration yang sudah ada
   (buat migration baru jika skema harus berubah, dan minta persetujuan dulu).
5. Aturan bisnis yang tidak jelas: lihat "Pertanyaan terbuka" di docs/decisions.md.
   Pakai default yang tertulis di sana, tandai di kode dengan komentar TODO(Qn), dan laporkan di akhir.
   Jika aturan tidak ada di dokumen mana pun, TANYA, jangan menebak.
6. Seluruh penamaan Indonesia + prefix modul; created_at/updated_at/deleted_at tetap Inggris.
   Pesan UI dan validasi berbahasa Indonesia.

PENUTUP (wajib di akhir setiap tugas, setelah kode selesai):
a. Jalankan: php artisan test dan vendor/bin/pint; tampilkan ringkas hasilnya.
b. Tampilkan CHECKLIST KEPATUHAN: untuk tiap aturan "ATURAN WAJIB" di AGENTS.md tulis
   ✓ (patuh) / ✗ (melanggar, jelaskan) / – (tidak relevan), dan centang Definition of Done.
c. Daftar: file yang dibuat/diubah, asumsi yang diambil, TODO(Qn) yang tersisa, dan
   hal yang perlu kuperiksa manual di browser.
d. Usulkan perubahan docs/roadmap.md (centang) dan docs/decisions.md bila ada keputusan baru.
Jangan menyatakan "selesai" jika ada tes gagal atau satu pun ✗.

Konfirmasi bahwa kamu sudah membaca semua dokumen dengan meringkas (maks. 10 baris)
aturan paling penting yang berlaku, lalu tunggu tugas pertamaku.
```

---

## Prompt pendukung

### P-AUDIT (setelah setiap fase selesai; ganti `<FASE N>`)
```
Protokol sesi (PEMBUKA) berlaku. Tugas: AUDIT KEPATUHAN untuk <FASE N>. JANGAN mengubah file apa pun.
1. Periksa seluruh kode fase ini terhadap AGENTS.md (seluruh aturan wajib + daftar JANGAN),
   docs/business-rules.md (bagian terkait), docs/permissions.md, docs/conventions.md,
   docs/satusehat.md dan docs/satusehat-kebutuhan-data.md (untuk data/event yang menyentuh SATUSEHAT).
2. Cari pelanggaran spesifik: logika bisnis di controller/Blade/model; update stok/status langsung
   tanpa Service; route/controller tanpa middleware izin; menu tidak terdaftar di config/menu.php;
   float untuk uang; N+1 query; NIK/hasil lab/SOAP di log; data terkunci bisa diubah;
   transaksi DB yang hilang; package baru; migration lama diubah; penamaan tidak Indonesia.
3. Jalankan php artisan test dan vendor/bin/pint; laporkan cakupan tes untuk invarian di
   business-rules §10 yang relevan.
4. Keluaran: tabel temuan (file:baris, aturan yang dilanggar, tingkat: kritis/sedang/ringan,
   saran perbaikan), lalu daftar perbaikan berurutan. Tandai mana yang kritis.
5. Usulkan pembaruan docs/roadmap.md untuk fase ini.
```

### P-KOREKSI (saat AI menyimpang)
```
STOP. Kamu melanggar aturan proyek: <sebutkan, mis. "memotong stok langsung di controller" / "menambah package X" / "mengubah migration lama">.
Rujukan: AGENTS.md aturan #<n> / docs/<file> bagian <x>.
Jangan melanjutkan tugas. Lakukan: (1) jelaskan kenapa itu melanggar, (2) tunjukkan semua tempat
lain yang punya pelanggaran serupa, (3) usulkan perbaikan minimal yang sesuai dokumen,
(4) tunggu persetujuanku sebelum mengubah apa pun.
```

### P-LANJUT (sesi baru / konteks hilang)
```
Protokol sesi (PEMBUKA) berlaku. Kita sedang di <FASE N>, tugas terakhir selesai: <ID prompt, mis. 2.3>.
Baca docs/roadmap.md dan git log -n 20 untuk memahami kondisi sekarang. Jangan menulis kode.
Ringkas: apa yang sudah ada, apa yang belum, dan konfirmasi tugas berikutnya = <ID prompt>.
Periksa bahwa tes yang ada lulus (php artisan test) sebelum kita lanjut.
```

### P-DOKUMEN (setelah keputusan/aturan berubah)
```
Protokol sesi (PEMBUKA) berlaku. Perbarui dokumentasi agar sesuai kode terbaru. Jangan ubah kode.
Periksa: docs/roadmap.md (status), docs/decisions.md (keputusan baru, pertanyaan yang terjawab),
docs/PRD.md (cakupan/fitur), docs/business-rules.md, docs/architecture.md (alur/komponen),
docs/database.md (jika ada migration baru), docs/permissions.md (menu/hak baru),
docs/satusehat.md dan docs/satusehat-kebutuhan-data.md (jika perubahan menyentuh event/skema SATUSEHAT).
Tampilkan diff dokumen, tunggu persetujuanku, baru terapkan.
```

### P-BUG (perbaikan bug)
```
Protokol sesi (PEMBUKA) berlaku. Bug: <deskripsi + langkah reproduksi + pesan error>.
1) Tulis tes yang mereproduksi bug dan gagal. 2) Cari akar masalah (jelaskan, jangan menebak).
3) Perbaiki seminimal mungkin di lapisan yang benar (Service, bukan controller). 4) Tes lulus.
Jangan mengubah perilaku lain. Jika perbaikan menyentuh aturan di docs/, laporkan.
```

---

# FASE 2 - Pendaftaran & Antrean
> ✅ **Sudah dikerjakan dengan alur lama. Jangan diulang.** Revisi alur baru ada di **4B.3** (TTV frekuensi napas/gula darah/skala nyeri, pilih dokter saat daftar, ERM otomatis).
Dokumen utama: `business-rules.md` §1–§4, `conventions.md` (pola AntreanService), `permissions.md`.

### 2.1 PendaftaranService (pasien)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: buat App\Services\Registrasi\PendaftaranService dan NikHasher.
Dokumen: business-rules §2, database.md (mtr_pasien), decisions D4 & Q8.
Cakupan:
- NikHasher::hash(string $nik): HMAC-SHA256 memakai config('app.nik_hmac_key') dari env NIK_HMAC_KEY
  (tambahkan ke config + .env.example; gagal keras jika kunci kosong).
- cariByNik(string $nik): ?Pasien lewat nik_hash (NIK harus 16 digit angka).
- daftarkanPasienBaru(array $data, Pengguna $oleh): Pasien — nik terenkripsi (cast), nik_hash terisi,
  no_rekam_medis dibuat atomik sesuai default Q8 (RM-000001 berurut). Usulkan mekanisme penomoran atomik
  (mis. baris sys_pengaturan + lockForUpdate, atau tabel penghitung via migration BARU) dan MINTA
  PERSETUJUAN sebelum membuat tabel baru.
- Exception domain: NikSudahTerdaftarException, NikTidakValidException.
- Catat ke sys_log_aktivitas.
Tes: NIK valid/tidak valid, NIK ganda ditolak, hash konsisten, nomor RM berurut dan unik,
nik tersimpan terenkripsi (nilai mentah di DB != NIK asli).
Selesai bila: tes lulus; tidak ada query berdasarkan kolom nik (hanya nik_hash).
```

### 2.2 AntreanService
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: buat App\Services\Registrasi\AntreanService dengan ambilNomor(Poli, Kunjungan): Antrean,
plus panggil(), layani(), selesai(), batal() untuk perubahan status antrean.
Dokumen: business-rules §3 dan invarian §10 no.1; conventions.md (contoh ambilNomor); decisions D6.
Aturan: transaksi + lock pada reg_penghitung_antrean; format KODE-001 (INT/GIG/SRF/LAB), reset per tanggal;
status antrean menunggu→dipanggil→dilayani→selesai|batal dengan validasi transisi (exception jika tidak sah).
Tes WAJIB: nomor berurutan; hari berikutnya mulai dari 1; poli berbeda punya urutan terpisah;
unique index (poli_id, tanggal, nomor_urut) mencegah duplikat; uji konkurensi (dua koneksi/proses
paralel bila memungkinkan, jelaskan metode tesmu); transisi status tidak sah ditolak.
Selesai bila: tes lulus dan tidak ada kode lain yang membuat Antrean tanpa lewat service ini.
```

### 2.3 KunjunganService & StatusKunjunganService
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: buat KunjunganService (buatKunjunganPoli, simpanTtv) dan StatusKunjunganService
(pindahkan(Kunjungan, status, User $oleh, ?string $alasan) berbasis tabel transisi, dan
sinkron(Kunjungan, User $oleh) untuk memilih farmasi/lab/selesai).
Dokumen: business-rules §1 (ikuti tabel transisi APA ADANYA), §4, §11, decisions D14, D38, D42, Q7, Q8.
Aturan:
- no_kunjungan format default Q8 (KJ-YYYYMMDD-0001), atomik.
- simpanTtv: validasi sistolik/diastolik/nadi/frekuensi napas/suhu/berat badan/tinggi/saturasi/gula darah/skala nyeri,
  satu TTV per kunjungan, status terdaftar→ttv; lalu AntreanService::ambilNomor dan status ttv→menunggu.
- Semua perpindahan status HANYA lewat StatusKunjunganService (tolak transisi tidak sah dengan
  StatusTidakValidException). Tidak boleh ada update status langsung di tempat lain.
- Setiap perpindahan status mencatat baris reg_kunjungan_riwayat_status (status, waktu, dibuat_oleh)
  dalam transaksi yang sama. waktu_datang diisi saat kunjungan dibuat; waktu_mulai/selesai diisi oleh
  PemeriksaanService (3.1) saat pemeriksaan dimulai/difinalkan.
- Pancarkan KunjunganDidaftarkan saat kunjungan dibuat dan TtvDisimpan saat TTV disimpan (afterCommit).
  JANGAN membuat listener SATUSEHAT atau memanggil API di fase ini.
- sinkron(): lab pending → `lab`; selain itu tagihan farmasi belum lunas → `farmasi`; selain itu `selesai`.
  Status `kasir` tidak ada (D42). Buat tes kombinasi memakai factory.
Tes: seluruh matriks transisi sah/tidak sah; TTV wajib; sinkron() berbagai kombinasi.
Tes tambahan: riwayat status terisi untuk tiap transisi; event hanya terpancar setelah commit;
waktu_datang terisi benar (waktu_mulai/selesai diuji di 3.1).
Selesai bila: tes lulus; grep tidak menemukan "->status =" / update status kunjungan di luar service ini.
```

### 2.4 UI Data Pasien
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: halaman Data Pasien (menu pendaftaran.pasien, route pasien.*), memakai PendaftaranService.
Dokumen: permissions.md (pola controller + hak awal), business-rules §2, conventions.md.
Cakupan: index dengan pencarian (nama, no RM, NIK→lewat nik_hash) + pagination server-side;
create/store; edit/update; show (identitas; NIK ditampilkan sebagian, mis. 3 digit awal + 3 akhir,
penuh hanya untuk peran yang berhak); FormRequest dengan pesan Indonesia.
Policy: PasienPolicy — petugas_lab boleh create tetapi TIDAK boleh update (sesuai permissions.md).
Middleware izin pada semua action; tombol dibungkus @izin. Ikuti gaya halaman CRUD master yang sudah ada.
Tes: 200/403 per peran (resepsionis, perawat, petugas_lab, dokter), pencarian NIK tidak memakai kolom nik,
petugas_lab ditolak saat update.
Selesai bila: DoD di AGENTS.md terpenuhi.
```

### 2.5 UI Pendaftaran Kunjungan, TTV, Cetak Antrean
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: alur UI pendaftaran kunjungan poli: menu pendaftaran.kunjungan dan pendaftaran.ttv.
Dokumen: business-rules §1, §3, §4; permissions.md; conventions.md.
Alur: cari pasien lewat NIK (tidak ketemu → arahkan ke form pasien baru) → pilih poli (INT/GIG/SRF) →
buat kunjungan → halaman input TTV oleh perawat → setelah TTV tersimpan nomor antrean terbit →
halaman cetak nomor antrean (CSS print lebar 80mm: nama klinik, nomor besar, poli, tanggal-jam).
Logika hanya lewat service Fase 2.1–2.3. Daftar kunjungan hari ini dengan filter poli/status.
Hak: sesuai HakAksesAwalSeeder (resepsionis, perawat).
Tes: alur lengkap sampai nomor antrean; TTV tidak lengkap ditolak; resepsionis tanpa hak TTV mendapat 403.
Selesai bila: dari pasien baru sampai cetak nomor antrean berjalan di browser; nomor sesuai format PRD.
```

### 2.6 Daftar & Panggil Antrean
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: halaman antrean hari ini per poli (route kunjungan/antrean sesuai konvensi; pakai menu yang sudah ada
atau usulkan menu baru di config/menu.php dan minta persetujuan).
Dokumen: business-rules §3, architecture.md §10 (polling, bukan websocket).
Cakupan: tabel antrean per poli berurut nomor; tombol panggil/layani/selesai/batal lewat AntreanService;
endpoint JSON ringan untuk polling tiap 5–10 detik (tanpa data pribadi berlebihan: nomor, status, nama
inisial); badge jumlah menunggu.
Catatan: perpindahan kunjungan menunggu→diperiksa terjadi di Fase 3 saat dokter memulai pemeriksaan;
jangan dikerjakan di sini.
Tes: izin, transisi status antrean, endpoint JSON hanya memuat field yang disetujui.
```

### 2.7 (Opsional) Layar TV Antrean
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: layar publik read-only menampilkan nomor yang sedang dipanggil per poli (INT/GIG/SRF/LAB).
Aturan: halaman tanpa login hanya boleh menampilkan NOMOR ANTREAN dan poli — tidak ada nama/NIK.
Lindungi dengan token layar di config (bukan data pasien); polling endpoint JSON. Tes: tidak ada field pribadi.
Ini opsional; jika menurutmu melanggar AGENTS.md aturan #6/#11, jelaskan dan tanya dulu.
```

### 2.8 P-AUDIT Fase 2 (pakai P-AUDIT dengan `<FASE N>` = Fase 2)

---

# FASE 3 — Rekam Medis & e-Resep
> ✅ **Sudah dikerjakan dengan alur lama. Jangan diulang.** Revisi alur baru ada di **4B.2** (tagihan & penguncian), **4B.3** (form ERM tunggal, tarif konsultasi, cara pulang), dan **4B.4** (e-resep tanpa harga).
Dokumen utama: `business-rules.md` §5–§7, `permissions.md` (Policy), `database.md` (tabel erm_*).

### 3.1 PemeriksaanService (SOAP + diagnosis)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Erm\PemeriksaanService: mulai(Antrean|Kunjungan, Dokter), simpanDraf(), simpanFinal().
Dokumen: business-rules §1 & §5, decisions D14 (event PemeriksaanDimulai & PemeriksaanSelesai) & D13.
Aturan:
- mulai(): status kunjungan menunggu→diperiksa (via StatusKunjunganService), antrean dilayani (AntreanService).
  Pancarkan PemeriksaanDimulai (afterCommit) dan isi waktu_mulai. PemeriksaanDimulai dipicu otomatis saat
  dokter pertama kali membuka form pemeriksaan (Q23).
- simpanDraf/Final: SOAP + diagnosis ICD-10 (final wajib minimal 1 diagnosis primer); transaksi DB.
- simpanFinal(): wajib mengisi cara pulang (`kode_cara_keluar`/`nama_cara_keluar` di `reg_kunjungan`:
  pulang/dirujuk/kontrol_lagi), isi `tarif_konsultasi`
  (default mtr_dokter.tarif_konsultasi, boleh diubah), isi waktu_selesai, buat/segarkan tagihan farmasi
  (TagihanService::susunFarmasi) lalu pancarkan PemeriksaanSelesai (afterCommit). Tanpa listener SATUSEHAT
  di fase ini; JANGAN memanggil API atau membuat job SATUSEHAT sekarang.
- Setelah final: status dihitung `sinkron()` → `lab` bila ada rujukan, selain itu `farmasi`
  (bukan `kasir`, D42).
- Pemeriksaan terkunci (dikunci=1) tidak bisa diubah: DataTerkunciException.
- Catat sys_log_aktivitas.
Tes: mulai→draf→final; final tanpa diagnosis primer ditolak; final tanpa cara pulang ditolak; event
PemeriksaanDimulai/PemeriksaanSelesai terpancar setelah commit dan tidak terpancar jika transaksi gagal;
waktu_mulai/waktu_selesai terisi; terkunci menolak ubah; transisi status benar.
```

### 3.2 UI Pemeriksaan (SOAP + ICD-10)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: halaman pemeriksaan dokter (menu erm.pemeriksaan): daftar antrean poli dokter, mulai pemeriksaan,
form SOAP, autocomplete ICD-10 (endpoint JSON berizin erm.pemeriksaan; query terindeks, maksimal 20 hasil).
Dokumen: business-rules §5, permissions.md (PemeriksaanPolicy), conventions.md.
Tampilkan ringkasan TTV pasien dan alergi/riwayat singkat yang tersedia di data (jangan membuat kolom baru).
PemeriksaanPolicy: ubah hanya oleh dokter pembuat saat dikunci=0; dokter lain hanya melihat.
Tes: 403 untuk non-dokter, dokter lain tidak bisa mengubah, autocomplete ICD-10 membatasi hasil.
```

### 3.3 Form ERM Penyakit Dalam (satu form)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: form ERM tunggal untuk poli penyakit dalam (D41), dibuat otomatis saat pendaftaran.
Dokumen: PRD §3.2, business-rules §5, database.md (erm_pemeriksaan kolom baru).
Aturan:
- Header: identitas pasien, No. RM, tanggal lahir/umur, judul unit = nama poli; tombol Riwayat Lab
  dan Riwayat Radiologi (lintas kunjungan, read-only).
- Isi: subjektif (textarea Subjektif dan Objektif), TTV terisi perawat + boleh diubah dokter,
  riwayat_kesehatan, objektif (Pemeriksaan Fisik), diagnosis ICD-10 select2 (satu primer,
  sekunder tak terbatas), planning lab/radiologi/e-resep/catatan, cara pulang
  (`reg_kunjungan.kode_cara_keluar`: pulang/dirujuk/kontrol_lagi).
- Tarif periksa: default mtr_dokter.tarif_konsultasi, boleh diubah dokter, snapshot ke
  erm_pemeriksaan.tarif_konsultasi.
- Simpan lewat PemeriksaanService; terkunci setelah tagihan farmasi lunas.
- Form khusus penyakit dalam/saraf, odontogram, dan tindakan TIDAK dipakai (jangan hapus tabelnya).
Tes: validasi ICD-10, satu primer, sekunder banyak, cara pulang wajib, TTV dokter tersimpan,
terkunci menolak, tarif snapshot tidak berubah saat master diubah.
```

### 3.4 Odontogram Digital (Poli Gigi) — tidak dipakai
```
Sesuai D41, odontogram dan poli gigi di luar cakupan saat ini. Jangan dikerjakan.
Tabel erm_odontogram dibiarkan tidak dipakai.
```

### 3.5 Tindakan Medis — tidak dipakai
```
Sesuai D36/D41, tindakan medis tidak dipakai. Jangan mengerjakan form tindakan.
Tabel erm_tindakan dibiarkan tidak dipakai.
```

### 3.6 e-Resep (reguler + racikan, dosis terstruktur)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Erm\ResepService + UI e-Resep (menu erm.resep) dengan DOSIS TERSTRUKTUR.
Dokumen: business-rules §6 & §8.5, database.md (erm_resep_item kolom baru), decisions D14, D33, Q2, Q3.
Aturan:
- buat resep dari pemeriksaan: no_resep sesuai Q8, status diterbitkan.
- tiap item resep memuat: obat (reguler) atau bahan (racikan), jumlah (> 0), dosis + satuan_dosis,
  frekuensi + periode + satuan_periode (jam/hari/minggu), rute (kode_rute/nama_rute dari daftar
  terminologi yang disetujui), lama_hari, aturan_tambahan, dan aturan_pakai (teks tampilan yang
  dibangkitkan otomatis dari kolom terstruktur, boleh disunting). Harga TIDAK diisi saat meresepkan;
  harga_satuan/biaya_jasa_racik baru diisi apoteker saat penyerahan (D36).
- item reguler: obat_id wajib. Racikan: minimal 1 bahan; salin dari template mtr_racikan
  (salin, bukan referensi hidup); dosis berlaku untuk racikan sebagai satu kesatuan.
- Sediakan "Copy Riwayat e-Resep": salin item dari resep kunjungan sebelumnya ke resep baru
  (obat, jumlah, dosis, aturan pakai); apoteker tetap memvalidasi. Paket obat ditunda.
- KFA tidak lagi menjadi prasyarat SATUSEHAT (D33); jangan memblokir atau memberi peringatan KFA.
- tampilkan stok tersedia sebagai informasi (hanya baca; BELUM memotong stok).
- Harga dan subtotal tidak ditampilkan di form dokter.
- resep tidak bisa diubah setelah divalidasi apoteker.
- Pancarkan ResepDiterbitkan (afterCommit). JANGAN memotong stok.
Langkah 1 (tanpa kode): usulkan daftar nilai rute dan cara pengisian terstruktur di form
(mis. dropdown rute); tunggu persetujuanku. Daftar kode rute resmi diverifikasi di Fase 7.0.
Tes: validasi struktur dosis, pembangkitan aturan_pakai, harga tidak diisi saat resep,
copy riwayat menyalin item dengan benar, resep terkunci setelah validasi,
perubahan template tidak mengubah resep lama.
```

### 3.7 Rujukan Lab
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Erm\RujukanLabService::buat(Pemeriksaan, array pemeriksaanLabIds, ?string catatan).
Dokumen: business-rules §7 (rujukan), §1, decisions D8, D14.
Aturan (satu transaksi): buat erm_rujukan_lab + detail; otomatis buat lab_permintaan (sumber=rujukan,
rujukan_lab_id, dokter_id NULL) + lab_permintaan_detail (tarif DISNAPSHOT, SATU BARIS per kode pemeriksaan);
buat antrean LAB-xxx lewat AntreanService pada kunjungan yang sama; status kunjungan diperiksa→lab lewat
StatusKunjunganService. Setelah commit, pancarkan LabDiminta (afterCommit).
UI: pilih pemeriksaan lab di halaman pemeriksaan (menu erm.rujukan_lab).
Tes: semua efek di atas, atomik (gagal sebagian → tidak ada yang tersimpan), satu detail per kode,
event LabDiminta terpancar setelah commit, nomor LAB-001 dst. benar.
```

### 3.8 Riwayat Kunjungan Pasien
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: halaman riwayat kunjungan pasien untuk dokter (read-only): daftar kunjungan, detail SOAP,
diagnosis, tindakan, resep, hasil lab (jika sudah ada).
Dokumen: permissions.md (dokter boleh melihat riwayat), conventions.md (eager loading + pagination).
Aturan: tidak ada N+1 (buktikan dengan tes yang menghitung jumlah query), NIK ditampilkan terbatas,
akses tercatat di sys_log_aktivitas (aksi "lihat") karena ini data medis sensitif.
```

### 3.9 P-AUDIT Fase 3

---

# FASE 4 - Laboratorium
> ✅ **Sudah dikerjakan. Jangan diulang.** Tambahan alur baru ada di **4B.2** (tagihan lab dibuat saat kunci, dibayar di kasir lab).
Dokumen utama: `business-rules.md` §7, `permissions.md`, decisions D8, D17, D22.

### 4.1 LabService
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Lab\LabService: mulaiProses(), simpanHasil(), kunci(), tentukanPenanda();
App\Services\Lab\SpesimenService: catat pengambilan, ubah status, tautkan ke lab_permintaan_detail.
Dokumen: business-rules §7, §1, §10 no.6, decisions D14, D17, D22; database.md (lab_*).
Aturan:
- tentukanPenanda(): normal/rendah/tinggi dari nilai_rujukan_min/max (numerik) — bila bukan numerik, penanda null.
- simpanHasil(): snapshot satuan & nilai rujukan dari mtr_parameter_lab; tolak jika dikunci;
  tolak jika spesimen belum diterima (D22). Pemeriksaan tanpa spesimen — usulkan aturan.
- SpesimenService: catat pengambilan di lab_spesimen (jenis dari mtr_pemeriksaan_lab.kode_spesimen,
  status menunggu_diambil→diambil→diterima|ditolak sesuai D22, waktu_pengambilan, diambil_oleh);
  `ditolak` wajib catatan; tautkan lab_permintaan_detail.spesimen_id. Pancarkan SpesimenDiambil (afterCommit).
- kunci(): semua lab_permintaan_detail punya hasil; untuk sumber=rujukan, dokter_id WAJIB terisi;
  set dikunci & dikunci_pada; antrean selesai; buat/segarkan tagihan lab (bil_tagihan.jenis=lab,
  komponen lab dari snapshot tarif) lewat TagihanService; panggil StatusKunjunganService::sinkron;
  pancarkan LabDikunci (afterCommit). Pembayaran TIDAK mengubah hasil (D40).
Tes: penanda berbagai kasus (batas tepat, di luar batas, non-numerik), kunci tanpa hasil lengkap ditolak,
rujukan tanpa dokter ditolak, setelah kunci tidak bisa ubah, tagihan lab dibuat setelah kunci,
sinkron status terpicu, hasil ditolak jika spesimen belum diterima, penolakan tanpa catatan ditolak,
SpesimenDiambil/LabDikunci terpancar setelah commit.
```

### 4.2 Pendaftaran Lab Mandiri
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu pendaftaran.lab_mandiri: pendaftaran pasien langsung ke lab TANPA pemeriksaan dokter.
Dokumen: business-rules §7 (mandiri) & §1, decisions D8, D14, permissions.md (lookup dokter).
Aturan: gunakan PendaftaranService (cari NIK / daftar pasien baru) — DILARANG menduplikasi logika pasien;
buat kunjungan jenis lab_mandiri (terdaftar→lab, tanpa TTV; TTV opsional sesuai Q7), antrean LAB-xxx,
lab_permintaan (sumber=mandiri, rujukan_lab_id NULL), pilih pemeriksaan, snapshot tarif (SATU BARIS
lab_permintaan_detail per kode pemeriksaan). Setelah commit, pancarkan LabDiminta (afterCommit).
Dokter lab WAJIB dipilih saat pendaftaran dari SEMUA dokter aktif, dokter berpoli LAB diurutkan paling
atas; endpoint lookup dokter dilindungi izin:pendaftaran.lab_mandiri,tambah (BUKAN izin master.dokter).
Hak petugas_lab: boleh tambah pasien baru, tidak boleh ubah pasien lama.
Tes: alur lengkap; satu detail per kode; event LabDiminta terpancar setelah commit; tanpa dokter ditolak;
petugas_lab tidak bisa update pasien; lookup dokter 403 tanpa izin.
```

### 4.3 UI Antrean & Input Hasil Lab
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu lab.antrean, lab.spesimen, dan lab.hasil: antrean lab (rujukan+mandiri), pilih/ubah dokter lab
(rujukan), form pengambilan/status spesimen, form hasil per parameter dengan penanda otomatis, tombol Kunci
Hasil (konfirmasi).
Semua logika lewat LabService/SpesimenService. Hasil dokter (menu lab.hasil, hak L) read-only.
Form hasil nonaktif sampai spesimen berstatus diterima (D22); pemeriksaan tanpa spesimen — usulkan aturan.
Tes: izin per peran, dokter hanya baca, form menolak input saat terkunci/belum diterima, UI tidak bisa mengunci
tanpa dokter (rujukan).
```

### 4.4 Cetak Hasil Lab
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: halaman cetak hasil lab (CSS print A4): identitas pasien, dokter lab, tabel parameter-hasil-satuan-rujukan-
penanda, tanggal. Hanya untuk permintaan yang sudah dikunci. Akses tercatat di sys_log_aktivitas.
Tes: belum dikunci → 403/redirect; data cocok; izin.
```

### 4.5 P-AUDIT Fase 4

---

# FASE 4B — Rekonsiliasi Alur Baru (D34–D43)
Fase 2–4 sudah dikerjakan memakai alur lama. Kerjakan **4B.1–4B.4 sebelum Fase 5**; setelah itu lanjut 5.1 seperti biasa.

Dokumen utama: `business-rules.md` §1, §2, §4–§9; `database.md` (delta migration); `decisions.md` D34–D43.

### 4B.1 Migration & fondasi skema (D34–D43)
> **Sebagian digantikan D47 (24 Nov 2026):** `apt_stok_batch.harga_jual` dan margin golongan di `sys_pengaturan` tidak dipakai lagi; lihat 5.2b. Sisanya tetap berlaku.
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: migration BARU `2026_11_01_000001_alur_apotek_kasir_lab` + penyesuaian model/request/seed
supaya aplikasi tetap jalan. BELUM ada logika billing di tugas ini.
Dokumen: database.md ("Migration 2026_11_01_000001..."), business-rules.md §1, §4–§9, decisions D34–D43.
Isi migration:
- Tabel baru: bil_shift, bil_setoran_dokter (kolom sesuai database.md).
- Kolom baru: mtr_obat.zat_aktif/komposisi; mtr_pemeriksaan_lab.kategori enum(lab,radiologi);
  reg_ttv.frekuensi_napas/gula_darah/skala_nyeri; erm_pemeriksaan.tarif_konsultasi/riwayat_kesehatan;
  apt_penerimaan.ppn_persen; apt_stok_batch.harga_jual; apt_pengeluaran_resep.harga_jual_satuan;
  bil_tagihan.jenis; bil_pembayaran.shift_id/nama_bank/nama_pengirim.
- Enum: reg_kunjungan.status tanpa 'kasir' — UPDATE ... SET status='farmasi' WHERE status='kasir' dulu,
  lalu DB::statement MODIFY; bil_tagihan_detail.komponen + embalase/uang_kopi/simpanan.
- Unik: bil_tagihan (kunjungan_id) menjadi (kunjungan_id, jenis).
- Hapus mtr_obat.harga_jual setelah semua pemakaian dibersihkan: ResepService (harga_satuan = 0),
  SimpanObatRequest, form/index obat, ObatCrudTest, ResepServiceTest.
- down(): balikkan semampunya; beri komentar bahwa status 'kasir' tidak dipulihkan otomatis.
Model/seed: Billing\Shift + Billing\SetoranDokter (relasi, fillable, cast); sesuaikan model lain;
sys_pengaturan (embalase, uang_kopi, simpanan_default, margin_bebas, margin_bebas_terbatas, margin_keras,
margin_narkotika, margin_psikotropika); config/menu.php (apotek.kasir, apotek.shift, apotek.setoran_dokter,
lab.kasir, lab.shift) + HakAksesAwalSeeder.
Tes: migrate:fresh --seed lulus; grep harga_jual di app/resources bersih; tes obat & resep lama tetap lulus.
```

### 4B.2 TagihanService + StatusKunjunganService baru (ditarik dari 6.1)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Billing\TagihanService dan rombak StatusKunjunganService. Ini 6.1 yang dipindah lebih
awal karena dipakai Fase 3/4/5/6.
Dokumen: business-rules.md §9.1–§9.4, §1; decisions D36, D37, D42; database.md (bil_*).
Aturan:
- TagihanService::susunFarmasi(Kunjungan|PenjualanUmum), susunLab(Kunjungan), tambahDetail().
  IDEMPOTEN (updateOrCreate per referensi_tipe+referensi_id); uang bcmath, bukan float.
- Farmasi: konsultasi dari erm_pemeriksaan.tarif_konsultasi; uang_kopi + simpanan default sekali per
  tagihan; obat/embalase/jasa_racik menyusul di 5.4/5.5. Selalu dibuat untuk pasien poli saat final,
  termasuk tanpa resep.
- Lab: rincian dari lab_permintaan_detail (tarif snapshot) saat kunci.
- StatusKunjunganService: transisi sesuai business-rules §1 (tanpa 'kasir'); sinkron() memilih
  lab / farmasi / selesai menurut lab terkunci+lunas dan tagihan farmasi lunas.
- PemeriksaanService::simpanFinal: isi tarif_konsultasi (default mtr_dokter.tarif_konsultasi, boleh dari
  input dokter), simpan riwayat_kesehatan, buat/segarkan tagihan farmasi, lalu sinkron.
- LabService::kunci: setelah dikunci buat/segarkan tagihan lab (jenis=lab), lalu sinkron.
- LabMandiriService: terdaftar→lab; selesai hanya setelah tagihan lab lunas.
Tes: invarian §10 no.5, 7, 9; tanpa resep tetap ada baris konsultasi; lab dan farmasi terpisah;
idempotensi susun ulang; tagihan lunas tidak bisa disusun ulang.
```

### 4B.3 Revisi Pendaftaran, TTV, dan Form ERM (D41)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: sesuaikan fitur Fase 2–3 dengan D41.
Dokumen: business-rules §2, §4, §5; PRD §3.2; decisions D41; database.md.
Aturan:
- Pendaftaran poli: petugas memilih poli + dokter; erm_pemeriksaan kosong langsung dibuat
  (dokter_id dari pilihan, poli_id dari poli). Bila sudah ada, jangan buat baris kedua.
- PemeriksaanService::mulai memakai pemeriksaan yang sudah ada; isi antrean/waktu_mulai/status.
- TTV: tambah frekuensi_napas, gula_darah, skala_nyeri (FormRequest, KunjunganService::validasiTtv,
  UI perawat, tampilan dokter). Wajib untuk kunjungan poli.
- Form ERM tunggal: header identitas + judul poli; tombol Riwayat Lab/Radiologi; Subjektif;
  TTV (boleh diubah dokter); riwayat_kesehatan; objektif (Pemeriksaan Fisik); ICD-10 select2
  (satu primer, sekunder tak terbatas); planning (lab/radiologi/e-resep/catatan); cara pulang
  (pulang/dirujuk/kontrol_lagi); tarif konsultasi.
- Form khusus penyakit dalam/saraf, odontogram, tindakan tidak dipakai; JANGAN hapus tabelnya.
Tes: TTV baru tervalidasi & tersimpan; ERM tidak dobel; satu primer + banyak sekunder; cara pulang wajib;
tarif disnapshot; terkunci menolak ubah.
```

### 4B.4 Revisi e-Resep dan Modal Rujukan Lab
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: sesuaikan e-Resep dan modal rujukan lab dengan D36/D41.
Dokumen: business-rules §6, §7; PRD §3.2; decisions D36.
Aturan:
- e-Resep dokter: harga & subtotal TIDAK ditampilkan/disimpan (harga_satuan 0, jasa racik 0);
  tampilkan stok tersedia; racikan terstruktur (baris bahan); "Copy Riwayat e-Resep" dari kunjungan
  sebelumnya; hapus depo tujuan, kelas, asuransi, perusahaan, PRB/konsultan/kronis, kategori,
  jenis pasien, iter.
- Cetak/pratinjau resep: kop klinik, format R/, identitas pasien, dokter + SIP (mtr_dokter.no_sip),
  aturan pakai.
- Modal rujukan lab: pasien, dokter, tanggal, catatan dokter, pilihan pemeriksaan dikelompokkan per
  kategori (lab/radiologi); hapus kelas & ruangan.
Tes: harga tidak muncul/tersimpan saat resep; copy riwayat menyalin item; modal lab tanpa kelas/ruangan;
resep terkunci setelah validasi.
```

### 4B.5 P-AUDIT Fase 4B

**Selesai bila:** 4B.1–4B.4 lulus dan `php artisan test --compact` hijau; setelah itu lanjut **5.1 StokService**.

---

# FASE 5 - Apotek, Farmasi, Inventaris
Dokumen utama: `business-rules.md` §8 (8.1–8.7) dan §10 no.2–4. **Kerjakan service + tes dulu, UI belakangan.**

### 5.1 StokService (inti)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Apotek\StokService: tambahBatch(), kurangi() (FEFO), kembalikan(), sesuaikan(),
saldo(Obat). Exception: StokTidakCukupException.
Dokumen: business-rules §8.1–8.2, conventions.md (kerangka FEFO), decisions D5, §10 no.2-4.
Aturan: jumlah_sisa hanya berubah lewat service ini; setiap perubahan = satu baris apt_mutasi_stok
(jenis_mutasi, jumlah +/-, saldo_setelah, referensi_tipe/id); kurangi() memakai FEFO
(tanggal_kedaluwarsa asc, id asc) dengan lockForUpdate, lintas batch, melewati batch kedaluwarsa,
atomik (stok kurang → exception, tidak ada perubahan). Hitung desimal dengan bcmath/brick-math, bukan float.
Tes WAJIB: lintas batch; batch kedaluwarsa dilewati; stok kurang → rollback total; invarian
jumlah_sisa = Σ mutasi setelah rangkaian operasi acak; jumlah_sisa tidak pernah negatif; konkurensi
dua pengeluaran bersamaan tidak membuat stok negatif (jelaskan metode tes).
Selesai bila: tes lulus dan grep tidak menemukan update jumlah_sisa di luar service ini.
```

### 5.2 Obat Masuk
> **Sebagian digantikan D47 (24 Nov 2026):** perhitungan harga jual dan margin golongan saat penerimaan dibatalkan; lihat 5.2b. Aturan faktur, PPN, dan mutasi tetap berlaku.
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: PenerimaanService + UI Obat Masuk (menu apotek.penerimaan).
Dokumen: business-rules §8.3, database.md (apt_penerimaan*).
Aturan: faktur (no_faktur, supplier, tanggal, ppn_persen nullable) + detail (obat, nomor_bets,
tanggal_kedaluwarsa, jumlah, harga_beli/HNA) dalam satu transaksi; tiap detail → StokService::tambahBatch
(mutasi 'penerimaan'); hitung harga_jual batch = (HNA + PPN) × (1 + margin golongan) dari sys_pengaturan;
PPN kosong = HNA sudah termasuk PPN; simpan apa adanya (tanpa pembulatan); unik (supplier_id, no_faktur);
total dihitung server-side; kedaluwarsa tidak boleh di masa lalu. Faktur yang sudah dibuat tidak dihapus
(koreksi lewat retur/opname).
Tes: transaksi atomik, faktur ganda ditolak, mutasi tercatat, harga batch benar untuk PPN kosong/terisi,
margin per golongan, harga tidak berubah saat pengaturan diubah, izin apoteker.
```

### 5.2b Revisi Margin Obat (D47)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: pindahkan margin ke master obat dan hentikan perhitungan harga jual saat penerimaan.
Dokumen: business-rules §8.1, §8.3, §8.8, §9.2, §10 no.6; decisions D35, D47; database.md (migration
2026_11_24_000001_margin_obat_di_master).
Aturan: migration BARU menambah mtr_obat.margin_persen decimal(5,2) nullable (0–100) dan menghapus
apt_stok_batch.harga_jual; Master Obat wajib mengisi margin 0–100 (form create/edit/index); hapus
PenerimaanService::hargaJual() dan lookup margin_*; StokService::tambahBatch tidak lagi menerima/menyimpan
harga jual; form dan halaman penerimaan tidak menampilkan margin/harga jual; hapus tes margin golongan di
PenerimaanServiceTest, sesuaikan StokServiceTest; hapus seed margin_* dari DataAwalSeeder.
Harga jual dihitung nanti di 5.4/5.5/5.6: HNA batch × (1 + ppn_persen/100) × (1 + margin_persen/100);
margin kosong menolak transaksi; snapshot ke baris transaksi. Perubahan margin hanya berlaku untuk transaksi
berikutnya. Jangan mengubah migration lama.
Tes: margin 0 dan 100 diterima, di luar itu ditolak; baris lama/impor tanpa margin tetap valid (kolom
nullable); penerimaan tidak menulis harga jual; grep harga_jual di app/resources hanya menyisakan kolom
snapshot pengeluaran/penjualan; migrate:fresh --seed lulus.
```

### 5.3 Kartu Stok, Peringatan, Laporan
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu apotek.stok: daftar stok per obat (Σ batch belum kedaluwarsa), detail batch, kartu stok
(riwayat apt_mutasi_stok), filter stok menipis (< stok_minimum) dan mendekati kedaluwarsa
(sys_pengaturan batas_peringatan_kedaluwarsa_hari). Scheduler harian yang menyiapkan peringatan
(tanpa package baru). Eager loading + pagination, tes jumlah query.
Tes: perhitungan stok, filter, batch kedaluwarsa tidak dihitung sebagai tersedia.
```

### 5.4 Validasi & Penyerahan Resep Reguler
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: ResepApotekService + UI Validasi & Racik Resep (menu apotek.resep) untuk item REGULER dulu.
Dokumen: business-rules §6, §8.2, decisions D14; status resep diterbitkan→divalidasi→diserahkan.
Aturan: validasi memeriksa ketersediaan (tanpa mengurangi stok); penyerahan memanggil StokService::kurangi
per item dalam SATU transaksi; harga jual dihitung saat itu = HNA batch × (1 + ppn_persen/100) ×
(1 + mtr_obat.margin_persen/100), dicatat ke apt_pengeluaran_resep (batch terpakai + harga_jual_satuan
snapshot), mengisi erm_resep_item.harga_satuan dari harga jual saat penyerahan (rata-rata tertimbang bila
lintas batch), menambah baris obat + embalase ke tagihan farmasi lewat TagihanService; margin obat kosong →
tolak seluruh penyerahan (jangan dianggap 0%); perubahan margin tidak mengubah resep lama. Subtotal item = Σ(jumlah per batch × harga jual
batch); erm_resep_item.harga_satuan = subtotal ÷ jumlah item (rata-rata tertimbang 2 desimal, hanya untuk
tampilan) dan tidak boleh dipakai menghitung ulang tagihan. Setelah semua resep kunjungan diserahkan →
StatusKunjunganService::sinkron. Setelah transaksi penyerahan commit, pancarkan ResepDiserahkan (afterCommit)
berisi resep_id dan item yang diserahkan beserta batch (apt_pengeluaran_resep). KFA tidak lagi menjadi
prasyarat SATUSEHAT (D33).
Tes: stok kurang → tidak ada item yang terpotong; pengeluaran per batch + harga snapshot tercatat;
harga memakai HNA + PPN + margin obat (bukan harga tersimpan di batch); margin kosong ditolak;
lintas batch beda harga: subtotal = Σ batch, bukan harga_satuan × jumlah;
embalase hanya item reguler; status valid; event ResepDiserahkan terpancar sekali per penyerahan dan
tidak terpancar saat rollback.
```

### 5.5 Racikan (potong stok atomik + jasa racik)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: RacikanService: konfirmasi "selesai diracik" untuk item racikan.
Dokumen: business-rules §8.5, decisions D36, §10 no.4.
Aturan: dalam SATU transaksi, untuk SETIAP bahan di erm_resep_racikan_bahan panggil StokService::kurangi
(jenis mutasi 'racikan', pengeluaran tercatat per batch + harga_jual_satuan snapshot); satu bahan kurang →
TIDAK ADA bahan yang terpotong; harga jual per batch dihitung saat itu = HNA batch × (1 + ppn_persen/100) ×
(1 + margin_persen obat), margin kosong → tolak seluruh peracikan; harga obat racikan = Σ(jumlah bahan ×
harga jual saat penyerahan); subtotal bahan = Σ batch, erm_resep_item.harga_satuan = subtotal bahan ÷ jumlah
bungkus (tanpa jasa racik, hanya tampilan); jasa racik FLAT per item racikan dari sys_pengaturan.biaya_jasa_racik
disnapshot ke erm_resep_item.biaya_jasa_racik (tidak dikalikan jumlah bungkus/kapsul); item racikan TIDAK
dikenai embalase; status resep→diracik.
Tes: semua bahan terpotong; satu bahan kurang → rollback total; harga racikan benar; margin kosong ditolak;
subtotal bahan = Σ batch, bukan harga_satuan × jumlah bungkus; jasa racik flat tidak berubah oleh jumlah
bungkus; embalase tidak dikenakan; perubahan pengaturan/margin tidak mengubah resep lama.
```

### 5.6 Penjualan Umum
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: PenjualanUmumService + UI (menu apotek.penjualan).
Dokumen: business-rules §8.6, §9.
Aturan: membuat kunjungan jenis apotek_umum (pasien opsional / nama_pembeli); potong stok FEFO
(mutasi 'penjualan_umum', batch tercatat di detail); detail satu baris per batch; harga_satuan = HNA batch ×
(1 + ppn_persen/100) × (1 + margin_persen obat) saat penjualan (snapshot); subtotal per baris = jumlah ×
harga_satuan, tidak ada rata-rata; margin kosong → tolak transaksi; total server-side;
HANYA komponen obat (tanpa konsultasi/embalase/uang kopi/simpanan); status menunggu_bayar →
tagihan dibuat di Fase 6 lewat TagihanService (jangan membuat tagihan di sini).
Tes: stok terpotong FEFO, stok kurang → batal total, total benar, harga memakai HNA+PPN+margin obat,
margin kosong ditolak, lintas batch: total = Σ subtotal baris, tanpa komponen tambahan, izin apoteker.
```

### 5.7 Retur ke Supplier
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: ReturSupplierService + UI (menu apotek.retur_supplier).
Dokumen: business-rules §8.4, database.md.
Aturan: alasan rusak/cacat/mendekati_kedaluwarsa/kedaluwarsa/lainnya; lacak faktur asal (penerimaan_id);
jumlah ≤ jumlah_sisa batch; pengurangan lewat StokService (mutasi 'retur_supplier'); status draf→dikirim→
diterima_supplier|batal; pembatalan retur mengembalikan stok lewat StokService.
Tes: tidak boleh melebihi sisa, mutasi benar, batch kedaluwarsa BOLEH diretur, izin.
```

### 5.8 Retur dari Pasien
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: ReturPasienService + UI (menu apotek.retur_pasien).
Dokumen: business-rules §8.4, decisions Q4 (default: tidak diizinkan setelah tagihan lunas; TODO(Q4)).
Aturan: hanya jika sys_pengaturan.retur_pasien_diizinkan = 1; obat belum dibuka/rusak (konfirmasi petugas);
stok kembali ke BATCH ASAL lewat StokService::kembalikan (mutasi 'retur_pasien'); butuh disetujui_oleh;
penyesuaian tagihan di Fase 6 (sediakan titik panggil, jangan menulis tagihan di sini).
Tes: pengaturan nonaktif → ditolak; batch asal bertambah; tanpa persetujuan ditolak; lunas → ditolak (default Q4).
```

### 5.9 Stock Opname
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: OpnameService + UI (menu apotek.opname).
Dokumen: business-rules §8.7.
Aturan: draf (stok_sistem diambil saat dibuat) → input stok_fisik → selisih = fisik − sistem →
FINAL: per batch dengan selisih ≠ 0 buat mutasi opname_plus/opname_minus lewat StokService::sesuaikan
dan set jumlah_sisa = stok_fisik; setelah final tidak bisa diubah. Jika stok sistem berubah antara
draf dan final, tampilkan peringatan dan hitung ulang selisih dari saldo terbaru.
Tes: selisih plus/minus, invarian Σ mutasi tetap benar, final immutable, izin.
```

### 5.10 P-AUDIT Fase 5 (tekankan invarian §10 no.2–4 dan grep update jumlah_sisa)

---

# FASE 6 — Billing / Kasir
Dokumen utama: `business-rules.md` §9, §1, §10 no.5–11; decisions D13, D36–D39, D43, Q1, Q4.

### 6.1 TagihanService (dua jenis tagihan)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Billing\TagihanService::susunFarmasi(Kunjungan|PenjualanUmum),
susunLab(Kunjungan), dan tambahDetail().
Dokumen: business-rules §9; database.md (bil_*); decisions D36, D37, D47.
Aturan: IDEMPOTEN — dipanggil berulang menghasilkan hasil sama (updateOrCreate per referensi_tipe+referensi_id,
hapus baris yang sumbernya hilang hanya selama belum lunas).
- Tagihan farmasi (jenis=farmasi): konsultasi (erm_pemeriksaan.tarif_konsultasi), obat (harga jual snapshot
  dari penyerahan/penjualan; kasir tidak menghitung ulang; subtotal = Σ baris batch, bukan harga_satuan item
  × jumlah),
  embalase (per item reguler), jasa_racik (per item racikan), uang_kopi dan simpanan (sekali per transaksi).
  Selalu dibuat untuk pasien poli setelah pemeriksaan disimpan, termasuk tanpa resep.
- Tagihan lab (jenis=lab): lab_permintaan_detail saat hasil dikunci; hanya untuk kunjungan itu.
- Penjualan umum: tagihan farmasi hanya komponen obat.
- Unik (kunjungan_id, jenis). subtotal = Σ detail; total = subtotal − diskon (diskon tidak ditampilkan).
  Uang pakai bcmath/brick-math, bukan float. Tagihan lunas tidak bisa disusun ulang (DataTerkunciException).
Tes: tiap komponen, tanpa resep tetap ada konsultasi, lab terpisah, penjualan umum tanpa komponen tambahan,
subtotal obat = Σ baris batch, idempotensi, total, lunas immutable.
```

### 6.2 PembayaranService (shift, transfer, kunci ERM)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: PembayaranService::bayar(Tagihan, MetodeBayar, jumlah, Pengguna kasir, ?namaBank, ?namaPengirim, ?noReferensi).
Dokumen: business-rules §9.3–9.4, §1, §10 no.5–11; decisions D13, D38, D40, D43.
Aturan: hanya jika kasir punya shift terbuka; simpan shift_id + kasir_id; transfer wajib nama_bank dan
nama_pengirim, no_referensi (ID transfer) opsional; boleh beberapa pembayaran, lunas ketika Σ ≥ total;
kembalian dihitung; pembayaran pada tagihan lunas ditolak; catat sys_log_aktivitas.
Saat tagihan farmasi lunas: dalam SATU transaksi set tagihan lunas, erm_pemeriksaan.dikunci=1 + dikunci_pada,
lalu StatusKunjunganService::sinkron. Tagihan lab lunas hanya menyelesaikan kunjungan (hasil sudah dikunci
saat verifikasi, D40). JANGAN ada cara membuka kunci di Service ini.
Tes: bayar tanpa shift ditolak; transfer tanpa bank/pengirim ditolak; lunas farmasi mengunci ERM;
lunas lab tidak mengubah hasil; kurang bayar tidak menyelesaikan; atomik; setelah lunas upaya ubah ditolak.
```

### 6.2b Integrasi Penjualan Umum ke Tagihan Farmasi
Protokol sesi (PEMBUKA) berlaku.
Tugas: sambungkan penjualan umum (5.6) ke tagihan farmasi.
(a) App\Services\Billing\TagihanService::susunFarmasi(PenjualanUmum): untuk penjualan, buat/perbarui tagihan
    jenis=farmasi dengan penjualan_umum_id; komponen=obat, satu baris per apt_penjualan_umum_detail
    (referensi_tipe='apt_penjualan_umum_detail', referensi_id=id baris, harga_satuan dari snapshot baris).
    Tanpa konsultasi, embalase, jasa_racik, uang_kopi, simpanan.
(b) App\Services\Apotek\PenjualanUmumService::simpan: panggil susunFarmasi di dalam transaksi yang sama
    dengan penyimpanan penjualan, sehingga tagihan langsung tersedia untuk kasir.
Dokumen: business-rules §8.6, §9.1–9.2, §10 no.5–6; decisions D36, D37, D47; database.md (bil_tagihan,
bil_tagihan_detail, apt_penjualan_umum_detail).
Aturan: subtotal = Σ baris obat; total = subtotal − diskon; total tagihan sama dengan total penjualan;
harga hanya dari snapshot, tidak dihitung ulang; idempoten; tanpa pasien tetap membuat tagihan;
penjualan dan tagihan dibuat dalam satu transaksi (gagal salah satu, keduanya batal).
Tes: penjualan membuat tagihan farmasi dengan penjualan_umum_id; satu baris obat per batch;
total tagihan = total penjualan; tidak ada komponen selain obat; tanpa pasien tetap membuat tagihan;
gagal di tengah tidak menyisakan penjualan tanpa tagihan; susunFarmasi idempoten;
tagihan lunas tidak bisa disusun ulang.
Di luar lingkup: UI kasir (6.3), pembayaran (6.2), status kunjungan apotek_umum (6.2), alur batal penjualan.

### 6.3 UI Kasir Apotek & Lab
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu apotek.kasir dan lab.kasir: daftar tagihan (belum_bayar) sesuai jenis, detail per komponen,
form pembayaran (metode dari mtr_metode_bayar, jumlah, kembalian, nama bank/nama pengirim/ID transfer),
buka/tutup shift, kwitansi cetak. Apotek juga menampilkan ringkasan setoran dokter per shift.
Logika hanya lewat TagihanService/PembayaranService/ShiftService/SetoranDokterService.
Hak: apoteker (apotek.kasir LTU), petugas_lab (lab.kasir LTU). Kasir tanpa shift terbuka tidak bisa membayar.
Tes: izin per peran, pembayaran ditolak tanpa shift, transfer wajib bank/pengirim, tagihan farmasi vs lab
tidak tercampur, kwitansi memuat data benar.
```

### 6.4 ShiftService & SetoranDokterService
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: App\Services\Billing\ShiftService (buka, tutup, paksaTutup) dan SetoranDokterService
(rekap per dokter per shift, catat setoran).
Dokumen: business-rules §9.5, decisions D38, D39; database.md (bil_shift, bil_setoran_dokter).
Aturan:
- buka(): tolak jika akun masih punya shift terbuka; lock baris pengguna.
- tutup(): hanya pemilik shift atau admin; isi ditutup_pada.
- paksaTutup(): hanya admin, alasan wajib, tercatat di sys_log_aktivitas.
- rekap(): Σ detail konsultasi pada tagihan farmasi lunas yang pembayarannya memakai shift itu, per dokter;
  tampilkan porsi tunai dan transfer berdasarkan metode bayar.
- catat setoran: unik (shift_id, dokter_id); metode tunai/transfer; referensi wajib bila transfer.
Tes: dua shift terbuka ditolak; shift orang lain tidak memblokir; paksa tutup butuh alasan & admin;
rekap tidak terpengaruh metode bayar pasien; setoran ganda ditolak.
```

### 6.5 Integrasi Retur Pasien ke Tagihan
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: sambungkan retur pasien (Fase 5.8) ke tagihan: sesuaikan bil_tagihan_detail (baris pengurang) dan total.
Dokumen: business-rules §8.4 & §9, decisions Q4 (default: tidak setelah lunas).
Tes: tagihan belum lunas disesuaikan, idempotent, lunas ditolak (sesuai default Q4), total benar.
```

### 6.6 Laporan Shift, Apotek, Lab, dan Setoran Dokter
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu laporan: rekap per shift (per kasir, per metode bayar), penjualan apotek poli vs umum,
penjualan per golongan obat, HPP & laba kotor, laporan lab dipisah kategori lab/radiologi,
dan daftar setoran dokter per shift (porsi tunai/transfer).
Aturan: query teragregasi di database (bukan loop di PHP), filter tanggal/shift, indeks sesuai database.md.
Laba kotor = Σ(harga jual − HPP) baris yang terjual; HPP = HNA + PPN faktur; PPN bukan pendapatan.
Tes: total laporan = Σ bil_pembayaran pada shift; lab vs radiologi terpisah; setoran = Σ konsultasi lunas
pada shift; izin.
```

### 6.7 P-AUDIT Fase 6

---

# FASE 7 — Integrasi SATUSEHAT
> **Digantikan:** seluruh isi Fase 7 di bawah ini sudah digantikan oleh `docs/prompts-fase7.md` (7.0–7E). Jangan memakai 7.1–7.6.

Dokumen utama: `satusehat.md`. **Jangan menebak URL/format API; semua detail teknis yang belum ada di dokumen harus berupa TODO yang diverifikasi dari dokumentasi resmi Kemenkes.**

### 7.1 Client, Konfigurasi, Token
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: interface SatuSehatClient, implementasi nyata (HTTP client bawaan Laravel), FakeSatuSehatClient untuk tes,
config/satusehat.php (dari env SATUSEHAT_*), dan pengelolaan token di sts_token (terenkripsi, refresh sebelum kedaluwarsa).
Dokumen: satusehat.md, architecture.md §11.
Aturan: kredensial hanya dari .env; JANGAN menulis endpoint/profil FHIR dari ingatan — beri TODO(verifikasi-resmi)
dan jelaskan apa yang harus kucocokkan. Tes memakai FakeSatuSehatClient (tanpa jaringan).
Tes: token diperbarui saat hampir kedaluwarsa, token tersimpan terenkripsi, fake client mengembalikan skenario sukses/gagal.
```

### 7.2 Sinkron Master (IHS Pasien/Dokter/Lokasi)
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: service untuk menyelesaikan ihs_number pasien (via NIK), ihs_practitioner_id dokter, ihs_location_id poli,
disimpan di kolom lokal agar tidak dicari ulang.
Dokumen: satusehat.md (pemetaan & prasyarat). Aturan: NIK tidak boleh masuk log; kegagalan menghasilkan pesan
jelas (mis. "NIK pasien tidak ditemukan di SATUSEHAT") untuk ditampilkan di monitor. Tes dengan fake client.
```

### 7.3 Listener + SatuSehatSyncJob
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: listener PemeriksaanSelesai (decisions D14) yang membuat baris sts_sinkronisasi (Encounter & Condition,
status menunggu) lalu dispatch SatuSehatSyncJob ke queue 'satusehat'; job: tries=3, backoff [60,300,900],
ShouldBeUnique per (jenis_resource, referensi), idempotent.
Dokumen: satusehat.md (alur, retry, klasifikasi error [USULAN]), PRD §4.
Aturan: kirim Encounter dulu, lalu Condition yang merujuk Encounter; jika hanya Condition gagal, retry HANYA Condition;
setelah 3 gagal → failed_jobs + status gagal + pesan galat; request web TIDAK PERNAH menunggu API;
praktisi Encounter untuk lab mandiri = lab_permintaan.dokter_id.
Tes (fake client): sukses, gagal sementara lalu sukses, gagal permanen → failed_jobs, Encounter ok/Condition gagal,
idempotensi (job dijalankan dua kali tidak menggandakan), prasyarat IHS belum ada, simpan data medis tetap sukses
walau SATUSEHAT mati.
```

### 7.4 Monitor & Manual Re-sync
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: menu satusehat.sinkronisasi: ringkasan (menunggu/berhasil/gagal hari ini), tabel gagal dengan pesan galat,
filter tanggal/jenis, tombol Re-sync (satuan & massal) → status menunggu + dispatch ulang, badge jumlah gagal di dasbor admin.
Aturan: payload/respons (data pribadi) tidak ditampilkan penuh kecuali hak khusus dan tidak masuk log.
Tes: izin, re-sync mengubah status & mendispatch, massal hanya yang gagal.
```

### 7.5 Checklist Uji Sandbox (tanpa kode)
```
Protokol sesi (PEMBUKA) berlaku. JANGAN menulis kode.
Tugas: buat docs/uji-sandbox-satusehat.md berisi checklist langkah uji end-to-end di sandbox
(registrasi organisasi, kredensial, IHS pasien/dokter/lokasi uji, kirim Encounter+Condition, simulasi
gangguan jaringan untuk memeriksa retry, simulasi 4xx validasi), kolom hasil yang kuisi manual, dan daftar
TODO(verifikasi-resmi) dari kode yang harus dicocokkan dengan dokumentasi Kemenkes.
```

### 7.6 P-AUDIT Fase 7

---

# FASE 8 — Hardening & Rilis

### 8.1 Audit Performa
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: audit performa terhadap target < 2 detik di LAN (architecture.md §10). Ubah kode HANYA untuk perbaikan
yang kamu usulkan dan kusetujui.
Langkah: (1) isi database dengan data besar (seeder/factory: ≥10.000 pasien, ≥50.000 kunjungan, ≥5.000 batch stok);
(2) ukur halaman utama tiap modul (jumlah query, waktu); (3) temukan N+1, query tanpa indeks (EXPLAIN),
pagination hilang; (4) laporkan tabel temuan + usulan (indeks lewat migration BARU, eager loading, cache);
(5) tunggu persetujuan, terapkan, ukur ulang. Tes yang menghitung jumlah query untuk halaman kritis.
```

### 8.2 Audit Keamanan & Cakupan Izin
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: (a) buat tes otomatis yang MENELUSURI SEMUA route terautentikasi dan memastikan tiap route
memakai middleware izin (atau masuk daftar putih eksplisit seperti login/logout/dasbor);
(b) tes bahwa pengguna nonaktif ditolak; (c) pemeriksaan kolom sensitif (nik, token terenkripsi di DB; kolom kata sandi
ter-hash sesuai skema project saat ini); (d) pindai kode untuk Log::/logger() yang mungkin memuat NIK/SOAP/hasil lab;
(e) pastikan .env/kredensial tidak ada di repo; (f) cek throttle login dan rotasi sesi.
Laporkan temuan berurutan kritis→ringan, tunggu persetujuan sebelum memperbaiki.
```

### 8.3 Deploy, Backup, Operasional
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: buat docs/deploy.md dan contoh konfigurasi di folder deploy/: Nginx, Supervisor (queue worker --queue=satusehat,default),
cron scheduler, skrip backup MySQL harian + retensi + salinan offsite terenkripsi, skrip restore, urutan deploy
(composer install --no-dev, migrate --force, menu:sinkron, queue:restart, cache config/route/view), dan checklist
pemulihan bencana. Jangan menaruh rahasia nyata; gunakan placeholder. Sertakan langkah uji restore.
```

### 8.4 Panduan Pengguna & Skrip UAT
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: buat docs/uat.md: skenario uji penerimaan per peran (resepsionis, perawat, dokter tiap poli, petugas lab, apoteker,
kasir, admin) berdasarkan PRD dan business-rules, dengan langkah, hasil yang diharapkan, dan kolom lulus/gagal;
serta panduan singkat pengguna per peran (maks. 1 halaman masing-masing, bahasa Indonesia sederhana).
Sertakan skenario negatif: stok kurang, NIK ganda, data terkunci, peran tanpa hak, SATUSEHAT mati.
```

### 8.5 Audit Akhir terhadap Dokumen
```
Protokol sesi (PEMBUKA) berlaku.
Tugas: audit akhir seluruh proyek: bandingkan kode dengan SEMUA dokumen docs/*. Untuk setiap penyimpangan,
tentukan: perbaiki kode atau perbarui dokumen (rekomendasikan salah satu dan alasannya).
Verifikasi 8 invarian business-rules §10 punya tes dan lulus. Daftar semua TODO(Qn) dan TODO(verifikasi-resmi)
yang tersisa beserta pertanyaan yang harus dijawab pemilik proyek sebelum go-live. Tampilkan; jangan mengubah file.
```

---

## Lampiran: mencegah AI "lari"
- **Satu sesi = satu fase** bila memungkinkan; sesi panjang membuat AI melupakan aturan. Gunakan P-LANJUT untuk sesi baru.
- **Wajibkan Rencana → Persetujuan → Kode** (PEMBUKA no.1). Tolak rencana yang menyentuh file di luar tugas.
- **Kecurigaan cepat** setelah tiap tugas: `git diff --stat` (apakah file di luar cakupan berubah?), `grep -rn "jumlah_sisa" app/ | grep -v StokService`, `grep -rn "status" app/Http/Controllers | grep -i "update\|="`, `grep -rn "Log::" app/`.
- **Jangan menerima "sudah mengikuti aturan" tanpa CHECKLIST KEPATUHAN** yang terisi per aturan.
- **Perbarui dokumen lebih dulu** jika Anda mengubah aturan; kode mengikuti dokumen, bukan sebaliknya.
