<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Support\Carbon;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A8 (SRS 22, T15) — daftar broadcast: cari judul, filter status tayang dan tipe, paginasi; daftar aset:
 * sisa hari menuju jatuh tempo pajak dihitung server (penanda di tampilan).
 */
class TampilanAsetBroadcastTest extends KeuanganTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
        $this->admin = User::factory()->create(['role_id' => 1]);
    }

    private function buat(string $judul, array $ubah = []): void
    {
        Pengumuman::create(array_merge(['judul' => $judul, 'konten' => 'Isi', 'pembuat_id' => $this->admin->id, 'target_audiens' => 'Global',
            'tgl_mulai' => '2026-12-06', 'tgl_selesai' => '2026-12-06', 'tipe_banner' => 'Info', 'is_aktif' => true], $ubah));
    }

    /** @return array<string, mixed> */
    private function halaman(array $query = []): array
    {
        return $this->actingAs($this->admin)->get(route('pengumuman.index', $query))->assertOk()->viewData('page')['props'];
    }

    private function judul(array $query): array
    {
        return collect($this->halaman($query)['pengumumans']['data'])->pluck('judul')->sort()->values()->all();
    }

    public function test_filter_status_tayang_tipe_dan_cari_judul(): void
    {
        $this->buat('Tayang 100% hadir');
        $this->buat('Terjadwal', ['tgl_mulai' => '2026-12-07', 'tgl_selesai' => '2026-12-08', 'tipe_banner' => 'Penting']);
        $this->buat('Berakhir', ['tgl_mulai' => '2026-12-01', 'tgl_selesai' => '2026-12-05']);
        $this->buat('Dicabut', ['is_aktif' => false, 'tipe_banner' => 'Penting']);
        $this->buat('Tayang lain_nya', ['tipe_banner' => 'Peringatan']);

        $this->assertSame(['Tayang 100% hadir', 'Tayang lain_nya'], $this->judul(['status' => 'Tayang']));
        $this->assertSame(['Terjadwal'], $this->judul(['status' => 'Terjadwal']));
        $this->assertSame(['Berakhir'], $this->judul(['status' => 'Berakhir']));
        $this->assertSame(['Dicabut'], $this->judul(['status' => 'Dicabut']));
        $this->assertSame(['Dicabut', 'Terjadwal'], $this->judul(['tipe' => 'Penting']));
        $this->assertSame(['Tayang 100% hadir'], $this->judul(['cari' => '100%']));
        $this->assertSame(['Tayang lain_nya'], $this->judul(['cari' => 'n_n']));

        $props = $this->halaman(['status' => 'Tayang', 'tipe' => 'Info', 'cari' => 'hadir']);
        $this->assertSame(['cari' => 'hadir', 'status' => 'Tayang', 'tipe' => 'Info', 'per_page' => 15], $props['filters']);
        $this->assertSame(['Terjadwal', 'Tayang', 'Berakhir', 'Dicabut'], $props['pilihanStatus']);
        $this->assertSame(Pengumuman::TIPE, $props['pilihanTipe']);
    }

    public function test_nilai_filter_tidak_dikenal_diabaikan(): void
    {
        $this->buat('A');
        $this->buat('B', ['is_aktif' => false]);

        $props = $this->halaman(['status' => 'Lain', 'tipe' => 'X', 'per_page' => 999]);

        $this->assertSame(2, $props['pengumumans']['total']);
        $this->assertSame(['cari' => '', 'status' => '', 'tipe' => '', 'per_page' => 15], $props['filters']);
    }

    public function test_paginasi_dan_urutan_terbaru(): void
    {
        foreach (range(1, 17) as $i) {
            $this->buat(sprintf('P%02d', $i));
        }

        $satu = $this->halaman();
        $this->assertSame([15, 17, 2], [$satu['pengumumans']['per_page'], $satu['pengumumans']['total'], $satu['pengumumans']['last_page']]);
        $this->assertSame('P17', $satu['pengumumans']['data'][0]['judul']);

        $dua = $this->halaman(['page' => 2, 'status' => 'Tayang']);
        $this->assertSame(['P02', 'P01'], collect($dua['pengumumans']['data'])->pluck('judul')->all());
        $this->assertStringContainsString('status=Tayang', $dua['pengumumans']['prev_page_url']);

        $this->assertSame(30, $this->halaman(['per_page' => 30])['pengumumans']['per_page']);
    }

    public function test_daftar_aset_mengirim_sisa_hari_jatuh_tempo_pajak(): void
    {
        foreach (['AST-2026-0001' => '2026-12-05', 'AST-2026-0002' => '2026-12-06', 'AST-2026-0003' => '2026-12-20', 'AST-2026-0004' => '2027-08-15', 'AST-2026-0005' => null] as $kode => $tgl) {
            Aset::factory()->create(['kode_aset' => $kode, 'tgl_expired_pajak' => $tgl]);
        }

        $data = $this->actingAs($this->admin)->get(route('admin.aset.index', ['sort' => 'kode']))->viewData('page')['props']['asets']['data'];

        $this->assertSame([-1, 0, 14, 252, null], array_column($data, 'sisa_hari_pajak'));
    }
}
