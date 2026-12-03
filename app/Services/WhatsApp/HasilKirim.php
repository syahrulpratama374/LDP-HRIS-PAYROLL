<?php

namespace App\Services\WhatsApp;

/**
 * Hasil satu kali pemanggilan driver.
 */
final class HasilKirim
{
    private function __construct(
        public readonly bool $berhasil,
        public readonly string $respons,
        public readonly bool $bolehDiulang,
    ) {}

    public static function terkirim(string $respons): self
    {
        return new self(true, $respons, false);
    }

    /**
     * @param  bool  $bolehDiulang  true untuk gangguan sementara (timeout, 5xx, 429)
     */
    public static function gagal(string $respons, bool $bolehDiulang = false): self
    {
        return new self(false, $respons, $bolehDiulang);
    }
}
