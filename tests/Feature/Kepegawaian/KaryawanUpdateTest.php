<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Karyawan;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Testing\TestResponse;
use RuntimeException;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Simpan Tambah/Edit Karyawan: keunikan email/NIK terhadap akun login, pesan error yang aman,
 * dan sinkron data keluarga.
 */
class KaryawanUpdateTest extends KeuanganTestCase
{
    private User $hc;

    private User $dudu;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insert(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('jabatans')->insert(['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('golongans')->insert(['id' => 1, 'kode_golongan' => 'GOL-1A', 'nama_golongan' => 'Junior', 'gaji_pokok' => 4500000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'deskripsi' => 'TK', 'nominal_neto_tahunan' => 54000000, 'created_at' => now(), 'updated_at' => now()]);
        $this->beriMenu(3, 'karyawan.index');

        [$this->hc] = $this->buatUser(3);
        [$this->dudu, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['nik_internal' => 'LDP-26099', 'email_kantor' => 'dudu@ldp.test']);
        $this->dudu->update(['username' => 'LDP-26099', 'email' => 'dudu@ldp.test']);
    }

    /** Payload lengkap dan valid untuk update/store. */
    private function payload(array $ubah = []): array
    {
        return array_merge([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'jenis_kelamin' => 'Laki-laki',
            'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01', 'agama' => 'Islam',
            'status_pernikahan' => 'Kawin', 'alamat_ktp' => 'Jl. A', 'alamat_domisili' => 'Jl. A',
            'email_kantor' => 'dudu@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1,
            'no_ktp' => '3401010101010001', 'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281',
            'status_aktif' => true, 'keluargas' => [],
        ], $ubah);
    }

    private function simpanEdit(array $ubah = []): TestResponse
    {
        return $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payload($ubah));
    }

    private function simpanBaru(array $ubah = []): TestResponse
    {
        return $this->actingAs($this->hc)->post(route('karyawan.store'), $this->payload(array_merge([
            'nik_internal' => 'LDP-26100', 'email_kantor' => 'baru@ldp.test', 'nama_lengkap' => 'Karyawan Baru',
        ], $ubah)));
    }

    /** Pastikan tidak ada pesan error yang membocorkan SQL. */
    private function assertTanpaSqlMentah(): void
    {
        $semua = json_encode(session('errors')?->getBag('default')->all() ?? []);
        $this->assertStringNotContainsString('SQLSTATE', $semua);
        $this->assertStringNotContainsStringIgnoringCase('update "', $semua);
        $this->assertStringNotContainsStringIgnoringCase('insert into', $semua);
    }

    // ===== #14 Email & NIK unik terhadap akun login =====

    public function test_update_email_milik_akun_lain_ditolak_di_field_email(): void
    {
        User::factory()->create(['role_id' => 1, 'email' => 'admin@ldp.test', 'username' => 'admin.uji']);

        $this->simpanEdit(['email_kantor' => 'admin@ldp.test'])
            ->assertSessionHasErrors(['email_kantor' => 'Email ini sudah dipakai karyawan atau akun lain.'])
            ->assertSessionDoesntHaveErrors('error');

        $this->assertTanpaSqlMentah();
        $this->assertSame('dudu@ldp.test', $this->dudu->fresh()->email);
        $this->assertSame('dudu@ldp.test', Karyawan::find($this->karyawanId)->email_kantor);
    }

    public function test_update_email_milik_karyawan_lain_ditolak(): void
    {
        [, $lain] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $lain)->update(['email_kantor' => 'lain@ldp.test']);

        $this->simpanEdit(['email_kantor' => 'lain@ldp.test'])->assertSessionHasErrors('email_kantor');
    }

    public function test_update_dengan_email_sendiri_tetap_lolos_walau_email_akun_berbeda(): void
    {
        $this->dudu->update(['email' => 'akun.dudu@ldp.test']);

        $this->simpanEdit()->assertSessionHasNoErrors()->assertRedirect();

        $this->assertSame('dudu@ldp.test', $this->dudu->fresh()->email);
    }

    public function test_update_nik_sama_dengan_username_akun_lain_ditolak_di_field_nik(): void
    {
        User::factory()->create(['role_id' => 1, 'email' => 'admin@ldp.test', 'username' => 'syahrul.admin']);

        $this->simpanEdit(['nik_internal' => 'syahrul.admin'])
            ->assertSessionHasErrors(['nik_internal' => 'NIK ini sudah dipakai karyawan lain atau sebagai username akun lain.'])
            ->assertSessionDoesntHaveErrors('error');

        $this->assertTanpaSqlMentah();
        $this->assertSame('LDP-26099', $this->dudu->fresh()->username);
    }

