<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Monitoring & penanganan IT Ticket: hanya Admin, role HC, dan karyawan departemen Human Capital
 * (tim GA bagian dari HC). Aturan yang sama dipakai controller dan menu sidebar.
 */
class ItTicketAksesTest extends KeuanganTestCase
{
    private const DEPT_HC = 1;

    private const DEPT_INF = 2;

    private const DEPT_OPM = 3;

    private const DEPT_FIN = 4;

    private const DEPT_IT = 5;

    private const DEPT_GA = 6;

    private int $menuTiket;

    private ItTicket $tiket;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([
            self::DEPT_HC => ['HC', 'Human Capital'],
            self::DEPT_INF => ['INF', 'Infra & Backbone'],
            self::DEPT_OPM => ['OPM', 'Operation & Maintenance (OPM)'],
            self::DEPT_FIN => ['FIN', 'Finance & Accounting'],
            self::DEPT_IT => ['IT', 'Information Technology (IT)'],
            self::DEPT_GA => ['GA', 'General Affair'],
        ] as $id => [$kode, $nama]) {
            DB::table('departemens')->insert(['id' => $id, 'kode_departemen' => $kode, 'nama_departemen' => $nama, 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        }

        // Struktur menu seperti MenuSeeder: grup "Sistem & Aset" berisi Monitoring IT Ticket (+ Aset untuk HC)
        $grup = $this->menu(null, 'Sistem & Aset', null);
        $this->menuTiket = $this->menu($grup, 'Monitoring IT Ticket', ItTicket::ROUTE_MONITORING);
        $aset = $this->menu($grup, 'Manajemen Aset', 'admin.aset.index');
        foreach ([1, 3, 5, 6] as $role) {
            $this->beriAkses($role, [$grup, $this->menuTiket]);
        }
        $this->beriAkses(3, [$aset]);
        // Lapor tiket (IT Helpdesk) untuk semua role; Finance & Direktur tidak punya menu monitoring (sama dengan data)
        $helpdesk = $this->menu(null, 'IT Helpdesk', 'ticket.index');
        foreach ([1, 2, 3, 4, 5, 6] as $role) {
            $this->beriAkses($role, [$helpdesk]);
        }

        [$pelapor] = $this->buatUser(6, self::DEPT_OPM);
        $this->tiket = ItTicket::create([
            'user_id' => $pelapor->id, 'judul' => 'Printer rusak', 'modul' => 'Hardware',
            'prioritas' => 'Sedang', 'deskripsi' => 'Tidak bisa mencetak', 'status' => 'Pending', 'persentase_progress' => 0,
        ]);
    }

    private function menu(?int $parentId, string $judul, ?string $route): int
    {
        return DB::table('menus')->insertGetId([
            'parent_id' => $parentId, 'title' => $judul, 'route_name' => $route,
            'order' => 0, 'is_active' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array<int, int> $menuIds */
    private function beriAkses(int $roleId, array $menuIds): void
    {
        foreach ($menuIds as $menuId) {
            DB::table('role_has_menus')->insert(['role_id' => $roleId, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function user(int $roleId, int $deptId): User
    {
        return $this->buatUser($roleId, $deptId)[0];
    }

    /** @return array<int, string> route_name semua menu & submenu yang dikirim ke sidebar */
    private function routeMenuSidebar(User $user): array
    {
        $menus = [];
        $this->actingAs($user)->get(route('ticket.index'))
            ->assertInertia(function (Assert $page) use (&$menus) {
                $menus = $page->toArray()['props']['auth']['menus'];
            });

        return collect($menus)
            ->flatMap(fn ($m) => array_merge([$m['title']], array_column($m['children'] ?? [], 'route_name')))
            ->all();
    }

    private function updateTiket(User $user)
    {
        return $this->actingAs($user)->post(route('admin.ticket.update', $this->tiket->id), [
            'status' => 'Diproses', 'persentase_progress' => 40, 'catatan' => 'Dicek tim GA',
        ]);
    }

    public function test_supervisor_dan_staf_departemen_hc_bisa_membuka_dan_menangani_tiket(): void
    {
        foreach ([5 => 'SPV HC (hakim)', 6 => 'Staf HC (staff.hc1)'] as $role => $label) {
            $user = $this->user($role, self::DEPT_HC);

            $this->actingAs($user)->get(route('admin.ticket.index'))
                ->assertOk()
                ->assertInertia(fn (Assert $page) => $page->component('ItTicket/AdminIndex')->has('tickets', 1));
            $this->assertContains(ItTicket::ROUTE_MONITORING, $this->routeMenuSidebar($user), $label);
        }

        $this->updateTiket($this->user(5, self::DEPT_HC))->assertRedirect();
        $this->assertSame('Diproses', $this->tiket->fresh()->status);
        $this->assertSame(40, $this->tiket->fresh()->persentase_progress);
        $this->assertDatabaseHas('riwayat_it_tickets', ['ticket_id' => $this->tiket->id, 'progress_baru' => 40, 'catatan' => 'Dicek tim GA']);
    }

    public function test_role_hc_dan_admin_tanpa_data_karyawan_tetap_bisa(): void
    {
        foreach ([3, 1] as $role) {
            $user = User::factory()->create(['role_id' => $role]);
            $this->actingAs($user)->get(route('admin.ticket.index'))->assertOk();
            $this->assertContains(ItTicket::ROUTE_MONITORING, $this->routeMenuSidebar($user));
        }
    }

    public function test_supervisor_dan_karyawan_di_luar_hc_tidak_melihat_menu_dan_mendapat_403(): void
    {
        $luarHc = [
            'SPV Infra' => $this->user(5, self::DEPT_INF),
            'Staf OPM' => $this->user(6, self::DEPT_OPM),
            'Staf dept IT lama' => $this->user(6, self::DEPT_IT),
            'Staf dept GA' => $this->user(6, self::DEPT_GA),
        ];

        foreach ($luarHc as $label => $user) {
            $this->actingAs($user)->get(route('admin.ticket.index'))->assertForbidden();
            $this->updateTiket($user)->assertForbidden();

            $sidebar = $this->routeMenuSidebar($user);
            $this->assertNotContains(ItTicket::ROUTE_MONITORING, $sidebar, $label);
            // Grup yang hanya berisi Monitoring IT Ticket ikut disembunyikan
            $this->assertNotContains('Sistem & Aset', $sidebar, $label);
        }

        $this->assertSame('Pending', $this->tiket->fresh()->status);
        $this->assertDatabaseCount('riwayat_it_tickets', 0);
    }

    public function test_finance_dan_direktur_tetap_ditolak(): void
    {
        foreach ([4 => self::DEPT_FIN, 2 => self::DEPT_INF] as $role => $dept) {
            $user = $this->user($role, $dept);
            $this->actingAs($user)->get(route('admin.ticket.index'))->assertForbidden();
            $this->updateTiket($user)->assertForbidden();
        }
    }

    public function test_grup_tetap_tampil_bila_masih_ada_submenu_lain(): void
    {
        // Role HC di departemen lain tetap penangan (role HC), dan grup tetap berisi Aset
        $sidebar = $this->routeMenuSidebar($this->user(3, self::DEPT_INF));
        $this->assertContains('Sistem & Aset', $sidebar);
        $this->assertContains('admin.aset.index', $sidebar);
        $this->assertContains(ItTicket::ROUTE_MONITORING, $sidebar);
    }
}
