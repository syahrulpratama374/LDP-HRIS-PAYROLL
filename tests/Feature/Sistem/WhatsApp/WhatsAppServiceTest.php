<?php

namespace Tests\Feature\Sistem\WhatsApp;

use App\Services\WhatsApp\Driver\LogDriver;
use App\Services\WhatsApp\RencanaKirim;
use App\Services\WhatsApp\TemplatePesan;
use App\Services\WhatsApp\WhatsApp;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use Tests\TestCase;

/**
 * Penentuan tujuan (mode uji) dan driver log.
 */
class WhatsAppServiceTest extends TestCase
{
    private const NOMOR_KARYAWAN = '081234567890';

    private const NOMOR_UJI = '6289900001111';

    private function aktifkan(?string $nomorUji = self::NOMOR_UJI): WhatsApp
    {
        config(['whatsapp.enabled' => true, 'whatsapp.driver' => 'fake', 'whatsapp.test_recipient' => $nomorUji]);

        return app(WhatsApp::class);
    }

    public function test_mode_uji_mengalihkan_pesan_ke_nomor_uji_dan_memberi_penanda(): void
    {
        $rencana = $this->aktifkan()->rencanakan(self::NOMOR_KARYAWAN, 'Halo');

        $this->assertTrue($rencana->akanDikirim());
        $this->assertTrue($rencana->modeUji);
        $this->assertSame(self::NOMOR_UJI, $rencana->tujuan);
        $this->assertSame("[UJI · tujuan asli 6281*****7890]\nHalo", $rencana->pesan);
    }

    public function test_mode_uji_tetap_mengalihkan_walau_nomor_asli_tidak_valid(): void
    {
        $rencana = $this->aktifkan()->rencanakan('abc', 'Halo');

        $this->assertSame(self::NOMOR_UJI, $rencana->tujuan);
    }

    public function test_mode_uji_tanpa_nomor_uji_melewati_pesan(): void
    {
        $rencana = $this->aktifkan(null)->rencanakan(self::NOMOR_KARYAWAN, 'Halo');

        $this->assertSame(RencanaKirim::DILEWATI, $rencana->keputusan);
        $this->assertNull($rencana->tujuan);
        $this->assertStringContainsString('WA_TEST_RECIPIENT', $rencana->alasan);
    }

    public function test_nonaktif_melewati_pesan_walau_nomor_uji_terisi(): void
    {
        $this->aktifkan();
        config(['whatsapp.enabled' => false]);

        $rencana = app(WhatsApp::class)->rencanakan(self::NOMOR_KARYAWAN, 'Halo');

        $this->assertSame(RencanaKirim::DILEWATI, $rencana->keputusan);
        $this->assertStringContainsString('WA_ENABLED', $rencana->alasan);
    }

    public function test_production_mengirim_ke_nomor_asli_tanpa_penanda(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $rencana = $this->aktifkan()->rencanakan(self::NOMOR_KARYAWAN, 'Halo');

        $this->assertFalse($rencana->modeUji);
        $this->assertSame('6281234567890', $rencana->tujuan);
        $this->assertSame('Halo', $rencana->pesan);
    }

    public function test_production_menolak_nomor_tidak_valid(): void
    {
        $this->app->detectEnvironment(fn () => 'production');

        $rencana = $this->aktifkan()->rencanakan('12', 'Halo');

        $this->assertSame(RencanaKirim::GAGAL, $rencana->keputusan);
    }

    public function test_driver_log_tidak_mengirim_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['whatsapp.driver' => 'log']);

        $driver = app(WhatsApp::class)->driver();
        $hasil = $driver->kirim('6281234567890', 'Halo');

        $this->assertInstanceOf(LogDriver::class, $driver);
        $this->assertTrue($hasil->berhasil);
        Http::assertNothingSent();
    }

    public function test_driver_tidak_dikenal_ditolak(): void
    {
        config(['whatsapp.driver' => 'sms']);

        $this->expectException(InvalidArgumentException::class);
        app(WhatsApp::class)->driver();
    }

    public function test_template_mengisi_placeholder_dan_menolak_kunci_tidak_dikenal(): void
    {
        $this->assertSame(
            'Status pengajuan kasbon #7 Anda kini: Approved.',
            TemplatePesan::isi('kasbon_status', ['id' => 7, 'status' => 'Approved'])
        );

        $this->expectException(InvalidArgumentException::class);
        TemplatePesan::isi('tidak_ada');
    }
}
