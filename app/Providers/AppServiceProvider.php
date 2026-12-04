<?php

namespace App\Providers;

use App\Models\Absensi;
use App\Models\ItTicket;
use App\Models\Karyawan;
use App\Models\SuratKeluar;
use App\Models\User;
use App\Services\AksesSuratKeluar;
use App\Services\Kepegawaian\DataSensitifKaryawan;
use App\Services\WhatsApp\Driver\FakeDriver;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Vite;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Satu instans agar test bisa membaca pesan yang "terkirim" lewat driver fake
        $this->app->singleton(FakeDriver::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Vite::prefetch(concurrency: 3);

        Gate::define('tangani-it-ticket', fn (User $user): bool => ItTicket::bolehDitanganiOleh($user));
        Gate::define('lihat-lampiran-it-ticket', fn (User $user, ItTicket $tiket): bool => $tiket->lampiranBolehDibukaOleh($user));
        Gate::define('lihat-data-sensitif', fn (User $user, Karyawan $pemilik): bool => DataSensitifKaryawan::bolehLihat($user, $pemilik));
        Gate::define('lihat-foto-absensi', fn (User $user, Absensi $absensi): bool => $absensi->fotoBolehDilihatOleh($user));
        Gate::define('lihat-surat-keluar', fn (User $user, SuratKeluar $surat): bool => app(AksesSuratKeluar::class)->bolehLihat($user, $surat));
        Gate::define('ubah-surat-keluar', fn (User $user, SuratKeluar $surat): bool => app(AksesSuratKeluar::class)->bolehUbah($user, $surat));
    }
}
