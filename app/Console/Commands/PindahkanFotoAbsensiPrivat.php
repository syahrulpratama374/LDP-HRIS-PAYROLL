<?php

namespace App\Console\Commands;

use App\Models\Absensi;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Memindahkan swafoto presensi lama dari disk `public` (dapat dibuka tanpa login lewat /storage)
 * ke disk privat dengan nama acak, lalu memperbarui kolom path di `absensis`.
 *
 * - Berkas yang dirujuk DB → absensi/{Y}/{m}/{uuid}.jpg (kolom foto_*_path ikut diperbarui).
 * - Berkas di folder absensi/ yang tidak dirujuk DB (yatim) → karantina absensi/_yatim/ (nama asli),
 *   untuk dihapus setelah konfirmasi HC.
 * - Pemetaan lama → baru disimpan di disk privat (absensi/_pemetaan_*.json) untuk --kembalikan.
 * - Idempoten: path yang sudah ada di disk privat dilewati.
 *
 * Jalankan setelah backup tabel `absensis` dan folder storage/app/public/absensi.
 */
class PindahkanFotoAbsensiPrivat extends Command
{
    public const FOLDER_LAMA = 'absensi';

    public const FOLDER_YATIM = 'absensi/_yatim';

    protected $signature = 'absensi:pindahkan-foto-privat
        {--dry-run : Hanya tampilkan rencana, tanpa mengubah berkas atau DB}
        {--kembalikan= : Path berkas pemetaan di disk privat (mis. absensi/_pemetaan_20261202_120000.json) untuk membatalkan pemindahan}';

    protected $description = 'Pindahkan swafoto presensi dari disk public ke disk privat (nama acak); berkas yatim ke karantina absensi/_yatim';

    public function handle(): int
    {
        if ($this->option('kembalikan')) {
            return $this->kembalikan((string) $this->option('kembalikan'));
        }

        $public = Storage::disk('public');
        $privat = Storage::disk(Absensi::DISK_FOTO);

        [$rencanaBaris, $hilang] = $this->rencanaBaris($public, $privat);
        $rencanaYatim = $this->rencanaYatim($public, $privat);

        $this->tampilkanRencana($rencanaBaris, $rencanaYatim, $hilang);

        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada berkas atau data yang diubah.');

            return self::SUCCESS;
        }

        if ($rencanaBaris === [] && $rencanaYatim === []) {
            $this->info('Tidak ada foto yang perlu dipindahkan.');

            return self::SUCCESS;
        }

