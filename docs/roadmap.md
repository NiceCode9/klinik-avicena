# Roadmap — SIM Klinik Avicena

Ukuran: **S** (≤ 1 hari) · **M** (2–4 hari) · **L** (1–2 minggu) · **XL** (> 2 minggu). Perkiraan kasar untuk satu developer yang dibantu AI; sesuaikan dengan ritme Anda.

Status: ✅ selesai · 🔄 berjalan · ⬜ belum

## Fase 0 — Fondasi

| Status | Item                                                                                           | Ukuran |
| ------ | ---------------------------------------------------------------------------------------------- | ------ |
| ✅     | PRD v2.3                                                                                       | —      |
| ✅     | Rancangan infrastruktur & database (56 tabel dasar), `schema.sql`                              | —      |
| ✅     | Migration, model domain + `User` (`sys_pengguna`), `ModelDasar`, seeder awal                   | —      |
| ✅     | Manajemen menu & hak akses (`sys_menu`, `IzinService`, `izin:*`, `menu:sinkron`, UI Hak Akses) | —      |
| ✅     | Sidebar AdminLTE 4 dinamis per peran (rute yang belum ada aman jadi `#`)                       | —      |
| ✅     | Proyek Laravel 13 + paket terpasang, `migrate --seed` sukses di MySQL                          | S      |
| ✅     | Layout AdminLTE (`layouts.app`: header, sidebar, footer, flash message, breadcrumb)            | S      |
| ✅     | Login (username + kata sandi), logout, ingat saya                                              | S      |
| ✅     | Throttle login (5×/menit per akun+IP, 20×/menit per IP)                                        | S      |
| ✅     | Ganti kata sandi sendiri (form + tes)                                                          | S      |
| ✅     | `login_terakhir` diisi saat login (migration baru)                                             | S      |
| ✅     | Zona waktu `Asia/Jakarta`, locale `id`, `lang/id` (validasi, auth)                             | S      |
| ✅     | `.env.example` siap klinik (MySQL, timezone/locale, `NIK_HMAC_KEY`, `SATUSEHAT_*` sandbox)     | S      |
| ✅     | Log aktivitas manual: login, logout, simpan hak akses                                          | S      |
| ✅     | Pencatat `sys_log_aktivitas` otomatis (observer; master + pengguna + peran)                    | S      |
| ✅     | CRUD Pengguna & Peran (pengaman admin terakhir, sandi opsional saat ubah)                      | M      |
| ⬜     | CI: pint + test pada MySQL                                                                     | S      |

**Selesai bila**: admin login, sidebar muncul sesuai peran (diuji per peran), halaman Hak Akses menyimpan perubahan + tes 403, throttle & ganti kata sandi jalan, tes dasar lulus.
**Tercapai** (20 Okt 2026): log aktivitas otomatis dan CRUD Pengguna & Peran selesai; 160 tes hijau.

## Fase 1 — Data master

Master dibutuhkan semua modul, kerjakan lebih dulu. Semua CRUD memakai pola yang sama (buat satu contoh yang rapi, lalu replikasi).
| Status | Item | Ukuran |
|---|---|---|
| ✅ | Poli, Dokter, Metode Bayar, Satuan, Kategori Obat | M |
| ✅ | Obat (+ stok minimum, golongan, kode KFA opsional), Supplier | M |
| ✅ | Tindakan Medis, ICD-10 (impor CSV), Pemeriksaan Lab + Parameter Lab | M |
| ✅ | Menu Racikan (template + bahan) | M |
| ✅ | Pengaturan sistem (`sys_pengaturan`: jasa racik flat, kebijakan retur pasien, dll.) | S |

**Selesai bila**: seluruh master bisa dikelola sesuai hak akses, impor ICD-10 berjalan, ada tes validasi dasar.
**Tercapai** (20 Okt 2026): 131 tes hijau, semua halaman master memakai middleware `izin` dan terdaftar di `config/menu.php`.

## Fase 2 — Pendaftaran & antrean

