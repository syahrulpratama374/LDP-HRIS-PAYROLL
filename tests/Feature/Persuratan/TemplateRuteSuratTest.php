<?php

namespace Tests\Feature\Persuratan;

use App\Models\MasterTemplateSurat;
use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * P7 — rute persetujuan template (T15, T16): template tanpa rute selalu ke Direktur Utama (jabatan CEO,
 * dicari lewat kode, bukan id), template baru/diubah wajib minimal satu langkah, template bisa diubah dan
 * dinonaktifkan, dan tidak pernah ada jalur terbit tanpa persetujuan.
 */
class TemplateRuteSuratTest extends PersuratanTestCase
{
    private User $pembuat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pembuat = $this->buatUser(6);
    }

    private function templateTanpaRute(string $kode = 'SKTR'): int
    {
        return DB::table('master_template_surats')->insertGetId([
            'nama_template' => "Template {$kode}", 'kode_surat' => $kode, 'konten' => '<p>isi</p>', 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function ajukan(int $templateId)
    {
        return $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $templateId, 'unit_penerbit_id' => $this->unit('LDP-HC')->id, 'isi_surat_final' => '<p>isi</p>',
        ]);
    }

    /** @return array<string, mixed> */
    private function dataTemplate(array $rute): array
    {
        return ['nama_template' => 'Surat Tugas', 'kode_surat' => 'ST', 'konten' => '<p>isi</p>', 'rute_approvals' => $rute];
    }

    public function test_template_tanpa_rute_dikirim_ke_jabatan_ceo_berdasarkan_kode_bukan_id(): void
    {
        // Jabatan id 1 di basis test adalah Staff Pelaksana; CEO punya id lain
        $this->assertNotSame(1, $this->jabatanDirut);

        $this->ajukan($this->templateTanpaRute())->assertRedirect(route('keluar.index'));

        $langkah = DB::table('approval_surat_keluars')->where('surat_keluar_id', SuratKeluar::sole()->id)->get();
        $this->assertCount(1, $langkah);
        $this->assertSame([$this->jabatanDirut, 'Menunggu'], [$langkah[0]->jabatan_id, $langkah[0]->status]);
    }

    public function test_tanpa_rute_dan_tanpa_jabatan_ceo_surat_ditolak_bukan_terbit_tanpa_persetujuan(): void
    {
        DB::table('jabatans')->where('id', $this->jabatanDirut)->update(['kode_jabatan' => 'DIRUT-LAMA']);

        $this->ajukan($this->templateTanpaRute())
            ->assertSessionHasErrors(['template_id' => 'Jenis surat ini belum punya rute persetujuan dan jabatan Direktur Utama (kode CEO) tidak ditemukan. Hubungi HC untuk mengatur rute persetujuan.']);

        $this->assertDatabaseCount('surat_keluars', 0);
        $this->assertDatabaseCount('approval_surat_keluars', 0);
    }

    public function test_surat_tanpa_langkah_persetujuan_tidak_pernah_terbit(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->delete();

        $this->actingAs($this->ceo())->post(route('keluar.approve', $surat->id), ['jenis_ttd' => 'qr_code'])
            ->assertSessionHas('error', 'Tidak ada antrean persetujuan aktif untuk surat ini.');
        $this->assertSame(['Draft', null], [$surat->fresh()->status, $surat->fresh()->nomor_surat]);
    }

    public function test_template_baru_wajib_minimal_satu_langkah_dan_urutan_tidak_ganda(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('template.store'), $this->dataTemplate([]))
            ->assertSessionHasErrors(['rute_approvals' => 'Template wajib punya minimal satu langkah persetujuan.']);
        $this->actingAs($admin)->post(route('template.store'), $this->dataTemplate([
            ['urutan' => 1, 'jabatan_id' => $this->jabatanManager, 'label_ttd' => 'Mengetahui'],
            ['urutan' => 1, 'jabatan_id' => $this->jabatanDirut, 'label_ttd' => 'Menyetujui'],
        ]))->assertSessionHasErrors('rute_approvals.1.urutan');

        $this->assertDatabaseCount('master_template_surats', 0);
    }

    public function test_hc_mengubah_template_dan_rute_tanpa_mengubah_kode_dan_draf_lama(): void
    {
        $hc = $this->buatUser(3);
        $this->beriMenu(3, 'template.index');
        $templateId = $this->templateTanpaRute('SKTR');
        $drafLama = $this->buatDraf($this->pembuat, 'SKTR');

        $this->actingAs($hc)->put(route('template.update', $templateId), [
            'nama_template' => 'Surat Keterangan (baru)', 'kode_surat' => 'GANTI', 'konten' => '<p>baru</p><script>x</script>',
            'gaya_kepala' => MasterTemplateSurat::GAYA_JUDUL_TENGAH,
            'rute_approvals' => [
                ['urutan' => 1, 'jabatan_id' => $this->jabatanManager, 'label_ttd' => 'Mengetahui, Manager'],
                ['urutan' => 2, 'jabatan_id' => $this->jabatanDirut, 'label_ttd' => 'Menyetujui, Direktur Utama'],
            ],
        ])->assertSessionHas('success');

        $t = MasterTemplateSurat::with('ruteApprovals')->find($templateId);
        $this->assertSame(['Surat Keterangan (baru)', 'SKTR', '<p>baru</p>', MasterTemplateSurat::GAYA_JUDUL_TENGAH],
            [$t->nama_template, $t->kode_surat, $t->konten, $t->gaya_kepala]);
        $this->assertSame([[1, $this->jabatanManager], [2, $this->jabatanDirut]],
            $t->ruteApprovals->map(fn ($r) => [(int) $r->urutan_langkah, (int) $r->jabatan_id])->all());
        // Draf yang sudah ada tetap memakai langkah lamanya
        $this->assertSame(1, DB::table('approval_surat_keluars')->where('surat_keluar_id', $drafLama->id)->count());

        $log = DB::table('audit_trails')->where('modul', 'Template Surat')->sole();
        $this->assertSame('Ubah Template Surat SKTR (Surat Keterangan (baru))', $log->aksi);
        $this->assertSame([], json_decode($log->data_lama, true)['rute']);
        $this->assertCount(2, json_decode($log->data_baru, true)['rute']);

        $this->actingAs($hc)->put(route('template.update', $templateId), [
            'nama_template' => 'X', 'konten' => '<p>x</p>', 'rute_approvals' => [],
        ])->assertSessionHasErrors('rute_approvals');
    }

    public function test_template_rute_berbasis_role_tidak_bisa_diubah_dari_halaman_ini(): void
    {
        $id = $this->templateTanpaRute('SPJ-PD');
        DB::table('rute_approval_templates')->insert([
            'template_id' => $id, 'urutan_langkah' => 1, 'tipe_penyetuju' => 'role', 'role_id' => 3, 'label_ttd' => 'Diajukan Oleh',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->admin())->put(route('template.update', $id), [
            'nama_template' => 'X', 'konten' => '<p>x</p>',
            'rute_approvals' => [['urutan' => 1, 'jabatan_id' => $this->jabatanDirut, 'label_ttd' => 'Menyetujui']],
        ])->assertSessionHas('error', 'Template SPJ-PD memakai rute berbasis role dan dikelola modulnya sendiri; tidak dapat diubah di sini.');

        $this->assertSame('role', DB::table('rute_approval_templates')->where('template_id', $id)->value('tipe_penyetuju'));
    }

    public function test_nonaktifkan_template_menyembunyikannya_dari_form_buat_surat_dan_menolak_pengajuan(): void
    {
        $id = $this->buatTemplate('SKET');
        $admin = $this->admin();

        $this->actingAs($admin)->patch(route('template.status', $id))->assertSessionHas('success');
        $this->assertFalse((bool) DB::table('master_template_surats')->where('id', $id)->value('is_active'));
        $this->assertSame('Nonaktifkan Template Surat SKET (Template SKET)',
            DB::table('audit_trails')->where('modul', 'Template Surat')->value('aksi'));

        $this->actingAs($this->pembuat)->get(route('keluar.create'))
            ->assertInertia(fn ($p) => $p->where('templates', fn ($t) => collect($t)->where('id', $id)->isEmpty()));
        $this->ajukan($id)->assertSessionHasErrors('template_id');
        $this->assertDatabaseCount('surat_keluars', 0);

        $this->actingAs($admin)->patch(route('template.status', $id))->assertSessionHas('success');
        $this->assertTrue((bool) DB::table('master_template_surats')->where('id', $id)->value('is_active'));
    }

    public function test_karyawan_tanpa_menu_template_tidak_bisa_mengubah_template(): void
    {
        $id = $this->buatTemplate('SKET');

        $this->actingAs($this->pembuat)->patch(route('template.status', $id))->assertForbidden();
        $this->actingAs($this->pembuat)->put(route('template.update', $id), ['nama_template' => 'X'])->assertForbidden();
    }
}
