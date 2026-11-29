<?php

namespace Tests\Feature\Sistem\WhatsApp;

use App\Models\AuditTrail;
use App\Models\User;
use App\Models\WhatsappLog;
use App\Services\WhatsApp\Driver\FakeDriver;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

class HalamanNotifikasiWhatsAppTest extends KeuanganTestCase
{
    private const TOKEN = 'token-rahasia-halaman';

    private const NOMOR_UJI = '6289900001111';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->create(['role_id' => 1]);
    }

    public function test_admin_melihat_status_tanpa_token_dan_nomor_uji_lengkap(): void
    {
        config(['whatsapp.fonnte.token' => self::TOKEN, 'whatsapp.test_recipient' => self::NOMOR_UJI, 'whatsapp.driver' => 'log']);

        $respons = $this->actingAs($this->admin)->get(route('admin.whatsapp.index'));

        $respons->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('Admin/NotifikasiWhatsApp/Index')
            ->where('konfigurasi.token_terisi', true)
            ->where('konfigurasi.driver', 'log')
            ->where('konfigurasi.mode_uji', true)
            ->where('konfigurasi.tujuan_uji', '6289*****1111')
            ->where('konfigurasi.tujuan_uji_valid', true));
        $respons->assertDontSee(self::TOKEN, false);
        $respons->assertDontSee(self::NOMOR_UJI, false);
    }

    /** @return array<string, array{int}> */
    public static function roleNonAdmin(): array
    {
        return ['Direktur' => [2], 'HC' => [3], 'Finance' => [4], 'Supervisor' => [5], 'Karyawan' => [6]];
    }

    #[DataProvider('roleNonAdmin')]
    public function test_role_selain_admin_ditolak(int $roleId): void
    {
        $user = User::factory()->create(['role_id' => $roleId]);

        $this->actingAs($user)->get(route('admin.whatsapp.index'))->assertForbidden();
    }

    public function test_role_lain_tidak_bisa_mengirim_pesan_uji(): void
    {
        $user = User::factory()->create(['role_id' => 3]);

        $this->actingAs($user)->post(route('admin.whatsapp.uji'))->assertForbidden();
        $this->assertSame(0, WhatsappLog::count());
    }

    public function test_tamu_dialihkan_ke_login(): void
    {
        $this->get(route('admin.whatsapp.index'))->assertRedirect(route('login'));
    }

    public function test_pesan_uji_tanpa_nomor_uji_dicatat_dilewati_tanpa_http(): void
    {
        Http::preventStrayRequests();
        Http::fake();
        config(['whatsapp.enabled' => false, 'whatsapp.driver' => 'log', 'whatsapp.test_recipient' => null]);

        $this->actingAs($this->admin)->post(route('admin.whatsapp.uji'))
            ->assertRedirect()
            ->assertSessionHas('error', fn (string $pesan) => str_contains($pesan, 'dilewati') && str_contains($pesan, 'WA_TEST_RECIPIENT'));

        $log = WhatsappLog::sole();
        $this->assertSame(['uji_coba', WhatsappLog::STATUS_DILEWATI], [$log->template, $log->status]);
        Http::assertNothingSent();
        $this->assertTrue(AuditTrail::where('modul', 'Notifikasi WhatsApp')->where('aksi', "Kirim pesan uji #{$log->id} (dilewati)")->exists());
    }

    public function test_pesan_uji_dikirim_ke_nomor_uji_bila_aktif(): void
    {
        config(['whatsapp.enabled' => true, 'whatsapp.driver' => 'fake', 'whatsapp.test_recipient' => self::NOMOR_UJI]);

        $this->actingAs($this->admin)->post(route('admin.whatsapp.uji'))->assertSessionHas('success');

        $terkirim = app(FakeDriver::class)->terkirim;
        $this->assertCount(1, $terkirim);
        $this->assertSame(self::NOMOR_UJI, $terkirim[0]['nomor']);
        $this->assertStringContainsString('notifikasi WhatsApp sudah berfungsi', $terkirim[0]['pesan']);
    }

    public function test_pesan_uji_dibatasi_lima_kali_per_menit(): void
    {
        config(['whatsapp.enabled' => false]);

        for ($i = 0; $i < 5; $i++) {
            $this->actingAs($this->admin)->post(route('admin.whatsapp.uji'))->assertRedirect();
        }

        $this->actingAs($this->admin)->post(route('admin.whatsapp.uji'))->assertStatus(429);
        $this->assertSame(5, WhatsappLog::count());
    }

    public function test_filter_status_jenis_tanggal_dan_nama_karyawan(): void
    {
        [, $kid] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $kid)->update(['nama_lengkap' => 'Fahla Ramadhani']);
        $gagal = WhatsappLog::factory()->status(WhatsappLog::STATUS_GAGAL)->create(['template' => 'kasbon_status', 'karyawan_id' => $kid, 'created_at' => '2026-11-20 10:00:00']);
        $uji = WhatsappLog::factory()->create(['created_at' => '2026-11-28 10:00:00']);

        $id = fn (array $q) => fn (Assert $page) => $page->where('logs.data', fn ($data) => collect($data)->pluck('id')->all() === $q);
        $buka = fn (array $q) => $this->actingAs($this->admin)->get(route('admin.whatsapp.index', $q));

        $buka(['status' => 'gagal'])->assertInertia($id([$gagal->id]));
        $buka(['template' => 'uji_coba'])->assertInertia($id([$uji->id]));
        $buka(['dari' => '2026-11-25'])->assertInertia($id([$uji->id]));
        $buka(['sampai' => '2026-11-20'])->assertInertia($id([$gagal->id]));
        $buka(['search' => 'fahla'])->assertInertia($id([$gagal->id]));
        $buka(['search' => '%'])->assertInertia($id([]));
        $buka(['status' => 'tidak-ada'])->assertInertia(fn (Assert $page) => $page->where('filters.status', '')->where('logs.total', 2));
    }
}
