<?php

namespace App\Services\Kepegawaian;

use App\Models\Karyawan;
use App\Models\KeluargaKaryawan;
use Illuminate\Support\Facades\Crypt;

/**
 * Satu sumber aturan tampilan data sensitif karyawan (No. KTP, NPWP, rekening, BPJS, NIK keluarga).
 * Halaman hanya menerima versi tersamar (4 digit terakhir) atau status "kosong"/"tidak terbaca";
 * nilai terenkripsi dan nomor lengkap tidak pernah dikirim lewat props.
 */
class DataSensitifKaryawan
{
    public const STATUS_ADA = 'ada';

    public const STATUS_KOSONG = 'kosong';

    public const STATUS_TIDAK_TERBACA = 'tidak_terbaca';

    /**
     * Jenis data sensitif milik karyawan: jenis => [kolom, terenkripsi?, label].
     *
     * @var array<string, array{0: string, 1: bool, 2: string}>
     */
    public const JENIS = [
        'no_ktp' => ['no_ktp_encrypted', true, 'No. KTP'],
        'npwp' => ['npwp_encrypted', true, 'NPWP'],
        'no_rek_bca' => ['no_rek_bca_encrypted', true, 'No. Rekening BCA'],
        'no_bpjs_kesehatan' => ['no_bpjs_kesehatan', false, 'No. BPJS Kesehatan'],
        'no_bpjs_ketenagakerjaan' => ['no_bpjs_ketenagakerjaan', false, 'No. BPJS Ketenagakerjaan'],
    ];

    public const JENIS_NIK_KELUARGA = 'nik_keluarga';

    /**
     * Baca nilai tersimpan apa adanya (kolom terenkripsi didekripsi dengan aman).
     *
     * @return array{status: string, nilai: ?string}
     */
    public static function baca(?string $tersimpan, bool $terenkripsi): array
    {
        if ($tersimpan === null || trim($tersimpan) === '') {
            return ['status' => self::STATUS_KOSONG, 'nilai' => null];
        }

        if (! $terenkripsi) {
            return ['status' => self::STATUS_ADA, 'nilai' => trim($tersimpan)];
        }

        try {
            $polos = trim(Crypt::decryptString($tersimpan));
        } catch (\Throwable) {
            return ['status' => self::STATUS_TIDAK_TERBACA, 'nilai' => null];
        }

        return $polos === ''
            ? ['status' => self::STATUS_KOSONG, 'nilai' => null]
            : ['status' => self::STATUS_ADA, 'nilai' => $polos];
    }

    /** Samarkan: hanya 4 karakter terakhir yang terlihat, panjang dipertahankan (min. 4 bintang). */
    public static function samarkan(string $polos): string
    {
        $akhir = mb_substr($polos, -4);

        return str_repeat('*', max(mb_strlen($polos) - 4, 4)).$akhir;
    }

    /**
     * Versi aman untuk dikirim ke halaman.
     *
     * @return array{status: string, tersamar: ?string}
     */
    public static function tersamar(?string $tersimpan, bool $terenkripsi): array
    {
        $hasil = self::baca($tersimpan, $terenkripsi);

        return [
            'status' => $hasil['status'],
            'tersamar' => $hasil['nilai'] === null ? null : self::samarkan($hasil['nilai']),
        ];
    }

    /**
     * Ringkasan tersamar seluruh data sensitif karyawan + NIK tiap anggota keluarga (key = id keluarga).
     *
     * @return array<string, mixed>
     */
    public static function ringkasan(Karyawan $karyawan): array
    {
        $hasil = [];
        foreach (self::JENIS as $jenis => [$kolom, $terenkripsi]) {
            $hasil[$jenis] = self::tersamar($karyawan->getRawOriginal($kolom), $terenkripsi);
        }

        $hasil['keluarga'] = $karyawan->keluargas
            ->mapWithKeys(fn (KeluargaKaryawan $k) => [
                $k->id => self::tersamar($k->getRawOriginal('nik_keluarga_encrypted'), true),
            ])
            ->all();

        return $hasil;
    }
}