    public function test_update_dengan_nik_sendiri_tetap_lolos(): void
    {
        $this->simpanEdit(['nama_lengkap' => 'Dudu Baru'])->assertSessionHasNoErrors();

        $this->assertSame('Dudu Baru', Karyawan::find($this->karyawanId)->nama_lengkap);
    }

    public function test_tambah_nik_sama_dengan_username_akun_lain_ditolak_di_field_nik(): void
    {
        User::factory()->create(['role_id' => 1, 'email' => 'admin@ldp.test', 'username' => 'syahrul.admin']);

        $this->simpanBaru(['nik_internal' => 'syahrul.admin'])
            ->assertSessionHasErrors(['nik_internal' => 'NIK ini sudah dipakai karyawan lain atau sebagai username akun lain.'])
            ->assertSessionDoesntHaveErrors('error');

        $this->assertTanpaSqlMentah();
        $this->assertFalse(Karyawan::where('nik_internal', 'syahrul.admin')->exists());
    }

    public function test_tambah_email_milik_akun_lain_ditolak_di_field_email(): void
    {
        User::factory()->create(['role_id' => 1, 'email' => 'admin@ldp.test', 'username' => 'admin.uji']);

        $this->simpanBaru(['email_kantor' => 'admin@ldp.test'])
            ->assertSessionHasErrors(['email_kantor' => 'Email ini sudah dipakai karyawan atau akun lain.']);
    }

    public function test_gagal_simpan_edit_menampilkan_pesan_umum_dan_melaporkan_exception(): void
    {
        Exceptions::fake();
        Karyawan::updating(fn () => throw new RuntimeException('SQLSTATE[HY000]: kegagalan palsu update "karyawans"'));

        $this->simpanEdit(['nama_lengkap' => 'Tidak Tersimpan'])
            ->assertSessionHasErrors(['error' => 'Gagal menyimpan data, silakan coba lagi atau hubungi admin.']);

        $this->assertTanpaSqlMentah();
        Exceptions::assertReported(RuntimeException::class);
        $this->assertNotSame('Tidak Tersimpan', Karyawan::find($this->karyawanId)->nama_lengkap);
    }

    public function test_gagal_simpan_tambah_menampilkan_pesan_umum_dan_melaporkan_exception(): void
    {
        Exceptions::fake();
        Karyawan::creating(fn () => throw new RuntimeException('SQLSTATE[HY000]: kegagalan palsu insert into "karyawans"'));

        $this->simpanBaru()
            ->assertSessionHasErrors(['error' => 'Gagal menyimpan data, silakan coba lagi atau hubungi admin.']);

        $this->assertTanpaSqlMentah();
        Exceptions::assertReported(RuntimeException::class);
        $this->assertFalse(User::where('username', 'LDP-26100')->exists());
    }

    // ===== #15 Sinkron data keluarga (update di tempat, bukan hapus-buat ulang) =====

    /** Buat baris keluarga langsung di DB; kembalikan id. */
    private function buatKeluarga(int $karyawanId, string $nama, array $o = []): int
    {
        return DB::table('keluarga_karyawans')->insertGetId(array_merge([
            'karyawan_id' => $karyawanId, 'jenis_relasi' => 'Istri', 'nama_anggota' => $nama,
            'nik_keluarga_encrypted' => null, 'tgl_lahir' => null, 'jenis_kelamin' => 'Perempuan',
            'status_tanggungan_bpjs' => true,
            'created_at' => '2025-01-01 08:00:00', 'updated_at' => '2025-01-01 08:00:00',
        ], $o));
    }

    /** Baris keluarga seperti yang dikirim form Edit. */
    private function barisForm(?int $id, string $nama, array $o = []): array
    {
        return array_merge([
            'id' => $id, 'jenis_relasi' => 'Istri', 'nama_anggota' => $nama, 'nik_keluarga' => '',
            'tgl_lahir' => '', 'jenis_kelamin' => 'Perempuan', 'status_tanggungan_bpjs' => true,
        ], $o);
    }

