<?php

namespace Tests\Unit;

use App\Services\Payroll\BpjsCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Iuran BPJS dengan tarif dan batas upah dari file penggajian perusahaan (P4, Q4: JKK 0,54%,
 * JP perusahaan tidak dihitung, batas upah JP 9.559.600, batas upah Kesehatan 12.000.000).
 */
class BpjsCalculatorTest extends TestCase
{
    private const TARIF_FILE_PERUSAHAAN = [
        'bpjs_jht_karyawan' => 2.0, 'bpjs_jp_karyawan' => 1.0, 'bpjs_kes_karyawan' => 1.0,
        'bpjs_jht_perusahaan' => 3.7, 'bpjs_jp_perusahaan' => 0.0, 'bpjs_kes_perusahaan' => 4.0,
        'bpjs_jkk_perusahaan' => 0.54, 'bpjs_jkm_perusahaan' => 0.3,
        'bpjs_batas_upah_jp' => 9_559_600.0, 'bpjs_batas_upah_kes' => 12_000_000.0,
    ];

    public function test_contoh_slip_acuan_gaji_tetap_empat_juta(): void
    {
        $iuran = (new BpjsCalculator)->hitung(4_000_000, self::TARIF_FILE_PERUSAHAAN);

        // Acuan §7: BPJS Naker (JHT + JP) 120.000, BPJS Kes 40.000, total pengurang 160.000
        $this->assertSame(120_000.0, $iuran['jht'] + $iuran['jp']);
        $this->assertSame(40_000.0, $iuran['kes']);
        $this->assertSame(160_000.0, $iuran['total_karyawan']);
    }

    public function test_batas_upah_jp_dan_jp_perusahaan_nol(): void
    {
        $iuran = (new BpjsCalculator)->hitung(10_000_000, self::TARIF_FILE_PERUSAHAAN);

        $this->assertSame(200_000.0, $iuran['jht']);
        $this->assertSame(95_596.0, $iuran['jp']);            // 1% × batas 9.559.600
        $this->assertSame(100_000.0, $iuran['kes']);          // di bawah batas 12.000.000
        $this->assertSame(295_596.0, $iuran['iuran_pensiun']);
        // Perusahaan: JHT 370.000 + JP 0 + Kes 400.000 + JKK 54.000 + JKM 30.000
        $this->assertSame(854_000.0, $iuran['total_perusahaan']);
        $this->assertSame(484_000.0, $iuran['premi_bruto']);  // JKK + JKM + Kes perusahaan
    }
}
