<?php

namespace Tests\Unit;

use App\Services\WhatsApp\NomorWhatsApp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class NomorWhatsAppTest extends TestCase
{
    /** @return array<string, array{?string, ?string}> */
    public static function daftarNomor(): array
    {
        return [
            'diawali 08' => ['081234567890', '6281234567890'],
            'diawali 62' => ['6281234567890', '6281234567890'],
            'diawali +62 dengan spasi dan strip' => ['+62 812-3456-7890', '6281234567890'],
            'diawali 8 tanpa kode negara' => ['81234567890', '6281234567890'],
            'tanda kurung dan titik' => ['(0812) 3456.7890', '6281234567890'],
            'kosong' => ['', null],
            'null' => [null, null],
            'terlalu pendek' => ['0812345', null],
            'terlalu panjang' => ['08123456789012345', null],
            'huruf saja' => ['nomor saya', null],
            'bukan seluler (62 21 ...)' => ['622112345678', null],
        ];
    }

    #[DataProvider('daftarNomor')]
    public function test_normalisasi_nomor(?string $masukan, ?string $harapan): void
    {
        $this->assertSame($harapan, NomorWhatsApp::normalisasi($masukan));
    }

    public function test_samarkan_hanya_menyisakan_empat_digit_depan_dan_belakang(): void
    {
        $this->assertSame('6281*****7890', NomorWhatsApp::samarkan('6281234567890'));
        $this->assertSame('6281*****7890', NomorWhatsApp::samarkan('+62 812-3456-7890'));
        $this->assertSame('*****', NomorWhatsApp::samarkan('12345'));
        $this->assertNull(NomorWhatsApp::samarkan(''));
    }
}
