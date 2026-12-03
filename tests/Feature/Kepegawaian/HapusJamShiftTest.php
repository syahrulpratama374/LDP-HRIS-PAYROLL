<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Jam Shift yang sudah dipakai roster atau logbook tidak boleh dihapus: di MySQL roster menahan
 * penghapusan (FK RESTRICT → error 500) dan logbook ikut terhapus (FK CASCADE). Test ini memakai
 * foreign key SQLite yang aktif (bukan KeuanganTestCase yang mematikannya) agar perilaku FK ikut teruji.
 */
class HapusJamShiftTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private int $karyawanId;

    private int $shiftId;

    protected function setUp(): void
    {
        parent::setUp();

        DB::table('roles')->insert(['id' => 1, 'nama_role' => 'Admin', 'created_at' => now(), 'updated_at' => now()]);
        $this->admin = User::factory()->create(['role_id' => 1]);

        $departemenId = DB::table('departemens')->insertGetId(['kode_departemen' => 'OPM', 'nama_departemen' => 'OPM', 'is_wajib_logbook' => true, 'created_at' => now(), 'updated_at' => now()]);
        $jabatanId = DB::table('jabatans')->insertGetId(['kode_jabatan' => 'STF', 'nama_jabatan' => 'Staf', 'created_at' => now(), 'updated_at' => now()]);
        $golonganId = DB::table('golongans')->insertGetId(['kode_golongan' => 'G1', 'nama_golongan' => 'G1', 'gaji_pokok' => 5000000, 'created_at' => now(), 'updated_at' => now()]);
        $ptkpId = DB::table('master_ptkps')->insertGetId(['kode_ptkp' => 'TK/0', 'nominal_neto_tahunan' => 54000000, 'created_at' => now(), 'updated_at' => now()]);
        $this->karyawanId = DB::table('karyawans')->insertGetId([
            'user_id' => User::factory()->create(['role_id' => 1])->id,
            'departemen_id' => $departemenId, 'jabatan_id' => $jabatanId, 'golongan_id' => $golonganId, 'ptkp_id' => $ptkpId,
            'nik_internal' => 'NIK1', 'nama_lengkap' => 'Staf NOC', 'tempat_lahir' => 'Yogyakarta', 'tgl_lahir' => '1995-01-01',
            'agama' => 'Islam', 'status_pernikahan' => 'Belum Menikah', 'tgl_bergabung' => '2024-01-01',
            'no_ktp_encrypted' => 'x', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->shiftId = DB::table('master_shifts')->insertGetId([
            'kode_shift' => 'MALAM', 'nama_shift' => 'Shift Malam', 'jam_masuk' => '23:00', 'jam_keluar' => '07:00',
            'lintas_hari' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function hapus()
    {
        return $this->actingAs($this->admin)->from(route('shift.index'))->delete(route('shift.destroy', $this->shiftId));
    }

    public function test_shift_yang_dipakai_roster_tidak_dapat_dihapus(): void
    {
        DB::table('jadwal_shift_karyawans')->insert(['karyawan_id' => $this->karyawanId, 'shift_id' => $this->shiftId, 'tanggal' => '2026-01-12', 'created_at' => now(), 'updated_at' => now()]);

        $this->hapus()
            ->assertRedirect(route('shift.index'))
            ->assertSessionHas('error', 'Jam Shift "Shift Malam" tidak dapat dihapus karena sudah dipakai di 1 jadwal roster dan 0 catatan logbook. Kosongkan atau ganti jadwal yang memakainya terlebih dahulu.');

        $this->assertDatabaseHas('master_shifts', ['id' => $this->shiftId]);
        $this->assertSame(1, DB::table('jadwal_shift_karyawans')->count());
    }

    public function test_shift_yang_dipakai_logbook_tidak_dapat_dihapus_dan_logbook_tetap_ada(): void
    {
        DB::table('logbook_shifts')->insert(['karyawan_id' => $this->karyawanId, 'shift_id' => $this->shiftId, 'tanggal' => '2026-01-12', 'catatan_handover' => 'Link backbone aman', 'created_at' => now(), 'updated_at' => now()]);

        $this->hapus()
            ->assertRedirect(route('shift.index'))
            ->assertSessionHas('error', 'Jam Shift "Shift Malam" tidak dapat dihapus karena sudah dipakai di 0 jadwal roster dan 1 catatan logbook. Kosongkan atau ganti jadwal yang memakainya terlebih dahulu.');

        $this->assertDatabaseHas('master_shifts', ['id' => $this->shiftId]);
        $this->assertDatabaseHas('logbook_shifts', ['catatan_handover' => 'Link backbone aman']);
    }

    public function test_shift_yang_belum_dipakai_dapat_dihapus(): void
    {
        $this->hapus()
            ->assertRedirect(route('shift.index'))
            ->assertSessionHas('success', 'Master Shift berhasil dihapus.');

        $this->assertDatabaseMissing('master_shifts', ['id' => $this->shiftId]);
    }
}
