<?php

namespace Tests\Feature\Persuratan;

use App\Models\DelegasiWewenang;
use App\Models\PengaturanSuratLayout;
use App\Models\SuratKeluar;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * P5 — Audit Trail persuratan: setiap aksi surat, template & rute, layout kop, dan delegasi tercatat
 * (siapa, aksi, data lama → baru seperlunya) tanpa isi surat, alasan bebas, maupun nama karyawan.
 * Draf yang sudah punya riwayat persetujuan tidak boleh dihapus (riwayat tidak ikut hilang).
 */
class AuditTrailPersuratanTest extends PersuratanTestCase
{
    private const ISI_RAHASIA = '<p>Isi rahasia surat keterangan gaji 12.345.678</p>';

    private const ALASAN_RAHASIA = 'Alasan pribadi: sedang dirawat di rumah sakit';

    private User $pembuat;

    protected function setUp(): void
    {
        parent::setUp();
        $this->pembuat = $this->buatUser(6);
    }

    /** @return array<int, object> baris audit modul tertentu, urut id */
    private function audit(string $modul): array
    {
        return DB::table('audit_trails')->where('modul', $modul)->orderBy('id')->get()->all();
    }

    private function auditTerakhir(string $modul): object
    {
        $baris = $this->audit($modul);
        $this->assertNotEmpty($baris, "Tidak ada Audit Trail modul {$modul}.");

        return end($baris);
    }

    /** Tidak ada isi surat, alasan bebas, atau nama karyawan di baris audit mana pun. */
    private function assertAuditTanpaDataPribadi(): void
    {
        foreach (DB::table('audit_trails')->get() as $baris) {
            $teks = $baris->aksi.' '.$baris->data_lama.' '.$baris->data_baru;
            $this->assertStringNotContainsString('rahasia', $teks);
            $this->assertStringNotContainsString('rumah sakit', $teks);
            $this->assertStringNotContainsString('Karyawan ', $teks, 'Nama karyawan tidak boleh tercatat.');
        }
    }

    private function dekode(?string $teks): array
    {
        return json_decode((string) $teks, true) ?? [];
    }

    public function test_buat_draf_tercatat_tanpa_isi_surat(): void
    {
        $templateId = $this->buatTemplate('SKET');

        $this->actingAs($this->pembuat)->post(route('keluar.store'), [
            'template_id' => $templateId,
            'unit_penerbit_id' => $this->unit('LDP-HC')->id,
            'isi_surat_final' => self::ISI_RAHASIA,
        ])->assertRedirect(route('keluar.index'));

        $surat = SuratKeluar::sole();
        $log = $this->auditTerakhir('Surat Keluar');
        $this->assertSame($this->pembuat->id, $log->user_id);
        $this->assertSame("Buat Draf Surat Keluar #{$surat->id} (SKET)", $log->aksi);
        $baru = $this->dekode($log->data_baru);
        $this->assertSame(['SKET', 'LDP-HC', 'Draft', 1], [$baru['jenis'], $baru['unit_penerbit'], $baru['status'], $baru['jumlah_langkah']]);
        $this->assertSame(hash('sha256', self::ISI_RAHASIA), $baru['isi']['sha256']);
        $this->assertAuditTanpaDataPribadi();
    }

