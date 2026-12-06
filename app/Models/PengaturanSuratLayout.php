<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class PengaturanSuratLayout extends Model
{
    protected $fillable = [
        'tahun_periode', 'nama_perusahaan', 'slogan', 'alamat',
        'telepon', 'email', 'website', 'kota_surat', 'logo_header_path',
        'watermark_path', 'logo_iso_paths', 'banner_footer_path', 'latar_kop_path', 'is_active',
    ];

    protected $casts = [
        'logo_iso_paths' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Kop perusahaan untuk halaman publik (verifikasi surat, scan aset): nama, slogan, dan URL logo
     * dari layout aktif. Logo hanya dikirim bila berkasnya ada.
     *
     * @return array{nama: ?string, slogan: ?string, logo: ?string}
     */
    public static function kopHalamanPublik(): array
    {
        $layout = static::where('is_active', true)->first();
        $logo = $layout?->logo_header_path;

        return [
            'nama' => $layout?->nama_perusahaan,
            'slogan' => $layout?->slogan,
            'logo' => $logo && Storage::disk('public')->exists($logo) ? Storage::disk('public')->url($logo) : null,
        ];
    }
}
