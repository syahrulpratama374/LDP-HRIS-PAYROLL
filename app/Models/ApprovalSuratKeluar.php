<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ApprovalSuratKeluar extends Model
{
    /** Disk privat (storage/app/private) tempat gambar tanda tangan disimpan; dibuka lewat route keluar.ttd. */
    public const DISK_TTD = 'local';

    protected $fillable = [
        'surat_keluar_id',
        'urutan_langkah',
        'jabatan_id',
        'user_id_aktual',
        'label_ttd',
        'status',
        'waktu_approval',
        'catatan',
        'jenis_ttd',
        'ttd_image_path',
    ];

    /** Path gambar tanda tangan tidak pernah dikirim ke browser. */
    protected $hidden = ['ttd_image_path'];

    public function suratKeluar()
    {
        return $this->belongsTo(SuratKeluar::class, 'surat_keluar_id');
    }

    public function jabatan()
    {
        return $this->belongsTo(Jabatan::class, 'jabatan_id');
    }

    public function userAktual()
    {
        return $this->belongsTo(User::class, 'user_id_aktual');
    }

    /** Path acak untuk gambar tanda tangan baru, mis. persuratan/ttd/2026/12/<uuid>.png (tanpa ID langkah/waktu). */
    public static function pathTtdBaru(string $ekstensi): string
    {
        return 'persuratan/ttd/'.now()->format('Y/m').'/'.Str::uuid().'.'.$ekstensi;
    }

    /**
     * Data URI gambar tanda tangan untuk PDF (dibaca di server). Disk privat dulu; berkas lama yang belum
     * dipindahkan command persuratan:pindahkan-berkas-privat masih dibaca dari disk public.
     */
    public function gambarTtdDataUri(): ?string
    {
        $path = $this->ttd_image_path;
        if (! $path) {
            return null;
        }

        foreach ([self::DISK_TTD, 'public'] as $namaDisk) {
            $disk = Storage::disk($namaDisk);
            if ($disk->exists($path)) {
                $isi = (string) $disk->get($path);
                $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($isi) ?: '';

                // Hanya gambar asli yang disisipkan ke PDF
                return in_array($mime, ['image/png', 'image/jpeg'], true) ? "data:{$mime};base64,".base64_encode($isi) : null;
            }
        }

        return null;
    }
}
