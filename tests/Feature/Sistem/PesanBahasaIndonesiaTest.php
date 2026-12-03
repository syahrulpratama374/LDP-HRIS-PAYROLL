<?php

namespace Tests\Feature\Sistem;

use App\Models\User;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Pesan validasi dan autentikasi bawaan Laravel tampil dalam Bahasa Indonesia (lang/id).
 */
class PesanBahasaIndonesiaTest extends KeuanganTestCase
{
    public function test_locale_aplikasi_bahasa_indonesia(): void
    {
        $this->assertSame('id', app()->getLocale());
    }

    public function test_login_password_salah_berpesan_indonesia(): void
    {
        $user = User::factory()->create();

        $this->post('/login', ['username' => $user->username, 'password' => 'salah'])
            ->assertSessionHasErrors(['username' => 'Username atau password salah.']);

        $this->assertGuest();
    }

    public function test_form_tambah_karyawan_kosong_berpesan_indonesia_dengan_nama_atribut(): void
    {
        $this->beriMenu(3, 'karyawan.index');
        [$hc] = $this->buatUser(3);

        $this->actingAs($hc)
            ->post(route('karyawan.store'), ['keluargas' => [['nama_anggota' => '']]])
            ->assertSessionHasErrors([
                'nik_internal' => 'NIK internal wajib diisi.',
                'email_kantor' => 'Email kantor wajib diisi.',
                'departemen_id' => 'Departemen wajib diisi.',
                'ptkp_id' => 'Status PTKP wajib diisi.',
                'keluargas.0.nama_anggota' => 'Nama anggota keluarga wajib diisi.',
            ]);
    }
}
