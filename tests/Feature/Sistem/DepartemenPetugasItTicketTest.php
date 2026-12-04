<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Database\Seeders\PengaturanSeeder;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * K0 SRS 21: departemen petugas IT adalah parameter sistem `it_ticket_departemen_petugas` (bawaan HC),
 * dipakai Gate `tangani-it-ticket` (controller dan menu). Role Admin dan HC tetap petugas.
 */
class DepartemenPetugasItTicketTest extends ItTicketTestCase
{
    private function aturDepartemen(?string $kode): void
    {
        DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->delete();
        if ($kode !== null) {
            DB::table('pengaturans')->insert(['kunci' => ItTicket::KUNCI_DEPARTEMEN_PETUGAS, 'nilai' => $kode, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    public function test_tanpa_pengaturan_departemen_petugas_tetap_hc(): void
    {
        $this->aturDepartemen(null);

        $this->actingAs($this->petugas())->get(route('admin.ticket.index'))->assertOk();
        $this->actingAs($this->pelapor())->get(route('admin.ticket.index'))->assertForbidden();
    }

    public function test_departemen_petugas_mengikuti_parameter(): void
    {
        $this->aturDepartemen('INF');
        $stafInf = $this->buatUser(6, self::DEPT_INF)[0];
        $stafHc = $this->buatUser(6, self::DEPT_HC)[0];

        $this->actingAs($stafInf)->get(route('admin.ticket.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $this->assertContains(
                ItTicket::ROUTE_MONITORING, array_column($page->toArray()['props']['auth']['menus'], 'route_name')
            ));
        $this->actingAs($stafHc)->get(route('admin.ticket.index'))->assertForbidden();
    }

    public function test_role_admin_dan_hc_tetap_petugas_apa_pun_parameternya(): void
    {
        $this->aturDepartemen('INF');

        foreach ([1, 3] as $role) {
            $this->actingAs(User::factory()->create(['role_id' => $role]))->get(route('admin.ticket.index'))->assertOk();
        }
    }

    public function test_seeder_mendaftarkan_kunci_dengan_nilai_hc_tanpa_menimpa(): void
    {
        $this->aturDepartemen(null);
        $this->seed(PengaturanSeeder::class);
        $this->assertSame('HC', DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->value('nilai'));

        DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->update(['nilai' => 'INF']);
        $this->seed(PengaturanSeeder::class);
        $this->assertSame('INF', DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->value('nilai'));
    }

    public function test_admin_mengubah_parameter_dari_halaman_parameter_sistem_dan_tercatat(): void
    {
        $this->aturDepartemen('HC');
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)->from(route('admin.pengaturan.index'))
            ->post(route('admin.pengaturan.store'), [ItTicket::KUNCI_DEPARTEMEN_PETUGAS => 'INF'] + $this->isianParameterLain())
            ->assertSessionHasNoErrors();

        $this->assertSame('INF', DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->value('nilai'));
        $this->assertDatabaseHas('audit_trails', ['user_id' => $admin->id, 'modul' => 'Parameter Sistem']);
    }

    public function test_kode_departemen_yang_tidak_ada_ditolak(): void
    {
        $this->aturDepartemen('HC');

        $this->actingAs(User::factory()->create(['role_id' => 1]))
            ->post(route('admin.pengaturan.store'), [ItTicket::KUNCI_DEPARTEMEN_PETUGAS => 'XYZ'] + $this->isianParameterLain())
            ->assertSessionHasErrors([ItTicket::KUNCI_DEPARTEMEN_PETUGAS => 'Departemen petugas IT Helpdesk tidak ditemukan.']);

        $this->assertSame('HC', DB::table('pengaturans')->where('kunci', ItTicket::KUNCI_DEPARTEMEN_PETUGAS)->value('nilai'));
    }

    public function test_halaman_parameter_sistem_mengirim_daftar_departemen(): void
    {
        $this->actingAs(User::factory()->create(['role_id' => 1]))->get(route('admin.pengaturan.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('departemens', [['kode' => 'HC', 'nama' => 'Human Capital'], ['kode' => 'INF', 'nama' => 'Infra & Backbone']]));
    }

    /** Isian wajib lain di form Parameter Sistem (kunci belum ada di DB uji, jadi tidak disimpan). */
    private function isianParameterLain(): array
    {
        return [
            'koordinat_kantor' => '-7.795580, 110.369490', 'radius_absensi' => '100', 'jam_masuk_operasional' => '08:00',
            'toleransi_keterlambatan' => '15', 'buka_absen_menit' => '60', 'batas_approval_finance' => '0',
            'maksimal_kasbon_finance' => '0', 'maksimal_kasbon_divisi' => '0', 'nama_hc_manager' => '',
            'lembur_metode' => 'flat', 'tarif_lembur_per_jam' => '0', 'lembur_tarif_hari_kerja' => '0', 'lembur_tarif_libur' => '0',
            'lembur_tarif_idul_fitri' => '0', 'lembur_jam_per_tarif_hari_kerja' => '5', 'lembur_jam_per_tarif_libur' => '8',
            'lembur_jam_per_tarif_idul_fitri' => '8', 'lembur_mulai_periode' => '', 'hari_kerja_reguler' => 'senin_jumat',
            'bpjs_jht_karyawan' => '2', 'bpjs_jp_karyawan' => '1', 'bpjs_kes_karyawan' => '1', 'bpjs_jht_perusahaan' => '3.7',
            'bpjs_jp_perusahaan' => '2', 'bpjs_kes_perusahaan' => '4', 'bpjs_jkk_perusahaan' => '0.24', 'bpjs_jkm_perusahaan' => '0.3',
            'bpjs_batas_upah_jp' => '0', 'bpjs_batas_upah_kes' => '0',
        ];
    }
}
