-- Import master laboratorium untuk database UJI.
-- Sumber: docs/csvdata/import_lab_panel.csv + import_lab_parameter.csv.
-- Jalankan di database uji yang tabel lab-nya masih kosong.
-- Backup dulu. Script ini INSERT, bukan UPDATE; ID panel/parameter eksplisit.
-- LOINC, SNOMED spesimen, dan UCUM sengaja NULL; isi lewat UI setelah import.
-- Jangan jalankan jika mtr_pemeriksaan_lab sudah berisi data dengan ID sama.

SET NAMES utf8mb4;
START TRANSACTION;

-- Panel (47 baris)
-- 1. DARAH-LENGKAP — Darah Lengkap | tarif 70000 | Header cetak: DARAH LENGKAP
-- 2. EOSINOFIL — Eosinofil | tarif 0 | Header cetak: DARAH RUTIN; Harga belum ada di daftar harga
-- 3. GOL-DARAH-ABO — Gol. Darah ABO | tarif 0 | Header cetak: HEMATOLOGI; Harga belum ada di daftar harga
-- 4. HAPUSAN-DARAH — Hapusan Darah | tarif 0 | Header cetak: HAPUSAN. DARAH TEPI; Harga belum ada di daftar harga
-- 5. HB — HB | tarif 0 | Header cetak: DARAH RUTIN; Harga belum ada di daftar harga
-- 6. KPTT — KPTT | tarif 0 | Header cetak: DARAH RUTIN; Harga belum ada di daftar harga
-- 7. PPT — PPT | tarif 0 | Header cetak: DARAH RUTIN; Harga belum ada di daftar harga
-- 8. WAKTU-PEMBEKUAN-CT — Waktu Pembekuan (CT) | tarif 0 | Header cetak: DARAH LENGKAP; Harga belum ada di daftar harga
-- 9. WAKTU-PENDARAHAN-BT — Waktu Pendarahan (BT) | tarif 0 | Header cetak: DARAH LENGKAP; Harga belum ada di daftar harga
-- 10. CALCIUM — Calcium | tarif 0 | Header cetak: ELEKTROLIT; Harga belum ada di daftar harga
-- 11. CHLORIDA — Chlorida | tarif 0 | Header cetak: ELEKTROLIT; Harga belum ada di daftar harga
-- 12. KALIUM — Kalium | tarif 0 | Header cetak: ELEKTROLIT; Harga belum ada di daftar harga
-- 13. NATRIUM — Natrium | tarif 0 | Header cetak: ELEKTROLIT; Harga belum ada di daftar harga
-- 14. SERUM-CREATININ — Serum Creatinin | tarif 0 | Header cetak: FAAL GINJAL; Harga paket Fungsi ginjal; jangan diisi per panel
-- 15. UREUM-BUN — Ureum (BUN) | tarif 0 | Header cetak: FAAL GINJAL; Harga paket Fungsi ginjal; jangan diisi per panel
-- 16. URIC-ACID — Uric Acid | tarif 0 | Header cetak: FAAL GINJAL; Harga paket Fungsi ginjal; jangan diisi per panel
-- 17. FAECES-LENGKAP — Faeces Lengkap | tarif 40000 | Header cetak: FAECES LENGKAP
-- 18. ALBUMIN — Albumin | tarif 0 | Header cetak: FUNGSI LIVER; Harga paket Fungsi liver; jangan diisi per panel
-- 19. BILLIRUBIN-TOTAL — Billirubin Total | tarif 0 | Header cetak: FUNGSI LIVER; Header panel muncul setelah parameter di CSV; Harga paket Fungsi liver; jangan diisi per panel
-- 20. GAMMA-GT — Gamma GT | tarif 0 | Header cetak: FUNGSI LIVER; Harga paket Fungsi liver; jangan diisi per panel
-- 21. GLOBULIN — Globulin | tarif 0 | Header cetak: FUNGSI LIVER; Header panel muncul setelah parameter di CSV; Harga paket Fungsi liver; jangan diisi per panel
-- 22. PROTEIN-TOTAL — Protein Total | tarif 0 | Header cetak: FUNGSI LIVER; Harga paket Fungsi liver; jangan diisi per panel
-- 23. SGOT — SGOT | tarif 0 | Header cetak: FUNGSI LIVER; Harga paket Fungsi liver; jangan diisi per panel
-- 24. SGPT — SGPT | tarif 0 | Header cetak: FUNGSI LIVER; Harga paket Fungsi liver; jangan diisi per panel
-- 25. GLUCOSA-2-JAM-PP — Glucosa 2 Jam PP | tarif 0 | Header cetak: GULA DARAH; Harga belum ada di daftar harga
-- 26. GLUCOSA-PUASA — Glucosa Puasa | tarif 25000 | Header cetak: GULA DARAH
-- 27. HBA-1C — HbA-1C | tarif 250000 | Header cetak: GULA DARAH
-- 28. SEWAKTU — Sewaktu | tarif 25000 | Header cetak: GULA DARAH
-- 29. FT-4-FREE-T-4 — FT-4 (Free T-4 ) | tarif 490000 | Header cetak: ENDOKRINOLOGI / HORMON
-- 30. T3 — T3 | tarif 0 | Header cetak: ENDOKRINOLOGI / HORMON; Harga belum ada di daftar harga
-- 31. T4 — T4 | tarif 0 | Header cetak: ENDOKRINOLOGI / HORMON; Harga belum ada di daftar harga
-- 32. TF-3-FREE-T-3 — TF-3 ( Free T-3 ) | tarif 0 | Header cetak: ENDOKRINOLOGI / HORMON; Harga belum ada di daftar harga
-- 33. TSHS — TSHS | tarif 245000 | Header cetak: ENDOKRINOLOGI / HORMON
-- 34. ANA-TEST — ANA TEST | tarif 550000 | Header cetak: IMUNO SEROLOGI; Header panel muncul setelah parameter di CSV
-- 35. HBS-AG — Hbs Ag | tarif 0 | Header cetak: IMUNO SEROLOGI; Harga belum ada di daftar harga
-- 36. IGM-SALMONELLA-TUBEX — IGM SALMONELLA (Tubex TF) | tarif 0 | Header cetak: IMUNO SEROLOGI; Harga belum ada di daftar harga
-- 37. WIDAL — WIDAL | tarif 30000 | Header cetak: IMUNO SEROLOGI
-- 38. CHOLESTEROL-HDL — Cholesterol HDL | tarif 0 | Header cetak: LEMAK LENGKAP; Harga paket Lemak lengkap; jangan diisi per panel
-- 39. CHOLESTEROL-LDL — Cholesterol LDL | tarif 0 | Header cetak: LEMAK LENGKAP; Harga paket Lemak lengkap; jangan diisi per panel
-- 40. CHOLESTEROL-TOTAL — Cholesterol Total | tarif 0 | Header cetak: LEMAK LENGKAP; Harga paket Lemak lengkap; jangan diisi per panel
-- 41. LIPID-TOTAL — Lipid Total | tarif 0 | Header cetak: LEMAK LENGKAP; Harga paket Lemak lengkap; jangan diisi per panel
-- 42. TRIGLISERIDA — Trigliserida | tarif 0 | Header cetak: LEMAK LENGKAP; Harga paket Lemak lengkap; jangan diisi per panel
-- 43. AFP — AFP | tarif 325000 | Header cetak: PENANDA TUMOR
-- 44. CA-125 — Ca-125 | tarif 585000 | Header cetak: PENANDA TUMOR
-- 45. CEA — CEA | tarif 300000 | Header cetak: PENANDA TUMOR
-- 46. M-C-A — M.C.A. | tarif 0 | Header cetak: PENANDA TUMOR; Harga belum ada di daftar harga
-- 47. PSA — PSA | tarif 370000 | Header cetak: PENANDA TUMOR
INSERT INTO `mtr_pemeriksaan_lab`
(`id`,`kode`,`nama`,`bidang`,`kode_loinc`,`nama_loinc`,`kode_spesimen`,`nama_spesimen`,`tarif`,`aktif`,`created_at`,`updated_at`) VALUES
(1,'DARAH-LENGKAP','Darah Lengkap','HEMATOLOGI',NULL,NULL,NULL,NULL,70000,1,NOW(),NOW()),
(2,'EOSINOFIL','Eosinofil','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(3,'GOL-DARAH-ABO','Gol. Darah ABO','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(4,'HAPUSAN-DARAH','Hapusan Darah','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(5,'HB','HB','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(6,'KPTT','KPTT','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(7,'PPT','PPT','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(8,'WAKTU-PEMBEKUAN-CT','Waktu Pembekuan (CT)','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(9,'WAKTU-PENDARAHAN-BT','Waktu Pendarahan (BT)','HEMATOLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(10,'CALCIUM','Calcium','ELEKTROLIT',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(11,'CHLORIDA','Chlorida','ELEKTROLIT',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(12,'KALIUM','Kalium','ELEKTROLIT',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(13,'NATRIUM','Natrium','ELEKTROLIT',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(14,'SERUM-CREATININ','Serum Creatinin','FAAL GINJAL',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(15,'UREUM-BUN','Ureum (BUN)','FAAL GINJAL',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(16,'URIC-ACID','Uric Acid','FAAL GINJAL',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(17,'FAECES-LENGKAP','Faeces Lengkap','FAECES',NULL,NULL,NULL,NULL,40000,1,NOW(),NOW()),
(18,'ALBUMIN','Albumin','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(19,'BILLIRUBIN-TOTAL','Billirubin Total','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(20,'GAMMA-GT','Gamma GT','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(21,'GLOBULIN','Globulin','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(22,'PROTEIN-TOTAL','Protein Total','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(23,'SGOT','SGOT','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(24,'SGPT','SGPT','TEST FUNGSI HATI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(25,'GLUCOSA-2-JAM-PP','Glucosa 2 Jam PP','GULA DARAH',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(26,'GLUCOSA-PUASA','Glucosa Puasa','GULA DARAH',NULL,NULL,NULL,NULL,25000,1,NOW(),NOW()),
(27,'HBA-1C','HbA-1C','GULA DARAH',NULL,NULL,NULL,NULL,250000,1,NOW(),NOW()),
(28,'SEWAKTU','Sewaktu','GULA DARAH',NULL,NULL,NULL,NULL,25000,1,NOW(),NOW()),
(29,'FT-4-FREE-T-4','FT-4 (Free T-4 )','ENDOKRINOLOGI / HORMON',NULL,NULL,NULL,NULL,490000,1,NOW(),NOW()),
(30,'T3','T3','ENDOKRINOLOGI / HORMON',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(31,'T4','T4','ENDOKRINOLOGI / HORMON',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(32,'TF-3-FREE-T-3','TF-3 ( Free T-3 )','ENDOKRINOLOGI / HORMON',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(33,'TSHS','TSHS','ENDOKRINOLOGI / HORMON',NULL,NULL,NULL,NULL,245000,1,NOW(),NOW()),
(34,'ANA-TEST','ANA TEST','IMUNO SEROLOGI',NULL,NULL,NULL,NULL,550000,1,NOW(),NOW()),
(35,'HBS-AG','Hbs Ag','IMUNO SEROLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(36,'IGM-SALMONELLA-TUBEX','IGM SALMONELLA (Tubex TF)','IMUNO SEROLOGI',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(37,'WIDAL','WIDAL','IMUNO SEROLOGI',NULL,NULL,NULL,NULL,30000,1,NOW(),NOW()),
(38,'CHOLESTEROL-HDL','Cholesterol HDL','LEMAK',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(39,'CHOLESTEROL-LDL','Cholesterol LDL','LEMAK',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(40,'CHOLESTEROL-TOTAL','Cholesterol Total','LEMAK',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(41,'LIPID-TOTAL','Lipid Total','LEMAK',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(42,'TRIGLISERIDA','Trigliserida','LEMAK',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(43,'AFP','AFP','PENANDA TUMOR',NULL,NULL,NULL,NULL,325000,1,NOW(),NOW()),
(44,'CA-125','Ca-125','PENANDA TUMOR',NULL,NULL,NULL,NULL,585000,1,NOW(),NOW()),
(45,'CEA','CEA','PENANDA TUMOR',NULL,NULL,NULL,NULL,300000,1,NOW(),NOW()),
(46,'M-C-A','M.C.A.','PENANDA TUMOR',NULL,NULL,NULL,NULL,0,1,NOW(),NOW()),
(47,'PSA','PSA','PENANDA TUMOR',NULL,NULL,NULL,NULL,370000,1,NOW(),NOW());

-- Parameter (78 baris)
INSERT INTO `mtr_parameter_lab`
(`id`,`nama_parameter`,`kode_loinc`,`nama_loinc`,`satuan`,`satuan_ucum`,`jenis_nilai`,`nilai_rujukan_min`,`nilai_rujukan_max`,`keterangan_rujukan`,`created_at`,`updated_at`) VALUES
(1,'Hemoglobin',NULL,NULL,'g/dL',NULL,'numerik',13.4,17.7,'L: 13.4 - 17.7 g/dL; P: 11.4 - 15.1 g/dL',NOW(),NOW()),
(2,'Lekosit',NULL,NULL,'mg/dL',NULL,'numerik',4700,10300,'L: 4700 - 10300 mg/dL; P: 4300 - 11300 mg/dL',NOW(),NOW()),
(3,'Trombosit',NULL,NULL,'/mm3',NULL,'numerik',150000,450000,'L: 150000 - 450000 /mm3; P: 150000 - 450000 /mm3',NOW(),NOW()),
(4,'HCT',NULL,NULL,'%',NULL,'numerik',35,54,'L: 35 - 54 %; P: 35 - 54 %',NOW(),NOW()),
(5,'LED',NULL,NULL,'/JAMII',NULL,'numerik',0,15,'L: 0 - 15 /JAMII; P: 0 - 15 /JAMII',NOW(),NOW()),
(6,'HITUNG JENIS - Eosinofil',NULL,NULL,'%',NULL,'numerik',1,3,'L: 1 - 3 %; P: 1 - 3 %; Umur: 0 - 7000 @Bulan',NOW(),NOW()),
(7,'HITUNG JENIS - Basofil',NULL,NULL,'%',NULL,'numerik',0,1,'L: 0 - 1 %; P: 0 - 1 %',NOW(),NOW()),
(8,'HITUNG JENIS - Neutrofil',NULL,NULL,'%',NULL,'numerik',50,70,'L: 50 - 70 %; P: 50 - 70 %; Umur: 0 - 7000 @Bulan',NOW(),NOW()),
(9,'HITUNG JENIS - Limfosit',NULL,NULL,'%',NULL,'numerik',17,48,'L: 17 - 48 %; P: 17 - 48 %',NOW(),NOW()),
(10,'HITUNG JENIS - Monosit',NULL,NULL,'%',NULL,'numerik',4,10,'L: 4 - 10 %; P: 4 - 10 %',NOW(),NOW()),
(11,'Eosinofiil',NULL,NULL,'/cmm',NULL,'numerik',25,450,'L: 25 - 450 /cmm; P: 25 - 450 /cmm',NOW(),NOW()),
(12,'Golongan darah',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(13,'Eritrosit',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(14,'Lekosit',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(15,'Trombosit',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(16,'Kesan',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(17,'Hemoglobin',NULL,NULL,'g/dL',NULL,'numerik',11.4,19,'L: 11.4 - 19 g/dL; P: 11.4 - 19 g/dL',NOW(),NOW()),
(18,'KPTT',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: 35-45 detik (selisih 7 dtk dari kontrol); P: 35-45 detik (selisih 7 dtk dari kontrol)',NOW(),NOW()),
(19,'PPT',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: 11 - 13 detik (selisih 2 dtk dari kontrol); P: 11 - 13 detik (selisih 2 dtk dari kontrol)',NOW(),NOW()),
(20,'Waktu Pembekuan (CT)',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: 6 - 12 Menit; P: 6 - 12 Menit',NOW(),NOW()),
(21,'Waktu Pendarahan (BT)',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: 1 - 3 Menit; P: 1 - 3 Menit',NOW(),NOW()),
(22,'Calcium',NULL,NULL,'mg/dl',NULL,'numerik',8.1,10.4,'L: 8.1 - 10.4 mg/dl; P: 8.1 - 10.4 mg/dl',NOW(),NOW()),
(23,'Chlorida',NULL,NULL,'mMol/L',NULL,'numerik',98,107,'L: 98 - 107 mMol/L; P: 98 - 107 mMol/L',NOW(),NOW()),
(24,'Kalium',NULL,NULL,'mEq/L',NULL,'numerik',3.5,5.3,'L: 3.5 - 5.3 mEq/L; P: 3.5 - 5.3 mEq/L',NOW(),NOW()),
(25,'Natrium',NULL,NULL,'mMol/L',NULL,'numerik',135,148,'L: 135 - 148 mMol/L; P: 135 - 148 mMol/L',NOW(),NOW()),
(26,'Serum Creatinin',NULL,NULL,'mg/dL',NULL,'numerik',0.8,1.52,'L: 0.8 - 1.52 mg/dL; P: 0.67 - 1.19 mg/dL',NOW(),NOW()),
(27,'Ureum',NULL,NULL,'mg/dL',NULL,'numerik',10,50,'L: 10 - 50 mg/dL; P: 10 - 50 mg/dL',NOW(),NOW()),
(28,'Uric Acid',NULL,NULL,'mg/dL',NULL,'numerik',3.4,7,'L: 3.4 - 7 mg/dL; P: 2.4 - 5.7 mg/dL',NOW(),NOW()),
(29,'Makroskopis - Warna',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(30,'Makroskopis - Konsistensi',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(31,'Makroskopis - Darah',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(32,'Makroskopis - Lendir',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(33,'Makroskopis - Bau',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(34,'Mikroskopis - Epithel',NULL,NULL,'/lpk',NULL,'numerik',0,2,'L: 0 - 2 /lpk; P: 0 - 2 /lpk',NOW(),NOW()),
(35,'Mikroskopis - Eritrosit',NULL,NULL,'/lpb',NULL,'numerik',0,1,'L: 0 - 1 /lpb; P: 0 - 1 /lpb',NOW(),NOW()),
(36,'Mikroskopis - Leukosit',NULL,NULL,'/lpb',NULL,'numerik',0,2,'L: 0 - 2 /lpb; P: 0 - 2 /lpb',NOW(),NOW()),
(37,'Sisa Makanan - Kristal',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(38,'Sisa Makanan - Amorph',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(39,'Sisa Makanan - Telur',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(40,'Sisa Makanan - Kista',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(41,'Sisa Makanan - Amoeba',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(42,'Lain- Lain - Sisa Serat Otot Polos',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(43,'Albumin',NULL,NULL,'g/dL',NULL,'numerik',3.8,5.1,'L: 3.8 - 5.1 g/dL; P: 3.8 - 5.1 g/dL',NOW(),NOW()),
(44,'Billirubin Total',NULL,NULL,'mg/dL',NULL,'numerik',NULL,1.1,'L: < 1.1 mg/dL; P: < 1.1 mg/dL',NOW(),NOW()),
(45,'Billirubin Direct',NULL,NULL,'mg/dL',NULL,'numerik',0.2,0.52,'L: 0.2 - 0.52 mg/dL; P: 0.2 - 0.52 mg/dL',NOW(),NOW()),
(46,'Billirubin Indirect',NULL,NULL,'mg/dL',NULL,'numerik',0.36,0.96,'L: 0.36 - 0.96 mg/dL; P: 0.36 - 0.96 mg/dL',NOW(),NOW()),
(47,'Gamma GT',NULL,NULL,'U/L',NULL,'numerik',11,50,'L: 11 - 50 U/L; P: 7 - 22 U/L',NOW(),NOW()),
(48,'Globulin',NULL,NULL,'mg/dL',NULL,'numerik',0.3,3.6,'L: 0.3 - 3.6 mg/dL; P: 0.3 - 3.6 mg/dL',NOW(),NOW()),
(49,'Protein Total',NULL,NULL,'U/L',NULL,'numerik',6.6,8.7,'L: 6.6 - 8.7 U/L; P: 6.6 - 8.7 U/L',NOW(),NOW()),
(50,'SGOT',NULL,NULL,'U/L',NULL,'numerik',NULL,37,'L: < 37 U/L; P: < 31 U/L',NOW(),NOW()),
(51,'SGPT',NULL,NULL,'U/L',NULL,'numerik',NULL,42,'L: < 42 U/L; P: < 32 U/L',NOW(),NOW()),
(52,'Glucosa 2 Jam PP',NULL,NULL,'mg/dL',NULL,'numerik',NULL,125,'L: < 125 mg/dL; P: < 125 mg/dL',NOW(),NOW()),
(53,'Glucosa Puasa',NULL,NULL,'mg/dL',NULL,'numerik',70,110,'L: 70 - 110 mg/dL; P: 70 - 110 mg/dL',NOW(),NOW()),
(54,'HbA-1C',NULL,NULL,'%',NULL,'numerik',4.2,6.2,'L: 4.2 - 6.2 %; P: 4.2 - 6.2 %',NOW(),NOW()),
(55,'Sewaktu',NULL,NULL,'mg/dL',NULL,'numerik',NULL,170,'L: < 170 mg/dL; P: < 170 mg/dL',NOW(),NOW()),
(56,'FT-4 ( Free T - 4 )',NULL,NULL,'ng/dl',NULL,'numerik',0.8,2,'L: 0.8 - 2 ng/dl; P: 0.8 - 2 ng/dl',NOW(),NOW()),
(57,'T3',NULL,NULL,'ng/ml',NULL,'numerik',0.69,2.02,'L: 0.69 - 2.02 ng/ml; P: 0.69 - 2.02 ng/ml',NOW(),NOW()),
(58,'T4',NULL,NULL,'mikrogram/dl',NULL,'numerik',4.4,10.8,'L: 4.4 - 10.8 mikrogram/dl; P: 4.8 - 10.8 mikrogram/dl',NOW(),NOW()),
(59,'TF-3 ( Free T-3 )',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(60,'TSHS',NULL,NULL,'mIU/L',NULL,'numerik',0.4,6.2,'L: 0.4 - 6.2 mIU/L; P: 0.4 - 6.2 mIU/L',NOW(),NOW()),
(61,'ANA TEST',NULL,NULL,'UNITS',NULL,'numerik',NULL,20,'L: < 20 UNITS; P: < 20 UNITS',NOW(),NOW()),
(62,'Hbs Ag',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Positif, Index > 1.1; P: Positif, Index > 1.1',NOW(),NOW()),
(63,'Anti Hbs Ag Titer',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Positif > 10,0 mIU/ml; P: Positif > 10,0 mIU/ml',NOW(),NOW()),
(64,'IGM SALMONELLA (Tubex TF)',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Score 0 - 2: Negatif; P: Score 0 - 2: Negatif',NOW(),NOW()),
(65,'WIDAL - Typi O',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Negatif; P: Negatif',NOW(),NOW()),
(66,'WIDAL - Typi H',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Negatif; P: Negatif',NOW(),NOW()),
(67,'WIDAL - Paratypi A',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Negatif; P: Negatif',NOW(),NOW()),
(68,'WIDAL - Paratypi B',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Negatif; P: Negatif',NOW(),NOW()),
(69,'HDL Cholesterol',NULL,NULL,'mg/dL',NULL,'numerik',55,NULL,'L: > 55 mg/dL; P: > 55 mg/dL',NOW(),NOW()),
(70,'LDL Cholesterol',NULL,NULL,'mg/dL',NULL,'numerik',NULL,150,'L: < 150 mg/dL; P: < 150 mg/dL',NOW(),NOW()),
(71,'Cholesterol Total',NULL,NULL,'mg/dL',NULL,'numerik',NULL,200,'L: < 200 mg/dL; P: < 200 mg/dL',NOW(),NOW()),
(72,'Lipid Total',NULL,NULL,'mg/dL',NULL,'numerik',450,1000,'L: 450 - 1000 mg/dL; P: 450 - 1000 mg/dL',NOW(),NOW()),
(73,'Trigliserida',NULL,NULL,'mg/dL',NULL,'numerik',NULL,150,'L: < 150 mg/dL; P: < 150 mg/dL',NOW(),NOW()),
(74,'AFP',NULL,NULL,'ng/dl',NULL,'numerik',NULL,8.5,'L: < 8.5 ng/dl; P: < 8.5 ng/dl',NOW(),NOW()),
(75,'Ca-125',NULL,NULL,'U/ml',NULL,'numerik',NULL,35,'L: < 35 U/ml; P: < 35 U/ml',NOW(),NOW()),
(76,'CEA',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,'L: Perokok : < 10 ng/mll; P: Perokok : < 10 ng/mll',NOW(),NOW()),
(77,'M.C.A.',NULL,NULL,NULL,NULL,'kualitatif',NULL,NULL,NULL,NOW(),NOW()),
(78,'PSA',NULL,NULL,'ng/dl',NULL,'numerik',NULL,4,'L: < 4 ng/dl; P: < 4 ng/dl',NOW(),NOW());

-- Pivot panel-parameter (78 baris)
INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`) VALUES
(1,1,1,NOW(),NOW()),
(1,2,2,NOW(),NOW()),
(1,3,3,NOW(),NOW()),
(1,4,4,NOW(),NOW()),
(1,5,5,NOW(),NOW()),
(1,6,6,NOW(),NOW()),
(1,7,7,NOW(),NOW()),
(1,8,8,NOW(),NOW()),
(1,9,9,NOW(),NOW()),
(1,10,10,NOW(),NOW()),
(2,11,1,NOW(),NOW()),
(3,12,1,NOW(),NOW()),
(4,13,1,NOW(),NOW()),
(4,14,2,NOW(),NOW()),
(4,15,3,NOW(),NOW()),
(4,16,4,NOW(),NOW()),
(5,17,1,NOW(),NOW()),
(6,18,1,NOW(),NOW()),
(7,19,1,NOW(),NOW()),
(8,20,1,NOW(),NOW()),
(9,21,1,NOW(),NOW()),
(10,22,1,NOW(),NOW()),
(11,23,1,NOW(),NOW()),
(12,24,1,NOW(),NOW()),
(13,25,1,NOW(),NOW()),
(14,26,1,NOW(),NOW()),
(15,27,1,NOW(),NOW()),
(16,28,1,NOW(),NOW()),
(17,29,1,NOW(),NOW()),
(17,30,2,NOW(),NOW()),
(17,31,3,NOW(),NOW()),
(17,32,4,NOW(),NOW()),
(17,33,5,NOW(),NOW()),
(17,34,6,NOW(),NOW()),
(17,35,7,NOW(),NOW()),
(17,36,8,NOW(),NOW()),
(17,37,9,NOW(),NOW()),
(17,38,10,NOW(),NOW()),
(17,39,11,NOW(),NOW()),
(17,40,12,NOW(),NOW()),
(17,41,13,NOW(),NOW()),
(17,42,14,NOW(),NOW()),
(18,43,1,NOW(),NOW()),
(19,44,1,NOW(),NOW()),
(19,45,2,NOW(),NOW()),
(19,46,3,NOW(),NOW()),
(20,47,1,NOW(),NOW()),
(21,48,1,NOW(),NOW()),
(22,49,1,NOW(),NOW()),
(23,50,1,NOW(),NOW()),
(24,51,1,NOW(),NOW()),
(25,52,1,NOW(),NOW()),
(26,53,1,NOW(),NOW()),
(27,54,1,NOW(),NOW()),
(28,55,1,NOW(),NOW()),
(29,56,1,NOW(),NOW()),
(30,57,1,NOW(),NOW()),
(31,58,1,NOW(),NOW()),
(32,59,1,NOW(),NOW()),
(33,60,1,NOW(),NOW()),
(34,61,1,NOW(),NOW()),
(35,62,1,NOW(),NOW()),
(35,63,2,NOW(),NOW()),
(36,64,1,NOW(),NOW()),
(37,65,1,NOW(),NOW()),
(37,66,2,NOW(),NOW()),
(37,67,3,NOW(),NOW()),
(37,68,4,NOW(),NOW()),
(38,69,1,NOW(),NOW()),
(39,70,1,NOW(),NOW()),
(40,71,1,NOW(),NOW()),
(41,72,1,NOW(),NOW()),
(42,73,1,NOW(),NOW()),
(43,74,1,NOW(),NOW()),
(44,75,1,NOW(),NOW()),
(45,76,1,NOW(),NOW()),
(46,77,1,NOW(),NOW()),
(47,78,1,NOW(),NOW());

COMMIT;

-- Verifikasi setelah import:
-- SELECT COUNT(*) AS panel FROM mtr_pemeriksaan_lab;       -- harus 47
-- SELECT COUNT(*) AS parameter FROM mtr_parameter_lab;   -- harus 78
-- SELECT COUNT(*) AS pivot FROM mtr_pemeriksaan_lab_parameter; -- harus 78
