<?php

namespace Tests\Feature\Sistem\WhatsApp;

use App\Jobs\KirimPesanWhatsApp;
use App\Models\WhatsappLog;
use App\Notifications\Channels\PesanWhatsApp;
use App\Notifications\Channels\WhatsAppChannel;
use App\Services\WhatsApp\Driver\FakeDriver;
use App\Services\WhatsApp\HasilKirim;
use App\Services\WhatsApp\WhatsApp;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pencatatan di whatsapp_logs, job antrean (retry/backoff), pembersihan, dan channel Notification.
 */
class AntreanWhatsAppTest extends KeuanganTestCase
{
    private const NOMOR_KARYAWAN = '081234567890';

    private const NOMOR_UJI = '6289900001111';

    private function aktifkan(?string $nomorUji = self::NOMOR_UJI): void
    {
        config(['whatsapp.enabled' => true, 'whatsapp.driver' => 'fake', 'whatsapp.test_recipient' => $nomorUji]);
    }

    private function fake(): FakeDriver
    {
        return app(FakeDriver::class);
    }

    private function kirimUji(): WhatsappLog
    {
        return app(WhatsApp::class)->antrekan(self::NOMOR_KARYAWAN, 'kasbon_status', ['id' => 5, 'status' => 'Approved']);
    }

    public function test_mode_uji_mengirim_ke_nomor_uji_dan_mencatat_nomor_asli_tersamar(): void
    {
        $this->aktifkan();

        $log = $this->kirimUji();

        $this->assertSame(WhatsappLog::STATUS_TERKIRIM, $log->status);
        $this->assertSame([[
            'nomor' => self::NOMOR_UJI,
            'pesan' => "[UJI · tujuan asli 6281*****7890]\nStatus pengajuan kasbon #5 Anda kini: Approved.",
        ]], $this->fake()->terkirim);
        $this->assertSame('6281*****7890', $log->nomor_tersamar);
        $this->assertSame('kasbon_status', $log->template);
        $this->assertTrue($log->mode_uji);
        $this->assertSame(1, $log->percobaan);
        $this->assertNotNull($log->dikirim_pada);
    }

    public function test_isi_pesan_terenkripsi_di_database_dan_nomor_lengkap_tidak_tersimpan(): void
    {
        $this->aktifkan();

        $log = $this->kirimUji();
        $baris = (array) DB::table('whatsapp_logs')->where('id', $log->id)->first();

        $this->assertStringNotContainsString('kasbon', $baris['isi_pesan']);
        $this->assertStringContainsString('kasbon #5', $log->isi_pesan);
        foreach ($baris as $nilai) {
            $this->assertStringNotContainsString('81234567890', (string) $nilai);
            $this->assertStringNotContainsString('89900001111', (string) $nilai);
        }
    }

    public function test_nomor_uji_kosong_dicatat_dilewati_tanpa_job(): void
    {
        $this->aktifkan(null);
        Queue::fake([KirimPesanWhatsApp::class]);

        $log = $this->kirimUji();

        $this->assertSame(WhatsappLog::STATUS_DILEWATI, $log->status);
        $this->assertStringContainsString('WA_TEST_RECIPIENT', $log->respons_ringkas);
        Queue::assertNotPushed(KirimPesanWhatsApp::class);
    }

    public function test_nonaktif_dicatat_dilewati_tanpa_job(): void
    {
        $this->aktifkan();
        config(['whatsapp.enabled' => false]);
        Queue::fake([KirimPesanWhatsApp::class]);

        $log = $this->kirimUji();

        $this->assertSame(WhatsappLog::STATUS_DILEWATI, $log->status);
        Queue::assertNotPushed(KirimPesanWhatsApp::class);
    }

    public function test_job_diantrekan_dengan_tujuan_akhir(): void
    {
        $this->aktifkan();
        Queue::fake([KirimPesanWhatsApp::class]);

        $log = $this->kirimUji();

        $this->assertSame(WhatsappLog::STATUS_ANTRI, $log->status);
        Queue::assertPushed(KirimPesanWhatsApp::class, fn (KirimPesanWhatsApp $job) => $job->logId === $log->id && $job->tujuan === self::NOMOR_UJI);
    }

