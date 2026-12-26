# Aturan Bisnis — SIM Klinik Avicena

Sumber: `PRD.md` + keputusan di `decisions.md`. Item bertanda **[USULAN]** adalah asumsi saya yang belum dikonfirmasi; lihat "Pertanyaan terbuka" di `decisions.md` sebelum mengimplementasikannya final.

## 1. Status kunjungan (`reg_kunjungan.status`)
| Jenis | Dari | Ke | Syarat |
|---|---|---|---|
| poli | terdaftar | ttv | TTV tersimpan (`reg_ttv`) |
| poli | ttv | menunggu | antrean poli dibuat (`reg_antrean`) |
| poli | menunggu | diperiksa | dokter memanggil/mulai |
| poli | diperiksa | farmasi / lab | pemeriksaan disimpan; tagihan farmasi dibuat |
| poli | lab | farmasi / selesai | semua hasil lab terkunci dan tagihan lab lunas |
| poli | farmasi | lab / selesai | tagihan farmasi lunas; lab masih ada → `lab` |
| poli | (sebelum selesai) | batal | alasan wajib; data medis tidak dihapus |
| lab_mandiri | terdaftar | lab | pendaftaran lab selesai |
| lab_mandiri | lab | selesai | tagihan lab lunas |
| apotek_umum | terdaftar | farmasi | penjualan dibuat |
| apotek_umum | farmasi | selesai | tagihan lunas |
| semua | (sebelum selesai) | batal | alasan wajib |

- Status `kasir` tidak dipakai lagi (D42). Apotek dan lab memegang pembayaran masing-masing.
- `StatusKunjunganService::sinkron()` menghitung ulang status setelah tiap unit selesai. Untuk `poli`: bila masih ada lab yang belum terkunci/belum lunas → `lab`; selain itu bila tagihan farmasi ada dan belum lunas → `farmasi`; selain itu `selesai`. Untuk `lab_mandiri`: `selesai` setelah tagihan lab lunas. Untuk `apotek_umum`: `selesai` setelah tagihan farmasi lunas.
- Tagihan farmasi selalu dibuat untuk pasien poli setelah dokter menyimpan pemeriksaan, meskipun tidak ada resep (berisi biaya periksa).
- Perpindahan status HANYA lewat Service yang memvalidasi tabel di atas. Dilarang `update(['status' => ...])` langsung dari controller.
- `sinkron()` mengunci `reg_kunjungan`, lalu `lab_permintaan`, `erm_resep`, dan `bil_tagihan` terkait dengan `FOR UPDATE` agar membaca data terbaru (bukan snapshot lama transaksi pemanggil).
- Setiap perpindahan status mencatat baris `reg_kunjungan_riwayat_status` (status, waktu, pengguna). `waktu_datang` terisi saat dibuat, `waktu_mulai` saat `diperiksa`, `waktu_selesai` saat `selesai`.

## 2. Pasien & NIK
- Pencarian pasien oleh NIK memakai `nik_hash = HMAC-SHA256(nik, NIK_HMAC_KEY)`. `nik` disimpan terenkripsi (cast `encrypted`).
- NIK harus 16 digit angka; satu NIK = satu pasien (unique `nik_hash`). Jika NIK belum ada, perawat/petugas mendaftarkan pasien baru (data rekam medis dasar).
- `no_rekam_medis` unik, dibuat otomatis oleh `PendaftaranService` **[format: lihat pertanyaan terbuka]**.
- Peran `petugas_lab` boleh menambah pasien baru tetapi tidak mengubah identitas pasien yang sudah ada.
- Saat mendaftar kunjungan poli, petugas memilih poli dan dokter; `erm_pemeriksaan` kosong dibuat otomatis dengan dokter tersebut (D41). `PemeriksaanService::mulai` memakai baris itu, bukan membuat baris baru.

