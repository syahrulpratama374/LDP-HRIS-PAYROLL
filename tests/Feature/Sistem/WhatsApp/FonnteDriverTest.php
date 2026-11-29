<?php

namespace Tests\Feature\Sistem\WhatsApp;

use App\Services\WhatsApp\Driver\FonnteDriver;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class FonnteDriverTest extends TestCase
{
    private const URL = 'https://api.fonnte.com/send';

    private const TOKEN = 'token-rahasia-uji';

    protected function setUp(): void
    {
        parent::setUp();
        config(['whatsapp.fonnte.token' => self::TOKEN, 'whatsapp.fonnte.url' => self::URL]);
        Http::preventStrayRequests();
    }

    public function test_mengirim_form_target_message_dengan_header_authorization(): void
    {
        Http::fake([self::URL => Http::response(['status' => true, 'detail' => 'success! message in queue', 'id' => ['80367170'], 'target' => ['6281234567890']])]);

        $hasil = app(FonnteDriver::class)->kirim('6281234567890', 'Halo karyawan');

        Http::assertSent(fn (Request $r) => $r->url() === self::URL
            && $r->method() === 'POST'
            && $r->hasHeader('Authorization', self::TOKEN)
            && $r->isForm()
            && $r['target'] === '6281234567890'
            && $r['message'] === 'Halo karyawan');
        $this->assertTrue($hasil->berhasil);
        $this->assertStringContainsString('80367170', $hasil->respons);
        $this->assertStringNotContainsString('6281234567890', $hasil->respons);
    }

    /** @return array<string, array{int, array<string, mixed>, bool, string}> */
    public static function responsGagal(): array
    {
        return [
            'HTTP 200 status false' => [200, ['status' => false, 'reason' => 'invalid token'], false, 'invalid token'],
            'HTTP 400' => [400, ['status' => false, 'reason' => 'target invalid'], false, 'HTTP 400'],
            'HTTP 500' => [500, [], true, 'HTTP 500'],
            'HTTP 429' => [429, ['reason' => 'rate limit'], true, 'HTTP 429'],
        ];
    }

    #[DataProvider('responsGagal')]
    public function test_respons_gagal_dikenali(int $kode, array $isi, bool $bolehDiulang, string $potongan): void
    {
        Http::fake([self::URL => Http::response($isi, $kode)]);

        $hasil = app(FonnteDriver::class)->kirim('6281234567890', 'Halo');

        $this->assertFalse($hasil->berhasil);
        $this->assertSame($bolehDiulang, $hasil->bolehDiulang);
        $this->assertStringContainsString($potongan, $hasil->respons);
    }

    public function test_timeout_dianggap_gangguan_sementara(): void
    {
        Http::fake([self::URL => fn () => throw new ConnectionException('cURL error 28: timed out')]);

        $hasil = app(FonnteDriver::class)->kirim('6281234567890', 'Halo');

        $this->assertFalse($hasil->berhasil);
        $this->assertTrue($hasil->bolehDiulang);
    }

    public function test_token_yang_dipantulkan_fonnte_tidak_ikut_tercatat(): void
    {
        Http::fake([self::URL => Http::response(['status' => false, 'reason' => 'token '.self::TOKEN.' invalid'])]);

        $hasil = app(FonnteDriver::class)->kirim('6281234567890', 'Halo');

        $this->assertStringNotContainsString(self::TOKEN, $hasil->respons);
    }

    public function test_token_kosong_gagal_tanpa_http(): void
    {
        config(['whatsapp.fonnte.token' => null]);
        Http::fake();

        $hasil = app(FonnteDriver::class)->kirim('6281234567890', 'Halo');

        $this->assertFalse($hasil->berhasil);
        $this->assertFalse($hasil->bolehDiulang);
        Http::assertNothingSent();
    }
}
