<?php

namespace Tests\Feature\Keuangan;

use App\Models\Payroll;
use App\Models\User;
use Database\Seeders\MasterTarifTerSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tahap D: karyawan keluar tengah bulan dibayar per hari kalender sampai tanggal non-aktif (Q5);
 * iuran BPJS dari upah penuh (Q15, parameter bpjs_dasar_penuh_saat_prorata); isian tanggal & alasan
 * non-aktif wajib saat menonaktifkan. Gerbang exit clearance (kasbon/aset) tetap berlaku.
 */
class ProrataKeluarTest extends KeuanganTestCase
{
    private User $admin;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterTarifTerSeeder::class);
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'nominal_neto_tahunan' => 54_000_000, 'kategori_ter' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        [$this->admin] = $this->buatUser(1);
        [, $this->karyawanId] = $this->buatUser(6);
        DB::table('riwayat_gajis')->insert(['karyawan_id' => $this->karyawanId, 'nominal_gaji_pokok' => 3_100_000, 'effective_date_start' => '2024-01-01', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function karyawan(array $ubah): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update($ubah);
    }

    private function payroll(): ?Payroll
    {
        $this->actingAs($this->admin)->post(route('admin.payroll.generate'), ['periode_bulan' => 1, 'periode_tahun' => 2026])->assertSessionHasNoErrors();

        return Payroll::with('detailPayrolls')->where('karyawan_id', $this->karyawanId)->first();
    }

    private function nominal(Payroll $p, string $awalan): float
    {
        return (float) $p->detailPayrolls->first(fn ($d) => str_starts_with($d->nama_komponen_snapshot, $awalan))->nominal;
    }

    /** @return array<string, array{0: array<string, mixed>, 1: float}> */
    public static function prorata(): array
    {
        return [
            'keluar 10 Januari' => [['status_aktif' => false, 'tgl_non_aktif' => '2026-01-10'], 1_000_000.0],          // 10/31
            'masuk 11 dan keluar 20 Januari' => [['status_aktif' => false, 'tgl_bergabung' => '2026-01-11', 'tgl_non_aktif' => '2026-01-20'], 1_000_000.0],
            'keluar akhir bulan' => [['status_aktif' => false, 'tgl_non_aktif' => '2026-01-31'], 3_100_000.0],
            'masuk 16 Januari (perilaku lama)' => [['tgl_bergabung' => '2026-01-16'], 1_600_000.0],                    // 16/31
        ];
    }

    #[DataProvider('prorata')]
    public function test_gaji_diprorata_per_hari_kalender(array $ubah, float $gajiPokok): void
    {
        $this->karyawan($ubah);

        $this->assertEquals($gajiPokok, $this->payroll()->gaji_pokok_saat_itu);
    }

    public function test_karyawan_nonaktif_sebelum_periode_atau_tanpa_tanggal_tidak_dibayar(): void
    {
        $this->karyawan(['status_aktif' => false, 'tgl_non_aktif' => '2025-12-20']);
        $this->assertNull($this->payroll());

        $this->karyawan(['tgl_non_aktif' => null]);
        $this->assertNull($this->payroll());
    }

    public function test_iuran_bpjs_dari_upah_penuh_saat_keluar_tengah_bulan(): void
    {
        $this->karyawan(['status_aktif' => false, 'tgl_non_aktif' => '2026-01-10']);

        $p = $this->payroll();

        $this->assertStringContainsString('(prorata 32%)', $p->detailPayrolls->first(fn ($d) => str_starts_with($d->nama_komponen_snapshot, 'Gaji Pokok'))->nama_komponen_snapshot);
        $this->assertSame(62_000.0, $this->nominal($p, 'Iuran BPJS JHT'));          // 2% × 3.100.000 penuh, bukan 2% × 1.000.000
        $this->assertSame(31_000.0, $this->nominal($p, 'Iuran BPJS Kesehatan'));
    }

    public function test_iuran_bpjs_ikut_prorata_bila_parameter_dimatikan(): void
    {
        DB::table('pengaturans')->insert(['kunci' => 'bpjs_dasar_penuh_saat_prorata', 'nilai' => '0', 'created_at' => now(), 'updated_at' => now()]);
        $this->karyawan(['tgl_bergabung' => '2026-01-16']);

        $this->assertSame(32_000.0, $this->nominal($this->payroll(), 'Iuran BPJS JHT')); // 2% × 1.600.000
    }

    /** Form edit karyawan (HC). */
    private function simpanEdit(array $ubah): TestResponse
    {
        DB::table('departemens')->insertOrIgnore(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('jabatans')->insertOrIgnore(['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('golongans')->insertOrIgnore(['id' => 1, 'kode_golongan' => 'G1', 'nama_golongan' => 'G1', 'gaji_pokok' => 3_100_000, 'created_at' => now(), 'updated_at' => now()]);
        $this->beriMenu(3, 'karyawan.index');
        [$hc] = $this->buatUser(3);
        $this->karyawan(['nik_internal' => 'LDP-26099', 'email_kantor' => 'dudu@ldp.test']);
        DB::table('users')->where('id', DB::table('karyawans')->where('id', $this->karyawanId)->value('user_id'))->update(['username' => 'LDP-26099', 'email' => 'dudu@ldp.test']);

        return $this->actingAs($hc)->from(route('karyawan.edit', $this->karyawanId))->put(route('karyawan.update', $this->karyawanId), array_merge([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'jenis_kelamin' => 'Laki-laki',
            'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01', 'agama' => 'Islam',
            'status_pernikahan' => 'Kawin', 'alamat_ktp' => 'Jl. A', 'alamat_domisili' => 'Jl. A',
            'email_kantor' => 'dudu@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1,
            'no_ktp' => '3401010101010001', 'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281',
            'status_aktif' => true, 'keluargas' => [],
        ], $ubah));
    }

    public function test_menonaktifkan_wajib_tanggal_dan_alasan(): void
    {
        $this->simpanEdit(['status_aktif' => false])->assertSessionHasErrors([
            'tgl_non_aktif' => 'Tanggal non-aktif wajib diisi saat menonaktifkan karyawan.',
            'alasan_non_aktif' => 'Alasan non-aktif wajib diisi saat menonaktifkan karyawan.',
        ]);
        $this->assertSame(1, (int) DB::table('karyawans')->where('id', $this->karyawanId)->value('status_aktif'));
    }

    public function test_tanggal_non_aktif_tidak_boleh_sebelum_tanggal_bergabung(): void
    {
        $this->simpanEdit(['status_aktif' => false, 'tgl_non_aktif' => '2023-12-31', 'alasan_non_aktif' => 'Resign'])
            ->assertSessionHasErrors(['tgl_non_aktif' => 'Tanggal non-aktif tidak boleh sebelum tanggal bergabung.']);
    }

    public function test_menonaktifkan_menyimpan_tanggal_dan_alasan_lalu_aktif_kembali_mengosongkannya(): void
    {
        $this->simpanEdit(['status_aktif' => false, 'tgl_non_aktif' => '2026-01-10', 'alasan_non_aktif' => 'Resign'])->assertSessionHasNoErrors();
        $this->assertSame(['2026-01-10', 'Resign', 0], array_values((array) DB::table('karyawans')->where('id', $this->karyawanId)->first(['tgl_non_aktif', 'alasan_non_aktif', 'status_aktif'])));

        $this->simpanEdit(['status_aktif' => true, 'tgl_non_aktif' => '2026-01-10', 'alasan_non_aktif' => 'Resign'])->assertSessionHasNoErrors();
        $this->assertSame([null, null, 1], array_values((array) DB::table('karyawans')->where('id', $this->karyawanId)->first(['tgl_non_aktif', 'alasan_non_aktif', 'status_aktif'])));
    }

    public function test_exit_clearance_tetap_menolak_karyawan_dengan_kasbon_berjalan(): void
    {
        $this->buatPinjaman($this->karyawanId, ['status' => 'Berjalan']);

        $this->simpanEdit(['status_aktif' => false, 'tgl_non_aktif' => '2026-01-10', 'alasan_non_aktif' => 'Resign'])
            ->assertSessionHasErrors('error');
        $this->assertSame(1, (int) DB::table('karyawans')->where('id', $this->karyawanId)->value('status_aktif'));
    }
}
