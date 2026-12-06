<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Penghitung nomor kode aset per tahun (SRS 22 A3, K4): nomor hanya naik, sehingga kode aset yang
 * pernah dipakai tidak dipakai ulang walaupun asetnya dihapus. Nilai awal diambil dari nomor terbesar
 * pada kode AST-{tahun}-{nomor} yang sudah ada. Nomor aset yang pernah dihapus sebelum migrasi tidak
 * dapat diketahui; di produksi nilai awal dinaikkan manual bila HC/GA pernah mencetak nomor lebih besar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penomoran_asets', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun')->unique();
            $table->unsignedInteger('nomor_terakhir')->default(0);
            $table->timestamps();
        });

        $terbesar = [];
        foreach (DB::table('asets')->pluck('kode_aset') as $kode) {
            if (preg_match('/^AST-(\d{4})-(\d+)$/', (string) $kode, $m)) {
                $terbesar[(int) $m[1]] = max($terbesar[(int) $m[1]] ?? 0, (int) $m[2]);
            }
        }

        $sekarang = now();
        foreach ($terbesar as $tahun => $nomor) {
            DB::table('penomoran_asets')->insert([
                'tahun' => $tahun, 'nomor_terakhir' => $nomor, 'created_at' => $sekarang, 'updated_at' => $sekarang,
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('penomoran_asets');
    }
};
