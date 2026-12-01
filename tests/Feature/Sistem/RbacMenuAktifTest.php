<?php

namespace Tests\Feature\Sistem;

use App\Http\Middleware\DynamicRolePermission;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * DynamicRolePermission hanya menganggap menu aktif, selaras dengan sidebar: menu dengan
 * is_active = 0, atau submenu di bawah grup nonaktif, tidak memberi akses walau barisnya
 * masih ada di role_has_menus.
 */
class RbacMenuAktifTest extends KeuanganTestCase
{
    private function buatMenu(string $judul, ?string $route, bool $aktif = true, ?int $parentId = null, array $roles = [6]): int
    {
        $menuId = DB::table('menus')->insertGetId([
            'parent_id' => $parentId, 'title' => $judul, 'route_name' => $route,
            'order' => 0, 'is_active' => $aktif, 'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roles as $role) {
            DB::table('role_has_menus')->insert(['role_id' => $role, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $menuId;
    }

    private function karyawan(): User
    {
        return $this->buatUser(6)[0];
    }

    public function test_menu_nonaktif_tidak_membuka_routenya_maupun_aksi_turunannya(): void
    {
        $this->buatMenu('Pengajuan Lembur', 'lembur.index', aktif: false);
        $user = $this->karyawan();

        $this->assertFalse(DynamicRolePermission::bolehAkses($user, 'lembur.index'));
        $this->assertFalse(DynamicRolePermission::bolehAkses($user, 'lembur.store'));
        $this->actingAs($user)->get(route('lembur.index'))->assertForbidden();
    }

    public function test_menu_aktif_tetap_membuka_route_dan_aksi_turunan(): void
    {
        $this->buatMenu('Pengajuan Lembur', 'lembur.index');
        $user = $this->karyawan();

        $this->assertTrue(DynamicRolePermission::bolehAkses($user, 'lembur.index'));
        $this->assertTrue(DynamicRolePermission::bolehAkses($user, 'lembur.store'));
        $this->actingAs($user)->get(route('lembur.index'))->assertOk();
    }

    public function test_submenu_aktif_di_bawah_grup_nonaktif_tidak_memberi_akses(): void
    {
        $grup = $this->buatMenu('Pengajuan Saya', null, aktif: false);
        $this->buatMenu('Pengajuan Lembur', 'lembur.index', parentId: $grup);
        $user = $this->karyawan();

        $this->assertFalse(DynamicRolePermission::bolehAkses($user, 'lembur.index'));
        $this->actingAs($user)->get(route('lembur.index'))->assertForbidden();
    }

    public function test_menu_nonaktif_tidak_bisa_dibuka_lewat_prefix_menu_aktif_lain(): void
    {
        // Absensi (aktif) berprefix 'absensi.'; Monitor Absensi milik role ini tetapi dinonaktifkan
        $this->buatMenu('Absensi', 'absensi.create');
        $this->buatMenu('Monitor Absensi', 'absensi.index', aktif: false);
        $user = $this->karyawan();

        $this->assertTrue(DynamicRolePermission::bolehAkses($user, 'absensi.create'));
        $this->assertTrue(DynamicRolePermission::bolehAkses($user, 'absensi.store'));
        $this->assertFalse(DynamicRolePermission::bolehAkses($user, 'absensi.index'));
    }

    public function test_menu_nonaktif_juga_tidak_tampil_di_sidebar(): void
    {
        $this->buatMenu('Pengajuan Cuti', 'cuti.index');
        $this->buatMenu('Pengajuan Lembur', 'lembur.index', aktif: false);
        $user = $this->karyawan();

        $this->actingAs($user)->get(route('cuti.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->has('auth.menus', 1)
                ->where('auth.menus.0.route_name', 'cuti.index')
            );
    }
}
