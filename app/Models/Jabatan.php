<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Jabatan extends Model
{
    use HasFactory;

    /** Kode jabatan jajaran direksi (satu-satunya sumber aturan direksi). */
    public const KODE_DIREKSI = ['CEO', 'MD'];

    protected $fillable = [
        'kode_jabatan',
        'nama_jabatan',
        'tunjangan',
    ];

    protected $casts = [
        'tunjangan' => 'decimal:2',
    ];

    /** Direksi ditentukan dari kode jabatan, bukan kata di nama jabatan. */
    public function isDireksi(): bool
    {
        return in_array(strtoupper((string) $this->kode_jabatan), self::KODE_DIREKSI, true);
    }
}
