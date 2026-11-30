<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use App\Services\Kepegawaian\BawahanKaryawan;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Cakupan Monitor Absensi: role 1, 2, 3 melihat semua karyawan; role 5 (Supervisor/Manager) hanya
 * bawahannya mengikuti rantai atasan_id (langsung & tidak langsung) + bawahan pemberi delegasi aktif.
 *
 * Struktur uji:
 *   Dept OPM: Manager OPM → SPV NOC → Staf NOC
 *   Dept FIN: SPV Accounting → Staf Accounting
 */
class MonitorAbsensiCakupanTest extends KeuanganTestCase
{
    private const DEPT_OPM = 1;

    private const DEPT_FIN = 2;

    private User $manager;

    private int $managerId;

    private User $spvNoc;

    private int $spvNocId;

    private int $stafNocId;

    private int $spvAccountingId;

    private int $stafAccountingId;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::DEPT_OPM => 'OPM', self::DEPT_FIN => 'FIN'] as $id => $kode) {
            DB::table('departemens')->insert([
                'id' => $id, 'kode_departemen' => $kode, 'nama_departemen' => $kode,
                'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $menuId = DB::table('menus')->insertGetId([
            'title' => 'Monitor Absensi', 'route_name' => 'absensi.index', 'order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ([1, 2, 3, 5] as $role) {
            DB::table('role_has_menus')->insert(['role_id' => $role, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }

        [$this->manager, $this->managerId] = $this->buatUser(5, self::DEPT_OPM);
        [$this->spvNoc, $this->spvNocId] = $this->buatUser(5, self::DEPT_OPM, $this->managerId);
        [, $this->stafNocId] = $this->buatUser(6, self::DEPT_OPM, $this->spvNocId);
        [, $this->spvAccountingId] = $this->buatUser(5, self::DEPT_FIN);
        [, $this->stafAccountingId] = $this->buatUser(6, self::DEPT_FIN, $this->spvAccountingId);
    }

    /** @return array<int, int> id karyawan yang tampil di Monitor Absensi */
    private function idTampil(User $user): array
    {
        $ids = [];
        $this->actingAs($user)->get(route('absensi.index'))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$ids) {
                $ids = array_column($page->toArray()['props']['absensiList'], 'id');
            });
        sort($ids);

        return $ids;
    }

    private function delegasi(int $pemberiId, int $penerimaId, string $mulai, string $selesai, string $status = 'Aktif'): void
    {
        DB::table('delegasi_wewenangs')->insert([
            'pemberi_id' => $pemberiId, 'penerima_id' => $penerimaId,
            'tgl_mulai' => $mulai, 'tgl_selesai' => $selesai,
            'alasan' => 'Cuti tahunan', 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_manager_melihat_staf_di_bawah_supervisornya(): void
    {
        $this->assertSame([$this->spvNocId, $this->stafNocId], $this->idTampil($this->manager));
    }

    public function test_supervisor_hanya_melihat_bawahannya_dan_tidak_melihat_departemen_lain(): void
    {
        $ids = $this->idTampil($this->spvNoc);

        $this->assertSame([$this->stafNocId], $ids);
        $this->assertNotContains($this->stafAccountingId, $ids);
        $this->assertNotContains($this->spvAccountingId, $ids);
    }

    public function test_statistik_mengikuti_cakupan_supervisor(): void
    {
        $this->actingAs($this->spvNoc)->get(route('absensi.index'))
            ->assertInertia(fn (Assert $page) => $page->where('stats.total_karyawan', 1));
    }

    public function test_delegasi_aktif_menambah_cakupan(): void
    {
        $hariIni = now('Asia/Jakarta')->toDateString();
        $this->delegasi($this->spvAccountingId, $this->spvNocId, $hariIni, $hariIni);

        $this->assertSame([$this->stafNocId, $this->stafAccountingId], $this->idTampil($this->spvNoc));
    }

    /** @return array<string, array{string, string, string}> */
    public static function delegasiTidakBerlaku(): array
    {
        return [
            'sudah kedaluwarsa' => ['-10 days', '-1 day', 'Aktif'],
            'belum mulai' => ['+1 day', '+5 days', 'Aktif'],
            'sudah dicabut' => ['-1 day', '+1 day', 'Dicabut'],
        ];
    }

    #[DataProvider('delegasiTidakBerlaku')]
    public function test_delegasi_yang_tidak_berlaku_tidak_menambah_cakupan(string $mulai, string $selesai, string $status): void
    {
        $this->delegasi(
            $this->spvAccountingId,
            $this->spvNocId,
            now('Asia/Jakarta')->modify($mulai)->toDateString(),
            now('Asia/Jakarta')->modify($selesai)->toDateString(),
            $status,
        );

        $this->assertSame([$this->stafNocId], $this->idTampil($this->spvNoc));
    }

    /** @return array<string, array{int}> */
    public static function roleLihatSemua(): array
    {
        return ['Admin' => [1], 'Direktur' => [2], 'HC' => [3]];
    }

    #[DataProvider('roleLihatSemua')]
    public function test_admin_direktur_dan_hc_melihat_semua_karyawan(int $role): void
    {
        $user = User::factory()->create(['role_id' => $role]);

        $this->assertCount(5, $this->idTampil($user));
    }

    public function test_supervisor_tanpa_data_karyawan_tidak_melihat_siapa_pun(): void
    {
        $spvTanpaKaryawan = User::factory()->create(['role_id' => 5]);

        $this->assertSame([], $this->idTampil($spvTanpaKaryawan));
    }

    /** @return array{array<int, string>, bool} [nama departemen di dropdown, cakupanTerbatas] */
    private function opsiDepartemen(User $user, array $query = []): array
    {
        $hasil = [];
        $this->actingAs($user)->get(route('absensi.index', $query))
            ->assertOk()
            ->assertInertia(function (Assert $page) use (&$hasil) {
                $props = $page->toArray()['props'];
                $hasil = [array_column($props['departemens'], 'nama_departemen'), $props['cakupanTerbatas']];
            });

        return $hasil;
    }

    public function test_dropdown_supervisor_hanya_departemen_bawahannya(): void
    {
        $this->assertSame([['OPM'], true], $this->opsiDepartemen($this->spvNoc));
    }

    public function test_dropdown_manager_hanya_departemen_bawahannya(): void
    {
        $this->assertSame([['OPM'], true], $this->opsiDepartemen($this->manager));
    }

    public function test_dropdown_supervisor_dengan_delegasi_lintas_departemen_berisi_keduanya(): void
    {
        $hariIni = now('Asia/Jakarta')->toDateString();
        $this->delegasi($this->spvAccountingId, $this->spvNocId, $hariIni, $hariIni);

        $this->assertSame([['FIN', 'OPM'], true], $this->opsiDepartemen($this->spvNoc));
    }

    public function test_dropdown_hc_berisi_semua_departemen(): void
    {
        $hc = User::factory()->create(['role_id' => 3]);

        $this->assertSame([['FIN', 'OPM'], false], $this->opsiDepartemen($hc));
    }

    public function test_filter_departemen_di_luar_cakupan_diabaikan(): void
    {
        $this->actingAs($this->spvNoc)->get(route('absensi.index', ['departemen_id' => self::DEPT_FIN]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('filters.departemen_id', '')
                ->has('absensiList', 1)
                ->where('absensiList.0.id', $this->stafNocId));
    }

    public function test_rantai_atasan_yang_melingkar_tidak_membuat_perulangan_tanpa_akhir(): void
    {
        // Data rusak: Manager OPM tercatat sebagai bawahan Staf NOC
        DB::table('karyawans')->where('id', $this->managerId)->update(['atasan_id' => $this->stafNocId]);

        $ids = app(BawahanKaryawan::class)->bawahanDari($this->managerId);
        sort($ids);

        $this->assertSame([$this->spvNocId, $this->stafNocId], $ids);
    }
}
