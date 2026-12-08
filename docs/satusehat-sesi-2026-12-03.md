# Ringkasan Sesi Integrasi SATUSEHAT — 3 Desember 2026

> **Diperbarui 8 Des 2026:** draft master lab sekarang **17 panel** (sesuai `daftar harga pemeriksaan laboratorium.csv`), **58 parameter katalog**, dan mapping `draft_pemeriksaan_lab_parameter.csv`. Model parameter lab berubah menjadi katalog + pivot (D53); dokter boleh memesan satu parameter. Angka 34 panel/86 parameter di bawah adalah draft awal sebelum dikoreksi.

Branch: `fitur/satusehat-integrasi-v1` (dari `develop`)
Commit dokumen: `4847928 docs: buka kembali Condition untuk diagnosis Encounter (D51)`
Remote: `origin` — https://github.com/NiceCode9/klinik-avicena.git

## Keputusan yang disepakati

1. **Cakupan resource:** Encounter, Condition (diagnosis), Observation (TTV dan hasil lab), Composition, ServiceRequest, Specimen. Medication*, DiagnosticReport, dan Procedure tetap di luar cakupan. Dicatat sebagai **D51**, merevisi D33 hanya untuk Condition.
2. **Siklus Encounter:** POST `arrived` → PUT `in-progress` (sementara tetap dipakai, Q27) → PUT `finished`. PUT `finished` membawa `Encounter.diagnosis` yang merujuk Condition. Composition tetap dikirim walau induk gagal (D27).
3. **Paket `ivanwilliammd/satusehat-integration`:** tetap dipakai lewat adapter `PembentukFhir` (D23), meskipun belum dipasang di `composer.json`.
4. **Kesiapan pasien:** kategori `pasien` (`ihs_number`) masuk laporan 7.0c.
5. **Master LOINC:** memakai `smis_ss_laboratory` dari SIMRS. Isinya identik dengan file resmi (2.149 kode unik: 1.987 LOINC + 162 `examination`). Impor hanya baris LOINC.
6. **Master SNOMED:** memakai `smis_ss_snomed` dari SIMRS, impor seluruh **325.856 concept unik** (dari 541.157 baris), satu baris per `concept_id`. User klinik memilih manual; istilah Inggris dianggap nyaman.
7. **Mapping spesimen SIMRS tidak dipakai.** `id_jenis_sample`/`id_sumber_sample` di `smis_lab_layanan` berisi konsep non-spesimen (contoh: "Handles money", "Incision of vein", "Whole blood preparation"). Akan dibuat allowlist kode spesimen yang diverifikasi.
8. **Master lab klinik:** sumber kebenaran adalah file Excel klinik (`PEMERIKSAAN_LAB_RO_MITRA_1SHEET.csv` + `daftar harga lab radiology.csv`), bukan `smis_lab_layanan` (master rumah sakit berbeda).
9. **Harga:** `Rp70,00` di file adalah kesalahan Excel; nilai sebenarnya **Rp70.000**. Tarif lain juga dikali 1.000.
10. **Tarif BPJS:** ditunda. Kolom baru dibuat setelah integrasi SATUSEHAT selesai.
11. **Kolom `bidang`:** ditambahkan di `mtr_pemeriksaan_lab` sebagai `string(50) nullable` + index. Tidak perlu tabel grup terpisah untuk sekarang.
12. **Kode pemeriksaan:** memakai singkatan.
13. **Urinalisis:** dimasukkan sebagai panel `Urin Lengkap` meskipun parameter belum ada; user klinik menambahkan.
14. **Draft normalisasi** panel dan parameter dibuat untuk review.

## File dokumen yang sudah di-commit

- `docs/decisions.md` — D51, Q26, Q27
- `docs/satusehat.md`
- `docs/satusehat-fondasi.md`
- `docs/prompts-fase7.md`
- `docs/PRD.md` — v2.5
- `docs/business-rules.md`
- `docs/roadmap.md`

## Draft untuk review

