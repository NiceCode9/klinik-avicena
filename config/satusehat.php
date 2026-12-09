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

    // TODO(verifikasi-resmi): kode LOINC/UCUM TTV diisi saat 7C.3.
    'ttv' => [],
];
