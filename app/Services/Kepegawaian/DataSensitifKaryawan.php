<?php

namespace App\Services\Kepegawaian;

use App\Models\AuditTrail;
use App\Models\Karyawan;
use App\Models\KeluargaKaryawan;
use App\Models\User;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;

/**
 * Satu sumber aturan tampilan data sensitif karyawan (No. KTP, NPWP, rekening, BPJS, NIK keluarga).
 * Halaman hanya menerima versi tersamar (4 digit terakhir) atau status "kosong"/"tidak terbaca";
 * nilai terenkripsi dan nomor lengkap tidak pernah dikirim lewat props.
 */
class DataSensitifKaryawan
{
    /** Role yang boleh melihat data sensitif semua karyawan: 1 Admin, 2 Direktur, 3 HC, 4 Finance. */
    public const ROLE_LIHAT = [1, 2, 3, 4];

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

    /** Panjang kolom `audit_trails.aksi`. */
    public const PANJANG_MAKS_AKSI = 50;

    /**
     * Satu-satunya aturan siapa yang boleh melihat data sensitif $pemilik (dipakai Gate `lihat-data-sensitif`):
     * role Admin/Direktur/HC/Finance, atau karyawan itu sendiri.
     */
    public static function bolehLihat(User $user, Karyawan $pemilik): bool
    {
        if (in_array((int) $user->role_id, self::ROLE_LIHAT, true)) {
            return true;
        }

        return $user->karyawan !== null && (int) $user->karyawan->id === (int) $pemilik->id;
    }

    /** Label jenis data untuk Audit Trail dan tampilan. */
    public static function label(string $jenis): string
    {
        return $jenis === self::JENIS_NIK_KELUARGA ? 'NIK anggota keluarga' : (self::JENIS[$jenis][2] ?? $jenis);
    }

    /**
     * Nomor lengkap satu jenis data milik $pemilik (NIK keluarga butuh $keluarga milik $pemilik).
     *
     * @return array{status: string, nilai: ?string}
     */
    public static function nilaiLengkap(Karyawan $pemilik, string $jenis, ?KeluargaKaryawan $keluarga = null): array
    {
        if ($jenis === self::JENIS_NIK_KELUARGA) {
            return self::baca($keluarga?->getRawOriginal('nik_keluarga_encrypted'), true);
        }

        [$kolom, $terenkripsi] = self::JENIS[$jenis];

        return self::baca($pemilik->getRawOriginal($kolom), $terenkripsi);
    }

    /** Catat ke Audit Trail bahwa $user membuka nomor lengkap (nomornya sendiri tidak dicatat). */
    public static function catatAkses(User $user, Karyawan $pemilik, string $jenis, ?KeluargaKaryawan $keluarga = null, ?string $ip = null): void
    {
        AuditTrail::create([
            'user_id' => $user->id,
            'modul' => 'Data Sensitif',
            'aksi' => self::teksAksi($pemilik, $jenis, $keluarga),
            'data_lama' => null,
            'data_baru' => json_encode([
                'karyawan_id' => $pemilik->id,
                'nik_internal' => $pemilik->nik_internal,
                'jenis' => $jenis,
                'keluarga_id' => $keluarga?->id,
                'ip' => $ip,
            ]),
            'waktu' => now(),
        ]);
    }

    /**
     * Teks kolom `audit_trails.aksi` (varchar 50; MySQL strict menolak teks lebih panjang).
     * Dipendekkan bertahap hanya bila perlu; pemilik tetap terlacak lewat karyawan_id,
     * nik_internal, dan keluarga_id di `data_baru`.
     */
    public static function teksAksi(Karyawan $pemilik, string $jenis, ?KeluargaKaryawan $keluarga = null): string
    {
        $awal = 'Melihat '.self::label($jenis).' milik ';
        $nama = $keluarga ? $keluarga->nama_anggota : $pemilik->nama_lengkap;
        $milikLengkap = $keluarga ? "{$keluarga->nama_anggota} (keluarga {$pemilik->nama_lengkap})" : $pemilik->nama_lengkap;
        $nik = " ({$pemilik->nik_internal})";

        foreach ([$awal.$milikLengkap.$nik, $awal.$nama.$nik, $awal.$nama] as $calon) {
            if (mb_strlen($calon) <= self::PANJANG_MAKS_AKSI) {
                return $calon;
            }
        }

        return Str::limit($awal.$nama, self::PANJANG_MAKS_AKSI - 1, '…');
    }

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
