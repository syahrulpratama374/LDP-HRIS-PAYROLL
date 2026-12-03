<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Satu role hanya boleh punya satu baris untuk satu menu di role_has_menus.
 * Sebelum migrasi ini pasangan ganda tidak ada (SELECT role_id, menu_id, COUNT(*) ... HAVING > 1
 * kosong, 2026-12-02), tetapi skema belum menjaganya: INSERT manual atau seeder yang salah bisa
 * menggandakan baris tanpa ketahuan.
 *
 * Penulis lain role_has_menus sudah aman terhadap indeks ini:
 * - RoleMenuController::updatePermissions memakai sync() (tidak menggandakan; menu_ids ganda
 *   dari request dibuang oleh sync).
 * - Migrasi tambah_menu_* memeriksa exists() sebelum insert.
 * - MenuSeeder mengosongkan tabel lalu insert; role 1 hanya diisi di blok "seluruh menu",
 *   tidak ada di daftar $akses, jadi tidak ganda.
 *
 * Di MySQL, indeks lama role_has_menus_role_id_foreign dibuang otomatis begitu indeks unik ini ada
 * (indeks unik yang diawali role_id sudah cukup untuk foreign key). Karena itu down() membuat ulang
 * indeks role_id lebih dulu; tanpa itu MySQL menolak dropUnique (indeks dibutuhkan foreign key).
 *
 * Migrasi sengaja GAGAL bila ternyata ada baris ganda, agar data tidak dihapus diam-diam.
 * Bersihkan dulu secara sadar (dengan backup), lalu ulangi.
 */
return new class extends Migration
{
    private const NAMA_INDEKS = 'role_has_menus_role_id_menu_id_unique';

    public function up(): void
    {
        $ganda = DB::table('role_has_menus')
            ->select('role_id', 'menu_id', DB::raw('COUNT(*) as jumlah'))
            ->groupBy('role_id', 'menu_id')
            ->havingRaw('COUNT(*) > 1')
            ->get();

        if ($ganda->isNotEmpty()) {
            $daftar = $ganda->map(fn ($b) => "role {$b->role_id} - menu {$b->menu_id} ({$b->jumlah}x)")->implode(', ');

            throw new RuntimeException("role_has_menus berisi pasangan ganda: {$daftar}. Bersihkan dulu (dengan backup), lalu jalankan ulang.");
        }

        Schema::table('role_has_menus', function (Blueprint $table) {
            $table->unique(['role_id', 'menu_id'], self::NAMA_INDEKS);
        });
    }

    public function down(): void
    {
        Schema::table('role_has_menus', function (Blueprint $table) {
            $table->index('role_id', 'role_has_menus_role_id_foreign');
            $table->dropUnique(self::NAMA_INDEKS);
        });
    }
};
