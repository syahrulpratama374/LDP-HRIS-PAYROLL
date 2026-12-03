<?php

namespace App\Services\WhatsApp;

use InvalidArgumentException;

/**
 * Satu-satunya tempat isi pesan WhatsApp. Placeholder ditulis :nama.
 */
class TemplatePesan
{
    /** @var array<string, array{judul: string, isi: string}> */
    public const DAFTAR = [
        'uji_coba' => [
            'judul' => 'Pesan uji',
            'isi' => "Pesan uji dari :aplikasi (:waktu).\nJika pesan ini sampai, notifikasi WhatsApp sudah berfungsi.",
        ],
        'kasbon_diajukan' => [
            'judul' => 'Kasbon diajukan',
            'isi' => 'Pengajuan kasbon #:id sebesar Rp :nominal berhasil dikirim dan menunggu persetujuan.',
        ],
        'kasbon_status' => [
            'judul' => 'Status kasbon berubah',
            'isi' => 'Status pengajuan kasbon #:id Anda kini: :status.',
        ],
    ];

    /**
     * Isi template dengan data.
     *
     * @param  array<string, scalar|null>  $data
     */
    public static function isi(string $kunci, array $data = []): string
    {
        if (! array_key_exists($kunci, self::DAFTAR)) {
            throw new InvalidArgumentException("Template WhatsApp '{$kunci}' tidak dikenal.");
        }

        $pengganti = [];
        foreach ($data as $nama => $nilai) {
            $pengganti[':'.$nama] = (string) $nilai;
        }

        return strtr(self::DAFTAR[$kunci]['isi'], $pengganti);
    }

    /**
     * Pilihan template untuk filter riwayat: [kunci => judul].
     *
     * @return array<string, string>
     */
    public static function pilihan(): array
    {
        return array_map(fn (array $t): string => $t['judul'], self::DAFTAR);
    }
}
