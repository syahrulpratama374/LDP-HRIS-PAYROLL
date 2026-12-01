<?php

namespace Tests\Feature\Keuangan;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Slip gaji (PayrollController::authorizeSlip): Admin dan Finance boleh membuka semua slip;
 * peran lain hanya slip miliknya yang sudah Disetujui.
 */
class SlipGajiAksesTest extends KeuanganTestCase
{
    private const PESAN_TOLAK = 'Anda tidak berhak mengakses slip gaji ini.';

    private User $pemilik;

    private int $pemilikId;

    private int $slipSendiri;

    private int $slipDraftSendiri;

    private int $slipOrangLain;

    private int $slipDraftOrangLain;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('departemens')->insert([
            'id' => 1, 'kode_departemen' => 'OPM', 'nama_departemen' => 'Operation & Maintenance',
            'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now(),
        ]);

        // Menu "Slip Gaji Saya" dimiliki semua role, seperti di DB
        $menuId = DB::table('menus')->insertGetId([
            'title' => 'Slip Gaji Saya', 'route_name' => 'slip.index', 'order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([1, 2, 3, 4, 5, 6] as $role) {
            DB::table('role_has_menus')->insert(['role_id' => $role, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }

        [$this->pemilik, $this->pemilikId] = $this->buatUser(6);
        [, $lainId] = $this->buatUser(6);

        $this->slipSendiri = $this->buatPayroll($this->pemilikId, 'Disetujui', 10, 2026);
        $this->slipDraftSendiri = $this->buatPayroll($this->pemilikId, 'Draft', 11, 2026);
        $this->slipOrangLain = $this->buatPayroll($lainId, 'Disetujui', 10, 2026);
        $this->slipDraftOrangLain = $this->buatPayroll($lainId, 'Draft', 11, 2026);
    }

    public function test_karyawan_membuka_dan_mengunduh_slip_sendiri_yang_disetujui(): void
    {
        $this->actingAs($this->pemilik)->get(route('slip.show', $this->slipSendiri))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('Payroll/Show')->where('payroll.id', $this->slipSendiri));

        $this->actingAs($this->pemilik)->get(route('slip.download', $this->slipSendiri))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }

    public function test_karyawan_ditolak_membuka_dan_mengunduh_slip_orang_lain(): void
    {
        $this->actingAs($this->pemilik)->get(route('slip.show', $this->slipOrangLain))
            ->assertForbidden()
            ->assertInertia(fn (Assert $page) => $page->component('Error')->where('pesan', self::PESAN_TOLAK));

        $this->actingAs($this->pemilik)->get(route('slip.download', $this->slipOrangLain))->assertForbidden();
    }

    public function test_slip_belum_disetujui_tidak_terlihat_oleh_pemiliknya(): void
    {
        $this->actingAs($this->pemilik)->get(route('slip.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('Payroll/MyPayslips')
                ->has('payrolls', 1)
                ->where('payrolls.0.id', $this->slipSendiri)
            );

        $this->actingAs($this->pemilik)->get(route('slip.show', $this->slipDraftSendiri))->assertForbidden();
        $this->actingAs($this->pemilik)->get(route('slip.download', $this->slipDraftSendiri))->assertForbidden();
    }

    /** @return array<string, array{int}> */
    public static function rolePenggajian(): array
    {
        return ['Admin' => [1], 'Finance' => [4]];
    }

    #[DataProvider('rolePenggajian')]
    public function test_admin_dan_finance_boleh_membuka_slip_siapa_pun_termasuk_draft(int $roleId): void
    {
        [$user] = $this->buatUser($roleId);

        foreach ([$this->slipOrangLain, $this->slipDraftOrangLain, $this->slipSendiri] as $slip) {
            $this->actingAs($user)->get(route('slip.show', $slip))->assertOk();
        }
        $this->actingAs($user)->get(route('slip.download', $this->slipOrangLain))->assertOk();
    }

    /** @return array<string, array{int}> */
    public static function roleNonPenggajian(): array
    {
        return ['Direktur' => [2], 'HC' => [3], 'Supervisor' => [5]];
    }

    #[DataProvider('roleNonPenggajian')]
    public function test_direktur_hc_dan_supervisor_hanya_slip_sendiri(int $roleId): void
    {
        [$user, $karyawanId] = $this->buatUser($roleId);
        $slipnya = $this->buatPayroll($karyawanId, 'Disetujui', 10, 2026);

        $this->actingAs($user)->get(route('slip.show', $slipnya))->assertOk();
        $this->actingAs($user)->get(route('slip.show', $this->slipOrangLain))->assertForbidden();
        $this->actingAs($user)->get(route('slip.download', $this->slipOrangLain))->assertForbidden();
    }

    public function test_akun_tanpa_data_karyawan_ditolak(): void
    {
        $user = User::factory()->create(['role_id' => 6]);

        $this->actingAs($user)->get(route('slip.show', $this->slipSendiri))->assertForbidden();
        $this->actingAs($user)->get(route('slip.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->has('payrolls', 0));
    }
}
