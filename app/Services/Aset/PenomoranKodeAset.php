<?php

namespace App\Services\Aset;

use App\Models\Aset;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Pemberi kode aset AST-{tahun}-{4 digit} dari penghitung per tahun (tabel penomoran_asets, SRS 22 K4).
 *
 * Penghitung dinaikkan dengan UPDATE atomik (nomor_terakhir + 1) lalu dibaca di transaksi yang sama;
 * baris yang diperbarui terkunci sampai transaksi selesai, sehingga dua penyimpanan bersamaan selalu
 * mendapat nomor berbeda. Nomor tidak pernah turun, jadi kode aset yang dihapus tidak dipakai ulang.
 * Pemanggil wajib membungkus pemesanan nomor dan penyimpanan aset dalam satu transaksi.
 */
class PenomoranKodeAset
{
    /** Batas percobaan bila penghitung tertinggal dari kode yang sudah ada (mis. data dimasukkan manual). */
    private const MAKS_PERCOBAAN = 100;

    public function berikutnya(?CarbonInterface $waktu = null): string
    {
        $tahun = ($waktu ?? now())->year;

        // Baris tahun baru dibuat sekali; nilai awal = nomor terbesar dari kode tahun itu yang sudah ada
        DB::table('penomoran_asets')->insertOrIgnore([
            'tahun' => $tahun,
            'nomor_terakhir' => $this->nomorTerbesarDariKode($tahun),
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        for ($i = 0; $i < self::MAKS_PERCOBAAN; $i++) {
            DB::table('penomoran_asets')->where('tahun', $tahun)->update([
                'nomor_terakhir' => DB::raw('nomor_terakhir + 1'),
                'updated_at' => now(),
            ]);
            $nomor = (int) DB::table('penomoran_asets')->where('tahun', $tahun)->value('nomor_terakhir');
            $kode = sprintf('AST-%d-%04d', $tahun, $nomor);

            if (! Aset::where('kode_aset', $kode)->exists()) {
                return $kode;
            }
        }

        throw new RuntimeException("Penghitung kode aset tahun {$tahun} tertinggal terlalu jauh dari data aset.");
    }

    private function nomorTerbesarDariKode(int $tahun): int
    {
        return Aset::where('kode_aset', 'like', "AST-{$tahun}-%")->pluck('kode_aset')
            ->map(fn (string $kode) => preg_match('/^AST-\d{4}-(\d+)$/', $kode, $m) ? (int) $m[1] : 0)
            ->max() ?? 0;
    }
}
