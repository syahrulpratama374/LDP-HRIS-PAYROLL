<?php

namespace Tests\Feature\Persuratan;

use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Eskalasi persetujuan Surat Keluar: hanya bila langkah tidak punya approver yang sah, langkah naik
 * ke atasan terdekat pembuat (rantai atasan_id) yang jenjangnya setara atau lebih tinggi.
 * Struktur uji meniru LDP: CEO -> MD (Hanif) -> Manager/Officer departemen -> staf.
 */
class EskalasiApprovalSuratTest extends PersuratanTestCase
{
    private int $jabatanMd;

    private int $deptBro;

    private int $deptIpr;

    private User $md;

    protected function setUp(): void
    {
        parent::setUp();
        $this->jabatanMd = DB::table('jabatans')->insertGetId(['kode_jabatan' => 'MD', 'nama_jabatan' => 'Managing Director', 'tunjangan' => 0]);
        $this->deptBro = $this->buatDepartemen('BRO', 'Business Relation');
        $this->deptIpr = $this->buatDepartemen('IPR', 'Sales & IPrime');

        $this->md = $this->orang('Hanif Purnomo', 2, $this->deptBod, $this->jabatanMd, $this->ceo());
    }

    private function orang(string $nama, int $role, int $dept, int $jabatan, ?User $atasan = null): User
    {
        $user = $this->buatUser($role, $dept, $jabatan);
        DB::table('karyawans')->where('user_id', $user->id)->update([
            'nama_lengkap' => $nama,
            'atasan_id' => $atasan?->karyawan->id,
        ]);

        return $user->fresh();
    }

    private function suratManager(User $pembuat): SuratKeluar
    {
        return $this->buatDraf($pembuat, 'SPJ-DP', 'LDP-HC', $this->jabatanManager);
    }

    private function approve(SuratKeluar $surat, User $oleh, array $data = [])
    {
        return $this->actingAs($oleh)->post(route('keluar.approve', $surat->id), ['jenis_ttd' => 'qr_code'] + $data);
    }

    /** @return array{can_approve: bool, eskalasi_aktif: ?string} */
    private function barisIndex(SuratKeluar $surat, User $user): array
    {
        $baris = null;
        $this->actingAs($user)->get(route('keluar.index'))
            ->assertInertia(function ($p) use (&$baris, $surat) {
                $baris = collect($p->toArray()['props']['suratKeluars']['data'])->firstWhere('id', $surat->id);
            });

        return ['can_approve' => $baris['can_approve'], 'eskalasi_aktif' => $baris['eskalasi_aktif']];
    }

    private function terlihat(SuratKeluar $surat, User $user): bool
    {
        $ids = [];
        $this->actingAs($user)->get(route('keluar.index'))
            ->assertInertia(function ($p) use (&$ids) {
                $ids = collect($p->toArray()['props']['suratKeluars']['data'])->pluck('id')->all();
            });

        return in_array($surat->id, $ids, true);
    }

    private function catatanLangkah(SuratKeluar $surat): ?string
    {
        return DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->value('catatan');
    }

    public function test_surat_staf_departemen_tanpa_manager_naik_ke_md(): void
    {
        $elvira = $this->orang('Elvira Savitri', 5, $this->deptBro, $this->jabatanStaf, $this->md);
        $staffBro = $this->orang('Staff Business Relation 1', 6, $this->deptBro, $this->jabatanStaf, $elvira);
        $surat = $this->suratManager($staffBro);

        $alasan = 'Dieskalasi ke Hanif Purnomo (MD): departemen tidak memiliki Manager';
        // Sejak P2: atasan langsung pembuat yang bukan penyetuju tidak melihat surat; alasan eskalasi
        // tampil di Tracking milik pejabat tujuan eskalasi (dan pembuat).
        $this->assertFalse($this->terlihat($surat, $elvira));
        $this->assertSame(['can_approve' => true, 'eskalasi_aktif' => $alasan], $this->barisIndex($surat, $this->md));
        $this->assertSame(['can_approve' => false, 'eskalasi_aktif' => $alasan], $this->barisIndex($surat, $staffBro));
        $this->approve($surat, $elvira)->assertForbidden();
        // CEO bukan atasan terdekat yang memenuhi jenjang
        $this->approve($surat, $this->ceo())->assertForbidden();

        $this->assertTrue($this->barisIndex($surat, $this->md)['can_approve']);
        $this->approve($surat, $this->md, ['catatan' => 'OK dari MD'])->assertSessionHas('success');

        $this->assertSame('Terbit', $surat->fresh()->status);
        $this->assertSame($alasan.' · Catatan: OK dari MD', $this->catatanLangkah($surat));
        $this->assertSame($this->md->id, DB::table('approval_surat_keluars')->where('surat_keluar_id', $surat->id)->value('user_id_aktual'));
        $this->assertStringContainsString($alasan, DB::table('riwayat_surat_approvals')->where('surat_keluar_id', $surat->id)->value('catatan'));
    }

