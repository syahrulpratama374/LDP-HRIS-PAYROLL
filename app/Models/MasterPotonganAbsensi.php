<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * Aturan potongan gaji per status kehadiran (Master Potongan Absensi). Diatur HC; NONAKTIF = tidak memotong.
 * Perhitungan: App\Services\Payroll\PotonganAbsensiCalculator.
 */
class MasterPotonganAbsensi extends Model
{
    protected $table = 'master_potongan_absensis';

    /** Status kehadiran yang bisa diberi aturan (nilai dari kolom absensis.status). */
    public const STATUS = ['Alpha', 'Terlambat'];

    /** Status yang punya ukuran menit (boleh satuan per_jam / per_menit dan memilih titik hitung). */
    public const STATUS_BERMENIT = ['Terlambat'];

    public const METODE = ['nominal' => 'Nominal tetap (Rp)', 'persentase' => 'Persentase (%)'];

    public const SATUAN = ['per_hari' => 'Per hari / kejadian', 'per_jam' => 'Per jam (dibulatkan ke atas)', 'per_menit' => 'Per menit'];

    public const DASAR_PERSENTASE = ['gaji_tetap' => 'Gaji Tetap', 'gaji_tetap_plus_ttt' => 'Gaji Tetap + Tunjangan Tidak Tetap'];

    public const HITUNG_TERLAMBAT_DARI = ['batas_toleransi' => 'Sesudah batas toleransi', 'jam_masuk' => 'Dari jam masuk'];

    protected $fillable = [
        'status_kehadiran', 'is_aktif', 'metode', 'satuan', 'nilai', 'dasar_persentase',
        'hitung_terlambat_dari', 'batas_maks_bulanan', 'keterangan',
    ];

    protected $casts = [
        'is_aktif' => 'boolean',
        'nilai' => 'float',
        'batas_maks_bulanan' => 'float',
    ];

    public static function statusBermenit(string $status): bool
    {
        return in_array($status, self::STATUS_BERMENIT, true);
    }
}
