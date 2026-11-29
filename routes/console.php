<?php

use App\Models\WhatsappLog;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// --- JADWAL ROBOT LDP ---
// Menjalankan tugas otomatis setiap malam pukul 00:00
Schedule::command('ldp:daily-automation')->dailyAt('00:00');

// Hapus riwayat WhatsApp yang lebih tua dari config whatsapp.retensi_hari (default 90 hari)
Schedule::command('model:prune', ['--model' => [WhatsappLog::class]])->dailyAt('01:00');
