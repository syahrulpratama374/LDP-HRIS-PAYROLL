<?php

namespace Tests\Feature\Keuangan;

use App\Models\MasterTarifTer;
use App\Models\User;
use App\Services\Payroll\Pph21TerCalculator;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Pencarian bruto, filter kategori, dan pagination di halaman Master Tarif TER.
 */
class TarifTerIndexTest extends KeuanganTestCase
{
    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        $this->beriMenu(4, 'tarif-ter.index');
        [$this->finance] = $this->buatUser(4);

        $baris = [
            ['A', 0, 5400000, 0],
            ['A', 5400001, 5650000, 0.25],
            ['A', 5650001, null, 0.5],
            ['B', 0, 6200000, 0],
            ['B', 6200001, null, 0.25],
            ['C', 0, 6600000, 0],
            ['C', 6600001, null, 0.25],
        ];
        foreach ($baris as [$kategori, $bawah, $atas, $tarif]) {
            MasterTarifTer::create(['kategori' => $kategori, 'batas_bawah' => $bawah, 'batas_atas' => $atas, 'tarif' => $tarif]);
        }
    }

    private function bukaIndex(array $query = []): TestResponse
    {
        return $this->actingAs($this->finance)->get(route('tarif-ter.index', $query));
    }

    /** @return array<int, string> pasangan "kategori:batas_bawah" di halaman */
    private function barisDi(Assert $page): array
    {
        return collect($page->toArray()['props']['tarifs']['data'])
            ->map(fn ($t) => $t['kategori'].':'.(int) $t['batas_bawah'])
            ->all();
    }

    public function test_tanpa_filter_menampilkan_semua_baris_terurut_dengan_pagination(): void
    {
        $this->bukaIndex()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('MasterData/TarifTer/Index')
            ->where('tarifs.total', 7)
            ->where('tarifs.per_page', 25)
            ->where('filters.kategori', '')
            ->where('brutoDicari', null)
            ->where('kategoris', ['A', 'B', 'C'])
            ->where('tarifs.data.0.kategori', 'A')
            ->where('tarifs.data.6.kategori', 'C'));
    }

    public function test_filter_kategori_hanya_menampilkan_kategori_itu(): void
    {
        $this->bukaIndex(['kategori' => 'B'])->assertInertia(function (Assert $page) {
            $this->assertSame(['B:0', 'B:6200001'], $this->barisDi($page));
        });
    }

    public function test_kategori_tidak_dikenal_diabaikan(): void
    {
        $this->bukaIndex(['kategori' => 'Z'])->assertInertia(fn (Assert $page) => $page
            ->where('tarifs.total', 7)
            ->where('filters.kategori', ''));
    }

    public function test_cari_bruto_menampilkan_baris_yang_dipakai_kalkulator_per_kategori(): void
    {
        $kalkulator = new Pph21TerCalculator;

        foreach ([0, 5400000, 5400001, 5500000, 6200001, 6600000, 9000000] as $bruto) {
            $this->bukaIndex(['search' => 'Rp '.number_format($bruto, 0, ',', '.')])
                ->assertInertia(function (Assert $page) use ($bruto, $kalkulator) {
                    $page->where('brutoDicari', $bruto);
                    $data = $page->toArray()['props']['tarifs']['data'];
                    $this->assertSame(['A', 'B', 'C'], array_column($data, 'kategori'));
                    // Tarif yang tampil sama dengan tarif yang dipakai kalkulator PPh 21
                    foreach ($data as $baris) {
                        $this->assertSame($kalkulator->tarifTer($baris['kategori'], $bruto), (float) $baris['tarif'], "bruto {$bruto} kategori {$baris['kategori']}");
                    }
                });
        }

        $this->bukaIndex(['search' => '5.500.000'])->assertInertia(function (Assert $page) {
            $this->assertSame(['A:5400001', 'B:0', 'C:0'], $this->barisDi($page));
        });
    }

    public function test_cari_bruto_digabung_filter_kategori(): void
    {
        $this->bukaIndex(['search' => '7000000', 'kategori' => 'C'])->assertInertia(function (Assert $page) {
            $this->assertSame(['C:6600001'], $this->barisDi($page));
        });
    }

    public function test_cari_tanpa_angka_tidak_menampilkan_baris(): void
    {
        $this->bukaIndex(['search' => 'abc'])->assertInertia(fn (Assert $page) => $page
            ->where('tarifs.total', 0)
            ->where('brutoDicari', null)
            ->where('filters.search', 'abc'));
    }

    public function test_per_page_hanya_menerima_pilihan_yang_tersedia(): void
    {
        $this->bukaIndex(['per_page' => 50])->assertInertia(fn (Assert $page) => $page->where('tarifs.per_page', 50));
        $this->bukaIndex(['per_page' => 7])->assertInertia(fn (Assert $page) => $page->where('tarifs.per_page', 25));
    }
}
