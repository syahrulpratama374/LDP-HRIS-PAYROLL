<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Tanda tangan unggah gambar sudah ada di UI dan controller sejak ef1dcc5, tetapi enum kolom hanya
 * canvas/qr_code sehingga persetujuan dengan unggahan gagal di MySQL strict.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('approval_surat_keluars', function (Blueprint $table) {
            $table->enum('jenis_ttd', ['canvas', 'qr_code', 'upload_gambar'])->nullable()->change();
        });
    }

    public function down(): void
    {
        $dipakai = DB::table('approval_surat_keluars')->where('jenis_ttd', 'upload_gambar')->count();
        if ($dipakai > 0) {
            throw new RuntimeException("Tidak bisa dibalik: {$dipakai} langkah persetujuan memakai jenis_ttd upload_gambar.");
        }

        Schema::table('approval_surat_keluars', function (Blueprint $table) {
            $table->enum('jenis_ttd', ['canvas', 'qr_code'])->nullable()->change();
        });
    }
};