    public function test_baris_keluarga_lama_diupdate_di_tempat_dengan_id_dan_created_at_tetap(): void
    {
        $id = $this->buatKeluarga($this->karyawanId, 'Siti');

        $this->simpanEdit(['keluargas' => [$this->barisForm($id, 'Siti Aminah')]])->assertSessionHasNoErrors();

        $baris = DB::table('keluarga_karyawans')->where('karyawan_id', $this->karyawanId)->get();
        $this->assertCount(1, $baris);
        $this->assertSame($id, (int) $baris[0]->id);
        $this->assertSame('Siti Aminah', $baris[0]->nama_anggota);
        $this->assertSame('2025-01-01 08:00:00', (string) $baris[0]->created_at);
    }

    public function test_baris_baru_ditambah_dan_baris_yang_dihilangkan_dihapus(): void
    {
        $tetap = $this->buatKeluarga($this->karyawanId, 'Siti');
        $hilang = $this->buatKeluarga($this->karyawanId, 'Anak Lama', ['jenis_relasi' => 'Anak']);

        $this->simpanEdit(['keluargas' => [
            $this->barisForm($tetap, 'Siti'),
            $this->barisForm(null, 'Anak Baru', ['jenis_relasi' => 'Anak', 'jenis_kelamin' => 'Laki-laki']),
        ]])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('keluarga_karyawans', ['id' => $tetap, 'nama_anggota' => 'Siti', 'updated_at' => '2025-01-01 08:00:00']);
        $this->assertDatabaseMissing('keluarga_karyawans', ['id' => $hilang]);
        $this->assertDatabaseHas('keluarga_karyawans', ['karyawan_id' => $this->karyawanId, 'nama_anggota' => 'Anak Baru']);
        $this->assertSame(2, DB::table('keluarga_karyawans')->where('karyawan_id', $this->karyawanId)->count());
    }

    public function test_id_keluarga_milik_karyawan_lain_ditolak_dan_tidak_ada_yang_berubah(): void
    {
        $milikSendiri = $this->buatKeluarga($this->karyawanId, 'Siti');
        [, $lain] = $this->buatUser(6);
        $milikLain = $this->buatKeluarga($lain, 'Anak Orang Lain', ['jenis_relasi' => 'Anak']);

        $this->simpanEdit([
            'nama_lengkap' => 'Tidak Tersimpan',
            'keluargas' => [$this->barisForm($milikSendiri, 'Siti'), $this->barisForm($milikLain, 'Disusupkan')],
        ])->assertSessionHasErrors('keluargas.1.id');

        $this->assertDatabaseHas('keluarga_karyawans', ['id' => $milikLain, 'karyawan_id' => $lain, 'nama_anggota' => 'Anak Orang Lain']);
        $this->assertDatabaseMissing('keluarga_karyawans', ['nama_anggota' => 'Disusupkan']);
        $this->assertSame(1, DB::table('keluarga_karyawans')->where('karyawan_id', $this->karyawanId)->count());
        $this->assertNotSame('Tidak Tersimpan', Karyawan::find($this->karyawanId)->nama_lengkap);
    }

    public function test_nik_keluarga_tetap_terenkripsi_dan_tidak_dienkripsi_ulang_bila_tidak_berubah(): void
    {
        $cipher = Crypt::encryptString('3401010101010002');
        $id = $this->buatKeluarga($this->karyawanId, 'Siti', ['nik_keluarga_encrypted' => $cipher]);

        $this->simpanEdit(['keluargas' => [$this->barisForm($id, 'Siti', ['nik_keluarga' => '3401010101010002'])]])
            ->assertSessionHasNoErrors();
        $this->assertSame($cipher, DB::table('keluarga_karyawans')->where('id', $id)->value('nik_keluarga_encrypted'));

        $this->simpanEdit(['keluargas' => [$this->barisForm($id, 'Siti', ['nik_keluarga' => '3401010101010003'])]])
            ->assertSessionHasNoErrors();
        $baru = DB::table('keluarga_karyawans')->where('id', $id)->value('nik_keluarga_encrypted');
        $this->assertStringNotContainsString('3401010101010003', $baru);
        $this->assertSame('3401010101010003', Crypt::decryptString($baru));
    }

    public function test_keluarga_kosong_menghapus_semua_baris_karyawan_itu_saja(): void
    {
        $this->buatKeluarga($this->karyawanId, 'Siti');
        [, $lain] = $this->buatUser(6);
        $milikLain = $this->buatKeluarga($lain, 'Anak Orang Lain');

        $this->simpanEdit(['keluargas' => []])->assertSessionHasNoErrors();

        $this->assertSame(0, DB::table('keluarga_karyawans')->where('karyawan_id', $this->karyawanId)->count());
        $this->assertDatabaseHas('keluarga_karyawans', ['id' => $milikLain]);
    }
}
