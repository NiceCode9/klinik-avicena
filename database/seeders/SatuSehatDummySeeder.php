<?php

namespace Database\Seeders;

use App\Models\Master\Pasien;
use App\Services\NikHasher;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Data dummy resmi SATUSEHAT untuk environment sandbox/testing klinik.
 * Hanya pasien dummy yang dimuat; practitioner dummy tidak dibuat
 * (dokter/nakes asli dibuat oleh PenggunaUjiSeeder/PenggunaProduksiSeeder).
 * Jalankan manual: php artisan db:seed --class=SatuSehatDummySeeder --force
 * Boleh dijalankan di server production untuk testing klinik, tetapi pasien
 * RM-DUMMY-* wajib dihapus sebelum sinkronisasi SATUSEHAT production
 * diaktifkan agar data dummy tidak terkirim sebagai pasien sungguhan.
 */
class SatuSehatDummySeeder extends Seeder
{
    public function run(): void
    {
        $pasien = $this->bacaCsv(base_path('docs/csvdata/satusehat-dummy-patient.csv'));

        DB::transaction(function () use ($pasien) {
            foreach ($pasien as $index => $baris) {
                $this->simpanPasien($baris, $index + 1);
            }
        });

        $this->command?->info('Data dummy SATUSEHAT dimuat: '.count($pasien).' pasien.');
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
