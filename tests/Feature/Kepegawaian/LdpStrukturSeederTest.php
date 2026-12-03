<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Karyawan;
use App\Models\User;
use App\Services\KasbonLimitService;
use Database\Seeders\LdpStrukturSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class LdpStrukturSeederTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        foreach ([1 => 'Admin', 2 => 'Direktur', 3 => 'HC', 4 => 'Finance', 5 => 'Supervisor', 6 => 'Karyawan'] as $id => $nama) {
            DB::table('roles')->insert(['id' => $id, 'nama_role' => $nama, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function karyawan(string $username): Karyawan
    {
        return User::where('username', $username)->firstOrFail()->karyawan;
    }

    public function test_struktur_ldp_2026_idempoten_dan_lengkap(): void
    {
        $this->seed(LdpStrukturSeeder::class);
        $this->seed(LdpStrukturSeeder::class);

        $jumlah = count(LdpStrukturSeeder::STRUKTUR);
        $this->assertSame($jumlah, User::where('email', 'like', '%@ldp.co.id')->count());
        $this->assertSame($jumlah, DB::table('riwayat_gajis')->whereNull('effective_date_end')->count());
        $this->assertSame(0, Karyawan::whereNull('no_telp')->count());

        $this->assertNull($this->karyawan('ceo')->atasan_id);
        $this->assertSame($this->karyawan('puji')->id, $this->karyawan('syahrul')->atasan_id);
        $this->assertSame(6, User::where('username', 'syahrul')->value('role_id'));
        $this->assertSame($this->karyawan('bagusdwi')->id, $this->karyawan('abi')->atasan_id);
        $this->assertSame('OPM', $this->karyawan('staff.cs2')->departemen->kode_departemen);
        $this->assertTrue($this->karyawan('staff.cs2')->departemen->is_wajib_logbook);

        // Kasbon langsung punya gaji pokok aktif
        $this->assertEquals(4500000, app(KasbonLimitService::class)->gajiPokok($this->karyawan('staff.bro1')->id));
        $this->assertEquals(3, DB::table('master_shifts')->whereIn('kode_shift', ['PAGI', 'SIANG', 'MALAM'])->count());
    }

    /** Koreksi bagan sesuai jawaban kantor 2026-11-28. */
    public function test_koreksi_struktur_sesuai_jawaban_kantor(): void
    {
        $this->seed(LdpStrukturSeeder::class);

        // Departemen legacy IT/HRD tidak dibuat lagi; Sales & IPrime jadi departemen sendiri
        $this->assertFalse(DB::table('departemens')->whereIn('kode_departemen', ['IT', 'HRD'])->exists());
        $this->assertDatabaseHas('departemens', ['kode_departemen' => 'IPR', 'nama_departemen' => 'Sales & IPrime']);
        $this->assertSame('IPR', $this->karyawan('mikha')->departemen->kode_departemen);
        $this->assertSame('IPR', $this->karyawan('staff.iprime1')->departemen->kode_departemen);
        $this->assertSame($this->karyawan('mikha')->id, $this->karyawan('staff.iprime1')->atasan_id);
        $this->assertSame('SLS', $this->karyawan('sulistyanto')->departemen->kode_departemen);
        $this->assertSame('SLS', $this->karyawan('staff.sls1')->departemen->kode_departemen);

        // Elvira: Officer/Staf (STF, GOL-1A), tetap role Supervisor dan melapor ke MD
        $elvira = $this->karyawan('elvira');
        $this->assertSame('STF', $elvira->jabatan->kode_jabatan);
        $this->assertSame('GOL-1A', $elvira->golongan->kode_golongan);
        $this->assertSame('Staff', $elvira->kategori_tarif_spj);
        $this->assertSame(5, User::where('username', 'elvira')->value('role_id'));
        $this->assertSame($this->karyawan('md')->id, $elvira->atasan_id);
        $this->assertEquals(4500000, app(KasbonLimitService::class)->gajiPokok($elvira->id));
        $this->assertSame($elvira->id, $this->karyawan('staff.bro1')->atasan_id);

        // Anas tetap SPV; Bagus Wakil Manager Infra & Backbone
        $this->assertSame('SPV', $this->karyawan('anas')->jabatan->kode_jabatan);
        $bagus = $this->karyawan('bagusdwi');
        $this->assertSame('WKM', $bagus->jabatan->kode_jabatan);
        $this->assertSame('Wakil Manager Infra & Backbone', $bagus->nama_posisi);
        $this->assertSame($this->karyawan('ridwan')->id, $bagus->atasan_id);
        $this->assertSame($bagus->id, $this->karyawan('abi')->atasan_id);
        $this->assertSame($bagus->id, $this->karyawan('puguh')->atasan_id);

        // Akun uji bawahan Bagus mengikuti nama unit (username tetap)
        $this->assertSame('Staff Infra & Backbone 1', $this->karyawan('staff.wkopm1')->nama_lengkap);
        $this->assertSame('Staff Infra & Backbone 1', User::where('username', 'staff.wkopm1')->value('name'));
        $this->assertSame($bagus->id, $this->karyawan('staff.wkopm1')->atasan_id);
    }

    public function test_koreksi_jenjang_menimpa_riwayat_gaji_awal_tanpa_baris_baru(): void
    {
        $this->seed(LdpStrukturSeeder::class);
        $elvira = $this->karyawan('elvira');
        // Simulasi data lama: Elvira tercatat MGR / GOL-3A
        DB::table('riwayat_gajis')->where('karyawan_id', $elvira->id)->update(['nominal_gaji_pokok' => 12000000]);

        $this->seed(LdpStrukturSeeder::class);

        $riwayat = DB::table('riwayat_gajis')->where('karyawan_id', $elvira->id)->get();
        $this->assertCount(1, $riwayat);
        $this->assertEquals(4500000, $riwayat->first()->nominal_gaji_pokok);
        $this->assertSame(LdpStrukturSeeder::TANGGAL_GAJI_BERLAKU, substr($riwayat->first()->effective_date_start, 0, 10));
    }
}