| Status | Item                                                                                | Ukuran |
| ------ | ----------------------------------------------------------------------------------- | ------ |
| ✅     | `PendaftaranService`: cari pasien via `nik_hash`, daftar pasien baru, buat nomor RM | M      |
| ✅     | `AntreanService`: nomor harian per poli dengan lock (+ tes konkurensi)              | M      |
| ✅     | `KunjunganService`: nomor kunjungan atomik, simpan TTV + antrean, event domain      | S      |
| ✅     | `StatusKunjunganService`: matriks transisi + `sinkron()` lab/farmasi                | M      |
| ✅     | Form pendaftaran kunjungan poli + cetak nomor antrean (thermal/print browser)       | M      |
| ✅     | Input TTV (UI, wajib sebelum poli)                                                  | S      |
| ✅     | Daftar/panggil antrean per poli, ubah status                                        | M      |
| ✅     | (Opsional) layar TV antrean                                                         | S      |

**Selesai bila**: pasien baru/lama bisa didaftarkan, nomor `INT-001` dst. unik & reset harian meski 2 petugas mendaftar bersamaan, TTV tersimpan, status kunjungan berpindah benar.
**Tercapai** (10 Nov 2026): seluruh item termasuk form pendaftaran, TTV, antrean, dan layar TV selesai. Revisi alur baru (TTV tambahan + pilih dokter saat daftar) selesai di **4B.3** (15 Nov 2026).

## Fase 3 — Rekam medis & e-resep

| Item                                                                       | Ukuran |
| -------------------------------------------------------------------------- | ------ |
| Form ERM penyakit dalam (satu form: TTV perawat, SOAP, riwayat kesehatan, pemeriksaan fisik, ICD-10 select2, planning, cara pulang) | L      |
| e-Resep (reguler + racikan dari template, harga diisi saat penyerahan, copy riwayat) | L      |
| Rujukan lab internal                                                       | M      |
| Riwayat kunjungan pasien                                                   | M      |
| Penguncian pemeriksaan (dipanggil dari Billing saat tagihan farmasi lunas) | S      |

Form khusus penyakit dalam/saraf, odontogram, dan tindakan medis tidak dikerjakan (D41). Tabel lama dibiarkan tidak dipakai.

**Status 10 Nov 2026**: form SOAP, e-resep, rujukan lab, dan riwayat kunjungan selesai dengan alur lama. Rekonsiliasi alur baru ada di **4B.2** (penguncian dari tagihan farmasi), **4B.3** (form ERM tunggal + tarif konsultasi), dan **4B.4** (harga resep diisi apoteker).

**Selesai bila**: dokter menyelesaikan pemeriksaan end-to-end dalam satu form, e-resep muncul di apotek, rujukan lab masuk antrean `LAB-xxx` otomatis.

## Fase 4 — Laboratorium

| Item                                                                                          | Ukuran |
| --------------------------------------------------------------------------------------------- | ------ |
| Antrean lab dari rujukan (otomatis)                                                           | S      |
| Pendaftaran lab mandiri (cari/daftar pasien via NIK, **pilih dokter lab**, pilih pemeriksaan) | M      |
| Pencatatan spesimen (`lab_spesimen`: status, waktu, petugas) + tautan ke detail               | M      |
| Input hasil per parameter + penanda normal/rendah/tinggi                                      | M      |
| Kunci hasil → buat tagihan lab (`jenis = lab`)                                                               | S      |
| Cetak hasil lab                                                                               | S      |

**Status 21 Okt 2026**: tabel `lab_spesimen`, model `Lab\Spesimen`, dan menu `lab.spesimen` sudah ada; alur/UI belum.
**Status 10 Nov 2026**: seluruh alur dan UI Lab selesai — antrean rujukan & mandiri, spesimen, input hasil, kunci hasil, dan cetak hasil. Tagihan lab (D40) ditambahkan di **4B.2**.

**Selesai bila**: kedua alur (rujukan & mandiri) sampai tagihan; hasil terkunci tidak bisa diubah; `dokter_id` wajib sebelum kunci.

## Fase 4B — Rekonsiliasi alur baru (D34–D43)

Fase 2–4 sudah selesai dengan alur lama. Fase ini menyesuaikannya dengan D34–D43 sebelum masuk Fase 5. Prompt: `prompts.md` 4B.1–4B.5.

