<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * H4 SRS 21: pembuatan, perubahan status/progres, dan pembatalan tiket tercatat di Audit Trail modul
 * "IT Helpdesk". Teks bebas (judul, deskripsi, catatan, alasan) tidak disalin; hanya penandanya.
 */
class AuditTrailItTicketTest extends ItTicketTestCase
{
    private const RAHASIA = 'sandi-rahasia-123';

    private User $pelapor;

    private User $petugas;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pelapor = $this->pelapor();
        $this->petugas = $this->petugas();
    }

    /** @return array<int, object> */
    private function audit(): array
    {
        return DB::table('audit_trails')->where('modul', 'IT Helpdesk')->orderBy('id')->get()->all();
    }

    private function dekode(?string $teks): ?array
    {
        return $teks === null ? null : json_decode($teks, true);
    }

    private function assertTanpaTeksBebas(): void
    {
        foreach ($this->audit() as $baris) {
            $semua = $baris->aksi.$baris->data_lama.$baris->data_baru;
            $this->assertStringNotContainsString(self::RAHASIA, $semua);
            $this->assertStringNotContainsString('Printer lantai 2', $semua, 'Judul tidak disalin.');
        }
    }

    private function lapor(): ItTicket
    {
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket([
            'deskripsi' => 'Password saya '.self::RAHASIA.' tidak bisa dipakai',
        ]))->assertSessionHasNoErrors();

        return ItTicket::latest('id')->firstOrFail();
    }

    public function test_pelaporan_tercatat_tanpa_judul_dan_deskripsi(): void
    {
        $tiket = $this->lapor();

        [$baris] = $this->audit();
        $this->assertSame($this->pelapor->id, $baris->user_id);
        $this->assertSame("Lapor tiket IT #{$tiket->id} (Hardware, Sedang)", $baris->aksi);
        $this->assertNull($baris->data_lama);
        $this->assertSame(
            ['tiket_id' => $tiket->id, 'kategori' => 'Hardware', 'prioritas' => 'Sedang', 'status' => 'Pending', 'persentase_progress' => 0, 'ada_lampiran' => false],
            $this->dekode($baris->data_baru),
        );
        $this->assertTanpaTeksBebas();
    }

    public function test_perubahan_status_dan_progres_tercatat_tanpa_isi_catatan(): void
    {
        $tiket = $this->lapor();

        $this->actingAs($this->petugas)->post(route('admin.ticket.update', $tiket), [
            'status' => 'Diproses', 'persentase_progress' => 40, 'catatan' => 'Reset '.self::RAHASIA,
        ])->assertSessionHasNoErrors();

        $baris = $this->audit()[1];
        $this->assertSame($this->petugas->id, $baris->user_id);
        $this->assertSame("Tangani tiket IT #{$tiket->id}: Pending → Diproses (0% → 40%)", $baris->aksi);
        $this->assertSame(['tiket_id' => $tiket->id, 'status' => 'Pending', 'persentase_progress' => 0], $this->dekode($baris->data_lama));
        $this->assertSame(['tiket_id' => $tiket->id, 'status' => 'Diproses', 'persentase_progress' => 40, 'ada_catatan' => true], $this->dekode($baris->data_baru));
        $this->assertTanpaTeksBebas();
    }

    public function test_pembatalan_tercatat_tanpa_isi_alasan(): void
    {
        $tiket = $this->lapor();

        $this->actingAs($this->pelapor)->post(route('ticket.batalkan', $tiket), ['alasan' => 'Sudah bisa, '.self::RAHASIA])
            ->assertSessionHasNoErrors();

        $baris = $this->audit()[1];
        $this->assertSame("Batalkan tiket IT #{$tiket->id}", $baris->aksi);
        $this->assertSame(['tiket_id' => $tiket->id, 'status' => 'Pending'], $this->dekode($baris->data_lama));
        $this->assertSame(['tiket_id' => $tiket->id, 'status' => 'Dibatalkan', 'ada_alasan' => true], $this->dekode($baris->data_baru));
        $this->assertTanpaTeksBebas();
    }

    public function test_aksi_yang_ditolak_tidak_tercatat(): void
    {
        $tiket = $this->lapor();
        $tiket->update(['status' => 'Selesai', 'persentase_progress' => 100]);

        // tiket final, validasi gagal, bukan petugas, bukan pemilik
        $this->actingAs($this->petugas)->post(route('admin.ticket.update', $tiket), ['status' => 'Diproses', 'persentase_progress' => 50, 'catatan' => 'x']);
        $this->actingAs($this->pelapor)->post(route('ticket.store'), $this->isianTiket(['modul' => 'Printer']));
        $this->actingAs($this->pelapor())->post(route('ticket.batalkan', $tiket));

        $this->assertCount(1, $this->audit(), 'Hanya pelaporan awal yang tercatat.');
    }
}