## 3. Antrean
- Satu penghitung per (poli, tanggal) di `reg_penghitung_antrean`; reset otomatis karena kunci memuat tanggal.
- `AntreanService::ambilNomor()`: transaksi → ambil/buat baris penghitung → `lockForUpdate()` → `nomor_terakhir + 1` → buat `reg_antrean` dengan `nomor_antrean = KODE-` + nomor 3 digit (`INT-001`).
- Unique index `(poli_id, tanggal, nomor_urut)` sebagai jaring pengaman terakhir.
- Kode: Penyakit Dalam `INT`, Gigi `GIG`, Saraf `SRF`, Lab `LAB`. Rujukan lab membuat antrean `LAB-xxx` baru pada kunjungan yang sama (satu kunjungan boleh punya >1 antrean).
- Status antrean: `menunggu → dipanggil → dilayani → selesai | batal`.
- `batal` boleh dari `menunggu`, `dipanggil`, atau `dilayani`. `selesai` dan `batal` terminal dan tidak dapat diubah lagi.
- `waktu_panggil` diisi saat `panggil`; `waktu_selesai` diisi saat `selesai` atau `batal`.
- Transisi di luar alur melempar `StatusAntreanTidakValidException`.

## 4. TTV
- Diisi perawat di loket pendaftaran, sebelum nomor antrean diterbitkan. Wajib untuk kunjungan poli: tekanan darah (sistolik/diastolik), nadi, frekuensi napas, suhu, berat badan, tinggi badan, saturasi oksigen, gula darah, dan skala nyeri (0-10). Satu TTV per kunjungan.
- Dokter dapat memperbarui TTV yang sama saat pemeriksaan; perubahan tercatat di `sys_log_aktivitas`.
- Lab mandiri: TTV opsional (Q7).

## 5. Rekam medis (ERM)
- Satu form ERM untuk poli penyakit dalam, dibuat kosong saat pendaftaran (D41). Form ini menggantikan form khusus penyakit dalam, odontogram, dan detail poli lain; tabel lama dibiarkan tidak dipakai.
- Header: identitas pasien, No. RM, tanggal lahir/umur, judul unit = nama poli. Tombol Riwayat Lab dan Riwayat Radiologi membuka modal berisi maksimal 10 permintaan terbaru per kategori dari lintas kunjungan pasien.
- Isi: `subjektif` (textarea Subjektif dan Objektif), TTV, `riwayat_kesehatan`, `objektif` (Pemeriksaan Fisik), diagnosis ICD-10, planning (lab, radiologi, e-resep, catatan di `rencana`), cara pulang (`pulang`, `dirujuk`, `kontrol_lagi` — disimpan di `reg_kunjungan.kode_cara_keluar`/`nama_cara_keluar` yang sudah ada), dan tanda tangan dokter pada cetakan.
- Diagnosis memakai pencarian ICD-10 (tanpa paket tambahan), bukan teks bebas: tepat satu `primer`, jumlah `sekunder` tidak dibatasi.
- Dokter hanya melihat/mengubah pemeriksaan yang ia buat sampai terkunci (Policy). Dokter lain boleh MELIHAT riwayat pasien (hak `lihat`).
- `erm_pemeriksaan.dikunci` diisi saat tagihan farmasi lunas. Pemeriksaan terkunci tidak bisa diubah/dihapus. Koreksi setelah terkunci: belum diputuskan (Q6).
- “Diagnosa Tindakan” tidak dipakai karena tindakan medis di luar cakupan.
- Perubahan data medis memancarkan event domain `afterCommit`; listener SATUSEHAT membuat `sts_sinkronisasi` + job (lihat `satusehat.md`).

## 6. e-Resep
- Status: `diterbitkan → divalidasi → diracik (jika ada racikan) → diserahkan | batal`.
- Perubahan/pembatalan (D56): dokter pemeriksa dapat mengganti seluruh item dan membatalkan resep (alasan wajib, disimpan di `catatan`) selama `diterbitkan` dan pemeriksaan belum dikunci. Apoteker dapat membatalkan validasi (`divalidasi → diterbitkan`, ditolak bila pemeriksaan sudah dikunci) atau membatalkan langsung dari `diterbitkan`/`divalidasi` dengan alasan. `diracik` dan `diserahkan` tidak dapat diubah/dibatalkan lewat jalur ini.
- Item `jenis = reguler` wajib `obat_id`; item `racikan` wajib punya bahan di `erm_resep_racikan_bahan` (bisa disalin dari template `mtr_racikan`).
- Validasi apoteker memeriksa ketersediaan stok (hanya batch belum kedaluwarsa).
- Item wajib memuat frekuensi terstruktur (`frekuensi`, `periode`, `satuan_periode`, `kode_rute`, `lama_hari`); `dosis` dan `satuan_dosis` opsional (D58) — bila salah satunya kosong, bagian dosis tidak ikut masuk `aturan_pakai`. `aturan_pakai` teks tetap disimpan untuk tampilan.
- Harga dan subtotal TIDAK ditampilkan saat dokter meresepkan. `harga_satuan` dan `biaya_jasa_racik` ditetapkan saat penyerahan (D36, D47); harga dihitung dari HNA batch + PPN faktur dan margin obat saat itu.
- Stok tersedia ditampilkan hanya-baca di form dokter (jumlah batch belum kedaluwarsa); stok tidak dipotong sampai apoteker menyerahkan.
- Copy riwayat e-resep menyalin item dari resep kunjungan sebelumnya ke resep baru; paket obat ditunda.
- KFA tidak menjadi prasyarat SATUSEHAT (D33); obat tanpa KFA tetap bisa diresepkan dan diserahkan.

