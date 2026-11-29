<?php

/*
|--------------------------------------------------------------------------
| Notifikasi WhatsApp (Fonnte)
|--------------------------------------------------------------------------
|
| Selain APP_ENV=production, semua pesan SELALU dialihkan ke WA_TEST_RECIPIENT
| (mode uji). Bila WA_TEST_RECIPIENT kosong, pesan hanya dicatat (status
| "dilewati") dan tidak dikirim ke mana pun. Aturan ini tidak bisa dimatikan
| lewat env agar nomor karyawan sungguhan tidak pernah dikirimi pesan uji.
|
*/

return [

    // false = pesan hanya dicatat berstatus "dilewati", driver tidak dipanggil
    'enabled' => (bool) env('WA_ENABLED', false),

    // log: tulis ke log Laravel · fonnte: kirim lewat API Fonnte · fake: untuk test
    'driver' => env('WA_DRIVER', 'log'),

    // Nomor tujuan mode uji (format bebas, dinormalisasi ke 62...)
    'test_recipient' => env('WA_TEST_RECIPIENT'),

    // Lama riwayat pengiriman disimpan sebelum dibersihkan otomatis (model:prune)
    'retensi_hari' => (int) env('WA_LOG_RETENSI_HARI', 90),

    'fonnte' => [
        'token' => env('FONNTE_TOKEN'),
        'url' => env('FONNTE_URL', 'https://api.fonnte.com/send'),
        'timeout' => (int) env('WA_TIMEOUT', 10),
    ],

];
