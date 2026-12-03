<?php

namespace Tests\Feature\Keuangan;

use App\Models\MasterPotonganAbsensi;
use App\Models\Payroll;
use App\Models\User;
use Carbon\Carbon;
use Database\Seeders\MasterPotonganAbsensiSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Master Potongan Absensi: halaman HC/Admin (menu RBAC), validasi kombinasi, Audit Trail, tanpa hapus,
 * dan payroll yang memakai master (semua nonaktif = tidak ada potongan; logika lama tetap bisa dipilih).
 */
class MasterPotonganAbsensiTest extends KeuanganTestCase
{
    private User $hc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterPotonganAbsensiSeeder::class);
        $this->beriMenu(3, 'admin.potongan-absensi.index');
        $this->beriMenu(4, 'admin.payroll.index');
        [$this->hc] = $this->buatUser(3);
    }

    private function aturan(string $status): MasterPotonganAbsensi
    {
        return MasterPotonganAbsensi::where('status_kehadiran', $status)->firstOrFail();
    }

    /** @param  array<string, mixed>  $ubah */
    private function simpan(string $status, array $ubah = [], ?User $oleh = null)
    {
        $a = $this->aturan($status);
        $isi = array_merge($a->only(['is_aktif', 'metode', 'satuan', 'nilai', 'dasar_persentase', 'hitung_terlambat_dari', 'batas_maks_bulanan', 'keterangan']), $ubah);

        return $this->actingAs($oleh ?? $this->hc)
            ->from(route('admin.potongan-absensi.index'))
            ->put(route('admin.potongan-absensi.update', $a->id), $isi);
    }

    public function test_seeder_membuat_alpha_dan_terlambat_nonaktif(): void
    {
        $this->assertSame(['Alpha' => false, 'Terlambat' => false], MasterPotonganAbsensi::pluck('is_aktif', 'status_kehadiran')->map(fn ($v) => (bool) $v)->all());
        $this->assertSame(['metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100.0, 'dasar_persentase' => 'gaji_tetap'], $this->aturan('Alpha')->only(['metode', 'satuan', 'nilai', 'dasar_persentase']));
        $this->assertSame(['metode' => 'nominal', 'nilai' => 50000.0, 'hitung_terlambat_dari' => 'batas_toleransi'], $this->aturan('Terlambat')->only(['metode', 'nilai', 'hitung_terlambat_dari']));
    }

    public function test_hc_membuka_halaman_dan_role_lain_ditolak(): void
    {
        $this->actingAs($this->hc)->get(route('admin.potongan-absensi.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('MasterData/PotonganAbsensi/Index')->has('aturan', 2)->where('statusBelumAda', []));

        foreach ([4, 6] as $role) {
            [$user] = $this->buatUser($role);
            $this->actingAs($user)->get(route('admin.potongan-absensi.index'))->assertForbidden();
            $this->simpan('Alpha', ['is_aktif' => true], $user)->assertForbidden();
        }
        $this->assertFalse($this->aturan('Alpha')->is_aktif);
    }

    public function test_props_halaman_memuat_status_tersimpan_untuk_lencana(): void
    {
        $this->aturan('Terlambat')->update(['is_aktif' => true]);

        $this->actingAs($this->hc)->get(route('admin.potongan-absensi.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('aturan.0.status_kehadiran', 'Alpha')->where('aturan.0.is_aktif', false)
                ->where('aturan.1.status_kehadiran', 'Terlambat')->where('aturan.1.is_aktif', true));
    }

    public function test_tidak_ada_hapus(): void
    {
        $this->assertFalse(Route::has('admin.potongan-absensi.destroy'));
        $this->actingAs($this->hc)->delete('/admin/potongan-absensi/'.$this->aturan('Alpha')->id)->assertStatus(405);
        $this->assertSame(2, MasterPotonganAbsensi::count());
    }

    public function test_mengaktifkan_dan_mengubah_dicatat_di_audit_trail(): void
    {
        $this->simpan('Terlambat', ['is_aktif' => true, 'satuan' => 'per_menit', 'nilai' => 1000, 'batas_maks_bulanan' => 200000])
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $a = $this->aturan('Terlambat');
        $this->assertTrue($a->is_aktif);
        $this->assertSame(['per_menit', 1000.0, 200000.0], [$a->satuan, $a->nilai, $a->batas_maks_bulanan]);

        $log = DB::table('audit_trails')->sole();
        $this->assertSame('Master Potongan Absensi', $log->modul);
        $this->assertStringStartsWith('Ubah Potongan Absensi: Terlambat (', $log->aksi);
        $this->assertSame(['is_aktif' => 'nonaktif', 'satuan' => 'per_hari', 'nilai' => 50000, 'batas_maks_bulanan' => null], json_decode($log->data_lama, true));
        $this->assertSame(['is_aktif' => 'aktif', 'satuan' => 'per_menit', 'nilai' => 1000, 'batas_maks_bulanan' => 200000], json_decode($log->data_baru, true));
    }

    public function test_simpan_tanpa_perubahan_tidak_dicatat(): void
    {
        $this->simpan('Alpha')->assertSessionHas('success', 'Tidak ada perubahan.');

        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    /** @return array<string, array{0: string, 1: array<string, mixed>, 2: string}> */
    public static function kombinasiTidakMasukAkal(): array
    {
        return [
            'Alpha per menit' => ['Alpha', ['satuan' => 'per_menit'], 'satuan'],
            'Alpha per jam' => ['Alpha', ['satuan' => 'per_jam'], 'satuan'],
            'Alpha dengan titik hitung terlambat' => ['Alpha', ['hitung_terlambat_dari' => 'jam_masuk'], 'hitung_terlambat_dari'],
            'persentase tanpa dasar' => ['Alpha', ['dasar_persentase' => null], 'dasar_persentase'],
            'persentase lebih dari 100' => ['Alpha', ['nilai' => 101], 'nilai'],
            'nominal dengan dasar persentase' => ['Terlambat', ['dasar_persentase' => 'gaji_tetap'], 'dasar_persentase'],
            'nominal pecahan' => ['Terlambat', ['nilai' => 1500.5], 'nilai'],
            'Terlambat tanpa titik hitung' => ['Terlambat', ['hitung_terlambat_dari' => null], 'hitung_terlambat_dari'],
            'satuan tidak dikenal' => ['Terlambat', ['satuan' => 'per_detik'], 'satuan'],
            'metode tidak dikenal' => ['Terlambat', ['metode' => 'denda'], 'metode'],
            'batas maksimal negatif' => ['Terlambat', ['batas_maks_bulanan' => -1], 'batas_maks_bulanan'],
        ];
    }

    #[DataProvider('kombinasiTidakMasukAkal')]
    public function test_kombinasi_tidak_masuk_akal_ditolak(string $status, array $ubah, string $kolom): void
    {
        $sebelum = $this->aturan($status)->toArray();

        $this->simpan($status, $ubah)->assertSessionHasErrors($kolom);

        $this->assertSame($sebelum, $this->aturan($status)->toArray());
        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_pesan_alpha_hanya_per_hari(): void
    {
        $this->simpan('Alpha', ['satuan' => 'per_menit'])->assertSessionHasErrors(['satuan' => 'Status Alpha hanya bisa dihitung per hari.']);
    }

    public function test_status_yang_sudah_ada_tidak_bisa_ditambah_lagi(): void
    {
        $this->actingAs($this->hc)->post(route('admin.potongan-absensi.store'), [
            'status_kehadiran' => 'Alpha', 'is_aktif' => false, 'metode' => 'nominal', 'satuan' => 'per_hari', 'nilai' => 1,
        ])->assertSessionHasErrors('status_kehadiran');

        $this->assertSame(2, MasterPotonganAbsensi::count());
    }

    /** Karyawan dengan 2 Alpha dan 1 Terlambat (30 menit) di Januari 2026, gaji pokok 6.200.000 (31 hari → 200.000/hari). */
    private function generatePayroll(): Payroll
    {
        [$finance] = $this->buatUser(4);
        [, $kid] = $this->buatUser(6);
        DB::table('riwayat_gajis')->insert(['karyawan_id' => $kid, 'nominal_gaji_pokok' => 6_200_000, 'effective_date_start' => '2024-01-01', 'created_at' => now(), 'updated_at' => now()]);
        foreach ([['2026-01-12', 'Alpha', null], ['2026-01-13', 'Alpha', null], ['2026-01-14', 'Terlambat', 30]] as [$tgl, $status, $menit]) {
            DB::table('absensis')->insert(['karyawan_id' => $kid, 'tanggal' => $tgl, 'status' => $status, 'menit_terlambat' => $menit, 'toleransi_menit' => $menit ? 15 : null, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->actingAs($finance)->post(route('admin.payroll.generate'), ['periode_bulan' => 1, 'periode_tahun' => 2026])->assertSessionHasNoErrors();

        return Payroll::with('detailPayrolls')->where('karyawan_id', $kid)->firstOrFail();
    }

    private function barisPotongan(Payroll $p): array
    {
        return $p->detailPayrolls->filter(fn ($d) => str_starts_with($d->nama_komponen_snapshot, 'Potongan'))
            ->mapWithKeys(fn ($d) => [$d->nama_komponen_snapshot => (float) $d->nominal])->all();
    }

    public function test_payroll_semua_aturan_nonaktif_tidak_ada_potongan_absensi(): void
    {
        $this->assertSame([], $this->barisPotongan($this->generatePayroll()));
    }

    public function test_payroll_memakai_aturan_master_yang_aktif(): void
    {
        $this->aturan('Alpha')->update(['is_aktif' => true]); // 100% gaji harian
        $this->aturan('Terlambat')->update(['is_aktif' => true, 'satuan' => 'per_menit', 'nilai' => 1000, 'hitung_terlambat_dari' => 'jam_masuk']);

        $this->assertSame([
            'Potongan Alpha (2 hari × 100% gaji harian)' => 400_000.0,           // 2 × 6.200.000 / 31
            'Potongan Terlambat (45 menit × Rp 1.000)' => 45_000.0,             // 30 + toleransi 15
        ], $this->barisPotongan($this->generatePayroll()));
    }

    public function test_payroll_sumber_lama_memakai_rumus_sebelumnya(): void
    {
        DB::table('pengaturans')->insert(['kunci' => 'potongan_absensi_sumber', 'nilai' => 'lama', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(
            ['Potongan Absensi (2 Alpha, 1 Telat)' => (float) round(2 * 6_200_000 / 22 + 50_000)],
            $this->barisPotongan($this->generatePayroll())
        );
    }

    public function test_clock_in_terlambat_menyimpan_menit_dan_toleransi(): void
    {
        Storage::fake('local');
        $this->beriMenu(6, 'absensi.create');
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => '-7.8014,110.3644', 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => '50', 'created_at' => now(), 'updated_at' => now()],
        ]);
        [$user, $kid] = $this->buatUser(6);
        Carbon::setTestNow(Carbon::parse('2026-01-12 08:20:00', 'Asia/Jakarta')); // jam masuk 08:00, toleransi 15

        $this->actingAs($user)->post(route('absensi.store'), [
            'image' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==', 'koordinat' => '-7.8014,110.3644', 'tipe' => 'masuk',
        ])->assertSessionHasNoErrors();
        Carbon::setTestNow();

        $baris = DB::table('absensis')->where('karyawan_id', $kid)->first();
        $this->assertSame(['Terlambat', 5, 15], [$baris->status, (int) $baris->menit_terlambat, (int) $baris->toleransi_menit]);
        $this->assertStringContainsString('Terlambat 5 menit', $baris->catatan); // catatan tidak berubah
    }
}
