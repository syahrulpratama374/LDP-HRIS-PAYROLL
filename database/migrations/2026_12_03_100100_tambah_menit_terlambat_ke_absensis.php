<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Angka keterlambatan sebagai kolom (sebelumnya hanya teks di `catatan`, mis. "Reguler | Terlambat 104 menit"):
 * - menit_terlambat = menit SESUDAH batas toleransi (sama dengan angka di catatan), diisi saat clock-in Terlambat.
 * - toleransi_menit = toleransi yang berlaku saat clock-in, agar "dihitung dari jam masuk" = menit + toleransi.
 *
 * Data lama: menit_terlambat diisi dari teks catatan HANYA bila terbaca; toleransi_menit dibiarkan kosong
 * (toleransi saat itu tidak tercatat, tidak ditebak). Status dan catatan tidak diubah.
 */
return new class extends Migration
{
    private const POLA = '/Terlambat ([\d\.]+) menit/i';

    public function up(): void
    {
        Schema::table('absensis', function (Blueprint $table) {
            $table->unsignedInteger('menit_terlambat')->nullable()->after('status');
            $table->unsignedSmallInteger('toleransi_menit')->nullable()->after('menit_terlambat');
        });

        DB::table('absensis')->where('status', 'Terlambat')->whereNull('menit_terlambat')->orderBy('id')
            ->each(function ($baris) {
                if (preg_match(self::POLA, (string) $baris->catatan, $cocok)) {
                    DB::table('absensis')->where('id', $baris->id)
                        ->update(['menit_terlambat' => (int) round((float) $cocok[1])]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('absensis', function (Blueprint $table) {
            $table->dropColumn(['menit_terlambat', 'toleransi_menit']);
        });
    }
};
