<?php

namespace Tests\Feature\Sistem;

use App\Http\Controllers\Admin\RoleMenuController;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Halaman Pengaturan Hak Akses (admin.role.*): setiap perubahan menu per role dan setiap role baru
 * dicatat di Audit Trail (siapa, role mana, menu yang ditambah dan dicabut).
 */
class RoleManagementTest extends KeuanganTestCase
{
    private User $admin;

    private int $grupId;

    private int $menuCutiId;

    private int $menuLemburId;

    private int $menuSlipId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->create(['role_id' => 1]);

        $this->grupId = $this->buatMenu('Pengajuan Saya', null);
        $this->menuCutiId = $this->buatMenu('Pengajuan Cuti', 'cuti.index', $this->grupId);
        $this->menuLemburId = $this->buatMenu('Pengajuan Lembur', 'lembur.index', $this->grupId);
        $this->menuSlipId = $this->buatMenu('Slip Gaji Saya', 'slip.index', $this->grupId);

        // Role Karyawan awalnya: grup + Cuti + Lembur
        foreach ([$this->grupId, $this->menuCutiId, $this->menuLemburId] as $menuId) {
            DB::table('role_has_menus')->insert(['role_id' => 6, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function buatMenu(string $judul, ?string $route, ?int $parentId = null): int
    {
        return DB::table('menus')->insertGetId([
            'parent_id' => $parentId, 'title' => $judul, 'route_name' => $route,
            'order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_simpan_hak_akses_mencatat_menu_yang_ditambah_dan_dicabut(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.role.update'), ['role_id' => 6, 'menu_ids' => [$this->grupId, $this->menuCutiId, $this->menuSlipId]])
            ->assertRedirect()
            ->assertSessionHas('success');

        $log = DB::table('audit_trails')->sole();
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $this->assertSame(RoleMenuController::MODUL_AUDIT, $log->modul);
        $this->assertSame('Ubah Hak Akses: Karyawan', $log->aksi);
        $this->assertSame(['role_id' => 6, 'nama_role' => 'Karyawan', 'jumlah_menu' => 3], json_decode($log->data_lama, true));

        $baru = json_decode($log->data_baru, true);
        $this->assertSame(6, $baru['role_id']);
        $this->assertSame('Karyawan', $baru['nama_role']);
        $this->assertSame(3, $baru['jumlah_menu']);
        $this->assertSame([['id' => $this->menuSlipId, 'menu' => 'Pengajuan Saya › Slip Gaji Saya', 'route_name' => 'slip.index']], $baru['ditambah']);
        $this->assertSame([['id' => $this->menuLemburId, 'menu' => 'Pengajuan Saya › Pengajuan Lembur', 'route_name' => 'lembur.index']], $baru['dicabut']);
    }

    public function test_simpan_tanpa_perubahan_tidak_dicatat(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.role.update'), ['role_id' => 6, 'menu_ids' => [$this->menuLemburId, $this->grupId, $this->menuCutiId]])
            ->assertSessionHas('success');

        $this->assertDatabaseCount('audit_trails', 0);
    }

    public function test_mencabut_semua_menu_tercatat_sebagai_dicabut(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.role.update'), ['role_id' => 6])
            ->assertSessionHas('success');

        $this->assertDatabaseCount('role_has_menus', 0);
        $baru = json_decode(DB::table('audit_trails')->sole()->data_baru, true);
        $this->assertSame([], $baru['ditambah']);
        $this->assertSame([$this->grupId, $this->menuCutiId, $this->menuLemburId], array_column($baru['dicabut'], 'id'));
        $this->assertSame('Pengajuan Saya', $baru['dicabut'][0]['menu']);
    }

    public function test_tambah_role_tercatat_di_audit_trail(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.role.storeRole'), ['nama_role' => 'Auditor Internal'])
            ->assertSessionHas('success');

        $roleId = (int) DB::table('roles')->where('nama_role', 'Auditor Internal')->value('id');
        $log = DB::table('audit_trails')->sole();
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $this->assertSame(RoleMenuController::MODUL_AUDIT, $log->modul);
        $this->assertSame('Tambah Role: Auditor Internal', $log->aksi);
        $this->assertNull($log->data_lama);
        $this->assertSame(['role_id' => $roleId, 'nama_role' => 'Auditor Internal'], json_decode($log->data_baru, true));
    }

    public function test_teks_aksi_dipotong_agar_muat_kolom_50_karakter(): void
    {
        $nama = str_repeat('Koordinator Wilayah ', 2).'Jawa Timur'; // 50 karakter

        $this->actingAs($this->admin)
            ->post(route('admin.role.storeRole'), ['nama_role' => $nama])
            ->assertSessionHas('success');

        $log = DB::table('audit_trails')->sole();
        $this->assertLessThanOrEqual(50, mb_strlen($log->aksi));
        $this->assertStringStartsWith('Tambah Role: Koordinator', $log->aksi);
        $this->assertSame($nama, json_decode($log->data_baru, true)['nama_role']);
    }
}
