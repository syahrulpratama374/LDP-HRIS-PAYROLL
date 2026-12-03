<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Setiap perubahan gaji pokok (karyawan.updateGaji) tercatat di Audit Trail: siapa, karyawan mana,
 * nilai lama → baru. Nominal hanya ada di data_lama/data_baru (halaman Audit Trail khusus Admin),
 * tidak di teks aksi.
 */
class AuditGajiKaryawanTest extends KeuanganTestCase
{
    private User $finance;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        // Seperti di DB: Data Karyawan untuk role 1–4, Audit Trail hanya Admin
        $this->beriMenu(4, 'karyawan.index');
        $this->beriMenu(1, 'admin.audit.index');
        [$this->finance] = $this->buatUser(4);
        [, $this->karyawanId] = $this->buatUser(6);
    }

    private function ubahGaji(int $karyawanId, string $nominal, string $berlaku)
    {
        return $this->actingAs($this->finance)
            ->from(route('karyawan.show', $karyawanId))
            ->post(route('karyawan.updateGaji', $karyawanId), [
                'nominal_gaji_pokok' => $nominal, 'effective_date_start' => $berlaku,
            ]);
    }

    public function test_gaji_pertama_dicatat_tanpa_nilai_lama(): void
    {
        $this->ubahGaji($this->karyawanId, '5000000', '2026-01-01')->assertSessionHas('success');

        $log = DB::table('audit_trails')->sole();
        $this->assertSame($this->finance->id, (int) $log->user_id);
        $this->assertSame('Gaji Karyawan', $log->modul);
        $this->assertSame('Ubah Gaji Pokok: Karyawan 2 (NIK2)', $log->aksi);
        $this->assertNull($log->data_lama);
        $this->assertSame(
            ['nominal_gaji_pokok' => '5000000.00', 'effective_date_start' => '2026-01-01'],
            array_intersect_key(json_decode($log->data_baru, true), array_flip(['nominal_gaji_pokok', 'effective_date_start']))
        );
    }

    public function test_perubahan_gaji_mencatat_nilai_lama_dan_baru(): void
    {
        $this->ubahGaji($this->karyawanId, '5000000', '2026-01-01');
        $this->ubahGaji($this->karyawanId, '5500000', '2026-07-01')->assertSessionHas('success');

        $log = DB::table('audit_trails')->orderByDesc('id')->first();
        $this->assertSame(
            ['nominal_gaji_pokok' => '5000000.00', 'effective_date_start' => '2026-01-01', 'effective_date_end' => '2026-06-30'],
            json_decode($log->data_lama, true)
        );
        $this->assertSame('5500000.00', json_decode($log->data_baru, true)['nominal_gaji_pokok']);
        $this->assertSame(2, DB::table('audit_trails')->count());
    }

    public function test_teks_aksi_tidak_memuat_nominal(): void
    {
        $this->ubahGaji($this->karyawanId, '7350000', '2026-01-01');

        $this->assertStringNotContainsString('7350000', DB::table('audit_trails')->value('aksi'));
        $this->assertStringNotContainsString('7.350.000', DB::table('audit_trails')->value('aksi'));
    }

    public function test_validasi_gagal_tidak_mencatat_apa_pun(): void
    {
        $this->ubahGaji($this->karyawanId, '-1', '2026-01-01')->assertSessionHasErrors('nominal_gaji_pokok');

        $this->assertSame(0, DB::table('audit_trails')->count());
        $this->assertSame(0, DB::table('riwayat_gajis')->count());
    }

    public function test_karyawan_tidak_ada_ditolak_tanpa_mencatat(): void
    {
        $this->ubahGaji(999999, '5000000', '2026-01-01')->assertNotFound();

        $this->assertSame(0, DB::table('audit_trails')->count());
        $this->assertSame(0, DB::table('riwayat_gajis')->count());
    }

    public function test_pengubah_gaji_selain_admin_tidak_dapat_membuka_audit_trail(): void
    {
        $this->ubahGaji($this->karyawanId, '5000000', '2026-01-01');

        $this->actingAs($this->finance)->get(route('admin.audit.index'))->assertForbidden();
    }
}
