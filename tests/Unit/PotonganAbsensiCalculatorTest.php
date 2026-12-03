<?php

namespace Tests\Unit;

use App\Models\MasterPotonganAbsensi;
use App\Services\Payroll\PotonganAbsensiCalculator;
use Illuminate\Support\Collection;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Rumus Master Potongan Absensi. Dasar contoh: gaji tetap 4.650.000, bulan 31 hari, 8 jam kerja
 * → gaji harian 150.000, per jam 18.750, per menit 312,5.
 */
class PotonganAbsensiCalculatorTest extends TestCase
{
    private const DASAR = ['gaji_tetap' => 4_650_000.0, 'ttt' => 0.0];

    private function aturan(array $isi): MasterPotonganAbsensi
    {
        return new MasterPotonganAbsensi($isi + [
            'is_aktif' => true, 'dasar_persentase' => null, 'hitung_terlambat_dari' => null, 'batas_maks_bulanan' => null,
        ]);
    }

    /** @param  array<int, array{0: string, 1?: int|null, 2?: int|null}>  $baris  [status, menit_terlambat, toleransi_menit] */
    private function absensi(array $baris): Collection
    {
        return collect($baris)->map(fn ($b) => (object) [
            'status' => $b[0], 'menit_terlambat' => $b[1] ?? null, 'toleransi_menit' => $b[2] ?? null,
        ]);
    }

    private function hitung(MasterPotonganAbsensi $aturan, Collection $absensi, array $dasar = self::DASAR): array
    {
        return (new PotonganAbsensiCalculator)->hitung([$aturan], $absensi, $dasar, 31, 8);
    }

    /** @return array<string, array{0: array<string, mixed>, 1: array<int, array<int, mixed>>, 2: float}> */
    public static function kombinasi(): array
    {
        $telat = [['Terlambat', 10], ['Terlambat', 61], ['Terlambat', 30]];

        return [
            'Alpha persentase per hari' => [['status_kehadiran' => 'Alpha', 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100, 'dasar_persentase' => 'gaji_tetap'], [['Alpha'], ['Alpha']], 300_000.0],
            'Alpha nominal per hari' => [['status_kehadiran' => 'Alpha', 'metode' => 'nominal', 'satuan' => 'per_hari', 'nilai' => 100_000], [['Alpha'], ['Alpha']], 200_000.0],
            'Terlambat nominal per hari' => [['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_hari', 'nilai' => 50_000, 'hitung_terlambat_dari' => 'batas_toleransi'], $telat, 150_000.0],
            'Terlambat nominal per menit' => [['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_menit', 'nilai' => 1_000, 'hitung_terlambat_dari' => 'batas_toleransi'], $telat, 101_000.0],
            'Terlambat nominal per jam (dibulatkan ke atas per kejadian)' => [['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_jam', 'nilai' => 20_000, 'hitung_terlambat_dari' => 'batas_toleransi'], $telat, 80_000.0], // 1 + 2 + 1 jam
            'Terlambat persentase per hari' => [['status_kehadiran' => 'Terlambat', 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 10, 'dasar_persentase' => 'gaji_tetap', 'hitung_terlambat_dari' => 'batas_toleransi'], [['Terlambat', 5], ['Terlambat', 5]], 30_000.0],
            'Terlambat persentase per jam' => [['status_kehadiran' => 'Terlambat', 'metode' => 'persentase', 'satuan' => 'per_jam', 'nilai' => 100, 'dasar_persentase' => 'gaji_tetap', 'hitung_terlambat_dari' => 'batas_toleransi'], [['Terlambat', 61]], 37_500.0], // 2 jam × 18.750
            'Terlambat persentase per menit' => [['status_kehadiran' => 'Terlambat', 'metode' => 'persentase', 'satuan' => 'per_menit', 'nilai' => 50, 'dasar_persentase' => 'gaji_tetap', 'hitung_terlambat_dari' => 'batas_toleransi'], [['Terlambat', 10], ['Terlambat', 30]], 6_250.0], // 40 × 312,5 × 50%
        ];
    }

