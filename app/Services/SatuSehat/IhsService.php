<?php

namespace App\Services\SatuSehat;

use App\Models\Master\Dokter;
use App\Models\Master\Lokasi;
use App\Models\Master\Nakes;
use App\Models\Master\Pasien;
use App\Models\Master\Poli;

class IhsService
{
    private const SISTEM_NIK = 'https://fhir.kemkes.go.id/id/nik';

    public function __construct(private SatuSehatClient $client) {}

    public function pasien(Pasien $pasien): HasilKirim
    {
        return $this->selesaikan($pasien, 'ihs_number', 'Patient', 'pasien', 'IHS Number');
    }

    public function dokter(Dokter $dokter): HasilKirim
    {
        return $this->selesaikan($dokter, 'ihs_practitioner_id', 'Practitioner', 'dokter', 'IHS Practitioner');
    }

    public function nakes(Nakes $nakes): HasilKirim
    {
        return $this->selesaikan($nakes, 'ihs_practitioner_id', 'Practitioner', 'tenaga kesehatan', 'IHS Practitioner');
    }

    /**
     * Verifikasi IHS Location yang sudah diisi pada poli atau lokasi.
     */
    public function lokasi(Lokasi|Poli $lokasi): HasilKirim
    {
        $subjek = $lokasi instanceof Poli ? 'poli' : 'lokasi';
        $id = trim((string) $lokasi->ihs_location_id);

        if ($id === '') {
            return $this->gagal("IHS Location {$subjek} belum diisi.");
        }

        $hasil = $this->client->get('Location/'.rawurlencode($id));

        if (! $hasil->berhasil) {
            if ($hasil->statusHttp === 404) {
                return $this->gagal(
                    "IHS Location {$subjek} {$lokasi->kode} tidak ditemukan di SATUSEHAT.",
                    404,
                    $hasil->body,
                );
            }

            return $hasil;
        }

        $idDitemukan = $hasil->body['id'] ?? $hasil->ihsId;

        if ($idDitemukan !== $id) {
            return $this->gagal(
                "Respons Location SATUSEHAT tidak cocok dengan IHS Location {$subjek}.",
                $hasil->statusHttp,
                $hasil->body,
            );
        }

        return new HasilKirim(true, $id, $hasil->statusHttp, $hasil->body, null, HasilKirim::BERHASIL);
    }

    private function selesaikan(
        Pasien|Dokter|Nakes $model,
        string $kolom,
        string $resource,
        string $subjek,
        string $label,
    ): HasilKirim {
        if (filled($model->{$kolom})) {
            return new HasilKirim(true, (string) $model->{$kolom}, null, [], null, HasilKirim::BERHASIL);
        }

        $nik = trim((string) $model->nik);

        if ($nik === '') {
            return $this->gagal("NIK {$subjek} belum diisi; {$label} tidak dapat dicari.");
        }

        $hasil = $this->client->get(
            $resource.'?identifier='.rawurlencode(self::SISTEM_NIK.'|'.$nik),
        );

        if (! $hasil->berhasil) {
            return $hasil->klasifikasi === HasilKirim::SEMENTARA
                ? $hasil
                : $this->gagal("Pencarian NIK {$subjek} ditolak SATUSEHAT.", $hasil->statusHttp);
        }

        $entri = $hasil->body['entry'] ?? null;

        if (! is_array($entri) || $entri === []) {
            return $this->gagal("NIK {$subjek} tidak ditemukan di SATUSEHAT.");
        }

        if (count($entri) > 1) {
            return $this->gagal("NIK {$subjek} mengembalikan lebih dari satu data di SATUSEHAT.");
        }

        $ihsId = $entri[0]['resource']['id'] ?? null;

        if (! is_string($ihsId) || $ihsId === '') {
            return $this->gagal("Respons SATUSEHAT tidak memuat {$label} {$subjek}.");
        }

        $model->forceFill([$kolom => $ihsId])->save();

        return new HasilKirim(true, $ihsId, $hasil->statusHttp, $hasil->body, null, HasilKirim::BERHASIL);
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function gagal(string $pesan, ?int $status = null, array $body = []): HasilKirim
    {
        return new HasilKirim(false, null, $status, $body, $pesan, HasilKirim::PERMANEN);
    }
}
