<?php

namespace Database\Seeders;

use App\Models\MasterPotonganAbsensi;
use Illuminate\Database\Seeder;

/**
 * Aturan awal Master Potongan Absensi: semua NONAKTIF (perusahaan belum menerapkan potongan absensi,
 * Pak Hakim 3 Des 2026). Nilai awal mendekati logika lama (Alpha = gaji pokok / 22 per hari,
 * Terlambat = Rp 50.000 per hari); pembagi kini hari kalender. firstOrCreate: aturan yang sudah
 * diubah HC tidak pernah ditimpa.
 */
class MasterPotonganAbsensiSeeder extends Seeder
{
    public function run(): void
    {
        $aturan = [
            'Alpha' => [
                'is_aktif' => false, 'metode' => 'persentase', 'satuan' => 'per_hari', 'nilai' => 100,
                'dasar_persentase' => 'gaji_tetap', 'hitung_terlambat_dari' => null, 'batas_maks_bulanan' => null,
                'keterangan' => 'Nilai awal: 100% gaji harian per hari Alpha. Nonaktif sampai ditetapkan HC.',
            ],
            'Terlambat' => [
                'is_aktif' => false, 'metode' => 'nominal', 'satuan' => 'per_hari', 'nilai' => 50000,
                'dasar_persentase' => null, 'hitung_terlambat_dari' => 'batas_toleransi', 'batas_maks_bulanan' => null,
                'keterangan' => 'Nilai awal: Rp 50.000 per hari terlambat (denda lama). Nonaktif sampai ditetapkan HC.',
            ],
        ];

        foreach ($aturan as $status => $nilai) {
            MasterPotonganAbsensi::firstOrCreate(['status_kehadiran' => $status], $nilai);
        }
    }
}
