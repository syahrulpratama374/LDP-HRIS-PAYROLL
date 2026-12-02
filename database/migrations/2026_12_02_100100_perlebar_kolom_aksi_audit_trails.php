<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom audit_trails.aksi diperlebar dari varchar(50) ke varchar(255).
 *
 * Dengan 50 karakter, teks seperti "Melihat No. Rekening BCA milik <nama> (<NIK>)" tidak muat dan
 * MySQL strict menolaknya (Data too long), sehingga kode harus memendekkan teks dan menghilangkan
 * informasi. Pemotongan di kode tetap dipertahankan sebagai pengaman (AuditTrail::potongAksi).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('audit_trails', function (Blueprint $table) {
            $table->string('aksi', 255)->nullable()->change();
        });
    }

    /**
     * Sengaja GAGAL bila ada teks lebih dari 50 karakter, agar isi Audit Trail tidak terpotong diam-diam.
     */
    public function down(): void
    {
        $jumlahPanjang = DB::table('audit_trails')->whereRaw('LENGTH(aksi) > 50')->count();

        if ($jumlahPanjang > 0) {
            throw new RuntimeException("audit_trails berisi {$jumlahPanjang} baris dengan aksi lebih dari 50 karakter. Kolom tidak dipersempit agar isinya tidak terpotong.");
        }

        Schema::table('audit_trails', function (Blueprint $table) {
            $table->string('aksi', 50)->nullable()->change();
        });
    }
};
