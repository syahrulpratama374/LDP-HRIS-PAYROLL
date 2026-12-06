<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A1 (SRS 22, K1) — halaman scan QR aset publik: tanpa login hanya kode, nama, kategori, status, dan
 * departemen pemegang; nama pemegang hanya untuk pengguna yang login; tanpa harga, tanggal beli, atau
 * data pribadi. Kode tidak dikenal memakai satu halaman "tidak dapat diverifikasi" (404).
 */
class ScanAsetPublikTest extends KeuanganTestCase
{
    private const KUNCI_ASET = ['kode_aset', 'nama_aset', 'kategori', 'status', 'ditugaskan', 'departemen'];

    private function asetBerpemegang(): Aset
    {
        DB::table('departemens')->insertOrIgnore(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'created_at' => now(), 'updated_at' => now()]);
        [, $karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $karyawanId)->update([
            'nama_lengkap' => 'Dudu Pemegang', 'tgl_lahir' => '1990-02-03', 'no_telp' => '6281299990000',
            'alamat_ktp' => 'Jl. Rahasia No. 7', 'email_kantor' => 'dudu.rahasia@ldp.test',
        ]);

        return Aset::factory()->create([
            'kode_aset' => 'AST-2026-0001', 'nama_aset' => 'Laptop Uji', 'kategori' => 'Elektronik',
            'status' => 'Dipakai', 'penanggung_jawab_id' => $karyawanId,
            'harga_beli' => 14_500_123, 'tgl_beli' => '2025-03-10', 'tgl_expired_pajak' => '2027-08-15',
        ]);
    }

    public function test_tamu_hanya_menerima_data_publik_tanpa_nama_pemegang(): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 10:15:30'));
        $aset = $this->asetBerpemegang();

        $respons = $this->get(route('aset.scan', $aset->kode_aset));

        $respons->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Aset/Scan')
            ->where('aset', [
                'kode_aset' => 'AST-2026-0001',
                'nama_aset' => 'Laptop Uji',
                'kategori' => 'Elektronik',
                'status' => 'Dipakai',
                'ditugaskan' => true,
                'departemen' => 'Human Capital',
            ])
            ->where('diverifikasi_pada', '2026-12-06 10:15:30')
            ->has('perusahaan'));

        $props = $respons->viewData('page')['props'];
        $this->assertSame(['aset', 'auth', 'diverifikasi_pada', 'errors', 'flash', 'perusahaan'], collect($props)->keys()->sort()->values()->all());

        $html = $respons->getContent();
        foreach (['Dudu Pemegang', '1990-02-03', '6281299990000', 'Jl. Rahasia', 'dudu.rahasia', '14500123', '2025-03-10', '2027-08-15', 'qr_codes', 'penanggung_jawab'] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $html);
        }
    }

    public function test_pengguna_login_juga_melihat_nama_pemegang(): void
    {
        $aset = $this->asetBerpemegang();
        // Karyawan biasa tanpa menu Aset: halaman scan tidak butuh menu
        [$pemindai] = $this->buatUser(6);

        $respons = $this->actingAs($pemindai)->get(route('aset.scan', $aset->kode_aset));

        $respons->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Aset/Scan')
            ->where('aset.pemegang', 'Dudu Pemegang')
            ->where('aset.departemen', 'Human Capital'));
        $this->assertSame([...self::KUNCI_ASET, 'pemegang'], array_keys($respons->viewData('page')['props']['aset']));
        $this->assertStringNotContainsString('14500123', $respons->getContent());
    }

    public function test_aset_di_gudang_tanpa_departemen_dan_tanpa_pemegang(): void
    {
        Aset::factory()->create(['kode_aset' => 'AST-2026-0002', 'status' => 'Tersedia', 'penanggung_jawab_id' => null]);

        $this->get(route('aset.scan', 'AST-2026-0002'))->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('aset.ditugaskan', false)
            ->where('aset.departemen', null)
            ->missing('aset.pemegang'));

        [$pemindai] = $this->buatUser(6);
        $this->actingAs($pemindai)->get(route('aset.scan', 'AST-2026-0002'))->assertInertia(fn (Assert $p) => $p
            ->where('aset.ditugaskan', false)
            ->where('aset.pemegang', null));
    }

    #[TestWith(['AST-2026-9999'])]
    #[TestWith(['ast-2026-0001'])]
    #[TestWith(['KODE-TIDAK-ADA'])]
    #[TestWith(['1'])]
    public function test_kode_tidak_dikenal_memakai_satu_halaman_tidak_dapat_diverifikasi(string $kode): void
    {
        $this->travelTo(Carbon::parse('2026-12-06 10:15:30'));
        $this->asetBerpemegang();

        $respons = $this->get(route('aset.scan', $kode));

        $respons->assertNotFound()->assertInertia(fn (Assert $p) => $p
            ->component('Aset/ScanTidakValid')
            ->missing('aset')
            ->where('diverifikasi_pada', '2026-12-06 10:15:30')
            ->has('perusahaan'));
        $this->assertStringNotContainsString('Laptop Uji', $respons->getContent());
    }
}
