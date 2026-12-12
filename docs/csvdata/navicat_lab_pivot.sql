-- Isi pivot panel-parameter untuk data yang sudah diimport lewat CSV/Navicat.
-- Jalankan setelah mtr_pemeriksaan_lab dan mtr_parameter_lab terisi.
-- Script mencari ID panel dari kode dan ID parameter dari nama/nilai rujukan;
-- tidak bergantung pada ID auto-increment tertentu.
-- Aman diulang: baris pivot yang sudah ada dilewati.

SET NAMES utf8mb4;
START TRANSACTION;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Hemoglobin' AND q.jenis_nilai = 'numerik' AND q.satuan = 'g/dL' AND q.nilai_rujukan_min = 13.4 AND q.nilai_rujukan_max = 17.7
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Lekosit' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 4700 AND q.nilai_rujukan_max = 10300
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 3, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Trombosit' AND q.jenis_nilai = 'numerik' AND q.satuan = '/mm3' AND q.nilai_rujukan_min = 150000 AND q.nilai_rujukan_max = 450000
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 4, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HCT' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 35 AND q.nilai_rujukan_max = 54
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 5, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'LED' AND q.jenis_nilai = 'numerik' AND q.satuan = '/JAMII' AND q.nilai_rujukan_min = 0 AND q.nilai_rujukan_max = 15
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 6, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HITUNG JENIS - Eosinofil' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 1 AND q.nilai_rujukan_max = 3
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 7, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HITUNG JENIS - Basofil' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 0 AND q.nilai_rujukan_max = 1
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 8, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HITUNG JENIS - Neutrofil' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 50 AND q.nilai_rujukan_max = 70
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 9, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HITUNG JENIS - Limfosit' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 17 AND q.nilai_rujukan_max = 48
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 10, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HITUNG JENIS - Monosit' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 4 AND q.nilai_rujukan_max = 10
WHERE p.kode = 'DARAH-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Eosinofiil' AND q.jenis_nilai = 'numerik' AND q.satuan = '/cmm' AND q.nilai_rujukan_min = 25 AND q.nilai_rujukan_max = 450
WHERE p.kode = 'EOSINOFIL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Golongan darah' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'GOL-DARAH-ABO'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Eritrosit' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HAPUSAN-DARAH'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Lekosit' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HAPUSAN-DARAH'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 3, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Trombosit' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HAPUSAN-DARAH'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 4, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Kesan' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HAPUSAN-DARAH'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Hemoglobin' AND q.jenis_nilai = 'numerik' AND q.satuan = 'g/dL' AND q.nilai_rujukan_min = 11.4 AND q.nilai_rujukan_max = 19
WHERE p.kode = 'HB'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'KPTT' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'KPTT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'PPT' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'PPT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Waktu Pembekuan (CT)' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WAKTU-PEMBEKUAN-CT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Waktu Pendarahan (BT)' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WAKTU-PENDARAHAN-BT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Calcium' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dl' AND q.nilai_rujukan_min = 8.1 AND q.nilai_rujukan_max = 10.4
WHERE p.kode = 'CALCIUM'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Chlorida' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mMol/L' AND q.nilai_rujukan_min = 98 AND q.nilai_rujukan_max = 107
WHERE p.kode = 'CHLORIDA'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Kalium' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mEq/L' AND q.nilai_rujukan_min = 3.5 AND q.nilai_rujukan_max = 5.3
WHERE p.kode = 'KALIUM'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Natrium' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mMol/L' AND q.nilai_rujukan_min = 135 AND q.nilai_rujukan_max = 148
WHERE p.kode = 'NATRIUM'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Serum Creatinin' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 0.8 AND q.nilai_rujukan_max = 1.52
WHERE p.kode = 'SERUM-CREATININ'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Ureum' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 10 AND q.nilai_rujukan_max = 50
WHERE p.kode = 'UREUM-BUN'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Uric Acid' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 3.4 AND q.nilai_rujukan_max = 7
WHERE p.kode = 'URIC-ACID'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Makroskopis - Warna' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Makroskopis - Konsistensi' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 3, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Makroskopis - Darah' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 4, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Makroskopis - Lendir' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 5, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Makroskopis - Bau' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 6, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Mikroskopis - Epithel' AND q.jenis_nilai = 'numerik' AND q.satuan = '/lpk' AND q.nilai_rujukan_min = 0 AND q.nilai_rujukan_max = 2
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 7, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Mikroskopis - Eritrosit' AND q.jenis_nilai = 'numerik' AND q.satuan = '/lpb' AND q.nilai_rujukan_min = 0 AND q.nilai_rujukan_max = 1
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 8, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Mikroskopis - Leukosit' AND q.jenis_nilai = 'numerik' AND q.satuan = '/lpb' AND q.nilai_rujukan_min = 0 AND q.nilai_rujukan_max = 2
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 9, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sisa Makanan - Kristal' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 10, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sisa Makanan - Amorph' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 11, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sisa Makanan - Telur' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 12, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sisa Makanan - Kista' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 13, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sisa Makanan - Amoeba' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 14, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Lain- Lain - Sisa Serat Otot Polos' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'FAECES-LENGKAP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Albumin' AND q.jenis_nilai = 'numerik' AND q.satuan = 'g/dL' AND q.nilai_rujukan_min = 3.8 AND q.nilai_rujukan_max = 5.1
WHERE p.kode = 'ALBUMIN'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Billirubin Total' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 1.1
WHERE p.kode = 'BILLIRUBIN-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Billirubin Direct' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 0.2 AND q.nilai_rujukan_max = 0.52
WHERE p.kode = 'BILLIRUBIN-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 3, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Billirubin Indirect' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 0.36 AND q.nilai_rujukan_max = 0.96
WHERE p.kode = 'BILLIRUBIN-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Gamma GT' AND q.jenis_nilai = 'numerik' AND q.satuan = 'U/L' AND q.nilai_rujukan_min = 11 AND q.nilai_rujukan_max = 50
WHERE p.kode = 'GAMMA-GT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Globulin' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 0.3 AND q.nilai_rujukan_max = 3.6
WHERE p.kode = 'GLOBULIN'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Protein Total' AND q.jenis_nilai = 'numerik' AND q.satuan = 'U/L' AND q.nilai_rujukan_min = 6.6 AND q.nilai_rujukan_max = 8.7
WHERE p.kode = 'PROTEIN-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'SGOT' AND q.jenis_nilai = 'numerik' AND q.satuan = 'U/L' AND q.nilai_rujukan_max = 37
WHERE p.kode = 'SGOT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'SGPT' AND q.jenis_nilai = 'numerik' AND q.satuan = 'U/L' AND q.nilai_rujukan_max = 42
WHERE p.kode = 'SGPT'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Glucosa 2 Jam PP' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 125
WHERE p.kode = 'GLUCOSA-2-JAM-PP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Glucosa Puasa' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 70 AND q.nilai_rujukan_max = 110
WHERE p.kode = 'GLUCOSA-PUASA'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HbA-1C' AND q.jenis_nilai = 'numerik' AND q.satuan = '%' AND q.nilai_rujukan_min = 4.2 AND q.nilai_rujukan_max = 6.2
WHERE p.kode = 'HBA-1C'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Sewaktu' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 170
WHERE p.kode = 'SEWAKTU'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'FT-4 ( Free T - 4 )' AND q.jenis_nilai = 'numerik' AND q.satuan = 'ng/dl' AND q.nilai_rujukan_min = 0.8 AND q.nilai_rujukan_max = 2
WHERE p.kode = 'FT-4-FREE-T-4'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'T3' AND q.jenis_nilai = 'numerik' AND q.satuan = 'ng/ml' AND q.nilai_rujukan_min = 0.69 AND q.nilai_rujukan_max = 2.02
WHERE p.kode = 'T3'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'T4' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mikrogram/dl' AND q.nilai_rujukan_min = 4.4 AND q.nilai_rujukan_max = 10.8
WHERE p.kode = 'T4'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'TF-3 ( Free T-3 )' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'TF-3-FREE-T-3'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'TSHS' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mIU/L' AND q.nilai_rujukan_min = 0.4 AND q.nilai_rujukan_max = 6.2
WHERE p.kode = 'TSHS'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'ANA TEST' AND q.jenis_nilai = 'numerik' AND q.satuan = 'UNITS' AND q.nilai_rujukan_max = 20
WHERE p.kode = 'ANA-TEST'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Hbs Ag' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HBS-AG'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Anti Hbs Ag Titer' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'HBS-AG'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'IGM SALMONELLA (Tubex TF)' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'IGM-SALMONELLA-TUBEX'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'WIDAL - Typi O' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WIDAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 2, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'WIDAL - Typi H' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WIDAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 3, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'WIDAL - Paratypi A' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WIDAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 4, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'WIDAL - Paratypi B' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'WIDAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'HDL Cholesterol' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 55
WHERE p.kode = 'CHOLESTEROL-HDL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'LDL Cholesterol' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 150
WHERE p.kode = 'CHOLESTEROL-LDL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Cholesterol Total' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 200
WHERE p.kode = 'CHOLESTEROL-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Lipid Total' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_min = 450 AND q.nilai_rujukan_max = 1000
WHERE p.kode = 'LIPID-TOTAL'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Trigliserida' AND q.jenis_nilai = 'numerik' AND q.satuan = 'mg/dL' AND q.nilai_rujukan_max = 150
WHERE p.kode = 'TRIGLISERIDA'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'AFP' AND q.jenis_nilai = 'numerik' AND q.satuan = 'ng/dl' AND q.nilai_rujukan_max = 8.5
WHERE p.kode = 'AFP'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'Ca-125' AND q.jenis_nilai = 'numerik' AND q.satuan = 'U/ml' AND q.nilai_rujukan_max = 35
WHERE p.kode = 'CA-125'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'CEA' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'CEA'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'M.C.A.' AND q.jenis_nilai = 'kualitatif' AND (q.satuan IS NULL OR q.satuan = '')
WHERE p.kode = 'M-C-A'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

INSERT INTO `mtr_pemeriksaan_lab_parameter`
(`pemeriksaan_lab_id`,`parameter_lab_id`,`urutan`,`created_at`,`updated_at`)
SELECT p.id, q.id, 1, NOW(), NOW()
FROM `mtr_pemeriksaan_lab` p
JOIN `mtr_parameter_lab` q ON q.nama_parameter = 'PSA' AND q.jenis_nilai = 'numerik' AND q.satuan = 'ng/dl' AND q.nilai_rujukan_max = 4
WHERE p.kode = 'PSA'
  AND NOT EXISTS (
    SELECT 1 FROM `mtr_pemeriksaan_lab_parameter` x
    WHERE x.pemeriksaan_lab_id = p.id AND x.parameter_lab_id = q.id
  )
LIMIT 1;

COMMIT;

-- Verifikasi:
-- SELECT COUNT(*) AS pivot FROM mtr_pemeriksaan_lab_parameter;
-- Target jika semua data lengkap: 78 baris.
-- Jika kurang, cek panel/parameter yang tidak cocok (nama, satuan, atau nilai rujukan).
