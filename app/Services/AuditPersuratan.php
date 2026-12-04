<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\DelegasiWewenang;
use App\Models\SuratKeluar;

/**
 * Pencatat Audit Trail modul Persuratan (surat keluar, template & rute, layout kop) dan Delegasi Wewenang.
 *
 * Yang dicatat hanya data yang perlu untuk menelusuri siapa mengubah apa: id, kode jenis, unit, status,
 * dan id karyawan. Isi surat tidak pernah disimpan (hanya panjang dan sidik SHA-256 agar perubahan isi
 * terlihat), begitu pula alasan/catatan bebas (sudah tersimpan di riwayat surat) dan nama karyawan.
 */
class AuditPersuratan
{
    public const MODUL_SURAT = 'Surat Keluar';

    public const MODUL_TEMPLATE = 'Template Surat';

    public const MODUL_LAYOUT = 'Layout Kop Surat';

    public const MODUL_DELEGASI = 'Delegasi Wewenang';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /**
     * @param  array<string, mixed>|null  $lama
     * @param  array<string, mixed>|null  $baru
     */
    public function catat(string $modul, string $aksi, ?array $lama = null, ?array $baru = null): void
    {
        AuditTrail::create([
            'user_id' => auth()->id(),
            'modul' => $modul,
            'aksi' => AuditTrail::potongAksi($aksi),
            'data_lama' => $lama === null ? null : json_encode($lama, self::JSON),
            'data_baru' => $baru === null ? null : json_encode($baru, self::JSON),
            'waktu' => now(),
        ]);
    }

    /** Sebutan surat di teks aksi: nomor resmi bila sudah terbit, selain itu "#id (KODE)". */
    public function sebutanSurat(SuratKeluar $surat): string
    {
        if ($surat->nomor_surat) {
            return $surat->nomor_surat;
        }

        $kode = $surat->template?->kode_surat;

        return '#'.$surat->id.($kode ? " ({$kode})" : '');
    }

    /**
     * Keadaan surat untuk data lama/baru (tanpa isi surat).
     *
     * @return array<string, mixed>
     */
    public function keadaanSurat(SuratKeluar $surat): array
    {
        return [
            'surat_id' => $surat->id,
            'nomor_surat' => $surat->nomor_surat,
            'jenis' => $surat->template?->kode_surat,
            'unit_penerbit' => $surat->unitPenerbit?->kode,
            'karyawan_tujuan_id' => $surat->karyawan_id,
            'status' => $surat->status,
            'status_approval' => $surat->status_approval,
        ];
    }

    /**
     * Panjang dan sidik isi (bukan isinya) agar perubahan isi bisa dibuktikan tanpa menyimpan teks surat.
     *
     * @return array{panjang: int, sha256: string}
     */
    public function sidikIsi(?string $isi): array
    {
        return ['panjang' => mb_strlen((string) $isi), 'sha256' => hash('sha256', (string) $isi)];
    }

    /**
     * Hanya kolom yang berubah.
     *
     * @param  array<string, mixed>  $lama
     * @param  array<string, mixed>  $baru
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    public function selisih(array $lama, array $baru): array
    {
        $kunci = array_keys(array_filter($baru, fn ($nilai, $k) => ($lama[$k] ?? null) != $nilai, ARRAY_FILTER_USE_BOTH));
        $kunci = array_unique([...$kunci, ...array_keys(array_diff_key($lama, $baru))]);

        return [
            array_intersect_key($lama, array_flip($kunci)),
            array_intersect_key($baru, array_flip($kunci)),
        ];
    }

    /**
     * Keadaan delegasi (alasan tidak disimpan karena bisa memuat keterangan pribadi).
     *
     * @return array<string, mixed>
     */
    public function keadaanDelegasi(DelegasiWewenang $delegasi): array
    {
        return [
            'delegasi_id' => $delegasi->id,
            'pemberi_id' => (int) $delegasi->pemberi_id,
            'penerima_id' => (int) $delegasi->penerima_id,
            'tgl_mulai' => substr((string) $delegasi->tgl_mulai, 0, 10),
            'tgl_selesai' => substr((string) $delegasi->tgl_selesai, 0, 10),
            'status' => $delegasi->status,
        ];
    }
}
