<?php

namespace Database\Factories;

use App\Models\Lowongan;
use App\Models\Posisi;
use App\Models\Departeman;
use App\Models\Cabang;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Lowongan>
 */
class LowonganFactory extends Factory
{
    protected $model = Lowongan::class;

    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $tanggalBuka = fake()->dateTimeBetween('-90 days', 'now');
        $tanggalTutup = (clone $tanggalBuka)
            ->modify('+'.fake()->numberBetween(14, 90).' days');

        return [
            'id_lowongan' => fake()->unique()->numberBetween(1, 2_147_483_647),
            'id_posisi' => Posisi::query()->inRandomOrder()->value('id_posisi'),
            'id_departemen' => Departeman::query()->inRandomOrder()->value('id_departemen'),
            'id_cabang' => Cabang::query()->inRandomOrder()->value('id_cabang'),
            'jumlah_posisi' => fake()->numberBetween(1, 10),
            'status_lowongan' => fake()->randomElement(['draft', 'dibuka', 'ditutup']),
            'tanggal_buka' => $tanggalBuka->format('Y-m-d'),
            'tanggal_tutup' => $tanggalTutup->format('Y-m-d'),
            'id_pengaju' => null,
            'id_pembuka' => null,
        ];
    }
}
