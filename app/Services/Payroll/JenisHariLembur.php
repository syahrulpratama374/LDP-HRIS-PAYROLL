<?php

namespace App\Services\Payroll;

use App\Models\HariLibur;
use App\Models\JadwalShiftKaryawan;
use App\Models\Karyawan;
use App\Models\Pengaturan;
use Carbon\Carbon;

/**
 * Jenis hari lembur untuk tarif tetap perusahaan (Q9, Q10):
 * 1. tanggal di daftar hari libur bertanda Idul Fitri → idul_fitri;
 * 2. tanggal di daftar hari libur lainnya (libur nasional, cuti bersama) → libur;
 * 3. karyawan departemen shift: tanpa jadwal roster di tanggal itu (istirahat mingguan) → libur, ada jadwal → hari_kerja;
 * 4. karyawan reguler: di luar hari kerja (pengaturan hari_kerja_reguler: Senin–Jumat / Senin–Sabtu) → libur.
 */
class JenisHariLembur
{
    public const HARI_KERJA = 'hari_kerja';

    public const LIBUR = 'libur';

    public const IDUL_FITRI = 'idul_fitri';

    public const LABEL = [
        self::HARI_KERJA => 'Hari kerja',
        self::LIBUR => 'Libur / istirahat mingguan / cuti bersama',
        self::IDUL_FITRI => 'Hari Raya Idul Fitri',
    ];

    public function tentukan(Karyawan $karyawan, mixed $tanggal): string
    {
        $tgl = Carbon::parse($tanggal)->startOfDay();

        $libur = HariLibur::whereDate('tanggal', $tgl->toDateString())->first();
        if ($libur) {
            return $libur->is_idul_fitri ? self::IDUL_FITRI : self::LIBUR;
        }

        if ($karyawan->departemen?->is_wajib_logbook) {
            $terjadwal = JadwalShiftKaryawan::where('karyawan_id', $karyawan->id)
                ->whereDate('tanggal', $tgl->toDateString())->exists();

            return $terjadwal ? self::HARI_KERJA : self::LIBUR;
        }

        $hariKerjaTerakhir = Pengaturan::teks('hari_kerja_reguler', 'senin_jumat') === 'senin_sabtu' ? 6 : 5;

        return $tgl->dayOfWeekIso <= $hariKerjaTerakhir ? self::HARI_KERJA : self::LIBUR;
    }
}
