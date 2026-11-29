<?php

namespace Database\Factories;

use App\Models\WhatsappLog;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WhatsappLog>
 */
class WhatsappLogFactory extends Factory
{
    public function definition(): array
    {
        return [
            'karyawan_id' => null,
            'nomor_tersamar' => '6281*****'.fake()->numerify('####'),
            'template' => 'uji_coba',
            'isi_pesan' => fake()->sentence(),
            'driver' => 'log',
            'mode_uji' => true,
            'status' => WhatsappLog::STATUS_TERKIRIM,
            'percobaan' => 1,
            'respons_ringkas' => 'Driver log: pesan hanya dicatat, tidak dikirim.',
            'dikirim_pada' => now(),
        ];
    }

    public function status(string $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
