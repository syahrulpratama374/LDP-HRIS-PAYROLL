<?php

namespace Tests\Unit;

use App\Models\AuditTrail;
use PHPUnit\Framework\TestCase;

/**
 * Pengaman panjang teks audit_trails.aksi (varchar 255).
 */
class PotongAksiAuditTrailTest extends TestCase
{
    public function test_teks_sepanjang_kolom_tidak_diubah(): void
    {
        $aksi = str_repeat('a', AuditTrail::PANJANG_MAKS_AKSI);

        $this->assertSame($aksi, AuditTrail::potongAksi($aksi));
    }

    public function test_teks_melebihi_kolom_dipotong_dengan_akhiran_elipsis(): void
    {
        $hasil = AuditTrail::potongAksi(str_repeat('é', AuditTrail::PANJANG_MAKS_AKSI + 1));

        $this->assertSame(AuditTrail::PANJANG_MAKS_AKSI, mb_strlen($hasil));
        $this->assertStringEndsWith('é…', $hasil);
    }
}
