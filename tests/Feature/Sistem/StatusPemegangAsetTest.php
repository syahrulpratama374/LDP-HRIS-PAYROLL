<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A2 (SRS 22, K2) — status dan pemegang aset konsisten: Tersedia tanpa pemegang, Dipakai wajib
 * pemegang aktif, Rusak/Maintenance boleh dengan atau tanpa pemegang; karyawan nonaktif (atau
 * terhapus) tidak boleh dijadikan pemegang. Berlaku saat tambah dan ubah aset.
 */
class StatusPemegangAsetTest extends KeuanganTestCase
{
    private User $admin;

    /** @var array<string, ?int> */
    private array $pemegang;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [$this->admin] = $this->buatUser(1);
        [, $aktif] = $this->buatUser(6);
        [, $nonaktif] = $this->buatUser(6);
        [, $terhapus] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $nonaktif)->update(['status_aktif' => false, 'tgl_non_aktif' => '2026-11-30']);
        DB::table('karyawans')->where('id', $terhapus)->update(['deleted_at' => now()]);
        $this->pemegang = ['tanpa' => null, 'aktif' => $aktif, 'nonaktif' => $nonaktif, 'terhapus' => $terhapus];
    }

    private function data(string $status, string $pemegang): array
    {
        return ['nama_aset' => 'Laptop Uji', 'kategori' => 'Elektronik', 'status' => $status, 'penanggung_jawab_id' => $this->pemegang[$pemegang]];
    }

    /** @return array<string, array{0: string, 1: string, 2: ?string}> status, pemegang, pesan galat (null = diterima) */
    public static function kombinasi(): array
    {
        $gudang = 'Aset berstatus Tersedia berada di gudang dan tidak boleh punya pemegang.';
        $wajib = 'Aset berstatus Dipakai wajib punya pemegang.';
        $aktif = 'Pemegang aset harus karyawan aktif.';

        return [
            'Tersedia tanpa pemegang' => ['Tersedia', 'tanpa', null],
            'Tersedia dengan pemegang' => ['Tersedia', 'aktif', $gudang],
            'Dipakai tanpa pemegang' => ['Dipakai', 'tanpa', $wajib],
            'Dipakai pemegang aktif' => ['Dipakai', 'aktif', null],
            'Dipakai pemegang nonaktif' => ['Dipakai', 'nonaktif', $aktif],
            'Dipakai pemegang terhapus' => ['Dipakai', 'terhapus', $aktif],
            'Rusak tanpa pemegang' => ['Rusak', 'tanpa', null],
            'Rusak pemegang aktif' => ['Rusak', 'aktif', null],
            'Rusak pemegang nonaktif' => ['Rusak', 'nonaktif', $aktif],
            'Maintenance tanpa pemegang' => ['Maintenance', 'tanpa', null],
            'Maintenance pemegang aktif' => ['Maintenance', 'aktif', null],
            'Maintenance pemegang nonaktif' => ['Maintenance', 'nonaktif', $aktif],
        ];
    }

    #[DataProvider('kombinasi')]
    public function test_tambah_aset_menegakkan_status_dan_pemegang(string $status, string $pemegang, ?string $pesan): void
    {
        $respons = $this->actingAs($this->admin)->from(route('admin.aset.create'))
            ->post(route('admin.aset.store'), $this->data($status, $pemegang));

        if ($pesan === null) {
            $respons->assertSessionHasNoErrors()->assertRedirect(route('admin.aset.index'));
            $this->assertDatabaseHas('asets', ['status' => $status, 'penanggung_jawab_id' => $this->pemegang[$pemegang]]);
        } else {
            $respons->assertSessionHasErrors(['penanggung_jawab_id' => $pesan])->assertRedirect(route('admin.aset.create'));
            $this->assertSame(0, Aset::count());
        }
    }

    #[DataProvider('kombinasi')]
    public function test_ubah_aset_menegakkan_status_dan_pemegang(string $status, string $pemegang, ?string $pesan): void
    {
        $aset = Aset::factory()->create(['status' => 'Rusak', 'penanggung_jawab_id' => null, 'nama_aset' => 'Lama']);

        $respons = $this->actingAs($this->admin)->from(route('admin.aset.edit', $aset->id))
            ->put(route('admin.aset.update', $aset->id), $this->data($status, $pemegang));

        if ($pesan === null) {
            $respons->assertSessionHasNoErrors();
            $this->assertSame([$status, $this->pemegang[$pemegang]], [$aset->fresh()->status, $aset->fresh()->penanggung_jawab_id]);
        } else {
            $respons->assertSessionHasErrors(['penanggung_jawab_id' => $pesan]);
            $this->assertSame(['Rusak', null, 'Lama'], [$aset->fresh()->status, $aset->fresh()->penanggung_jawab_id, $aset->fresh()->nama_aset]);
        }
    }

    public function test_tambah_aset_hanya_menyimpan_isian_tervalidasi(): void
    {
        $this->actingAs($this->admin)->post(route('admin.aset.store'), $this->data('Tersedia', 'tanpa') + [
            'created_at' => '2020-01-01 00:00:00',
        ])->assertSessionHasNoErrors();

        $this->assertNotSame('2020', Aset::first()->created_at->format('Y'));
    }

    public function test_form_edit_menandai_pemegang_yang_sudah_nonaktif(): void
    {
        $lama = Aset::factory()->create(['status' => 'Maintenance', 'penanggung_jawab_id' => $this->pemegang['nonaktif']]);
        $baik = Aset::factory()->create(['status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang['aktif']]);
        $nama = DB::table('karyawans')->where('id', $this->pemegang['nonaktif'])->value('nama_lengkap');

        $this->actingAs($this->admin)->get(route('admin.aset.edit', $lama->id))->assertInertia(fn (Assert $p) => $p
            ->where('pemegangNonaktif', ['id' => $this->pemegang['nonaktif'], 'nama_lengkap' => $nama])
            ->where('karyawans', fn ($daftar) => collect($daftar)->pluck('id')->doesntContain($this->pemegang['nonaktif'])));
        $this->actingAs($this->admin)->get(route('admin.aset.edit', $baik->id))->assertInertia(fn (Assert $p) => $p
            ->where('pemegangNonaktif', null));
    }
}
