<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pencarian, filter, sorting dan pagination server-side di halaman Manajemen Aset.
 */
class AsetIndexTest extends KeuanganTestCase
{
    private User $hc;

    private int $dudu;

    protected function setUp(): void
    {
        parent::setUp();
        $this->beriMenu(3, 'admin.aset.index');

        [$this->hc] = $this->buatUser(3);
        [, $this->dudu] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->dudu)->update(['nama_lengkap' => 'Dudu']);
        $this->buatUser(6);

        Aset::factory()->create(['kode_aset' => 'AST-2026-0001', 'nama_aset' => 'Laptop Kantor', 'kategori' => 'Elektronik', 'harga_beli' => 12000000, 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->dudu]);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0002', 'nama_aset' => 'Mobil Operasional', 'kategori' => 'Kendaraan', 'harga_beli' => 250000000, 'status' => 'Tersedia']);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0003', 'nama_aset' => 'Motor Teknisi', 'kategori' => 'Kendaraan', 'harga_beli' => 20000000, 'status' => 'Maintenance', 'penanggung_jawab_id' => $this->dudu]);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'nama_aset' => 'Meja Rapat', 'kategori' => 'Furniture', 'harga_beli' => 3000000, 'status' => 'Rusak']);
    }

    private function namaDi(Assert $page): array
    {
        return collect($page->toArray()['props']['asets']['data'])->pluck('nama_aset')->all();
    }

    private function bukaIndex(array $query = []): TestResponse
    {
        return $this->actingAs($this->hc)->get(route('admin.aset.index', $query));
    }

    public function test_tanpa_filter_menampilkan_semua_dan_opsi_filter(): void
    {
        $this->bukaIndex()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Aset/Index')
            ->where('asets.total', 4)
            ->where('asets.per_page', 10)
            ->has('kategoris', 4)
            ->has('statuses', 4)
            // Hanya karyawan yang memegang aset
            ->has('pemegangs', 1)
            ->where('pemegangs.0.nama_lengkap', 'Dudu'));
    }

    public function test_kombinasi_search_dan_filter_tidak_bocor_lewat_or_where(): void
    {
        // Semua kode aset mengandung "AST"; tanpa grup where, filter kategori akan terlewati
        $this->bukaIndex(['search' => 'AST', 'kategori' => 'Kendaraan'])->assertInertia(function (Assert $page) {
            $page->where('asets.total', 2)->where('filters.kategori', 'Kendaraan');
            $this->assertEqualsCanonicalizing(['Mobil Operasional', 'Motor Teknisi'], $this->namaDi($page));
        });
    }

    public function test_cari_kode_nama_dan_nama_pemegang(): void
    {
        $this->bukaIndex(['search' => '0004'])->assertInertia(fn (Assert $page) => $this->assertSame(['Meja Rapat'], $this->namaDi($page)));
        $this->bukaIndex(['search' => 'laptop'])->assertInertia(fn (Assert $page) => $this->assertSame(['Laptop Kantor'], $this->namaDi($page)));
        $this->bukaIndex(['search' => 'dudu'])->assertInertia(fn (Assert $page) => $page->where('asets.total', 2));
    }

    public function test_wildcard_like_di_input_diperlakukan_sebagai_teks(): void
    {
        $this->bukaIndex(['search' => '%'])->assertInertia(fn (Assert $page) => $page->where('asets.total', 0));
        $this->bukaIndex(['search' => '_'])->assertInertia(fn (Assert $page) => $page->where('asets.total', 0));
    }

    public function test_filter_pemegang_gudang_ditugaskan_dan_karyawan(): void
    {
        $this->bukaIndex(['pemegang' => 'gudang'])->assertInertia(function (Assert $page) {
            $this->assertEqualsCanonicalizing(['Mobil Operasional', 'Meja Rapat'], $this->namaDi($page));
        });
        $this->bukaIndex(['pemegang' => 'ditugaskan'])->assertInertia(fn (Assert $page) => $page->where('asets.total', 2));
        $this->bukaIndex(['pemegang' => (string) $this->dudu, 'status' => 'Maintenance'])->assertInertia(function (Assert $page) {
            $page->where('filters.pemegang', (string) $this->dudu);
            $this->assertSame(['Motor Teknisi'], $this->namaDi($page));
        });
    }

    public function test_sort_harga_turun(): void
    {
        $this->bukaIndex(['sort' => 'harga', 'dir' => 'desc'])->assertInertia(function (Assert $page) {
            $this->assertSame(['Mobil Operasional', 'Motor Teknisi', 'Laptop Kantor', 'Meja Rapat'], $this->namaDi($page));
        });
    }

    public function test_parameter_tidak_valid_diabaikan(): void
    {
        $this->bukaIndex([
            'sort' => 'qr_code_path', 'dir' => 'x', 'per_page' => 999,
            'kategori' => 'Senjata', 'status' => 'Hilang', 'pemegang' => 'abc',
        ])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('asets.total', 4)
            ->where('asets.per_page', 10)
            ->where('filters.sort', '')
            ->where('filters.kategori', '')
            ->where('filters.status', '')
            ->where('filters.pemegang', ''));
    }

    public function test_pagination_per_halaman_dan_query_string(): void
    {
        Aset::factory()->count(8)->create(['kategori' => 'Lisensi']);

        $this->bukaIndex(['kategori' => 'Lisensi', 'per_page' => 25])->assertInertia(fn (Assert $page) => $page
            ->where('asets.total', 8)
            ->where('asets.per_page', 25));

        $this->bukaIndex(['search' => 'AST'])->assertInertia(fn (Assert $page) => $page
            ->where('asets.last_page', 2)
            ->where('asets.next_page_url', fn ($url) => str_contains($url, 'search=AST')));
    }

    public function test_batal_dan_redirect_update_kembali_ke_daftar_berfilter(): void
    {
        $this->bukaIndex(['kategori' => 'Kendaraan']);
        $aset = Aset::where('kode_aset', 'AST-2026-0002')->first();

        $this->get(route('admin.aset.edit', $aset))
            ->assertInertia(fn (Assert $page) => $page->where('kembaliUrl', fn ($url) => str_contains($url, 'kategori=Kendaraan')));

        $this->put(route('admin.aset.update', $aset), [
            // Dipakai wajib pemegang aktif sejak SRS 22 A2
            'nama_aset' => 'Mobil Operasional', 'kategori' => 'Kendaraan', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->dudu,
        ])->assertRedirectContains('kategori=Kendaraan');
    }

    public function test_role_tanpa_menu_tetap_ditolak(): void
    {
        [$staff] = $this->buatUser(6);

        $this->actingAs($staff)->get(route('admin.aset.index'))->assertForbidden();
    }
}
