<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Riwayat pengiriman WhatsApp. Nomor hanya tersamar; isi pesan terenkripsi di DB.
 */
class WhatsappLog extends Model
{
    use HasFactory, MassPrunable;

    public const STATUS_ANTRI = 'antri';

    public const STATUS_TERKIRIM = 'terkirim';

    public const STATUS_GAGAL = 'gagal';

    public const STATUS_DILEWATI = 'dilewati';

    public const DAFTAR_STATUS = [self::STATUS_ANTRI, self::STATUS_TERKIRIM, self::STATUS_GAGAL, self::STATUS_DILEWATI];

    protected $fillable = [
        'karyawan_id', 'nomor_tersamar', 'template', 'isi_pesan', 'driver',
        'mode_uji', 'status', 'percobaan', 'respons_ringkas', 'dikirim_pada',
    ];

    protected function casts(): array
    {
        return [
            'isi_pesan' => 'encrypted',
            'mode_uji' => 'boolean',
            'percobaan' => 'integer',
            'dikirim_pada' => 'datetime',
        ];
    }

    public function karyawan(): BelongsTo
    {
        return $this->belongsTo(Karyawan::class)->withTrashed();
    }

    /** Log yang lebih tua dari retensi (config whatsapp.retensi_hari) dihapus oleh model:prune. */
    public function prunable(): Builder
    {
        return static::where('created_at', '<', now()->subDays(max(1, (int) config('whatsapp.retensi_hari', 90))));
    }
}
