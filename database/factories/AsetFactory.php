<?php

namespace Database\Factories;

use App\Models\Aset;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Aset>
 */
class AsetFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'kode_aset' => 'AST-2026-'.str_pad((string) fake()->unique()->numberBetween(1, 9999), 4, '0', STR_PAD_LEFT),
            'nama_aset' => fake()->words(2, true),
            'kategori' => fake()->randomElement(['Elektronik', 'Kendaraan', 'Furniture', 'Lisensi']),
            'tgl_beli' => fake()->date(),
            'harga_beli' => fake()->numberBetween(100000, 50000000),
            'tgl_expired_pajak' => null,
            'penanggung_jawab_id' => null,
            'status' => 'Tersedia',
            'qr_code_path' => null,
        ];
    }
}
