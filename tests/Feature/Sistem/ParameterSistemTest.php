<?php

namespace Tests\Feature\Sistem;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pengaturan Parameter Sistem: validasi per kunci, hanya kunci yang dikenal form dan sudah ada di tabel
 * yang diubah (tidak membuat kunci baru), dan setiap perubahan dicatat di Audit Trail (nilai lama → baru).
 */
class ParameterSistemTest extends KeuanganTestCase
{
    /** Kunci yang ada di DB lokal per 2026-12-02 (maksimal_kasbon_* belum ada). */
    private const AWAL = [
        'koordinat_kantor' => '-7.795580, 110.369490',
        'radius_absensi' => '5000',
        'jam_masuk_operasional' => '08:00',
        'toleransi_keterlambatan' => '15',
        'batas_approval_finance' => '5000000',
        'default_cuti_tahunan' => '12',
    ];

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        foreach (self::AWAL as $kunci => $nilai) {
            DB::table('pengaturans')->insert(['kunci' => $kunci, 'nilai' => $nilai, 'created_at' => now(), 'updated_at' => now()]);
        }
        $this->admin = User::factory()->create(['role_id' => 1]);
    }

    /** Payload seperti yang dikirim form (termasuk kunci kasbon yang belum ada di DB). */
    private function payload(array $ubah = []): array
    {
        return array_merge(self::AWAL, [
            'maksimal_kasbon_finance' => '5000000',
            'maksimal_kasbon_divisi' => '1000000',
        ], $ubah);
    }

    private function simpan(array $payload)
    {
        return $this->actingAs($this->admin)
            ->from(route('admin.pengaturan.index'))
            ->post(route('admin.pengaturan.store'), $payload);
    }

    private function nilai(string $kunci): ?string
    {
        return DB::table('pengaturans')->where('kunci', $kunci)->value('nilai');
    }

    public function test_perubahan_disimpan_dan_dicatat_di_audit_trail_dengan_nilai_lama_dan_baru(): void
    {
        $this->simpan($this->payload(['radius_absensi' => '100', 'toleransi_keterlambatan' => '10']))
            ->assertRedirect(route('admin.pengaturan.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Parameter sistem berhasil diperbarui (2 perubahan).');

        $this->assertSame('100', $this->nilai('radius_absensi'));
        $this->assertSame('10', $this->nilai('toleransi_keterlambatan'));
        $this->assertSame('08:00', $this->nilai('jam_masuk_operasional'));

        $log = DB::table('audit_trails')->sole();
        $this->assertSame($this->admin->id, (int) $log->user_id);
        $this->assertSame('Parameter Sistem', $log->modul);
        $this->assertSame('Ubah Parameter Sistem: radius_absensi: 5000 → 100, toleransi_keterlambatan: 15 → 10', $log->aksi);
        $this->assertSame(['radius_absensi' => '5000', 'toleransi_keterlambatan' => '15'], json_decode($log->data_lama, true));
        $this->assertSame(['radius_absensi' => '100', 'toleransi_keterlambatan' => '10'], json_decode($log->data_baru, true));
    }

    public function test_simpan_tanpa_perubahan_tidak_dicatat(): void
    {
        $this->simpan($this->payload())->assertSessionHas('success', 'Tidak ada parameter yang berubah.');

        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_kunci_yang_belum_ada_di_db_tidak_dibuat_dan_admin_diberi_tahu(): void
    {
        $jumlahAwal = DB::table('pengaturans')->count();

        $this->simpan($this->payload(['radius_absensi' => '100']))
            ->assertSessionHas('success', 'Parameter sistem berhasil diperbarui (1 perubahan).')
            ->assertSessionHas('error', 'Parameter berikut belum terdaftar di sistem sehingga tidak disimpan: limit maksimal kasbon Finance, limit maksimal kasbon Divisi. Hubungi pengembang untuk mendaftarkannya.');

        $this->assertSame($jumlahAwal, DB::table('pengaturans')->count());
        $this->assertNull($this->nilai('maksimal_kasbon_finance'));
        $this->assertSame('100', $this->nilai('radius_absensi'));
    }

    public function test_kunci_di_luar_form_diabaikan(): void
    {
        $jumlahAwal = DB::table('pengaturans')->count();

        $this->simpan($this->payload(['denda_terlambat' => '1', 'kunci_baru_sembarang' => 'x']))->assertSessionHasNoErrors();

        $this->assertSame($jumlahAwal, DB::table('pengaturans')->count());
        $this->assertNull($this->nilai('denda_terlambat'));
        $this->assertNull($this->nilai('kunci_baru_sembarang'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function nilaiTidakValid(): array
    {
        return [
            'koordinat tanpa koma' => ['koordinat_kantor', '-7.795580'],
            'koordinat bukan angka' => ['koordinat_kantor', 'kantor pusat'],
            'koordinat lintang di luar rentang' => ['koordinat_kantor', '95, 110.36'],
            'radius nol' => ['radius_absensi', '0'],
            'radius negatif' => ['radius_absensi', '-50'],
            'radius pecahan' => ['radius_absensi', '50.5'],
            'radius dengan nol di depan' => ['radius_absensi', '0100'],
            'radius bukan angka' => ['radius_absensi', 'lima puluh'],
            'jam masuk tanpa menit' => ['jam_masuk_operasional', '8'],
            'jam masuk tidak ada' => ['jam_masuk_operasional', '25:00'],
            'toleransi negatif' => ['toleransi_keterlambatan', '-1'],
            'toleransi lebih dari sehari' => ['toleransi_keterlambatan', '1441'],
            'nominal negatif' => ['batas_approval_finance', '-1'],
            'nominal bukan angka' => ['maksimal_kasbon_finance', 'lima juta'],
            'cuti lebih dari setahun' => ['default_cuti_tahunan', '366'],
            'koordinat kosong' => ['koordinat_kantor', ''],
        ];
    }

    #[DataProvider('nilaiTidakValid')]
    public function test_nilai_tidak_valid_ditolak_dan_tidak_ada_yang_tersimpan(string $kunci, string $nilai): void
    {
        $this->simpan($this->payload([$kunci => $nilai, 'radius_absensi' => $kunci === 'radius_absensi' ? $nilai : '100']))
            ->assertSessionHasErrors($kunci);

        $this->assertSame(self::AWAL['radius_absensi'], $this->nilai('radius_absensi'));
        $this->assertSame(self::AWAL['koordinat_kantor'], $this->nilai('koordinat_kantor'));
        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_pesan_koordinat_menjelaskan_format(): void
    {
        $this->simpan($this->payload(['koordinat_kantor' => 'kantor pusat']))
            ->assertSessionHasErrors(['koordinat_kantor' => 'Koordinat kantor harus berformat "lintang, bujur" dengan lintang -90 s.d. 90 dan bujur -180 s.d. 180, contoh -7.795580, 110.369490.']);
    }

    public function test_selain_admin_tidak_dapat_mengubah(): void
    {
        $this->beriMenu(4, 'absensi.create');
        [$finance] = $this->buatUser(4);

        $this->actingAs($finance)->post(route('admin.pengaturan.store'), $this->payload(['radius_absensi' => '1']))->assertForbidden();

        $this->assertSame('5000', $this->nilai('radius_absensi'));
    }
}
