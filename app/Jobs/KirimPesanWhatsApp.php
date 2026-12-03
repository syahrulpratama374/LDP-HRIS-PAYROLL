<?php

namespace App\Jobs;

use App\Models\WhatsappLog;
use App\Services\WhatsApp\WhatsApp;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Kirim satu pesan yang sudah dicatat di whatsapp_logs.
 * Payload dienkripsi (berisi nomor tujuan lengkap). Gangguan sementara dicoba ulang.
 */
class KirimPesanWhatsApp implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public int $logId, public string $tujuan) {}

    /**
     * Jeda sebelum percobaan ke-2 dan ke-3 (detik).
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(WhatsApp $whatsApp): void
    {
        $log = WhatsappLog::find($this->logId);

        if (! $log || $log->status !== WhatsappLog::STATUS_ANTRI) {
            return;
        }

        $hasil = $whatsApp->driver()->kirim($this->tujuan, $log->isi_pesan);

        $log->percobaan++;
        $log->respons_ringkas = Str::limit($hasil->respons, 490);

        if ($hasil->berhasil) {
            $log->status = WhatsappLog::STATUS_TERKIRIM;
            $log->dikirim_pada = now();
            $log->save();

            return;
        }

        if (! $hasil->bolehDiulang) {
            $log->status = WhatsappLog::STATUS_GAGAL;
            $log->save();

            return;
        }

        // Tetap "antri"; lempar agar queue mencoba ulang sesuai backoff
        $log->save();

        throw new RuntimeException($hasil->respons);
    }

    /** Dipanggil setelah semua percobaan habis (atau error tak terduga). */
    public function failed(?Throwable $e): void
    {
        $token = (string) config('whatsapp.fonnte.token');
        $pesan = $e?->getMessage() ?: 'Gagal setelah semua percobaan.';

        WhatsappLog::whereKey($this->logId)->update([
            'status' => WhatsappLog::STATUS_GAGAL,
            'respons_ringkas' => Str::limit($token !== '' ? str_replace($token, '***', $pesan) : $pesan, 490),
        ]);
    }
}
