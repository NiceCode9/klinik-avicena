# Database — SIM Klinik Avicena

- **62 tabel** (56 tabel dasar + 4 tabel migration pemetaan SATUSEHAT + 2 tabel shift/setoran), MySQL 8, InnoDB, `utf8mb4_unicode_ci`.
- Sumber kebenaran: folder `database/migrations/` (snapshot awal di `docs/schema.sql`; ERD & daftar di bawah dihasilkan dari snapshot itu — periksa migration jika ada perbedaan).
- Konvensi: prefix modul + nama Indonesia; `created_at/updated_at/deleted_at` standar Laravel; `deleted_at` hanya master & `sys_pengguna`.
- Kolom lengkap: lihat `docs/schema.sql` atau migration. Dokumen ini fokus pada peta, relasi, dan aturan.

## Prefix ↔ namespace model
| Prefix | Namespace | Jumlah tabel |
|---|---|---|
| `sys_` | `App\Models\Sys` | 6 |
| `mtr_` | `App\Models\Master` | 16 |
| `reg_` | `App\Models\Registrasi` | 5 |
| `erm_` | `App\Models\Erm` | 11 |
| `lab_` | `App\Models\Lab` | 4 |
| `apt_` | `App\Models\Apotek` | 13 |
| `bil_` | `App\Models\Billing` | 5 |
| `sts_` | `App\Models\SatuSehat` | 2 |

> Catatan: tabel `sys_pengguna` memakai model `App\Models\User` (extends `Authenticatable`, atribut `#[Table('sys_pengguna')]`), bukan `App\Models\Sys\Pengguna` (lihat `decisions.md` D21).

