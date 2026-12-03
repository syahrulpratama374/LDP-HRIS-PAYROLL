<?php

namespace App\Services\WhatsApp\Driver;

use App\Services\WhatsApp\HasilKirim;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * Kirim lewat API Fonnte (POST form: target, message; header Authorization: token).
 * Fonnte bisa membalas HTTP 200 dengan {"status": false, "reason": "..."}; itu dihitung gagal.
 */
class FonnteDriver implements DriverWhatsApp
{
    public function kirim(string $nomor, string $pesan): HasilKirim
    {
        $token = (string) config('whatsapp.fonnte.token');

        if ($token === '') {
            return HasilKirim::gagal('Token Fonnte (FONNTE_TOKEN) belum diisi.');
        }

        try {
            $respons = Http::withHeaders(['Authorization' => $token])
                ->asForm()
                ->acceptJson()
                ->timeout(config('whatsapp.fonnte.timeout', 10))
                ->post(config('whatsapp.fonnte.url'), [
                    'target' => $nomor,
                    'message' => $pesan,
                    'countryCode' => '62',
                ]);
        } catch (ConnectionException) {
            return HasilKirim::gagal('Tidak dapat terhubung ke Fonnte (timeout atau jaringan).', true);
        }

        $alasan = $this->ringkas((string) ($respons->json('reason') ?? $respons->json('detail') ?? ''), $token);

        // Gangguan sementara: layak dicoba ulang
        if ($respons->serverError() || $respons->status() === 429) {
            return HasilKirim::gagal(trim("HTTP {$respons->status()} dari Fonnte. {$alasan}"), true);
        }

        if ($respons->failed()) {
            return HasilKirim::gagal(trim("HTTP {$respons->status()} dari Fonnte. {$alasan}"));
        }

        if ($respons->json('status') !== true) {
            return HasilKirim::gagal('Ditolak Fonnte: '.($alasan !== '' ? $alasan : 'tanpa alasan.'));
        }

        // Balasan Fonnte memuat nomor tujuan; yang dicatat hanya id pesan dan detail
        $idPesan = implode(',', (array) $respons->json('id', []));

        return HasilKirim::terkirim(trim("Diterima Fonnte. {$alasan}".($idPesan !== '' ? " id: {$idPesan}" : '')));
    }

    /** Potong teks dan pastikan token tidak ikut tercatat. */
    private function ringkas(string $teks, string $token): string
    {
        return Str::limit(str_replace($token, '***', $teks), 300);
    }
}
