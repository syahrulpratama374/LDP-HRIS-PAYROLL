<?php

namespace Tests\Feature\Keuangan;

use App\Models\Payroll;
use App\Services\Payroll\SusunanSlipGaji;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Slip gaji PDF mengikuti format perusahaan (acuan payroll §7; Q7, Q12, Q13): halaman 1 Unsur Gaji,
 * Pengurang, Netto, tempat-tanggal, tanda tangan HC Manager; halaman 2 rincian PPh 21. Angka tidak berubah.
 */
class SlipGajiFormatTest extends KeuanganTestCase
{
    private int $payrollId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insert(['id' => 1, 'kode_departemen' => 'OPM', 'nama_departemen' => 'Operation & Maintenance', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        [, $karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $karyawanId)->update(['nama_lengkap' => 'Staf Contoh', 'nik_internal' => 'LDP-00042', 'tgl_bergabung' => '2024-01-01']);

        $kode = [];
        foreach (['GP' => 'Pemasukan', 'TJ' => 'Pemasukan', 'BPJS-JHT' => 'Potongan', 'BPJS-JP' => 'Potongan', 'BPJS-KS' => 'Potongan', 'PPH21' => 'Potongan', 'POT-ABSEN' => 'Potongan'] as $k => $jenis) {
            $kode[$k] = DB::table('master_komponen_payrolls')->insertGetId(['kode_komponen' => $k, 'nama_komponen' => $k, 'jenis' => $jenis, 'is_taxable' => false, 'created_at' => now(), 'updated_at' => now()]);
        }

        $this->payrollId = $this->buatPayroll($karyawanId, 'Disetujui', 10, 2026);
        DB::table('payrolls')->where('id', $this->payrollId)->update([
            'total_pemasukan' => 4_650_000, 'total_potongan' => 239_500, 'total_gaji_bersih' => 4_410_500,
            'pph21' => 0, 'bpjs_perusahaan' => 400_000,
            'rincian_pajak' => json_encode(['metode' => 'TER', 'kategori' => 'A', 'tarif' => 0, 'bruto_bulanan' => 4_650_000]),
        ]);
        foreach ([
            ['GP', 'Gaji Pokok', 'Pemasukan', 4_000_000],
            ['TJ', 'Tunjangan Jabatan', 'Pemasukan', 650_000],
            ['BPJS-JHT', 'Iuran BPJS JHT (2%)', 'Potongan', 93_000],
            ['BPJS-JP', 'Iuran BPJS JP (1%)', 'Potongan', 46_500],
            ['BPJS-KS', 'Iuran BPJS Kesehatan (1%)', 'Potongan', 46_500],
            ['POT-ABSEN', 'Potongan Absensi (1 Alpha, 0 Telat)', 'Potongan', 53_500],
        ] as [$k, $nama, $jenis, $nominal]) {
            DB::table('detail_payrolls')->insert(['payroll_id' => $this->payrollId, 'komponen_id' => $kode[$k], 'nama_komponen_snapshot' => $nama, 'jenis' => $jenis, 'nominal' => $nominal, 'created_at' => now(), 'updated_at' => now()]);
        }

        DB::table('pengaturan_surat_layouts')->insert(['id' => 1, 'tahun_periode' => 2026, 'kota_surat' => 'Bantul', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('pengaturans')->insert(['kunci' => 'nama_hc_manager', 'nilai' => 'Nama HC Manager', 'created_at' => now(), 'updated_at' => now()]);
    }

    private function susun(): array
    {
        return app(SusunanSlipGaji::class)->susun(Payroll::findOrFail($this->payrollId));
    }

    public function test_unsur_gaji_memuat_komponen_payroll_dan_baris_tetap_bertanda_kosong(): void
    {
        $this->assertSame([
            ['label' => 'Gaji Pokok', 'nominal' => 4_000_000.0],
            ['label' => 'Tunjangan Jabatan', 'nominal' => 650_000.0],
            ['label' => 'Lembur', 'nominal' => null],
            ['label' => 'Insentif', 'nominal' => null],
            ['label' => 'Koreksi', 'nominal' => null],
        ], $this->susun()['unsur_gaji']);
    }

    public function test_pengurang_menggabungkan_bpjs_naker_dan_menampilkan_potongan_lain(): void
    {
        $this->assertSame([
            ['label' => 'BPJS Naker', 'nominal' => 139_500.0],   // JHT 93.000 + JP 46.500
            ['label' => 'BPJS Kes', 'nominal' => 46_500.0],
            ['label' => 'Pinjaman', 'nominal' => null],
            ['label' => 'PPh 21', 'nominal' => null],
            ['label' => 'Potongan Absensi (1 Alpha, 0 Telat)', 'nominal' => 53_500.0],
        ], $this->susun()['pengurang']);
    }

    public function test_identitas_total_dan_kaki_slip(): void
    {
        $slip = $this->susun();

        $this->assertSame('Oktober 2026', $slip['periode']);
        $this->assertSame('Operation & Maintenance / LDP-00042', $slip['dept_idk']);
        $this->assertSame('1 Januari 2024', $slip['tmt']);
        $this->assertSame([4_650_000.0, 239_500.0, 4_410_500.0], [$slip['total_bruto'], $slip['total_pengurang'], $slip['netto']]);
        $this->assertSame('Bantul, 31 Oktober 2026', $slip['tempat_tanggal']); // akhir periode, bukan tanggal cetak
        $this->assertSame('Nama HC Manager', $slip['nama_hc_manager']);
    }

    public function test_tanggal_slip_tetap_sama_saat_dicetak_ulang(): void
    {
        Carbon::setTestNow(Carbon::parse('2027-03-15 09:00:00', 'Asia/Jakarta'));
        $this->assertSame('Bantul, 31 Oktober 2026', $this->susun()['tempat_tanggal']);

        DB::table('payrolls')->where('id', $this->payrollId)->update(['periode_bulan' => 2, 'periode_tahun' => 2028]);
        $this->assertSame('Bantul, 29 Februari 2028', $this->susun()['tempat_tanggal']);
        Carbon::setTestNow();
    }

    public function test_tampilan_halaman_satu_dan_dua(): void
    {
        $html = view('pdf.slip_gaji', ['slip' => $this->susun()])->render();

        foreach (['SLIP GAJI KARYAWAN', 'PT. LINTAS DATA PRIMA', 'Periode Bulan Oktober 2026', 'Dept / IDK', 'TMT',
            'Unsur Gaji', 'Total Bruto', 'Pengurang', 'Total Pengurang', 'Penerimaan / Netto', '4.410.500',
            'HC Manager', 'Nama HC Manager', 'Bantul, 31 Oktober 2026', 'RINCIAN PPh 21'] as $teks) {
            $this->assertStringContainsString($teks, $html);
        }
        $this->assertMatchesRegularExpression('#<td>Lembur</td><td class="text-right">-</td>#', $html);
        $this->assertStringNotContainsString('PT LDP HRIS', $html);
    }

    public function test_tanpa_rincian_pajak_tidak_ada_halaman_dua_dan_tanpa_nama_hc_manager(): void
    {
        DB::table('payrolls')->where('id', $this->payrollId)->update(['rincian_pajak' => null]);
        DB::table('pengaturans')->where('kunci', 'nama_hc_manager')->update(['nilai' => '']);

        $slip = $this->susun();
        $html = view('pdf.slip_gaji', ['slip' => $slip])->render();

        $this->assertSame('', $slip['nama_hc_manager']);
        $this->assertStringNotContainsString('RINCIAN PPh 21', $html);
    }

    public function test_unduhan_slip_tetap_pdf(): void
    {
        $this->beriMenu(4, 'slip.index'); // slip.download terbuka lewat prefix menu Slip Gaji Saya
        [$finance] = $this->buatUser(4);

        $this->actingAs($finance)->get(route('slip.download', $this->payrollId))
            ->assertOk()
            ->assertHeader('content-type', 'application/pdf');
    }
}
