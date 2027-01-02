<?php

namespace App\Services\Master;

use App\Models\Master\KategoriObat;
use App\Models\Master\Obat;
use App\Models\Master\Satuan;
use App\Models\Sys\LogAktivitas;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class ObatImporService
{
    private const MAKS_DILAPORKAN = 20;

    /** @var array<string, string> */
    private const ALIAS_SATUAN = [
        'capsul' => 'Kapsul',
        'kapsul' => 'Kapsul',
        'kaplet' => 'Kaplet',
        'tablet' => 'Tablet',
        'botol' => 'Botol',
        'biji' => 'Biji',
        'tube' => 'Tube',
        'strip' => 'Strip',
        'sachet' => 'Sachet',
        'box' => 'Box',
        'ampul' => 'Ampul',
        'pak' => 'Pak',
        'pen' => 'Pen',
        'suppositoria' => 'Suppositoria',
    ];

    /**
     * Impor katalog obat dari CSV sistem lama: ID Brg menjadi kode, Stock Limit
     * menjadi stok minimum apa adanya, Margin menjadi margin_persen bila
     * terisi, Golongan menjadi golongan bila terisi (default bebas).
     * Baris berkode/nama yang sudah ada dilewati (D57).
     *
     * @return array{ditambah: int, dilewati: int, rincianDilewati: array<int, array{baris: int, alasan: string}>}
     */
    public function impor(UploadedFile $berkas, User $oleh): array
    {
        ['siap' => $siap, 'dilewati' => $dilewati] = $this->bacaBerkas($berkas);

        $ringkasan = ['ditambah' => 0, 'dilewati' => count($dilewati)];

        DB::transaction(function () use ($siap, &$ringkasan, $oleh) {
            $satuanCache = [];
            $kategoriCache = [];

            foreach ($siap as $baris) {
                $satuan = $this->satuanUntuk($baris['satuan'], $satuanCache);
                $kategoriId = $baris['kategori'] !== null
                    ? $this->kategoriUntuk($baris['kategori'], $kategoriCache)
                    : null;

                Obat::create([
                    'kode' => $baris['kode'],
                    'nama' => $baris['nama'],
                    'kategori_obat_id' => $kategoriId,
                    'satuan_id' => $satuan->id,
                    'golongan' => $baris['golongan'],
                    'stok_minimum' => $baris['stok_minimum'],
                    'margin_persen' => $baris['margin_persen'],
                    'aktif' => true,
                ]);

                $ringkasan['ditambah']++;
            }

            LogAktivitas::catat($oleh, 'impor_obat', 'mtr_obat', null, [
                'ditambah' => $ringkasan['ditambah'],
                'dilewati' => $ringkasan['dilewati'],
            ]);
        });

        $ringkasan['rincianDilewati'] = array_slice($dilewati, 0, self::MAKS_DILAPORKAN);

        return $ringkasan;
    }

    /**
     * @return array{siap: array<int, array{kode: string, nama: string, satuan: string, kategori: ?string, stok_minimum: string, margin_persen: ?string, golongan: string}>, dilewati: array<int, array{baris: int, alasan: string}>}
     */
    private function bacaBerkas(UploadedFile $berkas): array
    {
        // shortcut: nama obat tidak boleh memuat baris baru, pindah ke fgetcsv bila suatu saat ada.
        $isi = (string) file_get_contents($berkas->getRealPath());
        $isi = (string) preg_replace('/^\xEF\xBB\xBF/', '', $isi);
        $baris = preg_split('/\r\n|\n|\r/', $isi) ?: [];
        $pemisah = $this->deteksiPemisah($baris);

        $kolom = null;
        $siap = [];
        $dilewati = [];
        $kodeDiFile = [];
        $namaDiFile = [];

        foreach ($baris as $index => $teks) {
            $nomor = $index + 1;
            $teks = trim($teks);

            if ($teks === '') {
                continue;
            }

            $sel = str_getcsv($teks, $pemisah);

            if ($kolom === null) {
                $kolom = $this->petaHeader($sel);

                continue;
            }

            $kode = trim((string) ($sel[$kolom['kode']] ?? ''));
            $nama = $this->normalisasiNama((string) ($sel[$kolom['nama']] ?? ''));
            $satuanMentah = trim((string) ($sel[$kolom['satuan']] ?? ''));
            $kategoriMentah = isset($kolom['kategori']) ? $this->normalisasiNama((string) ($sel[$kolom['kategori']] ?? '')) : '';
            $stokMentah = isset($kolom['stok_limit']) ? trim((string) ($sel[$kolom['stok_limit']] ?? '')) : '';
            $marginMentah = isset($kolom['margin']) ? trim((string) ($sel[$kolom['margin']] ?? '')) : '';
            $golonganMentah = isset($kolom['golongan']) ? mb_strtolower(trim((string) ($sel[$kolom['golongan']] ?? ''))) : '';

            if ($kode === '') {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Kode kosong.'];

                continue;
            }

            if (mb_strlen($kode) > 30) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Kode lebih dari 30 karakter.'];

                continue;
            }

            if ($nama === '') {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Nama obat kosong.'];

                continue;
            }

            if (mb_strlen($nama) > 200) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Nama obat lebih dari 200 karakter.'];

                continue;
            }

            if ($satuanMentah === '') {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Satuan kosong.'];

                continue;
            }

            if ($stokMentah !== '' && (! is_numeric($stokMentah) || bccomp($stokMentah, '0', 3) < 0)) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Stock Limit tidak valid.'];

                continue;
            }

            if ($marginMentah !== '' && (! is_numeric($marginMentah) || bccomp($marginMentah, '0', 3) < 0 || bccomp($marginMentah, '100', 3) > 0)) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Margin tidak valid.'];

                continue;
            }

            if ($golonganMentah !== '' && ! array_key_exists($golonganMentah, Obat::GOLONGAN)) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Golongan tidak valid.'];

                continue;
            }

            if (isset($kodeDiFile[$kode])) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => "Kode dobel di file, dipakai baris {$kodeDiFile[$kode]}."];

                continue;
            }

            $kunciNama = mb_strtolower($nama);

            if (isset($namaDiFile[$kunciNama])) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => "Nama dobel di file, dipakai baris {$namaDiFile[$kunciNama]}."];

                continue;
            }

            if (Obat::withTrashed()->where('kode', $kode)->exists()) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Kode sudah ada.'];

                continue;
            }

            if (Obat::withTrashed()->whereRaw('LOWER(nama) = ?', [$kunciNama])->exists()) {
                $dilewati[] = ['baris' => $nomor, 'alasan' => 'Nama sudah ada.'];

                continue;
            }

            $kodeDiFile[$kode] = $nomor;
            $namaDiFile[$kunciNama] = $nomor;

            $siap[] = [
                'kode' => $kode,
                'nama' => $nama,
                'satuan' => $this->satuanKanonikal($satuanMentah),
                'kategori' => $kategoriMentah !== '' ? $kategoriMentah : null,
                'stok_minimum' => $stokMentah !== '' ? $stokMentah : '0',
                'margin_persen' => $marginMentah !== '' ? $marginMentah : null,
                'golongan' => $golonganMentah !== '' ? $golonganMentah : 'bebas',
            ];
        }

        if ($kolom === null) {
            throw new InvalidArgumentException('Header CSV tidak lengkap. Kolom wajib: ID Brg, Nama (Unit), Satuan.');
        }

        return ['siap' => $siap, 'dilewati' => $dilewati];
    }

    /**
     * @param  array<int, string>  $sel
     * @return array<string, int>
     */
    private function petaHeader(array $sel): array
    {
        $alias = [
            'kode' => ['id brg', 'kode'],
            'nama' => ['nama (unit)', 'nama obat', 'nama'],
            'satuan' => ['satuan'],
            'kategori' => ['kategori'],
            'stok_limit' => ['stock limit', 'stok limit', 'stok minimum'],
            'margin' => ['margin', 'margin (%)', 'margin persen'],
            'golongan' => ['golongan'],
        ];

        $kolom = [];

        foreach ($sel as $i => $judul) {
            $kunci = mb_strtolower(trim((string) $judul));

            foreach ($alias as $field => $namaAlias) {
                if (! isset($kolom[$field]) && in_array($kunci, $namaAlias, true)) {
                    $kolom[$field] = $i;
                }
            }
        }

        foreach (['kode', 'nama', 'satuan'] as $wajib) {
            if (! isset($kolom[$wajib])) {
                throw new InvalidArgumentException('Header CSV tidak lengkap. Kolom wajib: ID Brg, Nama (Unit), Satuan.');
            }
        }

        return $kolom;
    }

    private function normalisasiNama(string $nama): string
    {
        return (string) preg_replace('/\s+/', ' ', trim($nama));
    }

    private function satuanKanonikal(string $mentah): string
    {
        $kunci = mb_strtolower(trim($mentah));

        return self::ALIAS_SATUAN[$kunci] ?? mb_convert_case($kunci, MB_CASE_TITLE);
    }

    /**
     * @param  array<string, Satuan>  $cache
     */
    private function satuanUntuk(string $nama, array &$cache): Satuan
    {
        $kunci = mb_strtolower($nama);

        if (! isset($cache[$kunci])) {
            $cache[$kunci] = Satuan::whereRaw('LOWER(nama) = ?', [$kunci])->first()
                ?? Satuan::create(['nama' => $nama]);
        }

        return $cache[$kunci];
    }

    /**
     * @param  array<string, KategoriObat>  $cache
     */
    private function kategoriUntuk(string $nama, array &$cache): int
    {
        $kunci = mb_strtolower($nama);

        if (! isset($cache[$kunci])) {
            $kategori = KategoriObat::whereRaw('LOWER(nama) = ?', [$kunci])->first()
                ?? KategoriObat::create(['nama' => $nama]);
            $cache[$kunci] = $kategori;
        }

        return $cache[$kunci]->id;
    }

    /**
     * Pilih pemisah dari 10 baris pertama; seri dimenangkan titik-koma karena Excel Indonesia memakainya.
     *
     * @param  array<int, string>  $baris
     */
    private function deteksiPemisah(array $baris): string
    {
        $total = [';' => 0, "\t" => 0, ',' => 0];

        foreach (array_slice($baris, 0, 10) as $teks) {
            foreach ($total as $pemisah => $jumlah) {
                $total[$pemisah] = $jumlah + substr_count($teks, $pemisah);
            }
        }

        arsort($total);

        return array_key_first($total);
    }
}
