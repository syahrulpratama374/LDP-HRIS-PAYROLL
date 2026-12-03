<?php

namespace Tests\Feature\Keuangan;

use App\Models\Karyawan;
use App\Models\Payroll;
use App\Models\User;
use App\Services\Payroll\JenisHariLembur;
use Database\Seeders\MasterTarifTerSeeder;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Tahap B: lembur tarif tetap perusahaan. Jenis hari otomatis (Q9, Q10), dibayar di payroll bulan
 * berikutnya (P3), yang telat disetujui ikut payroll berikutnya (Q11), tidak dibayar dua kali, dan
 * periode mulai (lembur_mulai_periode) sebagai peralihan dari aturan lama.
 */
class LemburTarifTetapTest extends KeuanganTestCase
{
    private User $admin;

    private User $pemohon;

    private int $karyawanId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(MasterTarifTerSeeder::class);
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'nominal_neto_tahunan' => 54_000_000, 'kategori_ter' => 'A', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('departemens')->insert([
            ['id' => 1, 'kode_departemen' => 'FIN', 'nama_departemen' => 'Finance', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'kode_departemen' => 'OPM', 'nama_departemen' => 'OPM', 'is_wajib_logbook' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        [$this->admin] = $this->buatUser(1);
        [$this->pemohon, $this->karyawanId] = $this->buatUser(6);
        DB::table('riwayat_gajis')->insert(['karyawan_id' => $this->karyawanId, 'nominal_gaji_pokok' => 5_000_000, 'effective_date_start' => '2024-01-01', 'created_at' => now(), 'updated_at' => now()]);
        $this->pengaturan(['lembur_metode' => 'tarif_tetap']);
    }

    /** @param  array<string, string>  $isi */
    private function pengaturan(array $isi): void
    {
        foreach ($isi as $kunci => $nilai) {
            DB::table('pengaturans')->updateOrInsert(['kunci' => $kunci], ['nilai' => $nilai, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function lembur(string $tanggal, string $mulai, string $selesai, string $jenis = 'hari_kerja', string $status = 'Disetujui'): int
    {
        return DB::table('pengajuan_lemburs')->insertGetId([
            'karyawan_id' => $this->karyawanId, 'tanggal' => $tanggal, 'jam_mulai' => $mulai, 'jam_selesai' => $selesai,
            'jenis_hari' => $jenis, 'deskripsi_pekerjaan' => 'Maintenance', 'status_approval' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function generate(int $bulan, int $tahun = 2026): Payroll
    {
        $this->actingAs($this->admin)->post(route('admin.payroll.generate'), ['periode_bulan' => $bulan, 'periode_tahun' => $tahun])->assertSessionHasNoErrors();

        return Payroll::with('detailPayrolls')->where('karyawan_id', $this->karyawanId)->where('periode_bulan', $bulan)->where('periode_tahun', $tahun)->firstOrFail();
    }

    private function uangLembur(Payroll $p): ?float
    {
        $baris = $p->detailPayrolls->first(fn ($d) => str_starts_with($d->nama_komponen_snapshot, 'Uang Lembur'));

        return $baris ? (float) $baris->nominal : null;
    }

    public function test_lembur_bulan_lalu_dibayar_di_payroll_bulan_ini_sesuai_jenis_hari(): void
    {
        $hariKerja = $this->lembur('2025-12-15', '17:00', '18:30');             // 18.000
        $libur = $this->lembur('2025-12-20', '08:00', '10:15', 'libur');        // 42.187,5
        $bulanIni = $this->lembur('2026-01-05', '17:00', '19:00');              // dibayar Februari

        $jan = $this->generate(1);

        $this->assertSame(60_188.0, $this->uangLembur($jan));                   // 60.187,5 dibulatkan di total
        $this->assertSame([$jan->id, $jan->id, null], [
            (int) DB::table('pengajuan_lemburs')->where('id', $hariKerja)->value('payroll_id'),
            (int) DB::table('pengajuan_lemburs')->where('id', $libur)->value('payroll_id'),
            DB::table('pengajuan_lemburs')->where('id', $bulanIni)->value('payroll_id'),
        ]);
    }

    public function test_generate_ulang_draft_tidak_menggandakan_lembur(): void
    {
        $this->lembur('2025-12-15', '17:00', '18:30');

        $this->generate(1);
        $jan = $this->generate(1);

        $this->assertSame(18_000.0, $this->uangLembur($jan));
        $this->assertSame(1, $jan->detailPayrolls->filter(fn ($d) => str_starts_with($d->nama_komponen_snapshot, 'Uang Lembur'))->count());
    }

    public function test_lembur_yang_sudah_dibayar_payroll_final_tidak_dibayar_lagi_dan_yang_telat_disetujui_ikut_berikutnya(): void
    {
        $this->lembur('2025-12-15', '17:00', '18:30');
        $telat = $this->lembur('2025-12-22', '17:00', '19:30', 'hari_kerja', 'Pending');

        $jan = $this->generate(1);
        $this->actingAs($this->admin)->post(route('admin.payroll.finalize', $jan->id))->assertSessionHasNoErrors();
        DB::table('pengajuan_lemburs')->where('id', $telat)->update(['status_approval' => 'Disetujui']); // disetujui setelah Januari final

        $feb = $this->generate(2);

        $this->assertSame(30_000.0, $this->uangLembur($feb));                   // hanya yang telat: 2,5/5 × 60.000
        $this->assertSame($feb->id, (int) DB::table('pengajuan_lemburs')->where('id', $telat)->value('payroll_id'));
    }

    public function test_periode_mulai_peralihan_tanpa_dibayar_dua_kali(): void
    {
        $this->pengaturan(['lembur_mulai_periode' => '2026-02', 'tarif_lembur_per_jam' => '25000']);
        $this->lembur('2025-12-15', '17:00', '19:00');                          // lebih tua dari bulan sebelum periode mulai
        $dibayarJanuari = $this->lembur('2026-01-10', '17:00', '19:00');
        $telat = $this->lembur('2026-01-28', '17:00', '19:00', 'hari_kerja', 'Pending');

        $jan = $this->generate(1);                                              // sebelum periode mulai: aturan lama, bulan yang sama
        $this->assertSame(50_000.0, $this->uangLembur($jan));                   // 2 jam × 25.000 (hanya yang sudah disetujui)
        $this->assertSame($jan->id, (int) DB::table('pengajuan_lemburs')->where('id', $dibayarJanuari)->value('payroll_id'));

        $this->actingAs($this->admin)->post(route('admin.payroll.finalize', $jan->id))->assertSessionHasNoErrors();
        DB::table('pengajuan_lemburs')->where('id', $telat)->update(['status_approval' => 'Disetujui']);

        $feb = $this->generate(2);                                              // periode mulai tarif tetap
        $this->assertSame(24_000.0, $this->uangLembur($feb));                   // hanya yang telat: 2/5 × 60.000
        $this->assertSame($jan->id, (int) DB::table('pengajuan_lemburs')->where('id', $dibayarJanuari)->value('payroll_id'));
        $this->assertNull(DB::table('pengajuan_lemburs')->whereDate('tanggal', '2025-12-15')->value('payroll_id'));
    }

    public function test_metode_lama_nominal_tidak_berubah_dan_lembur_ditandai(): void
    {
        $this->pengaturan(['lembur_metode' => 'flat', 'tarif_lembur_per_jam' => '25000']);
        $this->lembur('2026-01-10', '17:00', '19:00');

        $jan = $this->generate(1);

        $this->assertSame(50_000.0, $this->uangLembur($jan));
        $this->assertSame($jan->id, (int) DB::table('pengajuan_lemburs')->value('payroll_id'));
    }

    /** @return array<string, array{0: string, 1: ?int, 2: string, 3: string}> tanggal, departemen, pengaturan hari kerja, harapan */
    public static function jenisHari(): array
    {
        return [
            'reguler Senin' => ['2026-01-12', 1, 'senin_jumat', 'hari_kerja'],
            'reguler Sabtu (Senin–Jumat)' => ['2026-01-10', 1, 'senin_jumat', 'libur'],
            'reguler Sabtu (Senin–Sabtu)' => ['2026-01-10', 1, 'senin_sabtu', 'hari_kerja'],
            'reguler Minggu (Senin–Sabtu)' => ['2026-01-11', 1, 'senin_sabtu', 'libur'],
            'hari libur nasional' => ['2026-01-13', 1, 'senin_jumat', 'libur'],
            'Idul Fitri' => ['2026-03-20', 1, 'senin_jumat', 'idul_fitri'],
            'shift tanpa jadwal roster' => ['2026-01-12', 2, 'senin_jumat', 'libur'],
            'shift terjadwal di hari Minggu' => ['2026-01-11', 2, 'senin_jumat', 'hari_kerja'],
        ];
    }

    #[DataProvider('jenisHari')]
    public function test_jenis_hari_otomatis(string $tanggal, int $departemen, string $hariKerja, string $harapan): void
    {
        $this->pengaturan(['hari_kerja_reguler' => $hariKerja]);
        DB::table('hari_liburs')->insert([
            ['tanggal' => '2026-01-13', 'keterangan' => 'Libur', 'is_cuti_bersama' => false, 'is_idul_fitri' => false, 'created_at' => now(), 'updated_at' => now()],
            ['tanggal' => '2026-03-20', 'keterangan' => 'Idul Fitri', 'is_cuti_bersama' => false, 'is_idul_fitri' => true, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['departemen_id' => $departemen]);
        DB::table('jadwal_shift_karyawans')->insert(['karyawan_id' => $this->karyawanId, 'shift_id' => 1, 'tanggal' => '2026-01-11', 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame($harapan, app(JenisHariLembur::class)->tentukan(Karyawan::with('departemen')->find($this->karyawanId), $tanggal));
    }

    public function test_pengajuan_menyimpan_jenis_hari_dan_penyetuju_bisa_mengoreksi(): void
    {
        $this->beriMenu(6, 'lembur.index');
        $this->actingAs($this->pemohon)->post(route('lembur.store'), [
            'tanggal' => '2026-01-10', 'jam_mulai' => '08:00', 'jam_selesai' => '12:00', 'deskripsi_pekerjaan' => 'Upgrade server',
        ])->assertSessionHasNoErrors();
        $id = DB::table('pengajuan_lemburs')->value('id');
        $this->assertSame('libur', DB::table('pengajuan_lemburs')->where('id', $id)->value('jenis_hari')); // Sabtu

        [$hc] = $this->buatUser(3);
        $this->beriMenu(3, 'admin.lembur.index');
        $this->actingAs($hc)->patch(route('admin.lembur.status', $id), ['status_approval' => 'Disetujui', 'jenis_hari' => 'idul_fitri'])->assertSessionHasNoErrors();

        $this->assertSame(['Disetujui', 'idul_fitri'], array_values((array) DB::table('pengajuan_lemburs')->where('id', $id)->first(['status_approval', 'jenis_hari'])));
    }

    public function test_halaman_approval_mengirim_tarif_untuk_perkiraan_biaya_dan_pending_di_atas(): void
    {
        $this->lembur('2026-01-05', '17:00', '19:00', 'hari_kerja', 'Disetujui');
        $pending = $this->lembur('2026-01-10', '08:00', '11:00', 'libur', 'Pending');
        [$hc] = $this->buatUser(3);
        $this->beriMenu(3, 'admin.lembur.index');

        $this->actingAs($hc)->get(route('admin.lembur.index'))->assertOk()
            ->assertInertia(fn ($page) => $page->component('Lembur/AdminIndex')
                ->where('lemburs.0.id', $pending)
                ->where('tarifLembur.libur.tarif', 150000)
                ->where('tarifLembur.libur.jam', 8)
                ->where('tarifLembur.hari_kerja.jam', 5));

        $this->pengaturan(['lembur_metode' => 'flat']);
        $this->actingAs($hc)->get(route('admin.lembur.index'))->assertInertia(fn ($page) => $page->where('tarifLembur', null));
    }

    public function test_koreksi_jenis_hari_tidak_sah_ditolak(): void
    {
        $id = $this->lembur('2026-01-12', '17:00', '19:00', 'hari_kerja', 'Pending');
        [$hc] = $this->buatUser(3);
        $this->beriMenu(3, 'admin.lembur.index');

        $this->actingAs($hc)->patch(route('admin.lembur.status', $id), ['status_approval' => 'Disetujui', 'jenis_hari' => 'cuti'])->assertSessionHasErrors('jenis_hari');

        $this->assertSame('Pending', DB::table('pengajuan_lemburs')->where('id', $id)->value('status_approval'));
    }

    public function test_hari_libur_bisa_ditandai_idul_fitri(): void
    {
        [$hc] = $this->buatUser(3);
        $this->beriMenu(3, 'hc.cuti.index');

        $this->actingAs($hc)->post(route('hc.cuti.libur.store'), ['tanggal' => '2026-03-20', 'keterangan' => 'Idul Fitri 1447 H', 'is_cuti_bersama' => false, 'is_idul_fitri' => true])
            ->assertSessionHasNoErrors();

        $this->assertTrue((bool) DB::table('hari_liburs')->where('tanggal', '2026-03-20')->value('is_idul_fitri'));
    }
}