| Status | Item | Ukuran |
|---|---|---|
| ✅ | 4B.1 Migration `2026_11_01_000001_alur_apotek_kasir_lab` + model + seeder pengaturan/menu | L |
| ✅ | 4B.2 `TagihanService` + `StatusKunjunganService` baru (tanpa `kasir`) + tagihan farmasi saat final + tagihan lab saat kunci — selesai 11 Nov 2026; `TagihanService` dari 6.1 | L |
| ✅ | 4B.3 Pendaftaran pilih dokter, TTV tambahan, form ERM tunggal, tarif konsultasi, cara pulang — selesai 15 Nov 2026 | L |
| ✅ | 4B.4 e-Resep tanpa harga, copy riwayat, modal lab tanpa kelas/ruangan, cetak resep + SIP — selesai 15 Nov 2026 | M |
| ⬜ | 4B.5 P-AUDIT Fase 4B | — |

**Selesai bila**: 4B.1–4B.4 lulus tes, aplikasi tetap jalan setelah `mtr_obat.harga_jual` dihapus, dan status kunjungan tidak lagi memakai `kasir`.

## Fase 5 — Apotek, farmasi, inventaris

Fase paling berisiko: kerjakan `StokService` + tes dulu, baru UI.
| Item | Ukuran |
|---|---|
| `StokService`: tambah batch, kurangi FEFO, mutasi, tes (habis, lintas batch, kedaluwarsa, konkurensi) | L |
| Obat masuk (faktur, bets, kedaluwarsa, HNA, PPN faktur) | M |
| 5.2b Revisi margin: `mtr_obat.margin_persen`, hapus harga jual di batch, hentikan hitung harga saat terima (D47), selesai 25 Nov 2026 | S |
| Kartu stok / laporan mutasi, peringatan stok minimum & mendekati kedaluwarsa (D48), selesai 26 Nov 2026 | M |
| Validasi & penyerahan e-resep reguler (harga dihitung & embalase saat serah) | M |
| Racikan: potong stok per bahan saat selesai diracik + jasa racik flat per item | L |
| Penjualan umum (tanpa resep, hanya harga jual) | M |
| Retur ke supplier & retur dari pasien | L |
| Stock opname + varians | M |

**Selesai bila**: stok sistem selalu = jumlah mutasi; FEFO benar; racikan memotong semua bahan atomik (semua atau tidak sama sekali); harga jual dihitung saat penyerahan/penjualan dan perubahan margin tidak mengubah transaksi lama; retur & opname tercatat di mutasi.

**Status 15 Nov 2026**: 5.1 `StokService` selesai, 10 tes termasuk konkurensi; 5.2 Obat Masuk selesai, 18 tes termasuk izin apoteker.
**Status 25 Nov 2026**: kode 5.2b selesai (migration `2026_11_24_000001_margin_obat_di_master`, margin di master obat, harga jual tidak lagi disimpan di batch); penyesuaian 5.4 sampai 5.6 menyusul.
**Status 26 Nov 2026**: 5.3 selesai: halaman stok per obat, detail batch + kartu stok (filter batch), pencarian nama, filter menipis/kedaluwarsa, banner live, command harian `apotek:peringatan-stok` mencatat ringkasan; 11 tes termasuk hitungan query.
**Status 27 Nov 2026**: banner stok dihitung live tanpa cache; command harian tetap sebagai pemeriksaan dan log (D48).
**Status 27 Nov 2026**: 5.5 racikan selesai: potong stok bahan atomik, harga batch dan jasa racik flat disnapshot, validasi/serahkan/UI resep racikan dan campuran.
**Status 28 Nov 2026**: 5.6 penjualan umum selesai: `PenjualanUmumService` (FEFO, detail per batch, harga HNA + PPN + margin disnapshot, total server-side), UI daftar/form/detail, izin `apotek.penjualan`; tagihan tetap dibuat di Fase 6.
**Status 29 Nov 2026**: 5.7 retur ke supplier selesai: `ReturSupplierService` (draf tanpa potong stok, kirim memotong batch termasuk kedaluwarsa, batal mengembalikan stok, status draf/dikirim/diterima_supplier/batal), UI daftar/form/detail, ubah draf, pencarian faktur lama, izin `apotek.retur_supplier`.
**Status 30 Nov 2026**: 5.8 retur dari pasien selesai: `ReturPasienService` (sumber resep/penjualan, draf tanpa stok, setujui mengembalikan batch asal, tolak tagihan lunas sesuai Q4, event `ReturPasienDisetujui`), UI daftar/form/detail, izin `apotek.retur_pasien`.
**Status 30 Nov 2026**: 5.9 stock opname selesai: `OpnameService` (snapshot semua batch saat draf, input stok fisik, final menghitung ulang dari saldo terbaru, mutasi `opname_plus`/`opname_minus` lewat `StokService::sesuaikan`, final immutable), UI daftar/form/detail, izin `apotek.opname`.
**Status 30 Nov 2026**: tindak lanjut 5.9: draf opname bisa dibatalkan, hanya satu draf aktif, batch baru bisa dimuat sebelum final, draf yang didahului opname final lain ditolak, form memakai id detail sebagai key dan `max_input_vars` 5000.
**Status 1 Des 2026**: audit kepatuhan Fase 5 ditindaklanjuti: sidebar menyembunyikan menu yang route-nya belum terdaftar, kolom opname dinamai `difinalkan_pada`, PPN penerimaan dibulatkan ke 2 desimal, total retur supplier dihitung di model, docblock opname diperbaiki, tes konkurensi stok masuk grup `concurrency`, dan aturan/permission disinkronkan.

