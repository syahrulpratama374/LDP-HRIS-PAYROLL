<?php

namespace App\Services\Kepegawaian;

use App\Models\DelegasiWewenang;
use App\Models\Karyawan;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Satu sumber aturan "siapa saja bawahan seorang atasan" berdasarkan rantai karyawans.atasan_id.
 *
 * - bawahanDari(): seluruh bawahan langsung dan tidak langsung (anak, cucu, dst.), tanpa atasan itu sendiri.
 * - cakupanAtasan(): bawahanDari() ditambah bawahan setiap pemberi Delegasi Wewenang yang aktif pada
 *   tanggal acuan (status Aktif dan tanggal di dalam rentang tgl_mulai–tgl_selesai), juga tanpa dirinya sendiri.
 */
class BawahanKaryawan
{
    /**
     * ID seluruh bawahan (langsung dan tidak langsung) dari karyawan $atasanId.
     *
     * @return array<int, int>
     */
    public function bawahanDari(int $atasanId): array
    {
        $anakPerAtasan = Karyawan::query()
            ->whereNotNull('atasan_id')
            ->get(['id', 'atasan_id'])
            ->groupBy('atasan_id')
            ->map(fn ($kelompok) => $kelompok->pluck('id')->all());

        $hasil = [];
        $antrean = [$atasanId];
        $dikunjungi = [$atasanId => true];

        while ($antrean !== []) {
            $id = array_shift($antrean);
            foreach ($anakPerAtasan->get($id, []) as $anakId) {
                // Penjaga siklus data atasan_id (mis. A atasan B dan B atasan A)
                if (isset($dikunjungi[$anakId])) {
                    continue;
                }
                $dikunjungi[$anakId] = true;
                $hasil[] = $anakId;
                $antrean[] = $anakId;
            }
        }

        return $hasil;
    }

    /**
     * ID karyawan yang menjadi cakupan seorang atasan: bawahannya sendiri dan bawahan pemberi delegasi aktif.
     *
     * @return array<int, int>
     */
    public function cakupanAtasan(Karyawan $atasan, ?CarbonInterface $tanggal = null): array
    {
        $tanggalAcuan = ($tanggal ?? Carbon::today('Asia/Jakarta'))->toDateString();

        $pemberiDelegasiIds = DelegasiWewenang::query()
            ->where('penerima_id', $atasan->id)
            ->where('status', 'Aktif')
            ->whereDate('tgl_mulai', '<=', $tanggalAcuan)
            ->whereDate('tgl_selesai', '>=', $tanggalAcuan)
            ->pluck('pemberi_id');

        $ids = $this->bawahanDari($atasan->id);
        foreach ($pemberiDelegasiIds as $pemberiId) {
            $ids = array_merge($ids, $this->bawahanDari((int) $pemberiId));
        }

        return array_values(array_diff(array_unique($ids), [$atasan->id]));
    }
}
