<?php

namespace App\Services\ItTicket;

use App\Models\AuditTrail;
use App\Models\ItTicket;

/**
 * Pencatat Audit Trail modul IT Helpdesk (SRS 21 H4).
 *
 * Yang dicatat hanya id tiket, kategori, prioritas, status, dan progres. Judul, deskripsi, catatan petugas,
 * dan alasan pembatalan tidak disalin (bisa memuat kata sandi atau data pribadi; isinya sudah ada di
 * riwayat tiket), hanya penanda `ada_catatan` / `ada_alasan`. Dipanggil di dalam transaksi perubahan.
 */
class AuditItTicket
{
    public const MODUL = 'IT Helpdesk';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    public function lapor(ItTicket $tiket): void
    {
        $this->catat("Lapor tiket IT #{$tiket->id} ({$tiket->modul}, {$tiket->prioritas})", null, [
            'tiket_id' => $tiket->id,
            'kategori' => $tiket->modul,
            'prioritas' => $tiket->prioritas,
            'status' => $tiket->status,
            'persentase_progress' => $tiket->persentase_progress,
            'ada_lampiran' => (bool) $tiket->file_lampiran,
        ]);
    }

    public function tangani(ItTicket $tiket, string $statusLama, int $progresLama): void
    {
        $this->catat(
            "Tangani tiket IT #{$tiket->id}: {$statusLama} → {$tiket->status} ({$progresLama}% → {$tiket->persentase_progress}%)",
            ['tiket_id' => $tiket->id, 'status' => $statusLama, 'persentase_progress' => $progresLama],
            ['tiket_id' => $tiket->id, 'status' => $tiket->status, 'persentase_progress' => $tiket->persentase_progress, 'ada_catatan' => true],
        );
    }

    public function batalkan(ItTicket $tiket, string $statusLama, bool $adaAlasan): void
    {
        $this->catat(
            "Batalkan tiket IT #{$tiket->id}",
            ['tiket_id' => $tiket->id, 'status' => $statusLama],
            ['tiket_id' => $tiket->id, 'status' => $tiket->status, 'ada_alasan' => $adaAlasan],
        );
    }

    /**
     * @param  array<string, mixed>|null  $lama
     * @param  array<string, mixed>|null  $baru
     */
    private function catat(string $aksi, ?array $lama, ?array $baru): void
    {
        AuditTrail::create([
            'user_id' => auth()->id(),
            'modul' => self::MODUL,
            'aksi' => AuditTrail::potongAksi($aksi),
            'data_lama' => $lama === null ? null : json_encode($lama, self::JSON),
            'data_baru' => $baru === null ? null : json_encode($baru, self::JSON),
            'waktu' => now(),
        ]);
    }
}
