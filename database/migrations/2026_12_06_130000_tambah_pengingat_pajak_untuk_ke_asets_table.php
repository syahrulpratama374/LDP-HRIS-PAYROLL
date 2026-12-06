<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda pengingat pajak aset (SRS 22 A6, K5): tanggal jatuh tempo yang sudah dibuatkan pengumuman
 * pengingat. Pengingat tidak dibuat ulang selama nilainya sama dengan tgl_expired_pajak; bila jatuh tempo
 * diperpanjang, nilainya berbeda sehingga pengingat dibuat lagi saat masuk rentang 30 hari.
 * Data lama: kosong (belum pernah diingatkan).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asets', function (Blueprint $table) {
            $table->date('pengingat_pajak_untuk')->nullable()->after('tgl_expired_pajak');
        });
    }

    public function down(): void
    {
        Schema::table('asets', function (Blueprint $table) {
            $table->dropColumn('pengingat_pajak_untuk');
        });
    }
};
