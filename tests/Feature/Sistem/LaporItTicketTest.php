<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use Inertia\Testing\AssertableInertia as Assert;

/** Pelaporan tiket (ticket.store) dan daftar tiket milik pelapor (ticket.index). */
class LaporItTicketTest extends ItTicketTestCase
{
    public function test_pelapor_menyimpan_tiket_tanpa_lampiran_dengan_status_awal_dan_riwayat_pertama(): void
    {
        $pelapor = $this->pelapor();

        $this->actingAs($pelapor)->post(route('ticket.store'), $this->isianTiket())
            ->assertRedirect(route('ticket.index'))
            ->assertSessionHas('success', 'Tiket kendala berhasil dilaporkan ke tim operasional.');

        $tiket = ItTicket::sole();
        $this->assertSame(
            [$pelapor->id, 'Printer lantai 2 macet', 'Hardware', 'Sedang', 'Pending', 0, null],
            [$tiket->user_id, $tiket->judul, $tiket->modul, $tiket->prioritas, $tiket->status, $tiket->persentase_progress, $tiket->file_lampiran],
        );
        $this->assertDatabaseHas('riwayat_it_tickets', [
            'ticket_id' => $tiket->id, 'user_id' => $pelapor->id,
            'progress_sebelumnya' => 0, 'progress_baru' => 0, 'catatan' => 'Tiket kendala berhasil dibuat oleh pelapor.',
        ]);
    }

    public function test_isian_wajib_kosong_ditolak_tanpa_menyimpan(): void
    {
        $this->actingAs($this->pelapor())->post(route('ticket.store'), [])
            ->assertSessionHasErrors(['judul', 'modul', 'prioritas', 'deskripsi']);

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_prioritas_di_luar_daftar_ditolak(): void
    {
        $this->actingAs($this->pelapor())->post(route('ticket.store'), $this->isianTiket(['prioritas' => 'Kritis']))
            ->assertSessionHasErrors('prioritas');

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_pelapor_hanya_melihat_tiket_miliknya(): void
    {
        $pelapor = $this->pelapor();
        $lain = $this->pelapor();
        $this->actingAs($pelapor)->post(route('ticket.store'), $this->isianTiket(['judul' => 'Milik pelapor']));
        $this->actingAs($lain)->post(route('ticket.store'), $this->isianTiket(['judul' => 'Milik orang lain']));

        $this->actingAs($pelapor)->get(route('ticket.index'))
            ->assertInertia(fn (Assert $page) => $page->component('ItTicket/Index')
                ->has('tickets', 1)
                ->where('tickets.0.judul', 'Milik pelapor'));
    }
}
