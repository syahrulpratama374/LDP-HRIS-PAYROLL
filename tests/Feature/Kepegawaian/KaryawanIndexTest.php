<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pencarian, filter, sorting dan pagination server-side di halaman Data Karyawan.
 */
class KaryawanIndexTest extends KeuanganTestCase
{
    private const DEPT_INFRA = 1;

    private const DEPT_FIN = 2;

    private User $hc;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insert([
            ['id' => self::DEPT_INFRA, 'kode_departemen' => 'INF', 'nama_departemen' => 'Infra & Backbone', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()],
            ['id' => self::DEPT_FIN, 'kode_departemen' => 'FIN', 'nama_departemen' => 'Finance', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()],
        ]);
        DB::table('jabatans')->insert([
            ['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()],
            ['id' => 2, 'kode_jabatan' => 'MGR', 'nama_jabatan' => 'Manager', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->beriMenu(3, 'karyawan.index');

        [$this->hc, $hana] = $this->buatUser(3, self::DEPT_FIN);
        $this->ubah($hana, ['nama_lengkap' => 'Hana HC', 'nik_internal' => 'LDP-26001', 'email_kantor' => 'hana@ldp.test']);

        [, $kevin] = $this->buatUser(6, self::DEPT_INFRA);
        $this->ubah($kevin, ['nama_lengkap' => 'Kevin Tama', 'nik_internal' => '12345678', 'email_kantor' => 'kevin@ldp.test', 'jabatan_id' => 2]);

        [, $budi] = $this->buatUser(6, self::DEPT_INFRA);
        $this->ubah($budi, ['nama_lengkap' => 'Budi Santoso', 'nik_internal' => 'LDP-26003', 'email_kantor' => 'budi@ldp.test', 'status_aktif' => false]);
    }

    private function ubah(int $id, array $data): void
    {
        DB::table('karyawans')->where('id', $id)->update($data);
    }

    private function namaDi(Assert $page): array
    {
        return collect($page->toArray()['props']['karyawans']['data'])->pluck('nama_lengkap')->all();
    }

    private function bukaIndex(array $query = []): TestResponse
    {
        return $this->actingAs($this->hc)->get(route('karyawan.index', $query));
    }

    public function test_tanpa_filter_menampilkan_semua_dan_opsi_master(): void
    {
        $this->bukaIndex()->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Kepegawaian/Karyawan/Index')
            ->where('karyawans.total', 3)
            ->where('karyawans.per_page', 10)
            ->has('departemens', 2)
            ->has('jabatans', 2));
    }

    public function test_cari_nama_mengembalikan_karyawan_yang_tepat(): void
    {
        $this->bukaIndex(['search' => 'kevin'])->assertInertia(function (Assert $page) {
            $page->where('karyawans.total', 1)->where('filters.search', 'kevin');
            $this->assertSame(['Kevin Tama'], $this->namaDi($page));
        });
    }

    public function test_cari_nik_dan_email(): void
    {
        $this->bukaIndex(['search' => '26003'])->assertInertia(fn (Assert $page) => $this->assertSame(['Budi Santoso'], $this->namaDi($page)));
        $this->bukaIndex(['search' => 'hana@ldp'])->assertInertia(fn (Assert $page) => $this->assertSame(['Hana HC'], $this->namaDi($page)));
    }

    public function test_wildcard_like_di_input_diperlakukan_sebagai_teks(): void
    {
        $this->bukaIndex(['search' => '%'])->assertInertia(fn (Assert $page) => $page->where('karyawans.total', 0));
    }

    public function test_filter_departemen_hanya_menampilkan_departemen_itu(): void
    {
        $this->bukaIndex(['departemen' => self::DEPT_INFRA])->assertInertia(function (Assert $page) {
            $data = collect($page->toArray()['props']['karyawans']['data']);
            $this->assertCount(2, $data);
            $this->assertTrue($data->every(fn ($k) => $k['departemen_id'] === self::DEPT_INFRA));
        });
    }

    public function test_kombinasi_search_dan_filter_tidak_bocor_lewat_or_where(): void
    {
        // "ldp.test" cocok dengan semua email, tapi filter departemen & status tetap berlaku
        $this->bukaIndex(['search' => 'ldp.test', 'departemen' => self::DEPT_INFRA, 'status' => 'aktif'])
            ->assertInertia(fn (Assert $page) => $this->assertSame(['Kevin Tama'], $this->namaDi($page)));
    }

    public function test_filter_jabatan_dan_status(): void
    {
        $this->bukaIndex(['jabatan' => 2])->assertInertia(fn (Assert $page) => $this->assertSame(['Kevin Tama'], $this->namaDi($page)));
        $this->bukaIndex(['status' => 'nonaktif'])->assertInertia(fn (Assert $page) => $this->assertSame(['Budi Santoso'], $this->namaDi($page)));
    }

    public function test_sort_nama_dan_departemen(): void
    {
        $this->bukaIndex(['sort' => 'nama', 'dir' => 'asc'])
            ->assertInertia(fn (Assert $page) => $this->assertSame(['Budi Santoso', 'Hana HC', 'Kevin Tama'], $this->namaDi($page)));
        $this->bukaIndex(['sort' => 'nama', 'dir' => 'desc'])
            ->assertInertia(fn (Assert $page) => $this->assertSame(['Kevin Tama', 'Hana HC', 'Budi Santoso'], $this->namaDi($page)));
        $this->bukaIndex(['sort' => 'departemen', 'dir' => 'asc'])
            ->assertInertia(fn (Assert $page) => $this->assertSame('Hana HC', $this->namaDi($page)[0]));
    }

    public function test_parameter_tidak_valid_diabaikan(): void
    {
        $this->bukaIndex(['sort' => 'no_ktp_encrypted', 'dir' => 'x', 'per_page' => 9999, 'status' => 'apa'])
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('karyawans.per_page', 10)
                ->where('karyawans.total', 3)
                ->where('filters.sort', '')
                ->where('filters.status', ''));
    }

    public function test_pagination_per_halaman_dan_query_string(): void
    {
        foreach (range(1, 9) as $i) {
            $this->buatUser(6, self::DEPT_FIN);
        }
        // 12 karyawan, 11 aktif -> halaman 2 berisi 1 data
        $this->bukaIndex(['status' => 'aktif', 'page' => 2])->assertInertia(fn (Assert $page) => $page
            ->where('karyawans.total', 11)
            ->where('karyawans.current_page', 2)
            ->has('karyawans.data', 1)
            ->where('karyawans.prev_page_url', fn ($url) => str_contains($url, 'status=aktif')));

        $this->bukaIndex(['per_page' => 25])->assertInertia(fn (Assert $page) => $page
            ->where('karyawans.per_page', 25)
            ->has('karyawans.data', 12));
    }

    public function test_url_daftar_disimpan_untuk_tombol_kembali(): void
    {
        $this->bukaIndex(['search' => 'kevin', 'page' => 1]);
        $kevinId = DB::table('karyawans')->where('nama_lengkap', 'Kevin Tama')->value('id');

        $this->actingAs($this->hc)->get(route('karyawan.show', $kevinId))
            ->assertInertia(fn (Assert $page) => $page->where('kembaliUrl', fn ($url) => str_contains($url, 'search=kevin')));
    }

    public function test_flag_is_direksi_dari_kode_jabatan(): void
    {
        DB::table('jabatans')->insert(['id' => 3, 'kode_jabatan' => 'CEO', 'nama_jabatan' => 'Chief Executive Officer', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        [, $ceo] = $this->buatUser(2, self::DEPT_FIN);
        $this->ubah($ceo, ['nama_lengkap' => 'Wahyu CEO', 'jabatan_id' => 3]);

        $this->bukaIndex()->assertInertia(function (Assert $page) {
            $flag = collect($page->toArray()['props']['karyawans']['data'])->pluck('is_direksi', 'nama_lengkap');
            $this->assertTrue($flag['Wahyu CEO']);
            $this->assertFalse($flag['Kevin Tama']); // jabatan MGR
            $this->assertFalse($flag['Budi Santoso']); // jabatan STF
        });

        $this->actingAs($this->hc)->get(route('karyawan.show', $ceo))
            ->assertInertia(fn (Assert $page) => $page->where('karyawan.is_direksi', true));
        $kevin = DB::table('karyawans')->where('nama_lengkap', 'Kevin Tama')->value('id');
        $this->actingAs($this->hc)->get(route('karyawan.show', $kevin))
            ->assertInertia(fn (Assert $page) => $page->where('karyawan.is_direksi', false));
    }

    public function test_role_tanpa_menu_tetap_ditolak(): void
    {
        [$staf] = $this->buatUser(6, self::DEPT_FIN);
        $this->actingAs($staf)->get(route('karyawan.index', ['search' => 'kevin']))->assertForbidden();
    }
}
