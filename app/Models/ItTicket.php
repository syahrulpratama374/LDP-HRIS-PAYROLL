<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItTicket extends Model
{
    use HasFactory;

    /** Route menu "Monitoring IT Ticket" (sisi penangan). */
    public const ROUTE_MONITORING = 'admin.ticket.index';

    /** IT Ticket ditangani tim GA yang berada di departemen Human Capital. */
    public const KODE_DEPARTEMEN_PENANGAN = 'HC';

    /** Role yang selalu boleh menangani tiket: 1 Admin, 3 HC. */
    public const ROLE_PENANGAN = [1, 3];

    /**
     * Satu-satunya aturan siapa yang boleh membuka monitoring dan menangani tiket
     * (dipakai Gate `tangani-it-ticket`: controller dan menu sidebar).
     */
    public static function bolehDitanganiOleh(User $user): bool
    {
        if (in_array((int) $user->role_id, self::ROLE_PENANGAN, true)) {
            return true;
        }

        return $user->karyawan?->departemen?->kode_departemen === self::KODE_DEPARTEMEN_PENANGAN;
    }

    /** Lampiran hanya untuk pelapor tiket dan petugas IT (Admin termasuk petugas). */
    public function lampiranBolehDibukaOleh(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id || self::bolehDitanganiOleh($user);
    }

    /** Path berkas di disk privat tidak dikirim ke browser; halaman memakai `ada_lampiran` + route `ticket.lampiran`. */
    protected $hidden = ['file_lampiran'];

    protected $appends = ['ada_lampiran'];

    protected $fillable = [
        'user_id',
        'judul',
        'modul',
        'prioritas',
        'deskripsi',
        'file_lampiran',
        'status',
        'persentase_progress',
    ];

    public function getAdaLampiranAttribute(): bool
    {
        return (bool) $this->file_lampiran;
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function riwayats()
    {
        return $this->hasMany(RiwayatItTicket::class, 'ticket_id')->orderBy('created_at', 'desc')->orderBy('id', 'desc');
    }
}