        $disalin = [];
        try {
            foreach ([...$rencanaBaris, ...$rencanaYatim] as $item) {
                $this->salinTerverifikasi($public, $item['lama'], $privat, $item['baru']);
                $disalin[] = $item['baru'];
            }

            DB::transaction(function () use ($rencanaBaris) {
                foreach ($rencanaBaris as $item) {
                    $this->gantiPath($item['absensi_id'], $item['kolom'], $item['lama'], $item['baru']);
                }
            });
        } catch (Throwable $e) {
            foreach ($disalin as $path) {
                $privat->delete($path);
            }
            $this->error('Gagal, semua perubahan dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $berkasPemetaan = self::FOLDER_LAMA.'/_pemetaan_'.now()->format('Ymd_His').'.json';
        $privat->put($berkasPemetaan, json_encode([
            'dibuat' => now()->toDateTimeString(),
            'baris' => $rencanaBaris,
            'yatim' => $rencanaYatim,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        foreach ([...$rencanaBaris, ...$rencanaYatim] as $item) {
            $public->delete($item['lama']);
        }

        $this->info(sprintf(
            'Selesai: %d foto dirujuk DB dipindah, %d berkas yatim dikarantina di %s. Pemetaan: %s',
            count($rencanaBaris), count($rencanaYatim), self::FOLDER_YATIM, $berkasPemetaan
        ));

        return self::SUCCESS;
    }

    /**
     * Foto yang dirujuk DB dan masih ada di disk public.
     *
     * @return array{0: array<int, array{absensi_id: int, kolom: string, lama: string, baru: string}>, 1: array<int, string>}
     */
    private function rencanaBaris(Filesystem $public, Filesystem $privat): array
    {
        $rencana = [];
        $hilang = [];

        Absensi::query()
            ->where(fn ($q) => $q->whereNotNull('foto_masuk_path')->orWhereNotNull('foto_keluar_path'))
            ->orderBy('id')
            ->each(function (Absensi $absensi) use ($public, $privat, &$rencana, &$hilang) {
                foreach (Absensi::KOLOM_FOTO as $kolom) {
                    $lama = $absensi->getAttribute($kolom);
                    if (! $lama || $privat->exists($lama)) {
                        continue; // kosong, atau sudah dipindah
                    }
                    if (! $public->exists($lama)) {
                        $hilang[] = "absensi #{$absensi->id} {$kolom}: {$lama}";

                        continue;
                    }
                    $rencana[] = [
                        'absensi_id' => $absensi->id,
                        'kolom' => $kolom,
                        'lama' => $lama,
                        'baru' => Absensi::pathFotoBaru($absensi->tanggal ?? now()),
                    ];
                }
            });

        return [$rencana, $hilang];
    }

    /**
     * Berkas di folder absensi/ (disk public) yang tidak dirujuk baris mana pun.
     *
     * @return array<int, array{lama: string, baru: string}>
     */
    private function rencanaYatim(Filesystem $public, Filesystem $privat): array
    {
        $dirujuk = Absensi::query()->get(['foto_masuk_path', 'foto_keluar_path'])
            ->flatMap(fn (Absensi $a) => [$a->getAttribute('foto_masuk_path'), $a->getAttribute('foto_keluar_path')])
            ->filter()->flip();

        $rencana = [];
        foreach ($public->files(self::FOLDER_LAMA) as $lama) {
            if ($dirujuk->has($lama)) {
                continue;
            }
            $baru = self::FOLDER_YATIM.'/'.basename($lama);
            if ($privat->exists($baru)) {
                $this->warn("Lewati yatim {$lama}: {$baru} sudah ada di disk privat.");

                continue;
            }
            $rencana[] = ['lama' => $lama, 'baru' => $baru];
        }

        return $rencana;
    }

    /**
     * @param  array<int, array<string, mixed>>  $rencanaBaris
     * @param  array<int, array<string, string>>  $rencanaYatim
     * @param  array<int, string>  $hilang
     */
    private function tampilkanRencana(array $rencanaBaris, array $rencanaYatim, array $hilang): void
    {
        $this->info('Foto dirujuk DB yang akan dipindah: '.count($rencanaBaris));
        if ($rencanaBaris !== []) {
            $this->table(['absensi_id', 'kolom', 'lama', 'baru'], $rencanaBaris);
        }

        $this->info('Berkas yatim yang akan dikarantina: '.count($rencanaYatim));
        if ($rencanaYatim !== []) {
            $this->table(['lama', 'baru'], $rencanaYatim);
        }

        foreach ($hilang as $baris) {
            $this->warn("Berkas tidak ditemukan di disk public, dilewati: {$baris}");
        }
    }

    private function salinTerverifikasi(Filesystem $dari, string $pathDari, Filesystem $ke, string $pathKe): void
    {
        $isi = $dari->get($pathDari);
        if ($isi === null || ! $ke->put($pathKe, $isi) || ! hash_equals(hash('sha256', $isi), hash('sha256', (string) $ke->get($pathKe)))) {
            throw new RuntimeException("Salinan {$pathDari} → {$pathKe} tidak sama dengan aslinya.");
        }
    }

    private function gantiPath(int $absensiId, string $kolom, string $dari, string $ke): void
    {
        if (! in_array($kolom, Absensi::KOLOM_FOTO, true)) {
            throw new RuntimeException("Kolom tidak dikenal: {$kolom}");
        }

        // Query builder agar updated_at tidak ikut berubah
        $diubah = DB::table('absensis')->where('id', $absensiId)->where($kolom, $dari)->update([$kolom => $ke]);
        if ($diubah !== 1) {
            throw new RuntimeException("Absensi #{$absensiId} {$kolom} berubah sejak rencana dibuat.");
        }
    }

    /** Batalkan pemindahan berdasarkan berkas pemetaan: berkas kembali ke disk public, kolom path kembali. */
    private function kembalikan(string $berkasPemetaan): int
    {
        $public = Storage::disk('public');
        $privat = Storage::disk(Absensi::DISK_FOTO);

        if (! $privat->exists($berkasPemetaan)) {
            $this->error("Berkas pemetaan tidak ditemukan di disk privat: {$berkasPemetaan}");

            return self::FAILURE;
        }

        $pemetaan = json_decode((string) $privat->get($berkasPemetaan), true);
        $semua = [...($pemetaan['baris'] ?? []), ...($pemetaan['yatim'] ?? [])];

        $disalin = [];
        try {
            foreach ($semua as $item) {
                $this->salinTerverifikasi($privat, $item['baru'], $public, $item['lama']);
                $disalin[] = $item['lama'];
            }

            DB::transaction(function () use ($pemetaan) {
                foreach ($pemetaan['baris'] ?? [] as $item) {
                    $this->gantiPath((int) $item['absensi_id'], $item['kolom'], $item['baru'], $item['lama']);
                }
            });
        } catch (Throwable $e) {
            foreach ($disalin as $path) {
                $public->delete($path);
            }
            $this->error('Gagal mengembalikan, tidak ada yang diubah: '.$e->getMessage());

            return self::FAILURE;
        }

        foreach ($semua as $item) {
            $privat->delete($item['baru']);
        }
        $privat->move($berkasPemetaan, $berkasPemetaan.'.dikembalikan');

        $this->info(sprintf('Dikembalikan: %d foto dirujuk DB, %d berkas yatim.', count($pemetaan['baris'] ?? []), count($pemetaan['yatim'] ?? [])));

        return self::SUCCESS;
    }
}
