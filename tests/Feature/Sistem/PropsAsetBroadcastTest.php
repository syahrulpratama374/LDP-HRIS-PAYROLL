<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A4 (SRS 22, T10) — halaman aset dan broadcast hanya mengirim kolom yang ditampilkan: tanpa data pribadi
 * karyawan (tgl lahir, telepon, alamat, NIK, SP/PA, kontrak) maupun data akun pembuat (email, username).
 */
class PropsAsetBroadcastTest extends KeuanganTestCase
{
    private User $admin;

    private int $karyawanId;

    private const RAHASIA = ['1990-02-03', '6281299990000', 'Jl. Rahasia', 'dudu.rahasia@ldp.test', 'NIK-RAHASIA', 'pembuat.rahasia@ldp.test', 'akun.rahasia'];

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insertOrIgnore(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'created_at' => now(), 'updated_at' => now()]);
        // Penampil berbeda dari pembuat pengumuman: data akun penampil sendiri memang ada di shared props auth.user
        $this->admin = User::factory()->create(['role_id' => 1]);
        $pembuat = User::factory()->create(['role_id' => 2, 'name' => 'Direktur Uji', 'email' => 'pembuat.rahasia@ldp.test', 'username' => 'akun.rahasia']);
        [, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update([
            'nama_lengkap' => 'Dudu Pemegang', 'tgl_lahir' => '1990-02-03', 'no_telp' => '6281299990000',
            'alamat_ktp' => 'Jl. Rahasia No. 7', 'email_kantor' => 'dudu.rahasia@ldp.test', 'nik_internal' => 'NIK-RAHASIA',
        ]);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0001', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->karyawanId,
            'tgl_beli' => '2025-03-10', 'harga_beli' => 14_500_000, 'tgl_expired_pajak' => '2027-08-15', 'qr_code_path' => 'qr_codes/AST-2026-0001.svg']);
        Pengumuman::create(['judul' => 'Rapat', 'konten' => 'Isi', 'pembuat_id' => $pembuat->id, 'target_audiens' => 'Global',
            'tgl_mulai' => now()->toDateString(), 'tgl_selesai' => now()->toDateString(), 'tipe_banner' => 'Info', 'is_aktif' => true]);
    }

    private function props(TestResponse $respons): array
    {
        $respons->assertOk();
        $html = $respons->getContent();
        foreach (self::RAHASIA as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $html, "Props memuat {$rahasia}");
        }

        return $respons->viewData('page')['props'];
    }

    private function kunci(array $baris): array
    {
        $kunci = array_keys($baris);
        sort($kunci);

        return $kunci;
    }

    public function test_daftar_aset_hanya_kolom_yang_ditampilkan(): void
    {
        $props = $this->props($this->actingAs($this->admin)->get(route('admin.aset.index')));
        $aset = $props['asets']['data'][0];

        $this->assertSame(['harga_beli', 'id', 'kategori', 'kode_aset', 'nama_aset', 'penanggung_jawab', 'penanggung_jawab_id', 'qr_code_path', 'sisa_hari_pajak', 'status', 'tgl_expired_pajak'], $this->kunci($aset));
        $this->assertSame(['nama_lengkap' => 'Dudu Pemegang', 'departemen' => ['nama_departemen' => 'Human Capital']], $aset['penanggung_jawab']);
        $this->assertSame([['id' => $this->karyawanId, 'nama_lengkap' => 'Dudu Pemegang']], $props['pemegangs']);
    }

    public function test_form_tambah_dan_edit_aset_hanya_mengirim_nama_dan_departemen_karyawan(): void
    {
        $harapan = ['id' => $this->karyawanId, 'nama_lengkap' => 'Dudu Pemegang', 'departemen' => ['nama_departemen' => 'Human Capital']];

        $tambah = $this->props($this->actingAs($this->admin)->get(route('admin.aset.create')));
        $this->assertContains($harapan, $tambah['karyawans']);
        $this->assertSame(['departemen', 'id', 'nama_lengkap'], $this->kunci($tambah['karyawans'][0]));

        $aset = Aset::first();
        $edit = $this->props($this->actingAs($this->admin)->get(route('admin.aset.edit', $aset->id)));
        $this->assertContains($harapan, $edit['karyawans']);
        $this->assertSame(['harga_beli', 'id', 'kategori', 'kode_aset', 'nama_aset', 'penanggung_jawab_id', 'status', 'tgl_beli', 'tgl_expired_pajak'], $this->kunci($edit['aset']));
        $this->assertSame('2025-03-10', $edit['aset']['tgl_beli']);
    }

    public function test_daftar_dan_form_broadcast_tanpa_data_akun_pembuat(): void
    {
        $daftar = $this->props($this->actingAs($this->admin)->get(route('pengumuman.index')));
        // A7: sasaran berupa label, status tayang, nama pembuat tampil, penanda otomatis dan hak kelola (tanpa email/username)
        $this->assertSame(['bisa_cabut', 'bisa_ubah', 'id', 'judul', 'otomatis', 'pembuat', 'sasaran', 'status_tayang', 'tgl_mulai', 'tgl_selesai', 'tipe_banner'], $this->kunci($daftar['pengumumans']['data'][0]));
        $this->assertSame('Direktur Uji', $daftar['pengumumans']['data'][0]['pembuat']);

        $form = $this->props($this->actingAs($this->admin)->get(route('pengumuman.create')));
        $this->assertSame([['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital']], $form['departemens']);
    }

    public function test_papan_pengumuman_dashboard_hanya_kolom_yang_ditampilkan(): void
    {
        [$staf] = $this->buatUser(6);

        $props = $this->props($this->actingAs($staf)->get(route('dashboard')));

        $p = $props['pengumuman'][0];
        $this->assertSame(['created_at', 'id', 'judul', 'konten', 'pembuat', 'tgl_mulai', 'tgl_selesai', 'tipe_banner'], $this->kunci($p));
        $this->assertSame(['name' => 'Direktur Uji'], $p['pembuat']);
    }
}
