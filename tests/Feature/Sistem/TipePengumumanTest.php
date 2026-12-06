<?php

namespace Tests\Feature\Sistem;

use App\Models\Pengumuman;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * A6 (SRS 22, K6) — empat tipe pengumuman baku (Penting, Peringatan, Info, Sukses); Penting boleh dibuat
 * manual dan selalu paling atas di papan pengumuman dashboard (urutan server: tipe, lalu terbaru).
 */
class TipePengumumanTest extends KeuanganTestCase
{
    private function pengumuman(string $judul, string $tipe, string $dibuat): void
    {
        $p = Pengumuman::create(['judul' => $judul, 'konten' => 'Isi', 'pembuat_id' => User::first()->id, 'target_audiens' => 'Global',
            'tgl_mulai' => now()->toDateString(), 'tgl_selesai' => now()->toDateString(), 'tipe_banner' => $tipe, 'is_aktif' => true]);
        DB::table('pengumumans')->where('id', $p->id)->update(['created_at' => $dibuat]);
    }

    public function test_penting_boleh_dibuat_manual_dan_tipe_lain_ditolak(): void
    {
        $this->beriMenu(3, 'pengumuman.index');
        [$hc] = $this->buatUser(3);
        $dasar = ['judul' => 'Rapat', 'konten' => 'Isi', 'target_audiens' => 'Global', 'tgl_mulai' => now()->toDateString(), 'tgl_selesai' => now()->toDateString()];

        $this->actingAs($hc)->post(route('pengumuman.store'), $dasar + ['tipe_banner' => 'Penting'])->assertSessionHasNoErrors();
        $this->actingAs($hc)->post(route('pengumuman.store'), $dasar + ['tipe_banner' => 'Darurat'])->assertSessionHasErrors('tipe_banner');

        $this->assertSame(['Penting'], Pengumuman::pluck('tipe_banner')->all());
        $this->assertSame(['Penting', 'Peringatan', 'Info', 'Sukses'], Pengumuman::TIPE);
    }

    public function test_dashboard_mengurutkan_penting_paling_atas_lalu_terbaru(): void
    {
        [$staf] = $this->buatUser(6);
        $this->pengumuman('Info terbaru', 'Info', '2026-12-06 10:00:00');
        $this->pengumuman('Penting lama', 'Penting', '2026-12-01 10:00:00');
        $this->pengumuman('Peringatan', 'Peringatan', '2026-12-05 10:00:00');
        $this->pengumuman('Sukses', 'Sukses', '2026-12-06 11:00:00');
        $this->pengumuman('Penting baru', 'Penting', '2026-12-03 10:00:00');

        $this->actingAs($staf)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
            ->where('pengumuman', fn ($daftar) => collect($daftar)->pluck('judul')->all() === ['Penting baru', 'Penting lama', 'Peringatan', 'Info terbaru', 'Sukses']));
    }

    public function test_dashboard_eksekutif_empat_teratas_memuat_penting_walau_lama(): void
    {
        [$hc] = $this->buatUser(3);
        foreach (range(1, 5) as $i) {
            $this->pengumuman("Info {$i}", 'Info', "2026-12-0{$i} 10:00:00");
        }
        $this->pengumuman('Penting paling lama', 'Penting', '2026-11-01 10:00:00');

        $this->actingAs($hc)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
            ->component('Dashboard')
            ->has('pengumuman', 4)
            ->where('pengumuman.0.judul', 'Penting paling lama'));
    }

    public function test_pengumuman_setipe_yang_dibuat_di_hari_sama_tanggal_selesai_terdekat_dulu(): void
    {
        [$staf] = $this->buatUser(6);
        // Dua pengingat dari satu jalan perintah harian: beda satu detik (kondisi nyata di MySQL lokal)
        foreach ([['Pengingat AST-0004', '2026-12-20', '00:00:01'], ['Pengingat AST-0007', '2027-01-05', '00:00:02']] as [$judul, $selesai, $jam]) {
            $this->pengumuman($judul, 'Penting', "2026-12-06 {$jam}");
            Pengumuman::where('judul', $judul)->update(['tgl_mulai' => '2026-12-06', 'tgl_selesai' => $selesai]);
        }
        $this->travelTo('2026-12-06 08:00:00');

        $this->actingAs($staf)->get(route('dashboard'))->assertInertia(fn (Assert $p) => $p
            ->where('pengumuman', fn ($daftar) => collect($daftar)->pluck('judul')->all() === ['Pengingat AST-0004', 'Pengingat AST-0007']));
    }
}
