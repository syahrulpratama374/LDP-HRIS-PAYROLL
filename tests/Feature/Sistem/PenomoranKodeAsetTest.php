<?php

namespace Tests\Feature\Sistem;

use App\Models\Aset;
use App\Models\User;
use App\Services\Aset\PenomoranKodeAset;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A3 (SRS 22, K4) — kode AST-{tahun}-{4 digit} diambil dari penghitung per tahun (tabel penomoran_asets):
 * berurutan, tidak pernah dipakai ulang walau aset dihapus, mulai 0001 di tahun baru, dan dua
 * penyimpanan yang berjalan bersamaan mendapat nomor berbeda.
 */
class PenomoranKodeAsetTest extends KeuanganTestCase
{
    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        [$this->admin] = $this->buatUser(1);
        $this->travelTo(Carbon::parse('2026-06-01 10:00:00'));
    }

    private function simpan(string $nama = 'Barang'): void
    {
        $this->actingAs($this->admin)->post(route('admin.aset.store'), [
            'nama_aset' => $nama, 'kategori' => 'Elektronik', 'status' => 'Tersedia',
        ])->assertSessionHasNoErrors();
    }

    /** @return list<string> */
    private function kode(): array
    {
        return Aset::orderBy('id')->pluck('kode_aset')->all();
    }

    public function test_kode_berurutan_dan_qr_dibuat(): void
    {
        $this->simpan();
        $this->simpan();
        $this->simpan();

        $this->assertSame(['AST-2026-0001', 'AST-2026-0002', 'AST-2026-0003'], $this->kode());
        Storage::disk('public')->assertExists('qr_codes/AST-2026-0003.svg');
        $this->assertSame(3, (int) DB::table('penomoran_asets')->where('tahun', 2026)->value('nomor_terakhir'));
    }

    public function test_kode_aset_yang_dihapus_tidak_dipakai_ulang(): void
    {
        $this->simpan();
        $this->simpan();
        $this->simpan();
        $ketiga = Aset::where('kode_aset', 'AST-2026-0003')->first();
        $this->actingAs($this->admin)->delete(route('admin.aset.destroy', $ketiga->id))->assertSessionHasNoErrors();

        $this->simpan('Barang lain');

        $this->assertSame(['AST-2026-0001', 'AST-2026-0002', 'AST-2026-0004'], $this->kode());
    }

    public function test_pergantian_tahun_mulai_dari_0001_lalu_berurutan(): void
    {
        $this->travelTo(Carbon::parse('2026-12-31 23:59:00'));
        $this->simpan();
        $this->simpan();

        $this->travelTo(Carbon::parse('2027-01-01 00:00:30'));
        $this->simpan();
        $this->simpan();

        $this->assertSame(['AST-2026-0001', 'AST-2026-0002', 'AST-2027-0001', 'AST-2027-0002'], $this->kode());
        $this->assertSame([2026 => 2, 2027 => 2], DB::table('penomoran_asets')->orderBy('tahun')->pluck('nomor_terakhir', 'tahun')->map(fn ($n) => (int) $n)->all());
    }

    public function test_tanpa_baris_penghitung_mulai_dari_nomor_terbesar_kode_yang_ada(): void
    {
        // Data lama sebelum penghitung ada (mis. produksi sebelum migrasi bila baris belum dibuat)
        Aset::factory()->create(['kode_aset' => 'AST-2026-0005']);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0002']);
        Aset::factory()->create(['kode_aset' => 'AST-2025-0009']);

        $this->simpan();

        $this->assertSame('AST-2026-0006', Aset::latest('id')->value('kode_aset'));
    }

    public function test_dua_penyimpanan_bersamaan_mendapat_nomor_berbeda(): void
    {
        // Simulasi selang-seling: dua permintaan sama-sama memesan nomor sebelum salah satunya menyimpan aset.
        // Penghitung dinaikkan atomik (UPDATE … + 1), jadi pesanan kedua tidak bisa mendapat nomor yang sama.
        $penomoran = app(PenomoranKodeAset::class);

        $kodeA = DB::transaction(fn () => $penomoran->berikutnya());
        $kodeB = DB::transaction(fn () => $penomoran->berikutnya());

        $this->assertSame(['AST-2026-0001', 'AST-2026-0002'], [$kodeA, $kodeB]);
    }

    public function test_penghitung_yang_tertinggal_melompati_kode_yang_sudah_ada(): void
    {
        DB::table('penomoran_asets')->insert(['tahun' => 2026, 'nomor_terakhir' => 3, 'created_at' => now(), 'updated_at' => now()]);
        Aset::factory()->create(['kode_aset' => 'AST-2026-0004']);

        $this->simpan();

        $this->assertSame('AST-2026-0005', Aset::latest('id')->value('kode_aset'));
    }
}
