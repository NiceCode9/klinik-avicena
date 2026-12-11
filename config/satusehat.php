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

    // Sumber: Pelayanan Kefarmasian §2 — Encounter.serviceType Apotek:
    // system http://terminology.hl7.org/CodeSystem/service-type, code 64, display Pharmacy.
    'service_type_apotek_system' => env(
        'SATUSEHAT_SERVICE_TYPE_APOTEK_SYSTEM',
        'http://terminology.hl7.org/CodeSystem/service-type',
    ) ?: 'http://terminology.hl7.org/CodeSystem/service-type',
    'service_type_apotek' => env('SATUSEHAT_SERVICE_TYPE_APOTEK', '64') ?: '64',
    'nama_service_type_apotek' => env('SATUSEHAT_NAMA_SERVICE_TYPE_APOTEK', 'Pharmacy') ?: 'Pharmacy',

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

    // Sumber kode: Postman Rawat Jalan (TTV/Antropometri) dan LOINC vital signs.
    // Tekanan darah satu Observation panel dengan dua komponen.
    'ttv' => [
        'tekanan_darah' => [
            'field' => null,
            'code' => '85354-9',
            'display' => 'Blood pressure panel',
            'components' => [
                'sistolik' => [
                    'field' => 'tekanan_darah_sistolik',
                    'code' => '8480-6',
                    'display' => 'Systolic blood pressure',
                    'unit' => 'mm[Hg]',
                    'ucum' => 'mm[Hg]',
                ],
                'diastolik' => [
                    'field' => 'tekanan_darah_diastolik',
                    'code' => '8462-4',
                    'display' => 'Diastolic blood pressure',
                    'unit' => 'mm[Hg]',
                    'ucum' => 'mm[Hg]',
                ],
            ],
        ],
        'nadi' => [
            'field' => 'nadi',
            'code' => '8867-4',
            'display' => 'Heart rate',
            'unit' => '{beats}/min',
            'ucum' => '{beats}/min',
        ],
        'frekuensi_napas' => [
            'field' => 'frekuensi_napas',
            'code' => '9279-1',
            'display' => 'Respiratory rate',
            'unit' => 'breaths/min',
            'ucum' => '/min',
        ],
        'suhu' => [
            'field' => 'suhu',
            'code' => '8310-5',
            'display' => 'Body temperature',
            'unit' => 'Cel',
            'ucum' => 'Cel',
        ],
        'berat_badan' => [
            'field' => 'berat_badan',
            'code' => '29463-7',
            'display' => 'Body weight',
            'unit' => 'kg',
            'ucum' => 'kg',
        ],
        'tinggi_badan' => [
            'field' => 'tinggi_badan',
            'code' => '8302-2',
            'display' => 'Body height',
            'unit' => 'cm',
            'ucum' => 'cm',
        ],
        'saturasi_oksigen' => [
            'field' => 'saturasi_oksigen',
            'code' => '59408-5',
            'display' => 'Oxygen saturation in Arterial blood by Pulse oximetry',
            'unit' => '%',
            'ucum' => '%',
        ],
        'gula_darah' => [
            'field' => 'gula_darah',
            'code' => '2339-0',
            'display' => 'Glucose [Mass/volume] in Blood',
            'unit' => 'mg/dL',
            'ucum' => 'mg/dL',
        ],
        'skala_nyeri' => [
            'field' => 'skala_nyeri',
            'code' => '72514-3',
            'display' => 'Pain severity - 0-10 verbal numeric rating [Score] - Reported',
            'unit' => '{score}',
            'ucum' => '{score}',
        ],
    ],
];
