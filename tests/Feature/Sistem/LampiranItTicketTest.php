<?php

namespace Tests\Feature\Sistem;

use App\Models\AuditTrail;
use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Lampiran tiket (K1, K2 SRS 21): gambar JPG/PNG diperiksa isinya, disimpan sebagai JPEG lewat GD di disk privat
 * dengan nama acak; PDF diperiksa isinya; hanya pelapor dan petugas (termasuk Admin) yang boleh membuka.
 */
class LampiranItTicketTest extends ItTicketTestCase
{
    private const BUKAN_LAMPIRAN = 'Lampiran harus berupa gambar JPG/PNG atau dokumen PDF.';

    private const POLA_PATH = '#^it_tickets/2026/12/[0-9a-f-]{36}\.(jpg|pdf)$#';

    private function lapor(User $pelapor, UploadedFile $berkas)
    {
        return $this->actingAs($pelapor)->post(route('ticket.store'), $this->isianTiket(['file_lampiran' => $berkas]));
    }

    /** @return array<string, array{0: \Closure(): UploadedFile}> */
    public static function gambarSah(): array
    {
        return [
            'jpg' => [fn () => UploadedFile::fake()->image('layar error.JPG', 800, 600)],
            'png' => [fn () => UploadedFile::fake()->image('layar.png', 640, 480)],
        ];
    }

    #[DataProvider('gambarSah')]
    public function test_gambar_disimpan_sebagai_jpeg_di_disk_privat_dengan_nama_acak(\Closure $berkas): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo('2026-12-04 10:00:00');

        $this->lapor($this->pelapor(), $berkas())
            ->assertRedirect(route('ticket.index'))
            ->assertSessionHas('success');

        $path = ItTicket::sole()->file_lampiran;
        $this->assertMatchesRegularExpression(self::POLA_PATH, $path);
        $this->assertStringEndsWith('.jpg', $path);
        $this->assertSame(IMAGETYPE_JPEG, getimagesizefromstring(Storage::disk('local')->get($path))[2]);
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    public function test_gambar_besar_diperkecil_sisi_terpanjang_1600_piksel(): void
    {
        Storage::fake('local');

        $this->lapor($this->pelapor(), UploadedFile::fake()->image('foto.jpg', 3200, 1200))->assertSessionHasNoErrors();

        [$lebar, $tinggi] = getimagesizefromstring(Storage::disk('local')->get(ItTicket::sole()->file_lampiran));
        $this->assertSame([1600, 600], [$lebar, $tinggi]);
    }

    public function test_pdf_disimpan_apa_adanya_di_disk_privat(): void
    {
        Storage::fake('local');
        Storage::fake('public');
        $this->travelTo('2026-12-04 10:00:00');
        $isi = "%PDF-1.4\n1 0 obj << /Type /Catalog >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF\n";

        $this->lapor($this->pelapor(), UploadedFile::fake()->createWithContent('log.pdf', $isi))->assertSessionHasNoErrors();

        $path = ItTicket::sole()->file_lampiran;
        $this->assertMatchesRegularExpression(self::POLA_PATH, $path);
        $this->assertStringEndsWith('.pdf', $path);
        $this->assertSame($isi, Storage::disk('local')->get($path));
        $this->assertSame([], Storage::disk('public')->allFiles());
    }

    /** @return array<string, array{0: \Closure(): UploadedFile}> */
    public static function berkasPalsu(): array
    {
        return [
            'html berekstensi png' => [fn () => UploadedFile::fake()->createWithContent('layar.png', '<html><script>alert(1)</script></html>')],
            'skrip php berekstensi jpg' => [fn () => UploadedFile::fake()->createWithContent('layar.jpg', '<?php echo 1;')],
            'teks berekstensi pdf' => [fn () => UploadedFile::fake()->createWithContent('log.pdf', 'bukan pdf')],
            'gif' => [fn () => UploadedFile::fake()->image('animasi.gif', 10, 10)],
        ];
    }

