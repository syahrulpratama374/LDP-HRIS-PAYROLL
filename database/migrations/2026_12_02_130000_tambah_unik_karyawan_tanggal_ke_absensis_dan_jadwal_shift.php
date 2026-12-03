<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu karyawan hanya boleh punya satu baris absensi dan satu jadwal roster per tanggal.
 * Sebelumnya hanya dijaga kode (cek exists()/first() lalu create), sehingga klik ganda atau dua tab
 * yang mengirim clock-in hampir bersamaan bisa membuat dua baris (payroll menghitung ganda).
 * Data ganda sebelum migrasi ini: 0 di kedua tabel (SELECT ... GROUP BY karyawan_id, tanggal
 * HAVING COUNT(*) > 1, 2026-12-02).
 *
 * Penulis tabel yang menangani bentrok indeks ini:
 * - AbsensiController::store (clock-in menangkap UniqueConstraintViolationException).
 * - RunDailyAutomation (Auto-Cuti/Auto-Alpha melewati baris yang sudah ada).
 * - JadwalShiftController::store (updateOrCreate, bentrok diulang sebagai update).
 *
 * Di MySQL, indeks *_karyawan_id_foreign dibuang otomatis begitu indeks unik yang diawali
 * karyawan_id ada (cukup untuk foreign key). Karena itu down() membuat ulang indeks karyawan_id
 * lebih dulu; tanpa itu MySQL menolak dropUnique (indeks dibutuhkan foreign key).
 *
 * Migrasi sengaja GAGAL bila ternyata ada baris ganda, agar data tidak dihapus diam-diam.
 * Bersihkan dulu secara sadar (dengan backup), lalu ulangi.
 */
return new class extends Migration
{
    /** tabel => nama indeks unik */
    private const INDEKS = [
        'absensis' => 'absensis_karyawan_id_tanggal_unique',
        'jadwal_shift_karyawans' => 'jadwal_shift_karyawans_karyawan_id_tanggal_unique',
    ];

    public function up(): void
    {
        foreach (array_keys(self::INDEKS) as $tabel) {
            $ganda = DB::table($tabel)
                ->select('karyawan_id', 'tanggal', DB::raw('COUNT(*) as jumlah'))
                ->groupBy('karyawan_id', 'tanggal')
                ->havingRaw('COUNT(*) > 1')
                ->get();

            if ($ganda->isNotEmpty()) {
                $daftar = $ganda->map(fn ($b) => "karyawan {$b->karyawan_id} - {$b->tanggal} ({$b->jumlah}x)")->implode(', ');

                throw new RuntimeException("{$tabel} berisi baris ganda: {$daftar}. Bersihkan dulu (dengan backup), lalu jalankan ulang.");
            }
        }

        foreach (self::INDEKS as $tabel => $nama) {
            Schema::table($tabel, function (Blueprint $table) use ($nama) {
                $table->unique(['karyawan_id', 'tanggal'], $nama);
            });
        }
    }

    public function down(): void
    {
        foreach (self::INDEKS as $tabel => $nama) {
            Schema::table($tabel, function (Blueprint $table) use ($tabel, $nama) {
                $table->index('karyawan_id', "{$tabel}_karyawan_id_foreign");
                $table->dropUnique($nama);
            });
        }
    }
};
