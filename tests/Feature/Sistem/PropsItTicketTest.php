<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Inertia\Testing\AssertableInertia as Assert;

/**
 * Halaman IT Helpdesk hanya menerima data yang ditampilkan (SRS 21 T4): pelapor = nama + departemen,
 * riwayat = nama petugas; tanpa email, username, role, atau kolom karyawan lain.
 */
class PropsItTicketTest extends ItTicketTestCase
{
    private const KUNCI_TIKET = ['id', 'judul', 'modul', 'prioritas', 'deskripsi', 'status', 'persentase_progress', 'created_at', 'ada_lampiran', 'riwayats'];

    /** H3: riwayat membawa status lama → baru. */
    private const KUNCI_RIWAYAT = ['id', 'status_sebelumnya', 'status_baru', 'progress_sebelumnya', 'progress_baru', 'catatan', 'created_at', 'petugas'];

    private User $pelapor;

    protected function setUp(): void
    {
        parent::setUp();

        $this->pelapor = $this->pelapor();
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket())->assertSessionHasNoErrors();
        $this->actingAs($this->petugas())->post(route('admin.ticket.update', ItTicket::sole()), [
            'status' => 'Diproses', 'persentase_progress' => 30, 'catatan' => 'Sedang dicek',
        ])->assertSessionHasNoErrors();
    }

    /** @param  array<string, mixed>  $data */
    private function kunci(array $data): array
    {
        $kunci = array_keys($data);
        sort($kunci);

        return $kunci;
    }

    private function urut(array $kunci): array
    {
        sort($kunci);

        return $kunci;
    }

    public function test_monitoring_hanya_mengirim_nama_dan_departemen_pelapor(): void
    {
        $this->actingAs($this->petugas())->get(route('admin.ticket.index'))->assertInertia(function (Assert $page) {
            $tiket = $page->toArray()['props']['tickets'][0];

            $this->assertSame($this->urut([...self::KUNCI_TIKET, 'pelapor', 'boleh_tangani']), $this->kunci($tiket));
            $this->assertSame(['nama' => 'Karyawan 1', 'departemen' => 'Infra & Backbone'], $tiket['pelapor']);
            $this->assertSame($this->urut(self::KUNCI_RIWAYAT), $this->kunci($tiket['riwayats'][0]));
            $this->assertSame('Karyawan 2', $tiket['riwayats'][0]['petugas']);
        });
    }

    public function test_halaman_pelapor_tidak_mengirim_data_user(): void
    {
        $this->actingAs($this->pelapor)->get(route('ticket.index'))->assertInertia(function (Assert $page) {
            $tiket = $page->toArray()['props']['tickets'][0];

            $this->assertSame($this->urut([...self::KUNCI_TIKET, 'boleh_batalkan']), $this->kunci($tiket));
            $this->assertSame(['Karyawan 2', 'Karyawan 1'], array_column($tiket['riwayats'], 'petugas'));
        });
    }

    public function test_pelapor_tanpa_data_karyawan_memakai_nama_akun(): void
    {
        $admin = User::factory()->create(['role_id' => 1, 'name' => 'Admin Sistem']);
        $this->actingAs($admin)->post(route('ticket.store'), $this->isianTiket(['judul' => 'Tiket admin']));

        $this->actingAs($admin)->get(route('admin.ticket.index'))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.judul', 'Tiket admin')
            ->where('tickets.0.pelapor', ['nama' => 'Admin Sistem', 'departemen' => null]));
    }
}
