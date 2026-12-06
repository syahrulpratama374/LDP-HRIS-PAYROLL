<?php

namespace App\Services\Aset;

use App\Models\Aset;
use App\Models\AuditTrail;

/**
 * Pencatat Audit Trail modul Inventaris Aset (SRS 22 A5, K9).
 *
 * Yang dicatat: kode aset dan kolom aset (nama, kategori, status, id pemegang, tanggal, harga). Pemegang
 * hanya ditulis sebagai id karyawan ("karyawan #4"), tanpa nama atau data pribadi. Perubahan dicatat hanya
 * kolom yang berubah; simpan tanpa perubahan tidak dicatat. Dipanggil di dalam transaksi perubahan.
 */
class AuditAset
{
    public const MODUL = 'Inventaris Aset';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** Kolom yang dibandingkan dan label di teks aksi. */
    private const LABEL = [
        'nama_aset' => 'nama',
        'kategori' => 'kategori',
        'status' => 'status',
        'penanggung_jawab_id' => 'pemegang',
        'tgl_beli' => 'tanggal beli',
        'harga_beli' => 'harga beli',
        'tgl_expired_pajak' => 'jatuh tempo pajak',
    ];

    /**
     * Keadaan aset yang dicatat (nilai dinormalkan agar "14500000.00" dan 14500000 dianggap sama).
     *
     * @return array<string, mixed>
     */
    public function keadaan(Aset $aset): array
    {
        return [
            'kode_aset' => $aset->kode_aset,
            'nama_aset' => $aset->nama_aset,
            'kategori' => $aset->kategori,
            'status' => $aset->status,
            'penanggung_jawab_id' => $aset->penanggung_jawab_id === null ? null : (int) $aset->penanggung_jawab_id,
            'tgl_beli' => $this->tanggal($aset->tgl_beli),
            'harga_beli' => $aset->harga_beli === null ? null : (int) round((float) $aset->harga_beli),
            'tgl_expired_pajak' => $this->tanggal($aset->tgl_expired_pajak),
        ];
    }

    public function tambah(Aset $aset): void
    {
        $this->catat("Tambah aset {$aset->kode_aset} ({$aset->kategori}, {$aset->status})", null, $this->keadaan($aset));
    }

    /** @param  array<string, mixed>  $lama  hasil keadaan() sebelum diubah */
    public function ubah(array $lama, Aset $aset): void
    {
        $baru = $this->keadaan($aset);
        $berubah = array_keys(array_filter(self::LABEL, fn ($_, $kolom) => $lama[$kolom] !== $baru[$kolom], ARRAY_FILTER_USE_BOTH));
        if ($berubah === []) {
            return;
        }

        $uraian = array_map(fn (string $kolom) => match ($kolom) {
            'status', 'kategori' => self::LABEL[$kolom]." {$lama[$kolom]} → {$baru[$kolom]}",
            'penanggung_jawab_id' => 'pemegang '.$this->pemegang($lama[$kolom]).' → '.$this->pemegang($baru[$kolom]),
            default => self::LABEL[$kolom],
        }, $berubah);

        $ambil = fn (array $keadaan) => ['kode_aset' => $keadaan['kode_aset']] + array_intersect_key($keadaan, array_flip($berubah));
        $this->catat("Ubah aset {$aset->kode_aset}: ".implode(', ', $uraian), $ambil($lama), $ambil($baru));
    }

    public function hapus(Aset $aset): void
    {
        $this->catat("Hapus aset {$aset->kode_aset} ({$aset->kategori}, {$aset->status})", $this->keadaan($aset), null);
    }

    private function pemegang(?int $id): string
    {
        return $id === null ? 'gudang' : "karyawan #{$id}";
    }

    private function tanggal(mixed $nilai): ?string
    {
        return $nilai === null || $nilai === '' ? null : substr((string) $nilai, 0, 10);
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
