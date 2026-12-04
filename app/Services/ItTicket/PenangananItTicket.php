<?php

namespace App\Services\ItTicket;

use App\Models\ItTicket;
use App\Models\RiwayatItTicket;
use App\Models\User;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Perubahan status tiket IT Helpdesk (SRS 21 K3, K5, K7). Setiap perubahan dikunci per tiket
 * (lockForUpdate) dan dicatat di riwayat beserta status lama → baru.
 *
 * - Petugas: Pending → Diproses | Selesai (100 %) | Ditolak; Diproses → Diproses (progres naik, < 100) | Selesai (100 %) | Ditolak.
 *   Ditolak wajib alasan dan progres tidak berubah. Selesai, Ditolak, Dibatalkan final.
 * - Pelapor: membatalkan tiket miliknya selama Pending.
 */
class PenangananItTicket
{
    public function __construct(private AuditItTicket $audit) {}

    /**
     * @param  array{status: mixed, persentase_progress: mixed, catatan: mixed}  $isian
     *
     * @throws DomainException tiket sudah final
     * @throws ValidationException isian tidak sesuai aturan status
     */
    public function perbarui(ItTicket $tiket, User $petugas, array $isian): ItTicket
    {
        return DB::transaction(function () use ($tiket, $petugas, $isian) {
            $tiket = ItTicket::lockForUpdate()->findOrFail($tiket->id);
            $this->pastikanBelumFinal($tiket);

            [$status, $progres, $catatan] = $this->periksa($tiket, $isian);
            $statusLama = $tiket->status;
            $progresLama = $tiket->persentase_progress;

            $tiket->update(['status' => $status, 'persentase_progress' => $progres]);
            $this->catatRiwayat($tiket, $petugas, $statusLama, $progresLama, $catatan);
            $this->audit->tangani($tiket, $statusLama, $progresLama);

            return $tiket;
        });
    }

    /** @throws DomainException tiket bukan Pending lagi */
    public function batalkan(ItTicket $tiket, User $pelapor, ?string $alasan): ItTicket
    {
        return DB::transaction(function () use ($tiket, $pelapor, $alasan) {
            $tiket = ItTicket::lockForUpdate()->findOrFail($tiket->id);
            if ($tiket->status !== ItTicket::STATUS_PENDING) {
                throw new DomainException('Tiket hanya dapat dibatalkan selama masih Pending.');
            }

            $statusLama = $tiket->status;
            $tiket->update(['status' => ItTicket::STATUS_DIBATALKAN]);
            $alasan = trim((string) $alasan);
            $this->catatRiwayat($tiket, $pelapor, $statusLama, $tiket->persentase_progress,
                $alasan === '' ? 'Dibatalkan oleh pelapor.' : 'Dibatalkan oleh pelapor: '.$alasan);
            $this->audit->batalkan($tiket, $statusLama, $alasan !== '');

            return $tiket;
        });
    }

    private function pastikanBelumFinal(ItTicket $tiket): void
    {
        if ($tiket->sudahFinal()) {
            throw new DomainException("Tiket sudah {$tiket->status} dan tidak dapat diubah lagi. Pelapor dapat membuat tiket baru.");
        }
    }

    /**
     * @param  array{status: mixed, persentase_progress: mixed, catatan: mixed}  $isian
     * @return array{0: string, 1: int, 2: string}
     */
    private function periksa(ItTicket $tiket, array $isian): array
    {
        $status = (string) ($isian['status'] ?? '');
        $progres = (int) ($isian['persentase_progress'] ?? 0);
        $catatan = trim((string) ($isian['catatan'] ?? ''));
        $galat = [];

        if (! in_array($status, ItTicket::TRANSISI[$tiket->status] ?? [], true)) {
            $galat['status'] = "Status {$status} tidak dapat dipilih untuk tiket {$tiket->status}.";
        } elseif ($status === ItTicket::STATUS_SELESAI && $progres !== 100) {
            $galat['persentase_progress'] = 'Tiket Selesai harus berprogres 100%.';
        } elseif ($status === ItTicket::STATUS_DIPROSES && $progres >= 100) {
            $galat['persentase_progress'] = 'Progres 100% berarti selesai: pilih status Selesai.';
        } elseif ($status === ItTicket::STATUS_DIPROSES && $progres < $tiket->persentase_progress) {
            $galat['persentase_progress'] = "Progres tidak boleh turun (sebelumnya {$tiket->persentase_progress}%).";
        }

        if ($catatan === '') {
            $galat['catatan'] = $status === ItTicket::STATUS_DITOLAK ? 'Alasan penolakan wajib diisi.' : 'Catatan penanganan wajib diisi.';
        }
        if ($galat !== []) {
            throw ValidationException::withMessages($galat);
        }

        // Ditolak tidak mengubah progres pekerjaan
        return [$status, $status === ItTicket::STATUS_DITOLAK ? $tiket->persentase_progress : $progres, $catatan];
    }

    private function catatRiwayat(ItTicket $tiket, User $oleh, string $statusLama, int $progresLama, string $catatan): void
    {
        RiwayatItTicket::create([
            'ticket_id' => $tiket->id,
            'user_id' => $oleh->id,
            'status_sebelumnya' => $statusLama,
            'status_baru' => $tiket->status,
            'progress_sebelumnya' => $progresLama,
            'progress_baru' => $tiket->persentase_progress,
            'catatan' => $catatan,
        ]);
    }
}
