<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * H5 SRS 21 (T13): Monitoring IT Ticket memakai filter status, prioritas, pencarian (judul / nama pelapor),
 * paginasi di server, dan ringkasan jumlah per status.
 */
class MonitoringItTicketTest extends ItTicketTestCase
{
    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->petugas = $this->petugas();
    }

    private function tiket(string $judul, string $status = 'Pending', string $prioritas = 'Sedang', ?User $pelapor = null): ItTicket
    {
        return ItTicket::create([
            'user_id' => ($pelapor ?? $this->pelapor())->id, 'judul' => $judul, 'modul' => 'Hardware',
            'prioritas' => $prioritas, 'deskripsi' => 'x', 'status' => $status,
            'persentase_progress' => $status === 'Selesai' ? 100 : 0,
        ]);
    }

    /** @param  array<string, mixed>  $query */
    private function judulTampil(array $query = []): array
    {
        $judul = [];
        $this->actingAs($this->petugas)->get(route('admin.ticket.index', $query))->assertOk()
            ->assertInertia(function (Assert $page) use (&$judul) {
                $judul = array_column($page->toArray()['props']['tickets'], 'judul');
            });
        sort($judul);

        return $judul;
    }

    public function test_filter_status_dan_prioritas(): void
    {
        $this->tiket('A pending tinggi', 'Pending', 'Tinggi');
        $this->tiket('B diproses tinggi', 'Diproses', 'Tinggi');
        $this->tiket('C selesai rendah', 'Selesai', 'Rendah');

        $this->assertSame(['B diproses tinggi'], $this->judulTampil(['status' => 'Diproses']));
        $this->assertSame(['A pending tinggi', 'B diproses tinggi'], $this->judulTampil(['prioritas' => 'Tinggi']));
        $this->assertSame(['A pending tinggi'], $this->judulTampil(['status' => 'Pending', 'prioritas' => 'Tinggi']));
    }

    public function test_cari_judul_atau_nama_pelapor_dengan_wildcard_sebagai_teks(): void
    {
        [$budi] = $this->buatUser(6, self::DEPT_INF);
        DB::table('karyawans')->where('user_id', $budi->id)->update(['nama_lengkap' => 'Budi Santoso']);
        $this->tiket('Printer macet');
        $this->tiket('VPN gagal', pelapor: $budi);
        $this->tiket('Diskon 100% salah');

        $this->assertSame(['Printer macet'], $this->judulTampil(['cari' => 'printer']));
        $this->assertSame(['VPN gagal'], $this->judulTampil(['cari' => 'budi']));
        $this->assertSame(['Diskon 100% salah'], $this->judulTampil(['cari' => '100%']));
    }

    public function test_nilai_filter_tak_dikenal_diabaikan(): void
    {
        $this->tiket('A');
        $this->tiket('B', 'Selesai');

        $this->actingAs($this->petugas)->get(route('admin.ticket.index', ['status' => 'Hapus', 'prioritas' => 'x']))
            ->assertInertia(fn (Assert $page) => $page
                ->has('tickets', 2)
                ->where('filters', ['cari' => '', 'status' => '', 'prioritas' => '']));
    }

    public function test_paginasi_15_per_halaman(): void
    {
        foreach (range(1, 16) as $n) {
            $this->tiket("Tiket {$n}");
        }

        $this->actingAs($this->petugas)->get(route('admin.ticket.index'))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 15)
            ->where('paginasi.total', 16)
            ->where('paginasi.last_page', 2));
        $this->actingAs($this->petugas)->get(route('admin.ticket.index', ['page' => 2]))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 1)
            ->where('tickets.0.judul', 'Tiket 1'));
    }

    public function test_ringkasan_jumlah_per_status_tidak_terpengaruh_filter(): void
    {
        $this->tiket('A');
        $this->tiket('B');
        $this->tiket('C', 'Diproses');
        $this->tiket('D', 'Selesai');

        $this->actingAs($this->petugas)->get(route('admin.ticket.index', ['status' => 'Selesai']))->assertInertia(fn (Assert $page) => $page
            ->has('tickets', 1)
            ->where('ringkasan', ['Pending' => 2, 'Diproses' => 1, 'Selesai' => 1, 'Ditolak' => 0, 'Dibatalkan' => 0]));
    }
}