## Fase 6 — Billing / Kasir

| Item | Ukuran |
|---|---|
| `TagihanService`: tagihan farmasi (konsultasi, obat, embalase, jasa racik, uang kopi, simpanan) + tagihan lab terpisah | L |
| `ShiftService` + `SetoranDokterService` + UI buka/tutup shift & rekap setoran | L |
| Pembayaran tunai/transfer (nama bank, nama pengirim, ID transfer opsional), cetak kwitansi | M |
| Konfirmasi bayar farmasi → kunci ERM; bayar lab → selesai; status dihitung `sinkron()` | M |
| Kasir apotek (poli + penjualan umum) dan kasir lab | M |
| Laporan: shift, penjualan apotek poli/umum per golongan, HPP & laba, lab vs radiologi | L |

**Selesai bila**: satu kunjungan dapat punya tagihan farmasi dan lab yang terpisah; pembayaran hanya saat shift terbuka; setoran dokter = biaya periksa lunas pada shift; laporan lab dan apotek tidak tercampur.

**Status 30 Okt 2026**: revisi alur D34–D43 disetujui. `TagihanService` (6.1) ditarik ke **4B.2** karena dipakai Fase 3/4/5. Sisa 6.2–6.6 dikerjakan setelah Fase 5; migration dimulai di 4B.1.
**Status 1 Des 2026**: 6.1 selesai: `TagihanService::susunLab` menghapus baris lab dari permintaan yang dibatalkan dan menghapus tagihan lab yang belum lunas saat semua permintaan dibatalkan (tagihan lunas tetap dilindungi, `DataTerkunciException`); 14 tes `TagihanServiceTest` hijau. Penjualan umum belum terhubung ke tagihan (Fase 6).
**Tindak lanjut 6.1 (1 Des 2026)**: `susunFarmasi` menghapus baris `konsultasi`/`uang_kopi`/`simpanan` yang sudah tidak berlaku selama tagihan belum lunas, menolak kunjungan non-poli, dan menjaga `uang_kopi`/`simpanan` tetap satu baris lewat `tambahDetail`; `susunLab` membersihkan baris dari permintaan batal walau ada permintaan lain yang belum terkunci; subtotal detail dibulatkan half-up; baris `obat`/`embalase`/`jasa_racik` tetap milik `ResepApotekService`; 22 tes `TagihanServiceTest` hijau. Sub-item 6.2-6.6 belum dikerjakan.
**Status 1 Des 2026**: 6.2 `PembayaranService` selesai: bayar tunai/transfer hanya dengan shift terbuka, transfer wajib bank/pengirim, pembayaran bertahap dan kembalian, tagihan lunas ditolak, farmasi lunas mengunci `erm_pemeriksaan` dan menyinkronkan kunjungan, lab lunas hanya menyinkronkan kunjungan, 11 tes hijau. UI kasir (6.3) belum.
**Status 1 Des 2026**: 6.2b penjualan umum terhubung ke tagihan farmasi: satu baris obat per batch penjualan memakai `jumlah=1` dan subtotal snapshot, tanpa komponen lain, idempoten, tagihan lunas dilindungi, dan penjualan/tagihan dibuat dalam satu transaksi. 15 tes `PenjualanUmumServiceTest` hijau.
**Status 1 Des 2026**: 6.4 `ShiftService` (buka/tutup/paksaTutup) dan `SetoranDokterService` (rekap/catat) selesai; shift dikunci per akun, setoran unik per shift/dokter, rekap memakai pembayaran pelunasan; 11 tes hijau.
**Status 1 Des 2026**: 6.3 kasir Apotek dan Lab selesai: daftar tagihan per jenis, form pembayaran tunai/transfer, buka/tutup shift, kwitansi cetak, ringkasan setoran dokter di kasir Apotek; menu `apotek.kasir` dan `lab.kasir` aktif; 15 tes UI hijau.
**Status 1 Des 2026**: 6.5 retur pasien menyesuaikan tagihan: baris pengurang `obat` dari `apt_retur_pasien_detail`, idempoten, tagihan lunas tetap ditolak Q4, total dihitung ulang; 22 tes `ReturPasienServiceTest` hijau.
**Status 1 Des 2026**: guard retur pasien: retur yang membuat total tagihan negatif setelah diskon ditolak dan seluruh transaksi rollback; 23 tes `ReturPasienServiceTest` hijau.
**Ditunda (1 Des 2026)**: refund neto proporsional dan tampilan sisa tagihan di form retur (D49). Dikerjakan hanya jika diskon mulai dipakai di UI (D43); saat ini retur memakai nilai bruto dan guard menutup risiko total negatif.
**Status 3 Des 2026**: 6.6 laporan selesai: rekap shift per kasir/metode (uang bersih), penjualan apotek poli/umum + golongan + HPP/laba kotor dengan retur dan pembatalan, pendapatan lab per kategori, setoran dokter per shift; menu `laporan.*` aktif; 9 tes `LaporanServiceTest` dan 5 tes `LaporanUiTest` hijau.
**Status 3 Des 2026**: pembatalan tagihan selesai: `TagihanService::batalkan` final untuk tagihan belum bayar tanpa pembayaran, izin `hapus` per kasir, tagihan batal tidak menahan kunjungan dan tidak dapat dibayar/disusun ulang; tes service, sinkron, retur, dan UI hijau.

