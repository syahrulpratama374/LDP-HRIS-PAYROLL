<?php

namespace App\Console\Commands;

use App\Models\ApprovalSuratKeluar;
use App\Models\LampiranSuratKeluar;
use App\Services\KarantinaBerkasPersuratan;
use Illuminate\Console\Command;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Memindahkan gambar TTD dan lampiran Surat Keluar lama dari disk `public` (terbuka lewat /storage tanpa
 * login, nama dapat ditebak) ke disk privat dengan nama acak, lalu memperbarui kolom path di DB.
 *
 * - Berkas dirujuk DB → persuratan/{ttd|lampiran}/{Y}/{m}/{uuid}.{ext} (kolom path ikut diperbarui).
 * - Berkas di folder persuratan/ttd dan persuratan/lampiran yang tidak dirujuk DB (yatim) → karantina
 *   persuratan/_yatim/{ttd|lampiran}/ (nama asli), untuk dihapus setelah konfirmasi HC.
 * - Aset kop (persuratan/layout) tidak disentuh: logo dan kop memang publik.
 * - Pemetaan lama → baru disimpan di disk privat (persuratan/_pemetaan_*.json) untuk --kembalikan.
 * - Idempoten: path yang sudah ada di disk privat dilewati.
 *
 * Jalankan setelah backup tabel approval_surat_keluars, lampiran_surat_keluars dan folder
 * storage/app/public/persuratan.
 */
class PindahkanBerkasPersuratanPrivat extends Command
{
    /** jenis => [tabel, kolom path, folder lama di disk public] */
    private const JENIS = [
        'ttd' => ['approval_surat_keluars', 'ttd_image_path', 'persuratan/ttd'],
        'lampiran' => ['lampiran_surat_keluars', 'file_path', 'persuratan/lampiran'],
    ];

    protected $signature = 'persuratan:pindahkan-berkas-privat
        {--dry-run : Hanya tampilkan rencana, tanpa mengubah berkas atau DB}
        {--kembalikan= : Path berkas pemetaan di disk privat (mis. persuratan/_pemetaan_20261204_120000.json) untuk membatalkan pemindahan}';

    protected $description = 'Pindahkan TTD dan lampiran Surat Keluar dari disk public ke disk privat (nama acak); berkas yatim ke karantina persuratan/_yatim';

