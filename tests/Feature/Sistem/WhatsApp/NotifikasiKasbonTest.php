<?php

namespace Tests\Feature\Sistem\WhatsApp;

use App\Models\User;
use App\Models\WhatsappLog;
use App\Services\WhatsApp\Driver\FakeDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Notifikasi kasbon (pengajuan & perubahan status) lewat service WhatsApp baru:
 * tercatat di whatsapp_logs, dialihkan ke nomor uji di mode uji, tanpa HTTP saat nonaktif.
 * Menggantikan KasbonLimitTest::test_notifikasi_whatsapp_terkirim_bila_api_key_dan_no_telp_ada
 * (perilaku lama: token dari pengaturans, kirim langsung ke nomor asli).
 */
class NotifikasiKasbonTest extends KeuanganTestCase
{
    private const NOMOR_KARYAWAN = '081234567890';

    private const NOMOR_UJI = '6289900001111';

    private int $karyawanId;

    private User $pemohon;

    protected function setUp(): void
    {
        parent::setUp();
        [$this->pemohon, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['no_telp' => self::NOMOR_KARYAWAN]);
        $this->buatGaji($this->karyawanId);
    }

    private function modeUjiAktif(): void
    {
        config(['whatsapp.enabled' => true, 'whatsapp.driver' => 'fake', 'whatsapp.test_recipient' => self::NOMOR_UJI]);
    }

    private function ajukan(): TestResponse
    {
        $this->beriMenu(6, 'pinjaman.store');

        return $this->actingAs($this->pemohon)->post(route('pinjaman.store'), [
            'jenis_kasbon' => 'Finance', 'total_pinjaman' => 300000, 'tenor_bulan' => 3, 'alasan_pinjaman' => 'Keperluan mendesak',
        ]);
    }

    /** @return array{0: TestResponse, 1: int} */
    private function tolak(): array
    {
        [$admin] = $this->buatUser(1);
        $id = $this->buatPinjaman($this->karyawanId);

        return [$this->actingAs($admin)->post(route('admin.pinjaman.update', $id), ['status' => 'Ditolak']), $id];
    }

    public function test_pengajuan_dialihkan_ke_nomor_uji_dan_tercatat(): void
    {
        $this->modeUjiAktif();

        $this->ajukan()->assertSessionHasNoErrors();

        $id = DB::table('pinjaman_karyawans')->value('id');
        $this->assertSame([[
            'nomor' => self::NOMOR_UJI,
            'pesan' => "[UJI · tujuan asli 6281*****7890]\nPengajuan kasbon #{$id} sebesar Rp 300.000 berhasil dikirim dan menunggu persetujuan.",
        ]], app(FakeDriver::class)->terkirim);
        $log = WhatsappLog::sole();
        $this->assertSame(['kasbon_diajukan', WhatsappLog::STATUS_TERKIRIM, $this->karyawanId, true], [$log->template, $log->status, $log->karyawan_id, $log->mode_uji]);
    }

    public function test_perubahan_status_dialihkan_ke_nomor_uji_dan_tercatat(): void
    {
        $this->modeUjiAktif();

        [$respons, $id] = $this->tolak();
        $respons->assertSessionHasNoErrors();

        $this->assertSame([[
            'nomor' => self::NOMOR_UJI,
            'pesan' => "[UJI · tujuan asli 6281*****7890]\nStatus pengajuan kasbon #{$id} Anda kini: Ditolak.",
        ]], app(FakeDriver::class)->terkirim);
        $log = WhatsappLog::sole();
        $this->assertSame(['kasbon_status', WhatsappLog::STATUS_TERKIRIM, $this->karyawanId], [$log->template, $log->status, $log->karyawan_id]);
    }

    public function test_pengajuan_saat_nonaktif_tercatat_dilewati_tanpa_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['whatsapp.enabled' => false, 'whatsapp.driver' => 'fonnte', 'whatsapp.fonnte.token' => 'token-uji', 'whatsapp.test_recipient' => self::NOMOR_UJI]);

        $this->ajukan()->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $log = WhatsappLog::sole();
        $this->assertSame(['kasbon_diajukan', WhatsappLog::STATUS_DILEWATI, $this->karyawanId], [$log->template, $log->status, $log->karyawan_id]);
        $this->assertStringContainsString('sebesar Rp 300.000 berhasil dikirim', $log->isi_pesan);
    }

    public function test_perubahan_status_saat_nonaktif_tercatat_dilewati_tanpa_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['whatsapp.enabled' => false, 'whatsapp.driver' => 'fonnte', 'whatsapp.fonnte.token' => 'token-uji', 'whatsapp.test_recipient' => self::NOMOR_UJI]);

        [$respons] = $this->tolak();
        $respons->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $this->assertSame(['kasbon_status', WhatsappLog::STATUS_DILEWATI], [WhatsappLog::sole()->template, WhatsappLog::sole()->status]);
    }

    public function test_token_di_tabel_pengaturans_tidak_lagi_dipakai(): void
    {
        Http::preventStrayRequests();
        Http::fake(['api.fonnte.com/*' => Http::response(['status' => true])]);
        DB::table('pengaturans')->insert(['kunci' => 'fonnte_api_key', 'nilai' => 'token-lama-di-db', 'created_at' => now(), 'updated_at' => now()]);
        config(['whatsapp.enabled' => true, 'whatsapp.driver' => 'fonnte', 'whatsapp.fonnte.token' => null, 'whatsapp.test_recipient' => self::NOMOR_UJI]);

        [$respons] = $this->tolak();
        $respons->assertSessionHasNoErrors();

        Http::assertNothingSent();
        $log = WhatsappLog::sole();
        $this->assertSame(WhatsappLog::STATUS_GAGAL, $log->status);
        $this->assertStringContainsString('FONNTE_TOKEN', $log->respons_ringkas);
    }
}