**Audit kepatuhan Fase 6 (3 Des 2026)**: tidak ada temuan kritis. Sudah diperbaiki: laporan setoran satu query SQL untuk semua shift (tanpa loop per shift); pembatalan dan sinkron kunjungan dalam satu transaksi (`StatusKunjunganService::batalkanTagihan`); sisa bayar dihitung di service (`TagihanService::ringkasanBayar`); total laporan dihitung di service dengan bcmath; float pada jalur uang diganti bcmath; setoran dan retur memakai percobaan ulang transaksi saat deadlock. Tes baru: query setoran tidak tumbuh per shift, pembatalan atomik, ringkasan bayar, total bcmath, penjaga pembulatan `bagi`. Suite 917 tes lulus.

**Utang teknis Fase 6 (review 3 Des 2026, bukan blocker)**:
- Metode transfer dikenali dari nama (business-rules §9.3); pertimbangkan flag di master bila nama metode mulai beragam.

Sudah ditutup 3 Des 2026: pembayaran tanpa shift (0 baris), `belum_dibayar` memakai uang bersih, lock order + retry `batalkan`, guard form pembatalan, pesan 403 netral, format waktu rekap shift, empty state apotek, dan filter tanggal sargable.

## Fase 7 — Integrasi SATUSEHAT (dipecah)
| Sub-fase | Isi | Ukuran | Status |
|---|---|---|---|
| **7.0 Pemetaan terminologi** | kolom pemetaan di form master (pemeriksaan/parameter lab→LOINC/SNOMED/UCUM, poli→tipe pelayanan; obat→KFA opsional & tidak dipakai selama D33), CRUD `mtr_nakes` & `mtr_lokasi`, laporan "master belum terpetakan" | L | ✅ Selesai |
| **7A Fondasi + Tahap A** | client/token, sinkron IHS master, siklus Encounter, listener & ketergantungan | XL | ✅ Selesai |
| **7B Obat** | ⬜ ditunda: Medication/MedicationRequest/MedicationDispense di luar cakupan (D33) | — | ⬜ Di luar cakupan (D33) |
| **7C Lab + TTV** | ServiceRequest, Specimen, Observation lab, Observation TTV | XL | ✅ Selesai |
| **7D Resume medis** | Composition (referensi Encounter, Observation, ServiceRequest, Specimen + narasi SOAP) | M | ✅ Selesai |
| **7E Monitor & uji sandbox** | monitor, Re-sync, rasio Composition:Encounter, checklist sandbox | M | ⏳ Kode selesai; uji sandbox belum |

