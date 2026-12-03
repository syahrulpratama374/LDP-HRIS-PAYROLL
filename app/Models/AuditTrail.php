<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AuditTrail extends Model
{
    use HasFactory;

    /** Panjang kolom `aksi` (varchar 255 sejak 2026-12-02; MySQL strict menolak teks lebih panjang). */
    public const PANJANG_MAKS_AKSI = 255;

    protected $fillable = [
        'user_id',
        'modul',
        'aksi',
        'data_lama',
        'data_baru',
        'waktu',
    ];

    // TAMBAHKAN RELASI INI: Agar Controller mengenali siapa 'user'
    public function user()
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Pengaman: teks `aksi` yang lebih panjang dari kolomnya dipotong dengan akhiran "…". */
    public static function potongAksi(string $aksi): string
    {
        if (mb_strlen($aksi) <= self::PANJANG_MAKS_AKSI) {
            return $aksi;
        }

        return rtrim(mb_substr($aksi, 0, self::PANJANG_MAKS_AKSI - 1)).'…';
    }
}
