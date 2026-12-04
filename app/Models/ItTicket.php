<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ItTicket extends Model
{
    use HasFactory;

    /** Route menu "Monitoring IT Ticket" (sisi penangan). */
    public const ROUTE_MONITORING = 'admin.ticket.index';

    /**
     * Departemen petugas bawaan bila parameter `it_ticket_departemen_petugas` belum diatur
     * (tim GA berada di departemen Human Capital).
     */
    public const KODE_DEPARTEMEN_PENANGAN = 'HC';

    /** Kunci `pengaturans`: kode departemen yang karyawannya menjadi petugas IT Helpdesk (SRS 21 K0). */
    public const KUNCI_DEPARTEMEN_PETUGAS = 'it_ticket_departemen_petugas';

    public const KATEGORI = ['Hardware', 'Software', 'Jaringan', 'Akun', 'Lainnya'];

    public const PRIORITAS = ['Rendah', 'Sedang', 'Tinggi', 'Darurat'];

    public const MAKS_DESKRIPSI = 5000;

    public const STATUS_PENDING = 'Pending';

    public const STATUS_DIPROSES = 'Diproses';

    public const STATUS_SELESAI = 'Selesai';

    public const STATUS_DITOLAK = 'Ditolak';

    public const STATUS_DIBATALKAN = 'Dibatalkan';

    public const DAFTAR_STATUS = [self::STATUS_PENDING, self::STATUS_DIPROSES, self::STATUS_SELESAI, self::STATUS_DITOLAK, self::STATUS_DIBATALKAN];

    /** Status akhir: tidak dapat diubah lagi; pelapor membuat tiket baru (SRS 21 K3, K7). */
    public const STATUS_FINAL = [self::STATUS_SELESAI, self::STATUS_DITOLAK, self::STATUS_DIBATALKAN];

    /** Status tujuan yang boleh dipilih petugas dari tiap status yang belum final. */
    public const TRANSISI = [
        // Pending → Selesai langsung untuk kendala kecil (keputusan pengguna 2026-12-04): tetap wajib 100 % + catatan
        self::STATUS_PENDING => [self::STATUS_DIPROSES, self::STATUS_SELESAI, self::STATUS_DITOLAK],
        self::STATUS_DIPROSES => [self::STATUS_DIPROSES, self::STATUS_SELESAI, self::STATUS_DITOLAK],
    ];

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

        return $user->karyawan?->departemen?->kode_departemen === self::kodeDepartemenPetugas();
    }

    /** Kode departemen petugas dari Parameter Sistem; bawaan HC bila belum diatur atau kosong. */
    public static function kodeDepartemenPetugas(): string
    {
        return Pengaturan::teks(self::KUNCI_DEPARTEMEN_PETUGAS) ?: self::KODE_DEPARTEMEN_PENANGAN;
    }

    public function sudahFinal(): bool
    {
        return in_array($this->status, self::STATUS_FINAL, true);
    }

    public function dilaporkanOleh(User $user): bool
    {
        return (int) $this->user_id === (int) $user->id;
    }

    /** Tombol tindak lanjut untuk petugas: tiket belum final dan bukan laporannya sendiri (K4). */
    public function bolehDitindaklanjutiOleh(User $petugas): bool
    {
        return ! $this->sudahFinal() && ! $this->dilaporkanOleh($petugas);
    }

    /** Lampiran hanya untuk pelapor tiket dan petugas IT (Admin termasuk petugas). */
    public function lampiranBolehDibukaOleh(User $user): bool
    {
        return $this->dilaporkanOleh($user) || self::bolehDitanganiOleh($user);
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
