<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Jabatan extends Model
{
    use HasFactory;

    /** Kode jabatan jajaran direksi (satu-satunya sumber aturan direksi). */
    public const KODE_DIREKSI = ['CEO', 'MD'];

    /** Urutan jenjang (makin besar makin tinggi), dipakai eskalasi persetujuan Surat Keluar. */
    public const LEVEL_JENJANG = ['STF' => 1, 'SPV' => 2, 'WKM' => 3, 'MGR' => 4, 'MD' => 5, 'CEO' => 6];

    /** Sebutan singkat jenjang untuk pesan (mis. "departemen tidak memiliki Manager"). */
    public const SEBUTAN_JENJANG = [
        'STF' => 'Staff', 'SPV' => 'Supervisor', 'WKM' => 'Wakil Manager',
        'MGR' => 'Manager', 'MD' => 'Managing Director', 'CEO' => 'CEO',
    ];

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

    /** Level jenjang, atau null bila kode jabatan tidak dikenal. */
    public function levelJenjang(): ?int
    {
        return self::LEVEL_JENJANG[strtoupper((string) $this->kode_jabatan)] ?? null;
    }

    public function sebutan(): string
    {
        return self::SEBUTAN_JENJANG[strtoupper((string) $this->kode_jabatan)] ?? (string) $this->nama_jabatan;
    }
}
