<?php

namespace App\Services;

use App\Models\ApprovalSuratKeluar;
use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Satu-satunya aturan siapa yang boleh melihat dan mengubah Surat Keluar (keputusan pengguna 2026-12-03):
 * - Lihat semua: Admin (1), Direktur (2), HC (3).
 * - Selain itu hanya surat yang ia buat, yang ditujukan kepadanya (karyawan tujuan), yang sudah ia
 *   proses (tercatat di riwayat atau sebagai penyetuju aktual), atau yang masih harus ia setujui
 *   (langkah Menunggu mana pun yang lolos OtorisasiApprovalSurat: pejabat, Plt, atau eskalasi).
 * - Ubah/hapus: hanya pembuat, selama surat berstatus Draft.
 */
class AksesSuratKeluar
{
    /** @var array<int, int> */
    public const ROLE_LIHAT_SEMUA = [1, 2, 3];

    public function __construct(private OtorisasiApprovalSurat $otorisasi) {}

    public function lihatSemua(User $user): bool
    {
        return in_array((int) $user->role_id, self::ROLE_LIHAT_SEMUA, true);
    }

    public function bolehLihat(User $user, SuratKeluar $surat): bool
    {
        if ($this->lihatSemua($user)) {
            return true;
        }

        return $this->batasiQuery(SuratKeluar::whereKey($surat->getKey()), $user)->exists();
    }

    public function bolehUbah(User $user, SuratKeluar $surat): bool
    {
        return (int) $surat->created_by === (int) $user->id && $surat->status === 'Draft';
    }

    /**
     * Saring query daftar surat sesuai cakupan user.
     *
     * @param  Builder<SuratKeluar>  $query
     * @return Builder<SuratKeluar>
     */
    public function batasiQuery(Builder $query, User $user): Builder
    {
        if ($this->lihatSemua($user)) {
            return $query;
        }

        $karyawanId = $user->karyawan?->id;
        $menunggu = $this->idMenungguPersetujuan($user);

        return $query->where(function (Builder $q) use ($user, $karyawanId, $menunggu) {
            $q->where('created_by', $user->id)
                ->orWhereHas('approvals', fn (Builder $a) => $a->where('user_id_aktual', $user->id))
                ->orWhereIn('id', fn ($r) => $r->select('surat_keluar_id')->from('riwayat_surat_approvals')->where('user_id', $user->id));
            if ($karyawanId) {
                $q->orWhere('karyawan_id', $karyawanId);
            }
            if ($menunggu !== []) {
                $q->orWhereIn('id', $menunggu);
            }
        });
    }

    /**
     * Surat belum terbit yang punya langkah Menunggu yang boleh disetujui user (termasuk langkah
     * berikutnya, Plt, dan eskalasi). Dievaluasi di PHP dengan aturan yang sama dengan tombol Setujui.
     *
     * @return array<int, int>
     */
    private function idMenungguPersetujuan(User $user): array
    {
        if (! $user->karyawan) {
            return [];
        }

        return SuratKeluar::with(['approvals' => fn ($q) => $q->where('status', 'Menunggu')])
            ->where('status', 'Draft')
            ->where('created_by', '!=', $user->id)
            ->whereHas('approvals', fn (Builder $a) => $a->where('status', 'Menunggu'))
            ->get()
            ->filter(fn (SuratKeluar $s) => $s->approvals->contains(
                fn (ApprovalSuratKeluar $langkah) => $this->otorisasi->periksa($s, $user, $langkah)['boleh']
            ))
            ->pluck('id')
            ->all();
    }
}
