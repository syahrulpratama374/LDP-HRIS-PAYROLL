<?php

namespace App\Services\Kepegawaian;

/**
 * Satu aturan membaca teks koordinat "lintang, bujur" (derajat desimal) untuk presensi dan Parameter Sistem.
 * Spasi di sekitar angka dan koma diizinkan; lintang -90..90, bujur -180..180.
 */
final class Koordinat
{
    private const POLA = '/^\s*(-?\d{1,3}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/';

    /**
     * Koordinat yang terbaca, atau null bila format/rentangnya tidak sah.
     *
     * @return array{lintang: float, bujur: float}|null
     */
    public static function baca(?string $teks): ?array
    {
        if ($teks === null || ! preg_match(self::POLA, $teks, $cocok)) {
            return null;
        }

        $lintang = (float) $cocok[1];
        $bujur = (float) $cocok[2];

        if (abs($lintang) > 90 || abs($bujur) > 180) {
            return null;
        }

        return ['lintang' => $lintang, 'bujur' => $bujur];
    }
}
