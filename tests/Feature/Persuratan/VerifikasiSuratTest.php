<?php

namespace Tests\Feature\Persuratan;

use App\Models\PengaturanSuratLayout;
use App\Models\SuratKeluar;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\TestWith;

/** P1 — verifikasi QR publik: hanya lewat qr_code_token, status sebenarnya, data minimum. */
class VerifikasiSuratTest extends PersuratanTestCase
{
    /** Surat terbit untuk karyawan tujuan yang punya data pribadi lengkap. */
    private function suratTerbit(): SuratKeluar
    {
        $tujuan = $this->buatUser(6);
        DB::table('karyawans')->where('user_id', $tujuan->id)->update([
            'alamat_ktp' => 'Jl. Rahasia No. 7', 'no_telp' => '6281299990000', 'tgl_lahir' => '1990-02-03',
        ]);

        $surat = $this->buatDraf($this->buatUser(6), 'SKET');
        $surat->update(['karyawan_id' => $tujuan->karyawan->id, 'isi_surat_final' => '<p>Isi rahasia surat</p>']);
        $this->setujui($surat);
        // Halaman verifikasi diuji sebagai tamu, bukan sebagai CEO yang baru menyetujui
        $this->app['auth']->forgetGuards();

        return $surat->fresh();
    }

    #[TestWith(['surat.verifikasi'])]
    #[TestWith(['keluar.verifikasi'])]
    public function test_surat_terbit_sah_dengan_data_minimum_tanpa_login(string $route): void
    {
        $surat = $this->suratTerbit();
        $ceo = $this->ceo();

        $respons = $this->get(route($route, $surat->qr_code_token));

        $respons->assertOk()->assertInertia(fn (Assert $p) => $p
            ->component('Persuratan/Verifikasi')
            ->where('surat', [
                'nomor_surat' => $surat->nomor_surat,
                'perihal' => 'Template SKET',
                'tanggal_terbit' => $surat->tanggal_terbit,
                'status' => 'Terbit',
            ])
            ->has('penandatangan', 1)
            ->where('penandatangan.0.nama', $ceo->karyawan->nama_lengkap)
            ->where('penandatangan.0.jabatan', 'Chief Executive Officer')
            ->where('penandatangan.0.label', 'Menyetujui')
            ->has('penandatangan.0.waktu')
            ->missing('layout'));

        $html = $respons->getContent();
        foreach (['Jl. Rahasia', '6281299990000', '1990-02-03', 'Isi rahasia surat', $ceo->email, $ceo->username, $surat->uuid] as $rahasia) {
            $this->assertStringNotContainsString($rahasia, $html);
        }
    }

    public function test_halaman_mencatat_waktu_verifikasi_dan_logo_kop(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('persuratan/layout/logo.png', 'png');
        PengaturanSuratLayout::create([
            'tahun_periode' => '2026', 'nama_perusahaan' => 'PT. LINTAS DATA PRIMA', 'kota_surat' => 'Bantul',
            'logo_header_path' => 'persuratan/layout/logo.png', 'is_active' => true,
        ]);
        $surat = $this->suratTerbit();
        Carbon::setTestNow('2026-12-03 20:15:30');

        $this->get(route('surat.verifikasi', $surat->qr_code_token))
            ->assertInertia(fn (Assert $p) => $p
                ->where('diverifikasi_pada', '2026-12-03 20:15:30')
                ->where('perusahaan.nama', 'PT. LINTAS DATA PRIMA')
                ->where('perusahaan.logo', Storage::disk('public')->url('persuratan/layout/logo.png')));

        // Berkas logo hilang: halaman jatuh ke teks nama perusahaan, bukan gambar rusak
        Storage::disk('public')->delete('persuratan/layout/logo.png');
        $this->get(route('surat.verifikasi', $surat->qr_code_token))
            ->assertInertia(fn (Assert $p) => $p->where('perusahaan.logo', null));
    }

    /** Token salah, uuid draf, uuid surat terbit, dan token draf: halaman & data identik (tidak membocorkan keberadaan surat). */
    public function test_token_tidak_valid_mendapat_halaman_404_yang_sama(): void
    {
        $draf = $this->buatDraf($this->buatUser(6), 'SKET');
        // Token tanpa nomor (data lama / tidak konsisten) tetap tidak boleh dinyatakan sah
        $drafBertoken = $this->buatDraf($this->buatUser(6), 'SKET');
        $drafBertoken->forceFill(['qr_code_token' => 'token-draf-lama'])->save();
        $terbit = $this->suratTerbit();
        Carbon::setTestNow('2026-12-03 20:15:30');

        $props = [];
        foreach (['token-asal-asalan', $draf->uuid, $terbit->uuid, 'token-draf-lama'] as $token) {
            $this->get(route('surat.verifikasi', $token))
                ->assertNotFound()
                ->assertInertia(function (Assert $p) use (&$props) {
                    $p->component('Persuratan/VerifikasiTidakValid')->missing('surat')->missing('penandatangan');
                    $props[] = collect($p->toArray()['props'])->only(['perusahaan', 'diverifikasi_pada'])->all();
                });
        }

        $this->assertCount(1, array_unique(array_map('serialize', $props)));
        $this->get(route('keluar.verifikasi', $draf->uuid))->assertNotFound();
    }

    public function test_surat_dicabut_tampil_dibatalkan_tanpa_alasan(): void
    {
        $surat = $this->suratTerbit();
        $surat->update(['status' => 'Batal', 'alasan_batal' => 'Alasan internal pencabutan']);

        $respons = $this->get(route('surat.verifikasi', $surat->qr_code_token));

        $respons->assertOk()->assertInertia(fn (Assert $p) => $p
            ->where('surat.status', 'Batal')
            ->where('surat.nomor_surat', $surat->nomor_surat));
        $this->assertStringNotContainsString('Alasan internal pencabutan', $respons->getContent());
    }

    public function test_daftar_surat_tidak_mengirim_uuid_dan_token_qr(): void
    {
        $pembuat = $this->buatUser(6);
        $surat = $this->buatDraf($pembuat, 'SKET');
        $this->setujui($surat);

        $this->actingAs($pembuat)->get(route('keluar.index'))
            ->assertInertia(fn (Assert $p) => $p
                ->has('suratKeluars.data.0', fn (Assert $s) => $s
                    ->where('id', $surat->id)
                    ->missing('uuid')
                    ->missing('qr_code_token')
                    ->etc()));
    }
}
