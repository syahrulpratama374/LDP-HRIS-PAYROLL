<?php

namespace App\Services\WhatsApp;

/**
 * Normalisasi, validasi, dan penyamaran nomor WhatsApp Indonesia.
 */
class NomorWhatsApp
{
    /**
     * Ubah nomor ke format 62xxxxxxxxxx (hanya angka). Null bila tidak valid.
     * Contoh: "0812-3456-7890", "+62 812 3456 7890", "6281234567890" -> "6281234567890".
     */
    public static function normalisasi(?string $nomor): ?string
    {
        $angka = preg_replace('/\D+/', '', (string) $nomor);

        if (str_starts_with($angka, '0')) {
            $angka = '62'.substr($angka, 1);
        } elseif (str_starts_with($angka, '8')) {
            $angka = '62'.$angka;
        }

        // 62 + 8..13 digit (nomor seluler Indonesia 10-15 digit total)
        return preg_match('/^628\d{7,12}$/', $angka) ? $angka : null;
    }

    /**
     * Samarkan nomor untuk ditampilkan/dicatat: 6281******7890.
     */
    public static function samarkan(?string $nomor): ?string
    {
        $angka = preg_replace('/\D+/', '', (string) $nomor);

        if ($angka === '') {
            return null;
        }

        if (strlen($angka) <= 8) {
            return str_repeat('*', strlen($angka));
        }

        return substr($angka, 0, 4).str_repeat('*', strlen($angka) - 8).substr($angka, -4);
    }
}