## Peta relasi per modul
Panah: induk ||--o{ anak (satu-ke-banyak); `||--o|` = satu-ke-satu. Tabel modul lain yang dirujuk ikut tampil tanpa atribut.

### sys_ — Sys
Pengguna, peran, menu, hak akses, log aktivitas, dan pengaturan sistem. `sys_menu` disinkron dari `config/menu.php`; `sys_hak_akses` = peran × menu × (lihat/tambah/ubah/hapus).

```mermaid
erDiagram
  sys_peran ||--o{ sys_pengguna : "peran_id"
  mtr_dokter ||--o{ sys_pengguna : "dokter_id"
  sys_menu ||--o{ sys_menu : "induk_id"
  sys_peran ||--o{ sys_hak_akses : "peran_id"
  sys_menu ||--o{ sys_hak_akses : "menu_id"
  sys_pengguna ||--o{ sys_log_aktivitas : "pengguna_id"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `sys_peran` | — | (nama) |
| `sys_pengguna` | `peran_id`→`sys_peran`, `dokter_id`→`mtr_dokter` | (username); (email) |
| `sys_menu` | `induk_id`→`sys_menu` | (kode) |
| `sys_hak_akses` | `peran_id`→`sys_peran`, `menu_id`→`sys_menu` | (peran_id, menu_id) |
| `sys_log_aktivitas` | `pengguna_id`→`sys_pengguna` | — |
| `sys_pengaturan` | — | (kunci) |

### mtr_ — Master
Data master: organization SATUSEHAT, pasien, poli, dokter, ICD-10, tindakan, obat (+kategori, satuan, margin), supplier, pemeriksaan & parameter lab, template racikan, metode bayar. `mtr_pasien.nik` terenkripsi, `nik_hash` untuk pencarian.

```mermaid
erDiagram
  mtr_poli ||--o{ mtr_dokter : "poli_id"
  mtr_poli ||--o{ mtr_tindakan : "poli_id"
  mtr_kategori_obat ||--o{ mtr_obat : "kategori_obat_id"
  mtr_satuan ||--o{ mtr_obat : "satuan_id"
  mtr_pemeriksaan_lab ||--o{ mtr_pemeriksaan_lab_parameter : "pemeriksaan_lab_id"
  mtr_parameter_lab ||--o{ mtr_pemeriksaan_lab_parameter : "parameter_lab_id"
  mtr_racikan ||--o{ mtr_racikan_bahan : "racikan_id"
  mtr_obat ||--o{ mtr_racikan_bahan : "obat_id"
  mtr_satuan ||--o{ mtr_racikan_bahan : "satuan_id"
  sys_pengguna ||--o{ mtr_nakes : "pengguna_id"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `mtr_organization` | — | (ihs_id) |
| `mtr_poli` | — | (kode) |
| `mtr_dokter` | `poli_id`→`mtr_poli` | — |
| `mtr_pasien` | — | (no_rekam_medis); (nik_hash) |
| `mtr_icd10` | — | (kode) |
| `mtr_tindakan` | `poli_id`→`mtr_poli` | (kode) |
| `mtr_kategori_obat` | — | (nama) |
| `mtr_satuan` | — | (nama) |
| `mtr_obat` | `kategori_obat_id`→`mtr_kategori_obat`, `satuan_id`→`mtr_satuan` | (kode) |
| `mtr_supplier` | — | — |
| `mtr_pemeriksaan_lab` | — | (kode) |
| `mtr_parameter_lab` | — | — |
| `mtr_pemeriksaan_lab_parameter` | `pemeriksaan_lab_id`→`mtr_pemeriksaan_lab`, `parameter_lab_id`→`mtr_parameter_lab` | (pemeriksaan_lab_id, parameter_lab_id) |
| `mtr_loinc_lab` | — | (code) |
| `mtr_snomed` | — | (concept_id, term) |
| `mtr_racikan` | — | — |
| `mtr_racikan_bahan` | `racikan_id`→`mtr_racikan`, `obat_id`→`mtr_obat`, `satuan_id`→`mtr_satuan` | (racikan_id, obat_id) |
| `mtr_metode_bayar` | — | (nama) |
| `mtr_nakes` | `pengguna_id`→`sys_pengguna` | (nik_hash); (pengguna_id) |
| `mtr_lokasi` | — | (kode) |

### reg_ — Registrasi
Kunjungan, TTV, antrean per poli, dan penghitung nomor antrean harian. `reg_kunjungan` adalah poros: hampir semua tabel transaksi bergantung padanya.

```mermaid
erDiagram
  mtr_pasien ||--o{ reg_kunjungan : "pasien_id"
  sys_pengguna ||--o{ reg_kunjungan : "dibuat_oleh"
  reg_kunjungan ||--o| reg_ttv : "kunjungan_id"
  sys_pengguna ||--o{ reg_ttv : "perawat_id"
  mtr_poli ||--o{ reg_penghitung_antrean : "poli_id"
  reg_kunjungan ||--o{ reg_antrean : "kunjungan_id"
  mtr_poli ||--o{ reg_antrean : "poli_id"
  reg_kunjungan ||--o{ reg_kunjungan_riwayat_status : "kunjungan_id"
  sys_pengguna ||--o{ reg_kunjungan_riwayat_status : "dibuat_oleh"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `reg_kunjungan` | `pasien_id`→`mtr_pasien`, `dibuat_oleh`→`sys_pengguna` | (no_kunjungan) |
| `reg_ttv` | `kunjungan_id`→`reg_kunjungan`, `perawat_id`→`sys_pengguna` | (kunjungan_id) |
| `reg_penghitung_antrean` | `poli_id`→`mtr_poli` | (poli_id, tanggal) |
| `reg_antrean` | `kunjungan_id`→`reg_kunjungan`, `poli_id`→`mtr_poli` | (poli_id, tanggal, nomor_urut) |
| `reg_kunjungan_riwayat_status` | `kunjungan_id`→`reg_kunjungan`, `dibuat_oleh`→`sys_pengguna` | — |

### erm_ — Erm
Pemeriksaan SOAP, diagnosis ICD-10, form khusus (penyakit dalam, saraf), odontogram, tindakan, e-resep (+item & bahan racikan), rujukan lab. Sejak D41 hanya form penyakit dalam yang dipakai; tabel `erm_detail_penyakit_dalam`, `erm_detail_saraf`, `erm_odontogram`, dan `erm_tindakan` dibiarkan tidak dipakai (tidak dihapus).

```mermaid
erDiagram
  reg_kunjungan ||--o{ erm_pemeriksaan : "kunjungan_id"
  reg_antrean ||--o{ erm_pemeriksaan : "antrean_id"
  mtr_poli ||--o{ erm_pemeriksaan : "poli_id"
  mtr_dokter ||--o{ erm_pemeriksaan : "dokter_id"
  erm_pemeriksaan ||--o{ erm_diagnosis : "pemeriksaan_id"
  mtr_icd10 ||--o{ erm_diagnosis : "icd10_id"
  erm_pemeriksaan ||--o| erm_detail_penyakit_dalam : "pemeriksaan_id"
  erm_pemeriksaan ||--o| erm_detail_saraf : "pemeriksaan_id"
  erm_pemeriksaan ||--o{ erm_odontogram : "pemeriksaan_id"
  erm_pemeriksaan ||--o{ erm_tindakan : "pemeriksaan_id"
  mtr_tindakan ||--o{ erm_tindakan : "tindakan_id"
  erm_pemeriksaan ||--o{ erm_resep : "pemeriksaan_id"
  mtr_dokter ||--o{ erm_resep : "dokter_id"
  sys_pengguna ||--o{ erm_resep : "apoteker_id"
  erm_resep ||--o{ erm_resep_item : "resep_id"
  mtr_obat ||--o{ erm_resep_item : "obat_id"
  mtr_racikan ||--o{ erm_resep_item : "racikan_id"
  erm_resep_item ||--o{ erm_resep_racikan_bahan : "resep_item_id"
  mtr_obat ||--o{ erm_resep_racikan_bahan : "obat_id"
  mtr_satuan ||--o{ erm_resep_racikan_bahan : "satuan_id"
  erm_pemeriksaan ||--o{ erm_rujukan_lab : "pemeriksaan_id"
  mtr_dokter ||--o{ erm_rujukan_lab : "dokter_id"
  erm_rujukan_lab ||--o{ erm_rujukan_lab_detail : "rujukan_lab_id"
  mtr_pemeriksaan_lab ||--o{ erm_rujukan_lab_detail : "pemeriksaan_lab_id"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `erm_pemeriksaan` | `kunjungan_id`→`reg_kunjungan`, `antrean_id`→`reg_antrean`, `poli_id`→`mtr_poli`, `dokter_id`→`mtr_dokter` | — |
| `erm_diagnosis` | `pemeriksaan_id`→`erm_pemeriksaan`, `icd10_id`→`mtr_icd10` | — |
| `erm_detail_penyakit_dalam` | `pemeriksaan_id`→`erm_pemeriksaan` | (pemeriksaan_id) |
| `erm_detail_saraf` | `pemeriksaan_id`→`erm_pemeriksaan` | (pemeriksaan_id) |
| `erm_odontogram` | `pemeriksaan_id`→`erm_pemeriksaan` | — |
| `erm_tindakan` | `pemeriksaan_id`→`erm_pemeriksaan`, `tindakan_id`→`mtr_tindakan` | — |
| `erm_resep` | `pemeriksaan_id`→`erm_pemeriksaan`, `dokter_id`→`mtr_dokter`, `apoteker_id`→`sys_pengguna` | (no_resep) |
| `erm_resep_item` | `resep_id`→`erm_resep`, `obat_id`→`mtr_obat`, `racikan_id`→`mtr_racikan` | — |
| `erm_resep_racikan_bahan` | `resep_item_id`→`erm_resep_item`, `obat_id`→`mtr_obat`, `satuan_id`→`mtr_satuan` | — |
| `erm_rujukan_lab` | `pemeriksaan_id`→`erm_pemeriksaan`, `dokter_id`→`mtr_dokter` | — |
| `erm_rujukan_lab_detail` | `rujukan_lab_id`→`erm_rujukan_lab`, `pemeriksaan_lab_id`→`mtr_pemeriksaan_lab` | (rujukan_lab_id, pemeriksaan_lab_id) |

### lab_ — Lab
Permintaan lab (rujukan/mandiri, dokter lab penanggung jawab), detail pemeriksaan, dan hasil per parameter. Hasil dikunci saat verifikasi, lalu tagihan lab dibuat dan dibayar di kasir lab (D40).

```mermaid
erDiagram
  reg_kunjungan ||--o{ lab_permintaan : "kunjungan_id"
  reg_antrean ||--o{ lab_permintaan : "antrean_id"
  erm_rujukan_lab ||--o{ lab_permintaan : "rujukan_lab_id"
  mtr_dokter ||--o{ lab_permintaan : "dokter_id"
  sys_pengguna ||--o{ lab_permintaan : "petugas_id"
  lab_permintaan ||--o{ lab_permintaan_detail : "permintaan_id"
  mtr_pemeriksaan_lab ||--o{ lab_permintaan_detail : "pemeriksaan_lab_id"
  lab_permintaan_detail ||--o{ lab_hasil : "permintaan_detail_id"
  mtr_parameter_lab ||--o{ lab_hasil : "parameter_lab_id"
  sys_pengguna ||--o{ lab_hasil : "diinput_oleh"
  lab_permintaan ||--o{ lab_spesimen : "permintaan_id"
  sys_pengguna ||--o{ lab_spesimen : "diambil_oleh"
  lab_spesimen ||--o{ lab_permintaan_detail : "spesimen_id"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `lab_permintaan` | `kunjungan_id`→`reg_kunjungan`, `antrean_id`→`reg_antrean`, `rujukan_lab_id`→`erm_rujukan_lab`, `dokter_id`→`mtr_dokter`, `petugas_id`→`sys_pengguna` | (no_permintaan) |
| `lab_permintaan_detail` | `permintaan_id`→`lab_permintaan`, `pemeriksaan_lab_id`→`mtr_pemeriksaan_lab` | (permintaan_id, pemeriksaan_lab_id) |
| `lab_hasil` | `permintaan_detail_id`→`lab_permintaan_detail`, `parameter_lab_id`→`mtr_parameter_lab`, `diinput_oleh`→`sys_pengguna` | (permintaan_detail_id, parameter_lab_id) |
| `lab_spesimen` | `permintaan_id`→`lab_permintaan`, `diambil_oleh`→`sys_pengguna` | — |

### apt_ — Apotek
Satu lokasi stok (apotek). Obat masuk (faktur/bets/kedaluwarsa/PPN), stok per batch dengan HNA, buku besar mutasi stok, pengeluaran resep (harga jual dihitung saat serah dan disnapshot per batch), penjualan umum, retur supplier/pasien, stock opname.

```mermaid
erDiagram
  mtr_supplier ||--o{ apt_penerimaan : "supplier_id"
  sys_pengguna ||--o{ apt_penerimaan : "penerima_id"
  apt_penerimaan ||--o{ apt_penerimaan_detail : "penerimaan_id"
  mtr_obat ||--o{ apt_penerimaan_detail : "obat_id"
  mtr_obat ||--o{ apt_stok_batch : "obat_id"
  apt_penerimaan_detail ||--o{ apt_stok_batch : "penerimaan_detail_id"
  apt_stok_batch ||--o{ apt_mutasi_stok : "stok_batch_id"
  mtr_obat ||--o{ apt_mutasi_stok : "obat_id"
  sys_pengguna ||--o{ apt_mutasi_stok : "dibuat_oleh"
  erm_resep_item ||--o{ apt_pengeluaran_resep : "resep_item_id"
  mtr_obat ||--o{ apt_pengeluaran_resep : "obat_id"
  apt_stok_batch ||--o{ apt_pengeluaran_resep : "stok_batch_id"
  reg_kunjungan ||--o{ apt_penjualan_umum : "kunjungan_id"
  mtr_pasien ||--o{ apt_penjualan_umum : "pasien_id"
  sys_pengguna ||--o{ apt_penjualan_umum : "petugas_id"
  apt_penjualan_umum ||--o{ apt_penjualan_umum_detail : "penjualan_id"
  mtr_obat ||--o{ apt_penjualan_umum_detail : "obat_id"
  apt_stok_batch ||--o{ apt_penjualan_umum_detail : "stok_batch_id"
  mtr_supplier ||--o{ apt_retur_supplier : "supplier_id"
  apt_penerimaan ||--o{ apt_retur_supplier : "penerimaan_id"
  sys_pengguna ||--o{ apt_retur_supplier : "petugas_id"
  apt_retur_supplier ||--o{ apt_retur_supplier_detail : "retur_id"
  apt_stok_batch ||--o{ apt_retur_supplier_detail : "stok_batch_id"
  mtr_pasien ||--o{ apt_retur_pasien : "pasien_id"
  erm_resep ||--o{ apt_retur_pasien : "resep_id"
  apt_penjualan_umum ||--o{ apt_retur_pasien : "penjualan_id"
  sys_pengguna ||--o{ apt_retur_pasien : "disetujui_oleh"
  apt_retur_pasien ||--o{ apt_retur_pasien_detail : "retur_id"
  mtr_obat ||--o{ apt_retur_pasien_detail : "obat_id"
  apt_stok_batch ||--o{ apt_retur_pasien_detail : "stok_batch_id"
  sys_pengguna ||--o{ apt_opname : "apoteker_id"
  apt_opname ||--o{ apt_opname_detail : "opname_id"
  apt_stok_batch ||--o{ apt_opname_detail : "stok_batch_id"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `apt_penerimaan` | `supplier_id`→`mtr_supplier`, `penerima_id`→`sys_pengguna` | (supplier_id, no_faktur) |
| `apt_penerimaan_detail` | `penerimaan_id`→`apt_penerimaan`, `obat_id`→`mtr_obat` | — |
| `apt_stok_batch` | `obat_id`→`mtr_obat`, `penerimaan_detail_id`→`apt_penerimaan_detail` | — |
| `apt_mutasi_stok` | `stok_batch_id`→`apt_stok_batch`, `obat_id`→`mtr_obat`, `dibuat_oleh`→`sys_pengguna` | — |
| `apt_pengeluaran_resep` | `resep_item_id`→`erm_resep_item`, `obat_id`→`mtr_obat`, `stok_batch_id`→`apt_stok_batch` | — |
| `apt_penjualan_umum` | `kunjungan_id`→`reg_kunjungan`, `pasien_id`→`mtr_pasien`, `petugas_id`→`sys_pengguna` | (no_penjualan) |
| `apt_penjualan_umum_detail` | `penjualan_id`→`apt_penjualan_umum`, `obat_id`→`mtr_obat`, `stok_batch_id`→`apt_stok_batch` | — |
| `apt_retur_supplier` | `supplier_id`→`mtr_supplier`, `penerimaan_id`→`apt_penerimaan`, `petugas_id`→`sys_pengguna` | (no_retur) |
| `apt_retur_supplier_detail` | `retur_id`→`apt_retur_supplier`, `stok_batch_id`→`apt_stok_batch` | — |
| `apt_retur_pasien` | `pasien_id`→`mtr_pasien`, `resep_id`→`erm_resep`, `penjualan_id`→`apt_penjualan_umum`, `disetujui_oleh`→`sys_pengguna` | (no_retur) |
| `apt_retur_pasien_detail` | `retur_id`→`apt_retur_pasien`, `obat_id`→`mtr_obat`, `stok_batch_id`→`apt_stok_batch` | — |
| `apt_opname` | `apoteker_id`→`sys_pengguna` | (no_opname) |
| `apt_opname_detail` | `opname_id`→`apt_opname`, `stok_batch_id`→`apt_stok_batch` | (opname_id, stok_batch_id) |

### bil_ — Billing
Dua tagihan per kunjungan (farmasi dan lab), detail per komponen, pembayaran per shift, shift kasir, dan setoran dokter.

```mermaid
erDiagram
  reg_kunjungan ||--o{ bil_tagihan : "kunjungan_id"
  apt_penjualan_umum ||--o| bil_tagihan : "penjualan_umum_id"
  bil_tagihan ||--o{ bil_tagihan_detail : "tagihan_id"
  bil_tagihan ||--o{ bil_pembayaran : "tagihan_id"
  mtr_metode_bayar ||--o{ bil_pembayaran : "metode_bayar_id"
  sys_pengguna ||--o{ bil_pembayaran : "kasir_id"
  sys_pengguna ||--o{ bil_shift : "pengguna_id"
  sys_pengguna ||--o{ bil_shift : "ditutup_oleh"
  bil_shift ||--o{ bil_pembayaran : "shift_id"
  bil_shift ||--o{ bil_setoran_dokter : "shift_id"
  mtr_dokter ||--o{ bil_setoran_dokter : "dokter_id"
  sys_pengguna ||--o{ bil_setoran_dokter : "diserahkan_oleh"
```

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `bil_tagihan` | `kunjungan_id`→`reg_kunjungan`, `penjualan_umum_id`→`apt_penjualan_umum` | (no_tagihan); (kunjungan_id, jenis); (penjualan_umum_id) |
| `bil_tagihan_detail` | `tagihan_id`→`bil_tagihan` | — |
| `bil_pembayaran` | `tagihan_id`→`bil_tagihan`, `metode_bayar_id`→`mtr_metode_bayar`, `kasir_id`→`sys_pengguna`, `shift_id`→`bil_shift` | — |
| `bil_shift` | `pengguna_id`→`sys_pengguna`, `ditutup_oleh`→`sys_pengguna` | — |
| `bil_setoran_dokter` | `shift_id`→`bil_shift`, `dokter_id`→`mtr_dokter`, `diserahkan_oleh`→`sys_pengguna` | (shift_id, dokter_id) |

### sts_ — SatuSehat
Status sinkronisasi SATUSEHAT per resource dan token akses.

_Relasi: `sts_sinkronisasi_dependen` menghubungkan satu baris ke satu atau lebih induk (`sinkronisasi_id` dan `bergantung_pada_id` → `sts_sinkronisasi.id`). Tidak ada FK ke tabel domain._

| Tabel | Induk (FK) | Unik |
|---|---|---|
| `sts_sinkronisasi` | — | (jenis_resource, aksi, referensi_tabel, referensi_id, sub_kunci) |
| `sts_sinkronisasi_dependen` | `sinkronisasi_id`, `bergantung_pada_id` → `sts_sinkronisasi` | (sinkronisasi_id, bergantung_pada_id) |
| `sts_token` | — | — |

## Aturan yang TIDAK ditegakkan database (wajib di Service/Policy/tes)
| Aturan | Tabel/kolom |
|---|---|
| `obat_id` wajib jika `jenis = reguler`; racikan wajib punya bahan | `erm_resep_item`, `erm_resep_racikan_bahan` |
| Tepat satu dari `kunjungan_id` / `penjualan_umum_id` terisi; maksimal satu tagihan per `(kunjungan_id, jenis)` | `bil_tagihan` |
| `dokter_id` wajib saat daftar (mandiri) / sebelum kunci (rujukan) | `lab_permintaan` |
| Transisi status kunjungan hanya yang sah | `reg_kunjungan.status` |
| `jumlah_sisa` batch = Σ `apt_mutasi_stok.jumlah`; hanya diubah `StokService` | `apt_stok_batch`, `apt_mutasi_stok` |
| Stok hanya keluar dari batch belum kedaluwarsa (FEFO) | `apt_stok_batch` |
| Data terkunci tidak boleh diubah; lab terkunci saat verifikasi (D40) | `erm_pemeriksaan.dikunci`, `lab_permintaan.dikunci` |
| `total = subtotal − diskon`; tagihan lunas bila Σ pembayaran ≥ total | `bil_tagihan`, `bil_pembayaran` |
| Maksimal satu shift terbuka per akun; pembayaran wajib `shift_id` | `bil_shift`, `bil_pembayaran` |
| Retur pasien hanya jika `sys_pengaturan.retur_pasien_diizinkan = 1` | `apt_retur_pasien` |
| Tarif/harga disnapshot saat transaksi | `erm_pemeriksaan.tarif_konsultasi`, `lab_permintaan_detail.tarif`, `erm_resep_item.harga_satuan`, `apt_pengeluaran_resep.harga_jual_satuan`, `apt_penjualan_umum_detail.harga_satuan`, `bil_tagihan_detail` |
| Subtotal obat = Σ baris batch; `harga_satuan` item hanya untuk tampilan | `apt_pengeluaran_resep`, `apt_penjualan_umum_detail`, `erm_resep_item.harga_satuan` |

Satu-satunya constraint `CHECK` di DB: `apt_stok_batch.jumlah_sisa >= 0`.

## Indeks penting untuk performa
- `mtr_pasien`: unik `nik_hash`, unik `no_rekam_medis`, indeks `nama_lengkap`
- `reg_antrean`: unik `(poli_id, tanggal, nomor_urut)`; indeks `(poli_id, tanggal, status)` untuk layar antrean
- `reg_kunjungan`: indeks `(tanggal_kunjungan, status)`
- `apt_stok_batch`: indeks `(obat_id, tanggal_kedaluwarsa)` untuk FEFO
- `apt_mutasi_stok`: `(obat_id, created_at)`, `(referensi_tipe, referensi_id)`
- `sts_sinkronisasi`: `(status, jenis_resource)` untuk monitor & re-sync

## Kolom sensitif
| Kolom | Perlakuan |
|---|---|
| `mtr_pasien.nik`, `mtr_dokter.nik`, `sts_token.token` | cast `encrypted` |
| `mtr_pasien.nik_hash`, `mtr_dokter.nik_hash`, `mtr_nakes.nik_hash` | HMAC-SHA256 dengan `NIK_HMAC_KEY` (jangan ganti kunci setelah ada data; jalankan command hash ulang bila berubah) |
| `sys_pengguna.password` | cast `hashed` (nama bawaan Laravel) |
| `sts_sinkronisasi.payload/respons` | data pribadi — jangan di-log |

## Seed awal
`DataAwalSeeder`: peran (admin, resepsionis, perawat, dokter, petugas_lab, apoteker, kasir), poli (INT, GIG, SRF, LAB), metode bayar, pengaturan (`biaya_jasa_racik`, `embalase`, `uang_kopi`, `simpanan_default`, `retur_pasien_diizinkan`, `batas_peringatan_kedaluwarsa_hari`), akun `admin`. `HakAksesAwalSeeder`: menu (`menu:sinkron`) + hak per peran. Margin obat tidak lagi di `sys_pengaturan`; disimpan di `mtr_obat.margin_persen` (D47).

`PemetaanSatuSehatSeeder`: lokasi `APT` di `mtr_lokasi`. Saat ini belum dipanggil `DatabaseSeeder`; jalankan manual dengan `php artisan db:seed --class=PemetaanSatuSehatSeeder`.

## Migration `2026_10_21_000001_tambah_pemetaan_dan_kebutuhan_data_satusehat` menambah (total **60 tabel**):
- **Tabel baru**: `mtr_nakes`, `mtr_lokasi`, `reg_kunjungan_riwayat_status`, `lab_spesimen`.
- **Kolom baru**: `mtr_obat` (`kode_kfa_virtual`, `nama_kfa`, `kode_bentuk_sediaan`, `nama_bentuk_sediaan`; kolom lama `kode_kfa` = kode produk **aktual**); `mtr_pemeriksaan_lab` (`kode_loinc`, `nama_loinc`, `kode_spesimen`, `nama_spesimen`); `mtr_parameter_lab` (`kode_loinc`, `nama_loinc`, `satuan_ucum`, `jenis_nilai`); `mtr_poli` (`kode_tipe_pelayanan`, `nama_tipe_pelayanan`); `reg_kunjungan` (`waktu_datang`, `waktu_mulai`, `waktu_selesai`, `kode_cara_keluar`, `nama_cara_keluar`); `erm_resep_item` (`dosis`, `satuan_dosis`, `frekuensi`, `periode`, `satuan_periode`, `kode_rute`, `nama_rute`, `lama_hari`, `aturan_tambahan`); `lab_permintaan_detail.spesimen_id`; `sts_sinkronisasi` (`aksi`, `sub_kunci`, `bergantung_pada_id` — **dihapus lagi 8 Des 2026**, unik `(jenis_resource, aksi, referensi_tabel, referensi_id, sub_kunci)`).
- Kolom sensitif baru: `mtr_nakes.nik` (encrypted), `mtr_nakes.nik_hash` (HMAC).
- Aturan app-level baru: kolom pemetaan boleh kosong, tetapi item belum terpetakan **tidak boleh dikirim** (status `gagal` dengan pesan jelas); satu `ServiceRequest` per kode pemeriksaan; `Specimen.type` wajib sebelum kirim lab.
- Skrip DDL setara: `docs/schema-delta-satusehat.sql` (sudah diuji pada MariaDB 10.11 di atas schema dasar).

## Migration `2026_11_01_000001_alur_apotek_kasir_lab` (sudah dijalankan, total **62 tabel**)
- **Tabel baru**: `bil_shift`, `bil_setoran_dokter`.
- **Kolom baru**: `mtr_obat` (`zat_aktif`, `komposisi`); `mtr_pemeriksaan_lab.kategori` enum(`lab`,`radiologi`); `reg_ttv` (`frekuensi_napas`, `gula_darah`, `skala_nyeri`); `erm_pemeriksaan` (`tarif_konsultasi`, `riwayat_kesehatan`); `apt_penerimaan.ppn_persen`; `apt_stok_batch.harga_jual`; `apt_pengeluaran_resep.harga_jual_satuan`; `bil_tagihan.jenis`; `bil_pembayaran` (`shift_id`, `nama_bank`, `nama_pengirim`).
- **Tanpa kolom baru**: cara pulang memakai kolom yang sudah ada di `reg_kunjungan` (`kode_cara_keluar`, `nama_cara_keluar`).
- **Enum diubah**: `reg_kunjungan.status` tanpa `kasir`; `bil_tagihan_detail.komponen` + `embalase`, `uang_kopi`, `simpanan`.
- **Kolom dihapus**: `mtr_obat.harga_jual` (harga pindah ke `apt_stok_batch`; **digantikan D47**: `apt_stok_batch.harga_jual` dihapus lagi di migration berikutnya).
- **Unik diubah**: `bil_tagihan` dari `(kunjungan_id)` menjadi `(kunjungan_id, jenis)`.
- Aturan app-level baru: satu shift terbuka per akun; pembayaran wajib shift; hasil lab dikunci saat verifikasi; `selesai` menunggu kedua tagihan lunas. ~~Harga batch tidak berubah setelah dibuat.~~ **Digantikan D47.**

## Migration `2026_11_24_000001_margin_obat_di_master` (sudah dijalankan 25 Nov 2026, total tetap **62 tabel**)
- **Kolom baru**: `mtr_obat.margin_persen` decimal(5,2) nullable (0–100; wajib diisi lewat Master Obat, nullable untuk baris lama/impor).
- **Kolom dihapus**: `apt_stok_batch.harga_jual` (D47; harga jual tidak lagi disimpan di batch).
- Aturan app-level baru: harga jual dihitung saat penyerahan/penjualan dari `HNA batch × (1 + ppn_persen/100) × (1 + margin_persen/100)`; margin kosong menolak transaksi; perubahan margin hanya berlaku untuk transaksi berikutnya; snapshot harga ke `apt_pengeluaran_resep.harga_jual_satuan`, `erm_resep_item.harga_satuan`, dan `apt_penjualan_umum_detail.harga_satuan`.

## Migration `2026_12_08_000001_dependensi_banyak_induk_satusehat` (D52)
- **Tabel baru**: `sts_sinkronisasi_dependen` (`sinkronisasi_id`, `bergantung_pada_id`, unik per pasangan).
- **Kolom dihapus**: `sts_sinkronisasi.bergantung_pada_id` (diganti tabel dependensi; data lama di-backfill).
- Aturan app-level baru: satu baris sinkronisasi boleh menunggu banyak induk; Composition tetap dikirim walau induk gagal (D27).


## Migration `2026_12_08_000002_katalog_parameter_lab` (D53)
- **Tabel baru**: `mtr_pemeriksaan_lab_parameter` (`pemeriksaan_lab_id`, `parameter_lab_id`, `urutan`, unik per pasangan).
- **Kolom baru**: `mtr_pemeriksaan_lab.bidang` (nullable, index).
- **Kolom dihapus**: `mtr_parameter_lab.pemeriksaan_lab_id` dan `mtr_parameter_lab.urutan` (dipindah ke pivot).
- Aturan app-level baru: parameter lab adalah katalog bersama; panel/tes memilih parameter lewat pivot; menghapus dari panel hanya melepas pivot.


## Migration `2026_12_08_000003_buat_mtr_terminologi` (D54)
- **Tabel baru**: `mtr_terminologi` (`sistem`, `kode`, `display`, `metadata`, `aktif`; unik `(sistem, kode)`; index `(sistem, aktif)` dan `(sistem, display)`).
- **Command**: `satusehat:impor-terminologi` (CSV lokal, idempoten, filter kolom opsional).
- Aturan app-level baru: kode LOINC/SNOMED di master lab nullable; jika diisi harus ada di `mtr_terminologi` aktif. Kode SNOMED spesimen hanya di panel/`lab_spesimen`.

## Migration `2026_12_13_211428_pisah_mtr_loinc_lab_dan_mtr_snomed`
- **Tabel baru**: `mtr_loinc_lab` (kolom `smis_ss_laboratory.csv`; unik `code`) dan `mtr_snomed` (kolom `smis_ss_snomed.csv`; unik `(concept_id, term)`).
- **Tabel dihapus**: `mtr_terminologi`. Rollback membuat tabel lama kosong (data tidak dipulihkan).
- **Command**: `satusehat:impor-terminologi {loinc-lab|snomed} {berkas}` — kolom tetap per CSV, idempoten. Jalankan setelah migrasi.
- Aturan app-level: kode LOINC valid hanya bila `code_of_system = http://loinc.org`; kode SNOMED valid bila `concept_id` ada di `mtr_snomed`.

## Migration `2026_12_14_150401_tambah_bidang_ke_mtr_parameter_lab`
- **Kolom baru**: `mtr_parameter_lab.bidang varchar(50) nullable` + index `idx_mtr_parameter_lab_bidang`, sejajar dengan `mtr_pemeriksaan_lab.bidang`. Di sumber XLSX klinik nama sheet adalah bidang dan setiap baris (panel maupun parameter) membawa Bidang yang sama; di terminologi LOINC padanannya kolom Kategori/Kelompok.
- **Backfill**: diisi dari `mtr_pemeriksaan_lab.bidang` lewat pivot. Parameter baru yang disimpan dari form panel mewarisi bidang panel bila tidak dikirim.

## Migration `2026_12_14_153809_buat_mtr_loinc_answer_dan_mtr_radiologi`
- **Tabel baru**: `mtr_loinc_answer` (referensi jawaban LOINC dari sheet Answer file terminologi resmi; unik `(kode_loinc, kode_jawaban)`; tanpa menu/UI saat ini) dan `mtr_radiologi` (master radiologi: `kode` unik, `nama`, `bidang`, `harga_umum`, `harga_bpjs`, `aktif`).
- **Command**: `satusehat:impor-terminologi` kini menerima XLSX selain CSV (sheet Example + Answer, union antar-file per kode); `radiologi:impor` mengisi `mtr_radiologi` dari sheet Radiologi file harga; `lab:impor-master` mengimpor panel+parameter+bidang+tarif dari XLSX klinik (dengan `--dry-run`), baris yatim/kosong dan grup tanpa header panel dilewati dan dilaporkan.

## Migration `2026_12_14_171456_tambah_rentang_rujukan_perempuan_ke_mtr_parameter_lab`
- **Kolom baru**: `nilai_rujukan_min_perempuan` dan `nilai_rujukan_max_perempuan` (decimal 12,3 nullable). Kolom `nilai_rujukan_min/max` yang ada diperlakukan sebagai rentang laki-laki.
- **Pemakaian**: `LabService` memilih rentang berdasarkan `jenis_kelamin` pasien untuk penanda otomatis dan snapshot `lab_hasil.nilai_rujukan`; sisi perempuan yang kosong kembali ke rentang laki-laki. Importer lab mengisinya dari kolom Normal Perempuan XLSX klinik.

## Migration `2026_12_09_000001_hash_dokter_dan_unique_ihs`
- **Kolom baru**: `mtr_dokter.nik_hash` (HMAC-SHA256, nullable) + unik `nik_hash`.
- **Unik baru**: `mtr_dokter.ihs_practitioner_id`, `mtr_pasien.ihs_number`, `mtr_nakes.ihs_practitioner_id`.
- Preflight menghentikan migrasi jika ada duplikat IHS/NIK hash.
- **Command**: `dokter:hash-ulang-nik` dan `nakes:hash-ulang-nik` untuk mengisi ulang hash setelah kunci HMAC berubah atau untuk data lama.

## Migration `2026_12_12_000001_buat_mtr_organization`
- **Tabel baru**: `mtr_organization` (`ihs_id` unik, `nama`, `alamat`, `telepon`, `email`, `aktif`) untuk menyimpan Organization SATUSEHAT secara lokal.
- Sync Organization/Location memakai pengecualian D55 dan menautkan Location ke `mtr_lokasi`; tidak mengubah skema lokasi.

