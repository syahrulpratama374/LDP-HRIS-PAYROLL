<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Pendaftaran mandiri dinonaktifkan: akun karyawan hanya dibuat HC lewat Tambah Karyawan.
 */
class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_register_tidak_tersedia(): void
    {
        $this->get('/register')->assertNotFound();
    }

    public function test_post_register_ditolak_dan_tidak_membuat_akun(): void
    {
        $response = $this->post('/register', [
            'name' => 'Orang Luar',
            'email' => 'orang.luar@ldp.co.id',
            'password' => 'password',
            'password_confirmation' => 'password',
        ]);

        // GET /register jatuh ke Route::fallback (hanya GET), sehingga POST mendapat 405.
        $response->assertMethodNotAllowed();
        $this->assertGuest();
        $this->assertDatabaseCount('users', 0);
    }

    public function test_route_register_tidak_terdaftar(): void
    {
        $this->assertFalse(Route::has('register'));
    }
}
