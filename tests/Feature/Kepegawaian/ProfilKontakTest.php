<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Profil ESS: karyawan mengubah no. HP/WhatsApp, alamat domisili, kontak darurat, dan foto sendiri.
 * No. HP divalidasi + dibakukan ke 628…, perubahan dicatat di Audit Trail (nomor disamarkan),
 * dan akun tanpa data karyawan mendapat pesan jelas, bukan "berhasil".
 */
class ProfilKontakTest extends KeuanganTestCase
{
    private const PESAN_HP_SALAH = 'Format nomor HP / WhatsApp tidak valid. Gunakan nomor seluler Indonesia, misalnya 081234567890 atau +6281234567890.';

    private const PESAN_DARURAT_SALAH = 'Format nomor telepon darurat tidak valid. Gunakan 8–15 digit angka, misalnya 081234567890 atau 0274123456.';

    private const PESAN_TANPA_KARYAWAN = 'Akun ini tidak terhubung dengan data karyawan, sehingga data profil tidak dapat disimpan. Silakan hubungi HC.';

    private User $user;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->user, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'email_kantor' => 'dudu@ldp.test',
            'no_telp' => '6281200000001', 'alamat_domisili' => 'Jl. Lama 1',
            'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '081200000002',
        ]);
    }

    /** @return array<string, string> */
    private function isianSah(array $ubah = []): array
    {
        return array_merge([
            'no_telp' => '6281200000001',
            'alamat_domisili' => 'Jl. Lama 1',
            'nama_kontak_darurat' => 'Ibu',
            'no_telp_darurat' => '081200000002',
        ], $ubah);
    }

    private function karyawan(): object
    {
        return DB::table('karyawans')->find($this->karyawanId);
    }

    public function test_no_hp_dibakukan_dan_perubahan_dicatat_di_audit_trail_dengan_nomor_tersamar(): void
    {
        $this->actingAs($this->user)
            ->patch('/profile', $this->isianSah([
                'no_telp' => '+62 812-3456-7890',
                'alamat_domisili' => 'Jl. Baru 2',
            ]))
            ->assertSessionHasNoErrors()
            ->assertRedirect('/profile')
            ->assertSessionHas('success', 'Data profil berhasil diperbarui.');

        $karyawan = $this->karyawan();
        $this->assertSame('6281234567890', $karyawan->no_telp);
        $this->assertSame('Jl. Baru 2', $karyawan->alamat_domisili);

        $audit = DB::table('audit_trails')->sole();
        $this->assertSame($this->user->id, $audit->user_id);
        $this->assertSame('Profil Karyawan', $audit->modul);
        $this->assertSame('Ubah data kontak (ESS): Dudu (LDP-26099)', $audit->aksi);
        // Hanya field yang berubah, nomor telepon disamarkan
        $this->assertSame(['no_telp' => '6281*****0001', 'alamat_domisili' => 'Jl. Lama 1'], json_decode($audit->data_lama, true));
        $this->assertSame(['no_telp' => '6281*****7890', 'alamat_domisili' => 'Jl. Baru 2'], json_decode($audit->data_baru, true));
    }

    public function test_field_yang_dikunci_tidak_ikut_berubah(): void
    {
        $this->actingAs($this->user)
            ->patch('/profile', $this->isianSah([
                'alamat_domisili' => 'Jl. Baru 2',
                'nik_internal' => 'LDP-99999',
                'nama_lengkap' => 'Nama Palsu',
                'email_kantor' => 'palsu@ldp.test',
                'golongan_id' => 99,
                'departemen_id' => 99,
            ]))
            ->assertSessionHasNoErrors();

        $karyawan = $this->karyawan();
        $this->assertSame('LDP-26099', $karyawan->nik_internal);
        $this->assertSame('Dudu', $karyawan->nama_lengkap);
        $this->assertSame('dudu@ldp.test', $karyawan->email_kantor);
        $this->assertEquals(1, $karyawan->golongan_id);
        $this->assertEquals(1, $karyawan->departemen_id);
    }

    #[TestWith(['12345'])]
    #[TestWith(['0274123456'])]
    #[TestWith(['nomor saya'])]
    public function test_no_hp_salah_format_ditolak_dengan_pesan_indonesia(string $nomor): void
    {
        $this->actingAs($this->user)
            ->from('/profile')
            ->patch('/profile', $this->isianSah(['no_telp' => $nomor]))
            ->assertRedirect('/profile')
            ->assertSessionHasErrors(['no_telp' => self::PESAN_HP_SALAH]);

        $this->assertSame('6281200000001', $this->karyawan()->no_telp);
        $this->assertDatabaseCount('audit_trails', 0);
    }

    #[TestWith(['1234'])]
    #[TestWith(['0812abc'])]
    public function test_no_telp_darurat_salah_format_ditolak(string $nomor): void
    {
        $this->actingAs($this->user)
            ->from('/profile')
            ->patch('/profile', $this->isianSah(['no_telp_darurat' => $nomor]))
            ->assertSessionHasErrors(['no_telp_darurat' => self::PESAN_DARURAT_SALAH]);

        $this->assertSame('081200000002', $this->karyawan()->no_telp_darurat);
    }

    public function test_no_telp_darurat_boleh_telepon_rumah(): void
    {
        $this->actingAs($this->user)
            ->patch('/profile', $this->isianSah(['no_telp_darurat' => '(0274) 123-456']))
            ->assertSessionHasNoErrors();

        $this->assertSame('(0274) 123-456', $this->karyawan()->no_telp_darurat);
    }

    public function test_no_hp_boleh_dikosongkan(): void
    {
        $this->actingAs($this->user)
            ->patch('/profile', $this->isianSah(['no_telp' => '']))
            ->assertSessionHasNoErrors();

        $this->assertNull($this->karyawan()->no_telp);
    }

    public function test_simpan_tanpa_perubahan_tidak_mencatat_audit(): void
    {
        $this->actingAs($this->user)
            ->patch('/profile', $this->isianSah(['no_telp' => '0812-0000-0001']))
            ->assertSessionHas('success', 'Tidak ada perubahan pada data kontak.');

        $this->assertDatabaseCount('audit_trails', 0);
    }

    public function test_akun_tanpa_data_karyawan_mendapat_pesan_gagal(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)
            ->patch('/profile', $this->isianSah())
            ->assertRedirect('/profile')
            ->assertSessionHas('error', self::PESAN_TANPA_KARYAWAN)
            ->assertSessionMissing('success');

        $this->assertDatabaseCount('audit_trails', 0);
    }

    public function test_foto_baru_disimpan_foto_lama_dihapus_dan_dicatat(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('profil_karyawan/lama.jpg', 'x');
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['foto_profil' => '/storage/profil_karyawan/lama.jpg']);

        $this->actingAs($this->user)
            ->post('/profile/foto', ['foto_profil' => UploadedFile::fake()->image('wajah.jpg', 200, 200)])
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Foto profil berhasil diperbarui.');

        $fotoBaru = $this->karyawan()->foto_profil;
        $this->assertStringStartsWith('/storage/profil_karyawan/avatar_LDP-26099_', $fotoBaru);
        Storage::disk('public')->assertExists(str_replace('/storage/', '', $fotoBaru));
        Storage::disk('public')->assertMissing('profil_karyawan/lama.jpg');

        $audit = DB::table('audit_trails')->sole();
        $this->assertSame('Ubah foto profil (ESS): Dudu (LDP-26099)', $audit->aksi);
        $this->assertSame(['foto_profil' => '/storage/profil_karyawan/lama.jpg'], json_decode($audit->data_lama, true));
        $this->assertSame(['foto_profil' => $fotoBaru], json_decode($audit->data_baru, true));
    }

    public function test_foto_akun_tanpa_data_karyawan_ditolak(): void
    {
        Storage::fake('public');
        $admin = User::factory()->create(['role_id' => 1]);

        $this->actingAs($admin)
            ->post('/profile/foto', ['foto_profil' => UploadedFile::fake()->image('wajah.jpg')])
            ->assertSessionHas('error', self::PESAN_TANPA_KARYAWAN);

        $this->assertEmpty(Storage::disk('public')->allFiles());
        $this->assertDatabaseCount('audit_trails', 0);
    }
}