## 7. Laboratorium
- **Rujukan**: `erm_rujukan_lab` → otomatis membuat `lab_permintaan` (`sumber = rujukan`) + antrean `LAB-xxx`.
- **Mandiri**: petugas lab mendaftarkan pasien lewat layanan pendaftaran bersama (cari NIK atau daftar baru) → kunjungan `lab_mandiri` → antrean `LAB-xxx` → `lab_permintaan` (`sumber = mandiri`).
- **Dokter lab (`lab_permintaan.dokter_id`)**: dipilih petugas lab dari daftar semua dokter aktif (dokter berpoli LAB diurutkan paling atas). Mandiri: wajib saat pendaftaran. Rujukan: wajib sebelum hasil dikunci. Dokter perujuk berbeda dan tetap di `erm_rujukan_lab.dokter_id`.
- **Kategori**: `mtr_pemeriksaan_lab.kategori` = `lab` atau `radiologi`. Laporan keuangan memisahkan keduanya.
- Rujukan dari dokter dibuat lewat modal di form ERM: identitas pasien/dokter/tanggal, catatan dokter, pilihan dikelompokkan Lab/Radiologi; tidak ada kelas/ruangan.
- Hasil per parameter (`lab_hasil`) menyimpan snapshot satuan & nilai rujukan, penanda otomatis (normal/rendah/tinggi) dari batas min/max.
- Kunci hasil (`dikunci = 1`) dilakukan saat verifikasi petugas/dokter lab, SEBELUM pembayaran (D40). Setelah dikunci tidak bisa diubah.
- Tagihan lab dibuat setelah semua hasil terkunci, dengan `bil_tagihan.jenis = lab`; satu tagihan lab per kunjungan. Pasien membayar di kasir lab, bukan di apotek. Kunjungan `selesai` setelah tagihan lab lunas.
- Pengambilan spesimen dicatat di `lab_spesimen` (jenis dari `mtr_pemeriksaan_lab.kode_spesimen`, waktu, petugas) sebelum hasil diinput; `lab_permintaan_detail.spesimen_id` terisi. Permintaan dipecah menjadi **satu baris detail per kode pemeriksaan**.
- Status spesimen: `menunggu_diambil → diambil → diterima | ditolak`. Hasil hanya boleh diinput setelah status `diterima`; `ditolak` wajib mengisi `catatan`.

## 8. Apotek & inventaris

### 8.1 Model stok
- Stok hanya ada di **apotek**; tidak ada gudang, permintaan, atau distribusi antar-lokasi (D34).
- Stok disimpan **per batch** (`apt_stok_batch`: obat + nomor bets + tanggal kedaluwarsa + harga beli/HNA + `jumlah_sisa`).
- Harga jual bukan atribut stok. Harga jual dibentuk saat obat keluar (§8.5/§8.6) dari HNA batch + PPN faktur dan `mtr_obat.margin_persen` (D47).
- Setiap perubahan stok = satu baris di `apt_mutasi_stok` (buku besar): jenis, jumlah (+ masuk / − keluar), `saldo_setelah` (saldo batch), referensi sumber.
- **Invarian**: untuk setiap batch, `jumlah_sisa == SUM(apt_mutasi_stok.jumlah)`. Stok obat = jumlah `jumlah_sisa` batch yang belum kedaluwarsa.
- `jumlah_sisa` TIDAK PERNAH diubah langsung; hanya `StokService`.
- Semua kuantitas obat memakai presisi 3 desimal (D57): kolom jumlah di tabel apotek/erm_resep_item, `mtr_obat.stok_minimum`, dan seluruh hitung kuantitas di service. Uang tetap 2 desimal. Bahan racikan di bawah 0,01 satuan tidak lagi terpotong diam-diam.