    public function handle(): int
    {
        if ($this->option('kembalikan')) {
            return $this->kembalikan((string) $this->option('kembalikan'));
        }

        $public = Storage::disk('public');
        $privat = Storage::disk(KarantinaBerkasPersuratan::DISK);

        [$rencanaBaris, $hilang] = $this->rencanaBaris($public, $privat);
        $rencanaYatim = $this->rencanaYatim($public, $privat);

        $this->tampilkanRencana($rencanaBaris, $rencanaYatim, $hilang);

        if ($this->option('dry-run')) {
            $this->info('Dry run: tidak ada berkas atau data yang diubah.');

            return self::SUCCESS;
        }

        if ($rencanaBaris === [] && $rencanaYatim === []) {
            $this->info('Tidak ada berkas yang perlu dipindahkan.');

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
                    $this->gantiPath($item['jenis'], (int) $item['id'], $item['lama'], $item['baru']);
                }
            });
        } catch (Throwable $e) {
            foreach ($disalin as $path) {
                $privat->delete($path);
            }
            $this->error('Gagal, semua perubahan dibatalkan: '.$e->getMessage());

            return self::FAILURE;
        }

        $berkasPemetaan = 'persuratan/_pemetaan_'.now()->format('Ymd_His').'.json';
        $privat->put($berkasPemetaan, json_encode([
            'dibuat' => now()->toDateTimeString(),
            'baris' => $rencanaBaris,
            'yatim' => $rencanaYatim,
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));

        foreach ([...$rencanaBaris, ...$rencanaYatim] as $item) {
            $public->delete($item['lama']);
        }

        $this->info(sprintf(
            'Selesai: %d berkas dirujuk DB dipindah, %d berkas yatim dikarantina di %s. Pemetaan: %s',
            count($rencanaBaris), count($rencanaYatim), KarantinaBerkasPersuratan::FOLDER, $berkasPemetaan
        ));

        return self::SUCCESS;
    }

    /**
     * Berkas yang dirujuk DB dan masih ada di disk public.
     *
     * @return array{0: array<int, array{jenis: string, id: int, lama: string, baru: string}>, 1: array<int, string>}
     */
    private function rencanaBaris(Filesystem $public, Filesystem $privat): array
    {
        $rencana = [];
        $hilang = [];

        foreach (self::JENIS as $jenis => [$tabel, $kolom]) {
            DB::table($tabel)->whereNotNull($kolom)->orderBy('id')->get(['id', $kolom])
                ->each(function ($baris) use ($jenis, $kolom, $public, $privat, &$rencana, &$hilang) {
                    $lama = $baris->{$kolom};
                    if ($privat->exists($lama)) {
                        return; // sudah dipindah
                    }
                    if (! $public->exists($lama)) {
                        $hilang[] = "{$jenis} #{$baris->id}: {$lama}";

                        return;
                    }
                    $rencana[] = ['jenis' => $jenis, 'id' => $baris->id, 'lama' => $lama, 'baru' => $this->pathBaru($jenis, $lama)];
                });
        }

        return [$rencana, $hilang];
    }

    private function pathBaru(string $jenis, string $lama): string
    {
        $ekstensi = strtolower(pathinfo($lama, PATHINFO_EXTENSION)) ?: 'bin';
        $ekstensi = $ekstensi === 'jpeg' ? 'jpg' : $ekstensi;

        return $jenis === 'ttd' ? ApprovalSuratKeluar::pathTtdBaru($ekstensi) : LampiranSuratKeluar::pathBaru($ekstensi);
    }

    /**
     * Berkas di folder persuratan/ttd dan persuratan/lampiran (disk public) yang tidak dirujuk baris mana pun.
     *
     * @return array<int, array{lama: string, baru: string}>
     */
    private function rencanaYatim(Filesystem $public, Filesystem $privat): array
    {
        $rencana = [];
        foreach (self::JENIS as $jenis => [$tabel, $kolom, $folder]) {
            $dirujuk = DB::table($tabel)->whereNotNull($kolom)->pluck($kolom)->flip();
            foreach ($public->allFiles($folder) as $lama) {
                if ($dirujuk->has($lama)) {
                    continue;
                }
                $baru = KarantinaBerkasPersuratan::FOLDER."/{$jenis}/".basename($lama);
                if ($privat->exists($baru)) {
                    $this->warn("Lewati yatim {$lama}: {$baru} sudah ada di disk privat.");

                    continue;
                }
                $rencana[] = ['lama' => $lama, 'baru' => $baru];
            }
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
        $this->info('Berkas dirujuk DB yang akan dipindah: '.count($rencanaBaris));
        if ($rencanaBaris !== []) {
            $this->table(['jenis', 'id', 'lama', 'baru'], $rencanaBaris);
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

    private function gantiPath(string $jenis, int $id, string $dari, string $ke): void
    {
        [$tabel, $kolom] = self::JENIS[$jenis] ?? throw new RuntimeException("Jenis tidak dikenal: {$jenis}");

        // Query builder agar updated_at tidak ikut berubah
        $diubah = DB::table($tabel)->where('id', $id)->where($kolom, $dari)->update([$kolom => $ke]);
        if ($diubah !== 1) {
            throw new RuntimeException("{$jenis} #{$id} berubah sejak rencana dibuat.");
        }
    }

    /** Batalkan pemindahan berdasarkan berkas pemetaan: berkas kembali ke disk public, kolom path kembali. */
    private function kembalikan(string $berkasPemetaan): int
    {
        $public = Storage::disk('public');
        $privat = Storage::disk(KarantinaBerkasPersuratan::DISK);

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
                    $this->gantiPath($item['jenis'], (int) $item['id'], $item['baru'], $item['lama']);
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

        $this->info(sprintf('Dikembalikan: %d berkas dirujuk DB, %d berkas yatim.', count($pemetaan['baris'] ?? []), count($pemetaan['yatim'] ?? [])));

        return self::SUCCESS;
    }
}
