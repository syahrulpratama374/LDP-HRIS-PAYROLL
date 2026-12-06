<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Aset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A2 (SRS 22, K3) — gerbang exit clearance: karyawan tidak dapat dinonaktifkan selama masih ada aset
 * APA PUN atas namanya (semua status), sama dengan gerbang hapus karyawan. Pesan menyebut kode aset.
 */
class GerbangAsetNonaktifTest extends KeuanganTestCase
{
    private User $hc;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'nominal_neto_tahunan' => 54_000_000, 'kategori_ter' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('departemens')->insertOrIgnore(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('jabatans')->insertOrIgnore(['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('golongans')->insertOrIgnore(['id' => 1, 'kode_golongan' => 'G1', 'nama_golongan' => 'G1', 'gaji_pokok' => 3_100_000, 'created_at' => now(), 'updated_at' => now()]);
        $this->beriMenu(3, 'karyawan.index');
        [$this->hc] = $this->buatUser(3);
        [$user, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['nik_internal' => 'LDP-26099', 'email_kantor' => 'dudu@ldp.test']);
        DB::table('users')->where('id', $user->id)->update(['username' => 'LDP-26099', 'email' => 'dudu@ldp.test']);
    }

    private function nonaktifkan(): TestResponse
    {
        return $this->actingAs($this->hc)->from(route('karyawan.edit', $this->karyawanId))->put(route('karyawan.update', $this->karyawanId), [
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'jenis_kelamin' => 'Laki-laki',
            'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01', 'agama' => 'Islam',
            'status_pernikahan' => 'Kawin', 'alamat_ktp' => 'Jl. A', 'alamat_domisili' => 'Jl. A',
            'email_kantor' => 'dudu@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1,
            'no_ktp' => '3401010101010001', 'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281',
            'status_aktif' => false, 'tgl_non_aktif' => '2026-01-10', 'alasan_non_aktif' => 'Resign', 'keluargas' => [],
        ]);
    }

    private function statusAktif(): int
    {
        return (int) DB::table('karyawans')->where('id', $this->karyawanId)->value('status_aktif');
    }

    /** @return array<string, array{0: string}> */
    public static function semuaStatus(): array
    {
        return ['Dipakai' => ['Dipakai'], 'Maintenance' => ['Maintenance'], 'Rusak' => ['Rusak'], 'Tersedia (data lama)' => ['Tersedia']];
    }

    #[DataProvider('semuaStatus')]
    public function test_aset_berstatus_apa_pun_menahan_penonaktifan(string $status): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'status' => $status, 'penanggung_jawab_id' => $this->karyawanId]);

        $this->nonaktifkan()->assertSessionHasErrors('error');

        $this->assertSame(1, $this->statusAktif());
        $pesan = session('errors')->first('error');
        $this->assertStringContainsString('EXIT CLEARANCE DITOLAK', $pesan);
        $this->assertStringContainsString('1 aset (AST-2026-0004)', $pesan);
    }

    public function test_pesan_menyebut_semua_kode_aset_yang_masih_dipegang(): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0002', 'status' => 'Rusak', 'penanggung_jawab_id' => $this->karyawanId]);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0001', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->karyawanId]);

        $this->nonaktifkan()->assertSessionHasErrors('error');

        $this->assertStringContainsString('2 aset (AST-2026-0001, AST-2026-0002)', session('errors')->first('error'));
    }

    public function test_setelah_aset_dikembalikan_karyawan_dapat_dinonaktifkan(): void
    {
        Aset::factory()->create(['status' => 'Tersedia', 'penanggung_jawab_id' => null]);
        [, $lain] = $this->buatUser(6);
        Aset::factory()->create(['status' => 'Dipakai', 'penanggung_jawab_id' => $lain]);

        $this->nonaktifkan()->assertSessionHasNoErrors();

        $this->assertSame(0, $this->statusAktif());
    }

    public function test_hapus_karyawan_juga_ditahan_dengan_pesan_kode_aset(): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0007', 'status' => 'Maintenance', 'penanggung_jawab_id' => $this->karyawanId]);
        $this->beriMenu(1, 'karyawan.index');
        [$admin] = $this->buatUser(1);

        $this->actingAs($admin)->delete(route('karyawan.destroy', $this->karyawanId))->assertSessionHasErrors('error');

        $this->assertStringContainsString('1 aset (AST-2026-0007)', session('errors')->first('error'));
        $this->assertDatabaseHas('karyawans', ['id' => $this->karyawanId, 'deleted_at' => null]);
    }
}
