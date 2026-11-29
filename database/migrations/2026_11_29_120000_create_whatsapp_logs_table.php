<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat pengiriman notifikasi WhatsApp. Nomor lengkap TIDAK disimpan (hanya tersamar)
 * dan isi pesan dienkripsi lewat cast model. Dibersihkan otomatis (model:prune).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('whatsapp_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('karyawan_id')->nullable()->constrained('karyawans')->nullOnDelete();
            $table->string('nomor_tersamar', 20)->nullable();
            $table->string('template', 50)->index();
            $table->text('isi_pesan');
            $table->string('driver', 20);
            $table->boolean('mode_uji')->default(true);
            $table->string('status', 20)->index();
            $table->unsignedTinyInteger('percobaan')->default(0);
            $table->string('respons_ringkas', 500)->nullable();
            $table->timestamp('dikirim_pada')->nullable();
            $table->timestamps();

            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('whatsapp_logs');
    }
};
