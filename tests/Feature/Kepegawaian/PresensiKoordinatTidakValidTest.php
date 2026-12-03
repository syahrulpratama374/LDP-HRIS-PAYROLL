<?php

namespace Tests\Feature\Kepegawaian;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Koordinat yang tidak bisa dibaca (dari perangkat karyawan atau dari Parameter Sistem) tidak boleh
 * membuat presensi error 500: karyawan mendapat pesan yang jelas dan tidak ada data/berkas yang tersimpan.
 */
class PresensiKoordinatTidakValidTest extends KeuanganTestCase
{
    private const KANTOR = '-7.8014,110.3644';

    private const FOTO = 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==';

    private const PESAN_KOORDINAT = 'Gagal: Koordinat lokasi tidak valid. Muat ulang halaman dan izinkan akses lokasi.';

    private const PESAN_KANTOR = 'Gagal: Pengaturan lokasi kantor belum valid, hubungi Admin.';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        $this->beriMenu(6, 'absensi.create');
        // Senin 12 Jan 2026, 07:50 WIB (belum terlambat)
        Carbon::setTestNow(Carbon::parse('2026-01-12 07:50:00', 'Asia/Jakarta'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function aturLokasiKantor(string $koordinat, string $radius = '50'): void
    {
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => $koordinat, 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => $radius, 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function clockIn(string $koordinat)
    {
        [$user, $karyawanId] = $this->buatUser(6);

        return [$this->actingAs($user)->post(route('absensi.store'), [
            'image' => self::FOTO, 'koordinat' => $koordinat, 'tipe' => 'masuk',
        ]), $karyawanId];
    }

    private function assertTidakAdaYangTersimpan(): void
    {
        $this->assertSame(0, DB::table('absensis')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    /** @return array<string, array{0: string}> */
    public static function koordinatPenggunaTidakValid(): array
    {
        return [
            'tanpa koma' => ['-7.8014'],
            'bukan angka' => ['abc,def'],
            'tiga bagian' => ['-7.8014,110.3644,12'],
            'lintang di luar -90..90' => ['91,110.3644'],
            'bujur di luar -180..180' => ['-7.8014,181'],
        ];
    }

    #[DataProvider('koordinatPenggunaTidakValid')]
    public function test_koordinat_pengguna_tidak_valid_ditolak_dengan_pesan(string $koordinat): void
    {
        $this->aturLokasiKantor(self::KANTOR);

        [$respons] = $this->clockIn($koordinat);

        $respons->assertRedirect()->assertSessionHasErrors(['error' => self::PESAN_KOORDINAT]);
        $this->assertTidakAdaYangTersimpan();
    }

    public function test_koordinat_pengguna_dengan_spasi_tetap_diterima(): void
    {
        $this->aturLokasiKantor(self::KANTOR);

        [$respons, $karyawanId] = $this->clockIn(' -7.8014 , 110.3644 ');

        $respons->assertSessionHasNoErrors();
        $this->assertSame('Hadir', DB::table('absensis')->where('karyawan_id', $karyawanId)->value('status'));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function pengaturanKantorTidakValid(): array
    {
        return [
            'koordinat tanpa koma' => ['-7.8014', '50'],
            'koordinat bukan angka' => ['kantor pusat', '50'],
            'koordinat kosong' => ['', '50'],
            'radius nol' => [self::KANTOR, '0'],
            'radius bukan angka' => [self::KANTOR, 'lima puluh'],
        ];
    }

    #[DataProvider('pengaturanKantorTidakValid')]
    public function test_pengaturan_kantor_tidak_valid_tidak_membuat_error_500(string $koordinat, string $radius): void
    {
        $this->aturLokasiKantor($koordinat, $radius);

        [$respons] = $this->clockIn(self::KANTOR);

        $respons->assertRedirect()->assertSessionHasErrors(['error' => self::PESAN_KANTOR]);
        $this->assertTidakAdaYangTersimpan();
    }

    public function test_karyawan_spj_aktif_tetap_bisa_presensi_walau_pengaturan_kantor_tidak_valid(): void
    {
        $this->aturLokasiKantor('-7.8014');
        [$user, $karyawanId] = $this->buatUser(6);
        DB::table('pengajuan_spjs')->insert([
            'karyawan_id' => $karyawanId, 'tujuan' => 'Surabaya', 'keperluan' => 'Instalasi',
            'tgl_mulai' => '2026-01-11', 'tgl_selesai' => '2026-01-14', 'total_biaya' => 500000,
            'status_approval' => 'Selesai', 'sudah_dibayar' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($user)->post(route('absensi.store'), [
            'image' => self::FOTO, 'koordinat' => '-7.2575,112.7521', 'tipe' => 'masuk',
        ])->assertSessionHasNoErrors();

        $this->assertSame('Dinas Luar', DB::table('absensis')->where('karyawan_id', $karyawanId)->value('status'));
    }
}
