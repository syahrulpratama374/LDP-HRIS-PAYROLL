<?php

namespace Tests\Feature\Sistem;

use App\Models\ItTicket;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Keuangan\KeuanganTestCase;

/**
 * Dasar test IT Helpdesk: departemen HC (petugas) dan INF (bukan petugas), menu IT Helpdesk untuk semua role,
 * menu Monitoring IT Ticket untuk role 1, 3, 5, 6 (sama dengan data).
 */
abstract class ItTicketTestCase extends KeuanganTestCase
{
    protected const DEPT_HC = 1;

    protected const DEPT_INF = 2;

    protected function setUp(): void
    {
        parent::setUp();

        foreach ([self::DEPT_HC => ['HC', 'Human Capital'], self::DEPT_INF => ['INF', 'Infra & Backbone']] as $id => [$kode, $nama]) {
            DB::table('departemens')->insert(['id' => $id, 'kode_departemen' => $kode, 'nama_departemen' => $nama, 'is_wajib_logbook' => false, 'created_at' => now(), 'updated_at' => now()]);
        }
        foreach ([1, 2, 3, 4, 5, 6] as $role) {
            $this->beriMenu($role, 'ticket.index');
        }
        foreach ([1, 3, 5, 6] as $role) {
            $this->beriMenu($role, ItTicket::ROUTE_MONITORING);
        }
    }

    /** Karyawan role 6 di departemen INF (bukan petugas). */
    protected function pelapor(): User
    {
        return $this->buatUser(6, self::DEPT_INF)[0];
    }

    /** Staf role 6 di departemen HC (petugas lewat departemen). */
    protected function petugas(): User
    {
        return $this->buatUser(6, self::DEPT_HC)[0];
    }

    /** @param  array<string, mixed>  $ubah */
    protected function isianTiket(array $ubah = []): array
    {
        return array_merge([
            'judul' => 'Printer lantai 2 macet',
            'modul' => 'Hardware',
            'prioritas' => 'Sedang',
            'deskripsi' => 'Kertas tersangkut setiap mencetak.',
        ], $ubah);
    }
}
