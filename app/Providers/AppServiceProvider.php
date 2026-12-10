<?php

namespace App\Providers;

use App\Events\KunjunganDidaftarkan;
use App\Events\KunjunganSelesai;
use App\Events\LabDikunci;
use App\Events\LabDiminta;
use App\Events\PemeriksaanDimulai;
use App\Events\PemeriksaanSelesai;
use App\Events\SpesimenDiambil;
use App\Events\TtvDisimpan;
use App\Listeners\SatuSehat\CompositionListener;
use App\Listeners\SatuSehat\ConditionDiagnosisListener;
use App\Listeners\SatuSehat\EncounterArrivedListener;
use App\Listeners\SatuSehat\EncounterFinishedListener;
use App\Listeners\SatuSehat\EncounterInProgressListener;
use App\Listeners\SatuSehat\ObservationLabListener;
use App\Listeners\SatuSehat\ObservationTtvListener;
use App\Listeners\SatuSehat\ServiceRequestLabListener;
use App\Listeners\SatuSehat\SpecimenLabListener;
use App\Models\Master\Dokter;
use App\Models\Master\Icd10;
use App\Models\Master\KategoriObat;
use App\Models\Master\MetodeBayar;
use App\Models\Master\Obat;
use App\Models\Master\ParameterLab;
use App\Models\Master\PemeriksaanLab;
use App\Models\Master\Poli;
use App\Models\Master\Racikan;
use App\Models\Master\RacikanBahan;
use App\Models\Master\Satuan;
use App\Models\Master\Supplier;
use App\Models\Master\Tindakan;
use App\Models\Sys\Peran;
use App\Models\User;
use App\Observers\CatatAktivitasObserver;
use App\Services\SatuSehat\HttpSatuSehatClient;
use App\Services\SatuSehat\PayloadBuilderResolver;
use App\Services\SatuSehat\SatuSehatClient;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(SatuSehatClient::class, HttpSatuSehatClient::class);
        $this->app->singleton(PayloadBuilderResolver::class, fn () => PayloadBuilderResolver::bawaan());
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Batas percobaan login: per akun+IP, plus batas per IP agar banyak akun
        // tidak bisa dicoba beruntun dari satu mesin (LAN klinik ber-IP sama).
        RateLimiter::for('login', function (Request $request) {
            $pesan = fn () => back()
                ->withErrors(['username' => __('auth.throttle', ['seconds' => 60])])
                ->onlyInput('username');

            $username = $request->input('username');
            $perAkun = Str::transliterate(Str::lower(is_string($username) ? $username : '').'|'.$request->ip());

            return [
                Limit::perMinute(5)->by($perAkun)->response($pesan),
                Limit::perMinute(20)->by((string) $request->ip())->response($pesan),
            ];
        });

        // Paginator bergaya Bootstrap 5 agar cocok dengan AdminLTE.
        Paginator::useBootstrapFive();

        Event::listen(KunjunganDidaftarkan::class, EncounterArrivedListener::class);
        Event::listen(PemeriksaanDimulai::class, EncounterInProgressListener::class);
        // Condition harus dibuat sebelum finished agar Encounter menunggu diagnosis.
        Event::listen(PemeriksaanSelesai::class, ConditionDiagnosisListener::class);
        Event::listen(PemeriksaanSelesai::class, EncounterFinishedListener::class);
        Event::listen(LabDiminta::class, ServiceRequestLabListener::class);
        Event::listen(SpesimenDiambil::class, SpecimenLabListener::class);
        Event::listen(LabDikunci::class, ObservationLabListener::class);
        Event::listen(TtvDisimpan::class, ObservationTtvListener::class);
        Event::listen(KunjunganSelesai::class, CompositionListener::class);

        // Tabel transaksional (lab, billing, stok) sengaja tidak dipantau agar log tidak banjir.
        $modelTercatat = [
            Poli::class, Dokter::class, MetodeBayar::class, Satuan::class, KategoriObat::class,
            Obat::class, Supplier::class, Tindakan::class, PemeriksaanLab::class, ParameterLab::class,
            Racikan::class, RacikanBahan::class, Icd10::class, User::class, Peran::class,
        ];

        foreach ($modelTercatat as $model) {
            $model::observe(CatatAktivitasObserver::class);
        }
    }
}
