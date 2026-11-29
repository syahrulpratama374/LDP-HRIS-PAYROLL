<?php

namespace App\Services\WhatsApp\Driver;

use App\Services\WhatsApp\HasilKirim;

/**
 * Driver untuk test: menyimpan pesan di memori, bisa diatur agar gagal.
 * Terdaftar sebagai singleton di AppServiceProvider.
 */
class FakeDriver implements DriverWhatsApp
{
    /** @var list<array{nomor: string, pesan: string}> */
    public array $terkirim = [];

    public ?HasilKirim $hasilBerikutnya = null;

    public function kirim(string $nomor, string $pesan): HasilKirim
    {
        $this->terkirim[] = ['nomor' => $nomor, 'pesan' => $pesan];

        return $this->hasilBerikutnya ?? HasilKirim::terkirim('Driver fake: diterima.');
    }
}