### 8.2 Pengeluaran FEFO (`StokService::kurangi`)
```
DB::transaction:
  batch = apt_stok_batch WHERE obat_id=? AND jumlah_sisa>0 AND tanggal_kedaluwarsa >= today
          ORDER BY tanggal_kedaluwarsa ASC, id ASC  FOR UPDATE
  ambil dari batch pertama sampai jumlah terpenuhi (boleh lintas batch)
  jika total batch < diminta -> lempar StokTidakCukupException (tidak ada perubahan sama sekali)
  tiap batch: jumlah_sisa -= ambil; insert apt_mutasi_stok (jumlah negatif, saldo_setelah, referensi)
  kembalikan daftar [batch_id => jumlah] untuk dicatat di apt_pengeluaran_resep / detail penjualan
```
Batch kedaluwarsa tidak pernah dikeluarkan; ditangani lewat retur supplier atau opname minus.

### 8.3 Obat masuk
Satu faktur (`apt_penerimaan`: no faktur, supplier, tanggal faktur, tanggal terima, `tanggal_jatuh_tempo` nullable, `no_po_sp` nullable, `ppn_persen` nullable) berisi detail (obat, **nomor bets, tanggal kedaluwarsa, jumlah, harga beli/HNA**, snapshot diskon). Setiap detail membuat `apt_stok_batch` + mutasi `penerimaan`. Supplier/obat nonaktif ditolak; baris duplikat `(obat, nomor bets, ED)` dalam satu faktur ditolak; `tanggal_terima >= tanggal_faktur`; jumlah maks. 3 desimal dan uang maks. 2 desimal divalidasi di server.

ED per baris punya tiga mode: tanggal spesifik; Bulan–Tahun (disimpan sebagai hari terakhir bulan itu); kosong (= `tanggal_faktur` + 5 tahun). Hasil normalisasi yang sudah lewat hari ini ditolak.

Keunikan `(supplier_id, no_faktur)` hanya berlaku untuk faktur berstatus `aktif`, dicek service dalam kunci baris supplier (unique DB dihapus, D59).

`total` faktur (= total tagihan ke supplier) dihitung server-side (D59): `line_gross` per baris dibulatkan half-up, dikurangi diskon item (% dari `line_gross` atau nominal Rupiah; snapshot `diskon_persen`/`diskon_rupiah` per detail) dan diskon faktur (% dari subtotal setelah diskon item atau nominal) menjadi DPP; `ppn_nominal = DPP × ppn_persen/100` (kosong = 0, HNA sudah termasuk PPN); `total = DPP + ppn_nominal + materai + koreksi`. Materai (≥ 0) dan koreksi (boleh negatif) berada di luar DPP. Diskon yang melebihi dasarnya atau total negatif ditolak. Diskon hanya mengurangi total yang dibayar ke supplier — HNA batch tetap gross, sehingga harga jual dan HPP tetap berbasis harga sebelum diskon.

Faktur yang sudah dibuat tidak diedit atau dihapus. **Pembatalan terbatas** (D59) hanya bila semua batch masih utuh (`jumlah_sisa == jumlah_masuk`, tanpa referensi pengeluaran/penjualan umum/retur pasien/opname/retur supplier selain batal) dan tidak ada pembayaran aktif; alasan wajib; stok dibalik lewat mutasi `batal_penerimaan`; nomor faktur yang sama bisa diinput ulang setelahnya. Di luar itu koreksi lewat retur supplier atau opname.

**Tagihan supplier.** Pembayaran dicatat di `apt_pembayaran_supplier` per faktur: boleh sebagian, tidak boleh melebihi sisa, tanggal bayar tidak di masa depan dan tidak mendahului `tanggal_faktur`, metode dari `mtr_metode_bayar`. Sisa = `total − Σ pembayaran aktif − kredit retur diterima`; status diturunkan (`belum_bayar`/`sebagian`/`lunas`) dengan tanda lewat jatuh tempo bila `tanggal_jatuh_tempo` sudah lewat dan sisa > 0. Pembayaran tidak diedit; pembatalan memakai alasan dan barisnya berstatus `batal` (tidak dihitung ke sisa). Retur berstatus `diterima_supplier` mengkreditkan tagihan faktur asal sebesar porsi net baris yang diretur (setelah diskon item dan alokasi proporsional diskon faktur) ditambah PPN atasnya (D60); kredit diakui hanya saat itu, tidak bisa dibatalkan, dan sisa boleh negatif bila kredit melebihi pembayaran.

