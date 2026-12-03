<?php

namespace App\Services\WhatsApp\Driver;

use App\Services\WhatsApp\HasilKirim;
use App\Services\WhatsApp\NomorWhatsApp;
use Illuminate\Support\Facades\Log;

/**
 * Tidak mengirim apa pun; hanya menulis ke log Laravel (nomor disamarkan).
 */
class LogDriver implements DriverWhatsApp
{
    public function kirim(string $nomor, string $pesan): HasilKirim
    {
        Log::info('[WhatsApp:log] Pesan tidak dikirim (driver log).', [
            'tujuan' => NomorWhatsApp::samarkan($nomor),
            'panjang_pesan' => mb_strlen($pesan),
        ]);

        return HasilKirim::terkirim('Driver log: pesan hanya dicatat, tidak dikirim.');
    }
}
