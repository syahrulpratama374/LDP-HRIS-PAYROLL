<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Master Potongan Absensi (arahan Pak Hakim 3 Des 2026): satu aturan per status kehadiran yang bisa
 * diaktifkan/dinonaktifkan HC, dengan nilai nominal tetap atau persentase. Semua aturan awal NONAKTIF
 * (perusahaan belum menerapkan potongan absensi). Isi awal lewat MasterPotonganAbsensiSeeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('master_potongan_absensis', function (Blueprint $table) {
            $table->id();
            $table->string('status_kehadiran', 20)->unique();
            $table->boolean('is_aktif')->default(false);
            $table->string('metode', 20);
            $table->string('satuan', 20);
            $table->decimal('nilai', 15, 2)->default(0);
            $table->string('dasar_persentase', 30)->nullable();
            $table->string('hitung_terlambat_dari', 20)->nullable();
            $table->decimal('batas_maks_bulanan', 15, 2)->nullable();
            $table->string('keterangan')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_potongan_absensis');
    }
};