Penerimaan **tidak menghitung harga jual** dan `apt_stok_batch` tidak menyimpan harga jual. Batch hanya menyimpan HNA; harga jual dibentuk saat obat keluar (§8.5/§8.6, D47). `ppn_persen` kosong berarti HNA sudah termasuk PPN. Mengubah margin tidak mengubah faktur, batch, atau transaksi lama.

### 8.4 Retur
- **Ke supplier**: alasan `rusak | cacat | mendekati_kedaluwarsa | kedaluwarsa | lainnya`; melacak `penerimaan_id` (faktur asal); mengurangi batch (mutasi `retur_supplier`, negatif); tidak boleh melebihi `jumlah_sisa`. Faktur berstatus `batal` tidak dapat menjadi dasar retur baru. Saat berstatus `diterima_supplier`, retur mengkreditkan tagihan faktur asal (D60).
- **Dari pasien**: hanya jika `sys_pengaturan.retur_pasien_diizinkan = 1`; obat belum dibuka/rusak; stok kembali ke **batch asal** (mutasi `retur_pasien`, positif) dan tagihan disesuaikan. Perlu persetujuan (`disetujui_oleh`).

### 8.5 Racikan
- Apoteker memilih bahan dari inventaris (atau dari template `mtr_racikan`); data bahan di `erm_resep_racikan_bahan`.
- Saat resep dikonfirmasi **selesai diracik**: untuk SETIAP bahan panggil `StokService::kurangi` dalam SATU transaksi (semua bahan terpotong atau tidak ada yang terpotong). Jenis mutasi `racikan`. Harga jual tiap batch terpakai dihitung saat itu, bukan dari harga tersimpan di batch.
- Harga jual per batch = `HNA batch × (1 + ppn_persen/100) × (1 + margin_persen obat)`; `ppn_persen` kosong berarti HNA sudah termasuk PPN (faktor PPN = 1). Margin diambil dari `mtr_obat.margin_persen` (D47). Margin kosong menolak seluruh penyerahan, bukan dianggap 0%. Hasil disnapshot ke `apt_pengeluaran_resep.harga_jual_satuan`; harga item disnapshot ke `erm_resep_item.harga_satuan`.
- **Subtotal obat selalu dari batch**: Σ(`jumlah` batch × harga jual batch). `erm_resep_item.harga_satuan` = subtotal ÷ `jumlah` item (rata-rata tertimbang, 2 desimal; untuk racikan ÷ jumlah bungkus, tanpa jasa racik) dan hanya untuk tampilan. Jangan menagih ulang `harga_satuan × jumlah`; selisih pembulatan mengikuti subtotal batch.
- **Jasa racik = biaya flat per item racikan** dari `sys_pengaturan.biaya_jasa_racik`, disnapshot ke `erm_resep_item.biaya_jasa_racik` (tidak dikalikan jumlah bungkus/kapsul).
- Harga obat racikan = Σ(jumlah bahan × harga jual saat penyerahan). Item racikan **tidak** dikenakan embalase.
- Item reguler dikenakan embalase per item dari `sys_pengaturan.embalase`, dan harga obat = Σ(jumlah × harga jual saat penyerahan).

### 8.6 Penjualan umum
Tanpa resep, untuk umum. Membuat kunjungan `apotek_umum` (opsional pasien) atau penjualan tanpa kunjungan, memotong stok FEFO (mutasi `penjualan_umum`), lalu tagihan `jenis = farmasi`. Harga jual dihitung saat penjualan dengan rumus §8.5 dan disnapshot ke `apt_penjualan_umum_detail.harga_satuan`; margin kosong menolak transaksi. Detail penjualan **satu baris per batch**, sehingga `subtotal = jumlah × harga_satuan` per baris dan tidak perlu rata-rata. Pembeli umum hanya membayar harga jual obat; tanpa biaya periksa, embalase, jasa racik, uang kopi, atau simpanan.

