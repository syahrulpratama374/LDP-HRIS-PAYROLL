<?php

namespace Tests\Feature\Kepegawaian;

use App\Models\Karyawan;
use App\Models\KeluargaKaryawan;
use App\Models\User;
use App\Services\Kepegawaian\DataSensitifKaryawan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Data sensitif karyawan (No. KTP, NPWP, rekening, BPJS, NIK keluarga): props halaman hanya berisi
 * versi tersamar, nilai rusak tampil "tidak terbaca", dan simpan Edit tanpa isian tidak menimpa nilai lama.
 */
class DataSensitifKaryawanTest extends KeuanganTestCase
{
    private const KTP = '3401010101010001';

    private const NPWP = '012345678901000';

    private const REKENING = '0987654321';

    private const BPJS_KES = '0001234567890';

    private const BPJS_TK = '19087654321';

    private const NIK_ISTRI = '3401010101010002';

    private User $hc;

    private User $pemilik;

    private int $karyawanId;

    private int $keluargaId;

    protected function setUp(): void
    {
        parent::setUp();
        DB::table('departemens')->insert(['id' => 1, 'kode_departemen' => 'HC', 'nama_departemen' => 'Human Capital', 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('jabatans')->insert(['id' => 1, 'kode_jabatan' => 'STF', 'nama_jabatan' => 'Staff', 'tunjangan' => 0, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('golongans')->insert(['id' => 1, 'kode_golongan' => 'GOL-1A', 'nama_golongan' => 'Junior', 'gaji_pokok' => 4500000, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('master_ptkps')->insert(['id' => 1, 'kode_ptkp' => 'TK/0', 'deskripsi' => 'TK', 'nominal_neto_tahunan' => 54000000, 'created_at' => now(), 'updated_at' => now()]);
        $this->beriMenu(3, 'karyawan.index');

        [$this->hc] = $this->buatUser(3);
        [$this->pemilik, $this->karyawanId] = $this->buatUser(6);
        DB::table('karyawans')->where('id', $this->karyawanId)->update([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'email_kantor' => 'dudu@ldp.test',
            'alamat_ktp' => 'Jl. A', 'alamat_domisili' => 'Jl. A', 'jenis_kelamin' => 'Laki-laki',
            'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281',
            'no_ktp_encrypted' => Crypt::encryptString(self::KTP),
            'npwp_encrypted' => Crypt::encryptString(self::NPWP),
            'no_rek_bca_encrypted' => Crypt::encryptString(self::REKENING),
            'no_bpjs_kesehatan' => self::BPJS_KES,
            'no_bpjs_ketenagakerjaan' => self::BPJS_TK,
        ]);
        $this->pemilik->update(['username' => 'LDP-26099', 'email' => 'dudu@ldp.test']);
        $this->keluargaId = DB::table('keluarga_karyawans')->insertGetId([
            'karyawan_id' => $this->karyawanId, 'jenis_relasi' => 'Istri', 'nama_anggota' => 'Siti',
            'nik_keluarga_encrypted' => Crypt::encryptString(self::NIK_ISTRI), 'jenis_kelamin' => 'Perempuan',
            'status_tanggungan_bpjs' => true, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** Respons tidak boleh memuat ciphertext, nomor lengkap, atau kolom sensitif mentah. */
    private function assertTanpaDataSensitifMentah(TestResponse $res): void
    {
        $isi = json_encode($res->viewData('page'));
        $this->assertStringNotContainsString('_encrypted', $isi);
        foreach ([self::KTP, self::NPWP, self::REKENING, self::BPJS_KES, self::BPJS_TK, self::NIK_ISTRI] as $nomor) {
            $this->assertStringNotContainsString($nomor, $isi);
        }
        // Kolom mentah tidak ada di objek karyawan mana pun (versi tersamar ada di data_sensitif)
        $this->assertDoesNotMatchRegularExpression('/"no_bpjs_(kesehatan|ketenagakerjaan)":"/', $isi);
    }

    private function assertRingkasanTersamar(Assert $page): Assert
    {
        return $page
            ->where('data_sensitif.no_ktp', ['status' => 'ada', 'tersamar' => '************0001'])
            ->where('data_sensitif.npwp', ['status' => 'ada', 'tersamar' => '***********1000'])
            ->where('data_sensitif.no_rek_bca', ['status' => 'ada', 'tersamar' => '******4321'])
            ->where('data_sensitif.no_bpjs_kesehatan.tersamar', '*********7890')
            ->where('data_sensitif.no_bpjs_ketenagakerjaan.tersamar', '*******4321')
            ->where("data_sensitif.keluarga.{$this->keluargaId}", ['status' => 'ada', 'tersamar' => '************0002']);
    }

    public function test_profil_karyawan_hanya_mengirim_versi_tersamar(): void
    {
        $res = $this->actingAs($this->hc)->get(route('karyawan.show', $this->karyawanId))->assertOk();

        $res->assertInertia(fn (Assert $page) => $this->assertRingkasanTersamar($page->component('Kepegawaian/Karyawan/Show')));
        $this->assertTanpaDataSensitifMentah($res);
    }

    public function test_edit_karyawan_tidak_mengirim_nomor_lengkap(): void
    {
        $res = $this->actingAs($this->hc)->get(route('karyawan.edit', $this->karyawanId))->assertOk();

        $res->assertInertia(fn (Assert $page) => $this->assertRingkasanTersamar($page->component('Kepegawaian/Karyawan/Edit'))
            ->missing('karyawan.no_ktp')
            ->missing('karyawan.npwp')
            ->missing('karyawan.no_rek_bca')
            ->missing('karyawan.keluargas.0.nik_keluarga'));
        $this->assertTanpaDataSensitifMentah($res);
    }

    public function test_profil_sendiri_dan_shared_auth_tanpa_data_mentah(): void
    {
        $res = $this->actingAs($this->pemilik)->get(route('profile.edit'))->assertOk();

        $res->assertInertia(fn (Assert $page) => $this->assertRingkasanTersamar($page->component('Profile/Edit'))
            ->where('auth.user.karyawan.id', $this->karyawanId)
            ->missing('auth.user.karyawan.no_ktp_encrypted')
            ->missing('auth.user.karyawan.no_bpjs_kesehatan'));
        $this->assertTanpaDataSensitifMentah($res);
    }

    public function test_daftar_karyawan_tanpa_data_mentah(): void
    {
        $res = $this->actingAs($this->hc)->get(route('karyawan.index'))->assertOk();

        $this->assertTanpaDataSensitifMentah($res);
    }

    public function test_serialisasi_model_menyembunyikan_kolom_sensitif(): void
    {
        $karyawan = Karyawan::with('keluargas')->find($this->karyawanId)->toArray();

        foreach (['no_ktp_encrypted', 'npwp_encrypted', 'no_rek_bca_encrypted', 'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan'] as $kolom) {
            $this->assertArrayNotHasKey($kolom, $karyawan);
        }
        $this->assertArrayNotHasKey('nik_keluarga_encrypted', $karyawan['keluargas'][0]);
        // Kode server tetap bisa membaca atributnya
        $this->assertSame(self::KTP, Crypt::decryptString(Karyawan::find($this->karyawanId)->no_ktp_encrypted));
    }

    public function test_nilai_yang_tidak_bisa_didekripsi_tampil_tidak_terbaca_tanpa_error(): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['no_ktp_encrypted' => 'DUMMY_KTP_ENCRYPTED_1234567890', 'npwp_encrypted' => null]);
        DB::table('keluarga_karyawans')->where('id', $this->keluargaId)->update(['nik_keluarga_encrypted' => 'rusak']);

        foreach ([route('karyawan.show', $this->karyawanId), route('karyawan.edit', $this->karyawanId)] as $url) {
            $this->actingAs($this->hc)->get($url)->assertOk()->assertInertia(fn (Assert $page) => $page
                ->where('data_sensitif.no_ktp', ['status' => 'tidak_terbaca', 'tersamar' => null])
                ->where('data_sensitif.npwp', ['status' => 'kosong', 'tersamar' => null])
                ->where("data_sensitif.keluarga.{$this->keluargaId}.status", 'tidak_terbaca'));
        }
        $this->actingAs($this->pemilik)->get(route('profile.edit'))->assertOk();
    }

    // ===== Simpan Edit: field sensitif kosong = nilai lama tetap =====

    private function payloadEdit(array $ubah = []): array
    {
        return array_merge([
            'nik_internal' => 'LDP-26099', 'nama_lengkap' => 'Dudu', 'jenis_kelamin' => 'Laki-laki',
            'tempat_lahir' => 'Kediri', 'tgl_lahir' => '1995-01-01', 'agama' => 'Islam',
            'status_pernikahan' => 'Kawin', 'alamat_ktp' => 'Jl. A', 'alamat_domisili' => 'Jl. A',
            'email_kantor' => 'dudu@ldp.test', 'tgl_bergabung' => '2024-01-01',
            'departemen_id' => 1, 'jabatan_id' => 1, 'golongan_id' => 1, 'ptkp_id' => 1,
            'nama_kontak_darurat' => 'Ibu', 'no_telp_darurat' => '6281', 'status_aktif' => true,
            'no_ktp' => '', 'npwp' => '', 'no_rek_bca' => '', 'no_bpjs_kesehatan' => '', 'no_bpjs_ketenagakerjaan' => '',
            'keluargas' => [[
                'id' => $this->keluargaId, 'jenis_relasi' => 'Istri', 'nama_anggota' => 'Siti', 'nik_keluarga' => '',
                'tgl_lahir' => '', 'jenis_kelamin' => 'Perempuan', 'status_tanggungan_bpjs' => true,
            ]],
        ], $ubah);
    }

    /** @return array<string, mixed> */
    private function kolomSensitifTersimpan(): array
    {
        return (array) DB::table('karyawans')->where('id', $this->karyawanId)
            ->first(['no_ktp_encrypted', 'npwp_encrypted', 'no_rek_bca_encrypted', 'no_bpjs_kesehatan', 'no_bpjs_ketenagakerjaan'])
            + ['nik_keluarga_encrypted' => DB::table('keluarga_karyawans')->where('id', $this->keluargaId)->value('nik_keluarga_encrypted')];
    }

    public function test_simpan_edit_tanpa_mengisi_field_sensitif_tidak_menimpa_nilai_lama(): void
    {
        $sebelum = $this->kolomSensitifTersimpan();

        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payloadEdit(['nama_lengkap' => 'Dudu Baru']))
            ->assertSessionHasNoErrors();

        $this->assertSame($sebelum, $this->kolomSensitifTersimpan());
        $this->assertSame('Dudu Baru', Karyawan::find($this->karyawanId)->nama_lengkap);
    }

    public function test_simpan_edit_dengan_nilai_baru_mengganti_dan_tetap_terenkripsi(): void
    {
        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payloadEdit([
            'npwp' => '999888777666000', 'no_bpjs_kesehatan' => '0009998887776',
        ]))->assertSessionHasNoErrors();

        $baru = $this->kolomSensitifTersimpan();
        $this->assertSame('999888777666000', Crypt::decryptString($baru['npwp_encrypted']));
        $this->assertStringNotContainsString('999888777666000', $baru['npwp_encrypted']);
        $this->assertSame('0009998887776', $baru['no_bpjs_kesehatan']);
        $this->assertSame(self::KTP, Crypt::decryptString($baru['no_ktp_encrypted']));
    }

    public function test_ktp_tetap_wajib_bila_belum_pernah_tersimpan(): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['no_ktp_encrypted' => '']);

        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payloadEdit())
            ->assertSessionHasErrors('no_ktp');
    }

    public function test_ktp_tidak_terbaca_tidak_wajib_diisi_ulang_dan_tidak_ditimpa(): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['no_ktp_encrypted' => 'DUMMY_KTP_ENCRYPTED_1234567890']);

        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payloadEdit())
            ->assertSessionHasNoErrors();

