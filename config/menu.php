<?php

/**
 * Daftar menu aplikasi (sumber kebenaran).
 * - 'kode'  : kontrak dengan middleware izin & sys_hak_akses. JANGAN diubah setelah dipakai.
 * - 'rute'  : NAMA route (bukan URL). Menu grup tidak punya 'rute'.
 * - Jalankan `php artisan menu:sinkron` setiap kali file ini berubah / saat deploy.
 */
return [
    ['kode' => 'dasbor', 'nama' => 'Dasbor', 'ikon' => 'bi-speedometer2', 'rute' => 'dashboard'],

    ['kode' => 'pendaftaran', 'nama' => 'Pendaftaran', 'ikon' => 'bi-person-plus', 'anak' => [
        ['kode' => 'pendaftaran.pasien',      'nama' => 'Data Pasien',             'rute' => 'pasien.index'],
        ['kode' => 'pendaftaran.kunjungan',   'nama' => 'Kunjungan & Antrean',     'rute' => 'kunjungan.index'],
        ['kode' => 'pendaftaran.antrean',     'nama' => 'Antrean per Poli',        'rute' => 'antrean.index'],
        ['kode' => 'pendaftaran.ttv',         'nama' => 'Pemeriksaan TTV',         'rute' => 'ttv.index'],
        ['kode' => 'pendaftaran.lab_mandiri', 'nama' => 'Pendaftaran Lab Mandiri', 'rute' => 'lab-mandiri.index'],
        ['kode' => 'pendaftaran.radiologi_mandiri', 'nama' => 'Pendaftaran Radiologi Mandiri', 'rute' => 'radiologi-mandiri.index'],
    ]],

    ['kode' => 'erm', 'nama' => 'Poli & Rekam Medis', 'ikon' => 'bi-clipboard2-pulse', 'anak' => [
        ['kode' => 'erm.pemeriksaan', 'nama' => 'Pemeriksaan (SOAP)', 'rute' => 'pemeriksaan.index'],
        ['kode' => 'erm.resep',       'nama' => 'e-Resep',             'rute' => 'resep.index'],
        ['kode' => 'erm.rujukan_lab', 'nama' => 'Rujukan Lab',         'rute' => 'rujukan-lab.index'],
        ['kode' => 'erm.rujukan_radiologi', 'nama' => 'Rujukan Radiologi', 'rute' => 'rujukan-radiologi.index'],
    ]],

    ['kode' => 'lab', 'nama' => 'Laboratorium', 'ikon' => 'bi-eyedropper', 'anak' => [
        ['kode' => 'lab.antrean', 'nama' => 'Antrean Lab', 'rute' => 'lab-antrean.index'],
        ['kode' => 'lab.hasil',   'nama' => 'Hasil Lab',   'rute' => 'lab-hasil.index'],
        ['kode' => 'lab.spesimen',  'nama' => 'Pengambilan Spesimen', 'rute' => 'spesimen.index'],
        ['kode' => 'lab.kasir',     'nama' => 'Kasir Lab',            'rute' => 'lab-kasir.index'],
        ['kode' => 'lab.shift',     'nama' => 'Shift Kasir',          'rute' => 'lab-shift.index'],
    ]],

    ['kode' => 'rad', 'nama' => 'Radiologi', 'ikon' => 'bi-camera', 'anak' => [
        ['kode' => 'rad.antrean', 'nama' => 'Antrean Radiologi', 'rute' => 'radiologi-antrean.index'],
        ['kode' => 'rad.hasil',   'nama' => 'Hasil Radiologi',   'rute' => 'radiologi-hasil.index'],
    ]],

    ['kode' => 'apotek', 'nama' => 'Apotek & Farmasi', 'ikon' => 'bi-capsule', 'anak' => [
        ['kode' => 'apotek.resep',          'nama' => 'Validasi & Racik Resep', 'rute' => 'apotek-resep.index'],
        ['kode' => 'apotek.penjualan',      'nama' => 'Penjualan Umum',         'rute' => 'penjualan-umum.index'],
        ['kode' => 'apotek.stok',           'nama' => 'Stok Obat',              'rute' => 'stok.index'],
        ['kode' => 'apotek.retur_pasien',   'nama' => 'Retur dari Pasien',      'rute' => 'retur-pasien.index'],
        ['kode' => 'apotek.opname',         'nama' => 'Stock Opname',           'rute' => 'opname.index'],
        ['kode' => 'apotek.kasir',          'nama' => 'Kasir Apotek',           'rute' => 'apotek-kasir.index'],
        ['kode' => 'apotek.shift',          'nama' => 'Shift Kasir',            'rute' => 'apotek-shift.index'],
        ['kode' => 'apotek.setoran_dokter', 'nama' => 'Setoran Dokter',         'rute' => 'apotek-setoran-dokter.index'],
    ]],

    ['kode' => 'pembelian', 'nama' => 'Pembelian', 'ikon' => 'bi-cart3', 'anak' => [
        ['kode' => 'apotek.penerimaan',     'nama' => 'Obat Masuk',             'rute' => 'penerimaan.index'],
        ['kode' => 'apotek.history_pembelian', 'nama' => 'History Pembelian',   'rute' => 'history-pembelian.index'],
        ['kode' => 'apotek.jatuh_tempo',    'nama' => 'Jatuh Tempo',       'rute' => 'jatuh-tempo.index'],
        ['kode' => 'apotek.kartu_stok',     'nama' => 'Kartu Stock',       'rute' => 'kartu-stok.index'],
        ['kode' => 'apotek.mutasi_penyesuaian', 'nama' => 'Mutasi & Penyesuaian', 'rute' => 'mutasi-penyesuaian.index'],
        ['kode' => 'apotek.retur_supplier', 'nama' => 'Retur ke Supplier',      'rute' => 'retur-supplier.index'],
    ]],

    ['kode' => 'laporan', 'nama' => 'Laporan', 'ikon' => 'bi-clipboard-data', 'anak' => [
        ['kode' => 'laporan.shift',          'nama' => 'Rekap Shift',      'rute' => 'laporan-shift.index'],
        ['kode' => 'laporan.apotek',         'nama' => 'Lap. Apotek',       'rute' => 'laporan-apotek.index'],
        ['kode' => 'laporan.lab',            'nama' => 'Pendapatan Lab',   'rute' => 'laporan-lab.index'],
        ['kode' => 'laporan.setoran_dokter', 'nama' => 'Setoran Dokter',   'rute' => 'laporan-setoran-dokter.index'],
    ]],

    ['kode' => 'master', 'nama' => 'Data Master', 'ikon' => 'bi-database', 'anak' => [
        ['kode' => 'master.dokter',          'nama' => 'Dokter',          'rute' => 'dokter.index'],
        ['kode' => 'master.poli',            'nama' => 'Poli',            'rute' => 'poli.index'],
        ['kode' => 'master.obat',            'nama' => 'Obat',            'rute' => 'obat.index'],
        ['kode' => 'master.kategori_obat',   'nama' => 'Kategori Obat',   'rute' => 'kategori-obat.index'],
        ['kode' => 'master.satuan',          'nama' => 'Satuan',          'rute' => 'satuan.index'],
        ['kode' => 'master.racikan',         'nama' => 'Menu Racikan',    'rute' => 'racikan.index'],
        ['kode' => 'master.supplier',        'nama' => 'Supplier / PBF',  'rute' => 'supplier.index'],
        ['kode' => 'master.tindakan',        'nama' => 'Tindakan Medis',  'rute' => 'tindakan.index'],
        ['kode' => 'master.pemeriksaan_lab', 'nama' => 'Pemeriksaan Lab', 'rute' => 'pemeriksaan-lab.index'],
        ['kode' => 'master.parameter_lab',   'nama' => 'Parameter Lab',   'rute' => 'parameter-lab.index'],
        ['kode' => 'master.radiologi',       'nama' => 'Radiologi',       'rute' => 'radiologi.index'],
        ['kode' => 'master.icd10',           'nama' => 'ICD-10',          'rute' => 'icd10.index'],
        ['kode' => 'master.metode_bayar',    'nama' => 'Metode Bayar',    'rute' => 'metode-bayar.index'],
        ['kode' => 'master.nakes',  'nama' => 'Tenaga Kesehatan', 'rute' => 'nakes.index'],
        ['kode' => 'master.lokasi', 'nama' => 'Lokasi',           'rute' => 'lokasi.index'],
    ]],

    ['kode' => 'satusehat', 'nama' => 'SATUSEHAT', 'ikon' => 'bi-cloud-arrow-up', 'anak' => [
        ['kode' => 'satusehat.sinkronisasi', 'nama' => 'Monitor & Re-sync', 'rute' => 'satusehat.index'],
        ['kode' => 'satusehat.pemetaan', 'nama' => 'Kesiapan Data', 'rute' => 'satusehat-pemetaan.index'],
    ]],

    ['kode' => 'sistem', 'nama' => 'Sistem', 'ikon' => 'bi-gear', 'anak' => [
        ['kode' => 'sistem.pengguna',   'nama' => 'Pengguna',      'rute' => 'pengguna.index'],
        ['kode' => 'sistem.peran',      'nama' => 'Peran',         'rute' => 'peran.index'],
        ['kode' => 'sistem.hak_akses',  'nama' => 'Hak Akses',     'rute' => 'hak-akses.index'],
        ['kode' => 'sistem.pengaturan', 'nama' => 'Pengaturan',    'rute' => 'pengaturan.index'],
        ['kode' => 'sistem.log',        'nama' => 'Log Aktivitas', 'rute' => 'log-aktivitas.index'],
    ]],
];
