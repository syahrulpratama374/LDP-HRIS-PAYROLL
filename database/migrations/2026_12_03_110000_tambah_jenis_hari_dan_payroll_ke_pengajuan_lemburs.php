<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lembur tarif tetap perusahaan (P3, Q3, Q9–Q11):
 * - pengajuan_lemburs.jenis_hari: hari_kerja | libur | idul_fitri (diisi saat pengajuan, bisa dikoreksi saat approval).
 * - pengajuan_lemburs.payroll_id: payroll yang membayar lembur ini; lembur bulan N dibayar di payroll N+1, dan
 *   lembur yang telat disetujui ikut payroll berikutnya tanpa dibayar dua kali.
 * - hari_liburs.is_idul_fitri: penanda Hari Raya Idul Fitri (tarif lembur tersendiri).
 * Data lama: pengajuan_lemburs lokal 0 baris; jenis_hari kosong diisi otomatis saat payroll menghitungnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_lemburs', function (Blueprint $table) {
            $table->string('jenis_hari', 20)->nullable()->after('jam_selesai');
            $table->foreignId('payroll_id')->nullable()->after('status_approval')->constrained('payrolls')->nullOnDelete();
        });

        Schema::table('hari_liburs', function (Blueprint $table) {
            $table->boolean('is_idul_fitri')->default(false)->after('is_cuti_bersama');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_lemburs', function (Blueprint $table) {
            $table->dropConstrainedForeignId('payroll_id');
            $table->dropColumn('jenis_hari');
        });

        Schema::table('hari_liburs', function (Blueprint $table) {
            $table->dropColumn('is_idul_fitri');
        });
    }
};
