<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\AuditTrail;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A7 (SRS 22, K6–K9 + permintaan 2026-12-06) — Broadcast Internal: nama departemen sasaran di daftar, status
 * tayang per tanggal (Asia/Jakarta), pengumuman otomatis tampil "Sistem LDP HRIS (otomatis)" (kolom sumber),
 * Admin dan HC melihat semua pengumuman aktif di dashboard, sasaran tervalidasi, edit dan cabut hanya oleh
 * pembuat dan Admin, cabut = nonaktif, Audit Trail tanpa isi pengumuman.
 */
class BroadcastKelolaTest extends KeuanganTestCase
{
    private User $admin;

    private User $hcA;

    private User $hcB;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-06 23:30:00'));
        DB::table('departemens')->insert([
            ['id' => 7, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 8, 'kode_departemen' => 'FIN', 'nama_departemen' => 'Finance', 'created_at' => now(), 'updated_at' => now()],
        ]);
        $this->beriMenu(3, 'pengumuman.index');
        $this->admin = User::factory()->create(['role_id' => 1, 'name' => 'Syahrul Pratama']);
        $this->hcA = User::factory()->create(['role_id' => 3, 'name' => 'HC A']);
        $this->hcB = User::factory()->create(['role_id' => 3, 'name' => 'HC B']);
    }

    private function buat(User $pembuat, array $ubah = []): Pengumuman
    {
        return Pengumuman::create(array_merge(['judul' => 'Rapat', 'konten' => 'Isi', 'pembuat_id' => $pembuat->id, 'target_audiens' => 'Global',
            'tgl_mulai' => '2026-12-06', 'tgl_selesai' => '2026-12-06', 'tipe_banner' => 'Info', 'is_aktif' => true], $ubah));
    }

    private function isian(array $ubah = []): array
    {
        return array_merge(['judul' => 'Rapat GA', 'konten' => 'Rapat koordinasi hari Senin.', 'target_audiens' => 'Global',
            'tgl_mulai' => '2026-12-06', 'tgl_selesai' => '2026-12-08', 'tipe_banner' => 'Info'], $ubah);
    }

    /** @return array<int, array<string, mixed>> */
    private function daftar(User $user): array
    {
        return $this->actingAs($user)->get(route('pengumuman.index'))->assertOk()->viewData('page')['props']['pengumumans']['data'];
    }

    public function test_daftar_menampilkan_nama_departemen_sasaran(): void
    {
        $this->buat($this->hcA, ['judul' => 'Untuk HC', 'target_audiens' => '7']);
        $this->buat($this->hcA, ['judul' => 'Untuk semua']);

        $sasaran = collect($this->daftar($this->hcA))->pluck('sasaran', 'judul')->all();

        $this->assertEquals(['Untuk HC' => 'HC – Human Capital', 'Untuk semua' => 'Global (semua karyawan)'], $sasaran);
    }

    /** @return array<string, array{0: string, 1: string, 2: bool, 3: string}> */
    public static function statusTayang(): array
    {
        return [
            'mulai hari ini' => ['2026-12-06', '2026-12-10', true, 'Tayang'],
            'hari terakhir hari ini' => ['2026-12-01', '2026-12-06', true, 'Tayang'],
            'mulai besok' => ['2026-12-07', '2026-12-10', true, 'Terjadwal'],
            'berakhir kemarin' => ['2026-12-01', '2026-12-05', true, 'Berakhir'],
            'dicabut' => ['2026-12-06', '2026-12-10', false, 'Dicabut'],
        ];
    }

    #[DataProvider('statusTayang')]
    public function test_status_tayang_dihitung_per_tanggal_jakarta(string $mulai, string $selesai, bool $aktif, string $status): void
    {
        // Pukul 23.30 WIB: masih tanggal 6 di Jakarta walau sudah tanggal 6 sore UTC
        $this->buat($this->hcA, ['tgl_mulai' => $mulai, 'tgl_selesai' => $selesai, 'is_aktif' => $aktif]);

        $this->assertSame($status, $this->daftar($this->hcA)[0]['status_tayang']);
    }

    public function test_pengumuman_otomatis_tampil_atas_nama_sistem_tetapi_tercatat_akun_admin(): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'tgl_expired_pajak' => '2026-12-20']);
        Artisan::call('ldp:daily-automation');
        $this->buat($this->hcA, ['judul' => 'Manual']);

        $otomatis = Pengumuman::where('sumber', Pengumuman::SUMBER_PENGINGAT_ASET)->sole();
        $this->assertSame($this->admin->id, (int) $otomatis->pembuat_id);

        $daftar = collect($this->daftar($this->admin))->keyBy('judul');
        $this->assertSame('Sistem LDP HRIS (otomatis)', $daftar['Pengingat pajak aset AST-2026-0004']['pembuat']);
        $this->assertTrue($daftar['Pengingat pajak aset AST-2026-0004']['otomatis']);
        $this->assertSame('HC A', $daftar['Manual']['pembuat']);
        $this->assertFalse($daftar['Manual']['otomatis']);

        $this->actingAs($this->admin)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
            ->where('pengumuman.0.judul', 'Pengingat pajak aset AST-2026-0004')
            ->where('pengumuman.0.pembuat.name', 'Sistem LDP HRIS (otomatis)'));
    }

    public function test_admin_dan_hc_melihat_semua_pengumuman_aktif_role_lain_mengikuti_sasaran(): void
    {
        $this->buat($this->hcA, ['judul' => 'Untuk FIN', 'target_audiens' => '8']);
        $this->buat($this->hcA, ['judul' => 'Untuk HC', 'target_audiens' => '7']);
        $this->buat($this->hcA, ['judul' => 'Dicabut', 'target_audiens' => '8', 'is_aktif' => false]);
        [$spvHc] = $this->buatUser(5, 7);
        [$stafFin] = $this->buatUser(6, 8);
        [$hcKaryawanFin] = $this->buatUser(3, 8);

        $lihat = function (User $u): array {
            $judul = collect($this->actingAs($u)->get(route('dashboard'))->viewData('page')['props']['pengumuman'])->pluck('judul')->sort()->values()->all();
            $this->app['auth']->forgetGuards();

            return $judul;
        };

        $this->assertSame(['Untuk FIN', 'Untuk HC'], $lihat($this->admin), 'Admin tanpa data karyawan');
        $this->assertSame(['Untuk FIN', 'Untuk HC'], $lihat($this->hcA), 'HC tanpa data karyawan');
        $this->assertSame(['Untuk FIN', 'Untuk HC'], $lihat($hcKaryawanFin), 'HC berdepartemen FIN');
        $this->assertSame(['Untuk HC'], $lihat($spvHc), 'Supervisor HC');
        $this->assertSame(['Untuk FIN'], $lihat($stafFin), 'Karyawan FIN');
    }

    /** @return array<string, array{0: string, 1: bool}> */
    public static function sasaran(): array
    {
        return ['Global' => ['Global', true], 'departemen ada' => ['8', true], 'departemen tidak ada' => ['999', false], 'teks bebas' => ['departemen-x', false], 'kosong' => ['', false]];
    }

    #[DataProvider('sasaran')]
    public function test_sasaran_hanya_global_atau_departemen_yang_ada(string $nilai, bool $sah): void
    {
        $respons = $this->actingAs($this->hcA)->post(route('pengumuman.store'), $this->isian(['target_audiens' => $nilai]));

        $sah ? $respons->assertSessionHasNoErrors() : $respons->assertSessionHasErrors('target_audiens');
        $this->assertSame($sah ? 1 : 0, Pengumuman::count());
    }

    public function test_batas_panjang_judul_dan_isi(): void
    {
        $this->actingAs($this->hcA)->post(route('pengumuman.store'), $this->isian(['judul' => str_repeat('a', 151), 'konten' => str_repeat('b', 5001)]))
            ->assertSessionHasErrors(['judul', 'konten']);
        $this->actingAs($this->hcA)->post(route('pengumuman.store'), $this->isian(['judul' => str_repeat('a', 150), 'konten' => str_repeat('b', 5000)]))
            ->assertSessionHasNoErrors();
    }

    public function test_edit_hanya_oleh_pembuat_dan_admin(): void
    {
        $this->assertTrue(Route::has('pengumuman.edit') && Route::has('pengumuman.update'));
        $p = $this->buat($this->hcA, ['judul' => 'Lama']);

        $this->actingAs($this->hcB)->get(route('pengumuman.edit', $p->id))->assertForbidden();
        $this->actingAs($this->hcB)->put(route('pengumuman.update', $p->id), $this->isian(['judul' => 'Diubah B']))->assertForbidden();
        $this->assertSame('Lama', $p->fresh()->judul);

        $this->actingAs($this->hcA)->get(route('pengumuman.edit', $p->id))->assertOk()->assertInertia(fn (Assert $x) => $x
            ->component('Pengumuman/Edit')->where('pengumuman.judul', 'Lama')->where('pengumuman.target_audiens', 'Global'));
        $this->actingAs($this->hcA)->put(route('pengumuman.update', $p->id), $this->isian(['judul' => 'Diubah A', 'target_audiens' => '7']))
            ->assertSessionHasNoErrors()->assertRedirect(route('pengumuman.index'));
        $this->assertSame(['Diubah A', '7'], [$p->fresh()->judul, $p->fresh()->target_audiens]);

        $this->actingAs($this->admin)->put(route('pengumuman.update', $p->id), $this->isian(['judul' => 'Diubah Admin']))->assertSessionHasNoErrors();
        $this->assertSame('Diubah Admin', $p->fresh()->judul);
        $this->assertSame($this->hcA->id, (int) $p->fresh()->pembuat_id);
    }

    public function test_cabut_menonaktifkan_hanya_oleh_pembuat_dan_admin(): void
    {
        $p = $this->buat($this->hcA);

        $this->actingAs($this->hcB)->delete(route('pengumuman.destroy', $p->id))->assertForbidden();
        $this->assertTrue((bool) $p->fresh()->is_aktif);

        $this->actingAs($this->hcA)->delete(route('pengumuman.destroy', $p->id))->assertSessionHas('success', 'Pengumuman berhasil dicabut.');
        $this->assertModelExists($p);
        $this->assertFalse((bool) $p->fresh()->is_aktif);

        // Sudah dicabut: tidak bisa dicabut atau diubah lagi
        $this->actingAs($this->admin)->delete(route('pengumuman.destroy', $p->id))->assertSessionHas('error');
        $this->actingAs($this->admin)->put(route('pengumuman.update', $p->id), $this->isian())->assertSessionHas('error');
        $this->assertSame('Rapat', $p->fresh()->judul);

        $q = $this->buat($this->hcA, ['judul' => 'Dicabut Admin']);
        $this->actingAs($this->admin)->delete(route('pengumuman.destroy', $q->id))->assertSessionHas('success');
        $this->assertFalse((bool) $q->fresh()->is_aktif);
    }

    public function test_daftar_menandai_pengumuman_manual_yang_boleh_diubah_dan_dicabut(): void
    {
        $this->buat($this->hcA, ['judul' => 'Milik A']);
        $this->buat($this->hcB, ['judul' => 'Milik B']);
        $this->buat($this->hcA, ['judul' => 'Milik A dicabut', 'is_aktif' => false]);

        $kelolaA = collect($this->daftar($this->hcA))->pluck('bisa_ubah', 'judul')->all();
        $kelolaAdmin = collect($this->daftar($this->admin))->pluck('bisa_ubah', 'judul')->all();
        $this->assertSame(collect($this->daftar($this->hcA))->pluck('bisa_ubah', 'judul')->all(), collect($this->daftar($this->hcA))->pluck('bisa_cabut', 'judul')->all(), 'pengumuman manual: hak cabut = hak ubah');

        $this->assertEquals(['Milik A' => true, 'Milik B' => false, 'Milik A dicabut' => false], array_intersect_key($kelolaA, ['Milik A' => 1, 'Milik B' => 1, 'Milik A dicabut' => 1]));
        $this->assertEquals(['Milik A' => true, 'Milik B' => true, 'Milik A dicabut' => false], array_intersect_key($kelolaAdmin, ['Milik A' => 1, 'Milik B' => 1, 'Milik A dicabut' => 1]));
    }

    public function test_audit_trail_buat_ubah_cabut_tanpa_isi_pengumuman(): void
    {
        $this->actingAs($this->hcA)->post(route('pengumuman.store'), $this->isian(['konten' => 'Isi rahasia rapat direksi']));
        $p = Pengumuman::sole();
        $this->actingAs($this->hcA)->put(route('pengumuman.update', $p->id), $this->isian(['konten' => 'Isi rahasia yang diubah', 'target_audiens' => '7']));
        $this->actingAs($this->hcA)->delete(route('pengumuman.destroy', $p->id));
        $this->actingAs($this->hcB)->delete(route('pengumuman.destroy', $p->id)); // ditolak, tidak dicatat

        $audit = AuditTrail::where('modul', 'Broadcast Internal')->orderBy('id')->get();
        $this->assertSame([
            "Buat pengumuman #{$p->id} (Info, Global)",
            "Ubah pengumuman #{$p->id}: isi, sasaran",
            "Cabut pengumuman #{$p->id}",
        ], $audit->pluck('aksi')->all());
        $this->assertSame($this->hcA->id, $audit[0]->user_id);
        $this->assertEquals(['sasaran' => 'Global', 'panjang_isi' => 25], array_intersect_key(json_decode($audit[1]->data_lama, true), ['sasaran' => 1, 'panjang_isi' => 1]));
        $this->assertSame(['is_aktif' => true], array_diff_key(json_decode($audit[2]->data_lama, true), ['id' => 1, 'judul' => 1]));
        foreach ($audit as $a) {
            $this->assertStringNotContainsString('rahasia', $a->aksi.$a->data_lama.$a->data_baru);
        }
    }

    public function test_pengingat_otomatis_boleh_dicabut_admin_dan_role_hc_tetapi_tidak_diubah_hc(): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'tgl_expired_pajak' => '2026-12-20']);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0007', 'tgl_expired_pajak' => '2027-01-05']);
        Artisan::call('ldp:daily-automation');
        [$satu, $dua] = Pengumuman::orderBy('id')->get()->all();
        $this->beriMenu(2, 'pengumuman.index');
        $direktur = User::factory()->create(['role_id' => 2]);

        $daftarHc = collect($this->daftar($this->hcB))->keyBy('id');
        $this->assertSame([false, true], [$daftarHc[$satu->id]['bisa_ubah'], $daftarHc[$satu->id]['bisa_cabut']]);
        $daftarDirektur = collect($this->daftar($direktur))->keyBy('id');
        $this->assertSame([false, false], [$daftarDirektur[$satu->id]['bisa_ubah'], $daftarDirektur[$satu->id]['bisa_cabut']]);

        // Role HC (bukan pembuat) tidak boleh mengubah, Direktur tidak boleh mencabut
        $this->actingAs($this->hcB)->get(route('pengumuman.edit', $satu->id))->assertForbidden();
        $this->actingAs($direktur)->delete(route('pengumuman.destroy', $satu->id))->assertForbidden();
        $this->assertTrue((bool) $satu->fresh()->is_aktif);

        $this->actingAs($this->hcB)->delete(route('pengumuman.destroy', $satu->id))->assertSessionHas('success', 'Pengumuman berhasil dicabut.');
        $this->actingAs($this->admin)->delete(route('pengumuman.destroy', $dua->id))->assertSessionHas('success');
        $this->assertSame([false, false], [(bool) $satu->fresh()->is_aktif, (bool) $dua->fresh()->is_aktif]);

        $audit = AuditTrail::where('modul', 'Broadcast Internal')->orderBy('id')->get();
        $this->assertSame(["Cabut pengumuman #{$satu->id}", "Cabut pengumuman #{$dua->id}"], $audit->pluck('aksi')->all());
        $this->assertSame([$this->hcB->id, $this->admin->id], $audit->pluck('user_id')->all());
    }
}
