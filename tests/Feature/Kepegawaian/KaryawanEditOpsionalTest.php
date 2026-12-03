<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * #61: saat EDIT karyawan, alamat KTP, alamat domisili, jenis kelamin, kontak darurat, dan no. telepon
 * darurat opsional (data lama banyak yang kosong), tetapi formatnya tetap divalidasi bila diisi.
 * Isian inti tetap wajib.
 */
class KaryawanEditOpsionalTest extends KeuanganTestCase
{
    private const OPSIONAL = ['jenis_kelamin', 'alamat_ktp', 'alamat_domisili', 'nama_kontak_darurat', 'no_telp_darurat'];

    private User $hc;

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
        [$user, $this->karyawanId] = $this->buatUser(6);
        // Data lama: isian opsional kosong (seperti 35/35 karyawan di DB lokal)
        DB::table('karyawans')->where('id', $this->karyawanId)->update(array_fill_keys(self::OPSIONAL, null) + ['nik_internal' => 'LDP-26099', 'email_kantor' => 'dudu@ldp.test']);
        $user->update(['username' => 'LDP-26099', 'email' => 'dudu@ldp.test']);
    }

    private function simpanEdit(array $ubah = []): TestResponse
    {
        return $this->actingAs($this->hc)->from(route('karyawan.edit', $this->karyawanId))->put(route('karyawan.update', $this->karyawanId), array_merge([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01',
            'agama' => 'Islam', 'status_pernikahan' => 'Kawin', 'email_kantor' => 'dudu@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1,
            'status_aktif' => true, 'keluargas' => [],
        ] + array_fill_keys(self::OPSIONAL, ''), $ubah));
    }

    private function baris(): object
    {
        return DB::table('karyawans')->where('id', $this->karyawanId)->first();
    }

    public function test_simpan_edit_dengan_isian_opsional_kosong_berhasil(): void
    {
        $this->simpanEdit(['nama_lengkap' => 'Dudu Baru'])->assertSessionHasNoErrors()->assertSessionHas('success');

        $b = $this->baris();
        $this->assertSame('Dudu Baru', $b->nama_lengkap);
        foreach (self::OPSIONAL as $kolom) {
            $this->assertNull($b->{$kolom}, "{$kolom} harus tetap kosong");
        }
    }

    public function test_nonaktifkan_karyawan_dengan_data_lama_kosong_berhasil(): void
    {
        $this->simpanEdit(['status_aktif' => false, 'tgl_non_aktif' => '2026-01-10', 'alasan_non_aktif' => 'Resign'])
            ->assertSessionHasNoErrors();

        $b = $this->baris();
        $this->assertSame([0, '2026-01-10', 'Resign'], [(int) $b->status_aktif, $b->tgl_non_aktif, $b->alasan_non_aktif]);
    }

    public function test_isian_opsional_yang_diisi_tersimpan(): void
    {
        $this->simpanEdit(['jenis_kelamin' => 'Perempuan', 'alamat_ktp' => 'Jl. A', 'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281234567890'])
            ->assertSessionHasNoErrors();

        $this->assertSame(['Perempuan', 'Jl. A', 'Ibu', '6281234567890'], [$this->baris()->jenis_kelamin, $this->baris()->alamat_ktp, $this->baris()->nama_kontak_darurat, $this->baris()->no_telp_darurat]);
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function formatSalah(): array
    {
        return [
            'jenis kelamin di luar pilihan' => ['jenis_kelamin', 'Lainnya'],
            'no telepon darurat terlalu panjang' => ['no_telp_darurat', str_repeat('8', 21)],
            'nama kontak darurat terlalu panjang' => ['nama_kontak_darurat', str_repeat('a', 151)],
        ];
    }

    #[DataProvider('formatSalah')]
    public function test_format_isian_opsional_tetap_divalidasi_bila_diisi(string $kolom, string $nilai): void
    {
        $this->simpanEdit([$kolom => $nilai])->assertSessionHasErrors($kolom);
    }

    /** @return array<string, array{0: string}> */
    public static function isianInti(): array
    {
        return ['nama' => ['nama_lengkap'], 'NIK' => ['nik_internal'], 'departemen' => ['departemen_id'], 'jabatan' => ['jabatan_id'], 'tanggal bergabung' => ['tgl_bergabung'], 'status' => ['status_aktif']];
    }

    #[DataProvider('isianInti')]
    public function test_isian_inti_tetap_wajib(string $kolom): void
    {
        $this->simpanEdit([$kolom => ''])->assertSessionHasErrors($kolom);
    }
}
