<?php

namespace Tests\Feature\Kepegawaian;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Command absensi:pindahkan-foto-privat: foto lama di disk public pindah ke disk privat (nama acak),
 * kolom path ikut diperbarui, berkas yatim dikarantina, idempoten, dan bisa dikembalikan.
 */
class PindahkanFotoAbsensiPrivatTest extends KeuanganTestCase
{
    private const LAMA_MASUK = 'absensi/11_masuk_20261118_095900.jpg';

    private const LAMA_KELUAR = 'absensi/11_keluar_20261118_095914.jpg';

    private const YATIM = 'absensi/13_masuk_20261105_153039.jpg';

    private int $absensiId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        [, $kid] = $this->buatUser(6);
        $this->absensiId = DB::table('absensis')->insertGetId([
            'karyawan_id' => $kid, 'tanggal' => '2026-11-18', 'status' => 'Terlambat',
            'foto_masuk_path' => self::LAMA_MASUK, 'foto_keluar_path' => self::LAMA_KELUAR,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        Storage::disk('public')->put(self::LAMA_MASUK, 'isi-masuk');
        Storage::disk('public')->put(self::LAMA_KELUAR, 'isi-keluar');
        Storage::disk('public')->put(self::YATIM, 'isi-yatim');
    }

    /** @return array{foto_masuk_path: string, foto_keluar_path: string} */
    private function pathDb(): array
    {
        return (array) DB::table('absensis')->where('id', $this->absensiId)->first(['foto_masuk_path', 'foto_keluar_path']);
    }

    public function test_dry_run_tidak_mengubah_berkas_maupun_db(): void
    {
        $this->artisan('absensi:pindahkan-foto-privat', ['--dry-run' => true])
            ->expectsOutputToContain('Foto dirujuk DB yang akan dipindah: 2')
            ->expectsOutputToContain('Berkas yatim yang akan dikarantina: 1')
            ->assertSuccessful();

        $this->assertSame(['foto_masuk_path' => self::LAMA_MASUK, 'foto_keluar_path' => self::LAMA_KELUAR], $this->pathDb());
        $this->assertCount(3, Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_memindahkan_foto_ke_disk_privat_dan_mengkarantina_yatim(): void
    {
        $this->artisan('absensi:pindahkan-foto-privat')->assertSuccessful();

        $path = $this->pathDb();
        $polaUuid = '#^absensi/2026/11/[0-9a-f-]{36}\.jpg$#';
        $this->assertMatchesRegularExpression($polaUuid, $path['foto_masuk_path']);
        $this->assertMatchesRegularExpression($polaUuid, $path['foto_keluar_path']);
        $this->assertSame('isi-masuk', Storage::disk('local')->get($path['foto_masuk_path']));
        $this->assertSame('isi-keluar', Storage::disk('local')->get($path['foto_keluar_path']));

        $this->assertSame('isi-yatim', Storage::disk('local')->get('absensi/_yatim/13_masuk_20261105_153039.jpg'));
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertCount(1, Storage::disk('local')->files('absensi'), 'Satu berkas pemetaan di absensi/');
    }

    public function test_dijalankan_ulang_tidak_mengubah_apa_pun(): void
    {
        $this->artisan('absensi:pindahkan-foto-privat')->assertSuccessful();
        $pathSetelahPertama = $this->pathDb();
        $berkasSetelahPertama = Storage::disk('local')->allFiles();

        $this->artisan('absensi:pindahkan-foto-privat')
            ->expectsOutputToContain('Tidak ada foto yang perlu dipindahkan.')
            ->assertSuccessful();

        $this->assertSame($pathSetelahPertama, $this->pathDb());
        $this->assertSame($berkasSetelahPertama, Storage::disk('local')->allFiles());
    }

    public function test_kembalikan_memulihkan_berkas_dan_path(): void
    {
        $this->artisan('absensi:pindahkan-foto-privat')->assertSuccessful();
        $pemetaan = Storage::disk('local')->files('absensi')[0];

        $this->artisan('absensi:pindahkan-foto-privat', ['--kembalikan' => $pemetaan])->assertSuccessful();

        $this->assertSame(['foto_masuk_path' => self::LAMA_MASUK, 'foto_keluar_path' => self::LAMA_KELUAR], $this->pathDb());
        $this->assertSame('isi-masuk', Storage::disk('public')->get(self::LAMA_MASUK));
        $this->assertSame('isi-keluar', Storage::disk('public')->get(self::LAMA_KELUAR));
        $this->assertSame('isi-yatim', Storage::disk('public')->get(self::YATIM));
        $this->assertSame([$pemetaan.'.dikembalikan'], Storage::disk('local')->allFiles());
    }

    public function test_foto_yang_hilang_di_disk_public_dilewati_tanpa_mengubah_path(): void
    {
        Storage::disk('public')->delete(self::LAMA_KELUAR);

        $this->artisan('absensi:pindahkan-foto-privat')
            ->expectsOutputToContain('Berkas tidak ditemukan di disk public, dilewati')
            ->assertSuccessful();

        $this->assertSame(self::LAMA_KELUAR, $this->pathDb()['foto_keluar_path']);
        $this->assertMatchesRegularExpression('#^absensi/2026/11/#', $this->pathDb()['foto_masuk_path']);
    }
}
