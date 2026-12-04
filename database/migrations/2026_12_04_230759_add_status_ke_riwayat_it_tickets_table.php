<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat penanganan IT Ticket mencatat perubahan status (SRS 21 K5). Baris lama tetap null
 * (sebelumnya hanya progres yang dicatat).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_it_tickets', function (Blueprint $table) {
            $table->string('status_sebelumnya', 30)->nullable()->after('user_id');
            $table->string('status_baru', 30)->nullable()->after('status_sebelumnya');
        });
    }

    /** Ditolak bila sudah ada riwayat berstatus, agar jejak perubahan status tidak hilang diam-diam. */
    public function down(): void
    {
        $dipakai = DB::table('riwayat_it_tickets')->whereNotNull('status_baru')->count();
        if ($dipakai > 0) {
            throw new RuntimeException("Tidak bisa dibalik: {$dipakai} riwayat IT Ticket sudah mencatat status.");
        }

        Schema::table('riwayat_it_tickets', function (Blueprint $table) {
            $table->dropColumn(['status_sebelumnya', 'status_baru']);
        });
    }
};