    public function test_surat_officer_tanpa_manager_naik_ke_md(): void
    {
        $elvira = $this->orang('Elvira Savitri', 5, $this->deptBro, $this->jabatanStaf, $this->md);
        $surat = $this->suratManager($elvira);

        $this->approve($surat, $elvira)->assertForbidden();
        $this->approve($surat, $this->md)->assertSessionHas('success');
        $this->assertSame('Dieskalasi ke Hanif Purnomo (MD): departemen tidak memiliki Manager', $this->catatanLangkah($surat));
    }

    public function test_surat_manager_sendiri_naik_ke_md_dan_pembuat_tetap_ditolak(): void
    {
        $sulistyanto = $this->orang('Sulistyanto', 5, $this->deptSls, $this->jabatanManager, $this->md);
        $surat = $this->suratManager($sulistyanto);

        $this->assertFalse($this->barisIndex($surat, $sulistyanto)['can_approve']);
        $this->approve($surat, $sulistyanto)->assertForbidden();
        $this->assertSame('Draft', $surat->fresh()->status);

        $this->assertSame(
            'Dieskalasi ke Hanif Purnomo (MD): pembuat adalah Manager departemen',
            $this->barisIndex($surat, $this->md)['eskalasi_aktif'],
        );
        $this->approve($surat, $this->md)->assertSessionHas('success');
        $this->assertSame('Terbit', $surat->fresh()->status);
    }

    public function test_departemen_dengan_manager_tidak_berubah(): void
    {
        $mikha = $this->orang('Mikha Kristiana', 5, $this->deptIpr, $this->jabatanManager, $this->md);
        $staffIprime = $this->orang('Staff IPrime 1', 6, $this->deptIpr, $this->jabatanStaf, $mikha);
        $surat = $this->suratManager($staffIprime);

        $this->assertSame(['can_approve' => false, 'eskalasi_aktif' => null], $this->barisIndex($surat, $this->md));
        $this->approve($surat, $this->md)->assertForbidden();

        $this->approve($surat, $mikha)->assertSessionHas('success');
        $this->assertSame('Terbit', $surat->fresh()->status);
        $this->assertSame('Disetujui oleh pejabat berwenang di departemen.', $this->catatanLangkah($surat));
    }

    public function test_delegasi_aktif_didahulukan_tanpa_eskalasi(): void
    {
        $sulistyanto = $this->orang('Sulistyanto', 5, $this->deptSls, $this->jabatanManager, $this->md);
        $staffSales = $this->orang('Staff Sales 1', 6, $this->deptSls, $this->jabatanStaf, $sulistyanto);
        DB::table('delegasi_wewenangs')->insert([
            'pemberi_id' => $sulistyanto->karyawan->id, 'penerima_id' => $staffSales->karyawan->id,
            'tgl_mulai' => now()->subDay()->toDateString(), 'tgl_selesai' => now()->addDay()->toDateString(),
            'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $surat = $this->suratManager($sulistyanto);

        $this->assertNull($this->barisIndex($surat, $this->md)['eskalasi_aktif']);
        $this->approve($surat, $this->md)->assertForbidden();
        $this->approve($surat, $staffSales)->assertSessionHas('success');
    }

    public function test_surat_ceo_tetap_butuh_delegasi(): void
    {
        $surat = $this->buatDraf($this->ceo(), 'SKET');

        // CEO tidak punya atasan: tidak ada eskalasi, MD pun tidak boleh
        $this->assertSame(['can_approve' => false, 'eskalasi_aktif' => null], $this->barisIndex($surat, $this->md));
        $this->approve($surat, $this->ceo())->assertForbidden();
        $this->approve($surat, $this->md)->assertForbidden();
        $this->assertSame('Draft', $surat->fresh()->status);

        DB::table('delegasi_wewenangs')->insert([
            'pemberi_id' => $this->ceo()->karyawan->id, 'penerima_id' => $this->md->karyawan->id,
            'tgl_mulai' => now()->subDay()->toDateString(), 'tgl_selesai' => now()->addDay()->toDateString(),
            'status' => 'Aktif', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->approve($surat, $this->md)->assertSessionHas('success');
        $this->assertSame('Terbit', $surat->fresh()->status);
    }

    public function test_atasan_terdekat_yang_jenjangnya_kurang_dilewati_dan_md_tidak_aktif_tidak_dipakai(): void
    {
        $elvira = $this->orang('Elvira Savitri', 5, $this->deptBro, $this->jabatanStaf, $this->md);
        $staffBro = $this->orang('Staff Business Relation 1', 6, $this->deptBro, $this->jabatanStaf, $elvira);
        DB::table('karyawans')->where('id', $this->md->karyawan->id)->update(['status_aktif' => false]);
        $surat = $this->suratManager($staffBro);

        // MD tidak aktif -> naik lagi ke CEO
        $this->assertSame(
            'Dieskalasi ke Karyawan 1 (CEO): departemen tidak memiliki Manager',
            $this->barisIndex($surat, $this->ceo())['eskalasi_aktif'],
        );
        $this->approve($surat, $this->ceo())->assertSessionHas('success');
    }
}
