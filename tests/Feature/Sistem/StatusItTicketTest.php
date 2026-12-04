<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Alur status tiket (SRS 21 K3–K7): Pending → Diproses → Selesai/Ditolak; Selesai wajib 100 %, Ditolak wajib
 * alasan, keduanya final; pelapor boleh membatalkan selama Pending (Dibatalkan, final); petugas tidak menangani
 * tiket yang ia laporkan sendiri; riwayat mencatat status lama → baru; kategori dan panjang deskripsi divalidasi.
 */
class StatusItTicketTest extends ItTicketTestCase
{
    private User $pelapor;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pelapor = $this->pelapor();
        $this->petugas = $this->petugas();
    }

    private function tiket(string $status = 'Pending', int $progres = 0, ?User $pelapor = null): ItTicket
    {
        return ItTicket::create([
            'user_id' => ($pelapor ?? $this->pelapor)->id, 'judul' => 'Printer macet', 'modul' => 'Hardware',
            'prioritas' => 'Sedang', 'deskripsi' => 'Kertas tersangkut', 'status' => $status, 'persentase_progress' => $progres,
        ]);
    }

    private function perbarui(ItTicket $tiket, string $status, int $progres, string $catatan = 'Dicek', ?User $oleh = null)
    {
        return $this->actingAs($oleh ?? $this->petugas)
            ->from(route('admin.ticket.index'))
            ->post(route('admin.ticket.update', $tiket), ['status' => $status, 'persentase_progress' => $progres, 'catatan' => $catatan]);
    }

    public function test_pending_ke_diproses_mencatat_status_lama_dan_baru_di_riwayat(): void
    {
        $tiket = $this->tiket();

        $this->perbarui($tiket, 'Diproses', 30, 'Sedang dicek')->assertSessionHasNoErrors()
            ->assertSessionHas('success', 'Perkembangan tiket berhasil diperbarui.');

        $this->assertSame(['Diproses', 30], [$tiket->fresh()->status, $tiket->fresh()->persentase_progress]);
        $this->assertDatabaseHas('riwayat_it_tickets', [
            'ticket_id' => $tiket->id, 'user_id' => $this->petugas->id,
            'status_sebelumnya' => 'Pending', 'status_baru' => 'Diproses',
            'progress_sebelumnya' => 0, 'progress_baru' => 30, 'catatan' => 'Sedang dicek',
        ]);
    }

    public function test_diproses_ke_selesai_wajib_progres_100(): void
    {
        $tiket = $this->tiket('Diproses', 40);

        $this->perbarui($tiket, 'Selesai', 90)
            ->assertSessionHasErrors(['persentase_progress' => 'Tiket Selesai harus berprogres 100%.']);
        $this->assertSame('Diproses', $tiket->fresh()->status);

        $this->perbarui($tiket, 'Selesai', 100, 'Toner diganti')->assertSessionHasNoErrors();
        $this->assertSame(['Selesai', 100], [$tiket->fresh()->status, $tiket->fresh()->persentase_progress]);
    }

    /** Keputusan pengguna 2026-12-04: kendala kecil boleh langsung diselesaikan dari Pending. */
    public function test_pending_langsung_selesai_dengan_progres_100_dan_catatan(): void
    {
        $tiket = $this->tiket();

        $this->perbarui($tiket, 'Selesai', 60)
            ->assertSessionHasErrors(['persentase_progress' => 'Tiket Selesai harus berprogres 100%.']);
        $this->perbarui($tiket, 'Selesai', 100, '')
            ->assertSessionHasErrors(['catatan' => 'Catatan penanganan wajib diisi.']);
        $this->assertSame('Pending', $tiket->fresh()->status);

        $this->perbarui($tiket, 'Selesai', 100, 'Password direset')->assertSessionHasNoErrors();
        $this->assertSame(['Selesai', 100], [$tiket->fresh()->status, $tiket->fresh()->persentase_progress]);
        $this->assertDatabaseHas('riwayat_it_tickets', [
            'ticket_id' => $tiket->id, 'status_sebelumnya' => 'Pending', 'status_baru' => 'Selesai',
            'progress_sebelumnya' => 0, 'progress_baru' => 100, 'catatan' => 'Password direset',
        ]);
    }

    /** @return array<string, array{0: string, 1: string, 2: int}> */
    public static function transisiTidakSah(): array
    {
        return [
            'kembali ke pending' => ['Diproses', 'Pending', 40],
            'status tidak dikenal' => ['Pending', 'Ditutup', 0],
        ];
    }

    #[DataProvider('transisiTidakSah')]
    public function test_transisi_yang_tidak_diizinkan_ditolak(string $dari, string $ke, int $progres): void
    {
        $tiket = $this->tiket($dari, $dari === 'Diproses' ? 40 : 0);

        $this->perbarui($tiket, $ke, $progres)->assertSessionHasErrors('status');

        $this->assertSame($dari, $tiket->fresh()->status);
        $this->assertDatabaseCount('riwayat_it_tickets', 0);
    }

    public function test_progres_diproses_tidak_boleh_turun_atau_100(): void
    {
        $tiket = $this->tiket('Diproses', 40);

        $this->perbarui($tiket, 'Diproses', 20)
            ->assertSessionHasErrors(['persentase_progress' => 'Progres tidak boleh turun (sebelumnya 40%).']);
        $this->perbarui($tiket, 'Diproses', 100)
            ->assertSessionHasErrors(['persentase_progress' => 'Progres 100% berarti selesai: pilih status Selesai.']);

        $this->assertSame(40, $tiket->fresh()->persentase_progress);
    }

    public function test_ditolak_wajib_alasan_dan_progres_tidak_berubah(): void
    {
        $tiket = $this->tiket('Diproses', 40);

        $this->perbarui($tiket, 'Ditolak', 40, '')
            ->assertSessionHasErrors(['catatan' => 'Alasan penolakan wajib diisi.']);

        $this->perbarui($tiket, 'Ditolak', 90, 'Bukan kendala TI, hubungi GA')->assertSessionHasNoErrors();
        $this->assertSame(['Ditolak', 40], [$tiket->fresh()->status, $tiket->fresh()->persentase_progress]);
        $this->assertDatabaseHas('riwayat_it_tickets', ['ticket_id' => $tiket->id, 'status_baru' => 'Ditolak', 'progress_baru' => 40]);
    }

    /** @return array<string, array{0: string}> */
    public static function statusFinal(): array
    {
        return ['selesai' => ['Selesai'], 'ditolak' => ['Ditolak'], 'dibatalkan' => ['Dibatalkan']];
    }

    #[DataProvider('statusFinal')]
    public function test_tiket_final_tidak_dapat_diubah_lagi(string $status): void
    {
        $tiket = $this->tiket($status, $status === 'Selesai' ? 100 : 0);

        $this->perbarui($tiket, 'Diproses', 100)
            ->assertRedirect(route('admin.ticket.index'))
            ->assertSessionHas('error', "Tiket sudah {$status} dan tidak dapat diubah lagi. Pelapor dapat membuat tiket baru.");

        $this->assertSame($status, $tiket->fresh()->status);
        $this->assertDatabaseCount('riwayat_it_tickets', 0);
    }

    public function test_petugas_tidak_boleh_menangani_tiket_yang_ia_laporkan_sendiri(): void
    {
        $admin = User::factory()->create(['role_id' => 1]);

        foreach ([$this->petugas, $admin] as $petugas) {
            $tiket = $this->tiket(pelapor: $petugas);

            $this->perbarui($tiket, 'Diproses', 10, 'Saya kerjakan sendiri', $petugas)->assertForbidden();
            $this->assertSame('Pending', $tiket->fresh()->status);
        }
    }

    public function test_monitoring_menandai_tiket_yang_boleh_ditangani(): void
    {
        $milikSendiri = $this->tiket(pelapor: $this->petugas);
        $selesai = $this->tiket('Selesai', 100);
        $terbuka = $this->tiket();

        $this->actingAs($this->petugas)->get(route('admin.ticket.index'))->assertInertia(function (Assert $page) use ($milikSendiri, $selesai, $terbuka) {
            $tanda = collect($page->toArray()['props']['tickets'])->pluck('boleh_tangani', 'id');
            $this->assertSame([$milikSendiri->id => false, $selesai->id => false, $terbuka->id => true], [
                $milikSendiri->id => $tanda[$milikSendiri->id], $selesai->id => $tanda[$selesai->id], $terbuka->id => $tanda[$terbuka->id],
            ]);
        });
    }

    public function test_pelapor_membatalkan_tiket_pending_miliknya(): void
    {
        $tiket = $this->tiket();

        $this->actingAs($this->pelapor)->from(route('ticket.index'))
            ->post(route('ticket.batalkan', $tiket), ['alasan' => 'Sudah normal sendiri'])
            ->assertRedirect(route('ticket.index'))
            ->assertSessionHas('success', 'Tiket dibatalkan.');

        $this->assertSame('Dibatalkan', $tiket->fresh()->status);
        $this->assertDatabaseHas('riwayat_it_tickets', [
            'ticket_id' => $tiket->id, 'user_id' => $this->pelapor->id,
            'status_sebelumnya' => 'Pending', 'status_baru' => 'Dibatalkan',
            'catatan' => 'Dibatalkan oleh pelapor: Sudah normal sendiri',
        ]);
    }

    public function test_pembatalan_tanpa_alasan_tetap_dicatat(): void
    {
        $tiket = $this->tiket();

        $this->actingAs($this->pelapor)->post(route('ticket.batalkan', $tiket))->assertSessionHasNoErrors();

        $this->assertDatabaseHas('riwayat_it_tickets', ['ticket_id' => $tiket->id, 'status_baru' => 'Dibatalkan', 'catatan' => 'Dibatalkan oleh pelapor.']);
    }

    public function test_tiket_yang_sudah_diproses_tidak_dapat_dibatalkan(): void
    {
        $tiket = $this->tiket('Diproses', 20);

        $this->actingAs($this->pelapor)->from(route('ticket.index'))->post(route('ticket.batalkan', $tiket))
            ->assertSessionHas('error', 'Tiket hanya dapat dibatalkan selama masih Pending.');

        $this->assertSame('Diproses', $tiket->fresh()->status);
    }

    public function test_orang_lain_termasuk_petugas_tidak_dapat_membatalkan(): void
    {
        $tiket = $this->tiket();

        $this->actingAs($this->pelapor())->post(route('ticket.batalkan', $tiket))->assertForbidden();
        $this->actingAs($this->petugas)->post(route('ticket.batalkan', $tiket))->assertForbidden();

        $this->assertSame('Pending', $tiket->fresh()->status);
    }

    public function test_halaman_pelapor_menandai_tiket_yang_boleh_dibatalkan(): void
    {
        $pending = $this->tiket();
        $diproses = $this->tiket('Diproses', 10);

        $this->actingAs($this->pelapor)->get(route('ticket.index'))->assertInertia(function (Assert $page) use ($pending, $diproses) {
            $tanda = collect($page->toArray()['props']['tickets'])->pluck('boleh_batalkan', 'id');
            $this->assertTrue($tanda[$pending->id]);
            $this->assertFalse($tanda[$diproses->id]);
        });
    }

    public function test_kategori_lainnya_diterima_dan_kategori_tak_dikenal_ditolak(): void
    {
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket(['modul' => 'Lainnya', 'deskripsi' => 'Kursi rusak di ruang server']))
            ->assertSessionHasNoErrors();
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket(['modul' => 'Printer']))
            ->assertSessionHasErrors(['modul' => 'Kategori tidak dikenal.']);

        $this->assertSame(['Lainnya'], ItTicket::pluck('modul')->all());
    }

    public function test_deskripsi_lebih_dari_5000_karakter_ditolak(): void
    {
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket(['deskripsi' => str_repeat('a', 5001)]))
            ->assertSessionHasErrors(['deskripsi' => 'Deskripsi maksimal 5000 karakter.']);

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_riwayat_lama_tanpa_status_tetap_terbaca(): void
    {
        $tiket = $this->tiket('Diproses', 10);
        DB::table('riwayat_it_tickets')->insert([
            'ticket_id' => $tiket->id, 'user_id' => $this->petugas->id, 'progress_sebelumnya' => 0, 'progress_baru' => 10,
            'catatan' => 'Riwayat sebelum kolom status ada', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->pelapor)->get(route('ticket.index'))->assertInertia(fn (Assert $page) => $page
            ->where('tickets.0.riwayats.0.status_sebelumnya', null)
            ->where('tickets.0.riwayats.0.status_baru', null));
    }
}
