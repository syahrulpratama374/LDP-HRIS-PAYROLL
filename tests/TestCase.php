<?php

namespace Tests;

use Illuminate\Foundation\Application;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Http;
use RuntimeException;

abstract class TestCase extends BaseTestCase
{
    /**
     * Pengaman sebelum trait RefreshDatabase berjalan (createApplication dipanggil lebih dulu
     * daripada setUpTraits). Tanpa ini, config ter-cache bisa membuat test menjalankan
     * migrate:fresh pada database MySQL development.
     */
    public function createApplication(): Application
    {
        $app = parent::createApplication();

        if ($app->configurationIsCached()) {
            throw new RuntimeException(
                'TEST DIHENTIKAN: konfigurasi Laravel ter-cache (bootstrap/cache/config.php), sehingga nilai phpunit.xml '
                .'diabaikan dan test bisa memakai database asli. Jalankan "php artisan config:clear" lalu ulangi test.'
            );
        }

        $koneksi = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$koneksi}.database");

        if ($koneksi !== 'sqlite' || $database !== ':memory:') {
            throw new RuntimeException(
                "TEST DIHENTIKAN: koneksi database test harus sqlite :memory:, ternyata {$koneksi} ({$database}). "
                .'Periksa phpunit.xml (DB_CONNECTION/DB_DATABASE force="true") dan env container.'
            );
        }

        return $app;
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Proteksi CSRF/origin Laravel 13 tidak dilewati otomatis saat test; matikan agar POST test tidak 419
        $this->withoutMiddleware(PreventRequestForgery::class);

        // Tidak ada HTTP keluar sungguhan dari test; setiap request harus di-Http::fake()
        Http::preventStrayRequests();
    }
}
