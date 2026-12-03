<?php

namespace Tests\Unit;

use App\Services\Payroll\JenisHariLembur;
use App\Services\Payroll\LemburCalculator;
use PHPUnit\Framework\TestCase;

/**
 * Lembur tarif tetap perusahaan (P3, Q3): hari kerja jam/5 × 60.000, libur jam/8 × 150.000,
 * Idul Fitri jam/8 × 250.000; tanpa pembulatan per kejadian, total dibulatkan.
 */
class LemburTarifTetapTest extends TestCase
{
    private const TARIF = [
        JenisHariLembur::HARI_KERJA => ['tarif' => 60_000.0, 'jam' => 5.0],
        JenisHariLembur::LIBUR => ['tarif' => 150_000.0, 'jam' => 8.0],
        JenisHariLembur::IDUL_FITRI => ['tarif' => 250_000.0, 'jam' => 8.0],
    ];

    private function lembur(string $mulai, string $selesai, ?string $jenis): object
    {
        return (object) ['jam_mulai' => $mulai, 'jam_selesai' => $selesai, 'jenis_hari' => $jenis];
    }

    public function test_tarif_per_jenis_hari(): void
    {
        $calc = new LemburCalculator;

        $this->assertSame(18_000.0, $calc->hitungTarifTetap(collect([$this->lembur('17:00', '18:30', 'hari_kerja')]), self::TARIF)['total']); // 1,5/5 × 60.000
        $this->assertSame(150_000.0, $calc->hitungTarifTetap(collect([$this->lembur('08:00', '16:00', 'libur')]), self::TARIF)['total']);
        $this->assertSame(250_000.0, $calc->hitungTarifTetap(collect([$this->lembur('08:00', '16:00', 'idul_fitri')]), self::TARIF)['total']);
    }

    public function test_tanpa_pembulatan_per_kejadian_total_dibulatkan(): void
    {
        $hasil = (new LemburCalculator)->hitungTarifTetap(collect([
            $this->lembur('17:00', '18:30', 'hari_kerja'), // 18.000
            $this->lembur('08:00', '10:15', 'libur'),      // 2,25/8 × 150.000 = 42.187,5
            $this->lembur('08:00', '10:15', 'libur'),      // 42.187,5
        ]), self::TARIF);

        $this->assertSame(102_375.0, $hasil['total']);           // 18.000 + 84.375 (bila dibulatkan per kejadian: 102.376)
        $this->assertSame(6.0, $hasil['jam']);
        $this->assertSame(84_375.0, $hasil['rincian']['libur']['nominal']);
    }

    public function test_jenis_hari_kosong_dianggap_hari_kerja_dan_lewat_tengah_malam(): void
    {
        $hasil = (new LemburCalculator)->hitungTarifTetap(collect([$this->lembur('22:00', '02:00', null)]), self::TARIF);

        $this->assertSame(48_000.0, $hasil['total']); // 4/5 × 60.000
    }
}