### 8.7 Stock opname
Header `apt_opname` (`draf | final | batal`), detail per batch: `stok_sistem`, `stok_fisik`, `selisih = fisik − sistem`. Hanya satu draf aktif dalam satu waktu. Saat **final**: untuk selisih ≠ 0 buat mutasi `opname_plus/opname_minus`, set `jumlah_sisa = stok_fisik`, isi `difinalkan_pada`. Setelah final tidak bisa diubah. Draf dapat dibatalkan; status batal tidak mengubah stok dan tidak dapat difinalkan.

### 8.8 Pengaturan apotek
- `sys_pengaturan` menyimpan `embalase`, `uang_kopi`, `simpanan_default`, dan `biaya_jasa_racik`. Margin obat TIDAK di sini; sumbernya `mtr_obat.margin_persen` (D47). `margin_*` lama tidak dibaca lagi.
- `batas_peringatan_kedaluwarsa_hari` (default 90) dipakai filter dan banner mendekati kedaluwarsa (D48).
- Perubahan pengaturan atau margin hanya berlaku untuk transaksi berikutnya; baris transaksi dan tagihan yang sudah ada tidak berubah.

## 9. Billing / kasir

### 9.1 Dua tagihan per kunjungan
- `bil_tagihan.jenis = farmasi` untuk pasien poli (dan penjualan umum) dan `jenis = lab` untuk lab. Unik `(kunjungan_id, jenis)`.
- Tagihan farmasi pasien poli berisi: biaya periksa (`konsultasi`), obat, embalase, jasa racik, uang kopi, simpanan.
- Tagihan lab berisi tarif pemeriksaan dari `lab_permintaan_detail` saat hasil dikunci.
- Penjualan umum memakai tagihan `farmasi` dengan komponen `obat` saja.
- Detail memakai `referensi_tipe/id` agar pembentukan ulang tidak menggandakan baris (`updateOrCreate`).
- Tagihan lab yang belum lunas mengikuti permintaan lab: baris `lab` dari permintaan yang dibatalkan dihapus saat tagihan disusun ulang. Bila semua permintaan kunjungan dibatalkan, tagihan lab yang belum lunas dihapus beserta rinciannya. Tagihan lunas tidak diubah (`DataTerkunciException`).

### 9.2 Komponen tagihan farmasi
- `konsultasi` ← `erm_pemeriksaan.tarif_konsultasi` (snapshot; default `mtr_dokter.tarif_konsultasi`, dokter boleh mengubah untuk kunjungan itu). Selalu ada untuk pasien poli, termasuk tanpa resep.
- `obat` ← item resep/penjualan dengan harga jual yang dihitung saat penyerahan/penjualan (D47) dan disnapshot ke baris transaksi. Subtotal komponen obat = Σ baris batch (`apt_pengeluaran_resep` / `apt_penjualan_umum_detail`), bukan `harga_satuan` item × jumlah.
- `embalase` ← `sys_pengaturan.embalase` × jumlah item reguler.
- `jasa_racik` ← `sys_pengaturan.biaya_jasa_racik` × jumlah item racikan.
- `uang_kopi` ← `sys_pengaturan.uang_kopi`, sekali per transaksi.
- `simpanan` ← nilai yang diisi kasir, default `sys_pengaturan.simpanan_default`, sekali per transaksi.
- Uang kopi dan simpanan masuk pemasukan apotek, bukan pendapatan dokter.

### 9.3 Pembayaran
- `subtotal = Σ detail.subtotal`; `total = subtotal − diskon`. Diskon tidak ditampilkan di UI (D43) tetapi kolomnya tetap ada.
- Tunai atau transfer. Transfer wajib `nama_bank` dan `nama_pengirim`; `no_referensi` = ID transfer opsional.
- Metode bayar dianggap transfer bila `nama` mengandung kata `transfer` (tanpa membedakan huruf besar/kecil); metode lain dihitung tunai di rekap shift dan setoran dokter.
- Pembayaran hanya boleh saat kasir punya shift terbuka (D38). Setiap pembayaran menyimpan `shift_id` dan `kasir_id`.
- Pembayaran tagihan farmasi kunjungan poli ditolak selama masih ada resep berstatus di luar `diserahkan`/`batal` (D56); tagihan lab dan penjualan umum tidak terpengaruh. Pembuatan resep mengunci baris pemeriksaan yang sama dan ditolak bila pemeriksaan sudah dikunci atau tagihan farmasi sudah pernah dibayar, agar resep tidak tercipta di celah transaksi pembayaran.
- Tagihan `lunas` ketika Σ pembayaran ≥ total. Pembayaran pada tagihan lunas ditolak.