- `docs/satusehat-sesi-2026-12-03/draft_panel_pemeriksaan_klinik.csv` — 34 panel, 17 bertarif, 17 belum bertarif.
- `docs/satusehat-sesi-2026-12-03/draft_parameter_pemeriksaan_klinik.csv` — 86 parameter.

Draf ini berasal dari `D:\Ilham\data terminologi`. File sumber besar **tidak** di-commit; salin folder tersebut ke laptop baru bila masih diperlukan.

## Temuan data

| File | Temuan |
|---|---|
| `smis_lab_layanan.csv` | 227 baris, 223 nama unik; specimen ID tidak valid untuk `Specimen.type` |
| `smis_lab_hasil.csv` | 387 baris, 209 layanan, 240 LOINC unik; 7 kode `X...` bukan LOINC; 80 baris tanpa LOINC |
| `smis_ss_laboratory.csv` | 2.149 kode unik; identik dengan file resmi; 1.987 LOINC, 162 `examination` |
| `smis_ss_snomed.csv` | 541.157 baris, 325.856 concept unik; tanpa hierarki; hanya untuk pencarian |
| `PEMERIKSAAN_LAB_RO_MITRA_1SHEET.csv` | 148 baris, 49 nama pemeriksaan, 39 panel; struktur campur; 1 baris `null`; perlu normalisasi |
| `daftar harga lab radiology.csv` | 17 baris; harga ×1.000; hanya 5 nama cocok langsung; beberapa nama paket |

## Pertanyaan terbuka / perlu review

1. **Model tarif:** apakah harga menempel pada panel (mis. Fungsi Liver Rp80.000 untuk semua parameter), atau per parameter? Jika pasien hanya memeriksa SGOT, berapa yang dibayar?
2. **17 panel tanpa tarif:** tetap dipakai atau tidak?
3. **Duplikat** HB, Hitung Jenis, dan Eosinofil: dipertahankan atau dihapus karena sudah ada di Darah Lengkap?
4. **Satuan mencurigakan:** Lekosit `mg/dL` (biasanya `/uL`), Protein Total `U/L` (biasanya `g/dL`), LED `/jam` (biasanya `mm/jam`).
5. **Urinalisis:** parameter menyusul.
6. **Rentang per umur:** aplikasi hanya mendukung satu rentang rujukan.
7. **Spesimen per panel:** masih perkiraan dan perlu diverifikasi.
8. **Kode singkatan:** perlu koreksi bila tidak sesuai kebiasaan klinik.
9. **`PemetaanService` masih mewajibkan KFA untuk obat**, melanggar D33; perbaiki saat 7.0c.
10. **Kategori `pasien` belum ada** di `PemetaanService`; tambahkan saat 7.0c.
11. **`config/satusehat.php` belum ada** (7A.1).
12. **Paket `ivanwilliammd` belum ada** di `composer.json`.
13. **PUT `in-progress`** masih sementara (Q27), perlu uji sandbox.

## Langkah berikutnya

1. Review dua draft CSV di folder `docs/satusehat-sesi-2026-12-03/`.
2. Migration `bidang` di `mtr_pemeriksaan_lab` + form, request, service, index, tes.
3. **7.0d.1:** migration `mtr_terminologi` + model + command impor:
   - LOINC dari `smis_ss_laboratory` (filter `http://loinc.org`).
   - SNOMED dari `smis_ss_snomed` (dedupe per `concept_id`).
   - UCUM dari nilai unik `unit_of_measure` di `smis_ss_laboratory`.
4. Impor master lab klinik dari draft yang disetujui.
5. **7.0d.2:** picker + validasi kode + allowlist spesimen.
6. **7A.1** client/token, **7A.2** sinkron IHS, **7A.3** event/job, **7A.4** Encounter, **7A.5** Condition.
7. **7C** lab/TTV, **7D** Composition, **7E** monitor dan uji sandbox.

## Melanjutkan di laptop baru

```bash
git fetch origin
git checkout fitur/satusehat-integrasi-v1
```

Baca file ini, `docs/prompts-fase7.md`, `docs/satusehat.md`, dan `docs/decisions.md` (D51).
