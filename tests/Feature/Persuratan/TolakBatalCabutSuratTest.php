<?php

namespace Tests\Feature\Persuratan;

use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;

/**
 * P3 — tolak (kembali ke pembuat sebagai Perlu Revisi), ajukan ulang dari langkah 1, reset persetujuan
 * bila isi diubah, batalkan oleh pembuat sebelum terbit, cabut surat terbit oleh HC/Admin.
 */
class TolakBatalCabutSuratTest extends PersuratanTestCase
{
    private User $pembuat;

    private User $managerHc;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pembuat = $this->buatUser(6);
        $this->managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
    }

    /** Draf dua langkah: Manager HC lalu CEO. */
    private function drafDuaLangkah(): SuratKeluar
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET', 'LDP-HC', $this->jabatanManager);
        DB::table('approval_surat_keluars')->insert([
            'surat_keluar_id' => $surat->id, 'urutan_langkah' => 2, 'jabatan_id' => $this->jabatanDirut,
            'label_ttd' => 'Menyetujui, Direktur Utama', 'status' => 'Menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $surat;
    }

    /** @return array<int, string> status langkah berurutan */
    private function statusLangkah(SuratKeluar $surat): array
    {
        return DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)
            ->orderBy('urutan_langkah')->pluck('status')->all();
    }

    /** @return array<int, string> aksi riwayat berurutan */
    private function aksiRiwayat(SuratKeluar $surat): array
    {
        return DB::table('riwayat_surat_approvals')->where('surat_keluar_id', $surat->id)->orderBy('id')->pluck('aksi')->all();
    }

    private function dataUbah(SuratKeluar $surat, string $isi): array
    {
        return ['unit_penerbit_id' => $surat->unit_penerbit_id, 'karyawan_id' => $surat->karyawan_id, 'isi_surat_final' => $isi];
    }

    public function test_penyetuju_menolak_dengan_alasan_dan_surat_kembali_ke_pembuat(): void
    {
        $surat = $this->drafDuaLangkah();
        $this->setujui($surat, $this->managerHc);

        $this->actingAs($this->ceo())->post(route('keluar.tolak', $surat->id), ['catatan' => ''])
            ->assertSessionHasErrors(['catatan' => 'Alasan penolakan wajib diisi.']);
        $this->assertSame(['Disetujui', 'Menunggu'], $this->statusLangkah($surat));

        $this->actingAs($this->ceo())->post(route('keluar.tolak', $surat->id), ['catatan' => 'Lengkapi masa kerja.'])
            ->assertSessionHas('success');

        $surat->refresh();
        $this->assertSame(['Draft', 'Ditolak', 'Lengkapi masa kerja.'], [$surat->status, $surat->status_approval, $surat->catatan_revisi]);
        $this->assertNull($surat->nomor_surat);
        $langkah2 = DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->where('urutan_langkah', 2)->first();
        $this->assertSame(['Ditolak', $this->ceo()->id, 'Lengkapi masa kerja.'], [$langkah2->status, $langkah2->user_id_aktual, $langkah2->catatan]);
        $this->assertSame(['Disetujui Parsial', 'Ditolak'], $this->aksiRiwayat($surat));

        // Tidak bisa disetujui lagi sebelum diajukan ulang
        $this->actingAs($this->ceo())->post(route('keluar.approve', $surat->id), ['jenis_ttd' => 'qr_code']);
        $this->assertNull($surat->fresh()->nomor_surat);
    }

    public function test_bukan_penyetuju_langkah_aktif_tidak_bisa_menolak(): void
    {
        $surat = $this->drafDuaLangkah();

        foreach ([$this->ceo(), $this->pembuat, $this->buatUser(5, $this->deptSls, $this->jabatanManager)] as $bukan) {
            $this->actingAs($bukan)->post(route('keluar.tolak', $surat->id), ['catatan' => 'tidak'])->assertForbidden();
        }
        $this->assertSame(['Menunggu', 'Menunggu'], $this->statusLangkah($surat));
    }

    public function test_diajukan_ulang_mulai_langkah_pertama_dan_riwayat_lama_tetap(): void
    {
        $surat = $this->drafDuaLangkah();
        $this->setujui($surat, $this->managerHc);
        $this->actingAs($this->ceo())->post(route('keluar.tolak', $surat->id), ['catatan' => 'Lengkapi.']);

        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), $this->dataUbah($surat, '<p>sudah dilengkapi</p>'))
            ->assertRedirect(route('keluar.index'));

        $surat->refresh();
        $this->assertSame(['Draft', 'Menunggu_Approval', null], [$surat->status, $surat->status_approval, $surat->catatan_revisi]);
        $this->assertSame(['Menunggu', 'Menunggu'], $this->statusLangkah($surat));
        $this->assertSame(['Disetujui Parsial', 'Ditolak', 'Diajukan Ulang'], $this->aksiRiwayat($surat));

        // CEO belum bisa menyetujui: antrean kembali ke langkah 1 (Manager HC)
        $this->actingAs($this->ceo())->post(route('keluar.approve', $surat->id), ['jenis_ttd' => 'qr_code'])->assertForbidden();
        $this->setujui($surat, $this->managerHc);
        $this->assertNotNull($this->setujui($surat));
    }

    public function test_persetujuan_direset_bila_isi_diubah_setelah_disetujui_sebagian(): void
    {
        $surat = $this->drafDuaLangkah();
        $this->setujui($surat, $this->managerHc);

        // Simpan tanpa perubahan: persetujuan tetap
        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), $this->dataUbah($surat, '<p>isi</p>'));
        $this->assertSame(['Disetujui', 'Menunggu'], $this->statusLangkah($surat));

        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), $this->dataUbah($surat, '<p>isi diganti</p>'))
            ->assertSessionHas('success', 'Isi surat diubah setelah disetujui sebagian; persetujuan diulang dari langkah pertama.');

        $this->assertSame(['Menunggu', 'Menunggu'], $this->statusLangkah($surat));
        $this->assertSame(['Disetujui Parsial', 'Persetujuan Direset'], $this->aksiRiwayat($surat));
        $this->assertNull(DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->where('urutan_langkah', 1)->value('user_id_aktual'));
    }

    public function test_pembuat_membatalkan_surat_yang_belum_terbit(): void
    {
        $surat = $this->drafDuaLangkah();

        $this->actingAs($this->buatUser(3))->post(route('keluar.batalkan', $surat->id), ['alasan' => 'x'])
            ->assertForbidden();
        $this->actingAs($this->pembuat)->post(route('keluar.batalkan', $surat->id), ['alasan' => 'Tidak jadi dikirim.'])
            ->assertSessionHas('success');

        $surat->refresh();
        $this->assertSame(['Batal', 'Tidak jadi dikirim.'], [$surat->status, $surat->alasan_batal]);
        $this->assertSame(['Dibatalkan'], $this->aksiRiwayat($surat));

        // Surat batal tidak bisa disetujui, diubah, maupun dibatalkan lagi
        $this->actingAs($this->managerHc)->post(route('keluar.approve', $surat->id), ['jenis_ttd' => 'qr_code']);
        $this->assertSame(['Menunggu', 'Menunggu'], $this->statusLangkah($surat));
        $this->actingAs($this->pembuat)->get(route('keluar.edit', $surat->id))->assertForbidden();
        $this->actingAs($this->pembuat)->post(route('keluar.batalkan', $surat->id))->assertForbidden();
    }

    public function test_pembuat_tidak_bisa_membatalkan_surat_terbit(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        $this->setujui($surat);

        $this->actingAs($this->pembuat)->post(route('keluar.batalkan', $surat->id), ['alasan' => 'x'])
            ->assertForbidden()
            ->assertInertia(fn (Assert $p) => $p->where('pesan', 'Surat yang sudah terbit hanya dapat dicabut oleh HC atau Admin.'));
        $this->assertSame('Terbit', $surat->fresh()->status);
    }

    #[TestWith([1])]
    #[TestWith([3])]
    public function test_hc_dan_admin_mencabut_surat_terbit_dengan_alasan_wajib(int $roleId): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        $nomor = $this->setujui($surat);
        $pencabut = $roleId === 1 ? $this->admin() : $this->buatUser(3);

        $this->actingAs($pencabut)->post(route('keluar.cabut', $surat->id), ['alasan' => ' '])
            ->assertSessionHasErrors(['alasan' => 'Alasan pencabutan wajib diisi.']);
        $this->actingAs($pencabut)->post(route('keluar.cabut', $surat->id), ['alasan' => 'Salah tujuan instansi.'])
            ->assertSessionHas('success');

        $surat->refresh();
        $this->assertSame(['Batal', $nomor, 'Salah tujuan instansi.'], [$surat->status, $surat->nomor_surat, $surat->alasan_batal]);
        $this->assertSame(['Terbit', 'Dicabut'], $this->aksiRiwayat($surat));
        $this->assertDatabaseHas('nomor_surat_terbits', ['nomor' => $nomor]);

        // Verifikasi publik: DIBATALKAN tanpa alasan
        $this->app['auth']->forgetGuards();
        $respons = $this->get(route('surat.verifikasi', $surat->qr_code_token))->assertOk()
            ->assertInertia(fn (Assert $p) => $p->where('surat.status', 'Batal'));
        $this->assertStringNotContainsString('Salah tujuan instansi', $respons->getContent());

        // Nomor tidak dipakai ulang
        $berikut = $this->buatDraf($this->pembuat, 'SKET');
        $this->assertNotSame($nomor, $this->setujui($berikut));
    }

    #[TestWith([2])]
    #[TestWith([4])]
    #[TestWith([5])]
    #[TestWith([6])]
    public function test_selain_hc_dan_admin_tidak_bisa_mencabut(int $roleId): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        $this->setujui($surat);
        $user = $roleId === 6 ? $this->pembuat : $this->buatUser($roleId);

        $this->actingAs($user)->post(route('keluar.cabut', $surat->id), ['alasan' => 'coba'])
            ->assertForbidden()
            ->assertInertia(fn (Assert $p) => $p->where('pesan', 'Hanya HC atau Admin yang dapat mencabut surat yang sudah terbit.'));
        $this->assertSame('Terbit', $surat->fresh()->status);
    }

    public function test_hanya_surat_terbit_yang_bisa_dicabut(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');

        $this->actingAs($this->buatUser(3))->post(route('keluar.cabut', $surat->id), ['alasan' => 'coba'])->assertForbidden();
        $this->assertSame('Draft', $surat->fresh()->status);
    }

    public function test_daftar_mengirim_hak_aksi_dan_riwayat_per_surat(): void
    {
        $draf = $this->buatDraf($this->pembuat, 'SKET');
        $terbit = $this->buatDraf($this->pembuat, 'SKET');
        $this->setujui($terbit);
        $hc = $this->buatUser(3);

        $baris = function (User $user, SuratKeluar $surat) {
            $hasil = null;
            $this->actingAs($user)->get(route('keluar.index'))->assertInertia(function (Assert $p) use (&$hasil, $surat) {
                $hasil = collect($p->toArray()['props']['suratKeluars']['data'])->firstWhere('id', $surat->id);
            });

            return $hasil;
        };

        $this->assertSame(['boleh_ubah' => true, 'boleh_batalkan' => true, 'boleh_cabut' => false],
            collect($baris($this->pembuat, $draf))->only(['boleh_ubah', 'boleh_batalkan', 'boleh_cabut'])->all());
        $this->assertSame(['boleh_ubah' => false, 'boleh_batalkan' => false, 'boleh_cabut' => false],
            collect($baris($this->pembuat, $terbit))->only(['boleh_ubah', 'boleh_batalkan', 'boleh_cabut'])->all());
        $this->assertSame(['boleh_ubah' => false, 'boleh_batalkan' => false, 'boleh_cabut' => true],
            collect($baris($hc, $terbit))->only(['boleh_ubah', 'boleh_batalkan', 'boleh_cabut'])->all());

        $riwayat = $baris($this->pembuat, $terbit)['riwayats'];
        $this->assertSame('Terbit', $riwayat[0]['aksi']);
        $this->assertSame(['id', 'name'], array_keys($riwayat[0]['user']));
    }
}
