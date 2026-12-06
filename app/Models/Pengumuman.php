<?php

namespace App\Models;

use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Pengumuman extends Model
{
    use HasFactory;

    protected $table = 'pengumumans';

    public const TIPE_PENTING = 'Penting';

    /** Tipe baku, urut prioritas tampil (SRS 22 K6): Penting selalu paling atas. */
    public const TIPE = [self::TIPE_PENTING, 'Peringatan', 'Info', 'Sukses'];

    public const SASARAN_GLOBAL = 'Global';

    /** Asal pengumuman (kolom sumber, SRS 22 A7): manual lewat form, atau dibuat sistem. */
    public const SUMBER_MANUAL = 'manual';

    public const SUMBER_PENGINGAT_ASET = 'pengingat_pajak_aset';

    /** Nama pembuat yang ditampilkan untuk pengumuman otomatis (di DB tetap akun Admin). */
    public const NAMA_SISTEM = 'Sistem LDP HRIS (otomatis)';

    public const STATUS_TERJADWAL = 'Terjadwal';

    public const STATUS_TAYANG = 'Tayang';

    public const STATUS_BERAKHIR = 'Berakhir';

    public const STATUS_DICABUT = 'Dicabut';

    protected $fillable = [
        'judul', 'konten', 'pembuat_id', 'target_audiens',
        'tgl_mulai', 'tgl_selesai', 'tipe_banner', 'sumber', 'is_aktif',
    ];

    protected $casts = [
        'is_aktif' => 'boolean',
    ];

    /** Peringkat urutan tampil sebuah tipe (tipe tak dikenal paling bawah). */
    public static function peringkatTipe(?string $tipe): int
    {
        $i = array_search($tipe, self::TIPE, true);

        return $i === false ? count(self::TIPE) : $i;
    }

    public function pembuat(): BelongsTo
    {
        return $this->belongsTo(User::class, 'pembuat_id');
    }

    public function otomatis(): bool
    {
        return ($this->sumber ?? self::SUMBER_MANUAL) !== self::SUMBER_MANUAL;
    }

    /** Nama pembuat untuk tampilan: pengumuman otomatis atas nama sistem, bukan akun Admin pemiliknya. */
    public function namaPembuatTampil(): ?string
    {
        return $this->otomatis() ? self::NAMA_SISTEM : $this->pembuat?->name;
    }

    /** Status tayang dibandingkan per TANGGAL (zona waktu aplikasi, Asia/Jakarta); hari terakhir masih tayang. */
    public function statusTayang(?CarbonInterface $hariIni = null): string
    {
        if (! $this->is_aktif) {
            return self::STATUS_DICABUT;
        }

        $tanggal = ($hariIni ?? now())->toDateString();

        return match (true) {
            $tanggal < substr((string) $this->tgl_mulai, 0, 10) => self::STATUS_TERJADWAL,
            $tanggal > substr((string) $this->tgl_selesai, 0, 10) => self::STATUS_BERAKHIR,
            default => self::STATUS_TAYANG,
        };
    }

    /** Role yang menangani GA (HC) boleh mencabut pengumuman otomatis pengingat aset. */
    public const ROLE_CABUT_OTOMATIS = [3];

    /** Ubah hanya oleh pembuat dan Admin, selama belum dicabut (SRS 22 K7). */
    public function bolehDiubahOleh(User $user): bool
    {
        return $this->is_aktif && ((int) $user->role_id === 1 || (int) $this->pembuat_id === (int) $user->id);
    }

    /**
     * Cabut oleh pembuat dan Admin; pengumuman pengingat pajak aset juga oleh role HC (keputusan pengguna
     * 2026-12-06), karena pembuat tercatatnya akun Admin sedangkan yang menangani perpanjangan tim GA di HC.
     */
    public function bolehDicabutOleh(User $user): bool
    {
        return $this->bolehDiubahOleh($user)
            || ($this->is_aktif && $this->sumber === self::SUMBER_PENGINGAT_ASET && in_array((int) $user->role_id, self::ROLE_CABUT_OTOMATIS, true));
    }
}