**Status 21 Okt 2026 (historis)**: 7.0 dimulai — migration pemetaan, model `Nakes`/`Lokasi`/`Spesimen`/`KunjunganRiwayatStatus`, menu `master.nakes`/`master.lokasi`/`satusehat.*`, dan seeder `APT` sudah ada; saat itu CRUD master, form pemetaan, dan laporan "belum terpetakan" belum selesai.
**Status 29 Okt 2026**: cakupan dikunci ke Encounter, Observation, Composition, ServiceRequest, Specimen (D33). Medication* tidak dikerjakan. Condition dibuka kembali untuk diagnosis (D51, 3 Des 2026); keluhan utama dilewati (Q26).
**Status 10 Des 2026**: Fase 7 selesai di kode — 7A.1–7A.5, 7C.1–7C.3, 7D.1, 7E.1, 7E.2. 7B dan 7C.4 di luar cakupan D33. Suite **1.069 tes / 4.076 assertion** lulus; Pint bersih. Uji sandbox nyata belum dijalankan; checklist di `docs/uji-sandbox-satusehat.md`. Temuan P-AUDIT F1–F13 sudah ditutup.

**Selesai bila**: simpan data medis tidak menunggu API; gangguan SATUSEHAT tidak mengganggu pelayanan; data gagal bisa disinkron ulang manual.

## Fase 8 — Hardening & rilis

| Item                                                                     | Ukuran |
| ------------------------------------------------------------------------ | ------ |
| Uji performa (< 2 detik LAN), perbaikan N+1/indeks                       | M      |
| Uji keamanan: RBAC, enkripsi, log tanpa data sensitif                    | M      |
| Backup otomatis + uji restore, monitoring                                | M      |
| UAT dengan staf klinik tiap peran, perbaikan                             | L      |
| Migrasi data (jika ada data lama), pelatihan, go-live, masa pendampingan | L      |

## Urutan & ketergantungan

`Fase 0 → 1 → 2 → 3 → 4 → 4B → 5 → 6 → 7 → 8`. Fase 4B adalah rekonsiliasi alur baru dan wajib sebelum Fase 5. Fase 7 bisa dimulai lebih awal (sandbox) begitu Fase 3 selesai, tapi rilis menunggu Fase 6.

## Di luar lingkup (belum diminta di PRD)

Pendaftaran online, BPJS/asuransi, multi-cabang, aplikasi mobile pasien, integrasi alat lab otomatis. Jangan dikerjakan tanpa keputusan baru di `decisions.md`.


Catatan lintas fase (kerjakan di fase asalnya, bukan menunggu Fase 7): **Fase 2** mencatat `waktu_datang` + riwayat status; **Fase 3** form resep dosis terstruktur + `waktu_mulai/selesai` + cara keluar; **Fase 4** pencatatan spesimen; **Fase 5** event `ResepDiserahkan`. Lihat `prompts.md` (tambahan sudah disisipkan di 2.3, 3.1, 3.6, 3.7, 4.1–4.3, dan 5.4).