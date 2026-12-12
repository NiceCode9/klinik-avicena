<?php

namespace App\Services\SatuSehat;

use App\Models\Master\Lokasi;
use App\Models\Master\Organization;

class OrganizationLocationService
{
    public function __construct(private SatuSehatClient $client) {}

    /**
     * @return array{berhasil: bool, pesan: string}
     */
    public function syncOrganization(): array
    {
        $organizationId = $this->organizationId();
        $hasil = $this->client->get('Organization/'.rawurlencode($organizationId));

        if (! $hasil->berhasil) {
            return [
                'berhasil' => false,
                'pesan' => $hasil->pesan ?? 'Gagal mengambil Organization dari SATUSEHAT.',
            ];
        }

        $resource = $hasil->body;

        if (($resource['resourceType'] ?? null) !== 'Organization') {
            return ['berhasil' => false, 'pesan' => 'Respons SATUSEHAT bukan Organization.'];
        }

        $id = trim((string) ($resource['id'] ?? ''));

        if ($id === '' || $id !== $organizationId) {
            return ['berhasil' => false, 'pesan' => 'ID Organization dari SATUSEHAT tidak cocok dengan konfigurasi.'];
        }

        $nama = trim((string) ($resource['name'] ?? ''));

        if ($nama === '') {
            return ['berhasil' => false, 'pesan' => 'Organization tidak memiliki nama.'];
        }

        $telecom = $resource['telecom'] ?? [];
        $telepon = $this->telecom($telecom, 'phone');
        $email = $this->telecom($telecom, 'email');

        $organization = Organization::where('ihs_id', $organizationId)->first()
            ?? Organization::query()->first()
            ?? new Organization;

        $organization->fill([
            'ihs_id' => $organizationId,
            'nama' => mb_substr($nama, 0, 150),
            'alamat' => $this->alamat($resource['address'] ?? null),
            'telepon' => $telepon,
            'email' => $email,
            'aktif' => ($resource['active'] ?? true) !== false,
        ])->save();

        return [
            'berhasil' => true,
            'pesan' => 'Organization '.$organization->nama.' berhasil disinkronkan.',
        ];
    }

    /**
     * @return array{berhasil: bool, pesan: string, baru: int, diperbarui: int, total: int}
     */
    public function syncLocation(): array
    {
        $organizationId = $this->organizationId();
        $path = 'Location?organization='.rawurlencode($organizationId);
        $baru = 0;
        $diperbarui = 0;
        $total = 0;
        $halaman = 0;

        do {
            $hasil = $this->client->get($path);

            if (! $hasil->berhasil) {
                return [
                    'berhasil' => false,
                    'pesan' => $hasil->pesan ?? 'Gagal mengambil Location dari SATUSEHAT.',
                    'baru' => $baru,
                    'diperbarui' => $diperbarui,
                    'total' => $total,
                ];
            }

            $body = $hasil->body;
            $entries = $body['entry'] ?? [];
            $entries = is_array($entries) ? $entries : [];

            foreach ($entries as $entry) {
                $resource = $entry['resource'] ?? null;

                if (! is_array($resource) || ($resource['resourceType'] ?? null) !== 'Location') {
                    continue;
                }

                $total++;
                $status = $this->simpanLokasi($resource, $organizationId);

                if ($status === 'baru') {
                    $baru++;
                } elseif ($status === 'diperbarui') {
                    $diperbarui++;
                }
            }

            $path = $this->nextPath($body);
            $halaman++;
        } while ($path !== null && $halaman < 50);

        return [
            'berhasil' => true,
            'pesan' => "Sync Location selesai: {$total} dibaca, {$baru} baru, {$diperbarui} diperbarui.",
            'baru' => $baru,
            'diperbarui' => $diperbarui,
            'total' => $total,
        ];
    }

    private function organizationId(): string
    {
        $id = trim((string) config('satusehat.organization_id'));

        if ($id === '') {
            throw new PrasyaratBelumLengkapException('SATUSEHAT_ORGANIZATION_ID belum diisi.');
        }

        return $id;
    }

