<?php

namespace App\Services;

use App\Models\AuditTrail;
use App\Models\Pengumuman;

/**
 * Pencatat Audit Trail modul Broadcast Internal (SRS 22 A7, K9).
 *
 * Yang dicatat: id, judul, tipe, sasaran (Global atau id departemen), tanggal tayang, asal, dan status aktif.
 * Isi pengumuman tidak disalin, hanya panjangnya (perubahan isi tetap terlihat). Dipanggil di dalam transaksi.
 */
class AuditPengumuman
{
    public const MODUL = 'Broadcast Internal';

    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;

    /** Kolom keadaan => label di teks aksi ubah. */
    private const LABEL = [
        'judul' => 'judul',
        'panjang_isi' => 'isi',
        'tipe' => 'tipe',
        'sasaran' => 'sasaran',
        'tgl_mulai' => 'tanggal mulai',
        'tgl_selesai' => 'tanggal selesai',
    ];

    /**
     * @return array<string, mixed>
     */
    public function keadaan(Pengumuman $p): array
    {
        return [
            'id' => $p->id,
            'judul' => $p->judul,
            'panjang_isi' => mb_strlen((string) $p->konten),
            'sidik_isi' => hash('sha256', (string) $p->konten),
            'tipe' => $p->tipe_banner,
            'sasaran' => (string) $p->target_audiens,
            'tgl_mulai' => substr((string) $p->tgl_mulai, 0, 10),
            'tgl_selesai' => substr((string) $p->tgl_selesai, 0, 10),
            'sumber' => $p->sumber ?? Pengumuman::SUMBER_MANUAL,
            'is_aktif' => (bool) $p->is_aktif,
        ];
    }

    public function buat(Pengumuman $p): void
    {
        $this->catat("Buat pengumuman #{$p->id} ({$p->tipe_banner}, {$p->target_audiens})", null, $this->keadaan($p));
    }

    /** @param  array<string, mixed>  $lama  keadaan() sebelum diubah */
    public function ubah(array $lama, Pengumuman $p): void
    {
        $baru = $this->keadaan($p);
        // Isi dianggap berubah bila sidiknya berbeda walau panjangnya sama
        $berubah = array_keys(array_filter(self::LABEL, fn ($_, $k) => $k === 'panjang_isi'
            ? $lama['sidik_isi'] !== $baru['sidik_isi']
            : $lama[$k] !== $baru[$k], ARRAY_FILTER_USE_BOTH));
        if ($berubah === []) {
            return;
        }

        $ambil = fn (array $k) => ['id' => $k['id']] + array_intersect_key($k, array_flip($berubah));
        $this->catat(
            "Ubah pengumuman #{$p->id}: ".implode(', ', array_map(fn ($k) => self::LABEL[$k], $berubah)),
            $ambil($lama),
            $ambil($baru),
        );
    }

    public function cabut(Pengumuman $p): void
    {
        $this->catat(
            "Cabut pengumuman #{$p->id}",
            ['id' => $p->id, 'judul' => $p->judul, 'is_aktif' => true],
            ['id' => $p->id, 'judul' => $p->judul, 'is_aktif' => false],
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