    #[DataProvider('kombinasi')]
    public function test_kombinasi_metode_dan_satuan(array $isi, array $baris, float $harapan): void
    {
        $hasil = $this->hitung($this->aturan($isi), $this->absensi($baris));

        $this->assertCount(1, $hasil['baris']);
        $this->assertSame($harapan, $hasil['baris'][0]['nominal']);
        $this->assertSame([], $hasil['peringatan']);
    }

    public function test_enam_puluh_satu_menit_dihitung_dua_jam(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_jam', 'nilai' => 10_000, 'hitung_terlambat_dari' => 'batas_toleransi']);

        $this->assertSame(10_000.0, $this->hitung($aturan, $this->absensi([['Terlambat', 60]]))['baris'][0]['nominal']);
        $this->assertSame(20_000.0, $this->hitung($aturan, $this->absensi([['Terlambat', 61]]))['baris'][0]['nominal']);
        $this->assertSame(10_000.0, $this->hitung($aturan, $this->absensi([['Terlambat', 1]]))['baris'][0]['nominal']);
    }

    public function test_batas_maksimal_bulanan(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Alpha', 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100, 'dasar_persentase' => 'gaji_tetap', 'batas_maks_bulanan' => 500_000]);

        $hasil = $this->hitung($aturan, $this->absensi(array_fill(0, 5, ['Alpha']))); // 5 × 150.000 = 750.000

        $this->assertSame(500_000.0, $hasil['baris'][0]['nominal']);
        $this->assertStringContainsString('dibatasi maks. Rp 500.000', $hasil['baris'][0]['label']);
    }

    public function test_aturan_nonaktif_tidak_memotong(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Alpha', 'metode' => 'nominal', 'satuan' => 'per_hari', 'nilai' => 100_000, 'is_aktif' => false]);

        $this->assertSame(['baris' => [], 'peringatan' => []], $this->hitung($aturan, $this->absensi([['Alpha']])));
    }

    public function test_dihitung_dari_jam_masuk_menambah_toleransi_dan_memperingatkan_data_lama(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_menit', 'nilai' => 1_000, 'hitung_terlambat_dari' => 'jam_masuk']);

        // 10 + toleransi 15 = 25 menit; data lama tanpa toleransi: 5 menit saja
        $hasil = $this->hitung($aturan, $this->absensi([['Terlambat', 10, 15], ['Terlambat', 5, null]]));

        $this->assertSame(30_000.0, $hasil['baris'][0]['nominal']);
        $this->assertSame(['1 kejadian Terlambat tanpa toleransi tercatat; dihitung dari batas toleransi.'], $hasil['peringatan']);
    }

    public function test_menit_tidak_tercatat_tidak_dipotong_dan_diperingatkan(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Terlambat', 'metode' => 'nominal', 'satuan' => 'per_menit', 'nilai' => 1_000, 'hitung_terlambat_dari' => 'batas_toleransi']);

        $hasil = $this->hitung($aturan, $this->absensi([['Terlambat', null]]));

        $this->assertSame([], $hasil['baris']);
        $this->assertSame(['1 kejadian Terlambat tanpa menit terlambat tercatat, tidak dipotong.'], $hasil['peringatan']);
    }

    public function test_dasar_gaji_tetap_plus_ttt(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Alpha', 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100, 'dasar_persentase' => 'gaji_tetap_plus_ttt']);

        $hasil = $this->hitung($aturan, $this->absensi([['Alpha']]), ['gaji_tetap' => 4_650_000.0, 'ttt' => 310_000.0]);

        $this->assertSame(160_000.0, $hasil['baris'][0]['nominal']); // 4.960.000 / 31
    }

    public function test_label_baris_slip(): void
    {
        $aturan = $this->aturan(['status_kehadiran' => 'Alpha', 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100, 'dasar_persentase' => 'gaji_tetap']);

        $this->assertSame('Potongan Alpha (2 hari × 100% gaji harian)', $this->hitung($aturan, $this->absensi([['Alpha'], ['Alpha']]))['baris'][0]['label']);
    }
}
