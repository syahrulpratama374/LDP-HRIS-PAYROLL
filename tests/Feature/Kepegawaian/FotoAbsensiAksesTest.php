<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Absensi;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Swafoto presensi disimpan di disk privat dan hanya dibuka lewat route absensi.foto (Gate lihat-foto-absensi):
 * pemilik, atau pengguna Monitor Absensi yang cakupannya memuat karyawan itu (sumber cakupan sama dengan Monitor).
 *
 * Struktur uji:
 *   Dept OPM: Manager OPM → SPV NOC → Staf NOC
 *   Dept FIN: SPV Accounting → Staf Accounting; Finance (role 4)
 */
class FotoAbsensiAksesTest extends KeuanganTestCase
{
    private const DEPT_OPM = 1;

    private const DEPT_FIN = 2;

    private const PATH_FOTO = 'absensi/2026/01/rahasia-0000-4000-8000-000000000001.jpg';

    private User $manager;

    private int $managerId;

    private User $spvNoc;

    private int $spvNocId;

    private User $stafNoc;

    private int $stafNocId;

    private User $spvAccounting;

    private int $spvAccountingId;

    private User $stafAccounting;

    private int $stafAccountingId;

    private User $finance;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');

        foreach ([self::DEPT_OPM => 'OPM', self::DEPT_FIN => 'FIN'] as $id => $kode) {
            DB::table('departemens')->insert([
                'id' => $id, 'kode_departemen' => $kode, 'nama_departemen' => $kode,
                'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        // Menu seperti di DB: Absensi untuk semua role, Monitor Absensi untuk role 1, 2, 3, 5
        $this->menuUntuk('absensi.create', [1, 2, 3, 4, 5, 6]);
        $this->menuUntuk('absensi.index', [1, 2, 3, 5]);

        [$this->manager, $this->managerId] = $this->buatUser(5, self::DEPT_OPM);
        [$this->spvNoc, $this->spvNocId] = $this->buatUser(5, self::DEPT_OPM, $this->managerId);
        [$this->stafNoc, $this->stafNocId] = $this->buatUser(6, self::DEPT_OPM, $this->spvNocId);
        [$this->spvAccounting, $this->spvAccountingId] = $this->buatUser(5, self::DEPT_FIN);
        [$this->stafAccounting, $this->stafAccountingId] = $this->buatUser(6, self::DEPT_FIN, $this->spvAccountingId);
        [$this->finance] = $this->buatUser(4, self::DEPT_FIN);
    }

    /** @param  array<int, int>  $roles */
    private function menuUntuk(string $routeName, array $roles): void
    {
        $menuId = DB::table('menus')->insertGetId([
            'title' => $routeName, 'route_name' => $routeName, 'order' => 0, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        foreach ($roles as $role) {
            DB::table('role_has_menus')->insert(['role_id' => $role, 'menu_id' => $menuId, 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function absensiDenganFoto(int $karyawanId, string $path = self::PATH_FOTO): Absensi
    {
        Storage::disk('local')->put($path, UploadedFile::fake()->image('selfie.jpg')->getContent());

        // DB::table agar kolom tanggal tersimpan 'Y-m-d' seperti di MySQL (Eloquent + SQLite menambah jam)
        $id = DB::table('absensis')->insertGetId([
            'karyawan_id' => $karyawanId, 'tanggal' => '2026-01-12', 'status' => 'Hadir',
            'waktu_masuk' => '2026-01-12 07:50:00', 'koordinat_masuk' => '-7.8014,110.3644',
            'foto_masuk_path' => $path, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return Absensi::findOrFail($id);
    }

    private function urlFoto(Absensi $absensi, string $jenis = 'masuk'): string
    {
        return route('absensi.foto', [$absensi->id, $jenis]);
    }

    private function delegasi(int $pemberiId, int $penerimaId, string $mulai, string $selesai): void
    {
        DB::table('delegasi_wewenangs')->insert([
            'pemberi_id' => $pemberiId, 'penerima_id' => $penerimaId,
            'tgl_mulai' => $mulai, 'tgl_selesai' => $selesai,
            'alasan' => 'Cuti tahunan', 'status' => 'Aktif',
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    public function test_tamu_diarahkan_ke_login(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->get($this->urlFoto($absensi))->assertRedirect(route('login'));
    }

    public function test_pemilik_dapat_membuka_fotonya_tanpa_cache(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $respons = $this->actingAs($this->stafNoc)->get($this->urlFoto($absensi));

        $respons->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        $this->assertStringContainsString('no-store', $respons->headers->get('Cache-Control'));
        $this->assertSame(Storage::disk('local')->get(self::PATH_FOTO), $respons->streamedContent());
    }

    public function test_karyawan_lain_ditolak(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($this->stafAccounting)->get($this->urlFoto($absensi))->assertForbidden();
    }

    public function test_atasan_dalam_cakupan_dapat_membuka(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($this->spvNoc)->get($this->urlFoto($absensi))->assertOk();
    }

    public function test_atasan_di_luar_cakupan_ditolak(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($this->spvAccounting)->get($this->urlFoto($absensi))->assertForbidden();
    }

    /** @return array<string, array{0: string, 1: string, 2: bool}> pengguna, pemilik foto, boleh */
    public static function matriksGate(): array
    {
        return [
            'pemilik staf' => ['stafNoc', 'stafNocId', true],
            'atasan langsung' => ['spvNoc', 'stafNocId', true],
            'atasan tidak langsung' => ['manager', 'stafNocId', true],
            'supervisor departemen lain' => ['spvAccounting', 'stafNocId', false],
            'bawahan melihat atasan' => ['stafNoc', 'spvNocId', false],
            'karyawan lain' => ['stafAccounting', 'stafNocId', false],
            'finance bukan pemilik' => ['finance', 'stafNocId', false],
        ];
    }

    #[DataProvider('matriksGate')]
    public function test_matriks_gate_foto(string $pengguna, string $pemilik, bool $boleh): void
    {
        $absensi = $this->absensiDenganFoto($this->{$pemilik});

        $this->assertSame($boleh, Gate::forUser($this->{$pengguna})->allows('lihat-foto-absensi', $absensi));
    }

    /** @return array<string, array{0: int}> */
    public static function roleLihatSemua(): array
    {
        return ['Admin' => [1], 'Direktur' => [2], 'HC' => [3]];
    }

    #[DataProvider('roleLihatSemua')]
    public function test_admin_direktur_dan_hc_dapat_membuka_foto_siapa_pun(int $role): void
    {
        [$user] = $this->buatUser($role, self::DEPT_FIN);
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($user)->get($this->urlFoto($absensi))->assertOk();
    }

    public function test_delegasi_aktif_menambah_cakupan_dan_yang_kedaluwarsa_tidak(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafAccountingId);
        $hariIni = Carbon::today('Asia/Jakarta');

        $this->delegasi($this->spvAccountingId, $this->spvNocId, $hariIni->copy()->subDays(10)->toDateString(), $hariIni->copy()->subDay()->toDateString());
        $this->actingAs($this->spvNoc)->get($this->urlFoto($absensi))->assertForbidden();

        $this->delegasi($this->spvAccountingId, $this->spvNocId, $hariIni->toDateString(), $hariIni->copy()->addDays(3)->toDateString());
        $this->actingAs($this->spvNoc)->get($this->urlFoto($absensi))->assertOk();
    }

    public function test_gate_foto_sama_dengan_daftar_monitor_absensi(): void
    {
        $this->delegasi($this->spvAccountingId, $this->spvNocId, '2026-01-01', '2026-01-31');
        Carbon::setTestNow(Carbon::parse('2026-01-12 10:00:00', 'Asia/Jakarta'));

        $karyawanIds = [$this->managerId, $this->spvNocId, $this->stafNocId, $this->spvAccountingId, $this->stafAccountingId];
        $absensiPer = [];
        foreach ($karyawanIds as $i => $kid) {
            $absensiPer[$kid] = $this->absensiDenganFoto($kid, "absensi/2026/01/foto-{$i}.jpg");
        }
        [$hc] = $this->buatUser(3, self::DEPT_FIN);

        foreach ([$this->manager, $this->spvNoc, $this->spvAccounting, $this->stafNoc, $hc] as $user) {
            $tampilDiMonitor = [];
            if ((int) $user->role_id === 6) {
                // Karyawan tidak punya Monitor Absensi: tidak ada karyawan lain yang tampil
                $this->actingAs($user)->get(route('absensi.index'))->assertForbidden();
            } else {
                $this->actingAs($user)->get(route('absensi.index', ['tanggal' => '2026-01-12']))
                    ->assertInertia(function (Assert $page) use (&$tampilDiMonitor) {
                        $tampilDiMonitor = array_column($page->toArray()['props']['absensiList'], 'id');
                    });
            }

            foreach ($absensiPer as $kid => $absensi) {
                if ($user->karyawan->id === $kid) {
                    continue; // pemilik selalu boleh, terlepas dari Monitor
                }
                $this->assertSame(
                    in_array($kid, $tampilDiMonitor, true),
                    Gate::forUser($user)->allows('lihat-foto-absensi', $absensi),
                    "User role {$user->role_id} (karyawan {$user->karyawan->id}) vs foto karyawan {$kid}"
                );
            }
        }

        Carbon::setTestNow();
    }

    public function test_jenis_tidak_sah_atau_foto_kosong_tidak_ditemukan(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($this->stafNoc)->get("/absensi/foto/{$absensi->id}/profil")->assertNotFound();
        $this->actingAs($this->stafNoc)->get($this->urlFoto($absensi, 'keluar'))->assertNotFound();
    }

    public function test_url_storage_lama_tidak_ditemukan(): void
    {
        Storage::disk('local')->put('absensi/11_masuk_20261118_095900.jpg', 'isi');

        $this->get('/storage/absensi/11_masuk_20261118_095900.jpg')->assertNotFound();
        $this->actingAs($this->stafNoc)->get('/storage/absensi/11_masuk_20261118_095900.jpg')->assertNotFound();
        $this->actingAs($this->stafNoc)->get('/storage/'.self::PATH_FOTO)->assertNotFound();
    }

    public function test_pembukaan_oleh_bukan_pemilik_dicatat_di_audit_trail(): void
    {
        $absensi = $this->absensiDenganFoto($this->stafNocId);

        $this->actingAs($this->stafNoc)->get($this->urlFoto($absensi))->assertOk();
        $this->assertSame(0, DB::table('audit_trails')->count(), 'Pemilik membuka fotonya sendiri tidak dicatat');

        $this->actingAs($this->spvNoc)->get($this->urlFoto($absensi))->assertOk();
        $log = DB::table('audit_trails')->sole();
        $this->assertSame($this->spvNoc->id, (int) $log->user_id);
        $this->assertSame('Presensi', $log->modul);
        $this->assertStringContainsString('foto presensi masuk', $log->aksi);
        $this->assertSame(
            ['absensi_id' => $absensi->id, 'karyawan_id' => $this->stafNocId, 'jenis' => 'masuk'],
            array_intersect_key(json_decode($log->data_baru, true), array_flip(['absensi_id', 'karyawan_id', 'jenis']))
        );

        $this->actingAs($this->stafAccounting)->get($this->urlFoto($absensi))->assertForbidden();
        $this->assertSame(1, DB::table('audit_trails')->count(), 'Akses yang ditolak tidak dicatat');
    }

    public function test_clock_in_menyimpan_foto_di_disk_privat_dengan_nama_acak(): void
    {
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => '-7.8014,110.3644', 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => '50', 'created_at' => now(), 'updated_at' => now()],
        ]);
        Carbon::setTestNow(Carbon::parse('2026-01-12 07:50:00', 'Asia/Jakarta'));
        $foto = ['image' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==', 'koordinat' => '-7.8014,110.3644', 'tipe' => 'masuk'];

        $this->actingAs($this->stafNoc)->post(route('absensi.store'), $foto)->assertSessionHasNoErrors();

        $path = DB::table('absensis')->where('karyawan_id', $this->stafNocId)->value('foto_masuk_path');
        $this->assertMatchesRegularExpression('#^absensi/2026/01/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}\.jpg$#', $path);
        Storage::disk('local')->assertExists($path);
        $this->assertSame([$path], Storage::disk('local')->allFiles());
        $this->assertSame([], Storage::disk('public')->allFiles());

        Carbon::setTestNow();
    }

    public function test_clock_in_ganda_ditolak_tanpa_meninggalkan_berkas(): void
    {
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => '-7.8014,110.3644', 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => '50', 'created_at' => now(), 'updated_at' => now()],
        ]);
        Carbon::setTestNow(Carbon::parse('2026-01-12 07:50:00', 'Asia/Jakarta'));
        DB::table('absensis')->insert([
            'karyawan_id' => $this->stafNocId, 'tanggal' => '2026-01-12', 'status' => 'Hadir',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->stafNoc)->post(route('absensi.store'), [
            'image' => 'data:image/jpeg;base64,/9j/4AAQSkZJRgABAQ==', 'koordinat' => '-7.8014,110.3644', 'tipe' => 'masuk',
        ])->assertSessionHasErrors(['error' => 'Anda sudah melakukan Clock In hari ini.']);

        $this->assertSame([], Storage::disk('local')->allFiles());

        Carbon::setTestNow();
    }

    public function test_foto_yang_tidak_terbaca_ditolak_tanpa_menyimpan_apa_pun(): void
    {
        DB::table('pengaturans')->insert([
            ['kunci' => 'koordinat_kantor', 'nilai' => '-7.8014,110.3644', 'created_at' => now(), 'updated_at' => now()],
            ['kunci' => 'radius_absensi', 'nilai' => '50', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->actingAs($this->stafNoc)->post(route('absensi.store'), [
            'image' => 'bukan-data-url', 'koordinat' => '-7.8014,110.3644', 'tipe' => 'masuk',
        ])->assertSessionHasErrors(['error' => 'Gagal: Foto absensi tidak terbaca. Silakan ambil ulang foto.']);

        $this->assertSame(0, DB::table('absensis')->count());
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_props_halaman_tidak_memuat_path_foto(): void
    {
        $tanggal = Carbon::today('Asia/Jakarta')->toDateString();
        $uuidStaf = 'rahasia-staf-0000-000000000001';
        $uuidSpv = 'rahasia-spv-0000-000000000002';
        foreach ([[$this->stafNocId, $uuidStaf], [$this->spvNocId, $uuidSpv]] as [$kid, $uuid]) {
            DB::table('absensis')->insert([
                'karyawan_id' => $kid, 'tanggal' => $tanggal, 'status' => 'Hadir',
                'waktu_masuk' => now(), 'foto_masuk_path' => "absensi/2026/01/{$uuid}.jpg",
                'waktu_keluar' => now(), 'foto_keluar_path' => "absensi/2026/01/{$uuid}-keluar.jpg",
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }

        $cekHalaman = function (User $user, string $url, string $uuid): void {
            $this->actingAs($user)->get($url)->assertOk()
                ->assertInertia(function (Assert $page) use ($uuid, $url) {
                    $json = json_encode($page->toArray(), JSON_UNESCAPED_SLASHES);
                    $this->assertStringNotContainsString($uuid, $json, "Path foto bocor di {$url}");
                    $this->assertStringNotContainsString('foto_masuk_path', $json, "Kolom path foto bocor di {$url}");
                });
        };

        // Monitor Absensi (Supervisor melihat staf): hanya penanda ada foto + id absensi
        $cekHalaman($this->spvNoc, route('absensi.index'), $uuidStaf);
        $this->actingAs($this->spvNoc)->get(route('absensi.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('absensiList.0.ada_foto_masuk', true)
                ->where('absensiList.0.ada_foto_keluar', true)
                ->missing('absensiList.0.foto_masuk'));

        // Halaman Absensi dan Dashboard milik sendiri (role 6 dan role 5)
        $cekHalaman($this->stafNoc, route('absensi.create'), $uuidStaf);
        $cekHalaman($this->stafNoc, route('dashboard'), $uuidStaf);
        $cekHalaman($this->spvNoc, route('dashboard'), $uuidSpv);
    }
}
