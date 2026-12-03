<?php

namespace App\Services\Payroll;

use App\Models\MasterPotonganAbsensi;
use Illuminate\Support\Collection;

/**
 * Potongan absensi dari Master Potongan Absensi (aturan AKTIF saja). Tanpa akses DB.
 *
 * gaji_harian  = dasar / jumlah hari kalender bulan periode (P2)
 * gaji_per_jam = gaji_harian / jam_kerja_per_hari
 * jumlah satuan per status:
 *   per_hari  = jumlah kejadian (baris absensi berstatus itu)
 *   per_menit = Σ menit
 *   per_jam   = Σ ceil(menit / 60) per kejadian  (61 menit = 2 jam)
 * menit Terlambat = menit_terlambat (sesudah batas toleransi), atau + toleransi_menit bila dihitung dari jam masuk
 * potongan = jumlah satuan × (nominal | nilai% × gaji per satuan), dibatasi batas_maks_bulanan, dibulatkan di akhir.
 */
class PotonganAbsensiCalculator
{
    /**
     * @param  iterable<MasterPotonganAbsensi>  $aturan  aturan (yang nonaktif diabaikan)
     * @param  Collection<int, object>  $absensi  baris absensi karyawan pada periode: status, menit_terlambat, toleransi_menit
     * @param  array{gaji_tetap: float, ttt: float}  $dasar  dasar bulanan PENUH (tidak diprorata)
     * @return array{baris: array<int, array{label: string, nominal: float}>, peringatan: string[]}
     */
    public function hitung(iterable $aturan, Collection $absensi, array $dasar, int $hariDalamBulan, float $jamKerjaPerHari): array
    {
        $baris = [];
        $peringatan = [];

        foreach ($aturan as $a) {
            if (! $a->is_aktif) {
                continue;
            }
            $kejadian = $absensi->where('status', $a->status_kehadiran);
            if ($kejadian->isEmpty()) {
                continue;
            }

            [$jumlahSatuan, $catatan] = $this->jumlahSatuan($a, $kejadian);
            $peringatan = array_merge($peringatan, $catatan);
            if ($jumlahSatuan <= 0) {
                continue;
            }

            $hargaSatuan = $this->hargaSatuan($a, $dasar, $hariDalamBulan, $jamKerjaPerHari);
            $nominal = $jumlahSatuan * $hargaSatuan;
            $dibatasi = $a->batas_maks_bulanan !== null && $nominal > $a->batas_maks_bulanan;
            if ($dibatasi) {
                $nominal = (float) $a->batas_maks_bulanan;
            }

            $nominal = (float) round($nominal);
            if ($nominal <= 0) {
                continue;
            }

            $baris[] = ['label' => $this->label($a, $jumlahSatuan, $dibatasi), 'nominal' => $nominal];
        }

        return ['baris' => $baris, 'peringatan' => $peringatan];
    }

    /** @return array{0: float, 1: string[]} jumlah satuan dan peringatan data */
    private function jumlahSatuan(MasterPotonganAbsensi $a, Collection $kejadian): array
    {
        if ($a->satuan === 'per_hari' || ! MasterPotonganAbsensi::statusBermenit($a->status_kehadiran)) {
            return [(float) $kejadian->count(), []];
        }

        $peringatan = [];
        $total = 0.0;
        $tanpaMenit = 0;
        $tanpaToleransi = 0;
        foreach ($kejadian as $k) {
            if ($k->menit_terlambat === null) {
                $tanpaMenit++;

                continue;
            }
            $menit = (int) $k->menit_terlambat;
            if ($a->hitung_terlambat_dari === 'jam_masuk') {
                if ($k->toleransi_menit === null) {
                    $tanpaToleransi++;
                } else {
                    $menit += (int) $k->toleransi_menit;
                }
            }
            $total += $a->satuan === 'per_jam' ? (float) ceil($menit / 60) : (float) $menit;
        }

        if ($tanpaMenit > 0) {
            $peringatan[] = "{$tanpaMenit} kejadian {$a->status_kehadiran} tanpa menit terlambat tercatat, tidak dipotong.";
        }
        if ($tanpaToleransi > 0) {
            $peringatan[] = "{$tanpaToleransi} kejadian {$a->status_kehadiran} tanpa toleransi tercatat; dihitung dari batas toleransi.";
        }

        return [$total, $peringatan];
    }

    /** @param  array{gaji_tetap: float, ttt: float}  $dasar */
    private function hargaSatuan(MasterPotonganAbsensi $a, array $dasar, int $hariDalamBulan, float $jamKerjaPerHari): float
    {
        if ($a->metode === 'nominal') {
            return (float) $a->nilai;
        }

        $bulanan = $dasar['gaji_tetap'] + ($a->dasar_persentase === 'gaji_tetap_plus_ttt' ? $dasar['ttt'] : 0.0);
        $harian = $bulanan / max(1, $hariDalamBulan);
        $perSatuan = match ($a->satuan) {
            'per_jam' => $harian / max(1.0, $jamKerjaPerHari),
            'per_menit' => $harian / max(1.0, $jamKerjaPerHari) / 60,
            default => $harian,
        };

        return $perSatuan * (float) $a->nilai / 100;
    }

    private function label(MasterPotonganAbsensi $a, float $jumlahSatuan, bool $dibatasi): string
    {
        $satuan = ['per_hari' => 'hari', 'per_jam' => 'jam', 'per_menit' => 'menit'][$a->satuan] ?? 'hari';
        $angka = rtrim(rtrim(number_format($jumlahSatuan, 2, ',', '.'), '0'), ',');
        $tarif = $a->metode === 'nominal'
            ? 'Rp '.number_format((float) $a->nilai, 0, ',', '.')
            : rtrim(rtrim(number_format((float) $a->nilai, 2, ',', ''), '0'), ',').'% '
                .['per_hari' => 'gaji harian', 'per_jam' => 'gaji per jam', 'per_menit' => 'gaji per menit'][$a->satuan];

        return "Potongan {$a->status_kehadiran} ({$angka} {$satuan} × {$tarif})"
            .($dibatasi ? ' (dibatasi maks. Rp '.number_format((float) $a->batas_maks_bulanan, 0, ',', '.').')' : '');
    }
}
