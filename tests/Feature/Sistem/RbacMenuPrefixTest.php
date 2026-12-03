<?php

namespace Tests\Feature\Sistem;

use App\Http\Middleware\DynamicRolePermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Fallback prefix DynamicRolePermission tidak boleh membuka route yang punya menu sendiri.
 * Contoh nyata: menu Absensi ('absensi.create', semua role) dulu membuka Monitor Absensi
 * ('absensi.index', hanya role 1, 2, 3, 5) lewat prefix 'absensi.'.
 */
class RbacMenuPrefixTest extends KeuanganTestCase
{
    /** Pemilik menu seperti tabel role_has_menus di DB (MenuSeeder). */
    private const MENU_ROLE = [
        'absensi.create' => [1, 2, 3, 4, 5, 6],
        'absensi.index' => [1, 2, 3, 5],
        'spj.index' => [1, 2, 3, 4, 5, 6],
        'spj.menunggu' => [1, 2, 3, 4, 5],
        'spj.rekap-selisih' => [1, 3, 4],
        'admin.payroll.index' => [1, 4],
    ];

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('departemens')->insert([
            'id' => 1, 'kode_departemen' => 'OPM', 'nama_departemen' => 'Operation & Maintenance',
            'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        foreach (self::MENU_ROLE as $route => $roles) {
            $menuId = DB::table('menus')->insertGetId([
                'title' => $route, 'route_name' => $route, 'order' => 0, 'is_active' => true,
                'created_at' => now(), 'updated_at' => now(),
            ]);
            foreach ($roles as $role) {
                DB::table('role_has_menus')->insert(['role_id' => $role, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
    }

    public static function roleTanpaMenuMonitor(): array
    {
        return ['Finance' => [4], 'Karyawan' => [6]];
    }

    public static function rolePemilikMenuMonitor(): array
    {
        return ['Direktur' => [2], 'HC' => [3], 'Supervisor' => [5]];
    }

    #[DataProvider('roleTanpaMenuMonitor')]
    public function test_menu_absensi_tidak_lagi_membuka_monitor_absensi(int $role): void
    {
        [$user] = $this->buatUser($role);

        $this->actingAs($user)->get(route('absensi.index'))->assertForbidden();
    }

    #[DataProvider('rolePemilikMenuMonitor')]
    public function test_pemilik_menu_monitor_absensi_tetap_bisa_membuka(int $role): void
    {
        [$user] = $this->buatUser($role);

        $this->actingAs($user)->get(route('absensi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Kepegawaian/Absensi/Index'));
    }

    public function test_admin_tetap_bypass_tanpa_baris_menu(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)->get(route('absensi.index'))->assertOk();
    }

    public function test_karyawan_tetap_bisa_membuka_halaman_absen_miliknya(): void
    {
        [$user, $karyawanId] = $this->buatUser(6);

        $this->actingAs($user)->get(route('absensi.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Kepegawaian/Absensi/Create')
                ->where('karyawan.id', $karyawanId));
    }

    /**
     * Matriks keputusan bolehAkses(): route bermenu hanya untuk pemiliknya,
     * route tanpa menu sendiri tetap lolos lewat prefix menu yang dimiliki.
     *
     * @return array<string, array{int, string, bool}>
     */
    public static function matriksAkses(): array
    {
        return [
            'Karyawan → Monitor Absensi' => [6, 'absensi.index', false],
            'Finance → Monitor Absensi' => [4, 'absensi.index', false],
            'Supervisor → Monitor Absensi' => [5, 'absensi.index', true],
            'Karyawan → Approval SPJ (menu role 1-5)' => [6, 'spj.menunggu', false],
            'Supervisor → Approval SPJ' => [5, 'spj.menunggu', true],
            'Supervisor → Rekap Selisih SPJ (menu role 1,3,4)' => [5, 'spj.rekap-selisih', false],
            'Direktur → Rekap Selisih SPJ' => [2, 'spj.rekap-selisih', false],
            'Finance → Rekap Selisih SPJ' => [4, 'spj.rekap-selisih', true],
            'Karyawan → aksi turunan absensi.store' => [6, 'absensi.store', true],
            'Karyawan → aksi turunan spj.create' => [6, 'spj.create', true],
            'Finance → aksi turunan admin.payroll.generate' => [4, 'admin.payroll.generate', true],
            'Karyawan → admin.payroll.generate (tanpa menu payroll)' => [6, 'admin.payroll.generate', false],
        ];
    }

    #[DataProvider('matriksAkses')]
    public function test_matriks_boleh_akses(int $role, string $route, bool $boleh): void
    {
        $user = User::factory()->create(['role_id' => $role]);

        $this->assertSame($boleh, DynamicRolePermission::bolehAkses($user, $route));
    }

    public function test_pintasan_rekap_absensi_hilang_dari_dashboard_finance(): void
    {
        $finance = User::factory()->create(['role_id' => 4]);

        $this->actingAs($finance)->get(route('dashboard'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Dashboard')
                ->where('pintasan', fn ($pintasan) => ! collect($pintasan)->pluck('kunci')->contains('absensi.index')));
    }

    public function test_sidebar_tetap_mengikuti_role_has_menus(): void
    {
        [$karyawan] = $this->buatUser(6);
        [$supervisor] = $this->buatUser(5);

        $this->assertNotContains('absensi.index', $this->routeMenuSidebar($karyawan));
        $this->assertContains('absensi.create', $this->routeMenuSidebar($karyawan));
        $this->assertContains('absensi.index', $this->routeMenuSidebar($supervisor));
    }

    /** @return array<int, string|null> */
    private function routeMenuSidebar(User $user): array
    {
        $menus = [];
        $this->actingAs($user)->get(route('absensi.create'))
            ->assertInertia(function (Assert $page) use (&$menus) {
                $menus = $page->toArray()['props']['auth']['menus'];
            });

        return collect($menus)
            ->flatMap(fn ($m) => array_merge([$m['route_name'] ?? null], array_column($m['children'] ?? [], 'route_name')))
            ->all();
    }
}
