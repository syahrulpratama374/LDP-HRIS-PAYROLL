<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class LampiranSuratKeluar extends Model
{
    use HasFactory;

    /** Disk privat (storage/app/private) tempat lampiran disimpan; dibuka lewat route keluar.lampiran. */
    public const DISK = 'local';

    protected $fillable = [
        'surat_keluar_id',
        'nama_file_asli',
        'file_path',
        'file_type',
        'file_size',
    ];

    /** Path lampiran tidak pernah dikirim ke browser. */
    protected $hidden = ['file_path'];

    public function suratKeluar()
    {
        return $this->belongsTo(SuratKeluar::class, 'surat_keluar_id');
    }

    /** Path acak untuk lampiran baru, mis. persuratan/lampiran/2026/12/<uuid>.pdf. */
    public static function pathBaru(string $ekstensi): string
    {
        return 'persuratan/lampiran/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ekstensi;
    }
}