### 9.4 Penguncian dan status
- Tagihan farmasi lunas → `erm_pemeriksaan.dikunci = 1` dan `dikunci_pada` terisi, lalu `StatusKunjunganService::sinkron`.
- Hasil lab sudah terkunci saat verifikasi (D40); pembayaran lab tidak mengubah data medis.
- Kunjungan `selesai` bila tagihan farmasi lunas (atau tidak ada) dan tagihan lab lunas (atau tidak ada).

### 9.5 Shift dan setoran dokter
- `bil_shift` dibuka/ditutup manual per akun. Satu akun maksimal satu shift terbuka (ditegakkan Service + lock).
- Shift yang lupa ditutup tidak memblokir kasir lain; muncul di dasbor dan dapat ditutup paksa admin dengan alasan.
- Setoran dokter dicatat di `bil_setoran_dokter` per dokter per shift. Jumlahnya = Σ detail `konsultasi` pada tagihan farmasi yang lunas di shift itu, apa pun metode bayar pasien.
- Setoran punya metode `tunai`/`transfer`, referensi bila transfer, dan rincian porsi tunai/transfer. Default tunai.

### 9.6 Pembatalan tagihan
- Hanya tagihan `belum_bayar` tanpa pembayaran yang dapat dibatalkan. Tagihan `lunas` atau yang sudah menerima pembayaran ditolak.
- Pembatalan final: status `batal` dan alasan wajib dicatat di `sys_log_aktivitas`. Tidak ada pembukaan kembali.
- Stok tidak kembali. Obat yang kembali secara fisik diproses lewat retur pasien lebih dulu; retur ditolak untuk tagihan batal.
- Tagihan batal tidak dapat dibayar atau disusun ulang, dan tidak menahan status kunjungan menjadi `selesai`.
- Pembatalan tagihan penjualan umum ikut menandai `apt_penjualan_umum.status = 'batal'`.
- Di laporan penjualan apotek, tagihan batal keluar dari penjualan neto dan ditampilkan sebagai baris "dibatalkan".

## 10. Invarian yang WAJIB punya tes otomatis
1. Nomor antrean unik per (poli, tanggal) di bawah beban konkuren; reset di hari berikutnya.
2. Per batch: `jumlah_sisa = Σ mutasi`; `jumlah_sisa ≥ 0`.
3. FEFO: batch berkedaluwarsa paling dekat habis lebih dulu; batch kedaluwarsa tidak pernah keluar.
4. Racikan atomik: gagal satu bahan → tidak ada stok yang berubah.
5. Satu kunjungan punya maksimal satu tagihan farmasi dan satu tagihan lab; `total = Σ detail − diskon`.
6. Harga jual = `HNA batch × (1 + ppn_persen/100) × (1 + margin_persen obat)` dihitung saat penyerahan/penjualan, bukan saat penerimaan; margin kosong menolak transaksi; perubahan margin tidak mengubah transaksi lama.
7. Embalase hanya untuk item reguler; uang kopi dan simpanan tepat satu baris per tagihan farmasi.
8. Data terkunci tidak dapat diubah lewat Service, controller, maupun API.
9. Perpindahan status kunjungan hanya yang sah (§1); `selesai` menunggu kedua tagihan lunas.
10. Maksimal satu shift terbuka per akun; pembayaran ditolak tanpa shift terbuka.
11. Setoran dokter = Σ `konsultasi` tagihan farmasi lunas pada shift itu; tidak dipengaruhi metode bayar pasien.
12. Izin: peran tanpa hak `tambah` mendapat 403 pada `store`, dst.

## 11. Event SATUSEHAT
- Daftar event domain tetap pada D14; event dipancarkan hanya setelah transaksi commit.
- Sesuai D33, listener SATUSEHAT hanya membuat `sts_sinkronisasi` untuk Encounter, Condition (diagnosis, D51), Observation (TTV dan hasil lab), ServiceRequest, Specimen, dan Composition.
- `ResepDiterbitkan` dan `ResepDiserahkan` tetap event domain untuk kebutuhan internal, tetapi tidak memicu sinkronisasi SATUSEHAT selama MedicationRequest/MedicationDispense di luar cakupan.
- `PemeriksaanSelesai` memperbarui Encounter menjadi `finished` dan Condition diagnosis dikirim lebih dulu (D51).