    #[DataProvider('berkasPalsu')]
    public function test_berkas_yang_isinya_bukan_gambar_atau_pdf_ditolak(\Closure $berkas): void
    {
        Storage::fake('local');

        $this->lapor($this->pelapor(), $berkas())->assertSessionHasErrors(['file_lampiran' => self::BUKAN_LAMPIRAN]);

        $this->assertDatabaseCount('it_tickets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_gambar_lebih_dari_5000_piksel_ditolak(): void
    {
        Storage::fake('local');

        $this->lapor($this->pelapor(), UploadedFile::fake()->image('panorama.png', 5001, 10))
            ->assertSessionHasErrors(['file_lampiran' => 'Ukuran gambar lampiran maksimal 5000 × 5000 piksel.']);

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_berkas_lebih_dari_2_mb_ditolak(): void
    {
        Storage::fake('local');

        $this->lapor($this->pelapor(), UploadedFile::fake()->image('foto.jpg', 100, 100)->size(2049))
            ->assertSessionHasErrors(['file_lampiran' => 'Ukuran lampiran maksimal 2 MB.']);

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_gagal_menyimpan_berkas_memberi_pesan_bukan_error_500(): void
    {
        $diskRusak = \Mockery::mock(Filesystem::class);
        $diskRusak->shouldReceive('put')->andThrow(new \RuntimeException('Unable to create a directory'));
        Storage::set('local', $diskRusak);

        $this->lapor($this->pelapor(), UploadedFile::fake()->image('layar.jpg', 100, 100))
            ->assertRedirect()
            ->assertSessionHas('error', 'Lampiran gagal disimpan. Silakan coba lagi atau hubungi Admin.');

        $this->assertDatabaseCount('it_tickets', 0);
    }

    public function test_lampiran_dihapus_bila_tiket_gagal_disimpan(): void
    {
        Storage::fake('local');
        // Audit Trail gagal di tengah transaksi → tiket batal, berkas yang sudah tertulis ikut dihapus
        AuditTrail::creating(fn () => throw new \RuntimeException('DB putus'));

        Exceptions::fake();

        $this->lapor($this->pelapor(), UploadedFile::fake()->image('layar.jpg', 100, 100))->assertServerError();

        Exceptions::assertReported(fn (\RuntimeException $e) => $e->getMessage() === 'DB putus');

        $this->assertDatabaseCount('it_tickets', 0);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    private function tiketDenganLampiran(User $pelapor, UploadedFile $berkas): ItTicket
    {
        $this->lapor($pelapor, $berkas)->assertSessionHasNoErrors();

        return ItTicket::latest('id')->firstOrFail();
    }

    public function test_pelapor_petugas_dan_admin_boleh_membuka_lampiran_gambar(): void
    {
        Storage::fake('local');
        $pelapor = $this->pelapor();
        $tiket = $this->tiketDenganLampiran($pelapor, UploadedFile::fake()->image('layar.png', 200, 100));
        $admin = User::factory()->create(['role_id' => 1]);

        foreach (['pelapor' => $pelapor, 'petugas dept HC' => $this->petugas(), 'admin' => $admin] as $label => $user) {
            $respons = $this->actingAs($user)->get(route('ticket.lampiran', $tiket))->assertOk();
            $this->assertSame('image/jpeg', $respons->headers->get('Content-Type'), $label);
            $this->assertSame('nosniff', $respons->headers->get('X-Content-Type-Options'), $label);
            $this->assertStringContainsString('no-store', $respons->headers->get('Cache-Control'), $label);
        }
    }

    public function test_lampiran_pdf_diunduh_sebagai_berkas(): void
    {
        Storage::fake('local');
        $pelapor = $this->pelapor();
        $tiket = $this->tiketDenganLampiran($pelapor, UploadedFile::fake()->createWithContent('log.pdf', "%PDF-1.4\n%%EOF\n"));

        $respons = $this->actingAs($pelapor)->get(route('ticket.lampiran', $tiket))->assertOk();

        $this->assertStringStartsWith('attachment;', $respons->headers->get('Content-Disposition'));
        $this->assertStringContainsString("lampiran-tiket-{$tiket->id}.pdf", $respons->headers->get('Content-Disposition'));
    }

    public function test_karyawan_lain_ditolak_dan_tamu_diarahkan_ke_login(): void
    {
        Storage::fake('local');
        $tiket = $this->tiketDenganLampiran($this->pelapor(), UploadedFile::fake()->image('layar.jpg', 200, 100));

        $this->actingAs($this->pelapor())->get(route('ticket.lampiran', $tiket))->assertForbidden();
        $this->actingAs($this->buatUser(4, self::DEPT_INF)[0])->get(route('ticket.lampiran', $tiket))->assertForbidden();

        auth()->logout();
        $this->get(route('ticket.lampiran', $tiket))->assertRedirect(route('login'));
    }

    public function test_tiket_tanpa_lampiran_404(): void
    {
        $pelapor = $this->pelapor();
        $this->actingAs($pelapor)->post(route('ticket.store'), $this->isianTiket());

        $this->actingAs($pelapor)->get(route('ticket.lampiran', ItTicket::sole()))->assertNotFound();
    }

    public function test_path_lampiran_tidak_dikirim_ke_halaman(): void
    {
        Storage::fake('local');
        $pelapor = $this->pelapor();
        $this->tiketDenganLampiran($pelapor, UploadedFile::fake()->image('layar.jpg', 200, 100));

        $this->actingAs($pelapor)->get(route('ticket.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('tickets.0.file_lampiran')
            ->where('tickets.0.ada_lampiran', true));
        $this->actingAs($this->petugas())->get(route('admin.ticket.index'))->assertInertia(fn (Assert $page) => $page
            ->missing('tickets.0.file_lampiran')
            ->where('tickets.0.ada_lampiran', true));
    }
}
