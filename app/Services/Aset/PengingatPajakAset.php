<?php

namespace App\Services\Aset;

use App\Models\Aset;
use App\Models\Departemen;
use App\Models\Pengumuman;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Pengingat jatuh tempo pajak/STNK/lisensi aset lewat Broadcast Internal (SRS 22 A6, K5).
 *
 * Aset dengan tgl_expired_pajak dalam rentang hari ini s.d. H+30 yang belum diingatkan untuk tanggal
 * jatuh tempo itu (asets.pengingat_pajak_untuk) mendapat satu pengumuman bertipe Penting untuk departemen
 * HC, atas nama akun ber-role Admin, tayang sampai tanggal jatuh tempo. Pengumuman dan penanda disimpan
 * dalam satu transaksi, jadi perintah yang diulang tidak membuat pengumuman ganda.
 */
class PengingatPajakAset
{
    public const RENTANG_HARI = 30;

    /** Departemen sasaran pengingat (tim GA berada di Human Capital). */
    public const KODE_DEPARTEMEN_SASARAN = 'HC';

    private const BULAN = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];

    /** @return int jumlah pengumuman pengingat yang dibuat */
    public function jalankan(CarbonInterface $hariIni): int
    {
        $hariIni = $hariIni->copy()->startOfDay();
        $asets = Aset::whereNotNull('tgl_expired_pajak')
            ->whereDate('tgl_expired_pajak', '>=', $hariIni->toDateString())
            ->whereDate('tgl_expired_pajak', '<=', $hariIni->copy()->addDays(self::RENTANG_HARI)->toDateString())
            ->where(fn ($q) => $q->whereNull('pengingat_pajak_untuk')->orWhereColumn('pengingat_pajak_untuk', '!=', 'tgl_expired_pajak'))
            ->orderBy('tgl_expired_pajak')->orderBy('kode_aset')
            ->get();

        if ($asets->isEmpty()) {
            return 0;
        }

        // pembuat_id wajib user yang ada (FK); tanpa akun Admin pengingat dilewati, perintah harian lain tetap jalan
        $pembuatId = User::where('role_id', 1)->orderBy('id')->value('id');
        if ($pembuatId === null) {
            Log::warning('Pengingat pajak aset dilewati: tidak ada akun ber-role Admin.', ['jumlah_aset' => $asets->count()]);

            return 0;
        }

        $departemenId = Departemen::where('kode_departemen', self::KODE_DEPARTEMEN_SASARAN)->value('id');
        if ($departemenId === null) {
            Log::warning('Pengingat pajak aset: departemen HC tidak ditemukan, sasaran memakai Global.');
        }
        $sasaran = $departemenId === null ? 'Global' : (string) $departemenId;

        foreach ($asets as $aset) {
            DB::transaction(function () use ($aset, $hariIni, $pembuatId, $sasaran) {
                $jatuhTempo = $aset->tgl_expired_pajak;
                $sisaHari = (int) $hariIni->diffInDays(Carbon::parse($jatuhTempo)->startOfDay());

                Pengumuman::create([
                    'judul' => "Pengingat pajak aset {$aset->kode_aset}",
                    'konten' => "Pajak/STNK/lisensi aset {$aset->nama_aset} ({$aset->kode_aset}) jatuh tempo pada "
                        .$this->tanggal($jatuhTempo).' ('.($sisaHari === 0 ? 'hari ini' : "{$sisaHari} hari lagi").'). '
                        .'Mohon tim GA segera melakukan perpanjangan.',
                    'pembuat_id' => $pembuatId,
                    'target_audiens' => $sasaran,
                    'tgl_mulai' => $hariIni->toDateString(),
                    'tgl_selesai' => $jatuhTempo,
                    'tipe_banner' => Pengumuman::TIPE_PENTING,
                    // Tampil "Sistem LDP HRIS (otomatis)"; pembuat_id tetap akun Admin (FK)
                    'sumber' => Pengumuman::SUMBER_PENGINGAT_ASET,
                    'is_aktif' => true,
                ]);

                $aset->forceFill(['pengingat_pajak_untuk' => $jatuhTempo])->save();
            });
        }

        return $asets->count();
    }

    private function tanggal(string $ymd): string
    {
        [$tahun, $bulan, $hari] = array_map('intval', explode('-', substr($ymd, 0, 10)));

        return $hari.' '.self::BULAN[$bulan].' '.$tahun;
    }
}
