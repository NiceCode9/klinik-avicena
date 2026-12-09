<?php

namespace App\Services\SatuSehat;

use RuntimeException;

/**
 * Dilempar payload builder saat prasyarat resource belum lengkap, misalnya
 * IHS, LOINC, SNOMED, atau UCUM. Job menandai baris gagal tanpa memanggil HTTP.
 */
class PrasyaratBelumLengkapException extends RuntimeException {}
