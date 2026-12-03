<?php

namespace App\Services\WhatsApp\Driver;

use App\Services\WhatsApp\HasilKirim;

interface DriverWhatsApp
{
    /**
     * Kirim pesan ke nomor yang sudah dinormalisasi (62...).
     */
    public function kirim(string $nomor, string $pesan): HasilKirim;
}
