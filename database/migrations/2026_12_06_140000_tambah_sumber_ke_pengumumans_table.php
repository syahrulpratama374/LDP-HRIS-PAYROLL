<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penanda asal pengumuman (SRS 22 A7): 'manual' (dibuat lewat form) atau sumber otomatis, mis.
 * 'pengingat_pajak_aset'. Pengumuman otomatis tetap tercatat atas akun Admin (FK pembuat_id), tetapi
 * tampil "Sistem LDP HRIS (otomatis)". Baris pengingat lama dari perintah harian sebelum A6 (judul
 * "… PERINGATAN PAJAK ASET: …", tipe Penting) ikut ditandai; lokal 0 baris.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengumumans', function (Blueprint $table) {
            $table->string('sumber', 30)->default('manual')->after('tipe_banner');
        });

        DB::table('pengumumans')
            ->where('judul', 'like', '%PERINGATAN PAJAK ASET:%')
            ->where('tipe_banner', 'Penting')
            ->update(['sumber' => 'pengingat_pajak_aset']);
    }

    public function down(): void
    {
        Schema::table('pengumumans', function (Blueprint $table) {
            $table->dropColumn('sumber');
        });
    }
};