    private function jalankanWorker(): void
    {
        $this->artisan('queue:work', ['connection' => 'database', '--once' => true, '--stop-when-empty' => true])->assertExitCode(0);
    }

    public function test_gangguan_sementara_dicoba_ulang_dengan_backoff_lalu_gagal(): void
    {
        config(['queue.default' => 'database']);
        $this->aktifkan();
        $this->fake()->hasilBerikutnya = HasilKirim::gagal('HTTP 500 dari Fonnte.', true);
        $this->freezeTime();

        $log = $this->kirimUji();
        $payload = DB::table('jobs')->value('payload');
        $this->assertStringNotContainsString(self::NOMOR_UJI, $payload, 'Payload job harus terenkripsi');

        $this->jalankanWorker();
        $this->assertSame([WhatsappLog::STATUS_ANTRI, 1], [$log->fresh()->status, $log->fresh()->percobaan]);
        $this->assertEquals(now()->addSeconds(60)->getTimestamp(), DB::table('jobs')->value('available_at'));

        $this->travel(61)->seconds();
        $this->jalankanWorker();
        $this->assertSame(2, $log->fresh()->percobaan);
        $this->assertEquals(now()->addSeconds(300)->getTimestamp(), DB::table('jobs')->value('available_at'));

        $this->travel(301)->seconds();
        $this->jalankanWorker();

        $akhir = $log->fresh();
        $this->assertSame([WhatsappLog::STATUS_GAGAL, 3], [$akhir->status, $akhir->percobaan]);
        $this->assertStringContainsString('HTTP 500', $akhir->respons_ringkas);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(1, DB::table('failed_jobs')->count());
        $this->assertCount(3, $this->fake()->terkirim);
    }

    public function test_penolakan_permanen_langsung_gagal_tanpa_dicoba_ulang(): void
    {
        config(['queue.default' => 'database']);
        $this->aktifkan();
        $this->fake()->hasilBerikutnya = HasilKirim::gagal('Ditolak Fonnte: invalid token');

        $log = $this->kirimUji();
        $this->jalankanWorker();

        $this->assertSame([WhatsappLog::STATUS_GAGAL, 1], [$log->fresh()->status, $log->fresh()->percobaan]);
        $this->assertSame('Ditolak Fonnte: invalid token', $log->fresh()->respons_ringkas);
        $this->assertSame(0, DB::table('jobs')->count());
        $this->assertSame(0, DB::table('failed_jobs')->count());
    }

    public function test_log_lebih_tua_dari_retensi_dibersihkan(): void
    {
        config(['whatsapp.retensi_hari' => 30]);
        $lama = WhatsappLog::factory()->create(['created_at' => now()->subDays(31)]);
        $baru = WhatsappLog::factory()->create(['created_at' => now()->subDays(29)]);

        $this->artisan('model:prune', ['--model' => [WhatsappLog::class]])->assertExitCode(0);

        $this->assertModelMissing($lama);
        $this->assertModelExists($baru);
    }

    public function test_notify_lewat_channel_memakai_nomor_karyawan_user(): void
    {
        $this->aktifkan();
        [$user, $karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $karyawanId)->update(['no_telp' => self::NOMOR_KARYAWAN]);

        $user->notify(new class extends Notification
        {
            public function via(object $notifiable): array
            {
                return [WhatsAppChannel::class];
            }

            public function toWhatsApp(object $notifiable): PesanWhatsApp
            {
                return new PesanWhatsApp('kasbon_status', ['id' => 9, 'status' => 'Rejected']);
            }
        });

        $log = WhatsappLog::sole();
        $this->assertSame($karyawanId, $log->karyawan_id);
        $this->assertSame('6281*****7890', $log->nomor_tersamar);
        $this->assertSame(WhatsappLog::STATUS_TERKIRIM, $log->status);
        $this->assertStringEndsWith('kasbon #9 Anda kini: Rejected.', $this->fake()->terkirim[0]['pesan']);
    }
}
