<?php

namespace App\Services\WhatsApp;

/**
 * Keputusan sebelum mengirim: ke mana pesan dikirim, atau mengapa dilewati/gagal.
 */
final class RencanaKirim
{
    public const KIRIM = 'kirim';

    public const DILEWATI = 'dilewati';

    public const GAGAL = 'gagal';

    public function __construct(
        public readonly string $keputusan,
        public readonly ?string $tujuan,
        public readonly string $pesan,
        public readonly bool $modeUji,
        public readonly ?string $nomorAsliTersamar,
        public readonly ?string $alasan = null,
    ) {}

    public function akanDikirim(): bool
    {
        return $this->keputusan === self::KIRIM;
    }
}
