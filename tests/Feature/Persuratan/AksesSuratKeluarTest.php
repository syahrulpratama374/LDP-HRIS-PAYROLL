<?php

namespace Tests\Feature\Persuratan;

use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * P2 — cakupan akses Surat Keluar: lihat semua (Admin, Direktur, HC); selain itu hanya surat yang
 * dibuat, harus/sudah disetujui (termasuk Plt), atau ditujukan kepadanya. Edit/hapus: pembuat selama Draft.
 */
class AksesSuratKeluarTest extends PersuratanTestCase
{
    /** Kolom karyawan yang boleh dikirim ke form surat dan halaman delegasi. */
    private const KOLOM_KARYAWAN = ['departemen', 'departemen_id', 'id', 'jabatan', 'jabatan_id', 'nama_lengkap', 'nik_internal'];

    private function delegasi(User $pemberi, User $penerima): void
    {
        DB::table('delegasi_wewenangs')->insert([
            'pemberi_id' => $pemberi->karyawan->id, 'penerima_id' => $penerima->karyawan->id,
            'tgl_mulai' => now()->subDay()->toDateString(), 'tgl_selesai' => now()->addDay()->toDateString(),
            'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @return array<int, int> id surat yang tampil di daftar untuk user */
    private function idDaftar(User $user): array
    {
        $ids = [];
        $this->actingAs($user)->get(route('keluar.index'))->assertOk()
            ->assertInertia(function (Assert $p) use (&$ids) {
                $ids = collect($p->toArray()['props']['suratKeluars']['data'])->pluck('id')->sort()->values()->all();
            });

        return $ids;
    }

    private function semuaId(): array
    {
        return SuratKeluar::orderBy('id')->pluck('id')->all();
    }

    #[TestWith([1])]
    #[TestWith([2])]
    #[TestWith([3])]
    public function test_admin_direktur_dan_hc_melihat_semua_surat(int $roleId): void
    {
        $this->buatDraf($this->buatUser(6), 'SKET');
        $this->buatDraf($this->buatUser(6, $this->deptSls), 'SKET', 'LDP-FIN');
        $user = $roleId === 1 ? $this->admin() : $this->buatUser($roleId, $this->deptSls);

        $this->assertSame($this->semuaId(), $this->idDaftar($user));
    }

    public function test_karyawan_hanya_melihat_surat_yang_terkait_dengannya(): void
    {
        $saya = $this->buatUser(6, $this->deptSls);
        $managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $this->delegasi($managerHc, $saya);

        $dibuat = $this->buatDraf($saya, 'SKET', 'LDP-FIN');
        $ditujukan = $this->buatDraf($this->buatUser(6), 'SKET');
        $ditujukan->update(['karyawan_id' => $saya->karyawan->id]);
        $sebagaiPlt = $this->buatDraf($this->buatUser(6), 'SKET', 'LDP-HC', $this->jabatanManager);
        $sudahDisetujui = $this->buatDraf($this->buatUser(6), 'SKET');
        DB::table('riwayat_surat_approvals')->insert([
            'surat_keluar_id' => $sudahDisetujui->id, 'user_id' => $saya->id, 'aksi' => 'Disetujui Parsial',
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->buatDraf($this->buatUser(6), 'SKET'); // tidak terkait
        // Langkah Manager departemen Sales: delegasi dari Manager HC tidak berlaku lintas departemen
        $this->buatDraf($this->buatUser(6, $this->deptSls), 'SKET', 'LDP-FIN', $this->jabatanManager);

        $harapan = collect([$dibuat, $ditujukan, $sebagaiPlt, $sudahDisetujui])->pluck('id')->sort()->values()->all();
        $this->assertSame($harapan, $this->idDaftar($saya));
    }

    public function test_penyetuju_langkah_berikutnya_sudah_melihat_surat_yang_harus_ia_setujui(): void
    {
        $pembuat = $this->buatUser(6);
        $managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $surat = $this->buatDraf($pembuat, 'SKET');
        DB::table('approval_surat_keluars')->insert([
            'surat_keluar_id' => $surat->id, 'urutan_langkah' => 2, 'jabatan_id' => $this->jabatanManager,
            'label_ttd' => 'Mengetahui', 'status' => 'Menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $managerSales = $this->buatUser(5, $this->deptSls, $this->jabatanManager);

        $this->assertSame([$surat->id], $this->idDaftar($managerHc));
        $this->assertSame([], $this->idDaftar($managerSales));
    }

    public function test_pdf_hanya_untuk_yang_boleh_melihat_surat(): void
    {
        $pembuat = $this->buatUser(6);
        $tujuan = $this->buatUser(6);
        $surat = $this->buatDraf($pembuat, 'SKET');
        $surat->update(['karyawan_id' => $tujuan->karyawan->id]);
        $this->setujui($surat);

        $this->actingAs($this->buatUser(4, $this->deptSls))->get(route('keluar.pdf', $surat->id))
            ->assertForbidden()
            ->assertInertia(fn (Assert $p) => $p->component('Error')->where('pesan', 'Anda tidak berhak membuka surat ini.'));

        foreach ([$pembuat, $tujuan, $this->ceo(), $this->buatUser(3, $this->deptSls)] as $boleh) {
            $this->actingAs($boleh)->get(route('keluar.pdf', $surat->id))->assertOk();
        }
    }

    public function test_edit_ubah_dan_hapus_draf_hanya_oleh_pembuat(): void
    {
        $pembuat = $this->buatUser(6);
        $surat = $this->buatDraf($pembuat, 'SKET');
        $hc = $this->buatUser(3);
        $data = ['unit_penerbit_id' => $this->unit('LDP-HC')->id, 'isi_surat_final' => '<p>diubah orang lain</p>'];

        foreach ([$this->buatUser(6), $hc, $this->ceo()] as $orangLain) {
            $this->actingAs($orangLain)->get(route('keluar.edit', $surat->id))->assertForbidden();
            $this->actingAs($orangLain)->put(route('keluar.update', $surat->id), $data)->assertForbidden();
            $this->actingAs($orangLain)->delete(route('keluar.destroy', $surat->id))->assertForbidden();
        }
        $this->assertSame('<p>isi</p>', $surat->fresh()->isi_surat_final);

        $this->actingAs($pembuat)->get(route('keluar.edit', $surat->id))->assertOk();
        $this->actingAs($pembuat)->put(route('keluar.update', $surat->id), array_merge($data, ['isi_surat_final' => '<p>perbaikan</p>']))
            ->assertRedirect(route('keluar.index'));
        $this->assertSame('<p>perbaikan</p>', $surat->fresh()->isi_surat_final);
        $this->actingAs($pembuat)->delete(route('keluar.destroy', $surat->id))->assertRedirect(route('keluar.index'));
        $this->assertNull(SuratKeluar::find($surat->id));
    }

    public function test_form_buat_dan_edit_hanya_mengirim_kolom_karyawan_yang_diperlukan(): void
    {
        $pembuat = $this->buatUser(6);
        $surat = $this->buatDraf($pembuat, 'SKET');

        foreach ([route('keluar.create'), route('keluar.edit', $surat->id)] as $url) {
            $this->actingAs($pembuat)->get($url)->assertOk()
                ->assertInertia(function (Assert $p) {
                    $karyawan = $p->toArray()['props']['karyawans'][0];
                    $this->assertSame(self::KOLOM_KARYAWAN, collect($karyawan)->keys()->sort()->values()->all());
                    $this->assertSame(['id', 'nama_jabatan'], collect($karyawan['jabatan'])->keys()->sort()->values()->all());
                });
        }

        $this->actingAs($pembuat)->get(route('keluar.edit', $surat->id))
            ->assertInertia(fn (Assert $p) => $p->missing('surat.pembuat')->missing('templates'));
    }

    public function test_daftar_surat_tidak_mengirim_data_akun_dan_data_pribadi(): void
    {
        $pembuat = $this->buatUser(6);
        $surat = $this->buatDraf($pembuat, 'SKET');
        $surat->update(['karyawan_id' => $pembuat->karyawan->id]);
        $this->setujui($surat);

        $this->actingAs($pembuat)->get(route('keluar.index'))
            ->assertInertia(fn (Assert $p) => $p->has('suratKeluars.data.0', fn (Assert $s) => $s
                ->has('pembuat', fn (Assert $u) => $u->has('id')->has('name'))
                ->has('karyawan', fn (Assert $k) => $k->has('id')->has('nama_lengkap')->has('nik_internal'))
                ->has('approvals.0.user_aktual', fn (Assert $u) => $u->has('id')->has('name'))
                ->etc()));
    }

    public function test_halaman_delegasi_hanya_mengirim_kolom_karyawan_yang_diperlukan(): void
    {
        $this->beriMenu(5, 'admin.delegasi.index');
        $spv = $this->buatUser(5);
        $this->delegasi($spv, $this->buatUser(6));

        $this->actingAs($spv)->get(route('admin.delegasi.index'))->assertOk()
            ->assertInertia(function (Assert $p) {
                $props = $p->toArray()['props'];
                $this->assertSame(self::KOLOM_KARYAWAN, collect($props['karyawans'][0])->keys()->sort()->values()->all());
                foreach (['pemberi', 'penerima'] as $pihak) {
                    $this->assertSame(self::KOLOM_KARYAWAN, collect($props['delegasis'][0][$pihak])->keys()->sort()->values()->all());
                }
            });
    }
}
