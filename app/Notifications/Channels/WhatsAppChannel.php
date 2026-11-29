<?php

namespace App\Notifications\Channels;

use App\Models\User;
use App\Services\WhatsApp\WhatsApp;
use Illuminate\Notifications\Notification;

/**
 * Channel Notification Laravel. Notification cukup mengembalikan WhatsAppChannel::class
 * dari via() dan PesanWhatsApp dari toWhatsApp($notifiable).
 * Nomor diambil dari routeNotificationForWhatsApp() milik notifiable (User: karyawan->no_telp).
 */
class WhatsAppChannel
{
    public function __construct(private WhatsApp $whatsApp) {}

    public function send(object $notifiable, Notification $notification): void
    {
        /** @var PesanWhatsApp $pesan */
        $pesan = $notification->toWhatsApp($notifiable);

        $nomor = method_exists($notifiable, 'routeNotificationFor')
            ? $notifiable->routeNotificationFor('whatsApp', $notification)
            : null;

        $this->whatsApp->antrekan($nomor, $pesan->template, $pesan->data, $notifiable instanceof User ? $notifiable->karyawan?->id : null);
    }
}
