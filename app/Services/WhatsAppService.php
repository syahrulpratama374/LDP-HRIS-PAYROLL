<?php

namespace App\Services;

use App\Models\WhatsappLog;
use App\Services\WhatsApp\WhatsApp;

/**
 * Pembungkus lama, dipertahankan untuk pemanggil yang sudah ada (kasbon).
 * Semua pesan kini lewat App\Services\WhatsApp\WhatsApp: mode uji, log, dan antrean.
 * Token tidak lagi dibaca dari tabel pengaturans; pakai FONNTE_TOKEN di .env.
 */
class WhatsAppService
{
    /**
     * Antrekan pesan dari template TemplatePesan. Tidak mengirim langsung.
     *
     * @param  array<string, scalar|null>  $data
     */
    public static function sendNotification(?string $targetPhone, string $template, array $data = [], ?int $karyawanId = null): bool
    {
        $log = app(WhatsApp::class)->antrekan($targetPhone, $template, $data, $karyawanId);

        return $log->status !== WhatsappLog::STATUS_GAGAL;
    }
}