    public function test_ubah_draf_mencatat_hanya_kolom_yang_berubah(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');

        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), [
            'unit_penerbit_id' => $this->unit('LDP-FIN')->id,
            'karyawan_id' => null,
            'isi_surat_final' => self::ISI_RAHASIA,
        ])->assertRedirect(route('keluar.index'));

        $log = $this->auditTerakhir('Surat Keluar');
        $this->assertSame("Ubah Draf Surat Keluar #{$surat->id} (SKET)", $log->aksi);
        $lama = $this->dekode($log->data_lama);
        $baru = $this->dekode($log->data_baru);
        $this->assertSame(['LDP-HC', 'LDP-FIN'], [$lama['unit_penerbit'], $baru['unit_penerbit']]);
        $this->assertSame(hash('sha256', '<p>isi</p>'), $lama['isi']['sha256']);
        $this->assertSame(hash('sha256', self::ISI_RAHASIA), $baru['isi']['sha256']);
        $this->assertArrayNotHasKey('karyawan_tujuan_id', $baru, 'Kolom yang tidak berubah tidak dicatat.');
        $this->assertAuditTanpaDataPribadi();
    }

    public function test_alur_setujui_tolak_ajukan_ulang_reset_dan_terbit_tercatat_berurutan(): void
    {
        $managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $surat = $this->buatDraf($this->pembuat, 'SKET', 'LDP-HC', $this->jabatanManager);
        DB::table('approval_surat_keluars')->insert([
            'surat_keluar_id' => $surat->id, 'urutan_langkah' => 2, 'jabatan_id' => $this->jabatanDirut,
            'label_ttd' => 'Menyetujui, Direktur Utama', 'status' => 'Menunggu', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $isi = fn (string $teks) => ['unit_penerbit_id' => $surat->unit_penerbit_id, 'karyawan_id' => null, 'isi_surat_final' => $teks];

        $this->setujui($surat, $managerHc);
        $this->actingAs($this->ceo())->post(route('keluar.tolak', $surat->id), ['catatan' => self::ALASAN_RAHASIA])->assertSessionHas('success');
        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), $isi('<p>perbaikan</p>'))->assertSessionHas('success');
        $this->setujui($surat, $managerHc);
        $this->actingAs($this->pembuat)->put(route('keluar.update', $surat->id), $isi('<p>perbaikan kedua</p>'))->assertSessionHas('success');
        $this->setujui($surat, $managerHc);
        $nomor = $this->setujui($surat);

        $aksi = array_map(fn ($b) => $b->aksi, $this->audit('Surat Keluar'));
        $this->assertSame([
            "Setujui Langkah 1 Surat Keluar #{$surat->id} (SKET)",
            "Tolak Surat Keluar #{$surat->id} (SKET) di langkah 2",
            "Ajukan Ulang Surat Keluar #{$surat->id} (SKET)",
            "Setujui Langkah 1 Surat Keluar #{$surat->id} (SKET)",
            "Reset Persetujuan Surat Keluar #{$surat->id} (SKET)",
            "Setujui Langkah 1 Surat Keluar #{$surat->id} (SKET)",
            "Terbitkan Surat Keluar {$nomor}",
        ], $aksi);

        $setuju = $this->audit('Surat Keluar')[0];
        $this->assertSame($managerHc->id, $setuju->user_id);
        $baru = $this->dekode($setuju->data_baru);
        $this->assertSame([1, 'Pejabat', 'qr_code'], [$baru['langkah']['urutan'], $baru['langkah']['dasar'], $baru['langkah']['jenis_ttd']]);

        $tolak = $this->audit('Surat Keluar')[1];
        $this->assertSame(['Draft', 'Menunggu_Approval'], [$this->dekode($tolak->data_lama)['status'], $this->dekode($tolak->data_lama)['status_approval']]);
        $this->assertSame('Ditolak', $this->dekode($tolak->data_baru)['status_approval']);

        $terbit = end($aksi) ? $this->auditTerakhir('Surat Keluar') : null;
        $this->assertSame(['Draft', 'Terbit', $nomor], [$this->dekode($terbit->data_lama)['status'], $this->dekode($terbit->data_baru)['status'], $this->dekode($terbit->data_baru)['nomor_surat']]);
        $this->assertAuditTanpaDataPribadi();
    }

    public function test_batalkan_dan_cabut_tercatat_tanpa_alasan(): void
    {
        $draf = $this->buatDraf($this->pembuat, 'SKET');
        $this->actingAs($this->pembuat)->post(route('keluar.batalkan', $draf->id), ['alasan' => self::ALASAN_RAHASIA])->assertSessionHas('success');

        $terbit = $this->buatDraf($this->pembuat, 'SKET');
        $nomor = $this->setujui($terbit);
        $hc = $this->buatUser(3);
        $this->actingAs($hc)->post(route('keluar.cabut', $terbit->id), ['alasan' => self::ALASAN_RAHASIA])->assertSessionHas('success');

        $log = $this->audit('Surat Keluar');
        $batal = collect($log)->firstWhere('aksi', "Batalkan Surat Keluar #{$draf->id} (SKET)");
        $this->assertNotNull($batal);
        $this->assertSame($this->pembuat->id, $batal->user_id);
        $this->assertSame(['Draft', 'Batal'], [$this->dekode($batal->data_lama)['status'], $this->dekode($batal->data_baru)['status']]);
        $this->assertTrue($this->dekode($batal->data_baru)['ada_alasan']);

        $cabut = end($log);
        $this->assertSame([$hc->id, "Cabut Surat Keluar {$nomor}"], [$cabut->user_id, $cabut->aksi]);
        $this->assertSame(['Terbit', 'Batal', $nomor], [$this->dekode($cabut->data_lama)['status'], $this->dekode($cabut->data_baru)['status'], $this->dekode($cabut->data_baru)['nomor_surat']]);
        $this->assertAuditTanpaDataPribadi();
    }

    public function test_hapus_draf_tanpa_riwayat_tercatat(): void
    {
        $surat = $this->buatDraf($this->pembuat, 'SKET');
        $id = $surat->id;

        $this->actingAs($this->pembuat)->delete(route('keluar.destroy', $id))
            ->assertRedirect(route('keluar.index'))->assertSessionHas('success');

        $this->assertDatabaseMissing('surat_keluars', ['id' => $id]);
        $log = $this->auditTerakhir('Surat Keluar');
        $this->assertSame("Hapus Draf Surat Keluar #{$id} (SKET)", $log->aksi);
        $this->assertSame(['Draft', 'SKET'], [$this->dekode($log->data_lama)['status'], $this->dekode($log->data_lama)['jenis']]);
        $this->assertNull($log->data_baru);
    }

    public function test_draf_yang_sudah_punya_riwayat_persetujuan_tidak_dapat_dihapus(): void
    {
        $managerHc = $this->buatUser(5, $this->deptHc, $this->jabatanManager);
        $surat = $this->buatDraf($this->pembuat, 'SKET', 'LDP-HC', $this->jabatanManager);
        $this->actingAs($managerHc)->post(route('keluar.tolak', $surat->id), ['catatan' => 'Perbaiki.'])->assertSessionHas('success');
        $jumlahAudit = DB::table('audit_trails')->count();

        $this->actingAs($this->pembuat)->delete(route('keluar.destroy', $surat->id))
            ->assertSessionHas('error', 'Draf ini sudah punya riwayat persetujuan sehingga tidak dapat dihapus. Gunakan Batalkan agar riwayatnya tetap tersimpan.');

        $this->assertDatabaseHas('surat_keluars', ['id' => $surat->id]);
        $this->assertSame(1, DB::table('riwayat_surat_approvals')->where('surat_keluar_id', $surat->id)->count());
        $this->assertSame($jumlahAudit, DB::table('audit_trails')->count());
    }

    public function test_tambah_template_dan_rute_tercatat_tanpa_konten(): void
    {
        $this->actingAs($this->admin())->post(route('template.store'), [
            'nama_template' => 'Surat Tugas',
            'kode_surat' => 'st',
            'konten' => self::ISI_RAHASIA,
            'rute_approvals' => [
                ['urutan' => 1, 'jabatan_id' => $this->jabatanManager, 'label_ttd' => 'Mengetahui'],
                ['urutan' => 2, 'jabatan_id' => $this->jabatanDirut, 'label_ttd' => 'Menyetujui'],
            ],
        ])->assertSessionHas('success');

        $log = $this->auditTerakhir('Template Surat');
        $this->assertSame('Tambah Template Surat ST (Surat Tugas)', $log->aksi);
        $baru = $this->dekode($log->data_baru);
        $this->assertSame([
            ['urutan' => 1, 'jabatan' => 'MGR', 'label_ttd' => 'Mengetahui'],
            ['urutan' => 2, 'jabatan' => 'CEO', 'label_ttd' => 'Menyetujui'],
        ], $baru['rute']);
        $this->assertSame(hash('sha256', self::ISI_RAHASIA), $baru['konten']['sha256']);
        $this->assertNull($log->data_lama);
        $this->assertAuditTanpaDataPribadi();
    }

    public function test_simpan_layout_kop_mencatat_perubahan_dari_layout_aktif_sebelumnya(): void
    {
        PengaturanSuratLayout::create([
            'tahun_periode' => '2026', 'nama_perusahaan' => 'PT Lama', 'kota_surat' => 'Kediri',
            'logo_header_path' => 'persuratan/layout/logo.png', 'is_active' => true,
        ]);

        $this->actingAs($this->admin())->post(route('layout.store'), [
            'tahun_periode' => '2026', 'nama_perusahaan' => 'PT Baru', 'kota_surat' => 'Kediri',
        ])->assertSessionHas('success');

        $log = $this->auditTerakhir('Layout Kop Surat');
        $baruId = PengaturanSuratLayout::latest('id')->value('id');
        $this->assertSame("Simpan Layout Kop Surat #{$baruId} (periode 2026)", $log->aksi);
        $this->assertSame(['nama_perusahaan' => 'PT Lama'], array_diff_key($this->dekode($log->data_lama), ['layout_id' => 1]));
        $this->assertSame('PT Baru', $this->dekode($log->data_baru)['nama_perusahaan']);
        $this->assertArrayNotHasKey('logo_header_path', $this->dekode($log->data_baru), 'Logo yang diwarisi tidak berubah.');
    }

    public function test_buat_cabut_dan_hapus_delegasi_tercatat_tanpa_alasan(): void
    {
        $pemberi = $this->buatUser(5, $this->deptHc, $this->jabatanManager)->karyawan;
        $penerima = $this->buatUser(6)->karyawan;
        $admin = $this->admin();

        $this->actingAs($admin)->post(route('admin.delegasi.store'), [
            'pemberi_id' => $pemberi->id, 'penerima_id' => $penerima->id,
            'tgl_mulai' => '2026-12-10', 'tgl_selesai' => '2026-12-12', 'alasan' => self::ALASAN_RAHASIA,
        ])->assertSessionHas('success');
        $delegasi = DelegasiWewenang::sole();
        $this->actingAs($admin)->patch(route('admin.delegasi.status', $delegasi->id))->assertSessionHas('success');
        $this->actingAs($admin)->delete(route('admin.delegasi.destroy', $delegasi->id))->assertSessionHas('success');

        $log = $this->audit('Delegasi Wewenang');
        $this->assertSame([
            "Buat Delegasi Wewenang #{$delegasi->id}",
            "Ubah Status Delegasi Wewenang #{$delegasi->id} (Aktif → Dicabut)",
            "Hapus Delegasi Wewenang #{$delegasi->id}",
        ], array_map(fn ($b) => $b->aksi, $log));
        $baru = $this->dekode($log[0]->data_baru);
        $this->assertSame([$pemberi->id, $penerima->id, '2026-12-10', '2026-12-12', 'Aktif'],
            [$baru['pemberi_id'], $baru['penerima_id'], $baru['tgl_mulai'], $baru['tgl_selesai'], $baru['status']]);
        $this->assertSame([['status' => 'Aktif'], ['status' => 'Dicabut']], [$this->dekode($log[1]->data_lama), $this->dekode($log[1]->data_baru)]);
        $this->assertSame('Dicabut', $this->dekode($log[2]->data_lama)['status']);
        $this->assertSame($admin->id, $log[2]->user_id);
        $this->assertAuditTanpaDataPribadi();
    }
}
