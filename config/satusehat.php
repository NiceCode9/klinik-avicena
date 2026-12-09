<?php

$produksi = env('SATUSEHAT_ENV', 'sandbox') === 'production';

return [
    'env' => env('SATUSEHAT_ENV', 'sandbox'),

    // Sumber: https://satusehat.kemkes.go.id/platform/docs/id/api-catalogue/authentication/apis/token/
    'auth_url' => $produksi
        ? 'https://api-satusehat.kemkes.go.id/oauth2/v1/accesstoken'
        : 'https://api-satusehat-stg.dto.kemkes.go.id/oauth2/v1/accesstoken',

    // Sumber: https://satusehat.kemkes.go.id/platform/docs/id/postman-workshop/endpoint-information/
    'fhir_base_url' => $produksi
        ? 'https://api-satusehat.kemkes.go.id/fhir-r4/v1'
        : 'https://api-satusehat-stg.dto.kemkes.go.id/fhir-r4/v1',

    'client_id' => env('SATUSEHAT_CLIENT_ID'),
    'client_secret' => env('SATUSEHAT_CLIENT_SECRET'),
    'organization_id' => env('SATUSEHAT_ORGANIZATION_ID'),

    'timeout' => (int) env('SATUSEHAT_TIMEOUT', 30),
    'token_refresh_buffer' => (int) env('SATUSEHAT_TOKEN_REFRESH_BUFFER', 60),

    // Sumber: Postman resmi Rawat Jalan, contoh Encounter.serviceType memakai SNOMED.
    'service_type_system' => env('SATUSEHAT_SERVICE_TYPE_SYSTEM', 'http://snomed.info/sct'),
    'service_type_apotek' => env('SATUSEHAT_SERVICE_TYPE_APOTEK'),
    'nama_service_type_apotek' => env('SATUSEHAT_NAMA_SERVICE_TYPE_APOTEK'),

    // Sumber: Rawat Jalan §27/Tabel 34 dan contoh Postman "Pulang dan Kontrol Kembali".
    'cara_keluar' => [
        'pulang' => [
            'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
            'code' => 'home',
            'display' => 'Home',
        ],
        'dirujuk' => [
            'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
            'code' => 'other-hcf',
            'display' => 'Other healthcare facility',
        ],
        'kontrol_lagi' => [
            'system' => 'http://terminology.hl7.org/CodeSystem/discharge-disposition',
            'code' => 'home',
            'display' => 'Home',
            'text' => 'Kontrol kembali',
        ],
    ],

    // TODO(verifikasi-resmi): kode LOINC/UCUM TTV diisi saat 7C.3.
    'ttv' => [],
];
