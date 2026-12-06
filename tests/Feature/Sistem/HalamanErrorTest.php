<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Error 403/404 dirender sebagai halaman Inertia "Error" (bootstrap/app.php),
 * URL tak dikenal ditangkap Route::fallback, dan route lain tidak terpengaruh.
 */
class HalamanErrorTest extends KeuanganTestCase
{
    public function test_route_tanpa_hak_akses_menampilkan_halaman_error_403_tanpa_pesan_generik(): void
    {
        [$karyawan] = $this->buatUser(6);

        $this->actingAs($karyawan)
            ->get(route('admin.payroll.index'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 403)
                ->where('pesan', null)
                ->where('auth.user.id', $karyawan->id)
                ->has('auth.menus'));
    }

    public function test_pesan_khusus_abort_403_ikut_ditampilkan(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)
            ->get(route('absensi.create'))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 403)
                ->where('pesan', 'Super Admin tidak diwajibkan melakukan absensi harian.'));
    }

    public function test_url_tidak_dikenal_saat_login_menampilkan_404_dengan_data_pengguna(): void
    {
        [$karyawan] = $this->buatUser(6);

        $this->actingAs($karyawan)
            ->get('/halaman-yang-tidak-pernah-ada')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('pesan', null)
                ->where('auth.user.id', $karyawan->id));
    }

    public function test_url_tidak_dikenal_untuk_tamu_menampilkan_404_tanpa_redirect_login(): void
    {
        $this->get('/halaman-yang-tidak-pernah-ada')
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('auth.user', null));
    }

    public function test_404_dari_find_or_fail_tidak_membocorkan_pesan_exception(): void
    {
        // Rute publik yang masih memakai firstOrFail (scan aset kini punya halaman 404 sendiri, SRS 22 A1)
        $this->get(route('verifikasi.spj', 'TOKEN-TIDAK-ADA'))
            ->assertNotFound()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Error')
                ->where('status', 404)
                ->where('pesan', null));
    }

    public function test_request_json_tetap_mendapat_respons_json(): void
    {
        [$karyawan] = $this->buatUser(6);

        $this->actingAs($karyawan)
            ->getJson(route('admin.payroll.index'))
            ->assertForbidden()
            ->assertJsonStructure(['message']);
    }

    public function test_halaman_publik_scan_aset_tetap_terbuka_tanpa_login(): void
    {
        $aset = Aset::factory()->create(['kode_aset' => 'AST-2026-0001']);

        $this->get(route('aset.scan', $aset->kode_aset))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Aset/Scan')
                ->where('aset.kode_aset', 'AST-2026-0001'));
    }

    public function test_halaman_login_tidak_tertangkap_fallback(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Auth/Login'));
    }
}
