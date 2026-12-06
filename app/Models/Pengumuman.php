<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Pengumuman extends Model
{
    use HasFactory;

    protected $table = 'pengumumans';

    public const TIPE_PENTING = 'Penting';

    /** Tipe baku, urut prioritas tampil (SRS 22 K6): Penting selalu paling atas. */
    public const TIPE = [self::TIPE_PENTING, 'Peringatan', 'Info', 'Sukses'];

    /** Peringkat urutan tampil sebuah tipe (tipe tak dikenal paling bawah). */
    public static function peringkatTipe(?string $tipe): int
    {
        $i = array_search($tipe, self::TIPE, true);

        return $i === false ? count(self::TIPE) : $i;
    }

    protected $fillable = [
        'judul', 'konten', 'pembuat_id', 'target_audiens',
        'tgl_mulai', 'tgl_selesai', 'tipe_banner', 'is_aktif',
    ];

    public function pembuat()
    {
        return $this->belongsTo(User::class, 'pembuat_id');
    }
}
