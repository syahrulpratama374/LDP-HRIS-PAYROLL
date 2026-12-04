<?php

namespace Tests\Feature\Persuratan;

use App\Models\DelegasiWewenang;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * P7 — Delegasi Wewenang (T17): hanya pemberi (Supervisor untuk dirinya), HC, atau Admin yang boleh
 * mencabut/menghapus; pemberi dari Admin/HC divalidasi; bentrok rentang (termasuk yang membungkus) ditolak.
 */
class DelegasiWewenangTest extends PersuratanTestCase
{
    private User $spv;

    private User $spvLain;

    private User $penerima;

    protected function setUp(): void
    {
        parent::setUp();
        $this->spv = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $this->spvLain = $this->buatUser(5, $this->deptSls, $this->jabatanManager);
        $this->penerima = $this->buatUser(6);
        foreach ([3, 5] as $role) {
            $this->beriMenu($role, 'admin.delegasi.index');
        }
    }

    private function delegasi(User $pemberi, string $mulai = '2026-12-10', string $selesai = '2026-12-20', string $status = 'Aktif'): DelegasiWewenang
    {
        return DelegasiWewenang::create([
            'pemberi_id' => $pemberi->karyawan->id, 'penerima_id' => $this->penerima->karyawan->id,
            'tgl_mulai' => $mulai, 'tgl_selesai' => $selesai, 'status' => $status,
        ]);
    }

    private function buat(User $oleh, array $data)
    {
        return $this->actingAs($oleh)->post(route('admin.delegasi.store'), $data + [
            'penerima_id' => $this->penerima->karyawan->id, 'tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-12',
        ]);
    }

    public function test_supervisor_tidak_bisa_mencabut_atau_menghapus_delegasi_milik_orang_lain(): void
    {
        $milikLain = $this->delegasi($this->spvLain);

        $this->actingAs($this->spv)->patch(route('admin.delegasi.status', $milikLain->id))->assertForbidden();
        $this->actingAs($this->spv)->delete(route('admin.delegasi.destroy', $milikLain->id))->assertForbidden();
        $this->assertSame('Aktif', $milikLain->fresh()->status);

        $this->actingAs($this->spvLain)->patch(route('admin.delegasi.status', $milikLain->id))->assertSessionHas('success');
        $this->assertSame('Dicabut', $milikLain->fresh()->status);
    }

    public function test_hc_dan_admin_boleh_mengelola_delegasi_siapa_pun(): void
    {
        $a = $this->delegasi($this->spv);
        $b = $this->delegasi($this->spvLain);

        $this->actingAs($this->buatUser(3))->patch(route('admin.delegasi.status', $a->id))->assertSessionHas('success');
        $this->actingAs($this->admin())->delete(route('admin.delegasi.destroy', $b->id))->assertSessionHas('success');

        $this->assertSame('Dicabut', $a->fresh()->status);
        $this->assertNull($b->fresh());
    }

    public function test_admin_wajib_memilih_pemberi_yang_valid_dan_berbeda_dari_penerima(): void
    {
        $admin = $this->admin();

        $this->buat($admin, [])->assertSessionHasErrors(['pemberi_id' => 'Pilih pemberi wewenang.']);
        $this->buat($admin, ['pemberi_id' => 99999])->assertSessionHasErrors('pemberi_id');
        $this->buat($admin, ['pemberi_id' => $this->penerima->karyawan->id])
            ->assertSessionHasErrors(['penerima_id' => 'Penerima wewenang harus berbeda dari pemberi.']);
        $this->assertDatabaseCount('delegasi_wewenangs', 0);

        $this->buat($admin, ['pemberi_id' => $this->spv->karyawan->id])->assertSessionHas('success');
        $this->assertSame($this->spv->karyawan->id, (int) DelegasiWewenang::sole()->pemberi_id);
    }

    public function test_supervisor_selalu_menjadi_pemberi_dan_tidak_bisa_mendelegasikan_ke_dirinya(): void
    {
        $this->buat($this->spv, ['pemberi_id' => $this->spvLain->karyawan->id])->assertSessionHas('success');
        $this->assertSame($this->spv->karyawan->id, (int) DelegasiWewenang::sole()->pemberi_id);

        $this->buat($this->spv, ['penerima_id' => $this->spv->karyawan->id, 'tgl_mulai' => '2027-01-01', 'tgl_selesai' => '2027-01-02'])
            ->assertSessionHasErrors(['penerima_id' => 'Penerima wewenang harus berbeda dari pemberi.']);
    }

    public function test_bentrok_rentang_termasuk_rentang_lama_yang_membungkus_ditolak(): void
    {
        $this->delegasi($this->spv, '2026-12-01', '2026-12-31');
        $pesan = 'Anda sudah memiliki pendelegasian wewenang yang aktif pada rentang tanggal tersebut.';

        // Rentang baru di dalam rentang lama (dulu lolos karena hanya memeriksa ujung rentang lama)
        $this->buat($this->spv, ['tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-12'])->assertSessionHasErrors(['error' => $pesan]);
        $this->buat($this->spv, ['tgl_mulai' => '2026-11-25', 'tgl_selesai' => '2026-12-01'])->assertSessionHasErrors(['error' => $pesan]);
        $this->assertDatabaseCount('delegasi_wewenangs', 1);

        $this->buat($this->spv, ['tgl_mulai' => '2027-01-01', 'tgl_selesai' => '2027-01-05'])->assertSessionHas('success');
    }

    public function test_mengaktifkan_ulang_delegasi_yang_bentrok_ditolak(): void
    {
        $dicabut = $this->delegasi($this->spv, '2026-12-01', '2026-12-31', 'Dicabut');
        $this->delegasi($this->spv, '2026-12-10', '2026-12-12');

        $this->actingAs($this->spv)->patch(route('admin.delegasi.status', $dicabut->id))
            ->assertSessionHasErrors('error');
        $this->assertSame('Dicabut', $dicabut->fresh()->status);
        $this->assertSame(0, DB::table('audit_trails')->where('modul', 'Delegasi Wewenang')->count());
    }
}
