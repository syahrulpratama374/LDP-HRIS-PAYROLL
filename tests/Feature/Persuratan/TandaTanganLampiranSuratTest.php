<?php

namespace Tests\Feature\Persuratan;

use App\Models\ApprovalSuratKeluar;
use App\Models\LampiranSuratKeluar;
use App\Models\SuratKeluar;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * P4 — tanda tangan & lampiran: unggahan TTD hanya gambar PNG/JPG asli, berkas di disk privat dengan nama
 * acak, dibuka lewat route ber-Gate lihat-surat-keluar, PDF membaca TTD di server, berkas lama dikarantina.
 */
class TandaTanganLampiranSuratTest extends PersuratanTestCase
{
    private const POLA_TTD = '#^persuratan/ttd/\d{4}/\d{2}/[0-9a-f-]{36}\.(png|jpg)$#';

    private User $pembuat;

    private SuratKeluar $surat;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->pembuat = $this->buatUser(6);
        $this->surat = $this->buatDraf($this->pembuat, 'SKET');
    }

    private function langkah(?SuratKeluar $surat = null): ApprovalSuratKeluar
    {
        return ApprovalSuratKeluar::where('surat_keluar_id', ($surat ?? $this->surat)->id)->orderBy('urutan_langkah')->firstOrFail();
    }

    private function pngBiner(int $lebar = 300, int $tinggi = 100): string
    {
        $gambar = imagecreatetruecolor($lebar, $tinggi);
        ob_start();
        imagepng($gambar);

        return (string) ob_get_clean();
    }

    private function setujuiDenganUnggahan(UploadedFile $berkas, ?User $oleh = null)
    {
        return $this->actingAs($oleh ?? $this->ceo())->post(route('keluar.approve', $this->surat->id), [
            'jenis_ttd' => 'upload_gambar', 'ttd_file' => $berkas,
        ]);
    }

    public function test_unggah_ttd_gambar_tersimpan_di_disk_privat_dengan_nama_acak(): void
    {
        $this->setujuiDenganUnggahan(UploadedFile::fake()->image('tanda-tangan-ceo.PNG', 400, 150))
            ->assertSessionHasNoErrors()->assertSessionHas('success');

        $langkah = $this->langkah();
        $this->assertSame(['Disetujui', 'upload_gambar'], [$langkah->status, $langkah->jenis_ttd]);
        $this->assertMatchesRegularExpression(self::POLA_TTD, $langkah->ttd_image_path);
        Storage::disk('local')->assertExists($langkah->ttd_image_path);
        $this->assertSame([], Storage::disk('public')->allFiles());
        $this->assertSame('Terbit', $this->surat->fresh()->status);
    }

    public function test_ttd_kanvas_tersimpan_di_disk_privat(): void
    {
        $this->actingAs($this->ceo())->post(route('keluar.approve', $this->surat->id), [
            'jenis_ttd' => 'canvas', 'ttd_base64' => 'data:image/png;base64,'.base64_encode($this->pngBiner()),
        ])->assertSessionHasNoErrors();

        $path = $this->langkah()->ttd_image_path;
        $this->assertMatchesRegularExpression(self::POLA_TTD, $path);
        $this->assertSame($this->pngBiner(), Storage::disk('local')->get($path));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /** @return array<string, array{0: \Closure(): UploadedFile, 1: string}> */
    public static function berkasTtdTidakSah(): array
    {
        $gambar = 'Tanda tangan harus berupa gambar PNG atau JPG.';

        return [
            'html berekstensi png' => [fn () => UploadedFile::fake()->createWithContent('ttd.png', '<html><script>alert(1)</script></html>'), $gambar],
            'skrip php' => [fn () => UploadedFile::fake()->createWithContent('ttd.php', '<?php echo 1;'), $gambar],
            'svg' => [fn () => UploadedFile::fake()->createWithContent('ttd.svg', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>'), $gambar],
            'gif' => [fn () => UploadedFile::fake()->image('ttd.gif', 200, 80), $gambar],
            'lebih dari 1 MB' => [fn () => UploadedFile::fake()->image('ttd.png', 400, 150)->size(1100), 'Ukuran gambar tanda tangan maksimal 1 MB.'],
            'lebih dari 2000 piksel' => [fn () => UploadedFile::fake()->image('ttd.png', 2500, 300), 'Ukuran gambar tanda tangan maksimal 2000 × 2000 piksel.'],
        ];
    }

    #[DataProvider('berkasTtdTidakSah')]
    public function test_unggahan_ttd_yang_bukan_gambar_sah_ditolak(\Closure $berkas, string $pesan): void
    {
        $this->setujuiDenganUnggahan($berkas())->assertSessionHasErrors(['ttd_file' => $pesan]);

        $this->assertSame('Menunggu', $this->langkah()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_jenis_unggah_tanpa_berkas_dan_kanvas_rusak_ditolak(): void
    {
        $this->actingAs($this->ceo())->post(route('keluar.approve', $this->surat->id), ['jenis_ttd' => 'upload_gambar'])
            ->assertSessionHasErrors(['ttd_file' => 'Pilih berkas gambar tanda tangan.']);
        $this->actingAs($this->ceo())->post(route('keluar.approve', $this->surat->id), [
            'jenis_ttd' => 'canvas', 'ttd_base64' => 'data:image/png;base64,'.base64_encode('<script>alert(1)</script>'),
        ])->assertSessionHasErrors(['ttd_base64' => 'Gambar tanda tangan dari kanvas tidak terbaca.']);
        $this->actingAs($this->ceo())->post(route('keluar.approve', $this->surat->id), ['jenis_ttd' => 'tinta_basah'])
            ->assertSessionHasErrors('jenis_ttd');

        $this->assertSame('Menunggu', $this->langkah()->status);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_ttd_dibuka_lewat_route_hanya_oleh_yang_boleh_melihat_surat(): void
    {
        $this->setujuiDenganUnggahan(UploadedFile::fake()->image('ttd.png', 300, 100));
        $url = route('keluar.ttd', [$this->surat->id, $this->langkah()->id]);

        $this->actingAs($this->pembuat)->get($url)->assertOk()
            ->assertHeader('Content-Type', 'image/png')
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('Cache-Control', 'no-store, private');
        $this->actingAs($this->buatUser(4, $this->deptSls))->get($url)->assertForbidden();

        // Langkah milik surat lain tidak bisa dibuka lewat id surat ini
        $lain = $this->buatDraf($this->buatUser(6), 'SKET');
        $this->actingAs($this->pembuat)->get(route('keluar.ttd', [$this->surat->id, $this->langkah($lain)->id]))->assertNotFound();

        $this->app['auth']->forgetGuards();
        $this->get($url)->assertRedirect(route('login'));
    }

    /** Ditemukan saat cek browser P4: folder privat tidak bisa ditulis → sebelumnya error 500 mentah. */
    public function test_gagal_menyimpan_berkas_ttd_memberi_pesan_bukan_error_500(): void
    {
        $diskRusak = \Mockery::mock(Filesystem::class);
        $diskRusak->shouldReceive('put')->andThrow(new \RuntimeException('Unable to create a directory'));
        $diskRusak->shouldReceive('delete')->andReturnTrue();
        Storage::set(ApprovalSuratKeluar::DISK_TTD, $diskRusak);

        $this->setujuiDenganUnggahan(UploadedFile::fake()->image('ttd.png', 300, 100))
            ->assertRedirect()
            ->assertSessionHas('error', 'Terjadi kesalahan sistem saat menyimpan persetujuan. Silakan coba lagi atau hubungi Admin.');

        $this->assertSame(['Menunggu', null], [$this->langkah()->status, $this->langkah()->ttd_image_path]);
    }

    public function test_daftar_surat_tidak_mengirim_path_berkas(): void
    {
        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $this->surat->template_id, 'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => '<p>isi</p>', 'lampirans' => [UploadedFile::fake()->create('dasar.pdf', 20, 'application/pdf')],
        ])->assertSessionHasNoErrors();
        $this->setujuiDenganUnggahan(UploadedFile::fake()->image('ttd.png', 300, 100));

        $this->actingAs($this->pembuat)->get(route('keluar.index'))->assertInertia(function (Assert $p) {
            foreach ($p->toArray()['props']['suratKeluars']['data'] as $surat) {
                foreach ($surat['lampirans'] as $lampiran) {
                    $this->assertArrayNotHasKey('file_path', $lampiran);
                }
                foreach ($surat['approvals'] as $langkah) {
                    $this->assertArrayNotHasKey('ttd_image_path', $langkah);
                }
            }
        });
    }

    public function test_lampiran_tersimpan_privat_dan_dibuka_lewat_route_ber_gate(): void
    {
        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $this->surat->template_id, 'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => '<p>isi</p>', 'lampirans' => [UploadedFile::fake()->create('SK Direksi.pdf', 20, 'application/pdf')],
        ])->assertSessionHasNoErrors();

        $lampiran = LampiranSuratKeluar::firstOrFail();
        $this->assertMatchesRegularExpression('#^persuratan/lampiran/\d{4}/\d{2}/[0-9a-f-]{36}\.pdf$#', $lampiran->file_path);
        Storage::disk('local')->assertExists($lampiran->file_path);
        $this->assertSame([], Storage::disk('public')->allFiles());

        $url = route('keluar.lampiran', [$lampiran->surat_keluar_id, $lampiran->id]);
        $this->actingAs($this->pembuat)->get($url)->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertDownload('SK Direksi.pdf');
        $this->actingAs($this->buatUser(4, $this->deptSls))->get($url)->assertForbidden();
    }

    /** HTML PDF surat yang benar-benar dirender (lewat DomPDF asli). */
    private function htmlPdf(SuratKeluar $surat): string
    {
        $html = null;
        $pdfAsli = app('dompdf.wrapper');
        Pdf::shouldReceive('loadView')->once()->andReturnUsing(function ($view, $data) use (&$html, $pdfAsli) {
            $html = view($view, $data)->render();

            return $pdfAsli->loadHTML($html);
        });
        $this->actingAs($this->ceo())->get(route('keluar.pdf', $surat->id))->assertOk();

        return (string) $html;
    }

    public function test_pdf_menampilkan_ttd_dari_disk_privat(): void
    {
        $this->setujuiDenganUnggahan(UploadedFile::fake()->image('ttd.png', 300, 100));
        $isi = Storage::disk('local')->get($this->langkah()->ttd_image_path);

        $this->assertStringContainsString('data:image/png;base64,'.base64_encode($isi), $this->htmlPdf($this->surat));
    }

    public function test_pdf_masih_menampilkan_ttd_lama_yang_belum_dipindahkan_dari_disk_public(): void
    {
        $this->setujui($this->surat);
        Storage::disk('public')->put('persuratan/ttd/ttd_approval_lama.png', $this->pngBiner(120, 40));
        DB::table('approval_surat_keluars')->where('surat_keluar_id', $this->surat->id)
            ->update(['jenis_ttd' => 'canvas', 'ttd_image_path' => 'persuratan/ttd/ttd_approval_lama.png']);

        $this->assertStringContainsString(base64_encode($this->pngBiner(120, 40)), $this->htmlPdf($this->surat));
    }

    public function test_ttd_dari_persetujuan_yang_direset_dikarantina_bukan_dihapus(): void
    {
        $managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $surat = $this->buatDraf($this->pembuat, 'SKT', 'LDP-HC', $this->jabatanManager);
        DB::table('approval_surat_keluars')->insert([
            'surat_keluar_id' => $surat->id, 'urutan_langkah' => 2, 'jabatan_id' => $this->jabatanDirut,
            'label_ttd' => 'Menyetujui', 'status' => 'Menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->actingAs($managerHc)->post(route('keluar.approve', $surat->id), [
            'jenis_ttd' => 'upload_gambar', 'ttd_file' => UploadedFile::fake()->image('ttd.png', 300, 100),
        ])->assertSessionHasNoErrors();
        $pathTtd = $this->langkah($surat)->ttd_image_path;
        $isi = Storage::disk('local')->get($pathTtd);

        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), [
            'unit_penerbit_id' => $surat->unit_penerbit_id, 'isi_surat_final' => '<p>isi diganti</p>',
        ])->assertSessionHasNoErrors();

        $this->assertNull($this->langkah($surat)->ttd_image_path);
        Storage::disk('local')->assertMissing($pathTtd);
        $this->assertSame($isi, Storage::disk('local')->get('persuratan/_yatim/ttd/'.basename($pathTtd)));
    }

    public function test_hapus_draf_mengkarantina_lampirannya(): void
    {
        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $this->surat->template_id, 'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => '<p>isi</p>', 'lampirans' => [UploadedFile::fake()->create('dasar.pdf', 20, 'application/pdf')],
        ]);
        $lampiran = LampiranSuratKeluar::firstOrFail();

        $this->actingAs($this->pembuat)->delete(route('keluar.destroy', $lampiran->surat_keluar_id))->assertRedirect(route('keluar.index'));

        Storage::disk('local')->assertMissing($lampiran->file_path);
        Storage::disk('local')->assertExists('persuratan/_yatim/lampiran/'.basename($lampiran->file_path));
    }

    public function test_migrasi_jenis_ttd_menerima_upload_gambar_dan_bisa_dibalik_bila_belum_dipakai(): void
    {
        $migrasi = require database_path('migrations/2026_12_04_163504_tambah_upload_gambar_ke_jenis_ttd_approval_surat_keluars.php');

        $migrasi->down();
        $this->assertFalse($this->jenisTtdDiterima('upload_gambar'));
        $this->assertTrue($this->jenisTtdDiterima('canvas'));

        $migrasi->up();
        $this->assertTrue($this->jenisTtdDiterima('upload_gambar'));

        // Ada data upload_gambar: down() menolak agar data tidak rusak
        DB::table('approval_surat_keluars')->where('id', $this->langkah()->id)->update(['jenis_ttd' => 'upload_gambar']);
        try {
            $migrasi->down();
            $this->fail('down() seharusnya menolak saat ada data upload_gambar.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('upload_gambar', $e->getMessage());
        }
        $this->assertSame('upload_gambar', $this->langkah()->jenis_ttd);
    }

    private function jenisTtdDiterima(string $jenis): bool
    {
        $id = $this->langkah()->id;
        try {
            DB::table('approval_surat_keluars')->where('id', $id)->update(['jenis_ttd' => $jenis]);

            return true;
        } catch (QueryException) {
            return false;
        } finally {
            DB::table('approval_surat_keluars')->where('id', $id)->update(['jenis_ttd' => null]);
        }
    }
}