        $this->assertSame('DUMMY_KTP_ENCRYPTED_1234567890', DB::table('karyawans')->where('id', $this->karyawanId)->value('no_ktp_encrypted'));
    }

    // ===== Tombol "Tampilkan": Gate lihat-data-sensitif + Audit Trail =====

    private function mintaLengkap(User $user, string $jenis, ?int $keluargaId = null, ?int $karyawanId = null): TestResponse
    {
        return $this->actingAs($user)->postJson(
            route('karyawan.dataSensitif', $karyawanId ?? $this->karyawanId),
            array_filter(['jenis' => $jenis, 'keluarga_id' => $keluargaId]),
        );
    }

    public function test_admin_direktur_hc_finance_boleh_melihat_nomor_lengkap(): void
    {
        $this->beriMenu(2, 'karyawan.index');
        $this->beriMenu(4, 'karyawan.index');
        $admin = User::factory()->create(['role_id' => 1]);
        $direktur = User::factory()->create(['role_id' => 2]);
        $finance = User::factory()->create(['role_id' => 4]);

        foreach ([$admin, $direktur, $this->hc, $finance] as $user) {
            $this->mintaLengkap($user, 'no_ktp')->assertOk()->assertExactJson(['status' => 'ada', 'nilai' => self::KTP]);
        }
        $this->mintaLengkap($this->hc, 'no_bpjs_kesehatan')->assertJson(['nilai' => self::BPJS_KES]);
        $this->mintaLengkap($this->hc, 'nik_keluarga', $this->keluargaId)->assertJson(['nilai' => self::NIK_ISTRI]);
    }

    public function test_supervisor_dan_karyawan_lain_ditolak_walau_punya_menu(): void
    {
        $this->beriMenu(5, 'karyawan.index');
        $this->beriMenu(6, 'karyawan.index');
        [$spv] = $this->buatUser(5);
        [$staf] = $this->buatUser(6);

        $this->mintaLengkap($spv, 'no_ktp')->assertForbidden();
        $this->mintaLengkap($staf, 'npwp')->assertForbidden();
        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_tanpa_menu_karyawan_ditolak_middleware(): void
    {
        [$staf] = $this->buatUser(6);

        $this->mintaLengkap($staf, 'no_ktp')->assertForbidden();
    }

    public function test_karyawan_melihat_data_sendiri_dan_keluarganya_lewat_profil(): void
    {
        $this->actingAs($this->pemilik)->postJson(route('profile.dataSensitif'), ['jenis' => 'no_rek_bca'])
            ->assertOk()->assertJson(['status' => 'ada', 'nilai' => self::REKENING]);
        $this->actingAs($this->pemilik)->postJson(route('profile.dataSensitif'), ['jenis' => 'nik_keluarga', 'keluarga_id' => $this->keluargaId])
            ->assertOk()->assertJson(['nilai' => self::NIK_ISTRI]);
    }

    public function test_karyawan_tidak_bisa_melihat_nik_keluarga_karyawan_lain_lewat_profil(): void
    {
        [, $lain] = $this->buatUser(6);
        $keluargaLain = DB::table('keluarga_karyawans')->insertGetId([
            'karyawan_id' => $lain, 'jenis_relasi' => 'Anak', 'nama_anggota' => 'Anak Lain', 'jenis_kelamin' => 'Laki-laki',
            'nik_keluarga_encrypted' => Crypt::encryptString('3401999999999999'), 'status_tanggungan_bpjs' => false,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->actingAs($this->pemilik)->postJson(route('profile.dataSensitif'), ['jenis' => 'nik_keluarga', 'keluarga_id' => $keluargaLain])
            ->assertNotFound();
        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_setiap_pembukaan_tercatat_di_audit_trail_tanpa_nomornya(): void
    {
        $this->mintaLengkap($this->hc, 'npwp')->assertOk();
        $this->mintaLengkap($this->hc, 'nik_keluarga', $this->keluargaId)->assertOk();

        $log = DB::table('audit_trails')->orderBy('id')->get();
        $this->assertCount(2, $log);
        $this->assertSame($this->hc->id, (int) $log[0]->user_id);
        $this->assertSame('Data Sensitif', $log[0]->modul);
        $this->assertSame('Melihat NPWP milik Dudu (LDP-26099)', $log[0]->aksi);
        $this->assertNotNull($log[0]->waktu);
        $this->assertSame(
            ['karyawan_id' => $this->karyawanId, 'nik_internal' => 'LDP-26099', 'jenis' => 'npwp', 'keluarga_id' => null],
            collect(json_decode($log[0]->data_baru, true))->except('ip')->all(),
        );
        $this->assertStringContainsString('NIK anggota keluarga milik Siti', $log[1]->aksi);
        $this->assertStringNotContainsString(self::NPWP, json_encode($log));
        $this->assertStringNotContainsString(self::NIK_ISTRI, json_encode($log));
    }

    public function test_tampilkan_nilai_tidak_terbaca_atau_kosong_tidak_error_dan_tidak_dicatat(): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['no_ktp_encrypted' => 'DUMMY_KTP_ENCRYPTED_1234567890', 'npwp_encrypted' => null]);

        $this->mintaLengkap($this->hc, 'no_ktp')->assertOk()->assertExactJson(['status' => 'tidak_terbaca', 'nilai' => null]);
        $this->mintaLengkap($this->hc, 'npwp')->assertOk()->assertExactJson(['status' => 'kosong', 'nilai' => null]);
        $this->assertSame(0, DB::table('audit_trails')->count());
    }

    public function test_jenis_tidak_dikenal_ditolak_validasi(): void
    {
        $this->mintaLengkap($this->hc, 'password')->assertUnprocessable()->assertJsonValidationErrors('jenis');
    }

    public function test_permintaan_dibatasi_30_per_menit(): void
    {
        for ($i = 0; $i < 30; $i++) {
            $this->mintaLengkap($this->hc, 'no_ktp')->assertOk();
        }

        $this->mintaLengkap($this->hc, 'no_ktp')->assertStatus(429);
    }

    public function test_props_tanpa_data_sensitif_bila_gate_menolak(): void
    {
        $this->beriMenu(5, 'karyawan.index');
        [$spv] = $this->buatUser(5);

        $this->actingAs($spv)->get(route('karyawan.show', $this->karyawanId))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('data_sensitif', null));
    }

    // ===== Centang "Hapus nilai ini" di Edit =====

    public function test_centang_hapus_mengosongkan_field_opsional_dan_nik_keluarga(): void
    {
        $payload = $this->payloadEdit(['hapus_sensitif' => ['npwp', 'no_bpjs_ketenagakerjaan']]);
        $payload['keluargas'][0]['hapus_nik'] = true;

        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $payload)->assertSessionHasNoErrors();

        $tersimpan = $this->kolomSensitifTersimpan();
        $this->assertNull($tersimpan['npwp_encrypted']);
        $this->assertNull($tersimpan['no_bpjs_ketenagakerjaan']);
        $this->assertNull($tersimpan['nik_keluarga_encrypted']);
        $this->assertSame(self::REKENING, Crypt::decryptString($tersimpan['no_rek_bca_encrypted']));
        $this->assertSame(self::BPJS_KES, $tersimpan['no_bpjs_kesehatan']);
    }

    public function test_ktp_tidak_bisa_dihapus_lewat_centang(): void
    {
        $this->actingAs($this->hc)->put(route('karyawan.update', $this->karyawanId), $this->payloadEdit(['hapus_sensitif' => ['no_ktp']]))
            ->assertSessionHasErrors('hapus_sensitif.0');

        $this->assertSame(self::KTP, Crypt::decryptString($this->kolomSensitifTersimpan()['no_ktp_encrypted']));
    }

    /**
     * Kolom audit_trails.aksi varchar(255): MySQL strict menolak teks lebih panjang (SQLite tidak),
     * sehingga panjangnya diasersi langsung. Teks dipendekkan bertahap hanya bila tidak muat.
     *
     * @return array<string, array{string, string, ?string, string}>
     */
    public static function teksAksiPanjang(): array
    {
        return [
            'muat utuh' => ['Dudu', 'npwp', null, 'Melihat NPWP milik Dudu (LDP-26099)'],
            'rekening, nama panjang: tetap utuh' => ['Muhammad Fajar Ramadhan Kusumawardhana', 'no_rek_bca', null, 'Melihat No. Rekening BCA milik Muhammad Fajar Ramadhan Kusumawardhana (LDP-26099)'],
            'keluarga: utuh dengan nama pemilik' => ['Dudu', 'nik_keluarga', 'Siti', 'Melihat NIK anggota keluarga milik Siti (keluarga Dudu) (LDP-26099)'],
            'keluarga, nama pemilik sangat panjang: nama pemilik dilepas' => [str_repeat('A', 230), 'nik_keluarga', 'Siti', 'Melihat NIK anggota keluarga milik Siti (LDP-26099)'],
            'rekening, nama sangat panjang: NIK dilepas' => [str_repeat('B', 220), 'no_rek_bca', null, 'Melihat No. Rekening BCA milik '.str_repeat('B', 220)],
            'rekening, nama melebihi kolom: dipotong' => [str_repeat('C', 240), 'no_rek_bca', null, 'Melihat No. Rekening BCA milik '.str_repeat('C', 223).'…'],
        ];
    }

    #[DataProvider('teksAksiPanjang')]
    public function test_teks_aksi_audit_tidak_melebihi_255_karakter(string $nama, string $jenis, ?string $namaKeluarga, string $harapan): void
    {
        $pemilik = (new Karyawan)->forceFill(['nama_lengkap' => $nama, 'nik_internal' => 'LDP-26099']);
        $keluarga = $namaKeluarga === null ? null : (new KeluargaKaryawan)->forceFill(['nama_anggota' => $namaKeluarga]);

        $aksi = DataSensitifKaryawan::teksAksi($pemilik, $jenis, $keluarga);

        $this->assertSame($harapan, $aksi);
        $this->assertLessThanOrEqual(255, mb_strlen($aksi));
    }

    public function test_pembukaan_rekening_milik_nama_panjang_tercatat_utuh_dengan_nik(): void
    {
        DB::table('karyawans')->where('id', $this->karyawanId)->update(['nama_lengkap' => 'Muhammad Fajar Ramadhan Kusumawardhana']);

        $this->mintaLengkap($this->hc, 'no_rek_bca')->assertOk()->assertJson(['status' => 'ada', 'nilai' => self::REKENING]);

        $log = DB::table('audit_trails')->sole();
        $this->assertSame('Melihat No. Rekening BCA milik Muhammad Fajar Ramadhan Kusumawardhana (LDP-26099)', $log->aksi);
        $this->assertSame('LDP-26099', json_decode($log->data_baru, true)['nik_internal']);
    }
}
