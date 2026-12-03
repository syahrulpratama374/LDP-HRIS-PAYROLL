<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * #62: simpan form edit karyawan tidak menimpa username login. Username hanya ikut NIK bila NIK berubah
 * DAN username lama = NIK lama (username otomatis); pergantian dicatat di Audit Trail.
 */
class KaryawanUsernameTest extends KeuanganTestCase
{
    private User $hc;

    private User $pemilik;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insert(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('jabatans')->insert(['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('golongans')->insert(['id' => 1, 'kode_golongan' => 'G1', 'nama_golongan' => 'G1', 'gaji_pokok' => 4_500_000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'nominal_neto_tahunan' => 54_000_000, 'created_at' => now(), 'updated_at' => now()]);
        $this->beriMenu(3, 'karyawan.index');
        [$this->hc] = $this->buatUser(3);
        [$this->pemilik, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['nik_internal' => 'LDP-26011', 'email_kantor' => 'staff@ldp.test', 'nama_lengkap' => 'Staff HC 1']);
    }

    private function aturUsername(string $username): void
    {
        $this->pemilik->update(['username' => $username, 'email' => 'staff@ldp.test']);
    }

    private function simpanEdit(string $nik): TestResponse
    {
        return $this->actingAs($this->hc)->from(route('karyawan.edit', $this->karyawanId))->put(route('karyawan.update', $this->karyawanId), [
            'nik_internal' => $nik, 'nama_lengkap' => 'Staff HC 1', 'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01',
            'agama' => 'Islam', 'status_pernikahan' => 'Kawin', 'email_kantor' => 'staff@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1, 'no_ktp' => '3401010101010001',
            'status_aktif' => true, 'keluargas' => [],
        ]);
    }

    private function username(): string
    {
        return (string) DB::table('users')->where('id', $this->pemilik->id)->value('username');
    }

    private function auditUsername(): int
    {
        return DB::table('audit_trails')->where('modul', 'Akun Pengguna')->count();
    }

    public function test_edit_tanpa_ubah_nik_username_manual_tetap(): void
    {
        $this->aturUsername('staff.hc1');

        $this->simpanEdit('LDP-26011')->assertSessionHasNoErrors();

        $this->assertSame('staff.hc1', $this->username());
        $this->assertSame(0, $this->auditUsername());
    }

    public function test_ubah_nik_pada_username_manual_username_tetap(): void
    {
        $this->aturUsername('staff.hc1');

        $this->simpanEdit('LDP-26111')->assertSessionHasNoErrors();

        $this->assertSame('staff.hc1', $this->username());
        $this->assertSame('LDP-26111', DB::table('karyawans')->where('id', $this->karyawanId)->value('nik_internal'));
        $this->assertSame(0, $this->auditUsername());
    }

    public function test_edit_tanpa_ubah_nik_username_otomatis_tetap(): void
    {
        $this->aturUsername('LDP-26011');

        $this->simpanEdit('LDP-26011')->assertSessionHasNoErrors();

        $this->assertSame('LDP-26011', $this->username());
        $this->assertSame(0, $this->auditUsername());
    }

    public function test_ubah_nik_pada_username_sama_dengan_nik_lama_ikut_berganti_dan_tercatat(): void
    {
        $this->aturUsername('LDP-26011');

        $this->simpanEdit('LDP-26111')->assertSessionHasNoErrors();

        $this->assertSame('LDP-26111', $this->username());
        $log = DB::table('audit_trails')->where('modul', 'Akun Pengguna')->sole();
        $this->assertSame($this->hc->id, (int) $log->user_id);
        $this->assertSame('Ubah Username: Staff HC 1 (LDP-26011 → LDP-26111)', $log->aksi);
        $this->assertSame(['username' => 'LDP-26011'], json_decode($log->data_lama, true));
        $this->assertSame(['username' => 'LDP-26111'], json_decode($log->data_baru, true));
    }
}