    /**
     * @param  array<string, mixed>  $resource
     * @return 'baru'|'diperbarui'|'tetap'|'dilewati'
     */
    private function simpanLokasi(array $resource, string $organizationId): string
    {
        $id = trim((string) ($resource['id'] ?? ''));
        $nama = trim((string) ($resource['name'] ?? ''));
        $identifier = $this->identifierLokasi($resource, $organizationId);

        if ($id === '' || ($nama === '' && $identifier === '')) {
            return 'dilewati';
        }

        $nama = $nama !== '' ? mb_substr($nama, 0, 100) : $identifier;
        $lokasi = Lokasi::where('ihs_location_id', $id)->first();

        if (! $lokasi && $identifier !== '') {
            $kandidat = Lokasi::where('kode', $identifier)->first();

            if ($kandidat && (blank($kandidat->ihs_location_id) || $kandidat->ihs_location_id === $id)) {
                $lokasi = $kandidat;
            }
        }

        if (! $lokasi && $nama !== '') {
            $kandidat = Lokasi::where('nama', $nama)->first();

            if ($kandidat && (blank($kandidat->ihs_location_id) || $kandidat->ihs_location_id === $id)) {
                $lokasi = $kandidat;
            }
        }

        $aktif = strtolower((string) ($resource['status'] ?? 'active')) === 'active';

        if ($lokasi) {
            $lokasi->ihs_location_id = $id;
            $lokasi->aktif = $aktif;

            if (blank($lokasi->nama)) {
                $lokasi->nama = $nama;
            }

            $berubah = $lokasi->isDirty();
            $lokasi->save();

            return $berubah ? 'diperbarui' : 'tetap';
        }

        Lokasi::create([
            'kode' => $this->kodeLokasi($identifier !== '' ? $identifier : $nama),
            'nama' => $nama,
            'ihs_location_id' => $id,
            'aktif' => $aktif,
        ]);

        return 'baru';
    }

    /**
     * @param  array<string, mixed>  $resource
     */
    private function identifierLokasi(array $resource, string $organizationId): string
    {
        $identifiers = $resource['identifier'] ?? [];

        if (! is_array($identifiers)) {
            return '';
        }

        $system = 'http://sys-ids.kemkes.go.id/location/'.$organizationId;

        foreach ($identifiers as $identifier) {
            if (! is_array($identifier)) {
                continue;
            }

            $value = trim((string) ($identifier['value'] ?? ''));

            if ($value !== '' && ($identifier['system'] ?? '') === $system) {
                return $value;
            }
        }

        foreach ($identifiers as $identifier) {
            $value = is_array($identifier) ? trim((string) ($identifier['value'] ?? '')) : '';

            if ($value !== '') {
                return $value;
            }
        }

        return '';
    }

    private function kodeLokasi(string $sumber): string
    {
        $kode = strtoupper((string) preg_replace('/[^A-Za-z0-9]+/', '-', $sumber));
        $kode = trim($kode, '-');
        $kode = $kode !== '' ? substr($kode, 0, 10) : 'LOC';
        $asli = $kode;
        $n = 2;

        while (Lokasi::withTrashed()->where('kode', $kode)->exists()) {
            $suffix = '-'.$n;
            $kode = substr($asli, 0, 10 - strlen($suffix)).$suffix;
            $n++;
        }

        return $kode;
    }

    /**
     * @param  array<string, mixed>|null  $address
     */
    private function alamat(?array $address): ?string
    {
        if (! $address) {
            return null;
        }

        if (isset($address[0]) && is_array($address[0])) {
            $address = $address[0];
        }

        $lines = $address['line'] ?? [];
        $lines = is_array($lines) ? $lines : [];
        $bagian = array_merge($lines, [
            $address['city'] ?? null,
            $address['postalCode'] ?? null,
            $address['country'] ?? null,
        ]);

        $bagian = array_filter(array_map(
            fn ($item) => is_string($item) ? trim($item) : '',
            $bagian,
        ));

        return $bagian === [] ? null : implode(', ', $bagian);
    }

    /**
     * @param  array<int, mixed>  $telecom
     */
    private function telecom(array $telecom, string $sistem): ?string
    {
        foreach ($telecom as $item) {
            if (is_array($item) && ($item['system'] ?? '') === $sistem && filled($item['value'] ?? null)) {
                return mb_substr(trim((string) $item['value']), 0, $sistem === 'email' ? 150 : 50);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $body
     */
    private function nextPath(array $body): ?string
    {
        $links = $body['link'] ?? [];

        if (! is_array($links)) {
            return null;
        }

        $basePath = parse_url((string) config('satusehat.fhir_base_url'), PHP_URL_PATH) ?: '';

        foreach ($links as $link) {
            if (! is_array($link) || ($link['relation'] ?? '') !== 'next' || ! is_string($link['url'] ?? null)) {
                continue;
            }

            $path = parse_url($link['url'], PHP_URL_PATH);

            if (! is_string($path) || $path === '') {
                continue;
            }

            if ($basePath !== '' && str_starts_with($path, $basePath)) {
                $path = substr($path, strlen($basePath));
            }

            $query = parse_url($link['url'], PHP_URL_QUERY);

            return ltrim($path, '/').($query ? '?'.$query : '');
        }

        return null;
    }
}
