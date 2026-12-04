<?php

namespace Tests\Feature\Persuratan;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Command persuratan:pindahkan-berkas-privat: TTD dan lampiran lama di disk public pindah ke disk privat
 * (nama acak), kolom path ikut diperbarui, berkas yatim dikarantina (bukan dihapus), idempoten, bisa dikembalikan.
 */
class PindahkanBerkasPersuratanPrivatTest extends PersuratanTestCase
{
    private const TTD_LAMA = 'persuratan/ttd/ttd_approval_1_1795102328.png';

    private const LAMPIRAN_LAMA = 'persuratan/lampiran/v1N9JwJ1wqkaBIZzStYFwnYN0lgRXzxO.pdf';

    private const TTD_YATIM = 'persuratan/ttd/ttd_approval_11_1793538217.png';

    private const LAMPIRAN_YATIM = 'persuratan/lampiran/yatimAbc.png';

    private const LOGO_LAYOUT = 'persuratan/layout/logo.png';

    private int $langkahId;

    private int $lampiranId;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        $surat = $this->buatDraf($this->buatUser(6), 'SKET');
        $this->langkahId = DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->value('id');
        DB::table('approval_surat_keluars')->where('id', $this->langkahId)
            ->update(['jenis_ttd' => 'canvas', 'ttd_image_path' => self::TTD_LAMA]);
        $this->lampiranId = DB::table('lampiran_surat_keluars')->insertGetId([
            'surat_keluar_id' => $surat->id, 'nama_file_asli' => 'dasar.pdf', 'file_path' => self::LAMPIRAN_LAMA,
            'file_type' => 'pdf', 'file_size' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        Storage::disk('public')->put(self::TTD_LAMA, 'isi-ttd');
        Storage::disk('public')->put(self::LAMPIRAN_LAMA, 'isi-lampiran');
        Storage::disk('public')->put(self::TTD_YATIM, 'isi-ttd-yatim');
        Storage::disk('public')->put(self::LAMPIRAN_YATIM, 'isi-lampiran-yatim');
        Storage::disk('public')->put(self::LOGO_LAYOUT, 'logo'); // aset kop: tetap publik
    }

    /** @return array{0: ?string, 1: ?string} path TTD dan lampiran di DB */
    private function pathDb(): array
    {
        return [
            DB::table('approval_surat_keluars')->where('id', $this->langkahId)->value('ttd_image_path'),
            DB::table('lampiran_surat_keluars')->where('id', $this->lampiranId)->value('file_path'),
        ];
    }

    public function test_dry_run_tidak_mengubah_berkas_maupun_db(): void
    {
        $this->artisan('persuratan:pindahkan-berkas-privat', ['--dry-run' => true])
            ->expectsOutputToContain('Berkas dirujuk DB yang akan dipindah: 2')
            ->expectsOutputToContain('Berkas yatim yang akan dikarantina: 2')
            ->expectsOutputToContain('Dry run')
            ->assertSuccessful();

        $this->assertSame([self::TTD_LAMA, self::LAMPIRAN_LAMA], $this->pathDb());
        $this->assertCount(5, Storage::disk('public')->allFiles());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_memindahkan_berkas_ke_disk_privat_dan_mengkarantina_yatim(): void
    {
        $this->artisan('persuratan:pindahkan-berkas-privat')->assertSuccessful();

        [$ttd, $lampiran] = $this->pathDb();
        $this->assertMatchesRegularExpression('#^persuratan/ttd/\d{4}/\d{2}/[0-9a-f-]{36}\.png$#', $ttd);
        $this->assertMatchesRegularExpression('#^persuratan/lampiran/\d{4}/\d{2}/[0-9a-f-]{36}\.pdf$#', $lampiran);
        $this->assertSame('isi-ttd', Storage::disk('local')->get($ttd));
        $this->assertSame('isi-lampiran', Storage::disk('local')->get($lampiran));
        $this->assertSame('isi-ttd-yatim', Storage::disk('local')->get('persuratan/_yatim/ttd/'.basename(self::TTD_YATIM)));
        $this->assertSame('isi-lampiran-yatim', Storage::disk('local')->get('persuratan/_yatim/lampiran/'.basename(self::LAMPIRAN_YATIM)));

        // Hanya aset kop/layout yang tersisa di disk public
        $this->assertSame([self::LOGO_LAYOUT], Storage::disk('public')->allFiles());
        $this->assertCount(1, Storage::disk('local')->files('persuratan'));  // berkas pemetaan

        // Idempoten
        $this->artisan('persuratan:pindahkan-berkas-privat')
            ->expectsOutputToContain('Tidak ada berkas yang perlu dipindahkan.')->assertSuccessful();
        $this->assertSame([$ttd, $lampiran], $this->pathDb());
    }

    public function test_kembalikan_memulihkan_berkas_dan_path_lama(): void
    {
        $this->artisan('persuratan:pindahkan-berkas-privat')->assertSuccessful();
        $pemetaan = Storage::disk('local')->files('persuratan')[0];

        $this->artisan('persuratan:pindahkan-berkas-privat', ['--kembalikan' => $pemetaan])->assertSuccessful();

        $this->assertSame([self::TTD_LAMA, self::LAMPIRAN_LAMA], $this->pathDb());
        foreach ([self::TTD_LAMA => 'isi-ttd', self::LAMPIRAN_LAMA => 'isi-lampiran', self::TTD_YATIM => 'isi-ttd-yatim', self::LAMPIRAN_YATIM => 'isi-lampiran-yatim'] as $path => $isi) {
            $this->assertSame($isi, Storage::disk('public')->get($path));
        }
        $this->assertSame([$pemetaan.'.dikembalikan'], Storage::disk('local')->allFiles());
    }

    public function test_berkas_dirujuk_yang_hilang_dilewati_dengan_peringatan(): void
    {
        Storage::disk('public')->delete(self::LAMPIRAN_LAMA);

        $this->artisan('persuratan:pindahkan-berkas-privat')
            ->expectsOutputToContain('Berkas tidak ditemukan di disk public, dilewati: lampiran #'.$this->lampiranId)
            ->assertSuccessful();

        [$ttd, $lampiran] = $this->pathDb();
        Storage::disk('local')->assertExists($ttd);
        $this->assertSame(self::LAMPIRAN_LAMA, $lampiran);
    }
}
