<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\AuditTrail;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A5 (SRS 22, K9) — tambah, ubah, dan hapus aset tercatat di Audit Trail modul "Inventaris Aset":
 * kode aset dan kolom yang berubah (status, id pemegang, dll.), tanpa nama/data pribadi karyawan.
 * Simpan tanpa perubahan dan aksi yang ditolak tidak dicatat.
 */
class AuditTrailAsetTest extends KeuanganTestCase
{
    private User $admin;

    private int $pemegang;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
        [$this->admin] = $this->buatUser(1);
        [, $this->pemegang] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->pemegang)->update(['nama_lengkap' => 'Dudu Pemegang']);
    }

    private function audit(): AuditTrail
    {
        return AuditTrail::where('modul', 'Inventaris Aset')->latest('id')->firstOrFail();
    }

    private function isiJson(?string $teks): ?array
    {
        return $teks === null ? null : json_decode($teks, true);
    }

    private function data(array $ubah = []): array
    {
        return array_merge(['nama_aset' => 'Laptop Uji', 'kategori' => 'Elektronik', 'status' => 'Tersedia',
            'tgl_beli' => '2025-03-10', 'harga_beli' => '14500000'], $ubah);
    }

    public function test_tambah_aset_tercatat(): void
    {
        $this->actingAs($this->admin)->post(route('admin.aset.store'), $this->data())->assertSessionHasNoErrors();

        $a = $this->audit();
        $this->assertSame($this->admin->id, $a->user_id);
        $this->assertSame('Tambah aset AST-2026-0001 (Elektronik, Tersedia)', $a->aksi);
        $this->assertNull($a->data_lama);
        $this->assertSame([
            'kode_aset' => 'AST-2026-0001', 'nama_aset' => 'Laptop Uji', 'kategori' => 'Elektronik', 'status' => 'Tersedia',
            'penanggung_jawab_id' => null, 'tgl_beli' => '2025-03-10', 'harga_beli' => 14500000, 'tgl_expired_pajak' => null,
        ], $this->isiJson($a->data_baru));
    }

    public function test_ubah_mencatat_hanya_kolom_yang_berubah_tanpa_nama_karyawan(): void
    {
        $this->actingAs($this->admin)->post(route('admin.aset.store'), $this->data());
        $aset = Aset::first();

        $this->actingAs($this->admin)->put(route('admin.aset.update', $aset->id), $this->data([
            'status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang,
        ]))->assertSessionHasNoErrors();

        $a = $this->audit();
        $this->assertSame('Ubah aset AST-2026-0001: status Tersedia → Dipakai, pemegang gudang → karyawan #'.$this->pemegang, $a->aksi);
        $this->assertSame(['kode_aset' => 'AST-2026-0001', 'status' => 'Tersedia', 'penanggung_jawab_id' => null], $this->isiJson($a->data_lama));
        $this->assertSame(['kode_aset' => 'AST-2026-0001', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang], $this->isiJson($a->data_baru));
        $this->assertStringNotContainsString('Dudu', $a->aksi.$a->data_lama.$a->data_baru);
    }

    public function test_pengembalian_ke_gudang_dan_ubah_harga_tercatat(): void
    {
        $aset = Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang,
            'nama_aset' => 'Motor', 'kategori' => 'Kendaraan', 'tgl_beli' => '2024-02-20', 'harga_beli' => 23_500_000, 'tgl_expired_pajak' => null]);

        $this->actingAs($this->admin)->put(route('admin.aset.update', $aset->id), [
            'nama_aset' => 'Motor', 'kategori' => 'Kendaraan', 'status' => 'Tersedia', 'penanggung_jawab_id' => null,
            'tgl_beli' => '2024-02-20', 'harga_beli' => '24000000',
        ])->assertSessionHasNoErrors();

        $a = $this->audit();
        $this->assertSame('Ubah aset AST-2026-0004: status Dipakai → Tersedia, pemegang karyawan #'.$this->pemegang.' → gudang, harga beli', $a->aksi);
        $this->assertSame(['kode_aset' => 'AST-2026-0004', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang, 'harga_beli' => 23500000], $this->isiJson($a->data_lama));
        $this->assertSame(['kode_aset' => 'AST-2026-0004', 'status' => 'Tersedia', 'penanggung_jawab_id' => null, 'harga_beli' => 24000000], $this->isiJson($a->data_baru));
    }

    public function test_simpan_tanpa_perubahan_tidak_dicatat(): void
    {
        $this->actingAs($this->admin)->post(route('admin.aset.store'), $this->data());
        $aset = Aset::first();
        $jumlah = AuditTrail::count();

        // Nilai harga dari DB di form edit berbentuk "14500000.00": tetap dianggap sama
        $this->actingAs($this->admin)->put(route('admin.aset.update', $aset->id), $this->data(['harga_beli' => '14500000.00']))
            ->assertSessionHasNoErrors();

        $this->assertSame($jumlah, AuditTrail::count());
    }

    public function test_hapus_tercatat_dan_aksi_yang_ditolak_tidak_dicatat(): void
    {
        $berpemegang = Aset::factory()->create(['kode_aset' => 'AST-2026-0007', 'status' => 'Dipakai', 'penanggung_jawab_id' => $this->pemegang]);
        $this->actingAs($this->admin)->delete(route('admin.aset.destroy', $berpemegang->id))->assertSessionHas('error');
        $this->actingAs($this->admin)->post(route('admin.aset.store'), $this->data(['status' => 'Dipakai']))->assertSessionHasErrors();
        $this->assertSame(0, AuditTrail::where('modul', 'Inventaris Aset')->count());

        $gudang = Aset::factory()->create(['kode_aset' => 'AST-2026-0006', 'nama_aset' => 'Kursi', 'kategori' => 'Furniture', 'status' => 'Rusak',
            'penanggung_jawab_id' => null, 'tgl_beli' => null, 'harga_beli' => null, 'tgl_expired_pajak' => null]);
        $this->actingAs($this->admin)->delete(route('admin.aset.destroy', $gudang->id))->assertSessionHas('success');

        $a = $this->audit();
        $this->assertSame('Hapus aset AST-2026-0006 (Furniture, Rusak)', $a->aksi);
        $this->assertSame('AST-2026-0006', $this->isiJson($a->data_lama)['kode_aset']);
        $this->assertNull($a->data_baru);
    }
}
