<?php

namespace Database\Seeders;

use App\Models\Master\Dokter;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Services\NikHasher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data dummy resmi SATUSEHAT untuk environment sandbox.
 * Jalankan manual: php artisan db:seed --class=SatuSehatDummySeeder
 * Jangan dijalankan di production.
 */
class SatuSehatDummySeeder extends Seeder
{
    public function run(): void
    {
        if (app()->environment('production')) {
            $this->command?->error('SatuSehatDummySeeder tidak boleh dijalankan di production.');

            return;
        }

        $pasien = $this->bacaCsv(base_path('docs/csvdata/satusehat-dummy-patient.csv'));
        $praktisi = $this->bacaCsv(base_path('docs/csvdata/satusehat-dummy-practitioner.csv'));

        DB::transaction(function () use ($pasien, $praktisi) {
            foreach ($pasien as $index => $baris) {
                $this->simpanPasien($baris, $index + 1);
            }

            foreach ($praktisi as $baris) {
                $this->simpanPraktisi($baris);
            }
        });

        $this->command?->info('Data dummy SATUSEHAT dimuat: '.count($pasien).' pasien, '.count($praktisi).' practitioner.');
    }

    /**
     * @param  array<string, string>  $baris
     */
    private function simpanPasien(array $baris, int $nomor): void
    {
        $nik = trim($baris['nik']);
        $hash = NikHasher::hash($nik);

        $pasien = Pasien::withTrashed()->firstOrNew(['nik_hash' => $hash]);
        $pasien->fill([
            'nik' => $nik,
            'no_rekam_medis' => sprintf('RM-DUMMY-%03d', $nomor),
            'nama_lengkap' => trim($baris['nama']),
            'tanggal_lahir' => Carbon::parse($baris['tanggal_lahir']),
            'jenis_kelamin' => $this->jenisKelamin($baris['gender']),
            'golongan_darah' => '-',
            'ihs_number' => trim($baris['ihs_number']),
        ]);
        $pasien->deleted_at = null;
        $pasien->save();
    }

    /**
     * @param  array<string, string>  $baris
     */
    private function simpanPraktisi(array $baris): void
    {
        $nik = trim($baris['nik']);
        $hash = NikHasher::hash($nik);
        $nama = trim($baris['nama']);

        if (str_starts_with($nama, 'apt.')) {
            $nakes = Nakes::withTrashed()->firstOrNew(['nik_hash' => $hash]);
            $nakes->fill([
                'nama' => $nama,
                'jenis' => 'apoteker',
                'nik' => $nik,
                'ihs_practitioner_id' => trim($baris['ihs_number']),
                'aktif' => true,
            ]);
            $nakes->deleted_at = null;
            $nakes->save();

            return;
        }

        if (str_contains($nama, 'S.Kep')) {
            $nakes = Nakes::withTrashed()->firstOrNew(['nik_hash' => $hash]);
            $nakes->fill([
                'nama' => $nama,
                'jenis' => 'perawat',
                'nik' => $nik,
                'ihs_practitioner_id' => trim($baris['ihs_number']),
                'aktif' => true,
            ]);
            $nakes->deleted_at = null;
            $nakes->save();

            return;
        }

        $dokter = Dokter::withTrashed()->firstOrNew(['nik_hash' => $hash]);
        $dokter->fill([
            'nama' => $nama,
            'nik' => $nik,
            'ihs_practitioner_id' => trim($baris['ihs_number']),
            'tarif_konsultasi' => 0,
            'aktif' => true,
        ]);
        $dokter->deleted_at = null;
        $dokter->save();
    }

    private function jenisKelamin(string $gender): string
    {
        return match (strtolower(trim($gender))) {
            'male' => 'L',
            'female' => 'P',
            default => throw new RuntimeException("Gender dummy tidak dikenal: {$gender}."),
        };
    }

    /**
     * @return array<int, array<string, string>>
     */
    private function bacaCsv(string $path): array
    {
        if (! is_file($path)) {
            throw new RuntimeException("Berkas CSV dummy tidak ditemukan: {$path}.");
        }

        $handle = fopen($path, 'r');

        if ($handle === false) {
            throw new RuntimeException("Berkas CSV dummy tidak dapat dibaca: {$path}.");
        }

        $header = fgetcsv($handle);

        if ($header === false) {
            fclose($handle);

            return [];
        }

        $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $header[0]);
        $hasil = [];

        while (($data = fgetcsv($handle)) !== false) {
            if (count($data) !== count($header)) {
                continue;
            }

            /** @var array<string, string> $baris */
            $baris = array_combine($header, $data);
            $hasil[] = $baris;
        }

        fclose($handle);

        return $hasil;
    }
}
