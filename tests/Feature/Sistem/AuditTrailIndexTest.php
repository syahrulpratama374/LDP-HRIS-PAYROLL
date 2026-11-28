<?php

namespace Tests\Feature\Sistem;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pencarian dan filter di halaman Audit Trail (hanya Admin).
 */
class AuditTrailIndexTest extends KeuanganTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role_id' => 1]);
        $muslih = User::factory()->create(['role_id' => 4, 'name' => 'Muslih Agung']);
        $fahla = User::factory()->create(['role_id' => 6, 'name' => 'Fahla']);

        $this->catat($fahla->id, 'SPJ Perjalanan Dinas', 'Ajukan SPJ');
        $this->catat($muslih->id, 'SPJ Perjalanan Dinas', 'Validasi nota SPJ');
        $this->catat($muslih->id, 'SPJ Perjalanan Dinas', 'Catat pembayaran SPJ');
        $this->catat($muslih->id, 'Payroll', 'Finalize payroll');
    }

    private function catat(int $userId, string $modul, string $aksi): void
    {
        DB::table('audit_trails')->insert([
            'user_id' => $userId, 'modul' => $modul, 'aksi' => $aksi,
            'waktu' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function aksiDi(Assert $page): array
    {
        return collect($page->toArray()['props']['logs']['data'])->pluck('aksi')->all();
    }

    private function bukaIndex(array $query = []): TestResponse
    {
        return $this->actingAs($this->admin)->get(route('admin.audit.index', $query));
    }

    public function test_tanpa_filter_menampilkan_semua_dan_opsi_filter(): void
    {
        $this->bukaIndex()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('AuditTrail/Index')
            ->where('logs.total', 4)
            ->where('logs.per_page', 20)
            ->where('moduls', ['Payroll', 'SPJ Perjalanan Dinas'])
            ->has('aksis', 4));
    }

    public function test_kombinasi_search_dan_filter_aksi_tidak_bocor_lewat_or_where(): void
    {
        // Tanpa grup where, pencarian nama "Muslih" mengembalikan semua log Muslih walau filter aksi lain
        $this->bukaIndex(['search' => 'Muslih', 'aksi' => 'Ajukan SPJ'])
            ->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));

        $this->bukaIndex(['search' => 'Muslih', 'modul' => 'SPJ Perjalanan Dinas'])->assertInertia(function (Assert $page) {
            $this->assertEqualsCanonicalizing(['Validasi nota SPJ', 'Catat pembayaran SPJ'], $this->aksiDi($page));
        });
    }

    public function test_cari_nama_user_modul_dan_aksi(): void
    {
        $this->bukaIndex(['search' => 'fahla'])->assertInertia(fn (Assert $page) => $this->assertSame(['Ajukan SPJ'], $this->aksiDi($page)));
        $this->bukaIndex(['search' => 'payroll'])->assertInertia(fn (Assert $page) => $this->assertSame(['Finalize payroll'], $this->aksiDi($page)));
    }

    public function test_wildcard_like_di_input_diperlakukan_sebagai_teks(): void
    {
        $this->bukaIndex(['search' => '_'])->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));
        $this->bukaIndex(['search' => '%'])->assertInertia(fn (Assert $page) => $page->where('logs.total', 0));
    }

    public function test_per_page_tidak_valid_kembali_ke_default(): void
    {
        $this->bukaIndex(['per_page' => 7])->assertInertia(fn (Assert $page) => $page->where('logs.per_page', 20));
        $this->bukaIndex(['per_page' => 50])->assertInertia(fn (Assert $page) => $page->where('logs.per_page', 50));
    }

    public function test_selain_admin_tetap_ditolak(): void
    {
        [$hc] = $this->buatUser(3);

        $this->actingAs($hc)->get(route('admin.audit.index'))->assertForbidden();
    }
}
