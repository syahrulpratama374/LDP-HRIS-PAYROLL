<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Update aset hanya menyimpan field yang divalidasi.
 */
class AsetUpdateTest extends KeuanganTestCase
{
    public function test_kode_aset_dan_qr_code_path_tidak_bisa_diubah_lewat_request_update(): void
    {
        [$hc] = $this->buatUser(3);
        $this->beriMenu(3, 'admin.aset.index');
        $aset = Aset::factory()->create([
            'kode_aset' => 'AST-2026-0001',
            'qr_code_path' => 'qr_codes/AST-2026-0001.svg',
        ]);

        // Dipakai wajib pemegang aktif sejak SRS 22 A2
        [, $pemegang] = $this->buatUser(6);

        $this->actingAs($hc)->put(route('admin.aset.update', $aset), [
            'nama_aset' => 'Laptop Baru',
            'kategori' => 'Elektronik',
            'status' => 'Dipakai',
            'penanggung_jawab_id' => $pemegang,
            'kode_aset' => 'AST-PALSU',
            'qr_code_path' => '../../.env',
        ])->assertRedirect();

        $aset->refresh();
        $this->assertSame('Laptop Baru', $aset->nama_aset);
        $this->assertSame('Dipakai', $aset->status);
        $this->assertSame('AST-2026-0001', $aset->kode_aset);
        $this->assertSame('qr_codes/AST-2026-0001.svg', $aset->qr_code_path);
    }
}
