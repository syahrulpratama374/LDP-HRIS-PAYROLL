<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Berkas TTD/lampiran yang tidak lagi dirujuk DB (persetujuan direset, draf dihapus) dipindah ke
 * karantina di disk privat, bukan dihapus. Penghapusan permanen hanya atas keputusan HC.
 */
class KarantinaBerkasPersuratan
{
    public const DISK = 'local';

    public const FOLDER = 'persuratan/_yatim';

    /**
     * @param  array<int, ?string>  $paths  path di disk privat (atau disk public untuk berkas lama)
     * @param  string  $jenis  'ttd' atau 'lampiran'
     */
    public function karantina(array $paths, string $jenis): void
    {
        $privat = Storage::disk(self::DISK);
        $public = Storage::disk('public');

        foreach (array_filter($paths) as $path) {
            $tujuan = self::FOLDER."/{$jenis}/".basename($path);
            if ($privat->exists($tujuan)) {
                $tujuan = self::FOLDER."/{$jenis}/".Str::uuid().'_'.basename($path);
            }

            if ($privat->exists($path)) {
                $privat->move($path, $tujuan);
            } elseif ($public->exists($path)) {
                $privat->put($tujuan, (string) $public->get($path));
                $public->delete($path);
            }
        }
    }
}
