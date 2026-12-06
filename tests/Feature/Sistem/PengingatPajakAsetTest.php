<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A6 (SRS 22, K5) — pengingat pajak aset: aset yang jatuh tempo dalam 0–30 hari mendapat satu pengumuman
 * bertipe Penting untuk departemen HC atas nama akun ber-role Admin; tidak ganda bila perintah harian diulang;
 * muncul lagi bila jatuh tempo diperpanjang; teks tanpa tanda ** mentah.
 */
class PengingatPajakAsetTest extends KeuanganTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(Carbon::parse('2026-12-06 00:00:00'));
        // User id 1 sengaja BUKAN Admin (di DB lokal id 1 = akun Direktur)
        User::factory()->create(['role_id' => 2]);
        $this->admin = User::factory()->create(['role_id' => 1, 'name' => 'Admin Sistem']);
        DB::table('departemens')->insert([
            ['id' => 7, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'created_at' => now(), 'updated_at' => now()],
            ['id' => 8, 'kode_departemen' => 'FIN', 'nama_departemen' => 'Finance', 'created_at' => now(), 'updated_at' => now()],
        ]);
    }

    private function aset(string $kode, ?string $jatuhTempo, string $nama = 'Motor Honda Vario 125'): Aset
    {
        return Aset::factory()->create(['kode_aset' => $kode, 'nama_aset' => $nama, 'tgl_expired_pajak' => $jatuhTempo]);
    }

    private function jalankan(): void
    {
        $this->assertSame(0, Artisan::call('ldp:daily-automation'));
    }

    public function test_aset_jatuh_tempo_0_sampai_30_hari_mendapat_pengingat(): void
    {
        $this->aset('AST-2026-0001', '2026-12-06'); // H-0
        $this->aset('AST-2026-0004', '2026-12-20'); // H-14 (kasus data lokal)
        $this->aset('AST-2026-0005', '2027-01-05'); // H-30
        $this->aset('AST-2026-0006', '2027-01-06'); // H-31
        $this->aset('AST-2026-0007', '2026-12-05'); // sudah lewat
        $this->aset('AST-2026-0008', null);

        $this->jalankan();

        $judul = Pengumuman::orderBy('judul')->pluck('judul')->all();
        $this->assertSame([
            'Pengingat pajak aset AST-2026-0001',
            'Pengingat pajak aset AST-2026-0004',
            'Pengingat pajak aset AST-2026-0005',
        ], $judul);
    }

    public function test_isi_pengumuman_pembuat_admin_sasaran_hc_tipe_penting_tanpa_tanda_bintang(): void
    {
        $this->aset('AST-2026-0004', '2026-12-20');

        $this->jalankan();

        $p = Pengumuman::sole();
        $this->assertSame($this->admin->id, (int) $p->pembuat_id);
        $this->assertSame('7', $p->target_audiens);
        $this->assertSame('Penting', $p->tipe_banner);
        $this->assertSame('2026-12-06', (string) $p->tgl_mulai);
        $this->assertSame('2026-12-20', (string) $p->tgl_selesai);
        $this->assertSame('Pajak/STNK/lisensi aset Motor Honda Vario 125 (AST-2026-0004) jatuh tempo pada 20 Desember 2026 (14 hari lagi). Mohon tim GA segera melakukan perpanjangan.', $p->konten);
        $this->assertStringNotContainsString('**', $p->judul.$p->konten);
        $this->assertTrue((bool) $p->is_aktif);
    }

    public function test_perintah_dijalankan_dua_kali_tidak_membuat_pengumuman_ganda(): void
    {
        $this->aset('AST-2026-0004', '2026-12-20');

        $this->jalankan();
        $this->jalankan();
        $this->travelTo(Carbon::parse('2026-12-07 00:00:00'));
        $this->jalankan();

        $this->assertSame(1, Pengumuman::count());
        $this->assertSame('2026-12-20', (string) Aset::sole()->pengingat_pajak_untuk);
    }

    public function test_jatuh_tempo_diperpanjang_mendapat_pengingat_baru_saat_masuk_rentang(): void
    {
        $aset = $this->aset('AST-2026-0004', '2026-12-20');
        $this->jalankan();

        $aset->update(['tgl_expired_pajak' => '2027-12-20']);
        $this->jalankan();
        $this->assertSame(1, Pengumuman::count());

        $this->travelTo(Carbon::parse('2027-11-25 00:00:00'));
        $this->jalankan();
        $this->assertSame(2, Pengumuman::count());
        $this->assertSame('2027-12-20', (string) Pengumuman::latest('id')->first()->tgl_selesai);
    }

    public function test_tanpa_akun_admin_pengingat_dilewati_dan_perintah_tetap_berhasil(): void
    {
        User::where('role_id', 1)->delete();
        $this->aset('AST-2026-0004', '2026-12-20');

        $this->jalankan();

        $this->assertSame(0, Pengumuman::count());
        $this->assertNull(Aset::sole()->pengingat_pajak_untuk);
    }

    public function test_tanpa_departemen_hc_sasaran_global(): void
    {
        DB::table('departemens')->where('kode_departemen', 'HC')->delete();
        $this->aset('AST-2026-0004', '2026-12-20');

        $this->jalankan();

        $this->assertSame('Global', Pengumuman::sole()->target_audiens);
    }
}
