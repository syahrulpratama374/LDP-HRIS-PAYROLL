<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A3 (SRS 22, K4 dan K10) — aset yang masih punya pemegang tidak dapat dihapus; harga beli bilangan bulat
 * 0–Rp10.000.000.000; tanggal beli tidak di masa depan; jatuh tempo pajak (opsional) tidak sebelum tanggal beli.
 */
class HapusDanBatasAsetTest extends KeuanganTestCase
{
    private User $admin;

    private int $pemegang;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [$this->admin] = $this->buatUser(1);
        [, $this->pemegang] = $this->buatUser(6);
        $this->travelTo(Carbon::parse('2026-12-06 10:00:00'));
    }

    /** @return array<string, array{0: string}> */
    public static function statusBerpemegang(): array
    {
        return ['Dipakai' => ['Dipakai'], 'Maintenance' => ['Maintenance'], 'Rusak' => ['Rusak']];
    }

    #[DataProvider('statusBerpemegang')]
    public function test_aset_yang_masih_punya_pemegang_tidak_dapat_dihapus(string $status): void
    {
        Storage::disk('public')->put('qr_codes/AST-2026-0004.svg', '<svg/>');
        $aset = Aset::factory()->create(['kode_aset' => 'AST-2026-0004', 'status' => $status,
            'penanggung_jawab_id' => $this->pemegang, 'qr_code_path' => 'qr_codes/AST-2026-0004.svg']);

        $this->actingAs($this->admin)->delete(route('admin.aset.destroy', $aset->id))
            ->assertSessionHas('error', 'Aset AST-2026-0004 masih dipegang karyawan. Kembalikan aset ke gudang (kosongkan pemegang) sebelum menghapus.');

        $this->assertModelExists($aset);
        Storage::disk('public')->assertExists('qr_codes/AST-2026-0004.svg');
    }

    public function test_aset_tanpa_pemegang_dapat_dihapus_beserta_qr(): void
    {
        Storage::disk('public')->put('qr_codes/AST-2026-0006.svg', '<svg/>');
        $aset = Aset::factory()->create(['kode_aset' => 'AST-2026-0006', 'status' => 'Rusak',
            'penanggung_jawab_id' => null, 'qr_code_path' => 'qr_codes/AST-2026-0006.svg']);

        $this->actingAs($this->admin)->delete(route('admin.aset.destroy', $aset->id))->assertSessionHas('success');

        $this->assertModelMissing($aset);
        Storage::disk('public')->assertMissing('qr_codes/AST-2026-0006.svg');
    }

    /** @return array<string, array{0: array<string, mixed>, 1: ?string}> isian, kolom galat (null = diterima) */
    public static function batasNilai(): array
    {
        return [
            'harga 0' => [['harga_beli' => '0'], null],
            'harga tepat 10 miliar' => [['harga_beli' => '10000000000'], null],
            'harga dari DB (dua desimal nol)' => [['harga_beli' => '14500000.00'], null],
            'harga di atas 10 miliar' => [['harga_beli' => '10000000001'], 'harga_beli'],
            'harga pecahan' => [['harga_beli' => '1500.5'], 'harga_beli'],
            'harga negatif' => [['harga_beli' => '-1'], 'harga_beli'],
            'tanggal beli hari ini' => [['tgl_beli' => '2026-12-06'], null],
            'tanggal beli besok' => [['tgl_beli' => '2026-12-07'], 'tgl_beli'],
            'jatuh tempo sama dengan tanggal beli' => [['tgl_beli' => '2026-01-10', 'tgl_expired_pajak' => '2026-01-10'], null],
            'jatuh tempo sebelum tanggal beli' => [['tgl_beli' => '2026-01-10', 'tgl_expired_pajak' => '2026-01-09'], 'tgl_expired_pajak'],
            'jatuh tempo tanpa tanggal beli' => [['tgl_expired_pajak' => '2020-01-01'], null],
        ];
    }

    #[DataProvider('batasNilai')]
    public function test_batas_nilai_isian_aset(array $isian, ?string $galat): void
    {
        $respons = $this->actingAs($this->admin)->post(route('admin.aset.store'), $isian + [
            'nama_aset' => 'Barang', 'kategori' => 'Elektronik', 'status' => 'Tersedia',
        ]);

        if ($galat === null) {
            $respons->assertSessionHasNoErrors();
            $this->assertSame(1, Aset::count());
        } else {
            $respons->assertSessionHasErrors($galat);
            $this->assertSame(0, Aset::count());
        }
    }
}
